<?php

declare(strict_types=1);

namespace Mirante;

if (!defined('ABSPATH')) {
    exit;
}

final class AdminPage
{
    private const PAGE_SLUG = 'mirante';
    private const OPTION_GROUP = 'mirante_settings_group';
    private const RESET_ACTION = 'mirante_reset';
    private const PURGE_ACTION = 'mirante_purge';
    private const PREVIEW_AJAX_ACTION = 'mirante_preview_post';
    private const PREVIEW_NONCE_ACTION = 'mirante_preview_post';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addSettingsPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_post_' . self::RESET_ACTION, [$this, 'handleReset']);
        add_action('admin_post_' . self::PURGE_ACTION, [$this, 'handlePurge']);
        add_action('wp_ajax_' . self::PREVIEW_AJAX_ACTION, [$this, 'handlePreviewPostAjax']);
        add_filter('plugin_action_links_' . plugin_basename(MIRANTE_FILE), [$this, 'addActionLink']);
    }

    public function handlePreviewPostAjax(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'mirante')], 403);
        }

        check_ajax_referer(self::PREVIEW_NONCE_ACTION, 'nonce');

        $postId = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        $post = $postId > 0 && function_exists('get_post') ? get_post($postId) : null;
        if (!$post instanceof \WP_Post || $post->post_status !== 'publish' || $post->post_password !== '') {
            wp_send_json_error(['message' => __('Invalid post selected.', 'mirante')], 400);
        }

        $options = Options::get();
        $payload = self::buildPostPreviewPayload($post, $options);
        if ($payload['full'] === '') {
            wp_send_json_error(['message' => __('Invalid post selected.', 'mirante')], 400);
        }

        wp_send_json_success($payload);
    }

    /**
     * @param array<int, string> $links
     * @return array<int, string>
     */
    public function addActionLink(array $links): array
    {
        $url = admin_url('options-general.php?page=' . self::PAGE_SLUG);
        $settingsLink = sprintf(
            '<a href="%s">%s</a>',
            esc_url($url),
            esc_html__('Settings', 'mirante')
        );

        array_unshift($links, $settingsLink);

        return $links;
    }

    public function addSettingsPage(): void
    {
        add_options_page(
            __('Mirante', 'mirante'),
            __('Mirante', 'mirante'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'renderPage']
        );
    }

    public function registerSettings(): void
    {
        register_setting(
            self::OPTION_GROUP,
            MIRANTE_OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [Options::class, 'sanitize'],
                'default'           => Options::defaults(),
            ]
        );
    }

    public function handleReset(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'mirante'), '', ['response' => 403]);
        }

        check_admin_referer(self::RESET_ACTION);

        update_option(MIRANTE_OPTION, Options::defaults(), true);
        Options::bumpCacheVersion();

        wp_safe_redirect(add_query_arg('mirante_notice', 'reset', admin_url('options-general.php?page=' . self::PAGE_SLUG)));
        exit;
    }

    public function handlePurge(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'mirante'), '', ['response' => 403]);
        }

        check_admin_referer(self::PURGE_ACTION);

        Options::bumpCacheVersion();

        wp_safe_redirect(add_query_arg('mirante_notice', 'purged', admin_url('options-general.php?page=' . self::PAGE_SLUG)));
        exit;
    }

    public function enqueueAssets(string $hook): void
    {
        if ($hook !== 'settings_page_' . self::PAGE_SLUG) {
            return;
        }

        $cssPath = MIRANTE_DIR . 'assets/admin.css';
        $jsPath = MIRANTE_DIR . 'assets/admin.js';
        $cssVer = MIRANTE_VERSION . '.' . (file_exists($cssPath) ? (string) filemtime($cssPath) : '0');
        $jsVer = MIRANTE_VERSION . '.' . (file_exists($jsPath) ? (string) filemtime($jsPath) : '0');

        wp_enqueue_style('mirante-admin', MIRANTE_URL . 'assets/admin.css', [], $cssVer);
        wp_enqueue_script(
            'mirante-admin',
            MIRANTE_URL . 'assets/admin.js',
            [],
            $jsVer,
            [
                'in_footer' => true,
                'strategy'  => 'defer',
            ]
        );
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = Options::get();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after nonce-verified redirect.
        $notice = isset($_GET['mirante_notice']) && is_string($_GET['mirante_notice']) ? sanitize_key(wp_unslash($_GET['mirante_notice'])) : '';
        $sample = $this->samplePreviewData($options);
        $homeUrl = home_url('/');
        $isEnabled = !empty($options['enabled']);
        ?>
        <div class="wrap mirante-admin">
            <form id="mirante-form" action="<?php echo esc_url(admin_url('options.php')); ?>" method="post">
                <?php settings_fields(self::OPTION_GROUP); ?>

                <header class="mirante-header">
                    <div class="mirante-header__top">
                        <div class="mirante-brand">
                            <?php $this->renderBrandMark(); ?>
                            <div class="mirante-brand__text">
                                <div class="mirante-brand__row">
                                    <h1 class="mirante-brand__title"><?php esc_html_e('Mirante', 'mirante'); ?></h1>
                                    <span class="mirante-version">v<?php echo esc_html(MIRANTE_VERSION); ?></span>
                                </div>
                                <p class="mirante-brand__subtitle"><?php esc_html_e('Serve clean Markdown and /llms.txt for AI crawlers and agents.', 'mirante'); ?></p>
                            </div>
                        </div>
                        <div class="mirante-header__actions">
                            <span class="mirante-dirty" data-dirty-indicator hidden><?php esc_html_e('Unsaved changes', 'mirante'); ?></span>
                            <label
                                class="mirante-master-toggle<?php echo $isEnabled ? '' : ' is-paused'; ?>"
                                for="mirante_enabled"
                                data-label-active="<?php esc_attr_e('Active', 'mirante'); ?>"
                                data-label-paused="<?php esc_attr_e('Paused', 'mirante'); ?>"
                            >
                                <input type="hidden" name="<?php echo esc_attr(MIRANTE_OPTION . '[enabled]'); ?>" value="0">
                                <input
                                    type="checkbox"
                                    id="mirante_enabled"
                                    name="<?php echo esc_attr(MIRANTE_OPTION . '[enabled]'); ?>"
                                    value="1"
                                    <?php checked($isEnabled); ?>
                                >
                                <span class="mirante-switch__track" aria-hidden="true"></span>
                                <span id="mirante_status_label" class="mirante-master-toggle__label">
                                    <?php echo $isEnabled ? esc_html__('Active', 'mirante') : esc_html__('Paused', 'mirante'); ?>
                                </span>
                            </label>
                            <button type="submit" class="mirante-btn-primary"><?php esc_html_e('Save changes', 'mirante'); ?></button>
                        </div>
                    </div>

                    <nav class="mirante-nav" role="tablist" aria-label="<?php esc_attr_e('Plugin sections', 'mirante'); ?>">
                        <button type="button" id="mirante-nav-markdown" class="mirante-nav__tab" role="tab" data-nav="markdown" aria-controls="mirante-panel-markdown" aria-selected="true">
                            <?php esc_html_e('Markdown', 'mirante'); ?>
                        </button>
                        <button type="button" id="mirante-nav-llms" class="mirante-nav__tab" role="tab" data-nav="llms" aria-controls="mirante-panel-llms" aria-selected="false">
                            <?php esc_html_e('llms.txt', 'mirante'); ?>
                        </button>
                        <button type="button" id="mirante-nav-permissions" class="mirante-nav__tab" role="tab" data-nav="permissions" aria-controls="mirante-panel-permissions" aria-selected="false">
                            <?php esc_html_e('Permissions & Cache', 'mirante'); ?>
                        </button>
                        <button type="button" id="mirante-nav-health" class="mirante-nav__tab" role="tab" data-nav="health" aria-controls="mirante-panel-health" aria-selected="false">
                            <span><?php esc_html_e('Health Check', 'mirante'); ?></span>
                            <span id="mirante_nav_health_badge" class="mirante-nav__count" hidden></span>
                        </button>
                    </nav>
                </header>
                <hr class="wp-header-end">

                <?php if ($notice === 'reset') : ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e('Settings restored to defaults.', 'mirante'); ?></p>
                    </div>
                <?php elseif ($notice === 'purged') : ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e('AI reading cache cleared.', 'mirante'); ?></p>
                    </div>
                <?php endif; ?>

                <div
                    id="mirante_preview_root"
                    class="mirante-workspace mirante-dependent<?php echo $isEnabled ? '' : ' is-disabled'; ?>"
                    data-dependent-group="enabled"
                    data-home-url="<?php echo esc_url($homeUrl); ?>"
                    data-sitemap-url="<?php echo esc_url(LlmsTxt::resolveSitemapUrl($homeUrl)); ?>"
                    data-site-name="<?php echo esc_attr((string) get_bloginfo('name') ?: 'WordPress Site'); ?>"
                    data-site-desc="<?php echo esc_attr((string) get_bloginfo('description')); ?>"
                    data-md-full="<?php echo esc_attr($sample['full']); ?>"
                    data-md-nofm="<?php echo esc_attr($sample['no_frontmatter']); ?>"
                    data-md-savings="<?php echo esc_attr((string) $sample['savings']); ?>"
                    data-llms-entries="<?php echo esc_attr($sample['llms_sample']); ?>"
                    data-llms-full="<?php echo esc_attr($sample['llms_full_sample']); ?>"
                    data-llms-taxonomies="<?php echo esc_attr((string) wp_json_encode($sample['llms_taxonomies'])); ?>"
                    data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                    data-ajax-action="<?php echo esc_attr(SelfTest::AJAX_ACTION); ?>"
                    data-ajax-nonce="<?php echo esc_attr(wp_create_nonce(SelfTest::NONCE_ACTION)); ?>"
                    data-preview-action="<?php echo esc_attr(self::PREVIEW_AJAX_ACTION); ?>"
                    data-preview-nonce="<?php echo esc_attr(wp_create_nonce(self::PREVIEW_NONCE_ACTION)); ?>"
                    data-msg-running="<?php esc_attr_e('Running loopback checks...', 'mirante'); ?>"
                    data-msg-ready="<?php esc_attr_e('Ready for AI agents', 'mirante'); ?>"
                    data-msg-needs-attention="<?php esc_attr_e('Needs attention', 'mirante'); ?>"
                    data-label-ok="<?php esc_attr_e('200 OK', 'mirante'); ?>"
                    data-label-off="<?php esc_attr_e('Off', 'mirante'); ?>"
                    data-label-copy="<?php esc_attr_e('Copy', 'mirante'); ?>"
                    data-label-copied="<?php esc_attr_e('Copied', 'mirante'); ?>"
                    data-status-pass="<?php esc_attr_e('OK', 'mirante'); ?>"
                    data-status-warn="<?php esc_attr_e('Warn', 'mirante'); ?>"
                    data-status-fail="<?php esc_attr_e('Fail', 'mirante'); ?>"
                >
                    <div id="mirante-panel-markdown" class="mirante-nav-panel" role="tabpanel" aria-labelledby="mirante-nav-markdown" data-nav-panel="markdown">
                        <div class="mirante-grid mirante-grid--split">
                            <?php $this->renderMarkdownTabLeft($options); ?>
                            <?php $this->renderMarkdownPreviewCard($sample); ?>
                        </div>
                    </div>

                    <div id="mirante-panel-llms" class="mirante-nav-panel" role="tabpanel" aria-labelledby="mirante-nav-llms" data-nav-panel="llms" hidden>
                        <div class="mirante-grid mirante-grid--split">
                            <?php $this->renderLlmsTabLeft($options); ?>
                            <?php $this->renderLlmsPreviewCard($homeUrl, $isEnabled && !empty($options['llms_txt_enabled'])); ?>
                        </div>
                    </div>

                    <div id="mirante-panel-permissions" class="mirante-nav-panel" role="tabpanel" aria-labelledby="mirante-nav-permissions" data-nav-panel="permissions" hidden>
                        <div class="mirante-grid mirante-grid--balanced">
                            <?php $this->renderPermissionsLeft($options); ?>
                            <?php $this->renderMaintenanceCard($options); ?>
                        </div>
                    </div>
                </div>
            </form>

            <div id="mirante-panel-health" class="mirante-nav-panel" role="tabpanel" aria-labelledby="mirante-nav-health" data-nav-panel="health" hidden>
                <?php $this->renderHealthPanel(); ?>
            </div>

            <form id="mirante-purge-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::PURGE_ACTION); ?>">
                <?php wp_nonce_field(self::PURGE_ACTION); ?>
            </form>

            <form id="mirante-reset-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::RESET_ACTION); ?>">
                <?php wp_nonce_field(self::RESET_ACTION); ?>
            </form>
        </div>
        <?php
    }

    private function renderBrandMark(): void
    {
        ?>
        <svg class="mirante-brand__mark" viewBox="0 0 256 256" width="34" height="34" aria-hidden="true" focusable="false">
            <rect x="2" y="2" width="252" height="252" rx="54" fill="#09090B" stroke="#27272A" stroke-width="4"/>
            <path d="M44 180V76h26l30 52 30-52h26v104h-24v-62l-26 44h-12l-26-44v62H44z" fill="#FAFAFA"/>
            <path d="M170 84h24l18 44-18 44h-24l18-44-18-44z" fill="#3B82F6"/>
        </svg>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderMarkdownTabLeft(array $options): void
    {
        $publicTypes = function_exists('get_post_types')
            ? get_post_types(['public' => true], 'objects')
            : [];
        $selectedTypes = is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'];
        $mdEnabled = !empty($options['markdown_enabled']);
        ?>
        <div class="mirante-stack">
            <section class="mirante-card">
                <div class="mirante-card__head">
                    <div class="mirante-card__head-text">
                        <h2 class="mirante-card__title"><?php esc_html_e('Markdown pages', 'mirante'); ?></h2>
                        <p class="mirante-card__desc"><?php esc_html_e('Serve clean Markdown instead of theme HTML for AI agents and .md URLs.', 'mirante'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'markdown_enabled',
                        $mdEnabled,
                        'mirante_markdown_enabled',
                        __('Serve pages as Markdown', 'mirante')
                    );
                    ?>
                </div>

                <div class="mirante-card__body mirante-dependent<?php echo $mdEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="markdown">
                    <fieldset class="mirante-fieldset">
                        <legend class="mirante-label"><?php esc_html_e('Included post types', 'mirante'); ?></legend>
                        <div class="mirante-chips">
                            <?php
                            if ($publicTypes === []) {
                                $publicTypes = [
                                    'post' => (object) ['label' => __('Posts', 'mirante')],
                                    'page' => (object) ['label' => __('Pages', 'mirante')],
                                ];
                            }
                            foreach ($publicTypes as $slug => $typeObj) :
                                if ($slug === 'attachment') {
                                    continue;
                                }
                                $label = is_object($typeObj) && isset($typeObj->label) ? (string) $typeObj->label : ucfirst((string) $slug);
                                ?>
                                <label class="mirante-chip">
                                    <input
                                        type="checkbox"
                                        name="<?php echo esc_attr(MIRANTE_OPTION . '[post_types][]'); ?>"
                                        value="<?php echo esc_attr((string) $slug); ?>"
                                        <?php checked(in_array((string) $slug, $selectedTypes, true)); ?>
                                    >
                                    <span class="mirante-chip__check" aria-hidden="true"></span>
                                    <span><?php echo esc_html($label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="mirante-hint"><?php esc_html_e('Used for Markdown endpoints, /llms.txt, and /llms-full.txt.', 'mirante'); ?></p>
                    </fieldset>

                    <div class="mirante-body-divider mirante-rows">
                        <?php
                        $this->renderToggleRow(
                            'respect_noindex',
                            __('Skip private and noindex pages', 'mirante'),
                            __('Respect password protection, per-post exclusions, and SEO noindex rules.', 'mirante'),
                            !empty($options['respect_noindex']),
                            'mirante_respect_noindex'
                        );
                        ?>
                    </div>
                </div>
            </section>

            <details class="mirante-advanced">
                <summary class="mirante-advanced__summary">
                    <span class="mirante-advanced__title-group">
                        <span class="mirante-advanced__title"><?php esc_html_e('Advanced Markdown options', 'mirante'); ?></span>
                        <span class="mirante-advanced__meta"><?php esc_html_e('Negotiation, frontmatter, comments, and headers', 'mirante'); ?></span>
                    </span>
                </summary>
                <div class="mirante-advanced__body">
                    <p class="mirante-group-label"><?php esc_html_e('Delivery & discovery', 'mirante'); ?></p>
                    <div class="mirante-rows">
                        <?php
                        $this->renderToggleRow(
                            'negotiation_enabled',
                            __('Accept: text/markdown negotiation', 'mirante'),
                            __('Return Markdown directly on canonical URLs when requested by the Accept header.', 'mirante'),
                            !empty($options['negotiation_enabled']),
                            'mirante_negotiation_enabled'
                        );
                        $this->renderToggleRow(
                            'suffix_enabled',
                            __('URL fallbacks (.md and ?format=md)', 'mirante'),
                            __('Allow agents that do not customize headers to append .md or ?format=md.', 'mirante'),
                            !empty($options['suffix_enabled']),
                            'mirante_suffix_enabled'
                        );
                        $this->renderToggleRow(
                            'discovery_headers',
                            __('Discovery Link headers and alternate tag', 'mirante'),
                            __('Advertise /llms.txt and .md URLs via RFC 8288 Link headers and HTML head tags.', 'mirante'),
                            !empty($options['discovery_headers']),
                            'mirante_discovery_headers'
                        );
                        ?>
                    </div>

                    <p class="mirante-group-label mirante-group-label--spaced"><?php esc_html_e('Content & safety', 'mirante'); ?></p>
                    <div class="mirante-rows">
                        <?php
                        $this->renderToggleRow(
                            'include_frontmatter',
                            __('Include YAML frontmatter', 'mirante'),
                            __('Prepend title, canonical URL, dates, author, and taxonomy metadata.', 'mirante'),
                            !empty($options['include_frontmatter']),
                            'mirante_include_frontmatter'
                        );
                        $this->renderToggleRow(
                            'strip_hidden',
                            __('Strip hidden elements', 'mirante'),
                            __('Remove display:none, aria-hidden, and HTML comments to block hidden prompts.', 'mirante'),
                            !empty($options['strip_hidden']),
                            'mirante_strip_hidden'
                        );
                        $this->renderToggleRow(
                            'include_comments',
                            __('Include approved comments', 'mirante'),
                            __('Append reader comments inside a fenced untrusted-UGC section.', 'mirante'),
                            !empty($options['include_comments']),
                            'mirante_include_comments'
                        );
                        ?>
                    </div>
                </div>
            </details>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderLlmsTabLeft(array $options): void
    {
        $publicTaxonomies = function_exists('get_taxonomies')
            ? get_taxonomies(['public' => true], 'objects')
            : [];
        $selectedTaxonomies = is_array($options['llms_taxonomies'] ?? null) ? $options['llms_taxonomies'] : [];
        $llmsEnabled = !empty($options['llms_txt_enabled']);
        ?>
        <div class="mirante-stack">
            <section class="mirante-card">
                <div class="mirante-card__head">
                    <div class="mirante-card__head-text">
                        <h2 class="mirante-card__title"><?php esc_html_e('Site index (/llms.txt)', 'mirante'); ?></h2>
                        <p class="mirante-card__desc"><?php esc_html_e('Curated Markdown roadmap of your site for AI crawlers.', 'mirante'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'llms_txt_enabled',
                        $llmsEnabled,
                        'mirante_llms_txt_enabled',
                        __('Publish /llms.txt index', 'mirante')
                    );
                    ?>
                </div>

                <div class="mirante-card__body mirante-dependent<?php echo $llmsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="llms">
                    <div class="mirante-field">
                        <label class="mirante-label" for="mirante_llms_intro"><?php esc_html_e('Site summary', 'mirante'); ?></label>
                        <textarea
                            id="mirante_llms_intro"
                            class="mirante-textarea"
                            name="<?php echo esc_attr(MIRANTE_OPTION . '[llms_intro]'); ?>"
                            rows="2"
                            maxlength="500"
                            placeholder="<?php echo esc_attr((string) get_bloginfo('description') ?: __('Explain in 1-2 sentences what your site or business does...', 'mirante')); ?>"
                        ><?php echo esc_textarea((string) ($options['llms_intro'] ?? '')); ?></textarea>
                        <p class="mirante-hint"><?php esc_html_e('Shown at the top of /llms.txt. Leave empty to use the site tagline.', 'mirante'); ?></p>
                    </div>

                    <fieldset class="mirante-field mirante-field--divider mirante-fieldset">
                        <legend class="mirante-label"><?php esc_html_e('Included taxonomies', 'mirante'); ?></legend>
                        <input type="hidden" name="<?php echo esc_attr(MIRANTE_OPTION . '[llms_taxonomies][]'); ?>" value="">
                        <div class="mirante-chips">
                            <?php
                            if ($publicTaxonomies === []) {
                                $publicTaxonomies = [
                                    'category' => (object) ['label' => __('Categories', 'mirante')],
                                    'post_tag' => (object) ['label' => __('Tags', 'mirante')],
                                ];
                            }
                            foreach ($publicTaxonomies as $slug => $taxObj) :
                                if ($slug === 'post_format') {
                                    continue;
                                }
                                $label = is_object($taxObj) && isset($taxObj->label)
                                    ? (string) $taxObj->label
                                    : (is_object($taxObj) && isset($taxObj->labels->name) ? (string) $taxObj->labels->name : ucfirst((string) $slug));
                                ?>
                                <label class="mirante-chip">
                                    <input
                                        type="checkbox"
                                        name="<?php echo esc_attr(MIRANTE_OPTION . '[llms_taxonomies][]'); ?>"
                                        value="<?php echo esc_attr((string) $slug); ?>"
                                        <?php checked(in_array((string) $slug, $selectedTaxonomies, true)); ?>
                                    >
                                    <span class="mirante-chip__check" aria-hidden="true"></span>
                                    <span><?php echo esc_html($label); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="mirante-hint"><?php esc_html_e('Optional. Lists public taxonomy archive links (e.g., Categories, Tags) inside /llms.txt.', 'mirante'); ?></p>
                    </fieldset>

                    <div class="mirante-field mirante-field--divider">
                        <label class="mirante-label" for="mirante_llms_max_items"><?php esc_html_e('Max entries', 'mirante'); ?></label>
                        <input
                            type="number"
                            id="mirante_llms_max_items"
                            class="mirante-input mirante-input--compact"
                            name="<?php echo esc_attr(MIRANTE_OPTION . '[llms_max_items]'); ?>"
                            value="<?php echo esc_attr((string) ($options['llms_max_items'] ?? 50)); ?>"
                            min="5"
                            max="200"
                            step="1"
                        >
                        <p class="mirante-hint"><?php esc_html_e('5–200 entries (default: 50). Pages come first (by Page Order), then recently updated posts, split evenly across post types.', 'mirante'); ?></p>
                    </div>
                </div>
            </section>

            <section class="mirante-card">
                <div class="mirante-card__head">
                    <div class="mirante-card__head-text">
                        <label class="mirante-card__title" for="mirante_llms_extra_markdown"><?php esc_html_e('Additional Markdown', 'mirante'); ?></label>
                        <p class="mirante-card__desc"><?php esc_html_e('Optional custom Markdown added before the ## Optional section of /llms.txt.', 'mirante'); ?></p>
                    </div>
                </div>

                <div class="mirante-card__body mirante-dependent<?php echo $llmsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="llms">
                    <textarea
                        id="mirante_llms_extra_markdown"
                        class="mirante-textarea mirante-textarea--code"
                        name="<?php echo esc_attr(MIRANTE_OPTION . '[llms_extra_markdown]'); ?>"
                        rows="4"
                        maxlength="4000"
                        placeholder="<?php echo esc_attr("## Resources\n- [Pricing](https://example.com/pricing): Plans and billing"); ?>"
                    ><?php echo esc_textarea((string) ($options['llms_extra_markdown'] ?? '')); ?></textarea>
                </div>
            </section>

            <section class="mirante-card">
                <div class="mirante-card__head mirante-card__head--solo">
                    <div class="mirante-card__head-text">
                        <h2 class="mirante-card__title"><?php esc_html_e('Full content archive (/llms-full.txt)', 'mirante'); ?></h2>
                        <p class="mirante-card__desc"><?php esc_html_e('Serve all eligible posts in a single Markdown document. Best for small or medium sites.', 'mirante'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'llms_full_enabled',
                        !empty($options['llms_full_enabled']),
                        'mirante_llms_full_enabled',
                        __('Publish /llms-full.txt', 'mirante')
                    );
                    ?>
                </div>
            </section>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderPermissionsLeft(array $options): void
    {
        $signalsEnabled = !empty($options['content_signal_enabled']);
        $signalHeader = DiscoveryHeaders::buildContentSignalHeader($options);
        ?>
        <div class="mirante-stack">
            <section class="mirante-card">
                <div class="mirante-card__head">
                    <div class="mirante-card__head-text">
                        <h2 class="mirante-card__title"><?php esc_html_e('AI usage signals', 'mirante'); ?></h2>
                        <p class="mirante-card__desc"><?php esc_html_e('Declare AI usage preferences via Content-Signal HTTP headers without touching robots.txt.', 'mirante'); ?></p>
                    </div>
                    <?php
                    $this->renderHeaderSwitch(
                        'content_signal_enabled',
                        $signalsEnabled,
                        'mirante_content_signal_enabled',
                        __('Send Content-Signal HTTP header', 'mirante')
                    );
                    ?>
                </div>

                <div class="mirante-card__body mirante-card__body--rows mirante-dependent<?php echo $signalsEnabled ? '' : ' is-disabled'; ?>" data-dependent-group="signals">
                    <div class="mirante-rows">
                        <?php
                        $this->renderSignalRow(
                            'signal_search',
                            __('AI search indexing', 'mirante'),
                            __('Allow AI search engines to index and link to your content.', 'mirante'),
                            'search',
                            (string) ($options['signal_search'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalRow(
                            'signal_ai_input',
                            __('Live answers and citations', 'mirante'),
                            __('Allow AI assistants to quote your pages in live answers.', 'mirante'),
                            'ai-input',
                            (string) ($options['signal_ai_input'] ?? 'yes') === 'yes'
                        );
                        $this->renderSignalRow(
                            'signal_ai_train',
                            __('Model training', 'mirante'),
                            __('Allow your content to be used for training AI models.', 'mirante'),
                            'ai-train',
                            (string) ($options['signal_ai_train'] ?? 'no') === 'yes'
                        );
                        ?>
                    </div>
                </div>

                <div class="mirante-card__foot mirante-signal-foot">
                    <span class="mirante-group-label mirante-signal-foot__label"><?php esc_html_e('HTTP header', 'mirante'); ?></span>
                    <code
                        id="mirante_signal_preview"
                        data-disabled-label="<?php esc_attr_e('Content-Signal header disabled', 'mirante'); ?>"
                    ><?php
                        echo $signalHeader !== ''
                            ? esc_html('Content-Signal: ' . $signalHeader)
                            : esc_html__('Content-Signal header disabled', 'mirante');
                    ?></code>
                </div>
            </section>
        </div>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     */
    private function renderMaintenanceCard(array $options): void
    {
        ?>
        <div class="mirante-stack">
            <section class="mirante-card">
                <div class="mirante-card__head">
                    <div class="mirante-card__head-text">
                        <h2 class="mirante-card__title"><?php esc_html_e('Cache', 'mirante'); ?></h2>
                        <p class="mirante-card__desc"><?php esc_html_e('Markdown and /llms.txt transients refresh automatically on post updates.', 'mirante'); ?></p>
                    </div>
                </div>

                <div class="mirante-card__body">
                    <div class="mirante-field">
                        <label class="mirante-label" for="mirante_cache_ttl"><?php esc_html_e('Cache TTL (seconds)', 'mirante'); ?></label>
                        <input
                            type="number"
                            id="mirante_cache_ttl"
                            class="mirante-input mirante-input--compact"
                            name="<?php echo esc_attr(MIRANTE_OPTION . '[cache_ttl]'); ?>"
                            value="<?php echo esc_attr((string) ($options['cache_ttl'] ?? 3600)); ?>"
                            min="0"
                            max="86400"
                            step="60"
                        >
                        <p class="mirante-hint"><?php esc_html_e('Default: 3600 (1 hour). 0 disables caching.', 'mirante'); ?></p>
                    </div>
                </div>

                <div class="mirante-card__foot mirante-card__foot--actions">
                    <button type="submit" form="mirante-purge-form" class="mirante-btn-secondary">
                        <?php esc_html_e('Clear cache', 'mirante'); ?>
                    </button>
                </div>
            </section>

            <section
                class="mirante-card"
                data-transfer
                data-version="<?php echo esc_attr(MIRANTE_VERSION); ?>"
                data-msg-exported="<?php esc_attr_e('Settings exported to JSON.', 'mirante'); ?>"
                data-msg-imported="<?php esc_attr_e('Settings loaded into preview. Click "Save changes" to apply.', 'mirante'); ?>"
                data-msg-invalid="<?php esc_attr_e('Invalid Mirante JSON file.', 'mirante'); ?>"
            >
                <div class="mirante-card__head">
                    <div class="mirante-card__head-text">
                        <h2 class="mirante-card__title"><?php esc_html_e('Settings backup', 'mirante'); ?></h2>
                        <p class="mirante-card__desc"><?php esc_html_e('Export or import your plugin configuration as JSON.', 'mirante'); ?></p>
                    </div>
                </div>

                <div class="mirante-card__body">
                    <div class="mirante-maintenance__actions">
                        <button type="button" class="mirante-btn-secondary" data-export-json>
                            <?php esc_html_e('Export JSON', 'mirante'); ?>
                        </button>
                        <button type="button" class="mirante-btn-secondary" data-import-json>
                            <?php esc_html_e('Import JSON', 'mirante'); ?>
                        </button>
                        <input type="file" accept="application/json,.json" data-import-file hidden>
                    </div>
                    <p class="mirante-transfer__status" data-transfer-status hidden></p>
                </div>
            </section>

            <section class="mirante-card mirante-card--danger">
                <div class="mirante-card__head mirante-card__head--solo">
                    <div class="mirante-card__head-text">
                        <h2 class="mirante-card__title"><?php esc_html_e('Reset settings', 'mirante'); ?></h2>
                        <p class="mirante-card__desc"><?php esc_html_e('Restore every option to its factory default.', 'mirante'); ?></p>
                    </div>
                    <button
                        type="submit"
                        form="mirante-reset-form"
                        class="mirante-btn-danger-outline"
                        data-confirm-reset="<?php esc_attr_e('Restore all Mirante settings to defaults?', 'mirante'); ?>"
                    >
                        <?php esc_html_e('Reset to defaults', 'mirante'); ?>
                    </button>
                </div>
            </section>
        </div>
        <?php
    }

    private function renderHealthPanel(): void
    {
        ?>
        <section class="mirante-card">
            <div class="mirante-card__head">
                <div class="mirante-card__head-text">
                    <h2 class="mirante-card__title"><?php esc_html_e('Live endpoint diagnostics', 'mirante'); ?></h2>
                    <p class="mirante-card__desc"><?php esc_html_e('Send real loopback HTTP requests to check content negotiation, fallbacks, and page-cache isolation.', 'mirante'); ?></p>
                </div>
                <button type="button" id="mirante_run_selftest" class="mirante-btn-primary">
                    <?php esc_html_e('Run check', 'mirante'); ?>
                </button>
            </div>

            <div id="mirante_selftest_results" class="mirante-card__body">
                <div class="mirante-health-empty">
                    <p><?php esc_html_e('Test live responses for HTML, Markdown, and /llms.txt.', 'mirante'); ?></p>
                    <ul class="mirante-health-list">
                        <li class="mirante-health-row">
                            <span class="mirante-health-row__title"><?php esc_html_e('Human visitors receive HTML', 'mirante'); ?></span>
                            <p class="mirante-health-row__detail"><?php esc_html_e('Verify your homepage resolves cleanly with HTTP 200.', 'mirante'); ?></p>
                        </li>
                        <li class="mirante-health-row">
                            <span class="mirante-health-row__title"><?php esc_html_e('Agents receive Markdown (Accept: text/markdown)', 'mirante'); ?></span>
                            <p class="mirante-health-row__detail"><?php esc_html_e('Ensure your CDN or web server preserves Vary: Accept and Content-Signal headers.', 'mirante'); ?></p>
                        </li>
                        <li class="mirante-health-row">
                            <span class="mirante-health-row__title"><?php esc_html_e('Fallback endpoint (?format=md / .md)', 'mirante'); ?></span>
                            <p class="mirante-health-row__detail"><?php esc_html_e('Check rewrite rules or exclude ?format=md from static page caching.', 'mirante'); ?></p>
                        </li>
                        <li class="mirante-health-row">
                            <span class="mirante-health-row__title"><?php esc_html_e('/llms.txt index availability', 'mirante'); ?></span>
                            <p class="mirante-health-row__detail"><?php esc_html_e('Enable /llms.txt to provide agents with a curated index of your site.', 'mirante'); ?></p>
                        </li>
                    </ul>
                    <button type="button" class="mirante-btn-secondary" data-run-selftest>
                        <?php esc_html_e('Run check', 'mirante'); ?>
                    </button>
                </div>
            </div>
        </section>
        <?php
    }

    /**
     * @param array{full: string, no_frontmatter: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string, llms_taxonomies: array<string, array{label: string, lines: array<int, string>}>} $sample
     */
    private function renderMarkdownPreviewCard(array $sample): void
    {
        $samplePath = $sample['path'];
        $items = $sample['items'];
        ?>
        <aside class="mirante-preview-col">
            <div class="mirante-preview-sheet">
                <div class="mirante-preview-sheet__head">
                    <span class="mirante-preview-sheet__title"><?php esc_html_e('Markdown preview', 'mirante'); ?></span>
                    <div class="mirante-preview-metrics">
                        <span id="mirante_inspector_tokens" class="mirante-token-count"></span>
                        <span id="mirante_inspector_savings" class="mirante-savings-pill" hidden></span>
                    </div>
                </div>

                <div class="mirante-endpoint-bar">
                    <?php if (count($items) > 1) : ?>
                        <select id="mirante_preview_post_select" class="mirante-endpoint-select" aria-label="<?php esc_attr_e('Preview page', 'mirante'); ?>">
                            <?php foreach ($items as $item) : ?>
                                <option value="<?php echo esc_attr((string) $item['id']); ?>">
                                    GET <?php echo esc_html($item['path']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else : ?>
                        <code class="mirante-endpoint-path">GET <?php echo esc_html($samplePath); ?></code>
                    <?php endif; ?>
                    <div class="mirante-endpoint-actions">
                        <button type="button" class="mirante-tool-btn" data-copy-target="mirante_preview_md_code"><?php esc_html_e('Copy', 'mirante'); ?></button>
                        <a id="mirante_preview_md_open" class="mirante-tool-link" href="<?php echo esc_url($sample['url']); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e('Open', 'mirante'); ?>
                        </a>
                    </div>
                </div>
                <pre id="mirante_preview_md_code" class="mirante-doc-view"></pre>
            </div>
        </aside>
        <?php
    }

    private function renderLlmsPreviewCard(string $homeUrl, bool $isActive): void
    {
        ?>
        <aside class="mirante-preview-col">
            <div class="mirante-preview-sheet">
                <div class="mirante-preview-sheet__head">
                    <span class="mirante-preview-sheet__title"><?php esc_html_e('/llms.txt preview', 'mirante'); ?></span>
                    <span id="mirante_llms_status_badge" class="mirante-token-count">
                        <?php echo $isActive ? esc_html__('200 OK', 'mirante') : esc_html__('Off', 'mirante'); ?>
                    </span>
                </div>

                <div class="mirante-endpoint-bar">
                    <select id="mirante_preview_llms_select" class="mirante-endpoint-select" aria-label="<?php esc_attr_e('Preview file', 'mirante'); ?>">
                        <option value="index">GET /llms.txt</option>
                        <option value="full">GET /llms-full.txt</option>
                    </select>
                    <div class="mirante-endpoint-actions">
                        <button type="button" class="mirante-tool-btn" data-copy-target="mirante_preview_llms_code"><?php esc_html_e('Copy', 'mirante'); ?></button>
                        <a id="mirante_preview_llms_open" class="mirante-tool-link" href="<?php echo esc_url(rtrim($homeUrl, '/') . '/llms.txt'); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e('Open', 'mirante'); ?>
                        </a>
                    </div>
                </div>
                <pre id="mirante_preview_llms_code" class="mirante-doc-view"></pre>
            </div>
        </aside>
        <?php
    }

    /**
     * @param array<string, mixed> $options
     * @return array{full: string, no_frontmatter: string, url: string, path: string, savings: int}
     */
    private static function buildPostPreviewPayload(\WP_Post $post, array $options): array
    {
        $permalink = get_permalink($post);
        $permalink = is_string($permalink) && $permalink !== '' ? $permalink : home_url('/?p=' . (int) $post->ID);
        $url = MarkdownEndpoint::markdownUrlFor($permalink);

        $full = MarkdownEndpoint::renderPostMarkdown($post, array_merge($options, ['include_frontmatter' => true]));
        $noFm = MarkdownEndpoint::renderPostMarkdown($post, array_merge($options, ['include_frontmatter' => false]));
        $rawHtml = '<h1>' . (string) get_the_title($post) . '</h1>' . MarkdownEndpoint::postRenderedHtml($post, $options);

        return [
            'full'           => $full,
            'no_frontmatter' => $noFm,
            'url'            => $url,
            'path'           => self::requestPathForUrl($url),
            'savings'        => MarkdownEndpoint::tokenReductionPercent($rawHtml, $noFm),
        ];
    }

    private static function requestPathForUrl(string $url): string
    {
        $parsedPath = wp_parse_url($url, PHP_URL_PATH);
        $parsedQuery = wp_parse_url($url, PHP_URL_QUERY);
        $path = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : '/index.md';
        if (is_string($parsedQuery) && $parsedQuery !== '') {
            $path .= '?' . $parsedQuery;
        }

        return $path;
    }

    /**
     * @param array<string, mixed> $options
     * @return array{full: string, no_frontmatter: string, url: string, path: string, savings: int, items: array<int, array{id: int, title: string, path: string}>, llms_sample: string, llms_full_sample: string, llms_taxonomies: array<string, array{label: string, lines: array<int, string>}>}
     */
    private function samplePreviewData(array $options): array
    {
        $homeUrl = home_url('/');
        $sampleUrl = rtrim($homeUrl, '/') . '/index.md';
        $samplePath = '/index.md';
        $full = '';
        $noFm = '';
        $savings = 0;
        $items = [];
        $llmsSample = '';
        $fullSamplePosts = [];

        if (function_exists('get_posts')) {
            $posts = get_posts([
                'post_type'      => is_array($options['post_types'] ?? null) ? $options['post_types'] : ['post', 'page'],
                'post_status'    => 'publish',
                'posts_per_page' => 15,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'has_password'   => false,
                'no_found_rows'  => true,
            ]);

            if (is_array($posts) && $posts !== []) {
                $respectNoindex = !empty($options['respect_noindex']);
                $entryLines = [];

                foreach ($posts as $post) {
                    if (!$post instanceof \WP_Post || $post->post_password !== '') {
                        continue;
                    }
                    if ($respectNoindex && Options::isPostNoindex((int) $post->ID)) {
                        continue;
                    }
                    $pUrl = get_permalink($post);
                    if (!is_string($pUrl) || $pUrl === '') {
                        continue;
                    }

                    $mdUrl = MarkdownEndpoint::markdownUrlFor($pUrl);
                    $pTitle = html_entity_decode(wp_strip_all_tags((string) get_the_title($post)), ENT_QUOTES, 'UTF-8');

                    $items[] = [
                        'id'    => (int) $post->ID,
                        'title' => $pTitle !== '' ? $pTitle : $pUrl,
                        'path'  => self::requestPathForUrl($mdUrl),
                    ];

                    if ($full === '') {
                        $payload = self::buildPostPreviewPayload($post, $options);
                        $full = $payload['full'];
                        $noFm = $payload['no_frontmatter'];
                        $sampleUrl = $payload['url'];
                        $samplePath = $payload['path'];
                        $savings = $payload['savings'];
                    }

                    if (count($fullSamplePosts) < 3) {
                        $fullSamplePosts[] = $post;
                    }
                    if (count($entryLines) < 5) {
                        $entryLines[] = sprintf('- [%s](%s)', $pTitle !== '' ? $pTitle : $pUrl, $mdUrl);
                    }
                }
                $llmsSample = implode("\n", $entryLines);
            }
        }

        if ($full === '') {
            $sampleHtml = '<h2>Overview</h2><p>This site serves clean Markdown to AI agents with <strong>low token overhead</strong>.</p><h2>Endpoints</h2><ul><li>Accept: text/markdown</li><li>/llms.txt index</li></ul>';
            $meta = [
                'title'       => 'Sample Page',
                'url'         => rtrim($homeUrl, '/') . '/sample-page/',
                'type'        => 'page',
                'description' => 'Sample Markdown representation.',
            ];
            $body = "# Sample Page\n\n" . HtmlToMarkdown::convert($sampleHtml, ['base_url' => $homeUrl]) . "\n";
            $full = HtmlToMarkdown::buildFrontmatter($meta) . $body;
            $noFm = $body;
            $savings = MarkdownEndpoint::tokenReductionPercent($sampleHtml, $noFm);
        }

        if ($llmsSample === '') {
            $llmsSample = '- [Sample Page](' . rtrim($homeUrl, '/') . '/sample-page.md): Sample Markdown representation.';
        }

        $siteName = trim((string) get_bloginfo('name')) ?: 'WordPress Site';
        $llmsFullSample = $fullSamplePosts !== []
            ? LlmsTxt::buildFull($options, $fullSamplePosts, ['name' => $siteName, 'home_url' => $homeUrl])
            : '# ' . $siteName . " — Full Content\n\n---\n\n" . trim($full) . "\n";

        $llmsTaxonomies = [];
        $publicTaxonomies = function_exists('get_taxonomies')
            ? get_taxonomies(['public' => true], 'objects')
            : [];
        if ($publicTaxonomies === []) {
            $publicTaxonomies = [
                'category' => (object) ['label' => __('Categories', 'mirante')],
                'post_tag' => (object) ['label' => __('Tags', 'mirante')],
            ];
        }
        foreach ($publicTaxonomies as $taxSlug => $taxObj) {
            if ($taxSlug === 'post_format') {
                continue;
            }
            $slug = (string) $taxSlug;
            $label = is_object($taxObj) && isset($taxObj->label)
                ? (string) $taxObj->label
                : (is_object($taxObj) && isset($taxObj->labels->name) ? (string) $taxObj->labels->name : ucfirst($slug));
            $lines = [];
            if (function_exists('get_terms') && function_exists('get_term_link')) {
                $terms = get_terms([
                    'taxonomy'   => $slug,
                    'hide_empty' => true,
                    'number'     => 5,
                    'orderby'    => 'count',
                    'order'      => 'DESC',
                ]);
                if (!is_wp_error($terms) && is_array($terms)) {
                    foreach ($terms as $term) {
                        if (!is_object($term)) {
                            continue;
                        }
                        $termUrl = get_term_link($term, $slug);
                        if (is_wp_error($termUrl) || !is_string($termUrl) || $termUrl === '') {
                            continue;
                        }
                        $termName = html_entity_decode(wp_strip_all_tags((string) ($term->name ?? '')), ENT_QUOTES, 'UTF-8');
                        $lines[] = sprintf('- [%s](%s)', $termName !== '' ? $termName : $termUrl, $termUrl);
                    }
                }
            }
            if ($lines === []) {
                $lines[] = sprintf('- [%s](%s/%s/)', $label, rtrim($homeUrl, '/'), $slug);
            }
            $llmsTaxonomies[$slug] = [
                'label' => $label,
                'lines' => $lines,
            ];
        }

        return [
            'full'            => $full,
            'no_frontmatter'  => $noFm,
            'url'             => $sampleUrl,
            'path'            => $samplePath,
            'savings'         => $savings,
            'items'            => $items,
            'llms_sample'      => $llmsSample,
            'llms_full_sample' => $llmsFullSample,
            'llms_taxonomies'  => $llmsTaxonomies,
        ];
    }

    private function renderHeaderSwitch(string $key, bool $checked, string $id, string $ariaLabel): void
    {
        $name = MIRANTE_OPTION . '[' . $key . ']';
        ?>
        <label class="mirante-switch" for="<?php echo esc_attr($id); ?>" aria-label="<?php echo esc_attr($ariaLabel); ?>">
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
            <input
                type="checkbox"
                id="<?php echo esc_attr($id); ?>"
                name="<?php echo esc_attr($name); ?>"
                value="1"
                <?php checked($checked); ?>
            >
            <span class="mirante-switch__track" aria-hidden="true"></span>
        </label>
        <?php
    }

    private function renderSignalRow(string $key, string $title, string $description, string $directive, bool $checked): void
    {
        $name = MIRANTE_OPTION . '[' . $key . ']';
        $id = 'mirante_' . $key;
        ?>
        <div class="mirante-row">
            <label class="mirante-row__info" for="<?php echo esc_attr($id); ?>">
                <span class="mirante-row__title">
                    <?php echo esc_html($title); ?>
                    <code class="mirante-row__tag"><?php echo esc_html($directive); ?></code>
                </span>
                <span class="mirante-row__desc"><?php echo esc_html($description); ?></span>
            </label>
            <label class="mirante-switch" for="<?php echo esc_attr($id); ?>">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="no">
                <input
                    type="checkbox"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="yes"
                    data-signal-switch="<?php echo esc_attr($key); ?>"
                    <?php checked($checked); ?>
                >
                <span class="mirante-switch__track" aria-hidden="true"></span>
            </label>
        </div>
        <?php
    }

    private function renderToggleRow(string $key, string $title, string $description, bool $checked, string $id): void
    {
        $name = MIRANTE_OPTION . '[' . $key . ']';
        ?>
        <div class="mirante-row">
            <label class="mirante-row__info" for="<?php echo esc_attr($id); ?>">
                <span class="mirante-row__title"><?php echo esc_html($title); ?></span>
                <span class="mirante-row__desc"><?php echo esc_html($description); ?></span>
            </label>
            <label class="mirante-switch" for="<?php echo esc_attr($id); ?>">
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
                <input
                    type="checkbox"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($name); ?>"
                    value="1"
                    <?php checked($checked); ?>
                >
                <span class="mirante-switch__track" aria-hidden="true"></span>
            </label>
        </div>
        <?php
    }
}
