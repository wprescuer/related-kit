"""Use Related Kit's dormant notice to switch: checks the notice, rejects bad requests, then clicks the button.

Usage: python -I guard_switch.py http://localhost:8095
"""
import html, os, re, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from wpclient import WP  # noqa: E402

base = sys.argv[1]
admin = WP(base)
dash = admin.req('/wp-admin/index.php')
notice = 'Related Kit is paused.' in dash
m = re.search(r'href="([^"]*admin-post\.php\?action=relkit_deactivate_conflict[^"]*)"', dash)
print('dormant notice shown to admin:', notice, '| deactivate link present:', bool(m))
editor = WP(base, 'editor', 'editor')
print('dormant notice shown to editor:', 'Related Kit is paused.' in editor.req('/wp-admin/index.php'))
code, _ = admin.req('/wp-admin/admin-post.php?action=relkit_deactivate_conflict', raw=True)
print('admin without nonce ->', code)
link = html.unescape(m.group(1))
code, _ = editor.req(link.replace('&amp;', '&'), raw=True)
print('editor with admin nonce ->', code)
code, text = admin.req(link, raw=True)
print('admin with nonce ->', code, '| landed on settings with switched message:', 'YARPP was deactivated' in text)
