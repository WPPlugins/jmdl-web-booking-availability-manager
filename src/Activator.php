<?php

namespace WBAM;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once when WBAM is activated.
 */
final class Activator {

	/**
	 * Custom capability used by the first WBAM administrator scaffold.
	 */
	public const CAPABILITY = 'manage_wbam';

	/**
	 * Add the WBAM capability to WordPress administrators.
	 *
	 * No custom database tables are created in version 0.2.0; the Catalog uses native WordPress posts and metadata.
	 */
	public static function activate(): void {
		$administrator = get_role( 'administrator' );

		if ( $administrator && ! $administrator->has_cap( self::CAPABILITY ) ) {
			$administrator->add_cap( self::CAPABILITY );
		}

		if ( false === get_option( 'wbam_hold_minutes', false ) ) {
			add_option( 'wbam_hold_minutes', 15 );
		}

		if ( false === get_option( 'wbam_frontend_hold_timer_enabled', false ) ) {
			add_option( 'wbam_frontend_hold_timer_enabled', '0' );
		}

		set_transient( 'wbam_activation_notice', 1, 60 );
	}
}
