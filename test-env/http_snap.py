"""Add the related posts a visitor sees on each single page (over HTTP) to a snapshot.

Usage: python -I http_snap.py snapshot.json
"""
import json, re, sys, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from wpclient import WP  # noqa: E402

path = sys.argv[1]
snap = json.load(open(path, encoding='utf-8'))
links = {k.rstrip('/'): v for k, v in snap['links'].items()}
visitor = WP(re.match(r'(https?://[^/]+)', next(iter(snap['posts'].values()))['permalink']).group(1), user=None)
for key, r in snap['posts'].items():
    html = visitor.req(r['permalink'])
    m = re.search(r'<div class=["\'][^"\']*yarpp-related[^"\']*["\']', html)
    part = ''
    if m:
        part = html[m.start():]
        end = part.find('</div>\n')
        part = part[:end] if end > 0 else part
    ids = [links[h.rstrip('/')] for h in re.findall(r'href=["\']([^"\']+)["\']', part) if h.rstrip('/') in links]
    r['http'] = ids
    r['http_has_list'] = bool(m)
json.dump(snap, open(path, 'w', encoding='utf-8'), indent=1, ensure_ascii=False)
print('http snapshot added for', len(snap['posts']), 'posts')
