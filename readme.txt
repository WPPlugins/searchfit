=== SearchFIT – Content Publishing & AI SEO for ChatGPT, Claude, Gemini and more ===
Contributors: searchfitai
Donate link: https://searchfit.ai
Tags: ai visibility, ai seo, ai content, content automation, chatgpt
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish content from SearchFIT to WordPress and help your brand get found in Google, ChatGPT, Claude, Gemini, Perplexity, Grok, Copilot and more.

== Description ==

People now ask AI for answers as well as searching Google. SearchFIT helps you publish the content that gets your brand found in both: Google, ChatGPT, Claude, Gemini, Perplexity, Grok, Copilot, and more.

This plugin sends that content straight to WordPress, so you don't have to copy and paste articles. There are two ways to use it:

* **Webhook:** send articles to your site from SearchFIT, Zapier, Make, n8n, or your own code. They arrive as normal WordPress posts.
* **CSV import:** upload a SearchFIT content export and create all the posts at once, with a preview before anything is saved.

New posts are saved as drafts unless you choose otherwise, so you can review them first.

= What it does =

* Creates and updates posts, with categories, tags, excerpt, and author
* Adds featured and inline images to your Media Library
* Updates the existing post when you send the same slug again, so you don't get duplicates
* Fills in the meta description and focus keyword for Yoast SEO, Rank Math, SEOPress, and All in One SEO (4.9.9 or newer)
* Sets the post language with Polylang or WPML
* Adds your JSON-LD structured data to the page
* Converts Markdown to clean HTML during CSV import
* Keeps scheduled dates from your CSV
* Lets you set a default status, author, category, and tags

= Do I need a SearchFIT account? =

No. The webhook works with any tool that can send an HTTP request, and the API key is created on your own site. CSV import expects the column names used by a SearchFIT export.

[SearchFIT](https://searchfit.ai) is also a separate online platform with AI visibility tracking, AI article writing, analytics, backlinks, technical audits, and social listening. Those features are part of the platform and are not included in this plugin.

= Security =

* Reading or publishing content through the webhook requires a random API key, which you can replace at any time
* HTML is filtered by WordPress, and scripts are removed
* Image downloads from private or internal network addresses are refused
* Video and audio embeds are off by default, and limited to well-known services when you turn them on
* Only administrators can see the key, change settings, or import a CSV

== Installation ==

1. Install and activate the plugin.
2. Open **SearchFIT** in the admin menu and copy the API key and webhook URL.
3. **Webhook mode:** send a `POST` to `/wp-json/searchfit/v1/articles` with `X-API-Key: <your key>` and a JSON body.
4. **Import mode:** scroll to **Bulk Import from CSV**, drop in a SearchFIT content-export CSV, review the preview table, and click **Start Import**.

== Frequently Asked Questions ==

= What's the difference between the two modes? =
**Webhook mode** receives content pushed to your site over the REST API in real time — ideal for automated pipelines. **Import mode** is a one-off bulk operation: you upload a SearchFIT content-export CSV from the admin screen and it creates the posts. Both produce ordinary WordPress posts and share the same defaults (category, tags, author).

= Does the plugin track my AI visibility? =
No. The plugin publishes content. Tracking how often AI engines mention your brand happens in the separate [SearchFIT platform](https://searchfit.ai).

= Can ChatGPT or Claude publish to my site? =
Yes, through the webhook. Use a tool that can send an HTTP request, such as a custom GPT action, Claude Code, Zapier, Make, or n8n. A normal chat window can't publish on its own.

= What format is the CSV, and how are columns mapped? =
It's the SearchFIT content export. Expected columns: Title, Slug, Type, Status, Locale, Target Keyword, Meta Description, Word Count, Read Time (min), Article Score, Keyword Difficulty, Search Volume, Scheduled Date, Content. Title → post title, Slug → post slug, Content → post body, Meta Description + Target Keyword → SEO fields (synced to Yoast SEO, Rank Math, SEOPress, and All in One SEO), Locale → language (via Polylang/WPML). The remaining analytical columns are stored as `searchfit_*` post meta so nothing is lost. Only Title and Content are strictly required.

= Do I need to choose a content format when importing? =
No. SearchFIT exports the Content column as Markdown, so the importer converts it to clean post HTML for you automatically — there's nothing to configure.

= What happens on re-import, or if a slug already exists? =
Rows are matched to existing posts by slug. You choose whether a match **updates** the existing post (safe to re-run) or is **skipped**. Newly created posts also receive the category, tags, and author from your Webhook Defaults (each overridable per-import).

= How are statuses and scheduled dates handled? =
You can keep the CSV's status or force everything to draft/pending/publish. When keeping the CSV status, a `scheduled` row with a future date becomes a genuine WordPress scheduled post; a past date publishes at that date.

= Is the CSV import safe on large files? =
Yes. The file is parsed once, then imported in small AJAX batches with a live progress bar, so it won't hit PHP's execution-time limit. You see a preview of the first rows before anything is written.

= How do I get my API key? =
Open the SearchFIT admin page. The key is generated automatically on activation and displayed there.

= Can I regenerate the key? =
Yes — click *Regenerate API Key*. The old key stops working immediately, so update integrations first.

= Which post statuses are supported? =
`draft`, `pending`, `publish`. Default is `draft` (configurable in settings).

= How do featured images work? =
Send `featured_image_url` (string) or a `featured_image` object with metadata. The plugin downloads the image, adds it to the Media Library, and sets it as the featured image. URLs that resolve to private/loopback IPs are rejected.

= Can I use this with AI tools? =
Yes — any tool that can make an HTTP request: ChatGPT, Claude, Perplexity, Gemini, Zapier, Make, n8n, custom scripts, etc.

= What happens to categories that don't exist? =
They're created automatically. You can also pass existing category IDs.

= Does it support custom post types? =
Not yet — it creates standard posts only.

= Can I set custom meta fields? =
Yes, via the `meta` field. Underscore-prefixed keys are rejected unless you explicitly allow them through the `searchfit_allow_meta_key` filter — this prevents writes to WordPress internals like `_edit_lock` or `_thumbnail_id`.

= Is there a rate limit? =
No application-level rate limit. Your host or WAF may enforce one.

= How do I send updates? =
`POST /wp-json/searchfit/v1/articles/{id}` (POST, not PUT — many WAFs block non-GET/POST methods). Or include a `slug` in the create request to upsert by slug.

= Where can I get support? =
[searchfit.ai](https://searchfit.ai) or the WordPress.org support forum.

== Screenshots ==

1. Dashboard with API credentials and copy buttons.
2. In-app API documentation panel.
3. Endpoint reference.

== Changelog ==

= 1.4.2 =
* Fix: Meta description and focus keyword now reach All in One SEO 4.9.9 and newer. Other All in One SEO settings on the post are left unchanged.
* Docs: Clearer plugin description and tags.

= 1.4.1 =
* Compatibility: tested with WordPress 7.2.
* Fix: Re-publishing an article by slug without a `status` no longer turns a live, scheduled, or private post back into a draft.
* Fix: The "Default post status" setting is now used when a request omits `status`. It was previously ignored and every such post was created as a draft.
* Fix: Re-importing a draft as `scheduled` no longer publishes it immediately.
* Fix: Scheduled dates that include a timezone (for example a trailing Z) are converted to the site's timezone.
* Fix: Backslashes in titles, content, and custom meta are preserved.
* Fix: JSON-LD containing quotes, accents, or line breaks is no longer corrupted. Re-publish affected articles to repair them.
* Fix: Allowed video and audio embeds sent through the webhook are no longer stripped when embeds are enabled.
* Fix: An article whose slug matches a media item no longer overwrites that media item.
* Security: Image downloads re-check every redirect and refuse internal addresses; shared address space (100.64.0.0/10) is also refused.
* Security: Stricter iframe source check and image alignment values.
* Security: Invalid `status` values are rejected with a 400 error, and `per_page` is capped at 100 as documented.
* Security: Abandoned CSV import files are deleted after a day.

= 1.4.0 =
* New: Bulk CSV import — a second ingestion mode alongside the webhook. Import a SearchFIT content-export CSV (Title, Slug, Type, Status, Locale, Target Keyword, Meta Description, Content, and more) directly from the admin screen, with a preview of the file before importing.
* New: SearchFIT exports the Content column as Markdown, so the importer converts it to clean post HTML automatically — no format choice to make.
* New: Self-contained Markdown-to-HTML converter (headings, links, images, bold/italic, inline & fenced code, blockquotes, ordered/unordered lists, GitHub task lists, horizontal rules, and pipe tables).
* New: Imports are matched to existing posts by slug (update or skip), run in AJAX batches with a live progress bar, and can force a post status or preserve the CSV's scheduled dates.
* New: Webhook Defaults (default category, tags, and author) are now also applied to newly created posts during CSV import.
* New: SearchFIT export columns (Type, Word Count, Read Time, Article Score, Keyword Difficulty, Search Volume, Target Keyword, Locale, Scheduled Date) are stored as post meta; Meta Description and Target Keyword sync to Yoast / Rank Math / SEOPress / AIOSEO.
* UI: Consistent card corner radius across the admin screen and a single button style for all actions.

= 1.3.0 =
* Security: SSRF guard rejects URL fetches that resolve to private/loopback/link-local/reserved IPs (IPv4 and IPv6).
* Security: Custom-meta denylist for `_searchfit_*`, `_edit_lock`, `_thumbnail_id`, and other WordPress-internal keys.
* Security: Iframes opt-in (off by default) with a strict host allowlist; non-allowlisted iframes stripped, https forced on the rest.
* Security: JSON-LD scripts JSON-validated and re-encoded with `JSON_HEX_TAG` flags before storage and `<head>` injection.
* New: Slug-based upsert — `POST /articles` with a `slug` matching an existing post updates it instead of duplicating.
* New: SEO meta sync to Yoast, Rank Math, SEOPress, and AIOSEO via new `meta_description` and `keywords` fields.
* New: Multilingual support via Polylang `pll_set_post_language()` and WPML's `wpml_set_element_language_details` action.
* New: HTML normalization (`balanceTags`, fix `<p><div>` nesting, drop stray `</a>`).
* New: Settings UI for default post status, author, category, tags, embeds, hero deduplication — all via the WordPress Settings API.
* Fix: Removed double-upload of inline content images.

= 1.2.0 =
* WAF compatibility: API key validated inside each handler instead of in `permission_callback`.
* WAF compatibility: Update endpoint accepts `POST` instead of `PUT`/`PATCH` (breaking change for callers that used `PUT`/`PATCH`).
* WAF compatibility: Health check endpoint is now public.
* `X-API-Key` is now the recommended auth header (`X-SearchFIT-API-Key` and `Authorization: Bearer` still accepted).

= 1.1.1 =
* Updated plugin logo and icons.

= 1.1.0 =
* Full CRUD API: list, read, create, update articles.
* Filtering by status / author / search; sorting; pagination.
* Featured image by `attachment_id` to reuse existing media.
* Custom meta fields and configurable default author.

= 1.0.0 =
* Initial release: webhook article creation, API key auth, featured + content images, categories, tags, draft/pending/publish, health check, activity log.

== Upgrade Notice ==

= 1.4.2 =
Meta descriptions and focus keywords now sync to All in One SEO 4.9.9 and newer.

= 1.4.1 =
Important fixes: re-publishing no longer unpublishes live posts, and re-imported scheduled posts no longer go live early. The "Default post status" setting now takes effect, so check it before updating.

= 1.4.0 =
Adds bulk CSV import — upload a SearchFIT content-export CSV from the admin screen (with preview, slug-matched upsert, and batched progress) alongside the existing webhook. UI consistency fixes. Recommended.

= 1.3.0 =
Security hardening (SSRF guard, meta denylist, scoped iframe allowlist, JSON-LD validation) plus slug upsert, SEO sync, multilingual, defaults UI. Recommended.

= 1.2.0 =
WAF compatibility fixes. BREAKING: update endpoint is now `POST` instead of `PUT`/`PATCH` — switch your callers.

= 1.1.1 =
Refreshed logo and icons.

= 1.1.0 =
Adds full CRUD with filtering and pagination.

= 1.0.0 =
Initial release.

== API Reference ==

Full docs at [searchfit.ai/docs](https://searchfit.ai/docs). Quick example:

`
curl -X POST "https://yoursite.com/wp-json/searchfit/v1/articles" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: YOUR_API_KEY" \
  -d '{
    "title": "My AI-Generated Article",
    "slug": "my-ai-article",
    "content": "<p>Your content here...</p>",
    "status": "draft",
    "categories": ["AI", "Technology"],
    "tags": ["ai-content", "automation"],
    "meta_description": "Short SEO description.",
    "featured_image_url": "https://example.com/image.jpg"
  }'
`

== Privacy Policy ==

SearchFIT does not transmit any personal data. The API key and an activity log of the last 100 webhook calls, including the IP address of the caller, are stored in your WordPress database and never sent to external servers.
