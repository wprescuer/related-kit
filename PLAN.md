# Related Kit — fork plan (from YARPP 5.30.11)

Status: plan written before coding, 2026-12-14. Not to be submitted until the earlier forks are approved (see `gapped-plugins-research-2026-12-14.md` §3).

## 0. Name

Slugs checked against the wordpress.org plugins API on 2026-12-14.

| Option | Slug | API result |
|---|---|---|
| **Related Kit** (chosen) | `related-kit` | 404 "Plugin not found" (free). Matches the GitHub repo the user named (wprescuer/related-kit) and the series naming (Reorder Kit). |
| Related Reads | `related-reads` | 404 (free). First pick, replaced by Related Kit after the user named the repo. |
| Relevance Kit | `relevance-kit` | 404 (free). The name is less clear about what the plugin does. |
| Related Posts Kit | `related-posts-kit` | 404 (free). Very generic and close to many existing names. |
| ~~Kindred Posts~~ | `kindred-posts` | 404 but `"error":"closed"`: the slug belongs to a closed plugin, so it cannot be used. |

- Prefixes: `relkit_` (functions, options, meta, hooks), `RELKIT_` (constants), `RelKit_` (classes), and `relkit-` for CSS and JS.
- Text domain: `related-kit`.
- Block: `related-kit/related`.
- REST namespace: `related-kit/v1`.
- Author: Aamir Khan (`aamirkhanone`). Author URI and Plugin URI are both `https://aamirkhan.one/`.

Compatibility shims deliberately reuse YARPP's *public* names, because themes and post content depend on them:

- The `[yarpp]` shortcode.
- The `yarpp/yarpp-block` block.
- The `yarpp_widget` widget id_base.
- The `yarpp/v1` REST route.
- The functions `yarpp_related()`, `related_posts()`, `the_score()` and the others listed in §4.

All of these are:

- in one file (`includes/compat-yarpp.php`);
- defined only when the name is free (`function_exists` / `shortcode_exists` / registry checks);
- registered only while Related Kit is not dormant;
- switchable off with the "YARPP compatibility" setting.

The plugin name, the text and the readme never use the YARPP name except to credit the original and to explain the switch.

## 1. What the original does (YARPP 5.30.11, read from `_input/yet-another-related-posts-plugin.5.30.11`)

| Area | YARPP behaviour |
|---|---|
| Settings | Option `yarpp`: about 50 keys. These are threshold, limit, excerpt_length, recent (`"N unit"`), the before/after HTML of the built-in list, order (`score DESC`…), rss_* variants, past_only, show_excerpt, template (`false`/`thumbnails`/`yarpp-template-x.php`), show_pass_post, cross_relate, include_sticky_posts, rss_display, rss_excerpt_display, exclude (CSV of term_taxonomy_ids), include_post_type (CSV), weight `{title, body, tax:{tax=>w}}` (0/1/3), require_tax `{tax=>1|2}`, thumbnails_heading/default, auto_display_archive, auto_display_post_types, rest_api_display, thumbnail size choices, and rest_api_client_side_caching / yarpp_rest_api_cache_time. Also `yarpp_pro` (dead Pro service), `yarpp_version`, `yarpp_activated`, `yarpp_upgraded`, `yarpp_fulltext_disabled`, opt-in and review flags. |
| Algorithm | One SQL statement per reference post: `ROUND(0 + MATCH(post_content) AGAINST(body keywords)*w_body + MATCH(post_title) AGAINST(title keywords)*w_title + Σ COUNT(DISTINCT shared tt_ids in tax)*w_tax, 4) AS score`. It runs `FROM wp_posts LEFT JOIN term_relationships … WHERE post_status IN ('publish','static') [AND post_date <= ref] [AND post_password=''] [AND recent] AND post_type IN (…) AND ID NOT IN (ref[, sticky]) GROUP BY ID HAVING score >= threshold [AND no excluded term] [AND required-tax counts] ORDER BY score DESC LIMIT max(limit, rss_limit)`. **Every row of `wp_posts` is scored (full-table scan + GROUP BY)**, on every cache miss. Keywords are the 20 most frequent words of the title and of the *filtered* `the_content` of the reference post, after removing stop words (`lang/words-*.php`, chosen by the obsolete `WPLANG` constant, so `en_US` in practice). |
| Indexes | It adds FULLTEXT indexes `yarpp_title` and `yarpp_content` on **`wp_posts`** (an `ALTER TABLE`) and runs `SHOW INDEX` checks on admin requests. **Its uninstaller does not drop them.** |
| Cache | Table `wp_yarpp_related_cache (reference_ID, ID, score, date)`. A row with ID=0 means "no related". The display query is a `WP_Query` (`p` = reference) rewritten through `posts_join`/`posts_where`/`posts_orderby`/`posts_fields`/`post_limits` to join the cache, so it orders by `score DESC, ID ASC`. Args that differ from the settings (shortcode/block `limit` above the cached size, weight…) bypass the cache and run the SQL live. A `postmeta` variant exists behind a constant. |
| Invalidation | The post's own row is cleared on `transition_post_status`, and on un-publish/delete so are the posts that list it. **New or newly tagged posts never enter older posts' lists**: the code that would clear them is commented out, and `related($ref)` passes the wrong variable, so "no longer related" clean-up never runs. A settings change that affects scoring truncates the table. |
| Display | `the_content` at priority 1200 (filter `yarpp_content_priority`) on auto-display post types (singular, optionally archives; last page of paginated posts only). Also `the_content_feed`/`the_excerpt_rss` (rss_display) and `bbp_template_after_single_topic`. It is skipped when post meta `yarpp_meta['yarpp_display_for_this_post'] === 0` or the content contains `<!--noyarpp-->` (filter `noyarpp`). Output: `<div class='yarpp yarpp-related yarpp-related-{domain} [yarpp-related-none] yarpp-template-{x} [extra]'>` + template + optional "Powered by YARPP" link. |
| Templates | Built-in list (`before_related`… HTML from settings; admins also see the score in an `<abbr>`), built-in thumbnails (`<h3>heading</h3><div class="yarpp-thumbnails-horizontal"><a class='yarpp-thumbnail'>…`, default image `alt="Default Thumbnail"`), widget list, and custom `yarpp-template-*.php` files in the **child theme root only** (`STYLESHEETPATH`). Each runs in a loop on a replaced global `$wp_query`, with `the_score()` / `get_the_score()` and `$related_query`, `$reference_ID`, `$args` in scope. |
| Shortcode | `[yarpp reference_id= template= limit= recent= …]`: every attribute is passed through as a display arg (weight/require_tax may be JSON). `true`/`false` strings become booleans. Outside the loop it prints an HTML comment. |
| Block | `yarpp/yarpp-block` (dynamic, editor script registered at `init`, `wp_localize_script`, category "YARPP"). Attributes: className, reference_id, heading, limit (6), template, domain, yarpp_is_admin, yarpp_preview. In the editor it renders a demo list from random posts. |
| Widget | `YARPP_Widget`, id_base `yarpp_widget`, option `widget_yarpp_widget` (heading, template, legacy `use_template`/`template_file`/`title`/`thumbnails_heading`). Singular pages only. It is hidden from the Legacy Widget block. |
| REST | `GET yarpp/v1/related/{id}?limit=&context=&password=`: posts-controller items + `score`, optional `Expires`/`Cache-Control` headers. Permission check calls `get_post()` without a null check, so an unknown id errors instead of returning 404. |
| Theme API | `yarpp_related()`, `yarpp_related_exist()`, `yarpp_get_related()`, the deprecated `related_posts()`, `related_pages()`, `related_entries()` and `*_exist()`, `yarpp_get_option()`, `yarpp_set_option()`, `the_score()`, `get_the_score()`, global `$yarpp->display_related()` / `get_related()` / `related_exist()` / `get_option()`. Filters `yarpp_results`, `yarpp_map_post_types`, `yarpp_post_ids_to_exclude`, `yarpp_*_keywords`, `yarpp_extract_keywords`, `yarpp_keywords_overused_words`, `noyarpp`, `get_the_score`, `yarpp_enqueue_*`, `shortcode_atts_yarpp`. |
| Editor | Classic meta box "YARPP: Related Posts" (checkbox + AJAX preview) on post + auto-display types. `save_post` stores `yarpp_meta` with a nonce but **no capability check**, and also runs for revisions. |
| Phone-home | `version_info()` calls yarpp.com for update info on the settings screen. The opt-in "optin_ping" sends site data. There is also a Shareaholic deactivation survey. |
| Uninstall | Deletes `yarpp*` options **including `widget_yarpp_widget`** (sidebar widgets lose their settings), **every postmeta and usermeta whose key contains "yarpp"** (so the per-post "hide" flags go), and drops the cache table. The FULLTEXT indexes stay. |

**WP 7.x revisions problem.** A wordpress.org thread, "Disabled Visual Revisions on WordPress 7.0", reports it. In a related thread, a volunteer says WP 7.0 turns off the new Visual Revisions UI when classic meta boxes are present in the block editor. YARPP adds a classic meta box on every post. The fork must not register a classic meta box in the block editor. It uses a block-editor sidebar panel plus registered post meta instead, and keeps the meta box only for the classic editor (`__back_compat_meta_box`). To be reproduced in the browser test on WP 7.2: with YARPP active vs Related Kit active.

## 2. Competitors (sources read from `_input/`)

| Plugin | Matching | Storage | Gaps we target |
|---|---|---|---|
| Contextual Related Posts 4.7.0 (50k+, maintained, Requires WP 6.9 / PHP 7.4) | FULLTEXT (own indexes) + tax weights, recency, many options | `crp_settings`, own tables | No YARPP import; different algorithm, so lists change on switch; WP 6.9+ only |
| Related Posts for WP 3.0.1 (10k+, PHP 8.0+) | Own word-link table, manual links | Custom tables | Needs PHP 8.0 / WP 6.8; no YARPP import |
| Related Posts by Taxonomy 2.7.10 (10k+) | Taxonomy only | Options | No text matching; no import |
| Ariadne Related Posts 1.12.5 (launched 2026, "YARPP alternative") | Own signals (tag/cat overlap, Jaccard titles, BM25), background jobs | Own tables | Imports YARPP settings and keeps `[yarpp]` and the block alias, but **uses a different algorithm (lists change), has no `yarpp-template-*.php` support and no `related_posts()`/`yarpp_related()`/`$yarpp` theme API**. Pro upsell, AI embeddings via an external API in Pro |

What Related Kit must beat: be the only one where **switching from YARPP changes nothing visible**:

- the same scores and the same lists;
- the same custom templates;
- the same theme functions;
- the same shortcode, block, widget and REST route.

It must also fix YARPP's real problems: the full-table scan, stale lists, the revisions screen, phone-home, uninstall data loss, accessibility, and REST errors. It must run on WP 6.4 / PHP 7.4.

## 3. Features for 1.0.0

1. **YARPP-identical relevance**: the same weighted score (title, body, each taxonomy, required taxonomies, excluded terms, threshold, recent, past-only, password, sticky, post types, cross-relate) and the same keyword extraction and stop-word lists. Order options: score, date, title.
2. **No full-table scan**: candidates are first collected through indexes. These are posts sharing a term with the reference (`term_relationships` by `term_taxonomy_id`) and/or `MATCH … AGAINST` in the WHERE clause, which uses the FULLTEXT index. Only those candidates are scored, with the same formula. Weights are ≥ 0 and the threshold ≥ 0.1, so every post that can reach the threshold is a candidate and the result is the same. A negative weight (only possible through code) falls back to the unrestricted query.
3. **Cache with real invalidation**: own table `{prefix}relkit_cache (reference_id, related_id, score, computed)` with an index on `related_id` for reverse lookups. Settings that change scoring flush it.
   - When a post is published, updated, has its terms changed, or is unpublished or deleted: its own list is cleared, and so is every list that contains it (reverse index).
   - The lists of the posts it is now related to are cleared too, so new posts appear in older posts' lists. That set is the post's own fresh top list; tax scores are symmetric, and text scores are approximately so.
   - Entries older than 30 days (filter) are recomputed on view as a safety net.
   - Tools tab: cache status, "Clear cache", and "Build cache now" for a batch of posts (admin only, nonce).
4. **FULLTEXT indexes**: it uses any existing FULLTEXT index on `post_title` / `post_content` (e.g. YARPP's, left behind by its uninstaller). If title/body matching is on and no index exists, the settings screen explains this and offers a button to create `relkit_title` / `relkit_content`. Until then, title/body weights are skipped and a notice says so. Uninstall drops only the indexes Related Kit created, and only when "Delete data on uninstall" is ticked.
5. **Display everywhere YARPP did**: automatic after content (same priority, post types, archives, last page only), feeds, bbPress. Per-post opt-out (block-editor sidebar panel, classic meta box in the classic editor only), `<!--norelkit-->` and `<!--noyarpp-->`.
6. **Templates**: built-in list, built-in thumbnails, and custom theme templates. `related-kit-template-*.php` and `yarpp-template-*.php` are found in the child theme, then the parent theme (YARPP looked in the child theme only).
7. **Block** `related-kit/related` with a live server-side preview in the editor. Controls: heading, heading level, number of posts, template, reference post. It works in the site editor and widget areas. The legacy `yarpp/yarpp-block` keeps rendering in old content (hidden from the inserter). The editor JS is plain, readable, without a build step.
8. **Shortcodes** `[related_kit]` and `[yarpp]` (same attributes). **Widget** "Related Kit", with the legacy YARPP widget instances kept working.
9. **REST** `related-kit/v1/related/{id}` and `yarpp/v1/related/{id}`: same response, 404 for unknown ids, same permission rules (readable post, password).
10. **Accessible output**:
    - Thumbnails use `alt=""` inside links that already carry the title, so screen readers do not read the title twice. The meaningless "Default Thumbnail" alt is not used.
    - No redundant `title` tooltips.
    - A visible `:focus-visible` outline.
    - The block uses a real heading at a chosen level and a list.
    - The score `<abbr>` is admin-only, as in YARPP.
    - Admin UI: labelled controls and fieldsets.
11. **Co-existence guard**: while YARPP is loaded (`YARPP_VERSION` defined), Related Kit registers nothing except an admin notice with a nonce'd one-click "Deactivate YARPP" button (needs `activate_plugins`).
12. **Imports**:
    - From YARPP: automatic on the first non-dormant run, then re-runnable with a preview. It copies the `yarpp` option, `widget_yarpp_widget` and every `yarpp_meta` hide flag into Related Kit' own option and meta, and never changes the originals.
    - From Contextual Related Posts: a settings mapping with a preview.
13. **Private**: no external requests, no tracking, no "Powered by" link, no ads.
14. Capabilities: settings/tools `manage_options`; per-post flag `edit_post`. Filter `relkit_capability`.

Out of scope for 1.0 (stated in the readme, no promises): YARPP's `postmeta` cache mode (the setting is not needed: our table is always used), YARPP Pro / sponsored content, the opt-in data collection, and `yarpp_set_option()` writing to YARPP's option (it writes to Related Kit' settings).

## 4. Migration design (zero loss)

Principles: read-only towards YARPP; idempotent; nothing that YARPP's uninstaller deletes is needed afterwards.

1. **Detection**: YARPP is present when option `yarpp` exists. It is active when `YARPP_VERSION` is defined at `plugins_loaded`. While it is active, Related Kit is dormant.
2. **Settings**: copy `yarpp` (merged onto YARPP's defaults) into `relkit_settings`, with the same key names. Unknown keys are kept. `yarpp_rest_api_cache_time` → `rest_api_cache_time`. `promote_yarpp`/`rss_promote_yarpp` are dropped, with no "Powered by" link. Templates named `yarpp-template-*.php` keep working through the template search.
3. **Per-post flags**: every `yarpp_meta` with `yarpp_display_for_this_post = 0` → `_relkit_hide = 1` on the same post. This is read in batches through `$wpdb->prepare` + LIKE on the serialized flag, then confirmed by `maybe_unserialize`. YARPP's uninstaller deletes `yarpp_meta`, so it is copied before that. The renderer also honours a `yarpp_meta` that is still present, for posts flagged after the import while YARPP was re-activated.
4. **Widgets**: copy `widget_yarpp_widget` → `widget_relkit_yarpp_compat`. The compat widget class keeps id_base `yarpp_widget`, so the existing `sidebars_widgets` entries (`yarpp_widget-2`…) keep resolving with no change to `sidebars_widgets`. It reads and writes its own option, so YARPP's uninstaller cannot erase it.
5. **Content**: `[yarpp]` and `<!-- wp:yarpp/yarpp-block … /-->` stay in post content untouched and keep rendering through the shims.
6. **Cache**: YARPP's cache table is not read (it can be stale, see §1). Lists are recomputed with the identical formula on first view. For the switch test, the lists are compared after YARPP computed them fresh.
7. **Indexes**: YARPP's `yarpp_title`/`yarpp_content` FULLTEXT indexes are used as they are when present. They are never dropped by Related Kit.
8. **Switch back**: YARPP's option and meta are never modified, so re-activating YARPP finds its settings as they were. Changes made in Related Kit afterwards are not written back; the readme says so.
9. **Uninstall of Related Kit**: drops `{prefix}relkit_cache` and the import log. It removes settings, `_relkit_hide`, the compat widget option and its own FULLTEXT indexes only if "Delete data on uninstall" is ticked (off by default). It never touches `yarpp*` data.

## 5. Test plan (everything here must be run before it is claimed in EVIDENCE.md)

Environments (Docker Compose, project names `relkit-test` / `relkit-legacy`, ports **8095 / 8096**, run one at a time):

- **A**: `mariadb:11` + `wordpress:php8.3-apache` + `wordpress:cli-php8.3`, WordPress 7.2 (or the newest available, recorded).
- **B**: `mariadb:11` + `wordpress:php7.4-apache` + `wordpress:cli-php7.4`, `wp core download --version=6.4.5 --force --skip-content` + twentytwentyfour, debug flags via `wp config set`.

Tests:

1. `php -l` on every PHP file under PHP 7.4 and 8.3.
2. **YARPP switch (A and B)**, `switch-test.sh`:
   - Seed real content: about 40 posts with overlapping words, categories, tags and a custom taxonomy; pages; a CPT; sticky, password-protected and draft posts; posts with `[yarpp]` and the YARPP block in their content; one post flagged "don't show" through YARPP's own meta-box save.
   - Install YARPP 5.30.11 from `_input` and configure it through its own settings form over HTTP (title + body + tax weights, require_tax, exclude, threshold, limit, thumbnails, a custom template). Add a YARPP widget instance to a test sidebar.
   - Snapshot:
     - the related list per post (IDs + scores) through `yarpp_get_related`;
     - the rendered single-post HTML as a visitor (the related block extracted);
     - `[yarpp]` output, the custom template output, `related_posts()` output and the widget output;
     - block output and REST `yarpp/v1/related/{id}`.
   - Activate Related Kit with YARPP still active, then check that it is dormant (no hooks, outputs unchanged).
   - Deactivate YARPP → snapshot → diff.
   - Uninstall YARPP → snapshot → diff, and check that the widget and hide flags survive.
3. **Functional (HTTP, logged in as admin/editor/author/subscriber)**:
   - settings save and validation, tools (clear and build cache), imports with preview, the guard notice and deactivate link (nonce, capability);
   - per-post hide through REST meta (edit_post), the REST endpoints (404, password-protected, limit bounds);
   - the shortcode with bad attributes, the template path traversal attempt;
   - cache invalidation: a new post appears in an older post's list, an unpublished post disappears, a term change;
   - the no-full-scan check: `EXPLAIN` of the candidate query does not scan `wp_posts` fully.
   - Security: bad or missing nonce → rejected; subscriber/author → 403.
4. **Plugin Check** `--categories=plugin_repo,security` → 0 errors, 0 warnings, or each one justified.
5. **Browser UI** (built-in browser): the settings screen by keyboard; the block inserted, previewed and configured in the editor; the sidebar panel toggle; Visual Revisions availability with YARPP vs Related Kit on WP 7.2.
6. `wp i18n make-pot`; `debug.log` empty (only lines written during the tests count).
