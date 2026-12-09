# Paths for the FLP test site and Local's tools. Sourced by the other dev/ scripts.
# The run id changes if FLP is recreated in Local; see TESTING.md "WP-CLI" to find the new one.
FLP_RUN_ID="8-CWukao6"
LOCAL_APP="/Users/sungraizfaryad/Library/Application Support/Local"
PHP="$LOCAL_APP/lightning-services/php-8.4.18+1/bin/darwin-arm64/bin/php"
MYSQL_BIN="$LOCAL_APP/lightning-services/mysql-8.4.0+2/bin/darwin-arm64/bin"
SOCK="$LOCAL_APP/run/$FLP_RUN_ID/mysql/mysqld.sock"
SITE="/Users/sungraizfaryad/Local Sites/flp/app/public"
WPCLI="/opt/homebrew/Cellar/wp-cli/2.12.0/bin/wp"
