#!/usr/bin/env bash
# Déploiement MANUEL sur le VPS de préproduction (à lancer sur le VPS, depuis le dépôt cloné).
#
#   ./bin/deploy-preprod.sh              # mise à jour complète
#   ./bin/deploy-preprod.sh --no-pull    # sans « git pull » (ex. retour arrière sur un commit déjà extrait)
#   ./bin/deploy-preprod.sh --no-backup  # sans sauvegarde de la base (déconseillé)
#
# Étapes : git pull --ff-only -> build -> base de données -> SAUVEGARDE -> migrations -> up -d -> vérifications.
# Relançable sans risque : chaque étape est idempotente (rien à faire = rien de modifié).
# Voir docs/devops/vps-preprod.md.
set -euo pipefail

# --- Réglages (surchargeables par variables d'environnement) ---
ENV_FILE="${ENV_FILE:-.env.prod.local}"
COMPOSE_FILE_PROD="${COMPOSE_FILE_PROD:-compose.prod.yaml}"
BACKUP_DIR="${BACKUP_DIR:-backups}"
BACKUP_KEEP="${BACKUP_KEEP:-14}"     # nombre de sauvegardes conservées

DO_PULL=1
DO_BACKUP=1
for arg in "$@"; do
  case "$arg" in
    --no-pull)   DO_PULL=0 ;;
    --no-backup) DO_BACKUP=0 ;;
    -h|--help)   sed -n '2,10p' "$0"; exit 0 ;;
    *) echo "Option inconnue : $arg" >&2; exit 2 ;;
  esac
done

log()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33mATTENTION : %s\033[0m\n' "$*" >&2; }
die()  { printf '\033[1;31mERREUR : %s\033[0m\n' "$*" >&2; exit 1; }

# Se placer à la racine du dépôt, quel que soit le dossier d'appel
cd "$(dirname "${BASH_SOURCE[0]}")/.."

# Un seul déploiement à la fois
if command -v flock >/dev/null 2>&1; then
  exec 9>.deploy.lock
  flock -n 9 || die "Un autre déploiement est en cours."
fi

# --- Contrôles préalables ---
command -v docker >/dev/null 2>&1 || die "docker introuvable."
docker compose version >/dev/null 2>&1 || die "le plugin « docker compose » est introuvable."
[ -f "$ENV_FILE" ] || die "$ENV_FILE introuvable (copier .env.prod.local.dist puis le remplir)."
[ -f "$COMPOSE_FILE_PROD" ] || die "$COMPOSE_FILE_PROD introuvable (lancer depuis le dépôt)."

# Lecture d'une variable du fichier d'environnement SANS l'exécuter (les valeurs contiennent des $ et des \)
env_value() { grep -E "^$1=" "$ENV_FILE" | tail -n1 | cut -d= -f2- || true; }
for var in APP_DOMAIN ACME_EMAIL APP_SECRET TRUSTED_HOSTS DEFAULT_URI DB_PASSWORD DB_ROOT_PASSWORD APP_FAKE_PAYMENT_ENABLED; do
  [ -n "$(env_value "$var")" ] || die "$var est vide ou absent de $ENV_FILE."
done
if [ "$(stat -c '%a' "$ENV_FILE" 2>/dev/null || echo 600)" != "600" ]; then
  warn "$ENV_FILE devrait être en mode 600 (chmod 600 $ENV_FILE)."
fi
APP_DOMAIN="$(env_value APP_DOMAIN)"

DC=(docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE_PROD")

# --- 1. Code ---
PREVIOUS_SHA="$(git rev-parse --short HEAD)"
if [ "$DO_PULL" -eq 1 ]; then
  log "Mise à jour du code (git pull --ff-only)"
  if ! git diff --quiet || ! git diff --cached --quiet; then
    die "des modifications locales non committées existent : les annuler ou les sauvegarder avant de déployer."
  fi
  git pull --ff-only
else
  log "git pull ignoré (--no-pull)"
fi
CURRENT_SHA="$(git rev-parse --short HEAD)"
echo "Version : $PREVIOUS_SHA -> $CURRENT_SHA"

# --- 2. Build des images (le cache Docker évite tout travail inutile) ---
log "Construction des images"
"${DC[@]}" build --pull

# --- 3. Base de données ---
log "Démarrage de la base de données"
"${DC[@]}" up -d --wait database

# --- 4. Sauvegarde AVANT les migrations ---
# La base contient-elle déjà des tables ? (on ne se fie pas à l'état du conteneur : une base arrêtée,
# ou un conteneur recréé sur un volume existant, doit aussi être sauvegardée.) Premier déploiement = 0 table.
# Le mot de passe root reste dans le conteneur (MYSQL_PWD) : jamais sur une ligne de commande visible par `ps`.
TABLES="$("${DC[@]}" exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '"'"'app'"'"'"' </dev/null)" \
  || die "impossible de compter les tables de la base."
[[ "$TABLES" =~ ^[0-9]+$ ]] || die "réponse inattendue de la base : « $TABLES »."

umask 077
mkdir -p "$BACKUP_DIR" && chmod 700 "$BACKUP_DIR"   # à chaque exécution : corrige aussi un dossier créé avec d'autres droits
if [ "$DO_BACKUP" -eq 1 ] && [ "$TABLES" -gt 0 ]; then
  log "Sauvegarde de la base ($BACKUP_DIR/, $TABLES tables)"
  BACKUP_FILE="$BACKUP_DIR/app-$(date +%Y%m%d-%H%M%S)-$PREVIOUS_SHA.sql.gz"
  # -o pipefail : un échec de mariadb-dump fait échouer toute la ligne.
  if "${DC[@]}" exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --routines --events app' </dev/null | gzip > "$BACKUP_FILE"; then
    [ -s "$BACKUP_FILE" ] || die "sauvegarde vide : $BACKUP_FILE"
    echo "Sauvegarde : $BACKUP_FILE ($(du -h "$BACKUP_FILE" | cut -f1))"
  else
    rm -f "$BACKUP_FILE"
    die "échec de la sauvegarde : déploiement interrompu avant les migrations."
  fi
  # Rotation : ne garder que les N plus récentes
  # shellcheck disable=SC2012
  ls -1t "$BACKUP_DIR"/app-*.sql.gz 2>/dev/null | tail -n +"$((BACKUP_KEEP + 1))" | xargs -r rm -f --
elif [ "$DO_BACKUP" -eq 0 ]; then
  warn "sauvegarde ignorée (--no-backup)."
else
  echo "Base vide (premier déploiement) : pas de sauvegarde."
fi

# --- 5. Migrations (avec la NOUVELLE image, avant de basculer les conteneurs applicatifs) ---
log "Migrations Doctrine"
"${DC[@]}" run --rm --no-deps php php bin/console doctrine:migrations:migrate -n --allow-no-migration

# --- 6. Bascule : recrée uniquement les services dont l'image ou la configuration a changé ---
# Le cache Symfony est déjà préchauffé dans l'image : aucun cache:clear n'est nécessaire.
log "Démarrage / mise à jour des services"
"${DC[@]}" up -d --remove-orphans --wait

# --- 7. Vérifications ---
log "Vérification interne (nginx -> php-fpm -> Symfony)"
# Renvoie la ligne de statut HTTP (ex. « HTTP/1.1 200 OK ») d'une requête faite DEPUIS le conteneur nginx.
# Le Host doit être le vrai domaine (sinon nginx coupe la connexion : bloc par défaut).
http_status() {
  local out
  out="$("${DC[@]}" exec -T nginx wget -q -S -O /dev/null --header "Host: $APP_DOMAIN" "http://127.0.0.1$1" 2>&1 </dev/null || true)"
  grep -m1 'HTTP/' <<<"$out" || true
}
ok=0
for _ in $(seq 1 15); do
  if [[ "$(http_status /)" == *" 200 "* ]]; then ok=1; break; fi
  sleep 2
done
if [ "$ok" -ne 1 ]; then
  "${DC[@]}" logs --tail=40 php nginx || true
  die "GET / ne répond pas 200 en interne. Retour arrière : voir docs/devops/vps-preprod.md (version précédente : $PREVIOUS_SHA)."
fi
echo "GET / : 200"

# Le profiler doit être inaccessible
if [[ "$(http_status /_profiler)" == *" 404 "* ]]; then
  echo "/_profiler : 404 (attendu)"
else
  die "/_profiler ne répond pas 404 : NE PAS ouvrir l'accès, vérifier APP_ENV=prod."
fi

# Vérification publique (HTTPS, certificat) : informative, car elle dépend du DNS et de Let's Encrypt
if command -v curl >/dev/null 2>&1; then
  if code="$(curl -fsS -o /dev/null -w '%{http_code}' --max-time 20 "https://$APP_DOMAIN/" 2>/dev/null)"; then
    echo "https://$APP_DOMAIN/ : $code"
  else
    warn "https://$APP_DOMAIN/ injoignable pour l'instant (DNS non propagé ? certificat en cours d'émission ? voir « docker compose logs caddy »)."
  fi
fi

log "Déploiement terminé ($PREVIOUS_SHA -> $CURRENT_SHA)"
"${DC[@]}" ps
echo
echo "Retour arrière si besoin : git checkout $PREVIOUS_SHA && ./bin/deploy-preprod.sh --no-pull"
echo "(les migrations déjà appliquées ne sont pas annulées automatiquement : voir la restauration dans docs/devops/vps-preprod.md)"
