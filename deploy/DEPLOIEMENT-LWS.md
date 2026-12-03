# Mettre QR Resto en ligne sur LWS (base partagée avec Presslink)

Installation **temporaire** pour les démonstrations. Elle tient jusqu'au passage sur un vrai serveur.

QR Resto utilise la **même base MySQL** que Presslink, mais :

- toutes ses tables commencent par `qrr_` (`qrr_users`, `qrr_orders`…) ;
- il ne lit et n'écrit **que** ces tables ;
- les commandes qui vident une base entière (`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`) sont **bloquées** dans l'application.

> ⚠️ N'utilisez jamais « Vider » ou « Supprimer » sur la base dans phpMyAdmin : cela effacerait aussi Presslink.

> ⚠️ Gardez la base **chez LWS**, sur le même serveur que le site. Une base Hostinger (située aux États-Unis) ajoutait environ 200 ms à chaque requête, soit 1 à 3 secondes par clic. Sur place, une requête prend environ 0,5 ms.

---

## 1. Préparer le paquet (sur votre Mac)

```bash
./deploy/preparer-lws.sh https://resto.votre-domaine.com
```

Le script crée `deploy/sortie/`, un dossier ignoré par Git :

| Fichier | Rôle |
|---|---|
| `qr-resto.zip` | le site complet (dépendances et styles compilés inclus) |
| `qr-resto-base.sql` | les tables `qrr_…` avec le resto de démo « Maquis Chez Tantie » |
| `env-lws.txt` | le futur fichier `.env` (clé de chiffrement déjà générée) |
| `IDENTIFIANTS-DEMO.txt` | les comptes de démo et leurs mots de passe **aléatoires** |

Ces fichiers contiennent des secrets. Ne les envoyez à personne et ne les mettez pas sur GitHub.

L'adresse ne sert que dans `env-lws.txt`, à la ligne `APP_URL`. Si elle change, modifiez cette ligne : pas besoin de relancer le script.

**Fixez l'adresse définitive avant d'imprimer les QR codes**, car elle est inscrite dedans.

## 2. Créer le sous-domaine

Dans LWS Panel : **Gérer** sur l'hébergement → **Domaines / Sous-domaines** → créez par exemple `resto.votre-domaine.com`.

- **Si le panel permet de choisir le dossier** (« chemin de redirection ») : indiquez `qr-resto/public`. C'est la solution la plus sûre.
- **Sinon** : faites pointer le sous-domaine sur `qr-resto`, puis à l'étape 4 renommez `htaccess-racine.txt` en `.htaccess`. Ce fichier redirige tout vers `public/` et bloque l'accès à `.env`, `composer.json`, etc.

Activez ensuite le **certificat SSL** (Let's Encrypt, gratuit) pour ce sous-domaine. Le site exige HTTPS (`SESSION_SECURE_COOKIE=true`).

## 3. Version de PHP

Dans **Configuration PHP**, choisissez **PHP 8.3 ou plus récent** pour ce site.

Les extensions nécessaires sont `pdo_mysql`, `mbstring`, `gd`, `dom`, `fileinfo` et `openssl`. Elles sont normalement actives par défaut chez LWS.

## 4. Envoyer les fichiers

**Méthode automatique (comme le deploy.sh de Presslink)** : `./deploy/deployer-lws.sh` fait toute la mise en ligne par SFTP. Il dépose l'installateur sous un nom aléatoire (le pare-feu de LWS bloque « installer.php »), crée le `.env` avec les identifiants de base de Presslink, envoie et extrait le zip, importe les tables si elles n'existent pas encore, nettoie, puis vérifie le site. Les accès SFTP se trouvent dans `deploy/deploy.config`, ignoré par Git (modèle : `deploy.config.example`).

Spécificités LWS déjà gérées par l'installateur :
- le `.htaccess` racine envoie tout vers `/public/` avec une cible absolue ;
- dans `public/.htaccess`, `index.php` est remplacé par `/public/index.php`, sinon la réécriture tourne en boucle (erreur 500) ;
- la première visite peut afficher la page « LWS Protection DDoS » pendant quelques secondes : c'est normal.

**Méthode recommandée à la main : l'installateur.** Le gestionnaire de fichiers de LWS peut s'arrêter en cours d'extraction : le zip contient environ 9 000 fichiers, et il manque alors `vendor/`, ce qui donne une erreur 500.

1. Envoyez `qr-resto.zip` et `installer.php` dans le dossier du sous-domaine (chez LWS, par exemple `/htdocs/qr.presslink.org/`).
2. Créez-y le fichier `.env` (voir les points 3 et 4 ci-dessous).
3. Ouvrez l'adresse « Installation » indiquée à la fin de `IDENTIFIANTS-DEMO.txt`. Elle contient une clé secrète : sans elle, la page ne fait rien.
4. Cliquez sur **Extraire le zip**, puis **Installer le .htaccess**. La page vérifie PHP, les extensions, le `.env`, la base et l'import des tables, et indique quoi corriger.
5. Quand tout est vert, cliquez sur **Terminer** : l'installateur et le zip sont supprimés.

**Méthode manuelle :**

1. **Fichiers** → **Gestionnaire de fichiers** : envoyez `qr-resto.zip` à la racine de l'hébergement, puis **Extraire**. Vous obtenez un dossier `qr-resto/`.
2. Dans `qr-resto/`, créez un fichier nommé `.env` et collez-y le contenu de `env-lws.txt`.
3. Dans ce `.env`, remplacez les 4 valeurs `A_COMPLETER` par **les identifiants de la base de Presslink**. Vous les trouvez dans LWS Panel → **Bases de données MySQL**, ou dans le `.env` de Presslink. En général `DB_HOST=localhost`.
4. Laissez `DB_PREFIX=qrr_` : c'est ce qui sépare les deux applications.
5. Vérifiez que `storage/` et `bootstrap/cache/` sont accessibles en écriture (droits **755**, ou **775** si le site affiche une erreur 500).

## 5. Importer les tables (une seule fois)

phpMyAdmin → sélectionnez la base de Presslink → **Importer** → `qr-resto-base.sql` → **Exécuter**.

- Le fichier ne crée et ne remplit **que** des tables `qrr_…`. Le script a vérifié qu'il ne cite aucune autre table.
- **Ne le réimportez pas** une fois le site utilisé : cela remettrait les données de démo.

### Espaces des restaurants prospectés

Le fichier SQL contient aussi les espaces de démo de Mr. Chawarma, Chawarma+, Wallace, Moobest et Picasso. Chacun a ses couleurs, son logo, son menu type, son équipe et une semaine de commandes.

- Les logos et bannières sont copiés dans `public/storage/` du zip.
- Leurs sources sont dans `database/seeders/demo/`, un dossier non publié sur GitHub (ce sont des marques tierces).
- Chaque restaurant a son propre mot de passe : vous pouvez confier l'accès d'un resto sans ouvrir les autres.
- Pour les recréer en local : `php artisan db:seed --class=DemoRestaurantsSeeder`.
- L'historique des commandes est daté par rapport au jour de préparation du paquet.

## 6. Tâche planifiée (facultatif)

Les commandes non payées expirent automatiquement. Les écrans serveur, cuisine et client s'en chargent eux-mêmes lorsqu'ils sont ouverts, donc **aucun CRON n'est obligatoire**.

Si vous en voulez un quand même : LWS Panel → **Tâches CRON** → toutes les minutes (ou 5 minutes) :

```
/usr/local/php8.3/bin/php /home/VOTRE_COMPTE/qr-resto/artisan schedule:run
```

Le chemin exact de PHP est indiqué sur la page CRON de LWS.

## 7. Tester

Ouvrez `https://resto.votre-domaine.com/connexion/chez-tantie` et connectez-vous avec les comptes de `IDENTIFIANTS-DEMO.txt`.

Pour tester côté client : Gérant → **Tables & QR** → imprimez ou scannez un QR.

Après la présentation, changez les mots de passe (Gérant → **Personnel**).

---

## Mettre à jour le site plus tard

**Méthode automatique** : `./deploy/preparer-lws.sh https://resto.votre-domaine.com` puis `./deploy/deployer-lws.sh`. Sur un site déjà installé, le script garde `.env`, la base et `public/storage/`, puis lance les nouvelles migrations tout seul (après une minute d'attente : PHP garde l'ancien code en cache jusqu'à 60 s).

Pour remettre à jour les **menus de démo** (plats, prix, photos des restaurants prospectés) : `./deploy/deployer-lws.sh --menus-demo`. Les photos de `database/seeders/demo/photos/` (hors Git, voir `CREDITS.md`) sont envoyées, puis chaque menu de démo est recréé. Les comptes, mots de passe, tables et QR codes ne changent pas, mais **les plats de ces établissements sont remplacés** : ne l'utilisez plus une fois qu'un vrai restaurant gère son menu.

**Méthode manuelle** :

1. Relancez `./deploy/preparer-lws.sh https://resto.votre-domaine.com`.
2. Envoyez et extrayez le nouveau `qr-resto.zip` **en conservant** votre `.env` et le dossier `public/storage/` (logos et photos).
3. Si une mise à jour ajoute des tables, il faut lancer `php artisan migrate --force` (uniquement les nouvelles migrations, sans risque pour Presslink) :
   - **avec le Terminal SSH** (LWS Panel → Logiciels → Terminal SSH, selon l'offre) : lancez-la depuis `qr-resto/` ;
   - **sans SSH** : demandez-moi un fichier SQL de mise à jour, à importer dans phpMyAdmin.
4. N'importez **pas** à nouveau `qr-resto-base.sql`.

## Le jour où vous séparez les deux applications

1. phpMyAdmin → **Exporter** → mode personnalisé → cochez **uniquement les tables `qrr_…`**.
2. Importez ce fichier dans la nouvelle base du nouveau serveur.
3. Dans le `.env` de QR Resto : mettez les nouveaux identifiants. Gardez `DB_PREFIX=qrr_`, ou bien renommez les tables et videz `DB_PREFIX`.
4. Une fois le nouveau site vérifié, supprimez les tables `qrr_…` de la base de Presslink, **une par une ou en les cochant**. Ne videz jamais la base entière.

## Sources LWS

- Installer Laravel chez LWS : https://help.lws.net/a/1682
- Tâches CRON : https://help.lwshosting.com/a/87
