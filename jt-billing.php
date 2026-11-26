<?php
/**
 * Plugin Name: JT Billing
 * Description: Create invoices (with VAT or reverse charge) and contracts as PDFs from the WordPress dashboard and store them in Google Drive.
 * Version:     1.4.0
 * Author:      Jacob Tobies
 * License:     GPL-2.0-or-later
 * Text Domain: jt-billing
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JTB_VERSION', '1.4.0' );
define( 'JTB_FILE', __FILE__ );
define( 'JTB_DIR', plugin_dir_path( __FILE__ ) );
define( 'JTB_URL', plugin_dir_url( __FILE__ ) );

require_once JTB_DIR . 'includes/helpers.php';
require_once JTB_DIR . 'includes/render.php';
require_once JTB_DIR . 'includes/class-jtb-settings.php';
require_once JTB_DIR . 'includes/class-jtb-drive.php';
require_once JTB_DIR . 'includes/class-jtb-customers.php';
require_once JTB_DIR . 'includes/class-jtb-documents.php';
require_once JTB_DIR . 'includes/class-jtb-admin.php';

register_activation_hook( __FILE__, array( 'JTB_Documents', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		if ( JTB_Documents::DB_VERSION !== get_option( 'jtb_db_version' ) ) {
			JTB_Documents::install();
		}
		if ( is_admin() ) {
			new JTB_Admin();
		}
	}
);
