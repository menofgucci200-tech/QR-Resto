<?php

namespace Database\Seeders;

use App\Enums\AssignmentMode;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\Establishment;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Database\Seeder;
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
 * - Menus et photos : voir DemoMenus et DemoMenuBuilder (photos dans database/seeders/demo/photos/).
 *   Pour rafraîchir les menus d'une base existante sans toucher aux comptes : php artisan demo:menus
 */
class DemoRestaurantsSeeder extends Seeder
{
    public function run(): void
    {
        $local = app()->environment('local', 'testing');
        $lines = [];

        $builder = new DemoMenuBuilder;
        foreach ($this->restaurants() as $index => $data) {
            $password = $local ? 'password' : Str::password(12, symbols: false);
            $resto = $this->createRestaurant($index + 1, $data, $password);
            $builder->createMenu($resto, DemoMenus::for($data['slug']));
            $builder->createOrderHistory($resto, $index + 1);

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

        return $resto;
    }

    private function restaurants(): array
    {
        $everyDay = fn (string $from, string $to) => array_fill(1, 7, [[$from, $to]]);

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
            ],
        ];
    }
}
