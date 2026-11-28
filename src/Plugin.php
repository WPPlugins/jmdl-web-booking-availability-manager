<?php

namespace WBAM;

use WBAM\Admin\BlockedDates as BlockedDatesAdmin;
use WBAM\Admin\PricingRules as PricingRulesAdmin;
use WBAM\Admin\Bookings as BookingsAdmin;
use WBAM\Admin\Catalog as CatalogAdmin;
use WBAM\Admin\Customers as CustomersAdmin;
use WBAM\Admin\Menu;
use WBAM\Admin\Rules as RulesAdmin;
use WBAM\Availability\Engine as AvailabilityEngine;
use WBAM\Availability\RestController as AvailabilityRestController;
use WBAM\Bookings\ConflictChecker;
use WBAM\Bookings\Creator as BookingCreator;
use WBAM\Bookings\Workflow as BookingWorkflow;
use WBAM\Bookings\Lifecycle as BookingLifecycle;
use WBAM\Bookings\PaymentManager;
use WBAM\Bookings\EmailManager;
use WBAM\Bookings\SmtpMailer;
use WBAM\Bookings\RestController as BookingRestController;
use WBAM\Bookings\FrontendRestController;
use WBAM\Bookings\PostTypes as BookingPostTypes;
use WBAM\Catalog\PostTypes;
use WBAM\Catalog\Relations;
use WBAM\Rules\PostTypes as RulePostTypes;
use WBAM\Pricing\PostTypes as PricingPostTypes;
use WBAM\Pricing\Calculator as PricingCalculator;
use WBAM\Pricing\RestController as PricingRestController;
use WBAM\Services\InventoryChecker;
use WBAM\Frontend\BookingForm as FrontendBookingForm;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin bootstrap.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Prevent direct construction.
	 */
	private function __construct() {}

	/**
	 * Get the plugin instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Start the plugin.
	 */
	public function run(): void {
		$catalog_post_types = new PostTypes();
		$catalog_post_types->register();

		$catalog_relations = new Relations();
		$catalog_relations->register();

		$rule_post_types = new RulePostTypes();
		$rule_post_types->register();

		$pricing_post_types = new PricingPostTypes();
		$pricing_post_types->register();

		$booking_post_types = new BookingPostTypes();
		$booking_post_types->register();


		$conflict_checker    = new ConflictChecker();
		$inventory_checker   = new InventoryChecker();
		$availability_engine = new AvailabilityEngine( $conflict_checker, $inventory_checker );
		$availability_rest   = new AvailabilityRestController( $availability_engine );
		$availability_rest->register();

		$pricing_calculator = new PricingCalculator();
		$pricing_rest = new PricingRestController( $pricing_calculator, $availability_engine );
		$pricing_rest->register();

		$booking_creator = new BookingCreator();
		$booking_creator->rebuild_reference_sequence_once();
		$booking_creator->repair_latest_reference_gap_once();
		$booking_workflow = new BookingWorkflow();
		$booking_lifecycle = new BookingLifecycle( $booking_workflow );
		$booking_lifecycle->register();
		$smtp_mailer = new SmtpMailer();
		$smtp_mailer->register();
		$email_manager = new EmailManager();
		$email_manager->register();
		$payment_manager = new PaymentManager( $booking_workflow );
		$booking_rest = new BookingRestController( $booking_workflow, $payment_manager );
		$booking_rest->register();

		$frontend_booking_rest = new FrontendRestController( $availability_engine, $pricing_calculator, $booking_creator );
		$frontend_booking_rest->register();

		$frontend_booking_form = new FrontendBookingForm();
		$frontend_booking_form->register();

		if ( is_admin() ) {
			$bookings_admin = new BookingsAdmin( $availability_engine, $inventory_checker, null, $pricing_calculator, $booking_workflow, $payment_manager );
			$bookings_admin->register();

			$customers_admin = new CustomersAdmin();
			$customers_admin->register();

			$catalog_admin = new CatalogAdmin();
			$catalog_admin->register();

			$blocked_dates_admin = new BlockedDatesAdmin();
			$blocked_dates_admin->register();

			$pricing_rules_admin = new PricingRulesAdmin();
			$pricing_rules_admin->register();

			$rules_admin = new RulesAdmin( $blocked_dates_admin, $pricing_rules_admin );
			$rules_admin->register();

			$menu = new Menu( $catalog_admin, $rules_admin, $bookings_admin, $customers_admin );
			$menu->register();
		}
	}
}
