<?php
/**
 * Plugin Name:       Mirante
 * Plugin URI:        https://github.com/HeyRenan/mirante
 * Description:       Serve clean Markdown (Accept: text/markdown, .md), /llms.txt, and Content-Signal headers to AI agents — zero dependencies, cache-tested.
 * Version:           1.2.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Renan Cordeiro
 * Author URI:        https://github.com/HeyRenan
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mirante
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('MIRANTE_VERSION', '1.2.0');
define('MIRANTE_FILE', __FILE__);
define('MIRANTE_DIR', plugin_dir_path(__FILE__));
define('MIRANTE_URL', plugin_dir_url(__FILE__));
define('MIRANTE_OPTION', 'mirante_settings');
define('MIRANTE_CACHE_VERSION_OPTION', 'mirante_cache_version');

require_once MIRANTE_DIR . 'includes/Options.php';
require_once MIRANTE_DIR . 'includes/HtmlToMarkdown.php';
require_once MIRANTE_DIR . 'includes/DiscoveryHeaders.php';
require_once MIRANTE_DIR . 'includes/MarkdownEndpoint.php';
require_once MIRANTE_DIR . 'includes/LlmsTxt.php';
require_once MIRANTE_DIR . 'includes/PostMeta.php';
require_once MIRANTE_DIR . 'includes/SelfTest.php';
require_once MIRANTE_DIR . 'includes/AdminPage.php';

register_activation_hook(__FILE__, static function (): void {
    if (get_option(MIRANTE_OPTION, null) === null) {
        add_option(MIRANTE_OPTION, Mirante\Options::defaults(), '', true);
    }
    Mirante\Options::bumpCacheVersion();
});

(new Mirante\DiscoveryHeaders())->register();
(new Mirante\MarkdownEndpoint())->register();
(new Mirante\LlmsTxt())->register();
(new Mirante\PostMeta())->register();
(new Mirante\SelfTest())->register();
(new Mirante\AdminPage())->register();
