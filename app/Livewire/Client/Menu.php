<?php

namespace App\Livewire\Client;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Seat;
use App\Services\OrderService;
use App\Support\ClientToken;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Menu extends Component
{
    #[Locked]
    public string $token;

    #[Locked]
    public string $clientToken;

    public string $step = 'menu'; // menu | checkout

    // Fiche produit ouverte
    public ?int $productId = null;
    /** @var array<int, list<int>> group_id => option ids */
    public array $selected = [];
    public int $quantity = 1;
    public string $note = '';

    public ?int $paymentMethodId = null;
    public ?int $cashTendered = null;

    public ?string $error = null;
    public ?string $flash = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->clientToken = ClientToken::get();
        abort_unless($this->seat, 404);
    }

    #[Computed]
    public function seat(): ?Seat
    {
        return Seat::withoutGlobalScopes()->with('diningTable', 'establishment')->where('token', $this->token)->first();
    }

    #[Computed]
    public function categories()
    {
        return $this->seat->establishment->categories()->withoutGlobalScopes()
            ->where('establishment_id', $this->seat->establishment_id)
            ->where('active', true)
            ->with(['products' => fn ($q) => $q->withoutGlobalScopes()->with('optionGroups.options')])
            ->get()
            ->filter(fn ($c) => $c->products->isNotEmpty());
    }

    #[Computed]
    public function paymentMethods()
    {
        return PaymentMethod::withoutGlobalScopes()
            ->where('establishment_id', $this->seat->establishment_id)
            ->where('active', true)->orderBy('id')->get();
    }

    #[Computed]
    public function product(): ?Product
    {
        return $this->productId
            ? Product::withoutGlobalScopes()->with('optionGroups.options')
                ->where('establishment_id', $this->seat->establishment_id)->find($this->productId)
            : null;
    }

    /** Commandes encore en cours de ce client à cette place. */
    #[Computed]
    public function activeOrdersCount(): int
    {
        return Order::withoutGlobalScopes()->where('seat_id', $this->seat->id)
            ->where('client_token', $this->clientToken)
            ->whereIn('status', OrderStatus::active())->count();
    }

    // ---------- Panier (en session, pour survivre à un rechargement) ----------

    private function cartKey(): string
    {
        return 'cart.'.$this->seat->id;
    }

    private function rawCart(): array
    {
        return session($this->cartKey(), []);
    }

    private function saveCart(array $cart): void
    {
        session([$this->cartKey() => array_values($cart)]);
        unset($this->cart);
    }

    #[Computed]
    public function cart()
    {
        $products = Product::withoutGlobalScopes()->with('optionGroups.options')
            ->whereIn('id', array_column($this->rawCart(), 'product_id'))->get()->keyBy('id');

        return collect($this->rawCart())->map(function ($line) use ($products) {
            $product = $products->get($line['product_id']);
            if (! $product) {
                return null;
            }
            $options = $product->optionGroups->flatMap->options->whereIn('id', $line['option_ids']);

            return (object) [
                'key' => $line['key'],
                'name' => $product->name,
                'available' => $product->available,
                'options' => $options->pluck('name')->implode(', '),
                'note' => $line['note'],
                'quantity' => $line['quantity'],
                'unit_price' => $product->price + $options->sum('extra_price'),
            ];
        })->filter()->values();
    }

    #[Computed]
    public function cartTotal(): int
    {
        return $this->cart->sum(fn ($l) => $l->unit_price * $l->quantity);
    }

    #[Computed]
    public function cartCount(): int
    {
        return $this->cart->sum('quantity');
    }

    public function openProduct(int $id): void
    {
        $this->reset('selected', 'note', 'error');
        $this->quantity = 1;
        $this->productId = $id;
        unset($this->product);

        if (! $this->product?->available) {
            $this->closeProduct();

            return;
        }
        // Présélectionne le premier choix des groupes obligatoires à choix unique.
        foreach ($this->product->optionGroups as $group) {
            if ($group->min_choices >= 1 && $group->max_choices == 1 && $group->options->isNotEmpty()) {
                $this->selected[$group->id] = [$group->options->first()->id];
            }
        }
    }

    public function closeProduct(): void
    {
        $this->productId = null;
        unset($this->product);
    }

    public function toggleOption(int $groupId, int $optionId): void
    {
        $group = $this->product?->optionGroups->firstWhere('id', $groupId);
        if (! $group) {
            return;
        }
        $current = $this->selected[$groupId] ?? [];

        if ($group->max_choices == 1) {
            $this->selected[$groupId] = (in_array($optionId, $current) && ! $group->isRequired()) ? [] : [$optionId];
        } elseif (in_array($optionId, $current)) {
            $this->selected[$groupId] = array_values(array_diff($current, [$optionId]));
        } elseif ($group->max_choices == 0 || count($current) < $group->max_choices) {
            $this->selected[$groupId] = [...$current, $optionId];
        }
    }

    public function addToCart(): void
    {
        $product = $this->product;
        if (! $product) {
            return;
        }
        foreach ($product->optionGroups as $group) {
            if (count($this->selected[$group->id] ?? []) < $group->min_choices) {
                $this->error = "Choisissez « {$group->name} ».";

                return;
            }
        }

        $cart = $this->rawCart();
        $cart[] = [
            'key' => Str::random(8),
            'product_id' => $product->id,
            'option_ids' => array_values(array_merge(...array_values($this->selected ?: [[]]))),
            'quantity' => max(1, min(50, $this->quantity)),
            'note' => trim($this->note) ?: null,
        ];
        $this->saveCart($cart);
        $this->closeProduct();
        $this->flash = $product->name.' ajouté au panier';
    }

    public function changeQuantity(string $key, int $delta): void
    {
        $cart = collect($this->rawCart())->map(function ($line) use ($key, $delta) {
            if ($line['key'] === $key) {
                $line['quantity'] += $delta;
            }

            return $line;
        })->filter(fn ($l) => $l['quantity'] > 0)->all();
        $this->saveCart($cart);
        if ($this->cartCount === 0) {
            $this->step = 'menu';
        }
    }

    public function goToCheckout(): void
    {
        $this->error = null;
        if ($this->cartCount > 0) {
            $this->step = 'checkout';
            $this->paymentMethodId ??= $this->paymentMethods->first()?->id;
        }
    }

    public function placeOrder(OrderService $orders)
    {
        $this->error = null;
        $isCash = $this->paymentMethods->firstWhere('id', $this->paymentMethodId)?->type?->value === 'cash';

        try {
            $orders->place(
                $this->seat,
                $this->rawCart(),
                $this->paymentMethodId,
                $isCash ? $this->cashTendered : null,
                $this->clientToken,
            );
        } catch (OrderException $e) {
            $this->error = $e->getMessage();

            return null;
        }

        session()->forget($this->cartKey());

        return $this->redirectRoute('client.orders', ['token' => $this->token]);
    }

    public function render()
    {
        return view('livewire.client.menu')->title($this->seat->establishment->name);
    }
}
