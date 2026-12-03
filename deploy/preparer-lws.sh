#!/usr/bin/env bash
# =============================================================================
# Prépare la mise en ligne de QR Resto sur un hébergement mutualisé LWS
# dont la base MySQL est PARTAGÉE avec une autre application (Presslink).
#
# Produit dans deploy/sortie/ :
#   qr-resto.zip             le site prêt à envoyer (vendor sans outils de dev, CSS/JS compilés)
#   qr-resto-base.sql        les tables « qrr_… » (structure + démo) à importer dans phpMyAdmin
#   env-lws.txt              le fichier .env à compléter (clé APP_KEY déjà générée)
#   IDENTIFIANTS-DEMO.txt    les comptes de démo et leurs mots de passe (aléatoires)
#
# Usage : ./deploy/preparer-lws.sh https://resto.mon-domaine.com [préfixe]
# Prérequis : PHP, Composer, Node/npm, MySQL local démarré (root sans mot de passe).
# =============================================================================
set -euo pipefail
cd "$(dirname "$0")/.."

URL="${1:?Indiquez l’adresse finale du site, ex. ./deploy/preparer-lws.sh https://resto.mon-domaine.com}"
PREFIX="${2:-qrr_}"
URL="${URL%/}"
OUT="deploy/sortie"
BUILD="$OUT/qr-resto"
TMPDB="qr_resto_export_$$"

echo "→ Adresse du site : $URL   préfixe des tables : $PREFIX"
# Les identifiants d'une base déjà en ligne restent valables : on les archive avant de tout régénérer.
if [[ -f "$OUT/IDENTIFIANTS-DEMO.txt" ]]; then
  mkdir -p deploy/archives
  cp "$OUT/IDENTIFIANTS-DEMO.txt" "deploy/archives/IDENTIFIANTS-DEMO-$(date +%Y%m%d-%H%M%S).txt"
  echo "→ Anciens identifiants archivés dans deploy/archives/ (ce sont eux qui valent si la base en ligne est conservée)."
fi
rm -rf "$OUT" && mkdir -p "$BUILD"

# 1. Fichiers du projet (ceux suivis par Git ou non ignorés), sans tests ni outils
echo "→ Copie des fichiers…"
git ls-files -co --exclude-standard \
  | grep -vE '^(tests/|deploy/|\.github/|\.claude/|AGENTS\.md|CLAUDE\.md|\.npmrc|phpunit\.xml|\.editorconfig|\.gitattributes|vite\.config\.js|package(-lock)?\.json|resources/(css|js)/)' \
  | rsync -a --files-from=- ./ "$BUILD/"

# 2. CSS/JS compilés
echo "→ Compilation des styles…"
npm run build --silent >/dev/null
rsync -a public/build "$BUILD/public/"

# 3. Dépendances PHP de production (compatibles PHP 8.3+)
echo "→ Dépendances PHP (sans outils de développement)…"
(cd "$BUILD" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)

# 4. Dossiers que Laravel doit pouvoir écrire
mkdir -p "$BUILD"/storage/{app/public,framework/{cache/data,sessions,views},logs} "$BUILD"/bootstrap/cache "$BUILD/public/storage"
rm -f "$BUILD"/storage/logs/*.log "$BUILD"/storage/framework/sessions/* "$BUILD"/storage/framework/views/*.php 2>/dev/null || true
cp deploy/htaccess-racine.txt "$BUILD/htaccess-racine.txt"

# 5. Fichier .env de production
KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
cat > "$OUT/env-lws.txt" <<ENV
APP_NAME="QR Resto"
APP_ENV=production
APP_KEY=$KEY
APP_DEBUG=false
APP_URL=$URL
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr
APP_FAKER_LOCALE=fr_FR

LOG_CHANNEL=daily
LOG_LEVEL=error

# Base MySQL PARTAGÉE avec Presslink : mêmes identifiants que Presslink,
# mais toutes les tables de QR Resto commencent par « $PREFIX ».
DB_CONNECTION=mysql
DB_HOST=A_COMPLETER
DB_PORT=3306
DB_DATABASE=A_COMPLETER
DB_USERNAME=A_COMPLETER
DB_PASSWORD=A_COMPLETER
DB_PREFIX=$PREFIX

# Fichiers plutôt que base : la base peut être sur un autre serveur (chaque requête = aller-retour réseau)
SESSION_DRIVER=file
SESSION_LIFETIME=480
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
# Logos et photos rangés directement dans public/storage (pas besoin de storage:link)
PUBLIC_UPLOADS_IN_PUBLIC=true
MAIL_MAILER=log
ENV

# 6. Base : tables préfixées + données de démo, mots de passe aléatoires
echo "→ Génération des tables ${PREFIX}… dans une base temporaire…"
DEMO_PASSWORD="$(php -r 'echo rtrim(strtr(base64_encode(random_bytes(9)), "+/", "Kx"), "=");')"
ADMIN_PASSWORD="$(php -r 'echo rtrim(strtr(base64_encode(random_bytes(12)), "+/", "Kx"), "=");')"
mysql -uroot -e "CREATE DATABASE $TMPDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
trap 'mysql -uroot -e "DROP DATABASE IF EXISTS $TMPDB" >/dev/null 2>&1 || true' EXIT
DB_DATABASE="$TMPDB" DB_PREFIX="$PREFIX" APP_ENV=production APP_URL="$URL" \
DEMO_PASSWORD="$DEMO_PASSWORD" ADMIN_PASSWORD="$ADMIN_PASSWORD" PUBLIC_DISK_ROOT="$PWD/$BUILD/public/storage" \
  php artisan migrate --force --seed --no-interaction >/dev/null

# Espaces de démo des restaurants prospectés (logos copiés directement dans le paquet)
DB_DATABASE="$TMPDB" DB_PREFIX="$PREFIX" APP_ENV=production APP_URL="$URL" \
PUBLIC_DISK_ROOT="$PWD/$BUILD/public/storage" DEMO_CREDENTIALS_FILE="$PWD/$OUT/.restos.txt" \
  php artisan db:seed --class=DemoRestaurantsSeeder --force --no-interaction >/dev/null

TABLES=$(mysql -uroot -N "$TMPDB" -e "SHOW TABLES LIKE '${PREFIX//_/\\_}%'")
{
  echo "-- QR Resto : tables préfixées « $PREFIX » pour une base partagée."
  echo "-- N'importe QUE des tables commençant par $PREFIX : les autres tables de la base ne sont pas touchées."
  echo "-- À importer UNE SEULE FOIS (première installation) : un nouvel import remettrait les données de démo."
  echo "SET NAMES utf8mb4;"
  mysqldump -uroot --no-tablespaces --skip-lock-tables --skip-add-locks --single-transaction \
    --set-gtid-purged=OFF --skip-comments --default-character-set=utf8mb4 "$TMPDB" $TABLES
} | sed -E \
    -e "s#/\*!80016 DEFAULT ENCRYPTION='N' \*/##g" \
    -e 's/utf8mb4_0900_ai_ci/utf8mb4_unicode_ci/g' \
  > "$OUT/qr-resto-base.sql"

# Garde-fou : aucune instruction ne doit viser une table sans le préfixe
if grep -E "^(DROP TABLE|CREATE TABLE|INSERT INTO|LOCK TABLES|ALTER TABLE) " "$OUT/qr-resto-base.sql" | grep -vE "\`${PREFIX}" ; then
  echo "✗ Le fichier SQL contient une table sans préfixe : abandon." >&2; exit 1
fi

# 7. Identifiants (fichier local, jamais commité)
cat > "$OUT/IDENTIFIANTS-DEMO.txt" <<TXT
QR Resto — comptes créés par qr-resto-base.sql   (à garder pour vous, ne pas partager)

=== Resto de démonstration générique : Maquis Chez Tantie ===
Connexion : $URL/connexion      Page de l’équipe démo : $URL/connexion/chez-tantie

Super admin   ${ADMIN_PHONE:-0700000000}   $ADMIN_PASSWORD
Gérant        0700000001   $DEMO_PASSWORD
Serveur Koffi 0700000002   $DEMO_PASSWORD
Serveuse Awa  0700000003   $DEMO_PASSWORD
Cuisine       0700000004   $DEMO_PASSWORD

Changez ces mots de passe après la présentation (Gérant → Personnel).
TXT
{ echo; echo "=== Espaces des restaurants prospectés (un mot de passe par restaurant) ==="; tail -n +2 "$OUT/.restos.txt"; } >> "$OUT/IDENTIFIANTS-DEMO.txt" && rm -f "$OUT/.restos.txt"

# Installateur : extrait le zip côté serveur et vérifie la configuration (protégé par une clé)
CLE="$(php -r 'echo bin2hex(random_bytes(16));')"
sed "s/__CLE__/$CLE/" deploy/installer.php > "$OUT/installer.php"
{ echo; echo "=== Installation ==="; echo "Envoyez qr-resto.zip et installer.php dans le dossier du site, puis ouvrez :"; echo "$URL/installer.php?cle=$CLE"; } >> "$OUT/IDENTIFIANTS-DEMO.txt"

# 8. Archive
(cd "$OUT" && zip -qr qr-resto.zip qr-resto && rm -rf qr-resto)
echo
echo "✓ Terminé :"
ls -lh "$OUT" | awk 'NR>1 {print "   " $5 "\t" $9}'
echo "   Suivez deploy/DEPLOIEMENT-LWS.md"
