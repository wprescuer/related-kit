"""Compare two snapshots; print every differing path. Exit 1 when they differ."""
import json, sys

def walk(a, b, path, out):
    if isinstance(a, dict) and isinstance(b, dict):
        for k in sorted(set(a) | set(b)):
            if k not in a or k not in b:
                out.append('%s/%s: only in %s' % (path, k, 'before' if k in a else 'after'))
            else:
                walk(a[k], b[k], path + '/' + k, out)
    elif a != b:
        out.append('%s: %s -> %s' % (path, json.dumps(a)[:150], json.dumps(b)[:150]))

a = json.load(open(sys.argv[1], encoding='utf-8'))
b = json.load(open(sys.argv[2], encoding='utf-8'))
for key in sys.argv[3:]:  # sections to ignore
    a.pop(key, None); b.pop(key, None)
out = []
walk(a, b, '', out)
print('\n'.join(out) if out else 'IDENTICAL (%d top-level sections compared)' % len(a))
sys.exit(1 if out else 0)
