<?php

namespace WBAM\Admin;

use WBAM\Activator;
use WBAM\Bookings\PostTypes as BookingPostTypes;
use WBAM\Customers\Registry as CustomerRegistry;

 defined( 'ABSPATH' ) || exit;

/**
 * Customer directory derived from WBAM booking history.
 *
 * Core intentionally keeps customer data attached to Bookings. This screen
 * provides one administrator-facing customer record per name/email identity
 * and updates all matching Booking snapshots when a customer is edited.
 */
final class Customers {

	/** Register customer admin actions. */
	public function register(): void {
		add_action( 'admin_post_wbam_save_customer', array( $this, 'handle_save_customer' ) );
	}

	/** Render the Customers administrator screen. */
	public function render_page(): void {
		$this->guard();
		CustomerRegistry::normalize_existing_ids_once();

		$customer = $this->requested_customer();
		if ( $customer ) {
			$this->render_edit_customer( $customer );
			return;
		}

		$this->render_customer_list();
	}

	/** Save changes to one customer identity across matching bookings. */
	public function handle_save_customer(): void {
		$this->guard();
		check_admin_referer( 'wbam_save_customer' );

		$original_name  = isset( $_POST['original_name'] ) ? sanitize_text_field( wp_unslash( $_POST['original_name'] ) ) : '';
		$original_email = isset( $_POST['original_email'] ) ? sanitize_email( wp_unslash( $_POST['original_email'] ) ) : '';
		$name           = isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '';
		$email          = isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '';
		$phone          = isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : '';
		$address        = isset( $_POST['customer_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['customer_address'] ) ) : '';

		if ( '' === $name || '' === $email ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'wbam-customers', 'wbam_customer_error' => 'required' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		$booking_ids = $this->matching_booking_ids( $original_name, $original_email );
		if ( empty( $booking_ids ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'wbam-customers', 'wbam_customer_error' => 'not_found' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		foreach ( $booking_ids as $booking_id ) {
			update_post_meta( $booking_id, '_wbam_customer_name', $name );
			update_post_meta( $booking_id, '_wbam_customer_email', $email );
			update_post_meta( $booking_id, '_wbam_customer_phone', $phone );
			update_post_meta( $booking_id, '_wbam_customer_address', $address );

			$reference = (string) get_post_meta( $booking_id, '_wbam_reference', true );
			if ( '' !== $reference ) {
				wp_update_post(
					array(
						'ID'         => $booking_id,
						'post_title' => $reference . ' — ' . $name,
					)
				);
			}
		}

		$identity = $this->encode_identity( $name, $email );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                 => 'wbam-customers',
					'customer'             => $identity,
					'wbam_customer_updated' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Render the customer directory. */
	private function render_customer_list(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$search = isset( $_GET['customer_search'] ) ? sanitize_text_field( wp_unslash( $_GET['customer_search'] ) ) : '';
		$customers = $this->customers();
		if ( '' !== $search ) {
			$needle = strtolower( $search );
			$customers = array_values(
				array_filter(
					$customers,
					static function ( array $customer ) use ( $needle ): bool {
						$haystack = strtolower( implode( ' ', array( $customer['name'], $customer['email'], $customer['phone'], $customer['address'] ) ) );
						return false !== strpos( $haystack, $needle );
					}
				)
			);
		}

		?>
		<div class="wrap wbam-wrap wbam-customers-wrap">
			<div class="wbam-page-heading wbam-page-heading-actions">
				<div>
					<h1><?php esc_html_e( 'Customers', 'jmdl-web-booking-availability-manager' ); ?></h1>
					<p><?php esc_html_e( 'Manage customer contact details used by WBAM bookings.', 'jmdl-web-booking-availability-manager' ); ?></p>
				</div>
			</div>

			<?php $this->render_notice(); ?>

			<form method="get" class="wbam-booking-filters wbam-customer-filters">
				<input type="hidden" name="page" value="wbam-customers">
				<label class="wbam-booking-filter-search">
					<span><?php esc_html_e( 'Search', 'jmdl-web-booking-availability-manager' ); ?></span>
					<input type="search" name="customer_search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone, address', 'jmdl-web-booking-availability-manager' ); ?>">
				</label>
				<button class="button" type="submit"><?php esc_html_e( 'Search Customers', 'jmdl-web-booking-availability-manager' ); ?></button>
				<?php if ( '' !== $search ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-customers' ) ); ?>"><?php esc_html_e( 'Clear', 'jmdl-web-booking-availability-manager' ); ?></a>
				<?php endif; ?>
			</form>

			<div class="wbam-table-scroll">
				<table class="widefat striped wbam-table wbam-customer-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Customer ID', 'jmdl-web-booking-availability-manager' ); ?></th>
							<th><?php esc_html_e( 'Customer', 'jmdl-web-booking-availability-manager' ); ?></th>
							<th><?php esc_html_e( 'Phone', 'jmdl-web-booking-availability-manager' ); ?></th>
							<th><?php esc_html_e( 'Bookings', 'jmdl-web-booking-availability-manager' ); ?></th>
							<th><?php esc_html_e( 'Latest Booking', 'jmdl-web-booking-availability-manager' ); ?></th>
							<th><?php esc_html_e( 'Booking Value', 'jmdl-web-booking-availability-manager' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'jmdl-web-booking-availability-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $customers ) ) : ?>
						<tr><td colspan="7" class="wbam-empty-cell"><?php esc_html_e( 'No customers match this search.', 'jmdl-web-booking-availability-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $customers as $customer ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $customer['id'] ?: '—' ); ?></strong></td>
								<td>
									<strong><?php echo esc_html( $customer['name'] ?: '—' ); ?></strong>
									<?php if ( $customer['email'] ) : ?><small class="wbam-item-location"><?php echo esc_html( $customer['email'] ); ?></small><?php endif; ?>
								</td>
								<td><?php echo esc_html( $customer['phone'] ?: '—' ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $customer['count'] ) ); ?></td>
								<td><?php echo $customer['latest_ts'] ? esc_html( wp_date( 'M. j, Y g:iA', $customer['latest_ts'] ) ) : '—'; ?></td>
								<td><?php echo esc_html( 'PHP ' . number_format_i18n( $customer['value'], 2 ) ); ?></td>
								<td><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'wbam-customers', 'customer' => $this->encode_identity( $customer['name'], $customer['email'] ) ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'jmdl-web-booking-availability-manager' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
			<div class="wbam-customer-summary"><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 echo esc_html( sprintf( _n( '%s customer', '%s customers', count( $customers ), 'jmdl-web-booking-availability-manager' ), number_format_i18n( count( $customers ) ) ) ); ?></div>
		</div>
		<?php
	}

	/** Render one customer profile/editor. */
	private function render_edit_customer( array $customer ): void {
		?>
		<div class="wrap wbam-wrap wbam-customers-wrap">
			<div class="wbam-page-heading wbam-page-heading-actions">
				<div>
					<h1><?php esc_html_e( 'Edit Customer', 'jmdl-web-booking-availability-manager' ); ?></h1>
					<p><?php esc_html_e( 'Changes are applied to all WBAM bookings that match this customer’s original name and email.', 'jmdl-web-booking-availability-manager' ); ?></p>
				</div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-customers' ) ); ?>"><?php esc_html_e( 'Back to Customers', 'jmdl-web-booking-availability-manager' ); ?></a>
			</div>

			<?php $this->render_notice(); ?>

			<div class="wbam-card wbam-customer-profile-summary">
				<div>
					<span><?php esc_html_e( 'Customer', 'jmdl-web-booking-availability-manager' ); ?></span>
					<strong><?php echo esc_html( $customer['name'] ); ?></strong>
					<small><?php echo esc_html( $customer['email'] ); ?></small>
				</div>
				<div><span><?php esc_html_e( 'Bookings', 'jmdl-web-booking-availability-manager' ); ?></span><strong><?php echo esc_html( number_format_i18n( $customer['count'] ) ); ?></strong></div>
				<div><span><?php esc_html_e( 'Booking Value', 'jmdl-web-booking-availability-manager' ); ?></span><strong><?php echo esc_html( 'PHP ' . number_format_i18n( $customer['value'], 2 ) ); ?></strong></div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wbam-card wbam-customer-edit-form">
				<input type="hidden" name="action" value="wbam_save_customer">
				<input type="hidden" name="original_name" value="<?php echo esc_attr( $customer['name'] ); ?>">
				<input type="hidden" name="original_email" value="<?php echo esc_attr( $customer['email'] ); ?>">
				<?php wp_nonce_field( 'wbam_save_customer' ); ?>

				<h2><?php esc_html_e( 'Customer details', 'jmdl-web-booking-availability-manager' ); ?></h2>
				<div class="wbam-customer-fields">
					<label><span><?php esc_html_e( 'Customer ID', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" value="<?php echo esc_attr( $customer['id'] ); ?>" readonly class="wbam-readonly-field"></label>
					<label><span><?php esc_html_e( 'Customer name', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" name="customer_name" value="<?php echo esc_attr( $customer['name'] ); ?>" required></label>
					<label><span><?php esc_html_e( 'Customer email', 'jmdl-web-booking-availability-manager' ); ?></span><input type="email" name="customer_email" value="<?php echo esc_attr( $customer['email'] ); ?>" required></label>
					<label><span><?php esc_html_e( 'Phone number', 'jmdl-web-booking-availability-manager' ); ?></span><input type="tel" name="customer_phone" value="<?php echo esc_attr( $customer['phone'] ); ?>" autocomplete="tel"></label>
					<label class="wbam-customer-address"><span><?php esc_html_e( 'Address', 'jmdl-web-booking-availability-manager' ); ?></span><textarea name="customer_address" rows="3"><?php echo esc_textarea( $customer['address'] ); ?></textarea></label>
				</div>
				<p class="description"><?php esc_html_e( 'The booking reference, schedule, payment history, and booking status are not changed.', 'jmdl-web-booking-availability-manager' ); ?></p>
				<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Save Customer', 'jmdl-web-booking-availability-manager' ); ?></button></p>
			</form>

			<div class="wbam-card">
				<h2><?php esc_html_e( 'Booking history', 'jmdl-web-booking-availability-manager' ); ?></h2>
				<div class="wbam-table-scroll"><table class="widefat striped wbam-table"><thead><tr><th><?php esc_html_e( 'Reference', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Created Date', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Booking Date & Time', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Total', 'jmdl-web-booking-availability-manager' ); ?></th></tr></thead><tbody>
				<?php foreach ( $customer['booking_ids'] as $booking_id ) :
					$reference = (string) get_post_meta( $booking_id, '_wbam_reference', true );
					$created = absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) );
					$start = absint( get_post_meta( $booking_id, '_wbam_booking_start_ts', true ) );
					$end = absint( get_post_meta( $booking_id, '_wbam_booking_end_ts', true ) );
					$status = sanitize_key( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
					$total = (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true );
					?>
					<tr><td><a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-bookings&tab=all&booking_search=' . rawurlencode( $reference ) ) ); ?>"><?php echo esc_html( $reference ); ?></a></td><td><?php echo $created ? esc_html( wp_date( 'M. j, Y g:iA', $created ) ) : '—'; ?></td><td><?php echo $start ? esc_html( wp_date( 'M. j, Y g:iA', $start ) . ( $end ? ' – ' . wp_date( 'M. j, Y g:iA', $end ) : '' ) ) : '—'; ?></td><td><span class="wbam-status-badge wbam-status-<?php echo esc_attr( str_replace( '_', '-', $status ) ); ?>"><?php echo esc_html( $this->status_label( $status ) ); ?></span></td><td><?php echo esc_html( 'PHP ' . number_format_i18n( $total, 2 ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table></div>
			</div>
		</div>
		<?php
	}

	/** Build grouped customer records from Booking metadata. */
	private function customers(): array {
		$booking_ids = get_posts(
			array(
				'post_type'      => BookingPostTypes::BOOKING,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);

		$customers = array();
		foreach ( $booking_ids as $booking_id ) {
			$name    = trim( (string) get_post_meta( $booking_id, '_wbam_customer_name', true ) );
			$email   = trim( (string) get_post_meta( $booking_id, '_wbam_customer_email', true ) );
			$phone   = trim( (string) get_post_meta( $booking_id, '_wbam_customer_phone', true ) );
			$customer_id = CustomerRegistry::for_booking( $booking_id );
			$address = trim( (string) get_post_meta( $booking_id, '_wbam_customer_address', true ) );
			if ( '' === $name && '' === $email ) {
				continue;
			}

			$key = $customer_id ?: strtolower( $email ?: $name );
			if ( ! isset( $customers[ $key ] ) ) {
				$customers[ $key ] = array(
					'id'          => $customer_id,
					'name'        => $name,
					'email'       => $email,
					'phone'       => $phone,
					'address'     => $address,
					'count'       => 0,
					'value'       => 0.0,
					'latest_ts'   => 0,
					'booking_ids' => array(),
				);
			}

			$customer =& $customers[ $key ];
			$customer['count']++;
			$customer['value'] += max( 0, (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ) );
			$customer['booking_ids'][] = $booking_id;

			$created = absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) );
			if ( $created > $customer['latest_ts'] ) {
				$customer['latest_ts'] = $created;
			}

			// Newest Booking wins, while older bookings backfill missing contact fields.
			if ( '' === $customer['name'] && '' !== $name ) {
				$customer['name'] = $name;
			}
			if ( '' === $customer['email'] && '' !== $email ) {
				$customer['email'] = $email;
			}
			if ( '' === $customer['phone'] && '' !== $phone ) {
				$customer['phone'] = $phone;
			}
			if ( '' === $customer['address'] && '' !== $address ) {
				$customer['address'] = $address;
			}
			unset( $customer );
		}

		$customers = array_values( $customers );
		usort(
			$customers,
			static function ( array $a, array $b ): int {
				$a_number = preg_match( '/^CUS-(\d+)$/', (string) $a['id'], $a_match ) ? (int) $a_match[1] : PHP_INT_MAX;
				$b_number = preg_match( '/^CUS-(\d+)$/', (string) $b['id'], $b_match ) ? (int) $b_match[1] : PHP_INT_MAX;
				if ( $a_number === $b_number ) {
					return strcasecmp( (string) $a['name'], (string) $b['name'] );
				}
				return $a_number <=> $b_number;
			}
		);
		return $customers;
	}

	/** Resolve customer requested by encoded name/email identity. */
	private function requested_customer(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		if ( empty( $_GET['customer'] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$identity = $this->decode_identity( sanitize_text_field( wp_unslash( $_GET['customer'] ) ) );
		if ( ! $identity ) {
			return null;
		}
		foreach ( $this->customers() as $customer ) {
			if ( $customer['name'] === $identity['name'] && strtolower( $customer['email'] ) === strtolower( $identity['email'] ) ) {
				return $customer;
			}
		}
		return null;
	}

	/** @return array<int,int> */
	private function matching_booking_ids( string $name, string $email ): array {
		$meta_query = array( 'relation' => 'AND' );
		if ( '' !== $name ) {
			$meta_query[] = array( 'key' => '_wbam_customer_name', 'value' => $name, 'compare' => '=' );
		}
		if ( '' !== $email ) {
			$meta_query[] = array( 'key' => '_wbam_customer_email', 'value' => $email, 'compare' => '=' );
		}
		return array_map(
			'absint',
			get_posts(
				array(
					'post_type'      => BookingPostTypes::BOOKING,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => $meta_query,
				)
			)
		);
	}

	private function encode_identity( string $name, string $email ): string {
		return rtrim( strtr( base64_encode( wp_json_encode( array( 'name' => $name, 'email' => $email ) ) ), '+/', '-_' ), '=' );
	}

	private function decode_identity( string $encoded ): ?array {
		$encoded = strtr( $encoded, '-_', '+/' );
		$padding = strlen( $encoded ) % 4;
		if ( $padding ) {
			$encoded .= str_repeat( '=', 4 - $padding );
		}
		$decoded = base64_decode( $encoded, true );
		if ( false === $decoded ) {
			return null;
		}
		$data = json_decode( $decoded, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		return array(
			'name'  => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
			'email' => isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '',
		);
	}

	private function status_label( string $status ): string {
		$labels = array(
			'pending_payment'          => __( 'Pending Payment', 'jmdl-web-booking-availability-manager' ),
			'revised_waiting_payment' => __( 'Revised – Waiting Payment', 'jmdl-web-booking-availability-manager' ),
			'partial_payment'          => __( 'Partial Payment', 'jmdl-web-booking-availability-manager' ),
			'paid'                     => __( 'Paid', 'jmdl-web-booking-availability-manager' ),
			'completed'                => __( 'Completed', 'jmdl-web-booking-availability-manager' ),
			'cancelled'                => __( 'Cancelled', 'jmdl-web-booking-availability-manager' ),
		);
		return $labels[ $status ] ?? ucwords( str_replace( '_', ' ', $status ) );
	}

	private function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		if ( ! empty( $_GET['wbam_customer_updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Customer details updated across matching WBAM bookings.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		if ( ! empty( $_GET['wbam_customer_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The customer could not be updated. Check the required customer details and try again.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		}
	}

	private function guard(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage WBAM customers.', 'jmdl-web-booking-availability-manager' ) );
		}
	}
}
