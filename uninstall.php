<?php
/**
 * WBAM uninstall routine.
 *
 * WBAM creates no custom booking tables. Catalog and booking posts are intentionally preserved on uninstall.
 * Only the administrator capability added on activation is removed.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'wbam_expire_booking_holds' );

$wbam_administrator = get_role( 'administrator' );

if ( $wbam_administrator ) {
	$wbam_administrator->remove_cap( 'manage_wbam' );
}
