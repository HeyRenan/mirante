# Mirante

![Mirante](docs/banner.png)

[![CI](https://github.com/HeyRenan/mirante/actions/workflows/ci.yml/badge.svg)](https://github.com/HeyRenan/mirante/actions/workflows/ci.yml)
&nbsp;[![License: GPL v2+](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)
&nbsp;[![WordPress 6.7+](https://img.shields.io/badge/WordPress-6.7%2B-21759b.svg)](https://wordpress.org)
&nbsp;[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4.svg)](https://php.net)

Serve clean Markdown (`Accept: text/markdown`, `.md`, `?format=md`), `/llms.txt`, and `Content-Signal` headers to AI agents — zero dependencies, zero frontend JavaScript, and a built-in cache Health Check.

No Composer runtime dependencies, no jQuery, single autoloaded option, no upsells, and no bloat.

![Mirante Settings](docs/screenshots/settings.png)

## Features

- **Markdown for Agents (`Accept: text/markdown`)**: serves clean Markdown on canonical URLs with `Content-Type: text/markdown; charset=utf-8`, `Vary: Accept`, `X-Markdown-Tokens`, and `ETag` / `304 Not Modified`, plus `.md` and `?format=md` fallbacks.
- **Safe HTML-to-Markdown conversion**: pure PHP `DOMDocument` converter with safe YAML frontmatter, GFM tables, fenced code blocks, nested lists, hidden-element stripping, and opt-in fenced reader comments.
- **`/llms.txt` & `/llms-full.txt`**: structured Markdown site guide grouped by public post type, honoring password protection, per-post exclusion, and Yoast/Rank Math/SEOPress/AIOSEO `noindex`.
- **`Content-Signal` & Discovery**: declares `ai-train`, `search`, and `ai-input` preferences via HTTP headers without touching `robots.txt` (zero conflict with Cloudflare or SEO plugins), plus `<link rel="alternate" type="text/markdown">` and RFC 8288 `Link` headers.
- **Live Preview & Health Check**: clean WordPress-native settings UI with live Markdown & `/llms.txt` previews, page switcher, token-savings badge, Copy buttons, and a live loopback Health Check that catches page-cache poisoning.
- **Portable JSON Export & Import**: transfer settings across sites cleanly.

## Installation

### From Release ZIP (recommended)

1. Download `mirante.zip` from [Releases](https://github.com/HeyRenan/mirante/releases).
2. In WordPress admin, go to **Plugins → Add New → Upload Plugin** and activate **Mirante**.
3. Configure at **Settings → Mirante**.

### Composer

```bash
composer require heyrenan/mirante
```

### Manual / Git

```bash
cd wp-content/plugins
git clone https://github.com/HeyRenan/mirante.git
```

## Developer Hooks

```php
// Override default settings
add_filter('mirante_defaults', function (array $defaults): array {
    $defaults['signal_ai_train'] = 'yes';
    return $defaults;
});

// Filter resolved options at runtime
add_filter('mirante_options', function (array $options): array {
    return $options;
});

// Customize rendered HTML before Markdown conversion (e.g. inject ACF fields)
add_filter('mirante_post_html', function (string $html, WP_Post $post, array $options): string {
    return $html;
}, 10, 3);

// Customize final Markdown output
add_filter('mirante_post_markdown', function (string $markdown, WP_Post $post, array $options): string {
    return $markdown;
}, 10, 3);

// Customize /llms.txt and /llms-full.txt output
add_filter('mirante_llms_txt', function (string $output, array $options): string {
    return $output;
}, 10, 2);

// Customize token estimate calculation
add_filter('mirante_token_estimate', function (int $tokens, string $markdown): int {
    return $tokens;
}, 10, 2);
```

## Development & Tests

```bash
find . -name '*.php' -print0 | xargs -0 -n1 php -l
node --check assets/admin.js
php tests/run.php
```
