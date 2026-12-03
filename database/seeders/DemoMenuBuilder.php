<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seat;
use App\Support\MenuCache;
use App\Support\ProductPhotos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Crée le menu d'un établissement de démonstration (catégories, plats, options, photos)
 * et son historique de commandes. Utilisé par les seeders et par la commande demo:menus.
 */
class DemoMenuBuilder
{
    public const PHOTOS_DIR = 'seeders/demo/photos';
    private const MAX_PHOTOS = 4;

    /** Remplace le menu : supprime catégories, plats et photos, puis recrée tout. */
    public function replaceMenu(Establishment $resto, array $menu): void
    {
        foreach (Product::withoutGlobalScopes()->where('establishment_id', $resto->id)->get() as $product) {
            ProductPhotos::delete($product->photos);
        }
        Category::withoutGlobalScopes()->where('establishment_id', $resto->id)->delete(); // plats et options en cascade
        $this->createMenu($resto, $menu);
    }

    public function createMenu(Establishment $resto, array $menu): void
    {
        $id = ['establishment_id' => $resto->id];
        $position = 0;
        foreach ($menu as $categoryName => $products) {
            $category = $resto->categories()->create(['name' => $categoryName, 'position' => ++$position]);
            foreach ($products as $p => $row) {
                [$name, $description, $price] = $row;
                $groups = isset($row[3]) && is_array($row[3]) ? $row[3] : [];
                $product = $category->products()->create($id + compact('name', 'description', 'price') + [
                    'position' => $p,
                    'old_price' => $row['old'] ?? null,
                    'stock' => $row['stock'] ?? null,
                    'available' => $row['available'] ?? true,
                    'photos' => $this->photos($row['photos'] ?? [], $resto->id),
                ]);
                foreach ($groups as $g => [$groupName, $min, $max, $options]) {
                    $group = $product->optionGroups()->create($id + ['name' => $groupName, 'min_choices' => $min, 'max_choices' => $max, 'position' => $g]);
                    foreach ($options as $o => [$optionName, $extra]) {
                        $group->options()->create($id + ['name' => $optionName, 'extra_price' => $extra, 'position' => $o]);
                    }
                }
            }
        }
        MenuCache::bump($resto->id);
    }

    /**
     * Photos d'un plat : pour chaque clé, toutes les images {clé}-{n}.jpg du dossier de photos de démo.
     * Chaque plat reçoit ses propres fichiers (supprimer un plat ne casse pas les autres).
     *
     * @param  list<string>  $keys
     */
    private function photos(array $keys, int $establishmentId): ?array
    {
        $files = collect($keys)
            ->flatMap(fn ($key) => collect(glob(database_path(self::PHOTOS_DIR."/$key-*.jpg")) ?: [])->sort()->values())
            ->unique()->take(self::MAX_PHOTOS);

        $photos = $files->map(fn ($file) => ProductPhotos::store($file, $establishmentId))->values()->all();

        return $photos ?: null;
    }

    /** Supprime les commandes de l'établissement (historique de démo à régénérer). */
    public function clearOrders(Establishment $resto): void
    {
        Order::withoutGlobalScopes()->where('establishment_id', $resto->id)->delete(); // lignes en cascade
    }

    /** Une semaine de commandes servies (et quelques annulées) pour que le tableau de bord ait des chiffres. */
    public function createOrderHistory(Establishment $resto, int $seed): void
    {
        mt_srand($seed * 7919);
        $products = $resto->products()->where('available', true)->get();
        $seats = Seat::withoutGlobalScopes()->where('establishment_id', $resto->id)->get();
        $waiters = $resto->users()->where('role', Role::Waiter)->pluck('id')->all();
        $methods = $resto->paymentMethods()->get();
        if ($products->isEmpty() || $seats->isEmpty() || ! $waiters || $methods->isEmpty()) {
            return;
        }

        $realNow = now()->toImmutable(); // setTestNow() ci-dessous déplace now()/today()
        $previousTestNow = Carbon::getTestNow();
        try {
            foreach (range(7, 0) as $daysAgo) {
                $day = $realNow->startOfDay()->subDays($daysAgo);
                $count = $daysAgo === 0 ? mt_rand(4, 8) : mt_rand(14, 30) + ($day->isWeekend() ? 10 : 0);
                $hours = $daysAgo === 0 ? range(8, max(8, min($realNow->hour - 1, 21))) : range(9, 22);
                $times = collect(range(1, $count))->map(fn () => $day->copy()->setTime($hours[array_rand($hours)], mt_rand(0, 59)))->sort()->values();

                foreach ($times as $number => $at) {
                    if ($at->greaterThan($realNow)) {
                        continue;
                    }
                    Carbon::setTestNow($at);
                    $seat = $seats->random();
                    $items = collect(range(1, mt_rand(1, 4)))->map(fn () => $products->random())->unique('id')
                        ->map(fn ($product) => ['product_id' => $product->id, 'name' => $product->name, 'unit_price' => $product->price, 'quantity' => mt_rand(1, 10) > 8 ? 2 : 1, 'options' => []]);
                    $method = $methods->random();
                    $waiter = $waiters[array_rand($waiters)];
                    $lost = mt_rand(1, 100) <= 6;

                    $order = Order::withoutGlobalScopes()->create([
                        'establishment_id' => $resto->id,
                        'seat_id' => $seat->id,
                        'dining_table_id' => $seat->dining_table_id,
                        'business_date' => $day->toDateString(),
                        'number' => $number + 1,
                        'status' => $lost ? (mt_rand(0, 1) ? OrderStatus::Cancelled : OrderStatus::Expired) : OrderStatus::Served,
                        'total' => $items->sum(fn ($i) => $i['unit_price'] * $i['quantity']),
                        'chosen_payment_method_id' => $method->id,
                        'paid_payment_method_id' => $lost ? null : $method->id,
                        'assigned_user_id' => $waiter,
                        'paid_by_user_id' => $lost ? null : $waiter,
                        'client_token' => Str::random(40),
                        'paid_at' => $lost ? null : $at->copy()->addMinutes(3),
                        'preparing_at' => $lost ? null : $at->copy()->addMinutes(5),
                        'ready_at' => $lost ? null : $at->copy()->addMinutes(mt_rand(10, 22)),
                        'served_at' => $lost ? null : $at->copy()->addMinutes(mt_rand(23, 30)),
                        'cancelled_at' => $lost ? $at->copy()->addMinutes(5) : null,
                        'cancel_reason' => $lost ? 'Client parti' : null,
                    ]);
                    $order->items()->createMany($items->values()->all());
                }
            }
        } finally {
            Carbon::setTestNow($previousTestNow);
        }
    }
}
