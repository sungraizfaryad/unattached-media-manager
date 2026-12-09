#!/bin/zsh
source "${0:A:h}/flp-env.sh"
"$PHP" -d memory_limit=1024M -d mysqli.default_socket="$SOCK" -d pdo_mysql.default_socket="$SOCK" \
  "$WPCLI" --path="$SITE" "$@"
