<?php
/**
 * Plugin Name: DigixData Service Hours
 * Description: Reviewed volunteer service records, preserved corrections and saved program-period reports with CSV and printable review sheets.
 * Version: 0.1.0
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Author: DigixData
 * Author URI: https://digixdata.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: digixdata-service-hours
 *
 * @package DigixDataServiceHours
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
define( 'DIGISHR_VERSION', '0.1.0' );
require_once __DIR__ . '/includes/class-digishr-store.php';
require_once __DIR__ . '/includes/class-digishr-admin.php';
register_activation_hook( __FILE__, array( 'DIGISHR_Store', 'install' ) );
add_action( 'plugins_loaded', array( 'DIGISHR_Admin', 'boot' ) );
