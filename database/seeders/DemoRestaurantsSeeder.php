<?php

namespace Database\Seeders;

use App\Enums\AssignmentMode;
use App\Enums\OrderStatus;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\Establishment;
use App\Models\Order;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Espaces de démonstration pour la prospection : un établissement par restaurant visité,
 * à ses couleurs, avec un menu type, une équipe et une semaine de commandes passées.
 *
 *   php artisan db:seed --class=DemoRestaurantsSeeder
 *
 * - Relançable : un établissement de démo déjà présent (même slug) est supprimé puis recréé.
 * - Mots de passe : « password » en local, sinon un mot de passe aléatoire par restaurant.
 *   Les identifiants sont écrits dans DEMO_CREDENTIALS_FILE (par défaut storage/app/private/identifiants-demo.txt).
 * - Logos et bannières : database/seeders/demo/{slug}/logo.png et cover.jpg (non versionnés :
 *   ce sont les visuels de marques tierces, le dépôt est public). Sans eux, l'espace s'affiche avec les initiales.
 * - Les menus et prix sont des exemples plausibles, à ajuster avec chaque restaurant.
 */
class DemoRestaurantsSeeder extends Seeder
{
    public function run(): void
    {
        $local = app()->environment('local', 'testing');
        $lines = [];

        foreach ($this->restaurants() as $index => $data) {
            $password = $local ? 'password' : Str::password(12, symbols: false);
            $resto = $this->createRestaurant($index + 1, $data, $password);
            $this->createOrderHistory($resto, $index + 1);

            $lines[] = '';
            $lines[] = mb_strtoupper($data['name']).'   '.$resto->loginUrl();
            foreach ($resto->users()->orderBy('phone')->get() as $user) {
                $lines[] = sprintf('  %-9s %-22s %s   %s', $user->role->label(), $user->name, $user->phone, $password);
            }
            $lines[] = '  Menu client (QR table 1A) : '.route('client.menu', Seat::withoutGlobalScopes()->where('establishment_id', $resto->id)->orderBy('id')->value('token'));
        }

        $file = env('DEMO_CREDENTIALS_FILE') ?: storage_path('app/private/identifiants-demo.txt');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, "QR Resto — espaces de démonstration (à garder pour vous)\n".implode("\n", $lines)."\n");
        $this->command?->info('Identifiants des espaces de démo : '.$file);
    }

    private function createRestaurant(int $n, array $data, string $password): Establishment
    {
        if ($old = Establishment::where('slug', $data['slug'])->first()) {
            User::where('establishment_id', $old->id)->delete();
            Storage::disk('public')->deleteDirectory('establishments/'.$old->id);
            $old->delete();
        }

        $resto = Establishment::create([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'address' => $data['address'],
            'tagline' => $data['tagline'],
            'brand_color' => $data['color'],
            'assignment_mode' => $data['mode'],
            'plan' => 'pro',
            'subscription_ends_at' => now()->addMonth(),
        ]);
        $id = ['establishment_id' => $resto->id];

        foreach (['logo' => 'logo.png', 'cover' => 'cover.jpg'] as $field => $file) {
            $source = database_path("seeders/demo/{$data['slug']}/$file");
            if (is_file($source)) {
                $path = "establishments/{$resto->id}/$file";
                Storage::disk('public')->put($path, file_get_contents($source));
                $resto->update(["{$field}_path" => $path]);
            }
        }

        // Équipe : 07 1n 00 00 0x (n = numéro du resto, x = membre)
        foreach ($data['team'] as $i => [$name, $role]) {
            User::create($id + ['name' => $name, 'phone' => sprintf('07%d00000%d', 10 + $n, $i + 1), 'password' => $password, 'role' => $role]);
        }

        foreach ($data['payments'] as $type) {
            $resto->paymentMethods()->create(['type' => $type, 'instructions' => match ($type) {
                PaymentType::Wave => 'Scannez le QR Wave au comptoir',
                PaymentType::Card => 'Terminal de paiement apporté à table',
                default => null,
            }]);
        }

        foreach ($data['hours'] as $day => $ranges) {
            foreach ($ranges as [$from, $to]) {
                $resto->openingSlots()->create(['day' => $day, 'opens_at' => $from, 'closes_at' => $to]);
            }
        }

        foreach ($data['zones'] as $z => [$zoneName, $tables, $letters]) {
            $zone = $resto->zones()->create(['name' => $zoneName, 'position' => $z + 1]);
            foreach ($tables as $number) {
                $table = $resto->diningTables()->create(['zone_id' => $zone->id, 'number' => (string) $number]);
                foreach (str_split($letters) as $letter) {
                    $table->seats()->create($id + ['letter' => $letter]);
                }
            }
        }

        $position = 0;
        foreach ($data['menu'] as $categoryName => $products) {
            $category = $resto->categories()->create(['name' => $categoryName, 'position' => ++$position]);
            foreach ($products as $p => $row) {
                [$name, $description, $price, $groups] = $row + [3 => []];
                $product = $category->products()->create($id + compact('name', 'description', 'price') + [
                    'position' => $p,
                    'stock' => $row['stock'] ?? null,
                    'available' => $row['available'] ?? true,
                ]);
                foreach ($groups as $g => [$groupName, $min, $max, $options]) {
                    $group = $product->optionGroups()->create($id + ['name' => $groupName, 'min_choices' => $min, 'max_choices' => $max, 'position' => $g]);
                    foreach ($options as $o => [$optionName, $extra]) {
                        $group->options()->create($id + ['name' => $optionName, 'extra_price' => $extra, 'position' => $o]);
                    }
                }
            }
        }

        return $resto;
    }

    /** Une semaine de commandes servies (et quelques annulées) pour que le tableau de bord ait des chiffres. */
    private function createOrderHistory(Establishment $resto, int $seed): void
    {
        mt_srand($seed * 7919);
        $products = $resto->products()->where('available', true)->get();
        $seats = Seat::withoutGlobalScopes()->where('establishment_id', $resto->id)->get();
        $waiters = $resto->users()->where('role', Role::Waiter)->pluck('id')->all();
        $methods = $resto->paymentMethods()->get();
        if ($products->isEmpty() || $seats->isEmpty() || ! $waiters) {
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

    private function restaurants(): array
    {
        $everyDay = fn (string $from, string $to) => array_fill(1, 7, [[$from, $to]]);
        $drink = ['Boisson', 1, 1, [['Coca-Cola', 0], ['Fanta', 0], ['Sprite', 0]]];
        $sodas = [['Coca-Cola 33 cl', null, 1000], ['Fanta 33 cl', null, 1000], ['Eau minérale 50 cl', null, 500]];

        return [
            [
                'name' => 'Mr. Chawarma',
                'slug' => 'mr-chawarma',
                'color' => '#c62828',
                'tagline' => 'Le chawarma qui a du chapeau, à la 7e tranche',
                'address' => 'Angré 7e tranche, Cocody, Abidjan',
                'mode' => AssignmentMode::Order,
                'hours' => $everyDay('08:00', '00:00'),
                'payments' => [PaymentType::Cash, PaymentType::OrangeMoney, PaymentType::MtnMomo, PaymentType::Wave, PaymentType::Card],
                'zones' => [['Salle', range(1, 6), 'ABCD'], ['Terrasse', range(7, 12), 'ABCD']],
                'team' => [['Karim (gérant)', Role::Manager], ['Serge', Role::Waiter], ['Mariam', Role::Waiter], ['Cuisine', Role::Kitchen]],
                'menu' => [
                    'Chawarmas' => [
                        ['Chawarma poulet', 'Poulet mariné, crudités, frites, sauce toum', 2500, [
                            ['Pain', 1, 1, [['Pain libanais', 0], ['Baguette', 0]]],
                            ['Sauces', 0, 2, [['Toum (ail)', 0], ['Piquante', 0], ['Mayonnaise', 0]]],
                            ['Supplément', 0, 2, [['Fromage', 500], ['Double viande', 1000]]],
                        ]],
                        ['Chawarma viande', 'Bœuf et agneau épicés, tahiné, persil, oignons', 3000, [
                            ['Pain', 1, 1, [['Pain libanais', 0], ['Baguette', 0]]],
                            ['Supplément', 0, 2, [['Fromage', 500], ['Double viande', 1000]]],
                        ]],
                        ['Chawarma mixte', 'Poulet et viande dans le même pain', 3500],
                        ['Assiette chawarma', 'Chawarma au choix servi à l’assiette avec frites, salade et houmous', 5000, [
                            ['Viande', 1, 1, [['Poulet', 0], ['Viande', 500], ['Mixte', 500]]],
                        ]],
                    ],
                    'Burgers' => [
                        ['Cheeseburger', 'Steak haché, cheddar, salade, tomate, oignons', 3500, [['Formule', 0, 1, [['Frites + boisson', 1500]]]]],
                        ['Burger poulet croustillant', 'Filet pané, coleslaw, sauce maison', 3500, [['Formule', 0, 1, [['Frites + boisson', 1500]]]]],
                        ['Double cheese', 'Deux steaks, double cheddar', 5000, [['Formule', 0, 1, [['Frites + boisson', 1500]]]]],
                    ],
                    'Plats' => [
                        ['Demi-poulet grillé', 'Poulet grillé, frites, toum et salade', 5500],
                        ['Brochettes kafta', 'Trois brochettes de viande hachée aux herbes, riz ou frites', 5000, [['Accompagnement', 1, 1, [['Frites', 0], ['Riz', 0]]]]],
                        ['Escalope panée', 'Escalope de poulet, frites, salade', 5500],
                        ['Salade César', 'Poulet grillé, parmesan, croûtons', 4500],
                    ],
                    'Petit-déjeuner' => [
                        ['Omelette complète', 'Jambon, fromage, champignons, pain', 2500],
                        ['Œufs au plat et toasts', null, 2000],
                        ['Croissant', null, 800],
                        ['Café ou thé', null, 1000],
                    ],
                    'Mezzés' => [
                        ['Houmous', 'Purée de pois chiches, tahiné, huile d’olive', 2500],
                        ['Taboulé', 'Persil, boulgour, tomate, citron', 2500],
                        ['Falafels (6)', 'Avec sauce tahiné', 2500],
                    ],
                    'Boissons' => [
                        ['Cocktail de fruits frais', 'Mangue, ananas, passion', 2000],
                        ['Citronnade menthe', null, 1500],
                        ['Milkshake', null, 3000, [['Parfum', 1, 1, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0]]]]],
                        ...$sodas,
                    ],
                ],
            ],
            [
                'name' => 'Chawarma+',
                'slug' => 'chawarma-plus',
                'color' => '#141414',
                'tagline' => 'Saveurs libanaises, terrasse à l’étage',
                'address' => 'Angré 7e tranche, Cocody, Abidjan',
                'mode' => AssignmentMode::Table,
                'hours' => array_replace($everyDay('10:00', '01:00'), [5 => [['10:00', '02:00']], 6 => [['10:00', '02:00']]]),
                'payments' => [PaymentType::Cash, PaymentType::OrangeMoney, PaymentType::MtnMomo, PaymentType::MoovMoney, PaymentType::Wave, PaymentType::Card],
                'zones' => [['Rez-de-chaussée', range(1, 8), 'ABCD'], ['Terrasse étage', range(9, 16), 'ABCDEF']],
                'team' => [['Rami (gérant)', Role::Manager], ['Yao', Role::Waiter], ['Fatou', Role::Waiter], ['Ibrahim', Role::Waiter], ['Cuisine', Role::Kitchen]],
                'menu' => [
                    'Chawarmas' => [
                        ['Chawarma poulet', 'Pain libanais, poulet mariné, toum, cornichons', 3000],
                        ['Chawarma viande', 'Bœuf mariné, tahiné, tomates, oignons persillés', 3500],
                        ['Chawarma+ XL', 'La spécialité : mixte poulet-viande, fromage fondu et frites dans le pain', 5000, [['Sauce', 0, 2, [['Toum', 0], ['Piquante', 0], ['Tahiné', 0]]]]],
                    ],
                    'Grillades' => [
                        ['Mixed grill', 'Chich taouk, kafta et côtelette d’agneau', 9000, [['Accompagnement', 1, 1, [['Frites', 0], ['Riz libanais', 0], ['Légumes grillés', 500]]]]],
                        ['Chich taouk', 'Brochettes de poulet marinées à l’ail et au citron', 6500, [['Accompagnement', 1, 1, [['Frites', 0], ['Riz libanais', 0]]]]],
                        ['Kafta', 'Viande hachée aux herbes grillée au charbon', 6000, [['Accompagnement', 1, 1, [['Frites', 0], ['Riz libanais', 0]]]]],
                        ['Côtelettes d’agneau', null, 9500, 'stock' => 6],
                    ],
                    'Pizzas' => [
                        ['Margherita', 'Tomate, mozzarella, basilic', 6000, [['Taille', 1, 1, [['Moyenne', 0], ['Grande', 3000]]]]],
                        ['Reine', 'Jambon, champignons, mozzarella', 7000, [['Taille', 1, 1, [['Moyenne', 0], ['Grande', 3000]]]]],
                        ['Pizza chawarma', 'Poulet chawarma, oignons, sauce toum', 7500, [['Taille', 1, 1, [['Moyenne', 0], ['Grande', 3000]]]]],
                    ],
                    'Mezzés' => [
                        ['Houmous', null, 3000],
                        ['Moutabal', 'Caviar d’aubergine au tahiné', 3000],
                        ['Fattouch', 'Salade libanaise, pain croustillant, sumac', 3500],
                        ['Kebbé (4)', 'Boulettes de boulgour farcies à la viande', 3500],
                        ['Assortiment de mezzés', 'Pour 2 à 3 personnes', 9000],
                    ],
                    'Desserts' => [
                        ['Baklava (4)', null, 2500],
                        ['Mouhalabié', 'Crème de lait à la fleur d’oranger', 2500],
                        ['Fondant au chocolat', null, 3000, 'available' => false],
                    ],
                    'Boissons' => [
                        ['Cocktail de fruits', null, 2500],
                        ['Limonade menthe', null, 2000],
                        ['Café turc', null, 1500],
                        ['Eau minérale 1,5 L', null, 1500],
                        ['Coca-Cola 33 cl', null, 1000],
                    ],
                ],
            ],
            [
                'name' => 'Wallace',
                'slug' => 'wallace',
                'color' => '#e30613',
                'tagline' => 'Le poulet croustillant',
                'address' => 'Angré 8e tranche, Cocody, Abidjan',
                'mode' => AssignmentMode::Order,
                'hours' => $everyDay('10:00', '23:00'),
                'payments' => [PaymentType::Cash, PaymentType::OrangeMoney, PaymentType::MtnMomo, PaymentType::Wave],
                'zones' => [['Salle', range(1, 10), 'ABCD'], ['Terrasse', range(11, 14), 'ABCD']],
                'team' => [['Aïcha (gérante)', Role::Manager], ['Didier', Role::Waiter], ['Prisca', Role::Waiter], ['Cuisine', Role::Kitchen]],
                'menu' => [
                    'Menus' => [
                        ['Menu Filet', '1 filet de poulet, frites, 1 boisson', 3500, [$drink]],
                        ['Menu 2 filets + 1 cuisse', 'Frites et 1 boisson', 6000, [$drink]],
                        ['Menu Duo', '2 cuisses, 1 filet, frites, 1 boisson', 7500, [$drink]],
                        ['Menu à partager', '5 filets, grande frite, 2 boissons', 8500, [['Boissons', 2, 2, [['Coca-Cola', 0], ['Fanta', 0], ['Sprite', 0]]]]],
                    ],
                    'Burgers & wraps' => [
                        ['Burger poulet croustillant', 'Filet croustillant, salade, sauce Wallace', 3000, [['Formule', 0, 1, [['Frites + boisson', 1500]]]]],
                        ['Double crispy', 'Deux filets, cheddar, sauce piquante', 4500, [['Formule', 0, 1, [['Frites + boisson', 1500]]]]],
                        ['Wrap poulet', 'Tenders, crudités, sauce ail', 3000],
                    ],
                    'Poulet' => [
                        ['Seau 8 morceaux', 'Cuisses et filets croustillants', 9000, 'stock' => 15],
                        ['Tenders (6)', null, 3500, [['Sauce', 0, 1, [['Barbecue', 0], ['Piquante', 0], ['Fromagère', 200]]]]],
                        ['Ailes piquantes (8)', null, 3500],
                    ],
                    'Accompagnements' => [
                        ['Frites', null, 1000],
                        ['Alloco', null, 1000],
                        ['Coleslaw', null, 1000],
                    ],
                    'Desserts & boissons' => [
                        ['Sundae', 'Glace vanille, nappage caramel ou chocolat', 1500],
                        ...$sodas,
                    ],
                ],
            ],
            [
                'name' => 'Moobest',
                'slug' => 'moobest',
                'color' => '#3f3a36',
                'tagline' => 'Café cosy · brunch · douceurs',
                'address' => 'Angré, Cocody, Abidjan',
                'mode' => AssignmentMode::Order,
                'hours' => array_replace($everyDay('09:00', '00:00'), [5 => [['09:00', '01:30']], 6 => [['09:00', '01:30']], 7 => [['09:00', '01:30']]]),
                'payments' => [PaymentType::Cash, PaymentType::Wave, PaymentType::OrangeMoney, PaymentType::Card],
                'zones' => [['Salle', range(1, 8), 'ABCD'], ['Terrasse', range(9, 12), 'AB']],
                'team' => [['Nadia (gérante)', Role::Manager], ['Kevin', Role::Waiter], ['Grâce', Role::Waiter], ['Bar & cuisine', Role::Kitchen]],
                'menu' => [
                    'Cafés' => [
                        ['Espresso', null, 1500],
                        ['Cappuccino', null, 2500, [['Lait', 1, 1, [['Entier', 0], ['Avoine', 500]]], ['Sirop', 0, 1, [['Vanille', 500], ['Caramel', 500], ['Noisette', 500]]]]],
                        ['Latte', null, 2500, [['Lait', 1, 1, [['Entier', 0], ['Avoine', 500]]], ['Sirop', 0, 1, [['Vanille', 500], ['Caramel', 500], ['Noisette', 500]]]]],
                        ['Mocha', 'Espresso, chocolat, lait mousseux', 3000],
                    ],
                    'Boissons fraîches' => [
                        ['Iced latte', null, 3000],
                        ['Milkshake', null, 3500, [['Parfum', 1, 1, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0], ['Oreo', 500]]]]],
                        ['Smoothie mangue-passion', null, 3000],
                        ['Thé glacé maison', null, 2000],
                        ['Jus pressé', null, 2500, [['Fruit', 1, 1, [['Orange', 0], ['Ananas', 0], ['Gingembre', 0]]]]],
                    ],
                    'Brunch' => [
                        ['Formule petit-déjeuner', 'Boisson chaude, jus pressé, viennoiserie', 4500],
                        ['Pancakes', 'Sirop d’érable, fruits frais', 3500],
                        ['Avocado toast', 'Pain de campagne, avocat, œuf poché', 4000],
                        ['Croissant', null, 1000],
                        ['Pain au chocolat', null, 1000],
                    ],
                    'Salé' => [
                        ['Club sandwich', 'Poulet, bacon de dinde, œuf, frites', 4500],
                        ['Panini poulet', null, 4000],
                        ['Bowl poulet', 'Riz, poulet grillé, avocat, légumes croquants', 5000],
                    ],
                    'Douceurs' => [
                        ['Crêpe Nutella', null, 2500],
                        ['Cheesecake', null, 3000, 'stock' => 8],
                        ['Cookie', null, 1000],
                    ],
                ],
            ],
            [
                'name' => 'Picasso',
                'slug' => 'picasso',
                'color' => '#7b1fa2',
                'tagline' => 'Pâtisserie · Gâteaux · Glacier',
                'address' => 'Yopougon, Abidjan',
                'mode' => AssignmentMode::Order,
                'hours' => $everyDay('07:00', '22:00'),
                'payments' => [PaymentType::Cash, PaymentType::OrangeMoney, PaymentType::MtnMomo, PaymentType::MoovMoney, PaymentType::Wave],
                'zones' => [['Salle', range(1, 6), 'ABCD'], ['Terrasse', range(7, 12), 'ABCD']],
                'team' => [['Mme Koné (gérante)', Role::Manager], ['Ange', Role::Waiter], ['Bintou', Role::Waiter], ['Laboratoire', Role::Kitchen]],
                'menu' => [
                    'Glaces' => [
                        ['Coupe 2 boules', null, 1800, [['Parfums', 2, 2, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0], ['Coco', 0], ['Mangue', 0], ['Pistache', 300]]]]],
                        ['Coupe 3 boules', 'Avec chantilly', 2500, [['Parfums', 3, 3, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0], ['Coco', 0], ['Mangue', 0], ['Pistache', 300]]]]],
                        ['Banana split', null, 3500],
                        ['Coupe Picasso', '5 boules, fruits frais, chantilly, coulis', 4500],
                    ],
                    'Gâteaux à la part' => [
                        ['Forêt noire', null, 1500, 'stock' => 10],
                        ['Fraisier', null, 1500, 'stock' => 6],
                        ['Tiramisu', null, 2000],
                        ['Éclair au chocolat', null, 1000],
                        ['Mille-feuille', null, 1200],
                    ],
                    'Gâteaux entiers' => [
                        ['Gâteau individuel', 'L’offre du moment', 3000],
                        ['Gâteau d’anniversaire 8 parts', 'À commander la veille', 12000, [
                            ['Parfum', 1, 1, [['Chocolat', 0], ['Vanille-fraise', 0], ['Forêt noire', 0]]],
                            ['Bougies', 0, 1, [['Bougies chiffres', 1000]]],
                        ]],
                    ],
                    'Viennoiseries & salé' => [
                        ['Croissant', null, 500],
                        ['Pain au chocolat', null, 600],
                        ['Pizza individuelle', null, 2000],
                        ['Friand à la viande', null, 1000],
                    ],
                    'Boissons' => [
                        ['Jus naturel', null, 1000, [['Fruit', 1, 1, [['Bissap', 0], ['Gingembre', 0], ['Baobab', 0]]]]],
                        ['Chocolat chaud', null, 1500],
                        ['Milkshake', null, 2500],
                        ['Café', null, 1000],
                        ['Eau minérale 50 cl', null, 500],
                    ],
                ],
            ],
        ];
    }
}
