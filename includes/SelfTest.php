<?php

declare(strict_types=1);

namespace Mirante;

if (!defined('ABSPATH')) {
    exit;
}

final class SelfTest
{
    public const AJAX_ACTION = 'mirante_selftest';
    public const NONCE_ACTION = 'mirante_selftest';

    public function register(): void
    {
        add_action('wp_ajax_' . self::AJAX_ACTION, [$this, 'handleAjax']);
    }

    public function handleAjax(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'mirante')], 403);
        }

        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        $options = Options::get();
        $sampleUrl = $this->findSampleUrl($options);
        $homeUrl = home_url('/');

        $responses = [
            'human_html'           => $this->probe($homeUrl, ['Accept' => 'text/html,application/xhtml+xml']),
            'markdown_negotiation' => $this->probe($sampleUrl, ['Accept' => 'text/markdown']),
            'markdown_suffix'      => $this->probe(MarkdownEndpoint::markdownUrlFor($sampleUrl), ['Accept' => '*/*']),
            'llms_txt'             => $this->probe(rtrim($homeUrl, '/') . '/llms.txt', ['Accept' => 'text/markdown, text/plain']),
        ];

        $result = self::evaluateChecks($responses, $options);
        $result['sample_url'] = $sampleUrl;

        wp_send_json_success($result);
    }

    /**
     * Evaluate loopback HTTP probe results deterministically.
     *
     * @param array<string, array{code: int, headers: array<string, string>, body: string, error?: string}> $responses
     * @param array<string, mixed> $options
     * @return array{
     *   score: int,
     *   passed: int,
     *   total: int,
     *   checks: array<int, array{id: string, label: string, status: string, detail: string, fix: string}>
     * }
     */
    public static function evaluateChecks(array $responses, array $options): array
    {
        $checks = [
            self::evaluateHumanHtml($responses['human_html'] ?? []),
            self::evaluateMarkdownNegotiation($responses['markdown_negotiation'] ?? [], $options),
            self::evaluateMarkdownSuffix($responses['markdown_suffix'] ?? [], $options),
            self::evaluateLlmsTxt($responses['llms_txt'] ?? [], $options),
        ];

        $passed = 0;
        $points = 0.0;
        foreach ($checks as $check) {
            if ($check['status'] === 'pass') {
                $passed++;
                $points += 1.0;
            } elseif ($check['status'] === 'warn') {
                $points += 0.5;
            }
        }

        $total = count($checks);
        $score = (int) round(($points / max(1, $total)) * 100);

        return [
            'score'  => $score,
            'passed' => $passed,
            'total'  => $total,
            'checks' => $checks,
        ];
    }

    /**
     * @param array<string, mixed> $response
     * @return array{id: string, label: string, status: string, detail: string, fix: string}
     */
    private static function evaluateHumanHtml(array $response): array
    {
        $id = 'human_html';
        $label = __('Human visitors receive HTML', 'mirante');

        if (!empty($response['error'])) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'fail',
                'detail' => (string) $response['error'],
                'fix'    => __('Ensure the site can perform loopback HTTP requests to itself.', 'mirante'),
            ];
        }

        $code = (int) ($response['code'] ?? 0);
        $headers = self::normalizeHeaders($response['headers'] ?? []);
        $ct = strtolower($headers['content-type'] ?? '');
        $body = (string) ($response['body'] ?? '');

        if ($code < 200 || $code >= 400) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'fail',
                /* translators: %d: HTTP status code. */
                'detail' => sprintf(__('Homepage returned HTTP %d.', 'mirante'), $code),
                'fix'    => __('Verify your homepage resolves cleanly with HTTP 200.', 'mirante'),
            ];
        }

        if (str_contains($ct, 'text/markdown') || (!empty($headers['x-mirante']) && str_starts_with(ltrim($body), '---'))) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'fail',
                'detail' => __('Cache poisoning detected: Accept: text/html received Markdown.', 'mirante'),
                'fix'    => __('Your page cache is ignoring Vary: Accept. Disable content negotiation or split cache keys by Accept header in Nginx/Cloudflare/WP Rocket.', 'mirante'),
            ];
        }

        if (str_contains($ct, 'text/html')) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'pass',
                'detail' => __('HTTP 200 with text/html; no Markdown leak.', 'mirante'),
                'fix'    => '',
            ];
        }

        return [
            'id'     => $id,
            'label'  => $label,
            'status' => 'warn',
            /* translators: %s: HTTP Content-Type header value. */
            'detail' => sprintf(__('Unexpected Content-Type: %s', 'mirante'), $ct !== '' ? $ct : 'none'),
            'fix'    => __('Check reverse proxy or CDN Content-Type headers.', 'mirante'),
        ];
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, mixed> $options
     * @return array{id: string, label: string, status: string, detail: string, fix: string}
     */
    private static function evaluateMarkdownNegotiation(array $response, array $options): array
    {
        $id = 'markdown_negotiation';
        $label = __('Agents receive Markdown (Accept: text/markdown)', 'mirante');

        if (empty($options['enabled']) || empty($options['markdown_enabled']) || empty($options['negotiation_enabled'])) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'warn',
                'detail' => __('HTTP Accept: text/markdown negotiation is disabled in settings.', 'mirante'),
                'fix'    => __('Enable Markdown conversion and Accept negotiation to match Cloudflare Markdown for Agents.', 'mirante'),
            ];
        }

        if (!empty($response['error'])) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'fail',
                'detail' => (string) $response['error'],
                'fix'    => __('Allow loopback requests on this server.', 'mirante'),
            ];
        }

        $code = (int) ($response['code'] ?? 0);
        $headers = self::normalizeHeaders($response['headers'] ?? []);
        $ct = strtolower($headers['content-type'] ?? '');
        $vary = strtolower($headers['vary'] ?? '');
        $tokens = $headers['x-markdown-tokens'] ?? '';
        $signal = $headers['content-signal'] ?? '';

        if ($code === 200 && str_contains($ct, 'text/markdown')) {
            $missing = [];
            if (!str_contains($vary, 'accept') || $tokens === '') {
                $missing[] = 'Vary: Accept / X-Markdown-Tokens';
            }
            if (!empty($options['content_signal_enabled']) && $signal === '') {
                $missing[] = 'Content-Signal';
            }

            if ($missing !== []) {
                return [
                    'id'     => $id,
                    'label'  => $label,
                    'status' => 'warn',
                    /* translators: %s: comma-separated HTTP header names. */
                    'detail' => sprintf(__('Markdown served, but a proxy or cache stripped %s.', 'mirante'), implode(', ', $missing)),
                    'fix'    => __('Ensure your CDN or web server preserves Vary: Accept and Content-Signal headers.', 'mirante'),
                ];
            }

            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'pass',
                /* translators: %s: estimated token count. */
                'detail' => sprintf(__('HTTP 200 text/markdown with Vary: Accept (~%s tokens).', 'mirante'), $tokens),
                'fix'    => '',
            ];
        }

        return [
            'id'     => $id,
            'label'  => $label,
            'status' => 'fail',
            /* translators: 1: HTTP status code, 2: HTTP Content-Type header value. */
            'detail' => sprintf(__('Expected text/markdown, got HTTP %1$d (%2$s).', 'mirante'), $code, $ct !== '' ? $ct : 'unknown'),
            'fix'    => __('A static page cache (WP Rocket, LiteSpeed, Nginx FastCGI, Cloudflare APO) served cached HTML before PHP ran. Bypass cache when HTTP_ACCEPT contains text/markdown, or use .md fallback URLs.', 'mirante'),
        ];
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, mixed> $options
     * @return array{id: string, label: string, status: string, detail: string, fix: string}
     */
    private static function evaluateMarkdownSuffix(array $response, array $options): array
    {
        $id = 'markdown_suffix';
        $label = __('Fallback endpoint (?format=md / .md)', 'mirante');

        if (empty($options['enabled']) || empty($options['markdown_enabled']) || empty($options['suffix_enabled'])) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'warn',
                'detail' => __('Fallback .md and ?format=md endpoints are disabled.', 'mirante'),
                'fix'    => __('Enable URL fallbacks so agents that cannot customize Accept headers can still fetch Markdown.', 'mirante'),
            ];
        }

        if (!empty($response['error'])) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'fail',
                'detail' => (string) $response['error'],
                'fix'    => __('Allow loopback requests to test ?format=md.', 'mirante'),
            ];
        }

        $code = (int) ($response['code'] ?? 0);
        $headers = self::normalizeHeaders($response['headers'] ?? []);
        $ct = strtolower($headers['content-type'] ?? '');

        if ($code === 200 && str_contains($ct, 'text/markdown')) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'pass',
                'detail' => __('HTTP 200 text/markdown served cleanly on fallback URL.', 'mirante'),
                'fix'    => '',
            ];
        }

        return [
            'id'     => $id,
            'label'  => $label,
            'status' => 'fail',
            /* translators: 1: HTTP status code, 2: HTTP Content-Type header value. */
            'detail' => sprintf(__('Fallback returned HTTP %1$d (%2$s).', 'mirante'), $code, $ct !== '' ? $ct : 'unknown'),
            'fix'    => __('Check rewrite rules or exclude ?format=md from static page caching.', 'mirante'),
        ];
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, mixed> $options
     * @return array{id: string, label: string, status: string, detail: string, fix: string}
     */
    private static function evaluateLlmsTxt(array $response, array $options): array
    {
        $id = 'llms_txt';
        $label = __('/llms.txt index availability', 'mirante');

        if (empty($options['enabled']) || empty($options['llms_txt_enabled'])) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'warn',
                'detail' => __('/llms.txt is disabled in settings.', 'mirante'),
                'fix'    => __('Enable /llms.txt to provide agents with a curated index of your site.', 'mirante'),
            ];
        }

        if (!empty($response['error'])) {
            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'fail',
                'detail' => (string) $response['error'],
                'fix'    => __('Allow loopback requests to /llms.txt.', 'mirante'),
            ];
        }

        $code = (int) ($response['code'] ?? 0);
        $headers = self::normalizeHeaders($response['headers'] ?? []);
        $ct = strtolower($headers['content-type'] ?? '');

        if ($code === 200 && (str_contains($ct, 'text/markdown') || str_contains($ct, 'text/plain'))) {
            if (empty($headers['x-mirante'])) {
                return [
                    'id'     => $id,
                    'label'  => $label,
                    'status' => 'warn',
                    'detail' => __('/llms.txt is served by another plugin or a static file instead of Mirante.', 'mirante'),
                    'fix'    => __('Disable /llms.txt in Mirante to keep the existing file (e.g., Yoast SEO), or remove the static /llms.txt file and disable the other plugin feature.', 'mirante'),
                ];
            }

            return [
                'id'     => $id,
                'label'  => $label,
                'status' => 'pass',
                'detail' => __('HTTP 200 text/markdown served at /llms.txt.', 'mirante'),
                'fix'    => '',
            ];
        }

        return [
            'id'     => $id,
            'label'  => $label,
            'status' => 'fail',
            /* translators: 1: HTTP status code, 2: HTTP Content-Type header value. */
            'detail' => sprintf(__('/llms.txt returned HTTP %1$d (%2$s).', 'mirante'), $code, $ct !== '' ? $ct : 'unknown'),
            'fix'    => __('Remove any static /llms.txt file or ensure web server passes /llms.txt through WordPress.', 'mirante'),
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    private function findSampleUrl(array $options): string
    {
        $postTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        if (function_exists('get_posts')) {
            $posts = get_posts([
                'post_type'      => $postTypes,
                'post_status'    => 'publish',
                'posts_per_page' => 15,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'has_password'   => false,
                'no_found_rows'  => true,
            ]);
            if (is_array($posts)) {
                $respectNoindex = !empty($options['respect_noindex']);
                foreach ($posts as $post) {
                    if (!$post instanceof \WP_Post || $post->post_password !== '') {
                        continue;
                    }
                    if ($respectNoindex && Options::isPostNoindex((int) $post->ID)) {
                        continue;
                    }
                    $url = get_permalink($post);
                    if (is_string($url) && $url !== '') {
                        return $url;
                    }
                }
            }
        }

        return home_url('/');
    }

    /**
     * @param array<string, string> $headers
     * @return array{code: int, headers: array<string, string>, body: string, error?: string}
     */
    private function probe(string $url, array $headers): array
    {
        $response = wp_remote_get($url, [
            'timeout'     => 8,
            'redirection' => 3,
            'sslverify'   => apply_filters('https_local_ssl_verify', false),
            'headers'     => $headers,
        ]);

        if (is_wp_error($response)) {
            return [
                'code'    => 0,
                'headers' => [],
                'body'    => '',
                'error'   => $response->get_error_message(),
            ];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $rawHeaders = wp_remote_retrieve_headers($response);
        $headerArray = [];

        if (is_object($rawHeaders) && method_exists($rawHeaders, 'getAll')) {
            $rawHeaders = $rawHeaders->getAll();
        }
        if (is_array($rawHeaders)) {
            foreach ($rawHeaders as $key => $val) {
                $headerArray[strtolower((string) $key)] = is_array($val) ? implode(', ', $val) : (string) $val;
            }
        }

        return [
            'code'    => $code,
            'headers' => $headerArray,
            'body'    => (string) wp_remote_retrieve_body($response),
        ];
    }

    /**
     * @param array<string, mixed> $headers
     * @return array<string, string>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $key => $value) {
            if (is_scalar($value)) {
                $out[strtolower((string) $key)] = (string) $value;
            }
        }

        return $out;
    }
}
