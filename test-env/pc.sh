#!/usr/bin/env bash
# Run Plugin Check (all categories) and summarize.
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
docker compose -f docker-compose.test.yml exec -T cli wp --path=/var/www/html plugin check related-kit --format=json > pc-raw.json 2>&1
python -I - "$@" <<'EOF'
import json,collections,sys
txt=open('pc-raw.json',encoding='utf-8',errors='replace').read()
if 'Success: Checks complete' not in txt and 'FILE:' not in txt:
    sys.exit('PLUGIN CHECK DID NOT RUN: '+txt.strip()[:300])
c=collections.Counter(); rows=[]; cur=None
for line in txt.splitlines():
    if line.startswith('FILE:'): cur=line[5:].strip(); continue
    if line.startswith('['):
        for f in json.loads(line):
            c[(f['type'],f['code'])]+=1; rows.append((cur,f['line'],f['type'],f['code'],f['message']))
e=sum(v for (t,_),v in c.items() if t=='ERROR'); w=sum(v for (t,_),v in c.items() if t=='WARNING')
print(e,'errors',w,'warnings')
for (t,code),n in c.most_common(): print(' ',n,t,code)
show=sys.argv[1] if len(sys.argv)>1 else 'ERROR'
for r in rows:
    if r[2]==show or show=='ALL': print(f"{r[0]}:{r[1]} {r[3]} | {r[4][:110]}")
EOF
