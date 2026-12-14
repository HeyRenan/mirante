<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/../');
define('MIRANTE_VERSION', '1.2.0');
define('MIRANTE_FILE', dirname(__DIR__) . '/mirante.php');
define('MIRANTE_DIR', dirname(__DIR__) . '/');
define('MIRANTE_URL', 'https://example.test/wp-content/plugins/mirante/');
define('MIRANTE_OPTION', 'mirante_settings');
define('MIRANTE_CACHE_VERSION_OPTION', 'mirante_cache_version');

$GLOBALS['mirante_test_options'] = [];
$GLOBALS['mirante_test_transients'] = [];
$GLOBALS['mirante_test_post_meta'] = [];
$GLOBALS['mirante_test_post_terms'] = [];
$GLOBALS['mirante_test_posts'] = [];
$GLOBALS['mirante_test_comments'] = [];
$GLOBALS['mirante_test_actions'] = [];
$GLOBALS['mirante_test_filters'] = [];
$GLOBALS['mirante_test_enqueued_styles'] = [];
$GLOBALS['mirante_test_enqueued_scripts'] = [];
$GLOBALS['mirante_test_inline_scripts'] = [];
$GLOBALS['mirante_test_can_manage'] = true;
$GLOBALS['mirante_test_is_admin'] = false;

class WP_Post
{
    public int $ID = 0;
    public string $post_title = '';
    public string $post_content = '';
    public string $post_excerpt = '';
    public string $post_status = 'publish';
    public string $post_type = 'post';
    public string $post_password = '';
    public string $post_name = 'sample';
    public string $post_date_gmt = '2026-12-01 12:00:00';
    public string $post_modified_gmt = '2026-12-01 12:00:00';
    public int $post_author = 1;

    /**
     * @param array<string, mixed> $props
     */
    public function __construct(array $props = [])
    {
        foreach ($props as $key => $value) {
            if (property_exists($this, $key)) {
                $this->{$key} = $value;
            }
        }
    }
}

class WP
{
    public string $request = '';
    /** @var array<string, mixed> */
    public array $query_vars = [];
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    foreach ($GLOBALS['mirante_test_filters'][$hook] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }

    return $value;
}

function add_action(string $hook, callable|array $callback, int $priority = 10, int $args = 1): bool
{
    $GLOBALS['mirante_test_actions'][$hook][] = $callback;
    return true;
}

function add_filter(string $hook, callable|array $callback, int $priority = 10, int $args = 1): bool
{
    $GLOBALS['mirante_test_filters'][$hook][] = $callback;
    return true;
}

function plugin_basename(string $file): string
{
    return 'mirante/mirante.php';
}

function get_option(string $name, mixed $default = false): mixed
{
    return array_key_exists($name, $GLOBALS['mirante_test_options'])
        ? $GLOBALS['mirante_test_options'][$name]
        : $default;
}

function update_option(string $name, mixed $value, string|bool|null $autoload = null): bool
{
    $GLOBALS['mirante_test_options'][$name] = $value;
    return true;
}

function is_user_logged_in(): bool
{
    return $GLOBALS['mirante_logged_in'] ?? false;
}

function get_transient(string $key): mixed
{
    return $GLOBALS['mirante_test_transients'][$key] ?? false;
}

function set_transient(string $key, mixed $value, int $expiration = 0): bool
{
    $GLOBALS['mirante_test_transients'][$key] = $value;
    return true;
}

function delete_transient(string $key): bool
{
    unset($GLOBALS['mirante_test_transients'][$key]);
    return true;
}

function wp_is_post_revision(int|WP_Post $post): int|false
{
    return false;
}

function wp_is_post_autosave(int|WP_Post $post): int|false
{
    return false;
}

function setup_postdata(object|int $post): bool
{
    return true;
}

function wp_reset_postdata(): void
{
}

function get_post_meta(int $postId, string $key = '', bool $single = false): mixed
{
    $meta = $GLOBALS['mirante_test_post_meta'][$postId] ?? [];
    if ($key === '') {
        return $meta;
    }

    return $meta[$key] ?? ($single ? '' : []);
}

function update_post_meta(int $postId, string $key, mixed $value): bool
{
    $GLOBALS['mirante_test_post_meta'][$postId][$key] = $value;
    return true;
}

function delete_post_meta(int $postId, string $key): bool
{
    unset($GLOBALS['mirante_test_post_meta'][$postId][$key]);
    return true;
}

function get_post_types(array|string $args = [], string $output = 'names'): array
{
    if ($output === 'objects') {
        return [
            'post' => (object) ['label' => 'Posts'],
            'page' => (object) ['label' => 'Pages'],
        ];
    }

    return ['post' => 'post', 'page' => 'page'];
}

function get_post_type_object(string $postType): ?object
{
    return (object) [
        'labels' => (object) ['name' => ucfirst($postType) . 's'],
    ];
}

function get_posts(array $args = []): array
{
    $posts = $GLOBALS['mirante_test_posts'];
    if (empty($args['post_type'])) {
        return $posts;
    }

    $wantedTypes = is_array($args['post_type']) ? $args['post_type'] : [$args['post_type']];

    return array_values(array_filter(
        $posts,
        static fn ($post): bool => $post instanceof WP_Post && in_array($post->post_type, $wantedTypes, true)
    ));
}

function get_permalink(int|WP_Post $post): string
{
    $id = $post instanceof WP_Post ? $post->ID : $post;
    $slug = $post instanceof WP_Post ? $post->post_name : 'post-' . $id;
    return 'https://example.test/' . trim($slug, '/') . '/';
}

function get_the_title(int|WP_Post $post): string
{
    return $post instanceof WP_Post ? $post->post_title : 'Sample';
}

function get_the_author_meta(string $field = '', int $userId = 0): string
{
    return $field === 'display_name' ? 'Renan Cordeiro' : '';
}

function get_object_taxonomies(string $objectType, string $output = 'names'): array
{
    return ['category'];
}

function get_taxonomies(array|string $args = [], string $output = 'names'): array
{
    if ($output === 'objects') {
        return [
            'category' => (object) ['label' => 'Categories'],
            'post_tag' => (object) ['label' => 'Tags'],
        ];
    }

    return ['category' => 'category', 'post_tag' => 'post_tag'];
}

function wp_get_post_terms(int $postId, string $taxonomy, array $args = []): array
{
    return $GLOBALS['mirante_test_post_terms'][$postId][$taxonomy] ?? [];
}

function get_comments(array $args = []): array
{
    return $GLOBALS['mirante_test_comments'][$args['post_id'] ?? 0] ?? [];
}

function strip_shortcodes(string $content): string
{
    return (string) preg_replace('/\[[^\]]+\]/', '', $content);
}

function wp_rand(int $min = 0, int $max = 0): int
{
    return random_int($min, max($min, $max));
}

function sanitize_text_field(string $str): string
{
    return trim(strip_tags($str));
}

function sanitize_textarea_field(string $str): string
{
    return trim(strip_tags($str));
}

function sanitize_key(string $key): string
{
    return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key));
}

function wp_unslash(string|array $value): string|array
{
    return is_array($value) ? array_map('wp_unslash', $value) : stripslashes($value);
}

function wp_parse_url(string $url, int $component = -1): mixed
{
    return parse_url($url, $component);
}

function wp_strip_all_tags(string $text, bool $remove_breaks = false): string
{
    $text = (string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $text);
    $text = strip_tags($text);
    return $remove_breaks ? trim((string) preg_replace('/[\r\n\t ]+/', ' ', $text)) : trim($text);
}

function add_query_arg(string|array $key, mixed $value = '', string $url = ''): string
{
    if (is_string($key)) {
        $sep = str_contains($url, '?') ? '&' : '?';
        return $url . $sep . rawurlencode($key) . '=' . rawurlencode((string) $value);
    }

    return $url;
}

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function esc_html__(string $text, string $domain = 'default'): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_attr__(string $text, string $domain = 'default'): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_html_e(string $text, string $domain = 'default'): void
{
    echo htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_attr_e(string $text, string $domain = 'default'): void
{
    echo htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_attr(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_url(string $url): string
{
    return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
}

function esc_textarea(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function home_url(string $path = ''): string
{
    return 'https://example.test/' . ltrim($path, '/');
}

function admin_url(string $path = ''): string
{
    return 'https://example.test/wp-admin/' . ltrim($path, '/');
}

function get_bloginfo(string $show = ''): string
{
    return match ($show) {
        'name'        => 'Example WordPress',
        'description' => 'Clean site description',
        default       => '',
    };
}

function is_admin(): bool
{
    return $GLOBALS['mirante_test_is_admin'];
}

function wp_enqueue_style(string $handle, string $src = '', array $deps = [], string|bool|null $ver = false): void
{
    $GLOBALS['mirante_test_enqueued_styles'][$handle] = $src;
}

function wp_enqueue_script(string $handle, string $src = '', array $deps = [], string|bool|null $ver = false, array|bool $args = []): void
{
    $GLOBALS['mirante_test_enqueued_scripts'][$handle] = $src;
}

function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool
{
    $GLOBALS['mirante_test_inline_scripts'][$handle][] = ['position' => $position, 'data' => $data];
    return true;
}

function current_user_can(string $capability): bool
{
    return $GLOBALS['mirante_test_can_manage'];
}

function wp_json_encode(mixed $data, int $flags = 0): string|false
{
    return json_encode($data, $flags);
}

function checked(mixed $checked, mixed $current = true, bool $display = true): string
{
    $result = (string) $checked === (string) $current ? " checked='checked'" : '';
    if ($display) {
        echo $result;
    }
    return $result;
}

function settings_fields(string $optionGroup): void
{
    echo '<input type="hidden" name="option_page" value="' . esc_attr($optionGroup) . '">';
}

function submit_button(string $text = 'Save Changes', string $type = 'primary', string $name = 'submit', bool $wrap = true): void
{
    echo '<button type="submit">' . esc_html($text) . '</button>';
}

function post_type_supports(string $postType, string $feature): bool
{
    return true;
}

function register_post_meta(string $postType, string $metaKey, array $args): bool
{
    return true;
}

function wp_nonce_field(string|int $action = -1, string $name = '_wpnonce', bool $referer = true, bool $display = true): string
{
    $field = '<input type="hidden" name="' . esc_attr($name) . '" value="testnonce">';
    if ($display) {
        echo $field;
    }
    return $field;
}

function wp_create_nonce(string|int $action = -1): string
{
    return 'testnonce';
}

require_once dirname(__DIR__) . '/includes/Options.php';
require_once dirname(__DIR__) . '/includes/HtmlToMarkdown.php';
require_once dirname(__DIR__) . '/includes/DiscoveryHeaders.php';
require_once dirname(__DIR__) . '/includes/MarkdownEndpoint.php';
require_once dirname(__DIR__) . '/includes/LlmsTxt.php';
require_once dirname(__DIR__) . '/includes/PostMeta.php';
require_once dirname(__DIR__) . '/includes/SelfTest.php';
require_once dirname(__DIR__) . '/includes/AdminPage.php';
