<?php
/**
 * Plugin Name: JMDL Web Booking & Availability Manager
 * Description: Booking, availability, pricing, add-ons, customer scheduling, and email notifications for WordPress.
 * Version:     1.0.0
 * Author:      Jmarck Lascano
 * Text Domain: jmdl-web-booking-availability-manager
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'WBAM_VERSION', '1.0.0' );
define( 'WBAM_FILE', __FILE__ );
define( 'WBAM_PATH', plugin_dir_path( __FILE__ ) );
define( 'WBAM_URL', plugin_dir_url( __FILE__ ) );

$wbam_autoload = WBAM_PATH . 'vendor/autoload.php';

if ( file_exists( $wbam_autoload ) ) {
	require_once $wbam_autoload;
} else {
	require_once WBAM_PATH . 'src/Activator.php';
	require_once WBAM_PATH . 'src/Plugin.php';
	require_once WBAM_PATH . 'src/Admin/Menu.php';
	require_once WBAM_PATH . 'src/Catalog/PostTypes.php';
	require_once WBAM_PATH . 'src/Catalog/Relations.php';
	require_once WBAM_PATH . 'src/Admin/Catalog.php';
	require_once WBAM_PATH . 'src/Rules/PostTypes.php';
	require_once WBAM_PATH . 'src/Pricing/PostTypes.php';
	require_once WBAM_PATH . 'src/Pricing/Calculator.php';
	require_once WBAM_PATH . 'src/Pricing/RestController.php';
	require_once WBAM_PATH . 'src/Bookings/PostTypes.php';
	require_once WBAM_PATH . 'src/Customers/Registry.php';
	require_once WBAM_PATH . 'src/Bookings/Creator.php';
	require_once WBAM_PATH . 'src/Bookings/Workflow.php';
	require_once WBAM_PATH . 'src/Bookings/Lifecycle.php';
	require_once WBAM_PATH . 'src/Bookings/PaymentManager.php';
	require_once WBAM_PATH . 'src/Bookings/EmailManager.php';
	require_once WBAM_PATH . 'src/Bookings/SmtpMailer.php';
	require_once WBAM_PATH . 'src/Bookings/RestController.php';
	require_once WBAM_PATH . 'src/Bookings/FrontendRestController.php';
	require_once WBAM_PATH . 'src/Bookings/ConflictChecker.php';
	require_once WBAM_PATH . 'src/Services/InventoryChecker.php';
	require_once WBAM_PATH . 'src/Availability/Engine.php';
	require_once WBAM_PATH . 'src/Availability/RestController.php';
	require_once WBAM_PATH . 'src/Admin/Bookings.php';
	require_once WBAM_PATH . 'src/Admin/Customers.php';
	require_once WBAM_PATH . 'src/Admin/BlockedDates.php';
	require_once WBAM_PATH . 'src/Admin/PricingRules.php';
	require_once WBAM_PATH . 'src/Admin/Rules.php';
	require_once WBAM_PATH . 'src/Frontend/BookingForm.php';
}

register_activation_hook( WBAM_FILE, array( '\WBAM\Activator', 'activate' ) );
register_deactivation_hook( WBAM_FILE, array( '\WBAM\Bookings\Lifecycle', 'clear_schedule' ) );

add_action(
	'plugins_loaded',
	static function () {
		\WBAM\Plugin::instance()->run();
	}
);
