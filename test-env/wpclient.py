"""Tiny logged-in WordPress HTTP client for the local test sites (stdlib only)."""
import http.cookiejar, json, re, urllib.parse, urllib.request


class WP:
    def __init__(self, base, user='admin', password='admin'):
        self.base = base.rstrip('/')
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.op.addheaders = [('User-Agent', 'relkit-tests')]
        if user:
            self.login(user, password)

    def req(self, path, data=None, raw=False):
        url = path if path.startswith('http') else self.base + path
        body = None
        if data is not None:
            body = urllib.parse.urlencode(data, doseq=True).encode()
        try:
            r = self.op.open(urllib.request.Request(url, data=body), timeout=60)
            code, text = r.status, r.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            code, text = e.code, e.read().decode('utf-8', 'replace')
        return (code, text) if raw else text

    def login(self, user, password):
        self.req('/wp-login.php')  # test cookie
        self.req('/wp-login.php', {'log': user, 'pwd': password, 'wp-submit': 'Log In', 'redirect_to': self.base + '/wp-admin/', 'testcookie': '1'})
        assert any(c.name.startswith('wordpress_logged_in') for c in self.jar), 'login failed for ' + user

    def ajax(self, data):
        code, text = self.req('/wp-admin/admin-ajax.php', data, raw=True)
        try:
            return code, json.loads(text)
        except ValueError:
            return code, text

    @staticmethod
    def row_ids(html, prefix):
        body = html.split('id="the-list"', 1)[1].split('</tbody>', 1)[0]
        return [int(x) for x in re.findall(r'<tr id="%s-(\d+)"' % prefix, body)]

    @staticmethod
    def find(pattern, html):
        m = re.search(pattern, html)
        return m.group(1) if m else None
