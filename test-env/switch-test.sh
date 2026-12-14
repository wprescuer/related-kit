#!/usr/bin/env bash
# Zero-loss switch test: YARPP 5.30.11 -> Related Kit, then YARPP uninstalled.
# Usage: ./switch-test.sh test|legacy   (environment freshly installed and seeded)
set -u
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
ENV=$1; PORT=$([ "$ENV" = test ] && echo 8095 || echo 8096); P=$([ "$ENV" = test ] && echo A || echo B)
DC="docker compose -f docker-compose.$ENV.yml"
C="$DC exec -T cli wp --path=/var/www/html"
BASE=http://localhost:$PORT
mkdir -p results
# FULLTEXT relevance depends on the number of rows in wp_posts, and admin visits add auto-drafts.
# Before each snapshot: remove auto-drafts and empty both relevance caches, so both plugins score the same table.
prep() { ids=$($C post list --post_type=any --post_status=auto-draft --format=ids); [ -n "$ids" ] && $C post delete $ids --force >/dev/null; $C eval 'global $wpdb; foreach ( array( "yarpp_related_cache", "relkit_cache" ) as $t ) { if ( $wpdb->get_var( "SHOW TABLES LIKE \"{$wpdb->prefix}$t\"" ) ) { $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}$t" ); } }'; }
snap() { prep; $C eval-file /tests/snapshot.php > results/$P-$1.json 2>results/$P-$1.err; python -I http_snap.py results/$P-$1.json; }
echo "== $P: WordPress $($C core version), PHP $($C eval 'echo PHP_VERSION;'), DB $($DC exec -T db mariadb -uwp -pwp -N -e 'select version()' wp)"
$C plugin install /src/yet-another-related-posts-plugin.5.30.11.zip --activate | tail -1
python -I - "$BASE" <<'PY'
import sys; sys.path.insert(0, '.')
from wpclient import WP
WP(sys.argv[1]).req('/wp-admin/options-general.php?page=yarpp')  # YARPP sets up its table and indexes on admin requests
PY
ARCHIVE_TT=$($C term get category archive --by=slug --field=term_taxonomy_id)
python -I yarpp_config.py $BASE $ARCHIVE_TT
HIDDEN=$($C eval '$i=get_option("relkit_test_ids"); echo $i["posts"][3];')
$C post meta update $HIDDEN yarpp_meta '{"yarpp_display_for_this_post":0}' --format=json | tail -1
$C widget add yarpp_widget test-sidebar 1 --heading="Read next" --template=false | tail -1
echo "yarpp option: $($C option get yarpp --format=json | python -I -c 'import json,sys; d=json.load(sys.stdin); print({k:d[k] for k in ("threshold","limit","rss_limit","weight","require_tax","exclude","cross_relate","include_post_type","include_sticky_posts","template","auto_display_post_types")})')"
echo "hidden post: $HIDDEN"
snap 1-yarpp
BOOK=$($C post list --post_type=book --orderby=ID --order=ASC --posts_per_page=1 --format=ids)
echo "YARPP REST over HTTP for book $BOOK (in-process snapshots reuse YARPP's first posts controller, so books show [] there): $(curl -s $BASE/wp-json/yarpp/v1/related/$BOOK | python -I -c 'import json,sys; print([[i["id"], round(i["score"],4)] for i in json.load(sys.stdin)])')"
$C plugin activate related-kit | tail -1
snap 2-both-active
echo "dormant: $($C eval 'echo RelKit_Guard::is_dormant() ? "yes" : "no";'), relkit_settings: $($C option get relkit_settings >/dev/null 2>&1 && echo present || echo absent), the_content hook: $($C eval 'echo has_filter("the_content", array("RelKit_Render","the_content")) ? "registered" : "none";')"
python -I diff_snap.py results/$P-1-yarpp.json results/$P-2-both-active.json active yarpp_option yarpp_option_md5 && echo "-> outputs unchanged while dormant"
LOGSTART=$($DC exec -T wp bash -c 'wc -l < /var/www/html/wp-content/debug.log 2>/dev/null || echo 0' | tr -d '\r')
python -I guard_switch.py $BASE
echo "active after switch: $($C plugin list --status=active --field=name | tr '\n' ' ')"
echo "import log: $($C option get relkit_import_log --format=json)"
snap 3-switched
echo "-- diff YARPP vs Related Kit:"
python -I diff_snap.py results/$P-1-yarpp.json results/$P-3-switched.json active api relkit_hide_rows widget_options yarpp_option yarpp_option_md5
$C plugin uninstall yet-another-related-posts-plugin | tail -1
snap 4-yarpp-uninstalled
echo "-- diff YARPP vs Related Kit after YARPP uninstall:"
python -I diff_snap.py results/$P-1-yarpp.json results/$P-4-yarpp-uninstalled.json active api yarpp_option yarpp_option_md5 yarpp_meta_rows widget_options relkit_hide_rows
python -I - "$P" <<'PY'
import json, sys
p = sys.argv[1]
a = json.load(open('results/%s-1-yarpp.json' % p, encoding='utf-8')); b = json.load(open('results/%s-4-yarpp-uninstalled.json' % p, encoding='utf-8'))
c = json.load(open('results/%s-3-switched.json' % p, encoding='utf-8')); m = json.load(open('results/%s-2-both-active.json' % p, encoding='utf-8'))
print('-- YARPP option keys changed by YARPP itself during stage 1 (its thumbnails template sets manually_using_thumbnails):', sorted(k for k in a['yarpp_option'] if a['yarpp_option'][k] != m['yarpp_option'].get(k)))
print('-- YARPP option unchanged from dormant stage to after the switch:', m['yarpp_option_md5'] == c['yarpp_option_md5'], '| yarpp_meta rows before/after switch:', a['yarpp_meta_rows'], c['yarpp_meta_rows'])
print('-- after uninstall: yarpp_meta rows', b['yarpp_meta_rows'], '| _relkit_hide rows', b['relkit_hide_rows'], '| widget_yarpp_widget', 'deleted' if b['widget_options']['widget_yarpp_widget'] is None else 'kept', '| Related Kit widget copy present:', b['widget_options']['widget_relkit_yarpp_compat'] is not None)
ties, other = [], []
for k, v in a['posts'].items():
    w = c['posts'].get(k, {})
    if v.get('related') != w.get('related'):
        (ties if v.get('related') and w.get('related') and [x[1] for x in v['related']] == [x[1] for x in w['related']] else other).append(k)
print('-- related lists that differ: %d, of which same scores in the same order (a tie broken differently; YARPP has no tie-breaker, Related Kit uses post ID): %d, other: %s' % (len(ties) + len(other), len(ties), other))
print('-- FULLTEXT indexes before/after:', a['fulltext_indexes'], b['fulltext_indexes'])
PY
echo "-- debug.log lines written from the switch on (YARPP's own deprecation notices before it are not counted):"
$DC exec -T wp bash -c "tail -n +$((LOGSTART+1)) /var/www/html/wp-content/debug.log 2>/dev/null" | head -20
echo "(end of debug.log check; lines before activation: $LOGSTART)"
