# Changelog

All notable changes to this project will be documented in this file.

## [1.2.0] - 2026-12-09

### Changed
- Renamed the plugin from "Site to Agents" to "Mirante". Slug, text domain, namespace, constants, option, transient and post meta prefixes, CSS classes, and the `X-Mirante` response header now use `mirante`.

### Fixed
- Markdown and `/llms.txt` transients are no longer read or written for logged-in requests, so user-specific shortcode or filter output cannot be served to anonymous visitors.

## [1.1.5] - 2026-12-08

### Changed
- Removed bundled translation files (`languages/`) and custom `load_textdomain()` loader so translations are managed via translate.wordpress.org.
- Standardized internal post meta (`_site_to_agents_exclude`), transient (`site_to_agents_md_*`, `site_to_agents_llms_*`), nonce, and query/POST parameter prefixes to `site_to_agents_*`.
- Updated `Tested up to` to WordPress `7.2`.

### Fixed
- Hardened explicit `$_GET['format']` and Classic Editor `$_POST` sanitization for WordPress Plugin Check compliance.

## [1.1.4] - 2026-12-03

### Fixed
- `.md` requests for excluded, password-protected, or unavailable pages now return HTTP `404` (`text/markdown; charset=utf-8`, `X-Robots-Tag: noindex`) instead of falling back to HTML.
- `HEAD` requests to Markdown, `/llms.txt`, and `/llms-full.txt` endpoints now omit response bodies per RFC 9110.
- Cache invalidation now refreshes posts on SEO `noindex` meta updates (Yoast, Rank Math, SEOPress, AIOSEO), refreshes posts on comment updates when `include_comments` is enabled, and rotates archive Markdown cache keys (`/index.md`, taxonomy archives) on post or term changes.

### Changed
- Clarified the **Max entries** hint in **Settings -> Site to Agents -> llms.txt** to document Page Order priority, modified-date sorting, and equal per-type quota splitting.

## [1.1.3] - 2026-12-03

### Removed
- Removed the non-standard `?view=outline` and `?section=<slug>` query parameters, `HtmlToMarkdown::extractOutline()` / `extractSection()` / `slugify()`, and the **Outline** toggle from the Markdown live preview to keep the plugin focused on standard protocols.

## [1.1.2] - 2026-12-02

### Added
- Live `/llms-full.txt` preview switching alongside `/llms.txt` in the **llms.txt** tab.
- Per-post-type fair quota allocation in `/llms.txt` prioritizing `Pages` ahead of `Posts` so high-frequency posts never push cornerstone pages out.
- Safe XML sitemap URL detection supporting WordPress core, Yoast SEO, Rank Math, and SEOPress (omitted when disabled or private), plus the `site_to_agents_sitemap_url` filter.

### Changed
- Aligned `/llms.txt` section order with `llmstxt.org`: core content and taxonomies first, followed by the reserved `## Optional` section at the end.
- Reorganized all 4 admin tabs into distinct, purpose-built cards separated by configuration type with header activation switches, sub-grouped advanced options, and dedicated Cache, Backup, and Reset cards.

## [1.1.1] - 2026-12-02

### Changed
- Reorganized **Settings -> Site to Agents** into 4 calm, domain-focused tabs (**Markdown**, **llms.txt**, **Permissions & Cache**, **Health Check**).
- Moved the master Active/Paused switch and **Save changes** button into the persistent top bar, tucked low-level Markdown switches into a collapsible **Advanced Markdown options** drawer, paired Markdown and `/llms.txt` each with their own side-by-side live preview, and removed the heavy dark header preview box.

## [1.1.0] - 2026-12-02

### Added
- **Included taxonomies (`/llms.txt`)**: optional chip selector (`llms_taxonomies`) for public taxonomies (Categories, Tags, custom taxonomies) in **Settings -> Site to Agents**, listing active taxonomy archive links in `/llms.txt` with live preview and automatic cache invalidation on `created_term` / `edited_term` / `delete_term`.
- **Additional `/llms.txt` Markdown**: custom Markdown textarea (`llms_extra_markdown`) appended to the end of `/llms.txt` with live preview and JSON export/import support.

## [1.0.4] - 2026-12-02

### Added
- Added a Health Check warning when `/llms.txt` returns HTTP 200 without `X-Site-To-Agents: 1`, flagging when a static root file or another plugin (e.g., Yoast SEO) is serving `/llms.txt` instead of Site to Agents.

## [1.0.3] - 2026-12-02

### Added
- Added `Cache-Control: public, max-age=<ttl>` (or `no-cache` when `cache_ttl = 0`) on dedicated Markdown and `/llms.txt` endpoints for anonymous traffic so CDNs/reverse proxies can offload bot bursts.
- Added `Cache-Control: private, no-cache` on canonical URLs negotiated via `Accept: text/markdown` to prevent proxy cache poisoning.

## [1.0.2] - 2026-12-02

### Fixed
- Added `X-Robots-Tag: noindex` and RFC 8288 `Link: <canonical>; rel="canonical"` headers to alternate Markdown endpoints (`.md`, `?format=md`, `?view=outline`, `?section=...`) and `X-Robots-Tag: noindex` to `/llms.txt` and `/llms-full.txt` to prevent search engines from indexing raw Markdown, while keeping canonical URLs negotiated via `Accept: text/markdown` free of `noindex`.

## [1.0.1] - 2026-12-02

### Added
- Native Block Editor (`PluginDocumentSettingPanel`) sidebar panel with live Markdown exposure status, server-matched token count, REST-backed exclusion toggle, and `.md` URL actions, with Classic Editor fallback.
- Redesigned brand identity and 3-tab admin settings UI with filemtime asset cache-busting.

### Fixed
- Clipboard copy fallback (`textarea` + `document.execCommand('copy')`) for non-HTTPS origins in both Block Editor and Admin preview.
- REST `auth_callback` for `_sta_exclude` on newly created posts (`postId <= 0`).
- `suffix_enabled` guards across discovery headers, editor panel, endpoint links, and admin preview.
- URL-decoded (`rawurldecode`) `.md` suffix matching for accented/percent-encoded slugs.
- `SelfTest` exclusion/noindex filtering, `LlmsTxt` over-fetch buffer for excluded posts, and `post_types` inclusion in JSON export/import.

## [1.0.0] - 2026-12-01

### Added
- HTTP content negotiation (`Accept: text/markdown` + `Vary: Accept`) and URL fallbacks (`.md` suffix, `?format=md`).
- Pure PHP `DOMDocument` HTML-to-Markdown converter with YAML frontmatter, GFM tables, nested lists, fenced code blocks, and hidden-element stripping.
- Progressive views (`?view=outline`, `?section=<slug>`) and `X-Markdown-Tokens` estimation header.
- Dynamic `/llms.txt` and optional `/llms-full.txt` site guide respecting SEO `noindex` metadata and per-post exclusions.
- Conflict-free `Content-Signal` (`ai-train`, `search`, `ai-input`), RFC 8288 `Link`, and `<link rel="alternate" type="text/markdown">` discovery headers.
- Per-post exclusion meta box and live admin Health Check detecting cache-poisoning and stripped headers.
- Non-technical WordPress settings UI in **Settings -> Site to Agents** with live previews, Copy buttons, presets, JSON export/import, and `pt_BR` translation.
