<?php

declare(strict_types=1);

namespace Mirante;

if (!defined('ABSPATH')) {
    exit;
}

final class PostMeta
{
    private const NONCE_ACTION = 'mirante_post_meta_save';
    private const NONCE_NAME = 'mirante_post_meta_nonce';

    public function register(): void
    {
        add_action('init', [$this, 'registerPostMeta']);
        add_action('enqueue_block_editor_assets', [$this, 'enqueueBlockEditorAssets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueClassicMetaStyles']);
        add_action('add_meta_boxes', [$this, 'addMetaBox']);
        add_action('save_post', [$this, 'saveMetaBox']);
        add_action('added_post_meta', [$this, 'onMetaChanged'], 10, 4);
        add_action('updated_post_meta', [$this, 'onMetaChanged'], 10, 4);
        add_action('deleted_post_meta', [$this, 'onMetaChanged'], 10, 4);
        add_filter('post_row_actions', [$this, 'addRowAction'], 10, 2);
        add_filter('page_row_actions', [$this, 'addRowAction'], 10, 2);
    }

    public function registerPostMeta(): void
    {
        if (!function_exists('register_post_meta')) {
            return;
        }

        $options = Options::get();
        $postTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];

        foreach ($postTypes as $postType) {
            register_post_meta($postType, '_mirante_exclude', [
                'type'              => 'string',
                'single'            => true,
                'default'           => '',
                'show_in_rest'      => true,
                'sanitize_callback' => [self::class, 'sanitizeExcludeMeta'],
                'auth_callback'     => static function (bool $allowed, string $metaKey, mixed $postId): bool {
                    $id = is_numeric($postId) ? (int) $postId : 0;
                    return $id > 0 ? current_user_can('edit_post', $id) : current_user_can('edit_posts');
                },
            ]);
        }
    }

    public static function sanitizeExcludeMeta(mixed $value): string
    {
        return ($value === '1' || $value === 1 || $value === true) ? '1' : '';
    }

    public function onMetaChanged(mixed $metaId, int $objectId, string $metaKey, mixed $metaValue): void
    {
        if (in_array($metaKey, Options::EXCLUSION_META_KEYS, true)) {
            Options::invalidatePostCache($objectId);
        }
    }

    public function enqueueBlockEditorAssets(): void
    {
        $options = Options::get();
        if (empty($options['enabled'])) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $allowedTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        if (
            !$screen instanceof \WP_Screen
            || !$screen->is_block_editor()
            || !in_array($screen->post_type, $allowedTypes, true)
            || !post_type_supports($screen->post_type, 'custom-fields')
        ) {
            return;
        }

        $this->enqueueEditorCss();

        $jsPath = MIRANTE_DIR . 'assets/editor.js';
        $jsVer = MIRANTE_VERSION . '.' . (file_exists($jsPath) ? (string) filemtime($jsPath) : '0');

        wp_enqueue_script(
            'mirante-editor',
            MIRANTE_URL . 'assets/editor.js',
            ['wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n'],
            $jsVer,
            true
        );

        $post = $this->currentEditingPost();
        $seoNoindex = false;
        $mdUrl = '';
        $tokens = 0;

        if ($post instanceof \WP_Post) {
            $seoNoindex = !empty($options['respect_noindex']) && Options::hasSeoNoindex((int) $post->ID);
            $mdUrl = $this->markdownUrlForPost($post, $options);
            $md = MarkdownEndpoint::renderPostMarkdown($post, $options);
            $tokens = $md !== '' ? HtmlToMarkdown::estimateTokens($md) : 0;
        }

        $config = [
            'markdownEnabled' => !empty($options['markdown_enabled']),
            'suffixEnabled'   => !empty($options['suffix_enabled']),
            'seoNoindex'      => $seoNoindex,
            'mdUrl'           => $mdUrl,
            'tokens'          => $tokens,
            'labels'          => $this->editorLabels(),
        ];

        wp_add_inline_script(
            'mirante-editor',
            'window.miranteEditor = ' . wp_json_encode($config) . ';',
            'before'
        );
    }

    public function enqueueClassicMetaStyles(string $hook): void
    {
        if ($hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }

        $options = Options::get();
        if (empty($options['enabled'])) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen instanceof \WP_Screen && $screen->is_block_editor() && post_type_supports($screen->post_type, 'custom-fields')) {
            return;
        }

        $this->enqueueEditorCss();
    }

    /**
     * @param array<string, string> $actions
     * @return array<string, string>
     */
    public function addRowAction(array $actions, \WP_Post $post): array
    {
        if ($post->post_status !== 'publish' || $post->post_password !== '') {
            return $actions;
        }

        $options = Options::get();
        if (empty($options['enabled']) || empty($options['markdown_enabled'])) {
            return $actions;
        }

        $allowedTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        if (!in_array($post->post_type, $allowedTypes, true)) {
            return $actions;
        }

        if (!empty($options['respect_noindex']) && Options::isPostNoindex((int) $post->ID)) {
            return $actions;
        }

        $mdUrl = $this->markdownUrlForPost($post, $options);
        if ($mdUrl === '') {
            return $actions;
        }

        $actions['mirante_md'] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url($mdUrl),
            esc_html__('Markdown', 'mirante')
        );

        return $actions;
    }

    public function addMetaBox(): void
    {
        $options = Options::get();
        if (empty($options['enabled'])) {
            return;
        }

        $postTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        foreach ($postTypes as $postType) {
            $supportsCustomFields = function_exists('post_type_supports') && post_type_supports($postType, 'custom-fields');
            add_meta_box(
                'mirante-meta',
                __('Mirante', 'mirante'),
                [$this, 'renderMetaBox'],
                $postType,
                'side',
                'default',
                ['__back_compat_meta_box' => $supportsCustomFields]
            );
        }
    }

    public function renderMetaBox(\WP_Post $post): void
    {
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME);
        $excluded = get_post_meta((int) $post->ID, '_mirante_exclude', true) === '1';
        $options = Options::get();
        $labels = $this->editorLabels();
        $seoNoindex = !empty($options['respect_noindex']) && Options::hasSeoNoindex((int) $post->ID);

        $statusTone = 'muted';
        $statusText = $labels['statusDraft'];
        if (empty($options['markdown_enabled'])) {
            $statusText = $labels['statusDisabled'];
        } elseif ($excluded) {
            $statusText = $labels['statusExcluded'];
        } elseif ($post->post_password !== '') {
            $statusTone = 'warn';
            $statusText = $labels['statusProtected'];
        } elseif ($seoNoindex) {
            $statusTone = 'warn';
            $statusText = $labels['statusNoindex'];
        } elseif ($post->post_status === 'publish') {
            $statusTone = 'active';
            $statusText = $labels['statusExposed'];
        }

        $mdUrl = ($post->post_status === 'publish' && !$excluded && $post->post_password === '' && !$seoNoindex && !empty($options['markdown_enabled']))
            ? $this->markdownUrlForPost($post, $options)
            : '';
        ?>
        <div class="mirante-meta-box">
            <div class="mirante-editor-status">
                <span class="mirante-editor-status__state">
                    <span class="mirante-editor-dot is-<?php echo esc_attr($statusTone); ?>" aria-hidden="true"></span>
                    <span><?php echo esc_html($statusText); ?></span>
                </span>
            </div>

            <label class="mirante-meta-toggle">
                <input type="checkbox" name="mirante_exclude" value="1" <?php checked($excluded, true); ?>>
                <span>
                    <strong><?php echo esc_html($labels['toggleLabel']); ?></strong>
                    <span class="mirante-meta-toggle__help"><?php echo esc_html($labels['toggleHelp']); ?></span>
                </span>
            </label>

            <?php if ($mdUrl !== '') : ?>
                <div class="mirante-editor-actions">
                    <a class="mirante-editor-btn" href="<?php echo esc_url($mdUrl); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html($labels['viewMarkdown']); ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public function saveMetaBox(int $postId): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (wp_is_post_revision($postId)) {
            return;
        }

        if (!isset($_POST[self::NONCE_NAME]) || !is_string($_POST[self::NONCE_NAME])) {
            return;
        }

        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE_NAME])), self::NONCE_ACTION)) {
            return;
        }

        if (!current_user_can('edit_post', $postId)) {
            return;
        }

        $newExcluded = isset($_POST['mirante_exclude'])
            && is_string($_POST['mirante_exclude'])
            && sanitize_text_field(wp_unslash($_POST['mirante_exclude'])) === '1';
        $prevExcluded = get_post_meta($postId, '_mirante_exclude', true) === '1';

        if ($newExcluded) {
            update_post_meta($postId, '_mirante_exclude', '1');
        } else {
            delete_post_meta($postId, '_mirante_exclude');
        }

        if ($newExcluded !== $prevExcluded) {
            Options::invalidatePostCache($postId);
        }
    }

    private function enqueueEditorCss(): void
    {
        $cssPath = MIRANTE_DIR . 'assets/editor.css';
        $cssVer = MIRANTE_VERSION . '.' . (file_exists($cssPath) ? (string) filemtime($cssPath) : '0');

        wp_enqueue_style('mirante-editor', MIRANTE_URL . 'assets/editor.css', [], $cssVer);
    }

    private function currentEditingPost(): ?\WP_Post
    {
        global $post;
        if ($post instanceof \WP_Post) {
            return $post;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading current post ID in WP post editor screen.
        $postId = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
        if ($postId > 0 && function_exists('get_post')) {
            $loaded = get_post($postId);
            return $loaded instanceof \WP_Post ? $loaded : null;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function markdownUrlForPost(\WP_Post $post, array $options): string
    {
        if (empty($options['suffix_enabled'])) {
            return '';
        }

        $permalink = get_permalink($post);
        if (!is_string($permalink) || $permalink === '') {
            return '';
        }

        return MarkdownEndpoint::markdownUrlFor($permalink);
    }

    /**
     * @return array<string, string>
     */
    private function editorLabels(): array
    {
        return [
            'panelTitle'      => __('Mirante', 'mirante'),
            'statusExposed'   => __('Exposed as Markdown', 'mirante'),
            'statusExcluded'  => __('Excluded by post', 'mirante'),
            'statusDraft'     => __('Not published', 'mirante'),
            'statusNoindex'   => __('Excluded (SEO noindex)', 'mirante'),
            'statusProtected' => __('Excluded (password)', 'mirante'),
            'statusDisabled'  => __('Markdown disabled', 'mirante'),
            'toggleLabel'     => __('Exclude from Markdown & /llms.txt', 'mirante'),
            'toggleHelp'      => __('Hide this entry from AI endpoints and the site index.', 'mirante'),
            'viewMarkdown'    => __('View Markdown', 'mirante'),
            'copyUrl'         => __('Copy .md URL', 'mirante'),
            'copied'          => __('Copied', 'mirante'),
            'tokensSuffix'    => __('tokens', 'mirante'),
        ];
    }
}
