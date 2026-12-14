=== Mirante ===
Contributors: heyrenan
Tags: ai agents, markdown, llms.txt, content-signal, llm
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serve clean Markdown (Accept: text/markdown, .md), /llms.txt, and Content-Signal headers to AI agents — zero dependencies, cache-tested.

== Description ==

Mirante prepares any WordPress site for AI assistants and LLM crawlers without external dependencies, frontend JavaScript, or conflicts with Cloudflare and SEO plugins.

= Features =

* **Markdown for Agents**: Responds to `Accept: text/markdown` on canonical URLs (with `Vary: Accept` and `X-Markdown-Tokens`) plus `.md` and `?format=md` fallbacks
* **Pure PHP HTML-to-Markdown**: Converts Gutenberg/Classic content to clean Markdown with safe YAML frontmatter, GFM tables, fenced code, and hidden-element stripping
* **`/llms.txt` & `/llms-full.txt`**: Dynamic Markdown site guide honoring SEO `noindex` rules and per-post exclusions
* **`Content-Signal` & Discovery**: Emits `Content-Signal` (`search`, `ai-input`, `ai-train`), RFC 8288 `Link` headers, and `<link rel="alternate" type="text/markdown">` without touching `robots.txt`
* **Live Preview & Health Check**: Real-time `Markdown` and `/llms.txt` previews (including page switcher and token-savings badge) plus a live loopback Health Check in **Settings -> Mirante**
* **Clean footprint**: Zero frontend scripts, single autoloaded option, JSON export/import, and complete cleanup on uninstall

== Installation ==

1. Upload the `mirante` folder to `/wp-content/plugins/` or install via the plugin ZIP.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Open **Settings -> Mirante**, review your Markdown & /llms.txt toggles, and open the **Health** tab to run **Run check** and verify cache compatibility.

== Frequently Asked Questions ==

= Does this replace Cloudflare Markdown for Agents? =
It gives any WordPress site the same `Accept: text/markdown`, `Vary: Accept`, `X-Markdown-Tokens`, and `Content-Signal` protocol directly at the origin—without needing a Cloudflare Pro+ plan—plus `/llms.txt`.

= Will this conflict with Cloudflare or my SEO plugin's robots.txt? =
No. Mirante does not modify `robots.txt`, so it never conflicts with Cloudflare Managed robots.txt, Yoast SEO, Rank Math, or SEOPress.

= What happens with page caches like WP Rocket, LiteSpeed, or Nginx? =
Mirante includes a built-in **Health Check** that simulates both a browser (`Accept: text/html`) and an AI agent (`Accept: text/markdown`) against your live site and flags cache issues immediately.

== Screenshots ==

1. Markdown tab with post-type controls, collapsible advanced options, and live Markdown preview (page switcher and token-savings badge).
2. llms.txt tab grouping site summary, taxonomies, entry cap, custom Markdown, and dedicated live /llms.txt preview.
3. Permissions & Cache tab with Content-Signal controls, Cache TTL, JSON export/import, and reset actions.

== Changelog ==

= 1.2.0 =
* Renamed the plugin from "Site to Agents" to "Mirante" (new slug, text domain, and prefixes).
* Fixed shared cache storing output for logged-in users: Markdown and `llms.txt` caches are now used only for anonymous requests.

= 1.1.5 =
* Removed bundled translation files so translations are managed via translate.wordpress.org.
* Standardized internal post meta, transient, nonce, and query parameter prefixes to `mirante_*` for WordPress.org compliance.
* Hardened explicit query/POST sanitization and verified compatibility with WordPress 7.2.

= 1.1.4 =
* Returned HTTP 404 (`text/markdown`, `X-Robots-Tag: noindex`) instead of falling through to HTML on `.md` URLs for excluded, private, or unavailable content.
* Added RFC 9110 `HEAD` support across Markdown, `/llms.txt`, and `/llms-full.txt` responses (headers without body).
* Improved cache invalidation for SEO plugin `noindex` meta changes (Yoast, Rank Math, SEOPress, AIOSEO), comment changes when comments are enabled, and archive Markdown transients (`/index.md`, taxonomy archives).
* Clarified the `Max entries` ordering and fair-quota hint in the `llms.txt` settings tab.

= 1.1.3 =
* Removed the non-standard `?view=outline` and `?section=<slug>` progressive query views along with the Markdown preview Outline toggle to keep endpoints and admin UI focused on standard protocols (`Accept: text/markdown`, `.md`, `/llms.txt`, `/llms-full.txt`).

= 1.1.2 =
* Aligned `/llms.txt` with `llmstxt.org`: core content first (`Pages` prioritized ahead of `Posts` with per-post-type fair quota allocation), reserved `## Optional` section at the end, and automatic XML sitemap detection (WordPress core, Yoast SEO, Rank Math, SEOPress, or omitted when disabled).
* Reorganized all 4 admin tabs into distinct, purpose-built cards separated by configuration type with header activation switches, sub-grouped advanced options, and dedicated Cache, Backup, and Reset cards.
* Added live `/llms-full.txt` preview switching alongside `/llms.txt` in the `llms.txt` tab.

= 1.1.1 =
* Reorganized Settings -> Mirante into 4 clean, plug-and-play tabs (**Markdown**, **llms.txt**, **Permissions & Cache**, **Health Check**) with a persistent top Active switch and **Save changes** button, collapsible advanced Markdown options, and dedicated side-by-side live previews.

= 1.1.0 =
* Added **Included taxonomies (`/llms.txt`)** chip controls (Categories, Tags, public custom taxonomies) with automatic term cache invalidation.
* Added **Additional `/llms.txt` Markdown** editor field with live `/llms.txt` preview updates and JSON export/import support.

= 1.0.4 =
* Added a Health Check warning when `/llms.txt` is served by another plugin or a static file (missing `X-Mirante` header) instead of Mirante.

= 1.0.3 =
* Added `Cache-Control: public, max-age=<ttl>` headers to dedicated Markdown and `/llms.txt` endpoints for edge/proxy caching and `Cache-Control: private, no-cache` to canonical `Accept: text/markdown` responses to prevent proxy cache poisoning.

= 1.0.2 =
* Added `X-Robots-Tag: noindex` and `Link` `rel="canonical"` headers to alternate Markdown URLs (`.md`, `?format=md`, `?view=outline`, `?section=...`) and `X-Robots-Tag: noindex` to `/llms.txt` and `/llms-full.txt` to prevent search engine indexing of raw Markdown without affecting canonical `Accept: text/markdown` responses.

= 1.0.1 =
* Replaced legacy post meta box with a native Block Editor (Gutenberg) sidebar panel with live Markdown status, token count, exclusion toggle, and `.md` URL actions (keeping Classic Editor fallback).
* Redesigned plugin brand identity and 3-tab admin UI with asset cache-busting.
* Fixed clipboard copy fallback on non-HTTPS (HTTP) origins in both Block Editor and Admin previews.
* Fixed REST auth callback for `_mirante_exclude` on unsaved posts, URL-encoded/accented `.md` slugs, `suffix_enabled` discovery guards, `SelfTest` / `LlmsTxt` exclusion handling, and `post_types` JSON export/import.

= 1.0.0 =
* Initial public release.
