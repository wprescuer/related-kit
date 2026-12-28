# Related Kit 1.0.0: notes for a plugin reviewer

These notes are kept in the source repository only, not in the plugin zip. They answer the question a reviewer is most likely to ask: why the code has inline `phpcs:ignore` comments.

## Summary

- Plugin Check 2.2.0, all categories (as the Tools › Plugin Check screen runs it), reports 0 errors and 0 warnings. See `EVIDENCE.md` §3.
- That result depends on **54 inline suppression lines** (50 `phpcs:ignore` and four `phpcs:disable`) covering **19 sniff codes**, in 11 of the plugin's PHP files.
- Every suppression names the exact sniff and gives its reason after ` -- ` on the same line. None is a blanket `phpcs:ignore` without a sniff code, and there is no `phpcs:ignoreFile`.
- To list them: `grep -rn "phpcs:" plugin/related-kit --include=*.php`.

## By category

### 1. YARPP's public hook names (16 lines)

`WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound`

- Where:
  - `class-relkit-engine.php`: 208, 414, 494, 514, 519, 552, 569
  - `class-relkit-plugin.php`: 91
  - `class-relkit-render.php`: 37, 67, 81, 352, 651
  - `class-relkit-rest.php`: 35
  - `class-relkit-widget.php`: 87, 254
- 13 of these lines fire YARPP's public filters, so that themes and snippets written for YARPP keep working after the switch: `yarpp_map_post_types`, `yarpp_post_ids_to_exclude`, `yarpp_title_keywords`, `yarpp_body_keywords`, `yarpp_keywords_overused_words`, `yarpp_extract_keywords`, `yarpp_add_image_size`, `yarpp_content_priority`, `yarpp_enqueue_related_style`, `yarpp_enqueue_thumbnails_style`, `yarpp_results`, `noyarpp` and `yarpp_rest_api_get_related_posts_args_limit_maximum`.
- The other 3 are WordPress core filters that the sniff flags as well: `the_content` (`class-relkit-engine.php`:514, used to get the filtered body for keyword extraction, as YARPP does) and `widget_title` (`class-relkit-widget.php`:87 and 254, called with core's three arguments).
- Each YARPP filter call sits next to Related Kit's own `relkit_` filter, and runs only while the compatibility setting is on (`RelKit_Plugin::compat()`). The setting is off by default; it is switched on when YARPP's settings are found on the site and imported.
- Related, `WordPress.NamingConventions.PrefixAllGlobals` in `compat-yarpp.php`:10. That file declares YARPP's public functions (`yarpp_related()`, `related_posts()`, `the_score()` …) on purpose. It is loaded only when compatibility is on (sites that used YARPP) and YARPP is not loaded. On a site that never had YARPP none of these names exist; a functional test checks this. During a request that activates YARPP, Related Kit stays dormant, so the names never clash (`RelKit_Guard::yarpp_being_activated()`).

### 2. Direct database queries (17 lines)

`WordPress.DB.DirectDatabaseQuery.DirectQuery` and `NoCaching`

- 11 are in `class-relkit-cache.php`, on Related Kit's own table `{prefix}relkit_cache`. There is no WordPress API for a custom table.
  - Reads go through the object cache, keyed on `wp_cache_get_last_changed( 'relkit' )`.
  - Admin statistics and the reverse lookup used for invalidation must be fresh, so they are not cached.
- 5 are in `class-relkit-engine.php`:
  - `SHOW INDEX` (stored in the `relkit_fulltext` option);
  - two `ALTER TABLE … ADD FULLTEXT`, run only when an admin clicks "Create search indexes";
  - dropping only Related Kit's own two indexes on uninstall;
  - the relevance query itself (see §4).
- 1 is in `class-relkit-import.php`:88: a one-off read of YARPP's per-post flags during import. It also carries `SlowDBQuery.slow_db_query_meta_key` / `meta_value`.

### 3. Schema changes (5 lines)

`WordPress.DB.DirectDatabaseQuery.SchemaChange`

- `class-relkit-cache.php`: 183 (empty Related Kit's own table) and 229 (drop it on uninstall).
- `class-relkit-engine.php`: 259 and 265 (add a FULLTEXT index, only on an explicit admin action), and 285 (drop only `relkit_title` / `relkit_content`, and only if Related Kit created them).

YARPP's own indexes and tables are never altered or dropped.

### 4. Prepared SQL (5 lines)

`WordPress.DB.PreparedSQL.NotPrepared`, `InterpolatedNotPrepared`, `PreparedSQLPlaceholders.UnfinishedPrepare` / `ReplacementsWrongNumber`, and `PluginCheck.Security.DirectDB.UnescapedDBParameter`

- `class-relkit-engine.php`:432, the relevance query. It is assembled from fragments, each one of:
  - `$wpdb->prepare()`;
  - `absint()` on integer lists;
  - `quote()`, which is `$wpdb->prepare( '%s' )`;
  - a fixed string.

  The sniff cannot follow a query built in steps. The date filter uses a literal SQL string per unit (day / week / month) rather than interpolating the unit.
- `class-relkit-cache.php`:158 and 218: `IN (%d,…)` / `IN (%s,…)` placeholder lists built to the length of the replacements array.
- `class-relkit-cache.php`:143 and 220 execute a statement that was prepared on the line above.

### 5. Output not escaped (8 lines)

`WordPress.Security.EscapeOutput.OutputNotEscaped`

- `class-relkit-widget.php`: 88, 90, 92, 93, 266. These are `$args['before_widget']`, `before_title`, `after_title` and `after_widget`, the theme's own widget markup, printed as every core widget prints it. The title inside it is escaped. The list comes from `RelKit_Render`.
- `class-relkit-render.php`:437 and 719: HTML built by the render class.
  - Titles and links inside it are escaped where they are built.
  - The wrapper snippets (`before_related`, `before_title` …) are admin settings, saved through `wp_kses_post()`: by the settings sanitize callback, and by `RelKit_Settings::clean()` for values imported from YARPP or Contextual Related Posts.
- `class-relkit-admin.php`:222: a fixed attribute string from the same class.

### 6. Nonce verification on read-only input (4 lines)

`WordPress.Security.NonceVerification.Recommended` / `Missing`

- `class-relkit-admin.php`:133 (which tab to show) and 165 (a message code, mapped to fixed strings).
- `class-relkit-settings.php`:408: it only checks whether the request is an `options.php` post. `options.php` has already verified the nonce.
- `class-relkit-guard.php`:44–55 (`phpcs:disable` / `enable`): it reads the name of the plugin being activated to decide whether to stay dormant. Nothing is changed there, and WordPress core verifies the activation's capability and nonce.

The two state-changing handlers (`admin-post.php?action=relkit_tools` and `relkit_deactivate_conflict`) do check the capability and call `check_admin_referer()`.

### 7. Settings key named "exclude" (3 lines)

`WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude`

- `class-relkit-settings.php`: 81 and 530, `class-relkit-import.php`: 242. The sniff looks for the `exclude` argument of `get_posts()`. Here `exclude` is the name of a setting (excluded term IDs), kept from YARPP so that its settings can be copied. No query receives it as an argument.

### 8. Others (5 lines)

- `WordPress.WP.GlobalVariablesOverride.Prohibited`, `class-relkit-render.php`: 424, 431, 433. While a template runs, the global `$wp_query` / `$post` are swapped for the related-posts loop, as YARPP does, so that `the_title()` and the like work in theme templates. They are restored straight after.
- `WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase`, `class-relkit-render.php`:507: `$reference_ID` is the variable name existing YARPP templates use.
- `WordPress.WP.AlternativeFunctions.strip_tags_strip_tags`, `class-relkit-engine.php`:576: YARPP extracts keywords after `strip_tags()`. Using `wp_strip_all_tags()` would also drop `<script>`/`<style>` content and change the keyword set, and so the related lists.

## Other points a reviewer may raise

- **RSS and bbPress display.** The settings and display code for feeds and bbPress topics are kept from YARPP, but the test runs did not cover that output (`EVIDENCE.md`, "Not tested"). If asked, say so.
- **Multisite.** The uninstaller loops over sites, but multisite was not part of the test runs.
- **Stop-word lists** (`includes/stopwords/`) are YARPP's, converted to `return array( … );` files with an `ABSPATH` guard. Only English was exercised in tests.
