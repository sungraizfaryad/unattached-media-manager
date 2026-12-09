#!/bin/zsh
# Local's mysql client on FLP's server, with FLP's credentials read at run time and never echoed.
# FLP's own database is `local`. Restore a dump with: dev/flp-mysql.sh local < dump.sql
# (wp db import fails here: its SQL-mode check ignores the socket.)
source "${0:A:h}/flp-env.sh"
F="${0:A:h}/flpwp.sh"
U=$("$F" config get DB_USER 2>/dev/null)
MYSQL_PWD=$("$F" config get DB_PASSWORD 2>/dev/null) "$MYSQL_BIN/mysql" --socket="$SOCK" -u"$U" "$@"
