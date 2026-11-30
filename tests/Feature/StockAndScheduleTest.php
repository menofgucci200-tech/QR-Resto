<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\OpeningHour;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Seat;
use App\Models\User;
use App\Services\OrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StockAndScheduleTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $orders;
    private Establishment $resto;
    private Product $poulet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-02 12:00')); // mercredi
        $this->seed(DatabaseSeeder::class);
        $this->orders = app(OrderService::class);
        $this->resto = Establishment::first();
        $this->poulet = Product::where('name', 'Poulet braisé')->with('optionGroups.options')->first();
    }

    private function orderPoulet(int $qty, ?Seat $seat = null)
    {
        $attieke = $this->poulet->optionGroups->first()->options->first()->id;

        return $this->orders->place(
            $seat ?? Seat::first(),
            [['product_id' => $this->poulet->id, 'option_ids' => [$attieke], 'quantity' => $qty]],
            PaymentMethod::where('type', 'cash')->value('id'), null, 'client-token-123456789012345',
        );
    }

    // ---------------- Stock ----------------

    public function test_order_reserves_stock(): void
    {
        $this->orderPoulet(3);
        $this->assertSame(9, $this->poulet->fresh()->stock);
    }

    public function test_cannot_order_more_than_remaining_stock(): void
    {
        $this->poulet->update(['stock' => 2]);
        try {
            $this->orderPoulet(3);
            $this->fail('Commande au-delà du stock acceptée.');
        } catch (OrderException $e) {
            $this->assertStringContainsString('Il ne reste que 2', $e->getMessage());
        }
        $this->assertSame(2, $this->poulet->fresh()->stock);
    }

    public function test_sold_out_product_is_refused(): void
    {
        $this->poulet->update(['stock' => 0]);
        $this->expectException(OrderException::class);
        $this->orderPoulet(1);
    }

    public function test_stock_returns_on_client_cancel_and_on_expiry(): void
    {
        $order = $this->orderPoulet(2);
        $this->orders->cancelByClient($order, 'client-token-123456789012345');
        $this->assertSame(12, $this->poulet->fresh()->stock);

        $order = $this->orderPoulet(4);
        $order->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $this->orders->expireOverdue();
        $this->assertSame(OrderStatus::Expired, $order->fresh()->status);
        $this->assertSame(12, $this->poulet->fresh()->stock);
    }

    public function test_stock_not_returned_when_cancelled_after_preparation_started(): void
    {
        $order = $this->orderPoulet(2);
        $manager = User::where('phone', '0700000001')->first();
        $this->orders->markPaid($order, $manager, PaymentMethod::where('type', 'cash')->value('id'));
        $this->orders->startPreparing($order);
        $this->orders->cancelByStaff($order, $manager, 'Client parti');

        $this->assertSame(10, $this->poulet->fresh()->stock);
    }

    public function test_untracked_stock_is_unlimited(): void
    {
        $this->poulet->update(['stock' => null]);
        $this->orderPoulet(40);
        $this->assertNull($this->poulet->fresh()->stock);
    }

    public function test_unavailable_category_blocks_its_products(): void
    {
        Category::where('name', 'Plats')->update(['active' => false]);
        $this->expectExceptionMessage('n’est plus disponible');
        $this->orderPoulet(1);
    }

    // ---------------- Horaires ----------------

    private function setHours(array $slots): void
    {
        OpeningHour::where('establishment_id', $this->resto->id)->delete();
        foreach ($slots as [$day, $from, $to]) {
            OpeningHour::create(['establishment_id' => $this->resto->id, 'day' => $day, 'opens_at' => $from, 'closes_at' => $to]);
        }
    }

    public function test_no_hours_means_always_open(): void
    {
        $this->setHours([]);
        $this->travelTo(Carbon::parse('2026-12-02 04:00'));
        $this->assertTrue($this->resto->acceptsOrders());
    }

    public function test_split_shifts_lunch_and_dinner(): void
    {
        // mercredi = 3
        $this->setHours([[3, '11:00', '15:00'], [3, '18:00', '23:00']]);
        $schedule = $this->resto->schedule();

        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-02 12:00')));
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-02 16:00')));
        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-02 22:59')));
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-02 23:00')));
        $this->assertSame('aujourd’hui à 18:00', $schedule->nextOpeningLabel(Carbon::parse('2026-12-02 16:00')));
    }

    public function test_overnight_slot_continues_next_day(): void
    {
        // vendredi 18:00 → samedi 02:00
        $this->setHours([[5, '18:00', '02:00']]);
        $schedule = $this->resto->schedule();

        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-04 23:30')));  // vendredi
        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-05 01:30')));  // samedi tôt
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-05 02:00')));
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-05 20:00'))); // samedi soir : fermé
        $this->assertSame('vendredi à 18:00', $schedule->nextOpeningLabel(Carbon::parse('2026-12-05 03:00')));
    }

    public function test_closed_day_refuses_orders_and_tells_next_opening(): void
    {
        $this->setHours([[4, '11:00', '22:00']]); // jeudi seulement
        $this->assertFalse($this->resto->acceptsOrders());
        $this->assertSame('Fermé pour le moment. Réouverture demain à 11:00.', $this->resto->closedMessage());

        $this->expectException(OrderException::class);
        $this->orderPoulet(1);
    }

    public function test_manual_switch_overrides_hours(): void
    {
        $this->resto->update(['orders_open' => false]);
        $this->assertFalse($this->resto->fresh()->acceptsOrders());
    }

    // ---------------- Écrans ----------------

    public function test_manager_screens_and_client_badges(): void
    {
        $this->withoutVite();
        $manager = User::where('phone', '0700000001')->first();
        $this->actingAs($manager)->get('/gerant/menu')->assertOk()->assertSee('Stock illimité')->assertSee('Disponible');
        $this->actingAs($manager)->get('/gerant/horaires')->assertOk()->assertSee('Ouvert maintenant');

        $this->poulet->update(['stock' => 3]);
        Product::where('name', 'Garba')->update(['stock' => 0]);
        $this->get('/t/'.Seat::first()->token)->assertOk()->assertSee('Plus que 3')->assertSee('Épuisé');
    }
}
