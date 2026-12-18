<?php
/**
 * Plugin Name: AURELIA Compare
 * GitHub Plugin URI: https://github.com/ndd-uit/aurelia-compare
 * Primary Branch: main
 * Description: Trang so sánh riêng và điều kiện tối thiểu hai sản phẩm trên nền YITH WooCommerce Compare miễn phí.
 * Version: 0.3.1
 * Requires at least: 7.0
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce, yith-woocommerce-compare
 * Author: AURELIA
 * Text Domain: aurelia-compare
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'AURELIA_COMPARE_FILE', __FILE__ );
define( 'AURELIA_COMPARE_DIR', __DIR__ . '/' );
define( 'AURELIA_COMPARE_VERSION', '0.3.1' );

require_once AURELIA_COMPARE_DIR . 'includes/class-aurelia-compare.php';
require_once AURELIA_COMPARE_DIR . 'includes/class-aurelia-compare-standalone-reader.php';
require_once AURELIA_COMPARE_DIR . 'includes/class-aurelia-compare-service.php';
Aurelia_Compare::boot();
require_once __DIR__.'/includes/rest.php';
