#!/bin/zsh
# Start or stop FLP through Local's GraphQL API: dev/flp-site.sh start|stop
source "${0:A:h}/flp-env.sh"
case $1 in
  start) m=startSite ;;
  stop)  m=stopSite ;;
  *) echo "usage: $0 start|stop" >&2; exit 1 ;;
esac
python3 - "$m" "$FLP_RUN_ID" <<'PY'
import json, os, sys, urllib.request
d = json.load(open(os.path.expanduser('~/Library/Application Support/Local/graphql-connection-info.json')))
q = {"query": 'mutation { %s(id: "%s") { id status } }' % (sys.argv[1], sys.argv[2])}
r = urllib.request.Request(d['url'], data=json.dumps(q).encode(),
    headers={'Content-Type': 'application/json', 'Authorization': 'Bearer ' + d['authToken']})
print(urllib.request.urlopen(r).read().decode())
PY
