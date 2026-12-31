<?php
/**
 * Plugin Name: Create2be – Divi Responsive Image Control
 * Description: Opt-in responsive image controls for native Divi 5 Image modules. Agency Edition.
 * Version: 1.1.2
 * Requires at least: 6.7
 * Tested up to: 7.2
 * Requires PHP: 8.2
 * Author: Create2be
 * Author URI: https://create2.be
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: create2be-responsive-image-control
 * Domain Path: /languages
 * Update URI: https://github.com/Create2be/create2be-divi-responsive-image-control
 */

namespace Create2be\ResponsiveImageControl;

defined( 'ABSPATH' ) || exit;

const OPTION = 'c2b_ric_settings';
const DOMAIN = 'create2be-responsive-image-control';

require __DIR__ . '/render.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/updates.php';

add_action( 'init', static function () {
	load_plugin_textdomain( DOMAIN, false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );
add_filter( 'divi_module_wrapper_render', __NAMESPACE__ . '\\render_module', 100, 2 );
