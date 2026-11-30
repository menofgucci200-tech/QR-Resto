<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\OpeningSlot;
use App\Models\ScheduleException;
use App\Support\IvorianHolidays;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Seat;
use App\Models\User;
use App\Services\OrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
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

    /** @param list<array{0:int, 1:string, 2:string}> $slots  [jour, ouverture, fermeture] ; 1 = lundi */
    private function setHours(array $slots): void
    {
        OpeningSlot::where('establishment_id', $this->resto->id)->delete();
        ScheduleException::where('establishment_id', $this->resto->id)->delete();
        foreach ($slots as [$day, $from, $to]) {
            OpeningSlot::create(['establishment_id' => $this->resto->id, 'day' => $day, 'opens_at' => $from, 'closes_at' => $to]);
        }
    }

    /** Mêmes créneaux sur les jours donnés. */
    private function everyDay(array $ranges, array $days = [1, 2, 3, 4, 5, 6, 7]): array
    {
        return collect($days)->flatMap(fn ($d) => array_map(fn ($r) => [$d, ...$r], $ranges))->all();
    }

    private function except(string $date, string $type, ?string $from = null, ?string $to = null, ?string $label = null): void
    {
        ScheduleException::create(['establishment_id' => $this->resto->id, 'date' => $date, 'type' => $type,
            'opens_at' => $from, 'closes_at' => $to, 'label' => $label]);
    }

    public function test_no_hours_means_always_open(): void
    {
        $this->setHours([]);
        $this->travelTo(Carbon::parse('2026-12-02 04:00'));
        $this->assertTrue($this->resto->acceptsOrders());
    }

    public function test_each_weekday_has_its_own_hours(): void
    {
        // jeudi (4) : 08:00 – 12:00 ; mercredi (3) : midi et soir ; dimanche (7) : fermé
        $this->setHours([[4, '08:00', '12:00'], [3, '11:00', '15:00'], [3, '18:00', '23:00'], [5, '18:00', '02:00']]);
        $schedule = $this->resto->schedule();

        // Tous les jeudis
        foreach (['2026-12-03', '2026-12-10', '2026-12-17'] as $thursday) {
            $this->assertTrue($schedule->isOpenAt(Carbon::parse("$thursday 08:00")));
            $this->assertFalse($schedule->isOpenAt(Carbon::parse("$thursday 12:00")));
        }
        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-02 12:00')));   // mercredi midi
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-02 16:00')));
        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-02 22:59')));
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-06 12:00')));  // dimanche fermé
        $this->assertSame('aujourd’hui à 18:00', $schedule->nextOpeningLabel(Carbon::parse('2026-12-02 16:00')));
        $this->assertSame('demain à 08:00', $schedule->nextOpeningLabel(Carbon::parse('2026-12-02 23:30')));

        $week = $schedule->weekSummary();
        $this->assertSame('08:00 – 12:00', $week[4]);
        $this->assertSame('11:00 – 15:00, 18:00 – 23:00', $week[3]);
        $this->assertNull($week[7]);
    }

    public function test_late_closing_runs_past_midnight(): void
    {
        $this->setHours([[5, '18:00', '02:00']]); // vendredi soir seulement
        $schedule = $this->resto->schedule();

        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-04 23:30')));  // vendredi
        $this->assertTrue($schedule->isOpenAt(Carbon::parse('2026-12-05 01:30')));  // nuit vers samedi
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-05 02:00')));
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-05 20:00'))); // samedi soir : fermé
        $this->assertSame('vendredi à 18:00', $schedule->nextOpeningLabel(Carbon::parse('2026-12-05 03:00')));
    }

    public function test_closed_day_refuses_orders(): void
    {
        $this->setHours($this->everyDay([['11:00', '22:00']], [1, 2, 4, 5, 6, 7])); // fermé le mercredi
        $this->assertFalse($this->resto->acceptsOrders()); // mercredi 2 déc. 12:00
        $this->assertSame('Fermé pour le moment. Réouverture demain à 11:00.', $this->resto->closedMessage());

        $this->expectException(OrderException::class);
        $this->orderPoulet(1);
    }

    public function test_exceptional_closure_with_reason(): void
    {
        $this->setHours($this->everyDay([['06:00', '03:00']]));
        $this->except('2026-12-02', 'closed', label: 'Inventaire');

        $this->assertFalse($this->resto->acceptsOrders());
        $this->assertSame('Fermé aujourd’hui (Inventaire). Réouverture demain à 06:00.', $this->resto->closedMessage());
        // La nuit de la veille déborde encore jusqu'à 03:00
        $this->assertTrue($this->resto->schedule()->isOpenAt(Carbon::parse('2026-12-02 02:00')));
    }

    public function test_exceptional_opening_on_rest_day_with_special_hours(): void
    {
        $this->setHours($this->everyDay([['11:00', '22:00']], [1, 2, 4, 5, 6, 7]));
        $this->except('2026-12-02', 'open', '10:00', '14:00', 'Fête de quartier');
        $schedule = $this->resto->schedule();

        $this->assertTrue($this->resto->acceptsOrders());
        $this->assertFalse($schedule->isOpenAt(Carbon::parse('2026-12-02 15:00')));
        $this->assertSame('demain à 11:00', $schedule->nextOpeningLabel(Carbon::parse('2026-12-02 15:00')));
    }

    public function test_ivorian_holidays(): void
    {
        $this->assertSame('2026-04-05', IvorianHolidays::easter(2026)->toDateString());
        $this->assertSame('2027-03-28', IvorianHolidays::easter(2027)->toDateString());

        $holidays = collect(IvorianHolidays::forYear(2027))->mapWithKeys(fn ($h) => [$h['label'] => $h['date']->toDateString()]);
        $this->assertSame('2027-03-29', $holidays['Lundi de Pâques']);
        $this->assertSame('2027-05-06', $holidays['Ascension']);
        $this->assertSame('2027-05-17', $holidays['Lundi de Pentecôte']);
        $this->assertSame('2027-08-07', $holidays['Fête de l’Indépendance']);
        $this->assertSame('Noël', IvorianHolidays::upcoming(Carbon::parse('2026-12-02'))[0]['label']);
    }

    public function test_manager_manages_hours_and_exceptions(): void
    {
        $manager = User::where('phone', '0700000001')->first();
        $this->actingAs($manager);
        app(\App\Support\Tenant::class)->set($manager->establishment_id);

        Livewire::test(\App\Livewire\Manager\OpeningHours::class)
            ->set('days.4.ranges', [['from' => '08:00', 'to' => '12:00']])
            ->call('addSlot', 3)->set('days.3.ranges.1', ['from' => '18:00', 'to' => '23:00'])
            ->set('days.7.open', false)
            ->call('save')->assertHasNoErrors()
            ->call('closeHoliday', '2026-12-25', 'Noël')
            ->set('exDate', '2026-12-31')->set('exType', 'open')->set('exFrom', '18:00')->set('exTo', '04:00')->set('exLabel', 'Réveillon')
            ->call('addException')->assertHasNoErrors()
            ->set('exDate', '2026-12-31')->call('addException')->assertHasErrors('exDate')
            ->set('exDate', '2026-11-01')->call('addException')->assertHasErrors('exDate');

        $week = $this->resto->schedule()->weekSummary();
        $this->assertSame('08:00 – 12:00', $week[4]);
        $this->assertSame('06:00 – 03:00, 18:00 – 23:00', $week[3]);
        $this->assertNull($week[7]);
        $this->assertSame(7, OpeningSlot::where('establishment_id', $this->resto->id)->count());
        $this->assertSame(['2026-12-25' => 'closed', '2026-12-31' => 'open'],
            ScheduleException::orderBy('date')->get()->mapWithKeys(fn ($e) => [$e->date->toDateString() => $e->type])->all());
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
