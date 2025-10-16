<?php

/**

 * Plugin Name: Birdhouse Fancy Reviews

 * Description: Policy-safe Google Reviews via Places API (v1) with CPT-managed sources, one-screen admin (API key + source fields), lightweight slider, and single-review shortcodes. Server-rendered, cached.

 * Version: 1.2.2

 * Author: Birdhouse

 * Requires at least: 6.4

 * Requires PHP: 7.4

 * Text Domain: birdhouse-fancy-reviews

 * Domain Path: /languages

 */



if (!defined('ABSPATH')) exit;



define('BFRV_VERSION', '1.2.2');

define('BFRV_PATH', plugin_dir_path(__FILE__));

define('BFRV_URL', plugin_dir_url(__FILE__));

define('BFRV_BASENAME', plugin_basename(__FILE__));



require_once BFRV_PATH . 'includes/class-bfrv-plugin.php';

BFRV_Plugin::instance();

