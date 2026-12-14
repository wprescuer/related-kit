"""Configure YARPP 5.30.11 through its own settings form (Settings > YARPP), as a logged-in admin.

Usage: python -I yarpp_config.py http://localhost:8095 <archive_tt_id>
The form is read from the page, every field keeps its current value, and only the
fields below are changed before posting it back with YARPP's own nonce.
"""
import html.parser, os, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from wpclient import WP  # noqa: E402


class FormParser(html.parser.HTMLParser):
    def __init__(self):
        super().__init__()
        self.fields = []  # (name, value)
        self.in_form = False
        self.select = None
        self.textarea = None

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'form' and a.get('method', '').lower() == 'post':
            self.in_form = True
        if not self.in_form:
            return
        if tag == 'input' and a.get('name'):
            t = a.get('type', 'text').lower()
            if t in ('checkbox', 'radio'):
                if 'checked' in a:
                    self.fields.append((a['name'], a.get('value', 'on')))
            elif t not in ('submit', 'button', 'image'):
                self.fields.append((a['name'], a.get('value', '')))
        elif tag == 'select' and a.get('name'):
            self.select = [a['name'], None, None]
        elif tag == 'option' and self.select is not None:
            if self.select[2] is None:
                self.select[2] = a.get('value', '')
            if 'selected' in a:
                self.select[1] = a.get('value', '')
        elif tag == 'textarea' and a.get('name'):
            self.textarea = [a['name'], '']

    def handle_data(self, data):
        if self.textarea is not None:
            self.textarea[1] += data

    def handle_endtag(self, tag):
        if tag == 'select' and self.select is not None:
            self.fields.append((self.select[0], self.select[1] if self.select[1] is not None else self.select[2]))
            self.select = None
        elif tag == 'textarea' and self.textarea is not None:
            self.fields.append(tuple(self.textarea))
            self.textarea = None
        elif tag == 'form':
            self.in_form = False


base, archive_tt = sys.argv[1], sys.argv[2]
admin = WP(base)
page = admin.req('/wp-admin/options-general.php?page=yarpp')
p = FormParser()
p.feed(page)
fields = dict(p.fields)
assert 'update_yarpp-nonce' in fields, 'YARPP form not found'

drop_prefixes = ('include_post_type[', 'auto_display_post_types[', 'exclude[')
for k in list(fields):
    if k.startswith(drop_prefixes) or k in ('same_post_type', 'include_sticky_posts', 'recent_only', 'past_only', 'show_pass_post', 'show_excerpt', 'promote_yarpp', 'rss_promote_yarpp'):
        del fields[k]
fields.update({
    'weight[title]': 'consider',
    'weight[body]': 'consider',
    'weight[tax][category]': 'consider_extra',
    'weight[tax][post_tag]': 'consider',
    'weight[tax][genre]': 'require_one',
    'threshold': '2',
    'limit': '5',
    'rss_limit': '3',
    'include_post_type[post]': 'on',
    'include_post_type[page]': 'on',
    'include_post_type[book]': 'on',
    'same_post_type': 'on',
    'exclude[%s]' % archive_tt: 'on',
    'auto_display_post_types[post]': 'on',
    'auto_display_post_types[book]': 'on',
    'use_template': 'builtin',
    'rss_use_template': 'builtin',
    'order': 'score DESC',
    'update_yarpp': 'Save Changes',
})
code, text = admin.req('/wp-admin/options-general.php?page=yarpp', fields, raw=True)
print('YARPP settings form posted:', code, 'saved' if 'Options saved!' in text else 'NOT SAVED')
