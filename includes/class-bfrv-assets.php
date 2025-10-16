<?php
if (!defined('ABSPATH')) exit;

final class BFRV_Assets {
	public static function register() {
		add_action('admin_enqueue_scripts', [__CLASS__, 'admin']);
		add_action('wp_enqueue_scripts', [__CLASS__, 'frontend']);
	}

	public static function admin($hook) {
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		if (!$screen || $screen->post_type !== BFRV_CPT::CPT_SOURCE) return;

		$base_path = plugin_dir_path(dirname(__FILE__));
		$base_url  = plugin_dir_url(dirname(__FILE__));
		$js_rel    = 'assets/js/admin.js';
		$css_rel   = 'assets/css/admin.css';

		$ver_js  = defined('BFRV_VERSION') ? BFRV_VERSION : (file_exists($base_path . $js_rel)  ? (string) filemtime($base_path . $js_rel)  : '1.0.0');
		$ver_css = defined('BFRV_VERSION') ? BFRV_VERSION : (file_exists($base_path . $css_rel) ? (string) filemtime($base_path . $css_rel) : '1.0.0');

		if (file_exists($base_path . $css_rel) && !wp_style_is('bfrv-admin', 'enqueued')) {
			wp_enqueue_style('bfrv-admin', $base_url . $css_rel, [], $ver_css);
		}
		if (file_exists($base_path . $js_rel) && !wp_script_is('bfrv-admin', 'enqueued')) {
			wp_enqueue_script('bfrv-admin', $base_url . $js_rel, ['jquery'], $ver_js, true);
		}
	}

	public static function frontend() {
		$base_path = plugin_dir_path(dirname(__FILE__));
		$base_url  = plugin_dir_url(dirname(__FILE__));
		$css_rel   = 'assets/css/frontend.css';

		$ver_css = defined('BFRV_VERSION') ? BFRV_VERSION : (file_exists($base_path . $css_rel) ? (string) filemtime($base_path . $css_rel) : '1.0.0');

		if (file_exists($base_path . $css_rel)) {
			if (!wp_style_is('bfrv-frontend', 'registered')) {
				wp_register_style('bfrv-frontend', $base_url . $css_rel, [], $ver_css);
			}
			if (!wp_style_is('bfrv-frontend', 'enqueued')) {
				wp_enqueue_style('bfrv-frontend');
			}
		}
	}
}
BFRV_Assets::register();
