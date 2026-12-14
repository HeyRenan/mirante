<?php

declare(strict_types=1);

namespace Mirante;

if (!defined('ABSPATH')) {
    exit;
}

final class Options
{
    public const SIGNAL_VALUES = ['yes', 'no'];
    public const EXCLUSION_META_KEYS = [
        '_mirante_exclude',
        '_yoast_wpseo_meta-robots-noindex',
        'rank_math_robots',
        '_seopress_robots_index',
        '_aioseo_robots_noindex',
    ];
    private const ARCHIVE_VERSION_TRANSIENT = 'mirante_md_archive_ver';

    /**
     * Return default plugin options.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $base = [
            'enabled'                => true,
            'markdown_enabled'       => true,
            'negotiation_enabled'    => true,
            'suffix_enabled'         => true,
            'include_frontmatter'    => true,
            'strip_hidden'           => true,
            'include_comments'       => false,
            'post_types'             => ['post', 'page'],
            'respect_noindex'        => true,
            'cache_ttl'              => 3600,
            'llms_txt_enabled'       => true,
            'llms_full_enabled'      => false,
            'llms_intro'             => '',
            'llms_max_items'         => 50,
            'llms_taxonomies'        => [],
            'llms_extra_markdown'    => '',
            'content_signal_enabled' => true,
            'signal_ai_train'        => 'no',
            'signal_search'          => 'yes',
            'signal_ai_input'        => 'yes',
            'discovery_headers'      => true,
        ];

        $filtered = apply_filters('mirante_defaults', $base);

        return is_array($filtered) ? array_merge($base, $filtered) : $base;
    }

    /**
     * Retrieve sanitized plugin options merged with defaults.
     *
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        $saved = get_option(MIRANTE_OPTION, null);
        $options = (is_array($saved) && $saved !== []) ? self::sanitize($saved) : self::defaults();
        $filtered = apply_filters('mirante_options', $options);

        if (is_array($filtered) && $filtered !== $options) {
            return self::sanitize($filtered);
        }

        return $options;
    }

    /**
     * Sanitize and normalize plugin options.
     *
     * @return array<string, mixed>
     */
    public static function sanitize(mixed $input): array
    {
        $defaults = self::defaults();

        if (!is_array($input)) {
            return $defaults;
        }

        $postTypes = self::sanitizePostTypes($input['post_types'] ?? null, (array) $defaults['post_types']);

        return [
            'enabled'                => self::sanitizeBool($input, 'enabled', (bool) $defaults['enabled']),
            'markdown_enabled'       => self::sanitizeBool($input, 'markdown_enabled', (bool) $defaults['markdown_enabled']),
            'negotiation_enabled'    => self::sanitizeBool($input, 'negotiation_enabled', (bool) $defaults['negotiation_enabled']),
            'suffix_enabled'         => self::sanitizeBool($input, 'suffix_enabled', (bool) $defaults['suffix_enabled']),
            'include_frontmatter'    => self::sanitizeBool($input, 'include_frontmatter', (bool) $defaults['include_frontmatter']),
            'strip_hidden'           => self::sanitizeBool($input, 'strip_hidden', (bool) $defaults['strip_hidden']),
            'include_comments'       => self::sanitizeBool($input, 'include_comments', (bool) $defaults['include_comments']),
            'post_types'             => $postTypes,
            'respect_noindex'        => self::sanitizeBool($input, 'respect_noindex', (bool) $defaults['respect_noindex']),
            'cache_ttl'              => self::clampInt($input['cache_ttl'] ?? null, 0, 86400, (int) $defaults['cache_ttl']),
            'llms_txt_enabled'       => self::sanitizeBool($input, 'llms_txt_enabled', (bool) $defaults['llms_txt_enabled']),
            'llms_full_enabled'      => self::sanitizeBool($input, 'llms_full_enabled', (bool) $defaults['llms_full_enabled']),
            'llms_intro'             => self::sanitizeTextarea($input['llms_intro'] ?? null, 500),
            'llms_max_items'         => self::clampInt($input['llms_max_items'] ?? null, 5, 200, (int) $defaults['llms_max_items']),
            'llms_taxonomies'        => self::sanitizeTaxonomies($input['llms_taxonomies'] ?? null),
            'llms_extra_markdown'    => self::sanitizeTextarea($input['llms_extra_markdown'] ?? null, 4000),
            'content_signal_enabled' => self::sanitizeBool($input, 'content_signal_enabled', (bool) $defaults['content_signal_enabled']),
            'signal_ai_train'        => self::sanitizeEnum($input['signal_ai_train'] ?? null, self::SIGNAL_VALUES, (string) $defaults['signal_ai_train']),
            'signal_search'          => self::sanitizeEnum($input['signal_search'] ?? null, self::SIGNAL_VALUES, (string) $defaults['signal_search']),
            'signal_ai_input'        => self::sanitizeEnum($input['signal_ai_input'] ?? null, self::SIGNAL_VALUES, (string) $defaults['signal_ai_input']),
            'discovery_headers'      => self::sanitizeBool($input, 'discovery_headers', (bool) $defaults['discovery_headers']),
        ];
    }

    /**
     * Build deterministic cache keys and handle per-post or global invalidation.
     */
    public static function cacheVersion(): string
    {
        $version = get_option(MIRANTE_CACHE_VERSION_OPTION, '1');

        return is_scalar($version) && (string) $version !== '' ? (string) $version : '1';
    }

    public static function bumpCacheVersion(): void
    {
        update_option(MIRANTE_CACHE_VERSION_OPTION, (string) time() . '-' . wp_rand(100, 999), true);
    }

    /**
     * Shared transients serve every visitor, so only anonymous requests may read or write them.
     */
    public static function canUseSharedCache(int $ttl): bool
    {
        return $ttl > 0 && !(function_exists('is_user_logged_in') && is_user_logged_in());
    }

    public static function postCacheKey(int $postId): string
    {
        return 'mirante_md_' . md5(self::cacheVersion() . '|post|' . $postId);
    }

    public static function archiveCacheVersion(): string
    {
        if (function_exists('get_transient')) {
            $version = get_transient(self::ARCHIVE_VERSION_TRANSIENT);
            if (is_string($version) && $version !== '') {
                return $version;
            }
        }

        $version = self::cacheVersion() . '-' . sprintf('%.6f', microtime(true)) . '-' . wp_rand(100, 999);
        if (function_exists('set_transient')) {
            set_transient(self::ARCHIVE_VERSION_TRANSIENT, $version, 86400);
        }

        return $version;
    }

    public static function invalidateArchiveCache(): void
    {
        if (function_exists('delete_transient')) {
            delete_transient(self::ARCHIVE_VERSION_TRANSIENT);
        }
    }

    public static function archiveCacheKey(string $path): string
    {
        return 'mirante_md_' . md5(self::archiveCacheVersion() . '|archive|' . $path);
    }

    public static function llmsCacheKey(bool $isFull): string
    {
        return 'mirante_llms_' . md5(self::cacheVersion() . ($isFull ? '|full' : '|index'));
    }

    public static function invalidatePostCache(int $postId): void
    {
        if ($postId <= 0) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (function_exists('wp_is_post_revision') && wp_is_post_revision($postId)) {
            return;
        }

        if (function_exists('wp_is_post_autosave') && wp_is_post_autosave($postId)) {
            return;
        }

        if (function_exists('delete_transient')) {
            delete_transient(self::postCacheKey($postId));
            self::invalidateLlmsCache();
            self::invalidateArchiveCache();
        }
    }

    public static function invalidateLlmsCache(): void
    {
        if (function_exists('delete_transient')) {
            delete_transient(self::llmsCacheKey(false));
            delete_transient(self::llmsCacheKey(true));
        }
    }

    /**
     * Match an ETag against an RFC 9110 If-None-Match header value.
     */
    public static function etagMatches(string $etag, string $ifNoneMatch): bool
    {
        $trimmed = trim($ifNoneMatch);
        if ($trimmed === '' || $etag === '') {
            return false;
        }

        if ($trimmed === '*') {
            return true;
        }

        $normalize = static function (string $value): string {
            $v = trim($value);
            if (str_starts_with($v, 'W/') || str_starts_with($v, 'w/')) {
                $v = trim(substr($v, 2));
            }
            return $v;
        };

        $target = $normalize($etag);
        foreach (explode(',', $trimmed) as $candidate) {
            $clean = trim($candidate);
            if ($clean === '*') {
                return true;
            }
            if ($normalize($clean) === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether a post is excluded via plugin meta or major SEO plugins' noindex flags.
     */
    public static function isPostNoindex(int $postId): bool
    {
        if ($postId <= 0 || !function_exists('get_post_meta')) {
            return false;
        }

        if (get_post_meta($postId, '_mirante_exclude', true) === '1') {
            return true;
        }

        return self::hasSeoNoindex($postId);
    }

    /**
     * Check whether major SEO plugins mark a post as noindex.
     */
    public static function hasSeoNoindex(int $postId): bool
    {
        if ($postId <= 0 || !function_exists('get_post_meta')) {
            return false;
        }

        if ((string) get_post_meta($postId, '_yoast_wpseo_meta-robots-noindex', true) === '1') {
            return true;
        }

        $rankMath = get_post_meta($postId, 'rank_math_robots', true);
        if (is_array($rankMath) && in_array('noindex', $rankMath, true)) {
            return true;
        }
        if (is_string($rankMath) && str_contains($rankMath, 'noindex')) {
            return true;
        }

        if (strtolower((string) get_post_meta($postId, '_seopress_robots_index', true)) === 'yes') {
            return true;
        }

        $aioseo = get_post_meta($postId, '_aioseo_robots_noindex', true);

        return $aioseo === '1' || $aioseo === 1 || $aioseo === true;
    }

    /**
     * Strip query string and WordPress subdirectory prefix to yield a clean leading-slash path.
     */
    public static function normalizeRequestPath(string $requestUri, string $homeUrl): string
    {
        $rawPath = (string) (wp_parse_url($requestUri, PHP_URL_PATH) ?: '/');
        $basePath = (string) (wp_parse_url($homeUrl, PHP_URL_PATH) ?: '');
        $basePath = rtrim($basePath, '/');

        if ($basePath !== '' && str_starts_with($rawPath, $basePath)) {
            $rest = substr($rawPath, strlen($basePath));
            if ($rest === '' || str_starts_with($rest, '/')) {
                $rawPath = $rest === '' ? '/' : $rest;
            }
        }

        return '/' . ltrim($rawPath, '/');
    }

    /**
     * Read and sanitize a scalar HTTP server header or request URI value.
     */
    public static function serverString(string $key, string $fallback = ''): string
    {
        if (!isset($_SERVER[$key]) || !is_string($_SERVER[$key])) {
            return $fallback;
        }

        return sanitize_text_field(wp_unslash($_SERVER[$key]));
    }

    public static function isHeadRequest(): bool
    {
        return strtoupper(self::serverString('REQUEST_METHOD', 'GET')) === 'HEAD';
    }

    /**
     * @param array<int, string> $fallback
     * @return array<int, string>
     */
    private static function sanitizePostTypes(mixed $value, array $fallback): array
    {
        if (!is_array($value)) {
            return $fallback;
        }

        $allowed = function_exists('get_post_types')
            ? array_keys(get_post_types(['public' => true], 'names'))
            : ['post', 'page'];

        $clean = [];
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $key = sanitize_key((string) $item);
            if ($key === '' || $key === 'attachment') {
                continue;
            }
            if ($allowed === [] || in_array($key, $allowed, true)) {
                $clean[$key] = $key;
            }
        }

        return $clean !== [] ? array_values($clean) : ['post', 'page'];
    }

    /**
     * @return array<int, string>
     */
    private static function sanitizeTaxonomies(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $allowed = function_exists('get_taxonomies')
            ? array_keys(get_taxonomies(['public' => true], 'names'))
            : ['category', 'post_tag'];

        $clean = [];
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $key = sanitize_key((string) $item);
            if ($key === '' || $key === 'post_format') {
                continue;
            }
            if ($allowed === [] || in_array($key, $allowed, true)) {
                $clean[$key] = $key;
            }
        }

        return array_values($clean);
    }

    private static function scalarString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function sanitizeTextarea(mixed $value, int $maxLen): string
    {
        $clean = sanitize_textarea_field(self::scalarString($value));

        return mb_substr($clean, 0, $maxLen);
    }

    /**
     * @param array<int, string> $allowed
     */
    private static function sanitizeEnum(mixed $value, array $allowed, string $fallback): string
    {
        $clean = sanitize_key(self::scalarString($value));

        return in_array($clean, $allowed, true) ? $clean : $fallback;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function sanitizeBool(array $input, string $key, bool $fallback): bool
    {
        if (!array_key_exists($key, $input)) {
            return $fallback;
        }

        $value = $input[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_scalar($value)) {
            $normalized = strtolower(trim((string) $value));
            if (in_array($normalized, ['0', 'false', 'off', 'no', ''], true)) {
                return false;
            }
            if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
                return true;
            }
        }

        return !empty($value);
    }

    private static function clampInt(mixed $value, int $min, int $max, int $fallback): int
    {
        if (!is_scalar($value) || !is_numeric((string) $value)) {
            return $fallback;
        }

        return max($min, min($max, (int) $value));
    }
}
