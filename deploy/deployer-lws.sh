#!/usr/bin/env bash
# =============================================================================
# Met en ligne QR Resto sur LWS (SFTP seulement, pas de shell distant), comme le deploy.sh de Presslink.
#
#   ./deploy/preparer-lws.sh https://qr.presslink.org   # 1. prépare deploy/sortie/ (zip, SQL, .env, identifiants)
#   ./deploy/deployer-lws.sh                            # 2. envoie et installe
#   ./deploy/deployer-lws.sh --menus-demo               #    idem, puis recrée les menus de démo (plats + photos) en ligne
#
# Ce que fait ce script :
#   - dépose deploy/installer.php (protégé par une clé à usage unique) dans le dossier du sous-domaine ;
#   - met de côté une installation incomplète (dossier sans artisan) puis la supprime à la fin ;
#   - crée le .env si absent, avec les identifiants de base repris du .env de Presslink (jamais affichés) ;
#   - envoie le zip, le fait extraire par lots sur le serveur, installe le .htaccess racine ;
#   - importe les tables qrr_… SEULEMENT si elles n'existent pas encore (les données en ligne ne sont jamais écrasées) ;
#   - sur un site déjà installé : garde ses fichiers public/storage (logos, photos) et lance les migrations ;
#   - avec --menus-demo : envoie database/seeders/demo/photos puis lance « demo:menus » restaurant par restaurant
#     (remplace les menus des établissements de démo : à ne pas utiliser si un vrai restaurant a modifié le sien) ;
#   - supprime l'installateur, le zip et le SQL, puis vérifie que le site répond.
#
# Accès SFTP : deploy/deploy.config (ignoré par Git, voir deploy.config.example).
# =============================================================================
set -euo pipefail
cd "$(dirname "$0")/.."

MENUS_DEMO=0
for arg in "$@"; do
  case "$arg" in
    --menus-demo) MENUS_DEMO=1 ;;
    *) echo "Option inconnue : $arg" >&2; exit 1 ;;
  esac
done

CONFIG=deploy/deploy.config
OUT=deploy/sortie
[[ -f "$CONFIG" ]] || { echo "Erreur : $CONFIG introuvable (copiez deploy/deploy.config.example)." >&2; exit 1; }
# shellcheck disable=SC1090
source "$CONFIG"
for var in SSH_HOST SSH_USER SSH_PASS REMOTE_DIR SITE_URL; do
  [[ -n "${!var:-}" ]] || { echo "Erreur : $var manquant dans $CONFIG." >&2; exit 1; }
done
for f in qr-resto.zip qr-resto-base.sql env-lws.txt; do
  [[ -f "$OUT/$f" ]] || { echo "Erreur : $OUT/$f introuvable : lancez d'abord ./deploy/preparer-lws.sh $SITE_URL" >&2; exit 1; }
done
grep -q "^APP_URL=$SITE_URL$" "$OUT/env-lws.txt" || { echo "Erreur : le paquet a été préparé pour une autre adresse que $SITE_URL." >&2; exit 1; }
command -v lftp >/dev/null || { echo "Erreur : lftp manquant (brew install lftp)." >&2; exit 1; }

log() { echo -e "\n\033[1;34m▶ $*\033[0m"; }
warn() { echo -e "\033[1;33m⚠ $*\033[0m" >&2; }
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

lftp_run() {
  lftp -u "$SSH_USER","$SSH_PASS" "sftp://$SSH_HOST" -e "
    set sftp:auto-confirm yes; set net:max-retries 2; set net:timeout 30; set cmd:fail-exit yes;
    $1
    bye"
}
remote_exists() { lftp_run "cls -d $1" >/dev/null 2>&1; }

CLE="$(openssl rand -hex 24)"
# Nom aléatoire : le pare-feu de LWS bloque les POST vers « installer.php » (comme pour l'agent de Presslink).
AGENT="_qr-$(openssl rand -hex 12).php"
agent() { # agent <action> [paramètres] : JSON sur stdout, échec si HTTP ≠ 200
  local body="$TMP/reponse" code
  code="$(curl -sS --max-time 120 -o "$body" -w '%{http_code}' -X POST \
    --data "cle=$CLE&format=json&action=$1${2:+&$2}" "$SITE_URL/$AGENT")" || code=000
  if [[ "$code" != 200 ]]; then warn "Installateur ($1) : HTTP $code — $(head -c 400 "$body")"; return 1; fi
  cat "$body"
}
json() { php -r '$d=json_decode($argv[1],true); $v=$d[$argv[2]]??""; echo is_bool($v)?(int)$v:(is_array($v)?implode("\n",$v):$v);' "$1" "$2"; }

log "Dépôt de l'installateur dans $REMOTE_DIR"
sed "s/__CLE__/$CLE/" deploy/installer.php > "$TMP/installer.php"
lftp_run "rm -f $REMOTE_DIR/installer.php; put '$TMP/installer.php' -o $REMOTE_DIR/$AGENT;" >/dev/null
trap 'lftp_run "rm -f $REMOTE_DIR/$AGENT;" >/dev/null 2>&1 || true; rm -rf "$TMP"' EXIT
etat="$(agent etat)" || exit 1
echo "  PHP $(json "$etat" php) · tables qrr_ en ligne : $(json "$etat" tables)"
MISE_A_JOUR=0
[[ "$(json "$etat" tables)" -ge 20 ]] && MISE_A_JOUR=1

ANCIEN=""
if ! remote_exists "$REMOTE_DIR/artisan"; then
  ANCIEN="_ancien-$(date +%Y%m%d-%H%M%S)"
  log "Installation incomplète trouvée : mise de côté dans $ANCIEN (supprimée à la fin)"
  lftp_run "mkdir -p $REMOTE_DIR/$ANCIEN;" >/dev/null
  for item in public storage app bootstrap config database resources routes vendor; do
    remote_exists "$REMOTE_DIR/$item" && lftp_run "mv $REMOTE_DIR/$item $REMOTE_DIR/$ANCIEN/$item;" >/dev/null
  done
fi

if remote_exists "$REMOTE_DIR/.env"; then
  echo "  .env déjà présent sur le serveur : conservé."
else
  log "Création du .env (identifiants de base repris du .env de Presslink)"
  [[ -n "${PRESSLINK_ENV:-}" ]] || { warn "PRESSLINK_ENV manquant dans $CONFIG : créez le .env à la main."; exit 1; }
  lftp_run "get $PRESSLINK_ENV -o '$TMP/presslink.env';" >/dev/null
  php -r '
    $src = []; foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $l) { if (preg_match("/^\s*(DB_[A-Z]+)\s*=\s*(.*)$/", $l, $m)) $src[$m[1]] = $m[2]; }
    foreach (["DB_HOST","DB_DATABASE","DB_USERNAME","DB_PASSWORD"] as $k) { if (!isset($src[$k]) || $src[$k] === "") { fwrite(STDERR, "$k absent du .env de Presslink\n"); exit(1); } }
    $out = preg_replace_callback("/^(DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD))=.*$/m", fn($m) => isset($src[$m[1]]) ? $m[1]."=".$src[$m[1]] : $m[0], file_get_contents($argv[2]));
    file_put_contents($argv[3], $out);
  ' "$TMP/presslink.env" "$OUT/env-lws.txt" "$TMP/.env"
  lftp_run "put '$TMP/.env' -o $REMOTE_DIR/.env;" >/dev/null
  rm -f "$TMP/presslink.env" "$TMP/.env"
fi

log "Envoi du zip ($(du -h "$OUT/qr-resto.zip" | cut -f1)) et du SQL"
lftp_run "put '$OUT/qr-resto.zip' -o $REMOTE_DIR/qr-resto.zip; put '$OUT/qr-resto-base.sql' -o $REMOTE_DIR/qr-resto-base.sql;"

log "Extraction sur le serveur"
depuis=0
while :; do
  r="$(agent extraire "depuis=$depuis&garder_fichiers_publics=$MISE_A_JOUR")" || exit 1
  depuis="$(json "$r" suivant)"
  echo "  $depuis / $(json "$r" total) fichiers"
  [[ "$(json "$r" fini)" == 1 ]] && break
done
agent htaccess >/dev/null && echo "  .htaccess racine installé (tout passe par public/)."

r="$(agent etat)"
if [[ "$(json "$r" tables)" -ge 20 ]]; then
  echo "  Tables qrr_ déjà présentes : données en ligne conservées (pas d'import)."
else
  log "Import des tables qrr_ (les tables de Presslink ne sont pas touchées)"
  r="$(agent importer)" || exit 1
  echo "  $(json "$r" tables) tables créées."
fi

if [[ "$MISE_A_JOUR" == 1 ]]; then
  # PHP garde le code compilé en cache jusqu'à 60 s (opcache) : on attend que les nouveaux fichiers soient pris en compte.
  log "Migrations de la base (après 65 s, le temps que PHP voie le nouveau code)"
  sleep 65
  agent vider-cache >/dev/null
  r="$(agent migrer)" || exit 1
  json "$r" sortie | sed 's/^/  /'
fi

if [[ "$MENUS_DEMO" == 1 ]]; then
  log "Photos des menus de démo"
  lftp_run "mirror -R --only-newer --no-perms database/seeders/demo/photos $REMOTE_DIR/database/seeders/demo/photos;" >/dev/null
  echo "  $(ls database/seeders/demo/photos/*.jpg | wc -l | tr -d ' ') photos à jour sur le serveur."
  log "Menus de démo"
  for slug in $(php -r 'require "vendor/autoload.php"; echo implode(" ", array_keys(Database\Seeders\DemoMenus::all()));'); do
    r="$(agent menus-demo "slug=$slug")" || exit 1
    json "$r" sortie | sed 's/^/  /'
  done
fi

if [[ -n "$ANCIEN" ]]; then
  log "Suppression de l'installation incomplète ($ANCIEN)"
  while :; do
    r="$(agent supprimer-ancien "dossier=$ANCIEN")" || { warn "Suppression impossible : retirez $REMOTE_DIR/$ANCIEN à la main."; break; }
    [[ "$(json "$r" fini)" == 1 ]] && break
    echo "  …"
  done
fi

r="$(agent etat)"
if [[ "$(json "$r" pret)" != 1 ]]; then
  warn "Points à corriger avant la mise en service :"; json "$r" manquant | sed 's/^/   - /'
fi
agent supprimer >/dev/null && echo "  Installateur, zip et SQL retirés du serveur."

log "Vérification de $SITE_URL"
ok=1
for path in /connexion /connexion/mr-chawarma /connexion/picasso; do
  code="$(curl -s -o /dev/null -m 30 -w '%{http_code}' "$SITE_URL$path")"
  [[ "$code" == 200 ]] && echo "  OK  $code  $path" || { warn "  KO  $code  $path"; ok=0; }
done
for path in /.env /composer.json /$AGENT; do
  code="$(curl -s -o /dev/null -m 30 -w '%{http_code}' "$SITE_URL$path")"
  [[ "$code" != 200 ]] && echo "  protégé ($code)  $path" || { warn "  ACCESSIBLE  $path"; ok=0; }
done
[[ $ok == 1 ]] && log "QR Resto est en ligne : $SITE_URL — identifiants dans $OUT/IDENTIFIANTS-DEMO.txt" || exit 1
