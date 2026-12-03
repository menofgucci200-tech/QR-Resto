<?php

namespace Database\Seeders;

use App\Enums\AssignmentMode;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\Establishment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration. Comptes de test :
 *   0700000000  super admin
 *   0700000001  gérant
 *   0700000002  serveur (Koffi)
 *   0700000003  serveuse (Awa)
 *   0700000004  cuisine
 *
 * Mots de passe : « password » en local uniquement. Ailleurs (serveur en ligne), il faut
 * définir DEMO_PASSWORD (et éventuellement ADMIN_PASSWORD pour le super admin) :
 * le dépôt est public, un mot de passe connu de tous ne doit jamais être mis en ligne.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $demo = env('DEMO_PASSWORD') ?: (app()->environment('local', 'testing') ? 'password' : null);
        if (! $demo || strlen($demo) < 10 && ! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Définissez DEMO_PASSWORD (10 caractères minimum) avant de charger les données de démonstration hors local.');
        }
        $admin = env('ADMIN_PASSWORD') ?: $demo;

        User::create([
            'name' => env('ADMIN_NAME', 'Admin QR Resto'),
            'phone' => preg_replace('/\D+/', '', (string) env('ADMIN_PHONE', '0700000000')),
            'password' => $admin,
            'role' => Role::SuperAdmin,
        ]);

        $resto = Establishment::create([
            'name' => 'Maquis Chez Tantie',
            'slug' => 'chez-tantie',
            'address' => 'Cocody Riviera 2, Abidjan',
            'phone' => '0707070707',
            'assignment_mode' => AssignmentMode::Order,
            'subscription_ends_at' => now()->addMonth(),
        ]);

        $id = ['establishment_id' => $resto->id];
        User::create($id + ['name' => 'Tantie Mariam', 'phone' => '0700000001', 'password' => $demo, 'role' => Role::Manager]);
        User::create($id + ['name' => 'Koffi', 'phone' => '0700000002', 'password' => $demo, 'role' => Role::Waiter]);
        User::create($id + ['name' => 'Awa', 'phone' => '0700000003', 'password' => $demo, 'role' => Role::Waiter]);
        User::create($id + ['name' => 'Cuisine', 'phone' => '0700000004', 'password' => $demo, 'role' => Role::Kitchen]);

        foreach ([PaymentType::Cash, PaymentType::OrangeMoney, PaymentType::Wave, PaymentType::MtnMomo] as $type) {
            $resto->paymentMethods()->create(['type' => $type, 'instructions' => $type === PaymentType::Wave ? 'Wave au 07 07 07 07 07' : null]);
        }

        // Ouvert du lundi au dimanche de 06:00 à 03:00 (maquis-bar), fermé à Noël
        foreach (range(1, 7) as $day) {
            $resto->openingSlots()->create(['day' => $day, 'opens_at' => '06:00', 'closes_at' => '03:00']);
        }
        $christmas = today()->setDate(today()->year, 12, 25);
        $resto->scheduleExceptions()->create([
            'date' => ($christmas->isPast() ? $christmas->addYear() : $christmas)->toDateString(), 'type' => 'closed', 'label' => 'Noël',
        ]);

        $salle = $resto->zones()->create(['name' => 'Salle', 'position' => 1]);
        $terrasse = $resto->zones()->create(['name' => 'Terrasse', 'position' => 2]);
        foreach (range(1, 6) as $n) {
            $table = $resto->diningTables()->create(['zone_id' => $n <= 4 ? $salle->id : $terrasse->id, 'number' => (string) $n]);
            foreach (['A', 'B', 'C', 'D'] as $letter) {
                $table->seats()->create($id + ['letter' => $letter]);
            }
        }

        (new DemoMenuBuilder)->createMenu($resto, DemoMenus::for('chez-tantie'));
    }
}
