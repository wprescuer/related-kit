=== Related Kit ===
Contributors: aamirkhanone
Tags: related posts, similar posts, related content, internal links, related articles
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Related posts by title, content and category relevance, with a block, shortcode, widget and REST API. Switch from YARPP and keep the same lists.

== Description ==

Related Kit shows readers the posts that are most related to the one they are reading. Each candidate gets a relevance score from:

* the words of the title,
* the words of the content,
* shared categories, tags and custom taxonomy terms.

You choose how much each signal counts.

**Show related posts anywhere**

* Automatically after the content of chosen post types, and optionally on archive pages, in feeds and in bbPress topics.
* With the **Related posts block**. It has a live preview in the editor and settings for the heading text, heading level, number of posts, layout, excerpts and reference post.
* With the `[related_kit]` shortcode, the "Related Kit" widget, or the REST endpoint `/wp-json/related-kit/v1/related/{id}`.
* As a list, as thumbnails, or with your own theme template (`related-kit-template-*.php` in your theme).

**Switching from YARPP keeps your site as it is**

Related Kit uses the same relevance formula as YARPP, so the same posts are listed for the same reasons. When you switch:

* YARPP's settings, the posts where you turned the list off, and YARPP widgets are copied automatically. YARPP's own data is only read, never changed, so you can switch back.
* The copies live in Related Kit's own storage, so they survive YARPP's uninstaller, which deletes its widgets and per-post choices.
* Your `yarpp-template-*.php` theme templates keep working.
* So do the `[yarpp]` shortcode and the YARPP block in existing posts.
* So do theme functions such as `yarpp_related()`, `related_posts()`, `the_score()` and the global `$yarpp`, the `yarpp/v1` REST route, YARPP's CSS classes and its filters.
* The search indexes YARPP created are used as they are.
* While YARPP is still active, Related Kit pauses itself and shows a button to deactivate YARPP, so related posts never appear twice.

This compatibility layer is only switched on when YARPP's settings are found on your site. On other sites Related Kit defines none of YARPP's names. You can turn it off, or on by hand, in the settings.

Settings of Contextual Related Posts can be imported too. That plugin scores posts differently, so its lists will not be identical.

**Light on the database**

* Only posts that share a term with the current post, or that match its words through the database's search index, are scored. YARPP scored every row of the posts table each time a list was worked out.
* Lists are stored and are refreshed when a post is published, edited, re-categorised, unpublished or deleted.
* New posts are added to the lists of the older posts they relate to, instead of waiting for a cache flush.

**Accessible and private**

* The block outputs a real heading at the level you choose, followed by a list.
* Thumbnail images inside links have empty alt text, because the link already contains the post title, so screen readers do not read it twice.
* Links have a visible keyboard focus outline.
* No classic meta box is added to the block editor: a sidebar panel is used instead, so WordPress 7's Visual Revisions stay available.
* No external requests, no tracking, no "powered by" links, no ads, no upsells.

**Fork notice**

Related Kit is a fork of [YARPP – Yet Another Related Posts Plugin](https://wordpress.org/plugins/yet-another-related-posts-plugin/) version 5.30.11. YARPP was originally created by mitcho (Michael Yoshitaka Erlewine) and later maintained by Jeff Parker and Shareaholic, and is released under the GPLv2 or later. The relevance formula and the stop-word lists come from YARPP. Thank you to its authors and contributors for many years of work.

Related Kit is not affiliated with or endorsed by YARPP, its authors or Shareaholic. "YARPP" is used only to describe compatibility.

== Installation ==

1. Install Related Kit from Plugins › Add New, or upload the `related-kit` folder to `/wp-content/plugins/`.
2. Activate it. If YARPP is active, Related Kit shows a notice with a button to deactivate YARPP; your settings carry over.
3. Go to Settings › Related Kit to choose how posts are matched and where the list appears.
4. To place the list yourself, add the "Related posts" block, use `[related_kit]`, or, on sites that used YARPP, keep calling `yarpp_related()` from your theme template.

== Frequently Asked Questions ==

= Will my related posts change when I switch from YARPP? =

They should not. Related Kit computes the same score with the same settings, keywords and stop words. One difference:

* YARPP sometimes stored fewer posts than its setting asked for, when a smaller list (a widget, a feed) was the first to be computed. Related Kit always stores the full number.

YARPP's lists could also be out of date, because it did not refresh older posts when new ones were published. After the switch, those lists are worked out fresh.

= Do I need the search indexes? =

Only when titles or content are used for matching. If YARPP created them, they are reused. Otherwise Settings › Related Kit › Tools has a button to create them. Until they exist, matching uses categories, tags and other terms.

= Can I use my own template? =

Yes. Put a file named `related-kit-template-something.php` (or an existing `yarpp-template-something.php`) in your theme or child theme and choose it in the settings, the block or the shortcode (`template="related-kit-template-something.php"`). Inside it, use a normal loop: `have_posts()`, `the_post()`, `the_title()`, and `RelKit_Render::score()` for the relevance score (`the_score()` also works while YARPP compatibility is on).

= Which shortcode attributes are supported? =

`[related_kit]` (and `[yarpp]`, while YARPP compatibility is on) accept:

* `reference_id`
* `limit`
* `template`
* `order`
* `recent` (for example `"3 month"`)
* the other setting names, which override that setting for one list.

= Does it work on multisite? =

Each site has its own settings and cache. Multisite was not part of the tests for 1.0.0.

= What is removed when I delete the plugin? =

The cache table always. Settings, per-post choices, copied widgets and the search indexes Related Kit created are removed only if you ticked "Delete all Related Kit data" first. YARPP's data is never touched.

== Changelog ==

= 1.0.0 =
* First release, forked from YARPP 5.30.11. See CHANGELOG.md in the source repository for the full list of changes.

== Upgrade Notice ==

= 1.0.0 =
First release.
