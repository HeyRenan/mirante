<?php

declare(strict_types=1);

namespace Mirante;

if (!defined('ABSPATH')) {
    exit;
}

final class DiscoveryHeaders
{
    public function register(): void
    {
        add_action('send_headers', [$this, 'sendHeaders']);
        add_action('wp_head', [$this, 'renderHeadDiscovery'], 2);
    }

    public function sendHeaders(): void
    {
        if (is_admin() || headers_sent()) {
            return;
        }

        $options = Options::get();
        if (empty($options['enabled'])) {
            return;
        }

        if (!empty($options['content_signal_enabled'])) {
            $signal = self::buildContentSignalHeader($options);
            if ($signal !== '') {
                header('Content-Signal: ' . $signal);
            }
        }

        if (!empty($options['discovery_headers'])) {
            $link = self::buildLinkHeader($options, home_url('/'));
            if ($link !== '') {
                // Keep WordPress's default REST API Link header intact.
                header('Link: ' . $link, false);
            }

            if (!empty($options['markdown_enabled'])) {
                $altHeader = self::buildAlternateLinkHeader($this->currentAlternateUrl($options));
                if ($altHeader !== '') {
                    header('Link: ' . $altHeader, false);
                }
            }
        }
    }

    public function renderHeadDiscovery(): void
    {
        $options = Options::get();
        if (empty($options['enabled']) || empty($options['markdown_enabled']) || empty($options['discovery_headers'])) {
            return;
        }

        $targetUrl = $this->currentAlternateUrl($options);
        if ($targetUrl === '') {
            return;
        }

        printf(
            "<link rel=\"alternate\" type=\"text/markdown\" href=\"%s\">\n",
            esc_url($targetUrl)
        );
    }

    /**
     * Build the Content-Signal header value (ai-train, search, ai-input).
     *
     * @param array<string, mixed> $options
     */
    public static function buildContentSignalHeader(array $options): string
    {
        if (empty($options['enabled']) || empty($options['content_signal_enabled'])) {
            return '';
        }

        $train = ($options['signal_ai_train'] ?? 'no') === 'yes' ? 'yes' : 'no';
        $search = ($options['signal_search'] ?? 'yes') === 'yes' ? 'yes' : 'no';
        $input = ($options['signal_ai_input'] ?? 'yes') === 'yes' ? 'yes' : 'no';

        return sprintf('ai-train=%s, search=%s, ai-input=%s', $train, $search, $input);
    }

    /**
     * Build RFC 8288 Link response header advertising /llms.txt.
     *
     * @param array<string, mixed> $options
     */
    public static function buildLinkHeader(array $options, string $homeUrl): string
    {
        if (empty($options['enabled']) || empty($options['discovery_headers']) || empty($options['llms_txt_enabled'])) {
            return '';
        }

        $base = rtrim($homeUrl, '/');

        return sprintf('<%s/llms.txt>; rel="describedby"; type="text/markdown"', $base);
    }

    /**
     * Build RFC 8288 Link response header advertising the page's Markdown representation.
     */
    public static function buildAlternateLinkHeader(string $alternateUrl): string
    {
        $clean = trim($alternateUrl);
        if ($clean === '') {
            return '';
        }

        return sprintf('<%s>; rel="alternate"; type="text/markdown"', $clean);
    }

    /**
     * Build RFC 8288 Link response header pointing alternate Markdown endpoints to the canonical HTML URL.
     */
    public static function buildCanonicalLinkHeader(string $canonicalUrl): string
    {
        $clean = trim($canonicalUrl);
        if ($clean === '') {
            return '';
        }

        return sprintf('<%s>; rel="canonical"', $clean);
    }

    /**
     * Build Cache-Control header: public edge caching for dedicated alternate endpoints,
     * and private no-cache for canonical Accept-negotiated responses to prevent cache poisoning.
     */
    public static function buildCacheControlHeader(int $cacheTtl, bool $isPublicCacheable): string
    {
        if (!$isPublicCacheable) {
            return 'private, no-cache';
        }

        if ($cacheTtl <= 0) {
            return 'no-cache';
        }

        return 'public, max-age=' . $cacheTtl;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function currentAlternateUrl(array $options): string
    {
        if (empty($options['suffix_enabled'])) {
            return '';
        }

        if (is_singular()) {
            $post = get_queried_object();
            if (!$post instanceof \WP_Post) {
                return '';
            }
            $allowedTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
            if (!in_array($post->post_type, $allowedTypes, true) || $post->post_password !== '') {
                return '';
            }
            if (!empty($options['respect_noindex']) && Options::isPostNoindex((int) $post->ID)) {
                return '';
            }
            $permalink = get_permalink($post);
            if (!is_string($permalink) || $permalink === '') {
                return '';
            }

            return MarkdownEndpoint::markdownUrlFor($permalink);
        }

        if (is_front_page() || is_home()) {
            return rtrim(home_url('/'), '/') . '/index.md';
        }

        return '';
    }
}
