<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Livewire\Manager\Dashboard;
use App\Livewire\Manager\LiveOrders;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Seat;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0)); // mercredi midi
        $this->seed(DatabaseSeeder::class);
        $this->withoutVite();
        $this->manager = User::where('phone', '0700000001')->first();
        $this->actingAs($this->manager);
        Order::query()->delete();
    }

    private function order(string $at, int $total, OrderStatus $status = OrderStatus::Served): Order
    {
        $seat = Seat::first();
        $time = CarbonImmutable::parse($at);

        $order = Order::create([
            'establishment_id' => $this->manager->establishment_id,
            'seat_id' => $seat->id,
            'dining_table_id' => $seat->dining_table_id,
            'business_date' => $time->toDateString(),
            'number' => ++$this->number,
            'status' => $status,
            'total' => $total,
            'paid_payment_method_id' => PaymentMethod::where('type', 'cash')->value('id'),
            'client_token' => str_repeat('a', 32),
        ]);
        $order->forceFill(['created_at' => $time, 'updated_at' => $time])->saveQuietly();

        return $order;
    }

    public function test_today_is_compared_with_last_week_at_the_same_hour(): void
    {
        $this->order('2026-12-02 10:15', 5000);
        $this->order('2026-12-02 11:30', 3000);
        $this->order('2026-11-25 10:00', 4000);
        $this->order('2026-11-25 15:00', 10000); // après midi la semaine dernière : hors comparaison
        $this->order('2026-12-02 11:00', 9000, OrderStatus::Cancelled);

        $component = Livewire::test(Dashboard::class);
        $kpis = collect($component->get('kpis'))->keyBy('key');

        $this->assertSame(8000, $kpis['revenue']['value']);
        $this->assertSame(100, $kpis['revenue']['delta']);
        $this->assertSame(2, $kpis['count']['value']);
        $this->assertSame(1, $kpis['lost']['value']);
        $this->assertNull($kpis['lost']['delta']);

        $series = $component->get('series');
        $this->assertSame('hours', $series['mode']);
        $this->assertSame(4, $series['nowIndex']); // 8h → 12h
        $this->assertCount(5, $series['current']);
        $this->assertSame([0, 0, 5000, 3000, 0], $series['current']);
        $component->assertSee('vs mercredi dernier à la même heure');
    }

    public function test_periods_and_day_picker(): void
    {
        $this->order('2026-11-29 20:00', 6000);
        $this->order('2026-11-20 20:00', 2000);

        $component = Livewire::test(Dashboard::class)->call('setPeriod', '7d');
        $series = $component->get('series');
        $this->assertSame('days', $series['mode']);
        $this->assertCount(7, $series['labels']);
        $this->assertSame(6000, array_sum($series['current']));
        $this->assertSame(200, collect($component->get('kpis'))->firstWhere('key', 'revenue')['delta']);

        $component->set('date', '2026-11-29')->assertSet('period', 'day')->assertSee('Dimanche 29 novembre');
        $component->set('date', '2026-12-01')->assertSet('period', 'yesterday')->assertSet('date', null);
        $component->set('date', '2026-12-25')->assertSet('period', 'today'); // jour futur refusé

        Livewire::withQueryParams(['periode' => 'nimporte'])->test(Dashboard::class)->assertSet('period', 'today');
    }

    public function test_live_orders_are_on_top_with_filters_and_alerts(): void
    {
        $this->order('2026-12-02 11:59', 3000, OrderStatus::PendingPayment);
        $this->order('2026-12-02 11:30', 4000, OrderStatus::Preparing);
        $this->order('2026-12-02 11:50', 2500, OrderStatus::Ready);
        $this->order('2026-12-02 11:00', 4000, OrderStatus::Served);

        $this->get('/gerant')->assertOk()->assertSeeLivewire(LiveOrders::class)->assertSeeInOrder(['En direct', 'Chiffres']);

        $live = Livewire::test(LiveOrders::class)
            ->assertSee('#001')->assertSee('#002')->assertSee('#003')->assertDontSee('#004')
            ->assertSee('Nouvelle')
            ->assertSee('30 min')
            ->assertSet('counts', ['all' => 3, 'pay' => 1, 'kitchen' => 1, 'ready' => 1, 'late' => 1]);

        $live->call('setFilter', 'late')->assertSee('#002')->assertDontSee('#001')
            ->call('setFilter', 'late')->assertSet('filter', 'all'); // second clic : retour à « Toutes »

        $live->call('refresh')->assertNotDispatched('alert');
        $this->order('2026-12-02 12:00', 1500, OrderStatus::PendingPayment);
        $live->call('refresh')->assertDispatched('alert')->assertSee('#005');
    }
}
