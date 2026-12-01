# QR Resto

Commande à table par QR code pour restaurants, maquis, cafés et bars (Côte d'Ivoire).
Le client scanne, commande et choisit son moyen de paiement ; le serveur encaisse à la table ;
seule une commande payée part en cuisine.

Stack : Laravel 13, Livewire 4, Tailwind 4, MySQL.

## Démarrer en local

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate   # puis renseigner DB_* (MySQL)
php artisan migrate:fresh --seed
php artisan storage:link
php artisan serve
```

Dans un second terminal, l'expiration des commandes non payées :

```bash
php artisan schedule:work
```

## Comptes de démonstration (mot de passe : `password`)

| Téléphone | Rôle |
| --- | --- |
| 0700000000 | Super admin (`/admin`) |
| 0700000001 | Gérant (`/gerant`) |
| 0700000002 | Serveur Koffi (`/serveur`) |
| 0700000003 | Serveuse Awa (`/serveur`) |
| 0700000004 | Cuisine (`/cuisine`) |

Les liens client (`/t/{code}`) sont dans **Gérant → Tables et QR** (« Ouvrir le menu »).

Chaque établissement a sa page de connexion à ses couleurs : `/connexion/{slug}` (ex. `/connexion/chez-tantie`).
Elle n'accepte que l'équipe de cet établissement ; un téléphone qui s'y est connecté y revient
automatiquement depuis `/connexion` (ajouter `?tous=1` pour la page générique). Logo, couleur,
slogan et photo de couverture se règlent dans **Gérant → Réglages → Identité visuelle**.

## Organisation du code

- `app/Services/OrderService.php` : toutes les règles de gestion (création, prise en charge,
  encaissement, cuisine, annulation, retrait de produit, expiration).
- `app/Models/Concerns/BelongsToEstablishment.php` + `app/Http/Middleware/SetTenant.php` :
  isolation des données entre établissements.
- `app/Livewire/` : écrans `Client`, `Waiter`, `Kitchen`, `Manager`, `Admin`.
- `tests/Feature/` : tests des règles et des pages (`php artisan test`).

## Mise en production (Hostinger / LWS)

- `APP_URL` doit être l'adresse publique : elle est inscrite dans les QR codes.
- `APP_ENV=production`, `APP_DEBUG=false`, puis `php artisan optimize`.
- Tâche cron chaque minute : `php artisan schedule:run`.
- Le temps réel fonctionne par rafraîchissement toutes les 5 s, compatible hébergement mutualisé.
- Hébergement mutualisé LWS avec base partagée (tables préfixées `qrr_`) : voir [deploy/DEPLOIEMENT-LWS.md](deploy/DEPLOIEMENT-LWS.md).
