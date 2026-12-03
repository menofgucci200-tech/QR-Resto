<?php

namespace App\Console\Commands;

use App\Models\Establishment;
use Database\Seeders\DemoMenuBuilder;
use Database\Seeders\DemoMenus as Menus;
use Illuminate\Console\Command;

/**
 * Rafraîchit les menus des établissements de démonstration (plats, prix, photos)
 * sans toucher aux comptes, mots de passe, tables ni QR codes.
 * L'historique de commandes de démo est régénéré pour correspondre aux nouveaux plats.
 */
class DemoMenus extends Command
{
    protected $signature = 'demo:menus {slugs?* : établissements à rafraîchir (par défaut : tous ceux de démo)} {--sans-historique : garder les commandes existantes}';

    protected $description = 'Recrée les menus (avec photos) des établissements de démonstration';

    public function handle(DemoMenuBuilder $builder): int
    {
        $slugs = $this->argument('slugs') ?: array_keys(Menus::all());
        $unknown = array_diff($slugs, array_keys(Menus::all()));
        if ($unknown) {
            $this->error('Pas de menu de démo pour : '.implode(', ', $unknown));

            return self::FAILURE;
        }

        foreach ($slugs as $n => $slug) {
            $resto = Establishment::where('slug', $slug)->first();
            if (! $resto) {
                $this->warn("$slug : établissement absent, ignoré.");

                continue;
            }
            $builder->replaceMenu($resto, Menus::for($slug));
            if (! $this->option('sans-historique')) {
                $builder->clearOrders($resto);
                $builder->createOrderHistory($resto, array_search($slug, array_keys(Menus::all()), true) + 1);
            }
            $products = $resto->products()->count();
            $photos = $resto->products()->get()->sum(fn ($p) => count($p->photos ?? []));
            $this->info("$slug : $products plats, $photos photos.");
        }

        return self::SUCCESS;
    }
}
