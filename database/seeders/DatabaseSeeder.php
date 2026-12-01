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

        $menu = [
            'Plats' => [
                ['Attiéké poisson braisé', 'Carpe braisée, attiéké, oignons et piment frais', 3500, 'stock' => 8, [
                    ['Taille du poisson', 1, 1, [['Moyen', 0], ['Gros', 1500]]],
                ]],
                ['Poulet braisé', 'Demi-poulet mariné, braisé au feu de bois', 4000, 'stock' => 12, [
                    ['Accompagnement', 1, 1, [['Attiéké', 0], ['Alloco', 500], ['Frites', 500]]],
                ]],
                ['Garba', 'Attiéké et thon frit, piment et oignons', 1000, []],
                ['Kedjenou de poulet', 'Poulet mijoté à l’étouffée, servi avec riz ou attiéké', 4500, [
                    ['Accompagnement', 1, 1, [['Riz', 0], ['Attiéké', 0], ['Foutou banane', 500]]],
                ]],
                ['Sauce graine', 'Sauce graine au poisson fumé et viande de bœuf', 3500, [
                    ['Accompagnement', 1, 1, [['Foutou banane', 0], ['Riz', 0]]],
                ]],
            ],
            'Accompagnements' => [
                ['Alloco', 'Bananes plantains frites', 1000, []],
                ['Portion d’attiéké', null, 500, []],
            ],
            'Boissons' => [
                ['Bissap maison', 'Jus d’hibiscus frais', 500, []],
                ['Gnamakoudji', 'Jus de gingembre frais', 500, []],
                ['Coca-Cola 33 cl', null, 700, []],
                ['Bière Flag 65 cl', null, 1000, [
                    ['Température', 0, 1, [['Bien glacée', 0], ['Fraîche', 0]]],
                ]],
                ['Eau minérale 1,5 L', null, 600, []],
            ],
        ];

        $position = 0;
        foreach ($menu as $categoryName => $products) {
            $category = $resto->categories()->create(['name' => $categoryName, 'position' => ++$position]);
            foreach ($products as $p => $row) {
                [$name, $description, $price, $groups] = $row;
                $stock = $row['stock'] ?? null;
                $product = $category->products()->create($id + compact('name', 'description', 'price', 'stock') + ['position' => $p]);
                foreach ($groups as $g => [$groupName, $min, $max, $options]) {
                    $group = $product->optionGroups()->create($id + ['name' => $groupName, 'min_choices' => $min, 'max_choices' => $max, 'position' => $g]);
                    foreach ($options as $o => [$optionName, $extra]) {
                        $group->options()->create($id + ['name' => $optionName, 'extra_price' => $extra, 'position' => $o]);
                    }
                }
            }
        }
    }
}
