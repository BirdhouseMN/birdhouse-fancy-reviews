<?php
if (!defined('ABSPATH')) exit;

require_once BFRV_PATH . 'includes/class-bfrv-assets.php';
require_once BFRV_PATH . 'includes/class-bfrv-cpt.php';
require_once BFRV_PATH . 'includes/class-bfrv-fetcher.php';
require_once BFRV_PATH . 'includes/class-bfrv-render.php';
require_once BFRV_PATH . 'includes/class-bfrv-shortcodes.php';
require_once BFRV_PATH . 'includes/class-bfrv-source.php';
require_once BFRV_PATH . 'includes/class-bfrv-gbp-lookup.php';

class BFRV_Plugin {
    private static $instance;

    public static function instance() {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action('plugins_loaded', [$this, 'i18n']);
        new BFRV_CPT();
        add_action('init', ['BFRV_Shortcodes', 'register']);
        add_action('init', ['BFRV_Assets', 'register']);
    }

    public function i18n() {
        load_plugin_textdomain('birdhouse-fancy-reviews', false, dirname(BFRV_BASENAME) . '/languages');
    }
}
