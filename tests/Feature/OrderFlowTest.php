<?php

namespace Tests\Feature;

use App\Enums\AssignmentMode;
use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Establishment;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Seat;
use App\Models\Service;
use App\Models\ServiceAssignment;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $orders;
    private Establishment $resto;
    private Seat $seat;
    private PaymentMethod $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0)); // mercredi midi, dans les horaires de démo
        $this->seed(DatabaseSeeder::class);
        $this->orders = app(OrderService::class);
        $this->resto = Establishment::first();
        $this->seat = Seat::first();
        $this->cash = PaymentMethod::where('type', 'cash')->first();
    }

    private function garba(int $qty = 1): array
    {
        return ['product_id' => Product::where('name', 'Garba')->value('id'), 'quantity' => $qty];
    }

    private function place(?array $lines = null, ?Seat $seat = null): Order
    {
        return $this->orders->place($seat ?? $this->seat, $lines ?? [$this->garba(2)], $this->cash->id, 5000, 'client-token-123456789012345');
    }

    private function user(string $phone): User
    {
        return User::where('phone', $phone)->first();
    }

    public function test_client_order_waits_for_payment_with_server_side_prices(): void
    {
        $poulet = Product::where('name', 'Poulet braisé')->with('optionGroups.options')->first();
        $alloco = $poulet->optionGroups->first()->options->firstWhere('name', 'Alloco');

        $order = $this->place([$this->garba(2), ['product_id' => $poulet->id, 'option_ids' => [$alloco->id], 'quantity' => 1]]);

        $this->assertSame(OrderStatus::PendingPayment, $order->status);
        $this->assertSame(2 * 1000 + 4000 + 500, $order->total);
        $this->assertSame(1, $order->number);
        $this->assertSame(5000, $order->cash_tendered);
        $this->assertSame('Alloco', $order->items[1]->options[0]['name']);
    }

    public function test_required_option_is_enforced(): void
    {
        $poulet = Product::where('name', 'Poulet braisé')->first();
        $this->expectException(OrderException::class);
        $this->place([['product_id' => $poulet->id, 'quantity' => 1]]);
    }

    public function test_unavailable_product_is_refused(): void
    {
        Product::where('name', 'Garba')->update(['available' => false]);
        $this->expectException(OrderException::class);
        $this->place();
    }

    public function test_a_seat_cannot_have_more_than_two_unpaid_orders(): void
    {
        $this->place();
        $this->place();
        $this->expectExceptionMessage('déjà des commandes en attente');
        $this->place();
    }

    public function test_orders_are_refused_when_closed(): void
    {
        $this->resto->update(['orders_open' => false]);
        $this->expectException(OrderException::class);
        $this->place();
    }

    public function test_only_paid_orders_go_to_kitchen_and_full_lifecycle(): void
    {
        $order = $this->place();
        $waiter = $this->user('0700000002');

        try {
            $this->orders->startPreparing($order);
            $this->fail('La cuisine ne doit pas pouvoir préparer une commande non payée.');
        } catch (OrderException) {
        }

        $orange = PaymentMethod::where('type', 'orange_money')->first();
        $this->orders->markPaid($order, $waiter, $orange->id);
        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame($orange->id, $order->paid_payment_method_id);
        $this->assertSame($waiter->id, $order->paid_by_user_id);
        $this->assertSame($waiter->id, $order->assigned_user_id);

        $this->orders->startPreparing($order);
        $this->orders->markReady($order);
        $this->orders->markServed($order);
        $this->assertSame(OrderStatus::Served, $order->fresh()->status);
    }

    public function test_cancellation_rules(): void
    {
        $waiter = $this->user('0700000002');
        $manager = $this->user('0700000001');

        $order = $this->place();
        $this->orders->markPaid($order, $waiter, $this->cash->id);

        try {
            $this->orders->cancelByStaff($order, $waiter, 'Client parti');
            $this->fail('Un serveur ne doit pas annuler une commande payée.');
        } catch (OrderException) {
        }

        $this->orders->cancelByStaff($order, $manager, 'Erreur de commande');
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'order.cancelled_after_payment', 'subject_id' => $order->id]);

        $other = $this->place();
        $this->expectException(OrderException::class);
        $this->orders->cancelByClient($other, 'wrong-token');
    }

    public function test_client_can_cancel_own_unpaid_order(): void
    {
        $order = $this->place();
        $this->orders->cancelByClient($order, 'client-token-123456789012345');
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_unpaid_orders_expire(): void
    {
        $old = $this->place();
        $old->forceFill(['created_at' => now()->subMinutes(16)])->save();
        $recent = $this->place();

        $this->assertSame(1, $this->orders->expireOverdue());
        $this->assertSame(OrderStatus::Expired, $old->fresh()->status);
        $this->assertSame(OrderStatus::PendingPayment, $recent->fresh()->status);
    }

    public function test_orders_expire_without_cron_when_screens_refresh(): void
    {
        $old = $this->place();
        $old->forceFill(['created_at' => now()->subMinutes(16)])->save();

        // Le serveur ouvre son écran : l'expiration se déclenche d'elle-même (une fois par minute).
        $this->withoutVite()->actingAs($this->user('0700000002'))->get('/serveur')->assertOk();
        $this->assertSame(OrderStatus::Expired, $old->fresh()->status);

        $again = $this->place();
        $again->forceFill(['created_at' => now()->subMinutes(16)])->save();
        $this->get('/serveur')->assertOk();
        $this->assertSame(OrderStatus::PendingPayment, $again->fresh()->status); // pas avant une minute

        $this->travel(61)->seconds();
        $this->get('/serveur')->assertOk();
        $this->assertSame(OrderStatus::Expired, $again->fresh()->status);
    }

    public function test_table_mode_assigns_the_table_waiter(): void
    {
        $this->resto->update(['assignment_mode' => AssignmentMode::Table]);
        $awa = $this->user('0700000003');
        $service = Service::create(['establishment_id' => $this->resto->id, 'opened_at' => now()]);
        ServiceAssignment::create(['establishment_id' => $this->resto->id, 'service_id' => $service->id, 'user_id' => $awa->id, 'dining_table_id' => $this->seat->dining_table_id]);

        $this->assertSame($awa->id, $this->place()->assigned_user_id);
    }

    public function test_order_mode_claim_is_exclusive(): void
    {
        $order = $this->place();
        $this->assertNull($order->assigned_user_id);

        $this->orders->claim($order, $this->user('0700000002'));
        $this->expectExceptionMessage('Un autre serveur');
        $this->orders->claim($order, $this->user('0700000003'));
    }

    public function test_removing_an_item_recalculates_total(): void
    {
        $bissap = Product::where('name', 'Bissap maison')->value('id');
        $order = $this->place([$this->garba(1), ['product_id' => $bissap, 'quantity' => 2]]);
        $this->orders->removeItem($order, $order->items->firstWhere('name', 'Bissap maison'));
        $this->assertSame(1000, $order->fresh()->total);
    }

    public function test_tenant_scope_isolates_establishments(): void
    {
        $this->place();
        $other = Establishment::create(['name' => 'Autre', 'slug' => 'autre']);

        app(Tenant::class)->set($other->id);
        $this->assertSame(0, Order::count());
        $this->assertSame(0, Product::count());

        app(Tenant::class)->set($this->resto->id);
        $this->assertSame(1, Order::count());
    }
}
