# Changelog — Related Kit

## 1.0.0 — unreleased (prepared 2026-12-14, not submitted)

First release. Forked from YARPP – Yet Another Related Posts Plugin 5.30.11, originally by mitcho (Michael Yoshitaka Erlewine) and later maintained by Jeff Parker and Shareaholic (GPLv2 or later). Not affiliated with or endorsed by YARPP, its authors or Shareaholic.

### Kept from YARPP 5.30.11
- The relevance formula: title and body FULLTEXT matches on the 20 most frequent words of the reference post, plus shared terms per taxonomy, each with its own weight. Threshold, "require at least one / two shared terms", term exclusion, past-only, recent-only, sticky and password-protected handling, and cross-post-type relating are kept.
- YARPP's stop-word lists (9 languages).
- Templates: the built-in list and thumbnails templates, and theme templates (`yarpp-template-*.php` as well as the new `related-kit-template-*.php`), with the same variables available.

### Added
- Zero-loss switch from YARPP. On first run, YARPP's settings, its per-post "hide related posts" choices and its widgets are copied into Related Kit's own options and post meta. YARPP's data is only read, so switching back keeps working, and the copies survive YARPP's uninstaller.
- Compatibility layer (switched on only when YARPP's settings are found on the site; can be turned on or off): the `[yarpp]` shortcode, the `yarpp/yarpp-block` block, the YARPP widget, the `yarpp/v1` REST route, the theme functions `yarpp_related()`, `yarpp_related_exist()`, `yarpp_get_related()`, `related_posts()`, `related_pages()`, `related_entries()` and their `*_exist()` versions, `the_score()`, `get_the_score()`, `yarpp_get_option()`, `yarpp_set_option()`, the global `$yarpp`, YARPP's CSS classes and its public filters.
- Co-existence guard: while YARPP is active, Related Kit registers nothing but an admin notice with a nonce-protected "Deactivate YARPP and switch to Related Kit" button, so lists never appear twice. YARPP can be activated again at any time from the Plugins screen, WP-CLI or the REST API: for that request Related Kit stays dormant, so the YARPP functions it provides do not clash with YARPP's own.
- "Related posts" block (`related-kit/related`) with a server-side preview in the editor, and settings for heading text and level, number of posts, list or grid layout, excerpts and reference post. The legacy YARPP block can be transformed into it.
- `[related_kit]` shortcode, "Related Kit" widget and REST route `related-kit/v1/related/{id}`.
- Import of Contextual Related Posts settings, on demand. The Import tab lists which settings will be copied.
- Settings › Related Kit with Settings, Import and Tools tabs: clear the cache, pre-build the cache, create the search indexes.
- Filters with the `relkit_` prefix, including `relkit_capability`, `relkit_is_dormant`, `relkit_results`, `relkit_post_ids_to_exclude`, `relkit_map_post_types`, `relkit_hide`, `relkit_stopwords` and `relkit_cache_max_age`.

### Changed (compared with YARPP 5.30.11)
- Settings and widgets copied from other plugins are cleaned value by value, so scripts or event attributes stored in them are not carried over.
- Candidate rows are restricted before scoring: only posts sharing a term with the reference post, or matching its words through the FULLTEXT index, are scored. YARPP joins and groups the whole posts table for every uncached list. With non-negative weights (the only ones YARPP's settings screen offers) the result is the same; a negative weight falls back to the full query.
- Ties in score are ordered by post ID, so lists are stable between requests.
- Cache invalidation: publishing, editing terms of, unpublishing or deleting a post clears its own list, every list that contains it, and the lists of the posts it now relates to. In YARPP a new post does not appear in older posts' lists until their cache entries are cleared.
- Cached lists expire after 30 days (filter `relkit_cache_max_age`).
- Per-post opt-out is a sidebar panel in the block editor and post meta `_relkit_hide`, instead of a classic meta box.
- Thumbnail images inside links use `alt=""`; the block renders a real heading and a list.
- No external requests: no opt-in tracking, no promotions, no paid add-on hooks.

### Fixed (compared with YARPP 5.30.11)
- WordPress 7.0+ turns off Visual Revisions when a plugin adds a classic meta box to the block editor. Related Kit adds none there (the classic box is kept only for the classic editor).

### Not included
- YARPP Pro / Shareaholic features: sponsored content, analytics, the YARPP Pro dashboard and its API.
