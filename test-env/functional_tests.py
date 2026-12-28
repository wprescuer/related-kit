"""Functional and security tests for Related Kit over real HTTP + WP-CLI checks.

Usage: python -I functional_tests.py test|legacy
Expects: switch-test.sh ran first (Related Kit active with YARPP's imported
settings, YARPP uninstalled), users editor/author/subscriber (password = login).
"""
import json, os, re, subprocess, sys, urllib.parse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from wpclient import WP  # noqa: E402

ENV = sys.argv[1]
PORT = 8095 if ENV == 'test' else 8096
BASE = 'http://localhost:%d' % PORT
HERE = os.path.dirname(os.path.abspath(__file__))
results = []


def cli(*args):
    cmd = ['docker', 'compose', '-f', os.path.join(HERE, 'docker-compose.%s.yml' % ENV), 'exec', '-T', 'cli', 'wp', '--path=/var/www/html'] + list(args)
    out = subprocess.run(cmd, capture_output=True, text=True, encoding='utf-8')
    return out.stdout.strip()


def php(code):
    out = cli('eval', code)
    try:
        return json.loads(out)
    except ValueError:
        raise AssertionError('wp eval returned: ' + out[:400])


def check(name, ok, detail=''):
    results.append((name, bool(ok)))
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else ' :: ' + str(detail)[:500]))


def settings():
    return json.loads(cli('option', 'get', 'relkit_settings', '--format=json'))


def related_ids(pid, args=None):
    return php("echo wp_json_encode( wp_list_pluck( (array) yarpp_get_related( json_decode( '%s', true ), %d ), 'ID' ) );" % (json.dumps(args or {}), pid))


def rest(client, path, method='GET', data=None, nonce=None):
    import urllib.request
    url = BASE + '/wp-json' + path
    body = json.dumps(data).encode() if data is not None else None
    req = urllib.request.Request(url, data=body, method=method)
    req.add_header('Content-Type', 'application/json')
    if nonce:
        req.add_header('X-WP-Nonce', nonce)
    try:
        r = client.op.open(req, timeout=60)
        return r.status, json.loads(r.read().decode() or 'null'), dict(r.headers)
    except urllib.error.HTTPError as e:
        txt = e.read().decode()
        try:
            return e.code, json.loads(txt), dict(e.headers)
        except ValueError:
            return e.code, txt, dict(e.headers)


def rest_nonce(client):
    return client.req('/wp-admin/admin-ajax.php?action=rest-nonce')


ids = php("echo wp_json_encode( get_option( 'relkit_test_ids' ) );")
posts = {int(k): v for k, v in ids['posts'].items()}
admin = WP(BASE)
editor = WP(BASE, 'editor', 'editor')
author = WP(BASE, 'author', 'author')
subscriber = WP(BASE, 'subscriber', 'subscriber')
visitor = WP(BASE, user=None)
log_start = int(cli('eval', "$f = WP_CONTENT_DIR . '/debug.log'; echo file_exists( $f ) ? count( file( $f ) ) : 0;") or 0)

# ------------------------------------------------------------ settings screen
page = admin.req('/wp-admin/options-general.php?page=related-kit')
check('settings page renders with three tabs', all(t in page for t in ('tab=settings', 'tab=import', 'tab=tools')) and 'relkit_settings[limit]' in page, page[:300])
check('settings labels are tied to their controls', 'for="relkit-limit"' in page and 'id="relkit-limit"' in page and '<legend>' in page)
for name, client in (('editor', editor), ('author', author), ('subscriber', subscriber)):
    code, text = client.req('/wp-admin/options-general.php?page=related-kit', raw=True)
    check('%s cannot open the settings page' % name, code == 403 or 'not allowed' in text, code)

nonce = admin.find(r'name="_wpnonce" value="([0-9a-f]+)"', page)
before = settings()
check('switching from YARPP turned the compatibility layer on; it is off by default', before['compat'] is True and php("echo wp_json_encode( RelKit_Settings::defaults()['compat'] );") is False)
for path in ('index.php', 'plugins.php', 'users.php', 'options-writing.php', 'edit.php', 'edit-comments.php', 'tools.php'):
    check('no Related Kit assets on ' + path, 'related-kit/assets/' not in admin.req('/wp-admin/' + path))


def save_form(overrides, client=admin, nonce_value=None):
    s = settings()
    form = {
        'option_page': 'relkit', 'action': 'update', '_wpnonce': nonce_value if nonce_value is not None else nonce,
        '_wp_http_referer': '/wp-admin/options-general.php?page=related-kit',
        'relkit_settings[_form]': '1',
        'relkit_settings[limit]': s['limit'], 'relkit_settings[rss_limit]': s['rss_limit'], 'relkit_settings[threshold]': s['threshold'],
        'relkit_settings[weight][title]': 'consider', 'relkit_settings[weight][body]': 'consider',
        'relkit_settings[weight][tax][category]': 'consider_extra', 'relkit_settings[weight][tax][post_tag]': 'consider',
        'relkit_settings[weight][tax][genre]': 'require_one',
        'relkit_settings[include_post_type][]': ['post', 'page', 'book'], 'relkit_settings[same_post_type]': '1',
        'relkit_settings[auto_display_post_types][]': ['post', 'book'], 'relkit_settings[exclude_ids]': s['exclude'],
        'relkit_settings[order]': s['order'], 'relkit_settings[template]': 'list',
        'relkit_settings[rest_api_display]': '1', 'relkit_settings[compat]': '1', 'relkit_settings[rss_excerpt_display]': '1',
        'relkit_settings[before_related]': s['before_related'], 'relkit_settings[after_related]': s['after_related'],
        'relkit_settings[before_title]': s['before_title'], 'relkit_settings[after_title]': s['after_title'],
        'relkit_settings[no_results]': s['no_results'], 'relkit_settings[rest_api_cache_time]': s['rest_api_cache_time'],
    }
    form.update(overrides)
    return client.req('/wp-admin/options.php', form, raw=True)


code, _ = save_form({})
after = settings()
same = {k: (before[k], after[k]) for k in ('weight', 'require_tax', 'exclude', 'threshold', 'limit', 'include_post_type', 'cross_relate', 'auto_display_post_types', 'order') if before[k] != after[k]}
check('saving the form unchanged keeps the imported settings', code in (200, 302) and not same, same)

save_form({'relkit_settings[limit]': '999', 'relkit_settings[threshold]': '-4', 'relkit_settings[template]': '../../wp-config.php', 'relkit_settings[order]': 'ID; DROP TABLE wp_posts', 'relkit_settings[before_related]': '<h3>Read more</h3><script>alert(1)</script><ol>'})
s = settings()
check('bad input is clamped or rejected', s['limit'] == 100 and float(s['threshold']) == 0.1 and s['template'] is False and s['order'] == before['order'], {k: s[k] for k in ('limit', 'threshold', 'template', 'order')})
check('HTML settings are filtered (no script)', '<script' not in s['before_related'] and '<h3>Read more</h3>' in s['before_related'], s['before_related'])
code, text = save_form({'relkit_settings[limit]': '2'}, nonce_value='deadbeef00')
check('settings save with a bad nonce is refused', settings()['limit'] == 100 and code in (403, 200) and ('link you followed has expired' in text or code == 403), code)
code, text = save_form({'relkit_settings[limit]': '2'}, client=editor)
check('editor cannot save settings', settings()['limit'] == 100, code)
save_form({'relkit_settings[limit]': str(before['limit']), 'relkit_settings[threshold]': str(before['threshold']), 'relkit_settings[before_related]': before['before_related']})
s = settings()
check('settings restored', s['limit'] == before['limit'] and float(s['threshold']) == float(before['threshold']), s['limit'])

# ------------------------------------------------------------ front end
p1 = posts[1]
link = php("echo wp_json_encode( get_permalink( %d ) );" % p1)
html = visitor.req(link)
m = re.search(r'<div class="relkit relkit-related relkit-related-website yarpp yarpp-related yarpp-related-website[^"]*">(.*?)\n</div>', html, re.S)
check('single post shows the related list with old and new classes', m is not None, html[-800:])
expected = related_ids(p1)[: before['limit']]
shown = [php("echo url_to_postid( '%s' );" % h) for h in re.findall(r'href="([^"]+)"', m.group(1))] if m else []
check('visitor sees the same posts as yarpp_get_related()', shown == expected, (shown, expected))
check('visitors do not see scores', m is not None and '<abbr' not in m.group(1))
check('admins see the score in an abbr', '<abbr title=' in admin.req(link))
hidden = posts[3]
check('post flagged in YARPP shows no list', 'relkit-related' not in visitor.req(php("echo wp_json_encode( get_permalink( %d ) );" % hidden)))

# ------------------------------------------------------------ REST
code, data, hdr = rest(visitor, '/related-kit/v1/related/%d' % p1)
check('REST related-kit/v1 lists related posts with scores', code == 200 and [d['id'] for d in data] == related_ids(p1, {'limit': before['limit']}) and all('score' in d for d in data), (code, str(data)[:200]))
code, data2, _ = rest(visitor, '/yarpp/v1/related/%d' % p1)
check('REST yarpp/v1 alias returns the same', code == 200 and data2 == data)
code, data, _ = rest(visitor, '/related-kit/v1/related/999999')
check('REST unknown id -> 404', code == 404, code)
draft = posts[20]
code, data, _ = rest(visitor, '/related-kit/v1/related/%d' % draft)
check('REST draft as visitor -> 401', code == 401, code)
pw = posts[12]
code, _, _ = rest(visitor, '/related-kit/v1/related/%d' % pw)
check('REST password post without password -> 401 (as YARPP)', code == 401, code)
code, _, _ = rest(visitor, '/related-kit/v1/related/%d?password=secret' % pw)
check('REST password post with password -> 200', code == 200, code)
for bad in ('0', '21', 'abc'):
    code, _, _ = rest(visitor, '/related-kit/v1/related/%d?limit=%s' % (p1, bad))
    check('REST limit=%s -> 400' % bad, code == 400, code)
code, data, _ = rest(visitor, '/related-kit/v1/related/%d?limit=2' % p1)
check('REST limit=2 returns 2', code == 200 and len(data) == 2, code)

# ------------------------------------------------------------ per-post switch (REST meta)
en = rest_nonce(editor)
code, data, _ = rest(editor, '/wp/v2/posts/%d' % p1, 'POST', {'meta': {'_relkit_hide': True}}, en)
check('editor can switch the list off on a post', code == 200 and data['meta']['_relkit_hide'] is True, (code, str(data)[:200]))
check('list is gone on that post', 'relkit-related' not in visitor.req(link))
code, data, _ = rest(editor, '/wp/v2/posts/%d' % p1, 'POST', {'meta': {'_relkit_hide': False}}, en)
check('and back on', code == 200 and 'relkit-related' in visitor.req(link), code)
an = rest_nonce(author)
code, data, _ = rest(author, '/wp/v2/posts/%d' % p1, 'POST', {'meta': {'_relkit_hide': True}}, an)
check("author cannot change another author's post", code in (401, 403), code)
code, _, _ = rest(editor, '/wp/v2/posts/%d' % p1, 'POST', {'meta': {'_relkit_hide': True}}, 'bad-nonce')
check('REST meta change with a bad nonce is refused', code in (401, 403), code)

# ------------------------------------------------------------ block
code, data, _ = rest(editor, '/wp/v2/block-renderer/related-kit/related?context=edit&post_id=%d&attributes[headingLevel]=3&attributes[heading]=Keep%%20reading&attributes[limit]=3' % p1, 'GET', None, en)
rendered = data.get('rendered', '') if isinstance(data, dict) else ''
check('block preview renders in the editor', code == 200 and '<h3 id="relkit-heading-' in rendered and 'Keep reading' in rendered and rendered.count('<li class="relkit-block-item">') == 3, (code, rendered[:300]))
check('block output is a labelled section with a list', re.search(r'<section [^>]*aria-labelledby="relkit-heading-[^"]+"', rendered) is not None and '<ul class="relkit-block-list">' in rendered)
code, data, _ = rest(subscriber, '/wp/v2/block-renderer/related-kit/related?context=edit&post_id=%d' % p1, 'GET', None, rest_nonce(subscriber))
check('subscriber cannot use the block preview', code in (401, 403), code)
thumbs = php("$GLOBALS['post'] = get_post( %d ); echo wp_json_encode( do_blocks( '<!-- wp:related-kit/related {\"template\":\"thumbnails\",\"limit\":3,\"referenceId\":%d} /-->' ) );" % (posts[2], posts[2]))
check('thumbnail layout uses empty alt text on images', 'relkit-block-grid' in thumbs and 'alt=""' in thumbs and 'alt="Default' not in thumbs, thumbs[:300])
legacy = visitor.req(php("echo wp_json_encode( get_permalink( %d ) );" % ids['block']))
check('legacy YARPP block in content still renders', 'yarpp-related-block' in legacy)
sc = visitor.req(php("echo wp_json_encode( get_permalink( %d ) );" % ids['shortcode']))
check('[yarpp] shortcode in content still renders', 'yarpp-related-shortcode' in sc and '[yarpp' not in sc)

# ------------------------------------------------------------ shortcode bad input
out = php("echo wp_json_encode( do_shortcode( '[related_kit reference_id=\"%d\" limit=\"abc\" template=\"../../../wp-config.php\"]' ) );" % p1)
check('shortcode ignores bad limit and template path', 'relkit-template-list' in out and 'DB_PASSWORD' not in out, out[:200])
out = php("echo wp_json_encode( do_shortcode( '[related_kit reference_id=\"999999\"]' ) );")
check('shortcode with unknown reference prints only a comment', out.startswith('<!--') and 'relkit-related' not in out, out)
out = php("echo wp_json_encode( do_shortcode( '[related_kit reference_id=\"%d\" before_related=\"<script>x</script>\"]' ) );" % p1)
check('shortcode attribute HTML is escaped', '<script>' not in out, out[:200])

# ------------------------------------------------------------ tools and permissions
tools = admin.req('/wp-admin/options-general.php?page=related-kit&tab=tools')
tnonce = admin.find(r'name="_wpnonce" value="([0-9a-f]+)"', tools)
code, _ = admin.req('/wp-admin/admin-post.php', {'action': 'relkit_tools', 'do': 'clear_cache', '_wpnonce': tnonce}, raw=True)
check('clear cache empties the table', php("echo wp_json_encode( RelKit_Cache::stats() );")['pairs'] == 0, code)
code, _ = admin.req('/wp-admin/admin-post.php', {'action': 'relkit_tools', 'do': 'build_cache', '_wpnonce': tnonce}, raw=True)
st = php("echo wp_json_encode( RelKit_Cache::stats() );")
check('build cache works out a batch', st['references'] >= 40, st)
code, _ = admin.req('/wp-admin/admin-post.php', {'action': 'relkit_tools', 'do': 'clear_cache', '_wpnonce': 'bad'}, raw=True)
check('tools with a bad nonce are refused', code == 403 and php("echo wp_json_encode( RelKit_Cache::stats() );")['pairs'] > 0, code)
code, _ = editor.req('/wp-admin/admin-post.php', {'action': 'relkit_tools', 'do': 'clear_cache', '_wpnonce': tnonce}, raw=True)
check('editor cannot use tools', code == 403, code)
code, _ = admin.req('/wp-admin/admin-post.php', {'action': 'relkit_tools', 'do': 'nonsense', '_wpnonce': tnonce}, raw=True)
check('unknown tool action -> 400', code == 400, code)

# ------------------------------------------------------------ cache invalidation
target = posts[17]  # Coding
before_list = related_ids(target)
terms = php("echo wp_json_encode( array( 'cats' => wp_get_post_categories( %d ), 'tags' => wp_list_pluck( wp_get_post_tags( %d ), 'name' ) ) );" % (target, target))
title = php("echo wp_json_encode( get_the_title( %d ) );" % target)
body = php("echo wp_json_encode( wp_strip_all_tags( get_post_field( 'post_content', %d ) ) );" % target)
new_id = int(cli('post', 'create', '--post_title=%s again' % title, '--post_content=%s' % body, '--post_status=publish', '--porcelain'))
cli('post', 'term', 'set', str(new_id), 'category', *[str(c) for c in terms['cats']], '--by=id')
cli('post', 'term', 'set', str(new_id), 'post_tag', *terms['tags'])
after_list = related_ids(target)
check('a new matching post enters an older post\'s list', new_id in after_list and new_id not in before_list, (before_list, after_list, new_id))
cli('post', 'update', str(new_id), '--post_status=draft')
check('an unpublished post leaves the list', new_id not in related_ids(target), related_ids(target))
cli('post', 'update', str(new_id), '--post_status=publish')
check('re-published post is back', new_id in related_ids(target))
cli('post', 'term', 'set', str(new_id), 'category', str(php("echo wp_json_encode( get_cat_ID( 'Archive' ) );")), '--by=id')
check('moving it to an excluded category removes it', new_id not in related_ids(target), related_ids(target))
cli('post', 'delete', str(new_id), '--force')
check('deleted post leaves no cache rows', php("global $wpdb; echo wp_json_encode( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %%i WHERE related_id = %%d OR reference_id = %%d', RelKit_Cache::table(), %d, %d ) ) );" % (new_id, new_id)) == 0)

# ------------------------------------------------------------ query plan
plan = php("RelKit_Engine::compute( %d, array(), 5 ); global $wpdb; echo wp_json_encode( $wpdb->get_results( 'EXPLAIN ' . RelKit_Engine::$last_sql, ARRAY_A ) );" % target)
scan = [r for r in plan if r.get('table') == 'p' and (r.get('type') or '').upper() == 'ALL']
check('relevance query does not scan the posts table', not scan, json.dumps(plan)[:600])
print('   EXPLAIN:', '; '.join('%s/%s/%s' % (r.get('table'), r.get('type'), r.get('key')) for r in plan))

# ------------------------------------------------------------ imports
cli('option', 'update', 'crp_settings', json.dumps({'limit': 7, 'post_types': 'post', 'same_post_type': True, 'daily_range': 30, 'show_excerpt': True, 'excerpt_length': 12, 'add_to': 'single', 'title': '<h2>You might like</h2>', 'weight_title': 10, 'match_content': True, 'weight_content': 0, 'exclude_cat_slugs': 'archive'}), '--format=json')
crp_md5 = cli('eval', "echo md5( maybe_serialize( get_option( 'crp_settings' ) ) );")
imp = admin.req('/wp-admin/options-general.php?page=related-kit&tab=import')
check('import tab previews Contextual Related Posts settings', 'Import from Contextual Related Posts' in imp and 'limit' in imp)
inonce = admin.find(r'name="_wpnonce" value="([0-9a-f]+)"', imp)
snapshot_before_crp = settings()
admin.req('/wp-admin/admin-post.php', {'action': 'relkit_tools', 'do': 'import_crp', '_wpnonce': inonce}, raw=True)
s = settings()
check('CRP import maps settings', s['limit'] == 7 and s['recent'] == '30 day' and s['show_excerpt'] is True and s['include_post_type'] == 'post' and s['before_related'] == '<h2>You might like</h2><ol>' and s['exclude'] != '', {k: s[k] for k in ('limit', 'recent', 'include_post_type', 'before_related', 'exclude')})
check('CRP settings left unchanged', cli('eval', "echo md5( maybe_serialize( get_option( 'crp_settings' ) ) );") == crp_md5)
cli('option', 'update', 'relkit_settings', json.dumps(snapshot_before_crp), '--format=json')
cli('option', 'delete', 'crp_settings')
check('import log records both imports', [e['source'] for e in json.loads(cli('option', 'get', 'relkit_import_log', '--format=json'))] == ['yarpp', 'crp'])

# Imported values are cleaned one by one, whatever the other plugin stored.
cleaned = php('''
$keep = array( get_option( "relkit_settings" ), get_option( "widget_relkit_yarpp_compat" ), get_option( "relkit_import_log" ) );
update_option( "yarpp", array( "before_related" => "<h3 onclick=\\"x()\\">Hi</h3><script>alert(1)</script><ol>", "no_results" => array( "x" ), "thumbnails_default" => "javascript:alert(1)", "order" => "score DESC; DROP TABLE x", "template" => "../../wp-config.php", "recent" => "3 month<b>", "exclude" => "5,x,7", "include_post_type" => "post,<b>page</b>", "weight" => array( "title" => "2", "body" => "x", "evil" => 1, "tax" => array( "category" => "3", "post_tag" => "<b>" ) ), "limit" => "6" ) );
update_option( "widget_yarpp_widget", array( 2 => array( "title" => "A<script>alert(1)</script>", "template" => false, "bad" => array( 1 ) ), "_multiwidget" => 1 ) );
RelKit_Import::import_yarpp( false );
$out = array( get_option( "relkit_settings" ), get_option( "widget_relkit_yarpp_compat" ), $keep[0]["order"], $keep[0]["no_results"] );
update_option( "relkit_settings", $keep[0] );
false === $keep[1] ? delete_option( "widget_relkit_yarpp_compat" ) : update_option( "widget_relkit_yarpp_compat", $keep[1] );
update_option( "relkit_import_log", $keep[2] );
delete_option( "yarpp" );
delete_option( "widget_yarpp_widget" );
RelKit_Cache::flush();
echo wp_json_encode( $out );
''')
cs, cw = cleaned[0], cleaned[1]
check('imported settings are cleaned value by value', '<script' not in cs['before_related'] and 'onclick' not in cs['before_related'] and '<h3>Hi</h3>' in cs['before_related'] and cs['no_results'] == cleaned[3] and cs['thumbnails_default'] == '' and cs['order'] == cleaned[2] and '/' not in cs['template'] and cs['recent'] == '3 day' and cs['exclude'] == '5,7' and '<' not in cs['include_post_type'] and cs['weight'] == {'title': 2, 'tax': {'category': 3}} and cs['limit'] == 6, {k: cs[k] for k in ('before_related', 'no_results', 'thumbnails_default', 'order', 'template', 'recent', 'exclude', 'include_post_type', 'weight', 'limit')})
check('imported widgets are cleaned value by value', cw['2'] in ({'title': 'A', 'template': False}, {'title': 'Aalert(1)', 'template': False}) and cw['_multiwidget'] == 1, cw)
check('settings are back after the import test', settings()['limit'] == snapshot_before_crp['limit'])

# ------------------------------------------------------------ search indexes
cli('db', 'query', "ALTER TABLE wp_posts DROP INDEX yarpp_title, DROP INDEX yarpp_content")
php("RelKit_Engine::fulltext( true ); RelKit_Cache::flush(); echo 1;")
no_ft = related_ids(posts[1])
page = admin.req('/wp-admin/options-general.php?page=related-kit')
check('missing indexes are explained on the settings screen', 'search indexes it needs do not exist yet' in page)
tools = admin.req('/wp-admin/options-general.php?page=related-kit&tab=tools')
tnonce = admin.find(r'name="_wpnonce" value="([0-9a-f]+)"', tools)
code, text = admin.req('/wp-admin/admin-post.php', {'action': 'relkit_tools', 'do': 'create_indexes', '_wpnonce': tnonce}, raw=True)
ft = php("echo wp_json_encode( RelKit_Engine::fulltext( true ) );")
check('create indexes adds relkit_title and relkit_content', ft == {'title': 'relkit_title', 'body': 'relkit_content'} and 'Search indexes created' in text, (ft, code))
yarpp_snap = json.load(open(os.path.join(HERE, 'results', '%s-1-yarpp.json' % ('A' if ENV == 'test' else 'B')), encoding='utf-8'))
yarpp_list = [x[0] for k, v in yarpp_snap['posts'].items() if k.startswith('%d ' % posts[1]) for x in v['related']]
check("with Related Kit's own indexes the list equals YARPP's original list", related_ids(posts[1]) == yarpp_list, (related_ids(posts[1]), yarpp_list))

# ------------------------------------------------------------ compatibility switch
save_form({'relkit_settings[compat]': ''})
check('compatibility can be switched off', settings()['compat'] is False)
out = visitor.req(php("echo wp_json_encode( get_permalink( %d ) );" % ids['shortcode']))
code, _, _ = rest(visitor, '/yarpp/v1/related/%d' % p1)
check('with compatibility off, [yarpp] and yarpp/v1 are not provided', '[yarpp limit' in out and code == 404, code)
check('with compatibility off, output has no yarpp classes', 'class="yarpp' not in visitor.req(link) and 'relkit-related' in visitor.req(link))
save_form({})
check('compatibility back on', settings()['compat'] is True)

# ------------------------------------------------------------ debug.log
log = cli('eval', "$f = WP_CONTENT_DIR . '/debug.log'; echo file_exists( $f ) ? implode( '', array_slice( file( $f ), %d ) ) : '';" % log_start)
check('no new debug.log lines during the tests', log.strip() == '', log[:800])

# ------------------------------------------------------------ switching back to YARPP
# After the debug.log check, because YARPP writes its own notices there.
# WordPress includes the plugin being activated after active plugins have loaded; Related Kit must not
# have declared yarpp_* functions by then, or YARPP would stop with "Cannot redeclare".
dc = ['docker', 'compose', '-f', os.path.join(HERE, 'docker-compose.%s.yml' % ENV), 'exec', '-T', 'cli', 'wp', '--path=/var/www/html']
r = subprocess.run(dc + ['plugin', 'install', '/src/yet-another-related-posts-plugin.5.30.11.zip', '--activate'], capture_output=True, text=True, encoding='utf-8')
is_active = subprocess.run(dc + ['plugin', 'is-active', 'yet-another-related-posts-plugin'], capture_output=True).returncode == 0
print('   wp plugin install --activate: exit %d, stdout tail %r, stderr %r' % (r.returncode, r.stdout[-160:], r.stderr[-300:]))
check('YARPP can be installed and activated with WP-CLI while Related Kit is active', is_active and r.returncode == 0 and 'Cannot redeclare' not in r.stdout + r.stderr, r.returncode)
check('Related Kit is dormant once YARPP is active', php("echo wp_json_encode( RelKit_Guard::is_dormant() );") is True)
cli('plugin', 'deactivate', 'yet-another-related-posts-plugin')
plist = admin.req('/wp-admin/plugins.php')
href = admin.find(r'href="(plugins\.php\?action=activate&amp;plugin=yet-another-related-posts-plugin%2Fyarpp\.php[^"]+)"', plist)
code, text = admin.req('/wp-admin/' + href.replace('&amp;', '&'), raw=True)
active = subprocess.run(dc + ['plugin', 'is-active', 'yet-another-related-posts-plugin'], capture_output=True).returncode == 0
check('YARPP can be activated from the Plugins screen while Related Kit is active', active and 'Related Kit is paused' in text, (code, text[-300:]))
check('paused notice only on the Dashboard and Plugins screens', 'Related Kit is paused' in admin.req('/wp-admin/index.php') and not any('Related Kit is paused' in admin.req('/wp-admin/' + p) for p in ('users.php', 'edit.php', 'options-general.php')))
cli('plugin', 'uninstall', 'yet-another-related-posts-plugin', '--deactivate')

# ------------------------------------------------------------ a site that never had YARPP
NAMES = '''$f = array(); foreach ( array( 'yarpp_related', 'yarpp_get_related', 'yarpp_related_exist', 'related_posts', 'related_pages', 'related_entries', 'related_posts_exist', 'the_score', 'get_the_score' ) as $n ) { if ( function_exists( $n ) ) { $f[] = $n . '()'; } }
if ( isset( $GLOBALS['yarpp'] ) ) { $f[] = '$yarpp'; } if ( shortcode_exists( 'yarpp' ) ) { $f[] = '[yarpp]'; } if ( WP_Block_Type_Registry::get_instance()->is_registered( 'yarpp/yarpp-block' ) ) { $f[] = 'block'; }
global $wp_widget_factory; foreach ( $wp_widget_factory->widgets as $w ) { if ( 'yarpp_widget' === $w->id_base ) { $f[] = 'widget'; } }
if ( preg_grep( '#^/yarpp/#', array_keys( rest_get_server()->get_routes() ) ) ) { $f[] = 'yarpp/v1'; } if ( has_image_size( 'yarpp-thumbnail' ) ) { $f[] = 'image size'; } echo wp_json_encode( $f );'''
cli('option', 'delete', 'yarpp')
cli('option', 'delete', 'relkit_settings')
first = php(NAMES)
second = php(NAMES)
check("without YARPP's settings, none of YARPP's names are defined (first and later requests)", first == [] and second == [] and settings()['compat'] is False, (first, second))
out = visitor.req(link)
check('without YARPP, output has no yarpp classes', 'yarpp' not in out.lower())
cli('eval', "delete_option( 'relkit_settings' ); update_option( 'yarpp', array( 'threshold' => 1 ) );")  # one request: each one creates the settings when missing
first = php(NAMES)
check("with YARPP's settings, its names work from the first request on", 'yarpp_related()' in first and '[yarpp]' in first and '$yarpp' in first and 'widget' in first and settings()['compat'] is True, first)

passed = sum(1 for _, ok in results if ok)
print('\n%d/%d passed' % (passed, len(results)))
sys.exit(0 if passed == len(results) else 1)
