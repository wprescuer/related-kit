# Related Kit 1.0.0: test evidence

This file lists only what was actually run, on 2026-12-14, 2026-12-24 and 2026-12-28, on the development machine: Windows 11, Docker Engine 29.6.2, Python 3.13.14. Raw output is in `test-env/results/`. The final runs used the plugin code that is in `dist/related-kit.zip`.

## Deliverable

- `dist/related-kit.zip`: 74,925 bytes, 38 files, top folder `related-kit/`.
- sha256 `99ea8fdba68b3b08e020b1ef9cc3a37f9751cd08ab0d3ea14083844c1451d414`. Built with `python -I build-zip.py`, which uses sorted entries and fixed timestamps, so the same sources give the same hash (two builds gave the same value).

## Pre-submission update, 2026-12-28

Audit against the second WordPress.org review of a sister plugin. Changed:

- The YARPP compatibility layer (YARPP's function names, `$yarpp`, shortcode, block, widget, REST route, CSS classes) is off by default. It is on where YARPP's settings are found, from the first request after the switch.
- Notices show only on the Dashboard, Plugins and Related Kit screens.
- The "Deactivate YARPP" button also works for a network-active YARPP, and is shown only to users who may deactivate it. Checked by hand on a multisite: a site administrator sees no button; the network administrator's click deactivated YARPP.
- Post titles in the built-in templates pass through `wp_kses_post()`; inline JSON escapes `<`.

Both environments were rebuilt and every scripted suite run: **81/81 passed** on A and on B, the switch test still shows identical related lists, and Plugin Check with all categories gives **0 errors, 0 warnings**. 12 checks are new. The same tests run against the previous code gave 77/81. The final zip was also installed and activated through the Plugins screen on a fresh WordPress 7.2 with `WP_DEBUG` and `WP_DEBUG_DISPLAY` on: no notice on any admin screen checked, on the front page or in `debug.log`, also after deleting the plugin.

## Pre-submission update, 2026-12-24

Changes after a WordPress.org review of a sister plugin, and a Plugin Check run with all categories:

- Values imported from YARPP and Contextual Related Posts, and values set through the compatibility functions, are now cleaned key by key (`RelKit_Settings::clean()`, `RelKit_Widget_Yarpp::clean_instances()`). Before, YARPP's stored values were copied as they were.
- The YARPP widget passes core's three arguments to `widget_title`. The thumbnails heading is filtered with `wp_kses_post()` where it is printed.
- The `Plugin URI` header was removed, because it was the same as the `Author URI`.
- `pc.sh` now runs all categories and fails loudly when Plugin Check did not run. The earlier `plugin_repo,security` runs did not show 3 warnings about a settings key named `exclude`. Those lines are now annotated, see `REVIEW-NOTES.md` §7.

Both environments were rebuilt from scratch and every scripted suite was run again on this code: **69/69 passed** on A and on B, and Plugin Check with all categories gave **0 errors, 0 warnings**. Three of the 69 checks are new and cover the import cleaning. On A, the first run of the new widget check failed because it expected WordPress 6.4's wording of a stripped `<script>`; WordPress 7.2 removes the script's content too. The check was corrected and A was run again in full. The browser checks in §4 were not repeated.

## Environments

Both are built from scratch by `test-env/run-all.sh`: `docker compose down -v`, then a fresh install. They were run one at a time: B first, then A.

| | A (`run-all.sh test`) | B (`run-all.sh legacy`) |
|---|---|---|
| WordPress | 7.2 | 6.4.5 (`wp core download --version=6.4.5 --force --skip-content`) |
| PHP | 8.3.37 (`wordpress:php8.3-apache`, `wordpress:cli-php8.3`) | 7.4.33 (`wordpress:php7.4-apache`, `wordpress:cli-php7.4`) |
| Database | MariaDB 11.8.10 | MariaDB 11.8.10 |
| Port | 8095 | 8096 |
| Theme | default theme of 7.2 | twentytwentyfour |
| Also installed | YARPP 5.30.11 (for the switch, then uninstalled), Plugin Check 2.2.0 | YARPP 5.30.11 (for the switch, then uninstalled) |

Setup on both sites:

- `WP_DEBUG` and `WP_DEBUG_LOG` are on, and `WP_DEBUG_DISPLAY` is off, all set with `wp config set`.
- A test-only mu-plugin (`mu-test.php`) registers a `book` post type, a `genre` taxonomy and a `test-sidebar`.
- A theme template `yarpp-template-test.php`, which uses `the_score()` and `$reference_ID`, is copied into the active theme.
- `seed.php` creates the content:
  - 40 posts in 5 topics, with categories and tags;
  - one password-protected post, one draft and one sticky post;
  - every 5th post in an "Archive" category;
  - a post containing `[yarpp limit="3"]` and a post containing the YARPP block;
  - 4 pages, 9 books with genres, and 3 featured images.
- Users: admin, editor, author, subscriber.

Two harness details matter for comparing scores. FULLTEXT relevance in MariaDB depends on the number of rows in `wp_posts`, and WordPress adds rows on its own: a `wp_navigation` post on the first front-end view, and an auto-draft on each dashboard visit. So `run-all.sh` views the front end once before YARPP is set up. Before every snapshot, `switch-test.sh` also deletes auto-drafts and empties both relevance caches, so YARPP and Related Kit score the same table. Before this was added, the lists and their order already matched, but the scores differed by about 2–3%.

## 1. Switch from YARPP (`switch-test.sh`)

Steps:

1. Install YARPP 5.30.11 from the wordpress.org zip in `_input/`.
2. Configure it **through its own settings form**, posted over HTTP as admin:
   - title and body "consider", category "extra weight", tags "consider", genre "require one";
   - threshold 2, limit 5, RSS limit 3;
   - pool: posts, pages and books; same post type only;
   - "Archive" category excluded;
   - auto-display on posts and books, built-in template.
3. Hide the list on one post through YARPP's `yarpp_meta`.
4. Add a YARPP widget (heading "Read next") to the sidebar with WP-CLI.
5. Snapshot (`*-1-yarpp.json`).
6. Activate Related Kit with YARPP still active, then snapshot (`*-2-both-active.json`).
7. Click Related Kit's "Deactivate YARPP and switch" button over HTTP, then snapshot (`*-3-switched.json`).
8. `wp plugin uninstall` YARPP, then snapshot (`*-4-yarpp-uninstalled.json`).

For each of the 56 posts, pages and books, a snapshot holds:

- the related list with scores;
- `yarpp_related_exist()`;
- the displayed list, the thumbnails template and the theme template;
- `[yarpp]` with limit 6, and with the thumbnails template;
- `related_posts()`;
- the list added to the content;
- the widget;
- the legacy YARPP block;
- the `yarpp/v1` REST response and its status;
- the visitor's page, fetched over HTTP.

It also records the FULLTEXT indexes, YARPP's option, the meta row counts and the widget options.

| Check | A (WP 7.2 / PHP 8.3) | B (WP 6.4.5 / PHP 7.4) |
|---|---|---|
| While both are active: Related Kit dormant, no `relkit_settings` written, no `the_content` hook | yes | yes |
| Dormant notice: admin sees it with the button; editor does not | yes | yes |
| Switch button: without a nonce → 403; editor with the admin's nonce → 403; admin with nonce → 200, lands on settings | yes | yes |
| Automatic import | 48 settings, 1 hidden post, 1 widget | same |
| Related lists after the switch vs YARPP | **identical for all 56** (same posts, order and scores) | identical except 1 list, which differs only in a tie (see below) |
| YARPP's option unchanged from the dormant stage to after the switch | true | true |
| After YARPP's uninstaller | `yarpp_meta` rows 0, `_relkit_hide` rows 1, `widget_yarpp_widget` deleted, Related Kit's widget copy present, output unchanged | same |
| YARPP's FULLTEXT indexes after its uninstall | still present (its uninstaller does not drop them); Related Kit uses them | same |
| `debug.log` lines written from Related Kit's activation on | none | none |

The remaining differences, all explained:

- **Ties at the cut-off.** YARPP orders only by `score DESC`, so when two posts have the same score at the last place, MariaDB picks one. Related Kit adds `ID ASC` as a tie-breaker. `switch-test.sh` checks every list that differs: on B the one differing list has the same scores in the same order, so it is a tie. On B, YARPP's own lists also changed between its two runs at stages 1 and 2 (Related Kit dormant, caches emptied): 2 related lists and 1 shortcode list, all at tied scores. YARPP's tie order is not stable there. On both A and B, `[yarpp limit="6"]` on 1–2 posts picks a different post at 6th place. The candidates were checked to have equal scores (for example posts 20 and 24 at 7.3387 for post 32).
- **`yarpp/v1` REST for books** was `[]` under YARPP inside the snapshot. The snapshot makes many REST requests in one PHP process, and YARPP keeps the first posts controller it creates (`YARPP_Rest_Api::get_posts_controller()`), so later requests for another post type come back empty. Over real HTTP, YARPP answered book 50 with `[[52, 11.3437], [51, 11.2954]]`, which is exactly what Related Kit returns, on both A and B.
- **YARPP's own option changed once during stage 1.** Its thumbnails template sets `manually_using_thumbnails` (`includes/template_thumbnails.php:12`). Related Kit does not write YARPP's option.

## 2. Functional tests (`functional_tests.py`)

- A: **81/81 passed** (`results/A-functional.txt`).
- B: **81/81 passed** (`results/B-functional.txt`).

They run over HTTP as real logged-in users (admin, editor, author, subscriber) after the switch. They cover:

- **Settings**:
  - three tabs, and labels tied to their controls;
  - editor, author and subscriber get no access;
  - saving unchanged keeps the imported values;
  - bad numbers are clamped or rejected, and `<script>` is filtered out of HTML fields;
  - a bad nonce and an editor's save are both refused.
- **Front end**:
  - the visitor sees the same posts as `yarpp_get_related()`;
  - only admins see scores;
  - the post hidden in YARPP stays hidden;
  - old (`yarpp-*`) and new (`relkit-*`) CSS classes are both present.
- **REST** (`related-kit/v1` and `yarpp/v1`):
  - scores are included;
  - an unknown ID gives 404, and a draft as visitor gives 401;
  - a password post gives 401 without the password (as YARPP does) and 200 with it;
  - `limit` 0, 21 or `abc` gives 400.
- **Per-post switch** (registered post meta `_relkit_hide` over REST):
  - an editor can turn it off and on;
  - an author cannot change another author's post;
  - a bad nonce is refused.
- **Block**:
  - the editor preview renders through `block-renderer`, and a subscriber is refused;
  - the output is a `<section>` labelled by its heading, followed by a list;
  - the thumbnail layout has `alt=""`;
  - the legacy YARPP block and `[yarpp]` in existing content still render.
- **Shortcode bad input**:
  - `limit="abc"` and `template="../../../wp-config.php"` fall back to the list;
  - an unknown reference prints only an HTML comment;
  - attribute HTML is escaped.
- **Tools**: clear cache, build cache; a bad nonce, an editor and an unknown action are refused.
- **Cache invalidation**:
  - a new matching post enters an older post's cached list;
  - unpublishing, re-publishing and moving the post into an excluded category update the list;
  - deleting it leaves no cache rows.
- **Query plan**: `EXPLAIN` of the relevance query has no full scan (`type ALL`) of `wp_posts`. This ran on the test database (62–70 rows); larger tables were not measured.
- **Contextual Related Posts import**:
  - preview, mapping and import;
  - the CRP option is left unchanged.

  This used a `crp_settings` option written by the test. CRP itself was not installed.
- **Indexes**:
  - without FULLTEXT indexes the settings screen explains it;
  - "Create search indexes" adds `relkit_title` / `relkit_content`;
  - with those indexes the list equals YARPP's original list.
- **Compatibility off**:
  - `[yarpp]` and `yarpp/v1` are gone;
  - no `yarpp` classes;
  - turning it back on works.
- **No new `debug.log` lines** during the tests.
- **Switching back to YARPP**, run after the debug.log check because YARPP logs its own notices:
  - `wp plugin install … --activate` of YARPP while Related Kit is active exits 0;
  - Related Kit is then dormant;
  - activating YARPP from the Plugins screen link works and shows Related Kit's "paused" notice.

## 3. Plugin Check (A)

`wp plugin check related-kit` with all categories (via `pc.sh`) and Plugin Check 2.2.0 gave **0 errors, 0 warnings** (`results/A-plugin-check.txt`).

This clean result depends on inline suppressions. The plugin has **54 `phpcs:ignore`/`phpcs:disable` lines covering 19 sniff codes**, each naming its sniff and giving a reason. An earlier version of this file said "two sniffs are suppressed". That was wrong: it counted only the two suppressions added in the last fix round, below. All 54 are listed and explained, by category, in `REVIEW-NOTES.md`.

In the last fix round, Plugin Check had flagged 2 errors and 4 warnings. They were handled like this:

- Fixed in code:
  - the `recent` date filter now uses literal SQL per unit;
  - dropping an index uses `$wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i' )`;
  - a redundant core-filter call was removed from the shortcode.
- Suppressed with a justification:
  - `PluginCheck.Security.DirectDB.UnescapedDBParameter` on the assembled relevance query (`class-relkit-engine.php`). Every fragment of it is built with `$wpdb->prepare()`, `absint()` or a fixed string.
  - `WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber` on one `prepare()` in `class-relkit-cache.php`, whose `IN (%s,…)` placeholder list is built to the length of the replacements array.

## 4. Browser UI (built-in browser of the Claude desktop app, Chromium, site A, logged in as admin)

These were hand-driven browser actions, not scripted in the repo. They were done after the switch on site A, between the last two runs. The only plugin code change after them was in `class-relkit-guard.php` (see "Order of runs").

- **Settings screen, keyboard only**:
  - Tab order runs Settings → Import → Tools tabs → "Titles" (a labelled select with a visible focus ring) → … → "Match threshold" (`aria-describedby` help text).
  - Typing 3 and pressing Enter saved the form ("Settings saved.", threshold 3).
- **Block editor**:
  - The "Related posts" sidebar panel opens with Enter and shows the "Show related posts after the content" toggle and the post's related list with scores.
  - Inserting the block by keyboard from the inserter (it is under Widgets; the legacy YARPP block is not offered) gives a live preview: `<section aria-labelledby>`, `<h2>`, then a list.
  - Changing "Heading level" to 3 and "Layout" to Thumbnails with the arrow keys updated the preview (`<h3>`, grid, images with `alt=""`).
  - Ctrl+S saved, and the published page had the same block output.
- **Visual Revisions (WordPress 7.2)** on the same post with 3 revisions:
  - With Related Kit active: no meta boxes are registered (`hasMetaBoxes()` false), and "Open revisions screen" opened Visual Revisions inside the editor (`&revision=74`, "Show changes", a link to the classic screen).
  - With YARPP 5.30.11 active: the meta box `yarpp_relatedposts` is registered, and the revisions control is a plain link to the classic `revision.php?revision=74` screen.
- **Switching back and forth**:
  - This session found a bug: activating YARPP while Related Kit was active ended in "Cannot redeclare yarpp_set_option()" (WP-CLI). It was fixed in `RelKit_Guard::yarpp_being_activated()`.
  - After the fix, YARPP was activated from the Plugins screen by keyboard, and Related Kit showed "Related Kit is paused." with the switch button.
  - Pressing that button by keyboard deactivated YARPP and showed "YARPP was deactivated. Related Kit is now showing related posts with the same settings."
- **Front end**: tabbing to a related link gives `:focus-visible` with a 2px solid outline at a 2px offset. The rule is in `assets/css/related-kit.css`.
- **Console**: the only error was `InvalidStateError: Transition was aborted … Page already revealed` on admin page loads. It comes from WordPress core's admin view transitions (`wp-admin/css/view-transitions.css`), and it also appeared while Related Kit was paused. Related Kit's CSS and JS do not use view transitions.

## 5. Other checks

- `php -l` on every PHP file under PHP 8.3.37 and 7.4.33, after the last code change: no syntax errors.
- `wp i18n make-pot`: `languages/related-kit.pot` generated with no warnings (161 msgids). The `.pot` was generated before the last code change, which added no translatable strings.
- `debug.log` on both sites: the only lines are 112 from YARPP itself before Related Kit was activated (`YARPP Plugin: Could not load template "false"…`). There are none from Related Kit.

## Order of runs

The last plugin code change was the activation guard in `class-relkit-guard.php`. After it:

1. `run-all.sh legacy`, then `run-all.sh test`, both from scratch, on the final code: sections 1–3 (`results/final-B.txt`, `results/final-A.txt` and the per-suite files).

   The run before this one already used the final plugin code. Its only failure was the new WP-CLI check, whose WP-CLI output had stopped after "Activating …" even though YARPP did get activated (the next check passed). The check was changed to test `wp plugin is-active` and to record the exit code. Only the test changed, and both environments were rebuilt and re-run.
2. `php -l` on both PHP versions, then `build-zip.py`.

The browser checks in section 4 ran before the guard fix, except the YARPP activation from the Plugins screen, which ran after it. The same Plugins-screen activation is also covered by the final functional run.

## Not tested

- A real screen reader. Only the DOM, ARIA attributes and focus were checked.
- Browsers other than Chromium; touch devices.
- Multisite (the uninstaller has a per-site loop, but it was not run).
- MySQL (only MariaDB 11.8), and large databases: there is no timing or `EXPLAIN` on more than about 70 posts.
- A persistent object cache (Redis/Memcached).
- Languages other than English, so the non-English stop-word lists were not exercised.
- Contextual Related Posts installed for real. Its import was tested against a `crp_settings` option written by the test.
- RSS feed output and bbPress display. They exist in code but had no test.
- The REST-API route for activating YARPP (`wp/v2/plugins`). The guard covers it in code, but only the Plugins screen and WP-CLI were exercised.
- WordPress 6.5–7.1 and PHP versions other than 7.4 and 8.3.
