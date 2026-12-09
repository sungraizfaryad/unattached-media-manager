#!/bin/zsh
# Throwaway WordPress installs on FLP's MySQL server, in their own database. FLP must be running.
#
#   dev/scratch-wp.sh make  <dir> <db> single|multisite   core copied from FLP, plugin from this repo
#   dev/scratch-wp.sh wp    <dir> <wp-cli args...>         URL=<site url> to target a subsite
#   dev/scratch-wp.sh state <db>                           our tables, options and cron per site
#   dev/scratch-wp.sh drop  <dir> <db>
#
# Never point <db> at `local`, which is FLP's own database.
source "${0:A:h}/flp-env.sh"
REPO="${0:A:h:h}"
DB_SH="${0:A:h}/flp-mysql.sh"

cmd=$1; shift
case $cmd in
make)
  D=$1 DB=$2 KIND=$3
  [[ -z $KIND || $DB == local ]] && { echo "usage: make <dir> <db> single|multisite (db not 'local')" >&2; exit 1; }
  [[ -e $D ]] && { echo "$D already exists" >&2; exit 1; }
  mkdir -p "$D/wp-content/plugins" "$D/wp-content/themes"
  ( cd "$SITE" && cp -R wp-admin wp-includes index.php wp-*.php xmlrpc.php "$D/" && rm -f "$D/wp-config.php" \
    && cp -R wp-content/themes/genesis-block-theme "$D/wp-content/themes/" )
  rsync -a --exclude '.git' --exclude '.DS_Store' --exclude '.wordpress-org' --exclude 'dev' \
    --exclude 'CLAUDE.md' --exclude 'progress.md' --exclude 'README.md' --exclude '.svnignore' \
    --exclude '.gitignore' --exclude '_unmam_*.php' --exclude '.superpowers' \
    "$REPO/" "$D/wp-content/plugins/unattached-media-manager/"
  "$DB_SH" -e "CREATE DATABASE \`$DB\`" || exit 1
  # Underscores in the host get stripped from subsite domains but not the main one, so avoid them.
  URL="http://scratch-${DB//_/-}.test"
  echo "$URL" > "$D/.scratch-url"
  U=$("${0:A:h}/flpwp.sh" config get DB_USER 2>/dev/null)
  P=$("${0:A:h}/flpwp.sh" config get DB_PASSWORD 2>/dev/null)
  "$0" wp "$D" config create --dbname="$DB" --dbuser="$U" --dbpass="$P" --dbhost=localhost --skip-check >/dev/null 2>&1
  unset U P
  inst=(core install)
  [[ $KIND == multisite ]] && inst=(core multisite-install)
  "$0" wp "$D" $inst --title=Scratch --admin_user=scratch --admin_password="$(openssl rand -hex 16)" \
    --admin_email=scratch@example.invalid --skip-email 2>&1 | tail -1
  echo "$URL"
  ;;
wp)
  D=$1; shift
  "$PHP" -d memory_limit=1024M -d mysqli.default_socket="$SOCK" -d pdo_mysql.default_socket="$SOCK" \
    "$WPCLI" --path="$D" --url="${URL:-$(cat "$D/.scratch-url" 2>/dev/null)}" "$@"
  ;;
state)
  DB=$1
  q() { "$DB_SH" "$DB" -N -e "$1"; }
  for b in $(q "SELECT blog_id FROM wp_blogs ORDER BY blog_id" 2>/dev/null || echo 1); do
    p=wp_; [[ $b != 1 ]] && p="wp_${b}_"
    t=$(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB' AND table_name LIKE '${p}unmam\_%'")
    o=$(q "SELECT IFNULL(GROUP_CONCAT(option_name ORDER BY option_name SEPARATOR ' '),'-') FROM ${p}options WHERE option_name LIKE '%unmam%' OR option_name LIKE 'mui\_%'")
    c=$(q "SELECT IF(option_value LIKE '%unmam\_background\_scan%','hourly',IF(option_value LIKE '%unmam%','one-off only','none')) FROM ${p}options WHERE option_name='cron'")
    echo "site $b: tables=$t cron=${c:-none} options=$o"
  done
  echo "all unmam tables: $(q "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB' AND table_name LIKE '%unmam%'")"
  ;;
drop)
  D=$1 DB=$2
  [[ $DB == local ]] && { echo "refusing to drop FLP's database" >&2; exit 1; }
  [[ -f $D/.scratch-url && -f $D/wp-settings.php ]] || { echo "$D is not a scratch install" >&2; exit 1; }
  "$DB_SH" -e "DROP DATABASE IF EXISTS \`$DB\`" && rm -rf "$D" && echo "dropped $DB and $D"
  ;;
*)
  sed -n '2,9p' "$0"; exit 1 ;;
esac
