<?php

namespace WBAM\Admin;

use WBAM\Activator;
use WBAM\Catalog\PostTypes as CatalogPostTypes;
use WBAM\Rules\PostTypes as RulePostTypes;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Functional Blocked Dates module rendered inside the WBAM Rules screen.
 */
final class BlockedDates {

	/**
	 * Register administrator actions and assets.
	 */
	public function register(): void {
		add_action( 'admin_post_wbam_save_blocked_date', array( $this, 'handle_save' ) );
		add_action( 'admin_post_wbam_delete_blocked_date', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_wbam_duplicate_blocked_date', array( $this, 'handle_duplicate' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Load Blocked Dates JavaScript.
	 *
	 * @param string $hook_suffix Current screen hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		unset( $hook_suffix );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		if ( 'wbam-rules' !== $page || 'blocked' !== $tab ) {
			return;
		}

		wp_enqueue_script(
			'wbam-blocked-dates',
			WBAM_URL . 'assets/admin/js/blocked-dates.js',
			array(),
			WBAM_VERSION,
			true
		);
	}

	/**
	 * Count active and inactive Blocked Date records.
	 */
	public function count_records(): int {
		return count( $this->get_records() );
	}

	/**
	 * Render the active Blocked Dates content.
	 *
	 * @param string $action Current form action.
	 * @param int    $id     Existing Blocked Date ID.
	 */
	public function render_content( string $action, int $id ): void {
		if ( 'new' === $action || 'edit' === $action ) {
			$this->render_form( $id );
			return;
		}

		$this->render_list();
	}

	/**
	 * Save a Blocked Date.
	 */
	public function handle_save(): void {
		$this->guard();
		check_admin_referer( 'wbam_save_blocked_date', 'wbam_nonce' );

		$record_id = isset( $_POST['blocked_date_id'] ) ? absint( $_POST['blocked_date_id'] ) : 0;
		$title     = isset( $_POST['blocked_name'] ) ? sanitize_text_field( wp_unslash( $_POST['blocked_name'] ) ) : '';
		$content   = isset( $_POST['blocked_description'] ) ? wp_kses_post( wp_unslash( $_POST['blocked_description'] ) ) : '';
		$status    = isset( $_POST['blocked_status'] ) ? sanitize_key( wp_unslash( $_POST['blocked_status'] ) ) : 'publish';
		$status    = in_array( $status, array( 'publish', 'draft' ), true ) ? $status : 'publish';

		if ( '' === $title ) {
			$this->redirect_with_error( 'missing_name', $record_id );
		}

		if ( $record_id && RulePostTypes::BLOCKED_DATE !== get_post_type( $record_id ) ) {
			$this->redirect_with_error( 'invalid_record' );
		}

		try {
			$post_data = array(
				'post_type'    => RulePostTypes::BLOCKED_DATE,
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => $status,
			);

			if ( $record_id ) {
				$post_data['ID'] = $record_id;
				$result          = wp_update_post( wp_slash( $post_data ), true );
			} else {
				$result = wp_insert_post( wp_slash( $post_data ), true );
			}

			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( $result->get_error_message() );
			}

			$record_id = absint( $result );
			$this->save_meta( $record_id );
		} catch ( \Throwable $exception ) {
			$this->store_runtime_error( $exception, $record_id );
			$this->redirect_with_error( 'runtime_save_error', $record_id );
		}

		wp_safe_redirect(
			$this->url(
				array(
					'rule_action' => 'edit',
					'rule_id'     => $record_id,
					'wbam_notice' => 'blocked_saved',
				)
			)
		);
		exit;
	}

	/**
	 * Delete one Blocked Date.
	 */
	public function handle_delete(): void {
		$this->guard();

		$record_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;

		if ( ! $record_id || RulePostTypes::BLOCKED_DATE !== get_post_type( $record_id ) ) {
			$this->redirect_with_error( 'invalid_record' );
		}

		check_admin_referer( 'wbam_delete_blocked_date_' . $record_id );

		if ( ! wp_delete_post( $record_id, true ) ) {
			$this->redirect_with_error( 'delete_failed' );
		}

		wp_safe_redirect( $this->url( array( 'wbam_notice' => 'blocked_deleted' ) ) );
		exit;
	}

	/**
	 * Duplicate one Blocked Date as an inactive record.
	 */
	public function handle_duplicate(): void {
		$this->guard();

		$record_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;

		if ( ! $record_id || RulePostTypes::BLOCKED_DATE !== get_post_type( $record_id ) ) {
			$this->redirect_with_error( 'invalid_record' );
		}

		check_admin_referer( 'wbam_duplicate_blocked_date_' . $record_id );

		$source = get_post( $record_id );

		if ( ! $source ) {
			$this->redirect_with_error( 'invalid_record' );
		}

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => RulePostTypes::BLOCKED_DATE,
					'post_title'   => sprintf(
						/* translators: %s: Blocked Date name. */
						__( '%s (Copy)', 'jmdl-web-booking-availability-manager' ),
						$source->post_title
					),
					'post_content' => $source->post_content,
					'post_status'  => 'draft',
				)
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			$this->redirect_with_error( 'duplicate_failed' );
		}

		foreach ( $this->get_meta_keys() as $meta_key ) {
			update_post_meta( $new_id, $meta_key, get_post_meta( $record_id, $meta_key, true ) );
		}

		wp_safe_redirect(
			$this->url(
				array(
					'rule_action' => 'edit',
					'rule_id'     => absint( $new_id ),
					'wbam_notice' => 'blocked_duplicated',
				)
			)
		);
		exit;
	}

	/**
	 * Render notices for the Blocked Dates tab.
	 */
	public function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$notice = isset( $_GET['wbam_notice'] ) ? sanitize_key( wp_unslash( $_GET['wbam_notice'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$error  = isset( $_GET['wbam_error'] ) ? sanitize_key( wp_unslash( $_GET['wbam_error'] ) ) : '';

		$notices = array(
			'blocked_saved'      => __( 'Blocked Date saved.', 'jmdl-web-booking-availability-manager' ),
			'blocked_deleted'    => __( 'Blocked Date deleted.', 'jmdl-web-booking-availability-manager' ),
			'blocked_duplicated' => __( 'Blocked Date duplicated as an inactive draft.', 'jmdl-web-booking-availability-manager' ),
		);

		if ( isset( $notices[ $notice ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $notices[ $notice ] ) . '</p></div>';
		}

		if ( ! $error ) {
			return;
		}

		$errors = array(
			'missing_name'       => __( 'Please enter a Blocked Date name.', 'jmdl-web-booking-availability-manager' ),
			'invalid_record'     => __( 'The selected Blocked Date is invalid.', 'jmdl-web-booking-availability-manager' ),
			'invalid_dates'      => esc_html__( 'The ending date cannot be before the starting date.', 'jmdl-web-booking-availability-manager' ),
			'invalid_time'       => __( 'Please enter a valid start and end time for the partial-day block.', 'jmdl-web-booking-availability-manager' ),
			'delete_failed'      => __( 'WordPress could not delete the Blocked Date.', 'jmdl-web-booking-availability-manager' ),
			'duplicate_failed'   => __( 'WordPress could not duplicate the Blocked Date.', 'jmdl-web-booking-availability-manager' ),
			'runtime_save_error' => __( 'WBAM stopped a Blocked Date save error before WordPress displayed a critical-error page.', 'jmdl-web-booking-availability-manager' ),
		);

		$fallback_message = __( 'An unexpected Blocked Date error occurred.', 'jmdl-web-booking-availability-manager' );
		$message          = isset( $errors[ $error ] ) ? $errors[ $error ] : $fallback_message;
		echo '<div class="notice notice-error"><p><strong>' . esc_html( $message ) . '</strong></p>';

		if ( 'runtime_save_error' === $error ) {
			$details = $this->pull_runtime_error();

			if ( $details ) {
				$unknown_error = __( 'Unknown error', 'jmdl-web-booking-availability-manager' );
				$unknown_file  = __( 'unknown file', 'jmdl-web-booking-availability-manager' );
				echo '<p><code>' . esc_html(
					sprintf(
						/* translators: 1: error message, 2: PHP file, 3: line. */
						__( '%1$s — %2$s, line %3$d', 'jmdl-web-booking-availability-manager' ),
						isset( $details['message'] ) ? (string) $details['message'] : $unknown_error,
						isset( $details['file'] ) ? (string) $details['file'] : $unknown_file,
						isset( $details['line'] ) ? absint( $details['line'] ) : 0
					)
				) . '</code></p>';
			}
		}

		echo '</div>';
	}

	/**
	 * Render the Blocked Date list.
	 */
	private function render_list(): void {
		$records = $this->get_records();
		?>
		<div class="wbam-section-heading">
			<div>
				<h2><?php esc_html_e( 'Blocked Dates', 'jmdl-web-booking-availability-manager' ); ?></h2>
				<p><?php esc_html_e( 'Create holidays, maintenance closures, private-event blocks, and partial-day unavailability.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( $this->url( array( 'rule_action' => 'new' ) ) ); ?>">
				<?php esc_html_e( 'Add Blocked Date', 'jmdl-web-booking-availability-manager' ); ?>
			</a>
		</div>

		<div class="notice notice-info inline wbam-inline-notice">
			<p>
				<strong><?php esc_html_e( 'Use this tab for actual dates:', 'jmdl-web-booking-availability-manager' ); ?></strong>
				<?php esc_html_e( 'A holiday should be created here rather than as an ongoing weekly Availability Rule.', 'jmdl-web-booking-availability-manager' ); ?>
			</p>
		</div>

		<div class="wbam-table-scroll">
			<table class="widefat striped wbam-catalog-table wbam-rules-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Block', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Reason', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Date and Time', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Applies To', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Repeat', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Priority', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th class="wbam-actions-column"><?php esc_html_e( 'Actions', 'jmdl-web-booking-availability-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $records ) : ?>
						<tr>
							<td colspan="8" class="wbam-empty-row"><?php esc_html_e( 'No Blocked Dates have been created yet.', 'jmdl-web-booking-availability-manager' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $records as $record ) : ?>
							<?php $this->render_row( $record ); ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render one Blocked Date row.
	 *
	 * @param WP_Post $record Blocked Date post.
	 */
	private function render_row( WP_Post $record ): void {
		$edit_url = $this->url(
			array(
				'rule_action' => 'edit',
				'rule_id'     => $record->ID,
			)
		);
		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'wbam_delete_blocked_date',
					'rule_id' => $record->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'wbam_delete_blocked_date_' . $record->ID
		);
		$duplicate_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'wbam_duplicate_blocked_date',
					'rule_id' => $record->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'wbam_duplicate_blocked_date_' . $record->ID
		);
		?>
		<tr>
			<td>
				<strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $record->post_title ); ?></a></strong>
				<?php if ( $record->post_content ) : ?>
					<div class="wbam-row-description"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $record->post_content ), 14 ) ); ?></div>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( $this->reason_label( $this->meta_string( $record->ID, '_wbam_block_reason', 'holiday' ) ) ); ?></td>
			<td><?php echo esc_html( $this->format_period( $record->ID ) ); ?></td>
			<td><?php echo esc_html( $this->format_scope_summary( $record->ID ) ); ?></td>
			<td><?php echo $this->meta_bool( $record->ID, '_wbam_block_repeat_yearly', false ) ? esc_html__( 'Yearly', 'jmdl-web-booking-availability-manager' ) : esc_html__( 'Once', 'jmdl-web-booking-availability-manager' ); ?></td>
			<td><?php echo esc_html( (string) absint( get_post_meta( $record->ID, '_wbam_block_priority', true ) ) ); ?></td>
			<td><span class="wbam-status-badge wbam-status-<?php echo esc_attr( $record->post_status ); ?>"><?php echo 'publish' === $record->post_status ? esc_html__( 'Active', 'jmdl-web-booking-availability-manager' ) : esc_html__( 'Inactive', 'jmdl-web-booking-availability-manager' ); ?></span></td>
			<td class="wbam-row-actions">
				<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'jmdl-web-booking-availability-manager' ); ?></a>
				<a href="<?php echo esc_url( $duplicate_url ); ?>"><?php esc_html_e( 'Duplicate', 'jmdl-web-booking-availability-manager' ); ?></a>
				<a class="button-link-delete wbam-delete-link" href="<?php echo esc_url( $delete_url ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Delete this Blocked Date permanently?', 'jmdl-web-booking-availability-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'jmdl-web-booking-availability-manager' ); ?></a>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render create/edit form.
	 *
	 * @param int $record_id Existing ID.
	 */
	private function render_form( int $record_id ): void {
		$record = null;

		if ( $record_id ) {
			$record = get_post( $record_id );

			if ( ! $record || RulePostTypes::BLOCKED_DATE !== $record->post_type ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The selected Blocked Date could not be found.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
				return;
			}
		}

		$is_new = ! $record;
		?>
		<div class="wbam-section-heading">
			<div>
				<h2>
					<?php
					echo esc_html(
						$is_new
							? __( 'Add Blocked Date', 'jmdl-web-booking-availability-manager' )
							: sprintf(
								/* translators: %s: Blocked Date name. */
								__( 'Edit: %s', 'jmdl-web-booking-availability-manager' ),
								$record->post_title
							)
					);
					?>
				</h2>
				<p><?php esc_html_e( 'Block a full day, date range, or selected time period for matching Catalog records.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>
			<a class="button" href="<?php echo esc_url( $this->url() ); ?>"><?php esc_html_e( 'Back to list', 'jmdl-web-booking-availability-manager' ); ?></a>
		</div>

		<form class="wbam-catalog-form wbam-rule-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wbam_save_blocked_date">
			<input type="hidden" name="blocked_date_id" value="<?php echo esc_attr( (string) $record_id ); ?>">
			<?php wp_nonce_field( 'wbam_save_blocked_date', 'wbam_nonce' ); ?>

			<div class="wbam-form-card">
				<h3><?php esc_html_e( 'General', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<table class="form-table wbam-form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="blocked_name"><?php esc_html_e( 'Name', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td><input class="regular-text" type="text" id="blocked_name" name="blocked_name" required value="<?php echo esc_attr( $record ? $record->post_title : '' ); ?>" placeholder="<?php esc_attr_e( 'Christmas Day', 'jmdl-web-booking-availability-manager' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="blocked_description"><?php esc_html_e( 'Description', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td><textarea class="large-text" rows="4" id="blocked_description" name="blocked_description"><?php echo esc_textarea( $record ? $record->post_content : '' ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="blocked_status"><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<?php $status = $record ? $record->post_status : 'publish'; ?>
								<select id="blocked_status" name="blocked_status">
									<option value="publish" <?php selected( $status, 'publish' ); ?>><?php esc_html_e( 'Active', 'jmdl-web-booking-availability-manager' ); ?></option>
									<option value="draft" <?php selected( $status, 'draft' ); ?>><?php esc_html_e( 'Inactive', 'jmdl-web-booking-availability-manager' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="_wbam_block_reason"><?php esc_html_e( 'Reason', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<select id="_wbam_block_reason" name="_wbam_block_reason">
									<?php foreach ( $this->reason_options() as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $this->meta_string( $record_id, '_wbam_block_reason', 'holiday' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="_wbam_block_priority"><?php esc_html_e( 'Priority', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<input type="number" min="0" max="9999" step="1" id="_wbam_block_priority" name="_wbam_block_priority" value="<?php echo esc_attr( (string) $this->meta_int( $record_id, '_wbam_block_priority', 100 ) ); ?>">
								<p class="description"><?php esc_html_e( 'Blocked Dates normally use a higher priority than recurring Availability Rules.', 'jmdl-web-booking-availability-manager' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="wbam-form-card">
				<h3><?php esc_html_e( 'Date and time', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<table class="form-table wbam-form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="_wbam_block_start_date"><?php esc_html_e( 'Start date', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td><input type="date" id="_wbam_block_start_date" name="_wbam_block_start_date" required value="<?php echo esc_attr( $this->meta_string( $record_id, '_wbam_block_start_date' ) ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="_wbam_block_end_date"><?php esc_html_e( 'End date', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<input type="date" id="_wbam_block_end_date" name="_wbam_block_end_date" value="<?php echo esc_attr( $this->meta_string( $record_id, '_wbam_block_end_date' ) ); ?>">
								<p class="description"><?php esc_html_e( 'Leave blank to use the Start date.', 'jmdl-web-booking-availability-manager' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="_wbam_block_mode"><?php esc_html_e( 'Block period', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<select id="_wbam_block_mode" name="_wbam_block_mode" data-wbam-block-mode>
									<option value="full_day" <?php selected( $this->meta_string( $record_id, '_wbam_block_mode', 'full_day' ), 'full_day' ); ?>><?php esc_html_e( 'Full day', 'jmdl-web-booking-availability-manager' ); ?></option>
									<option value="partial_day" <?php selected( $this->meta_string( $record_id, '_wbam_block_mode', 'full_day' ), 'partial_day' ); ?>><?php esc_html_e( 'Selected time period', 'jmdl-web-booking-availability-manager' ); ?></option>
								</select>
							</td>
						</tr>
						<tr class="wbam-block-time-row">
							<th scope="row"><?php esc_html_e( 'Blocked time', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td class="wbam-inline-fields">
								<label><?php esc_html_e( 'Start', 'jmdl-web-booking-availability-manager' ); ?> <input type="time" name="_wbam_block_start_time" value="<?php echo esc_attr( $this->meta_string( $record_id, '_wbam_block_start_time', '00:00' ) ); ?>"></label>
								<label><?php esc_html_e( 'End', 'jmdl-web-booking-availability-manager' ); ?> <input type="time" name="_wbam_block_end_time" value="<?php echo esc_attr( $this->meta_string( $record_id, '_wbam_block_end_time', '23:59' ) ); ?>"></label>
								<label><input type="checkbox" name="_wbam_block_end_next_day" value="1" <?php checked( $this->meta_bool( $record_id, '_wbam_block_end_next_day', false ) ); ?>> <?php esc_html_e( 'Ends next day', 'jmdl-web-booking-availability-manager' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Repeat', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td>
								<label><input type="checkbox" name="_wbam_block_repeat_yearly" value="1" <?php checked( $this->meta_bool( $record_id, '_wbam_block_repeat_yearly', false ) ); ?>> <?php esc_html_e( 'Repeat every year using the same month and day', 'jmdl-web-booking-availability-manager' ); ?></label>
								<p class="description"><?php esc_html_e( 'Useful for annual holidays such as Christmas Day or New Year’s Day.', 'jmdl-web-booking-availability-manager' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="wbam-form-card">
				<h3><?php esc_html_e( 'Assignments', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<p><?php esc_html_e( 'Leave every assignment group empty to block everything. A more specific assignment should normally be used for maintenance or private-event closures.', 'jmdl-web-booking-availability-manager' ); ?></p>
				<table class="form-table wbam-form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Locations', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td><?php $this->render_catalog_checklist( '_wbam_block_location_ids', CatalogPostTypes::LOCATION, $this->get_id_list( $record_id, '_wbam_block_location_ids' ), __( 'No Locations exist yet.', 'jmdl-web-booking-availability-manager' ) ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Bookable Items', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td><?php $this->render_catalog_checklist( '_wbam_block_item_ids', CatalogPostTypes::ITEM, $this->get_id_list( $record_id, '_wbam_block_item_ids' ), __( 'No Bookable Items exist yet.', 'jmdl-web-booking-availability-manager' ) ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Resources', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td><?php $this->render_catalog_checklist( '_wbam_block_resource_ids', CatalogPostTypes::RESOURCE, $this->get_id_list( $record_id, '_wbam_block_resource_ids' ), __( 'No Resources exist yet.', 'jmdl-web-booking-availability-manager' ) ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Resource options', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td>
								<?php $this->render_resource_option_checklist( $this->get_string_list( $record_id, '_wbam_block_resource_option_keys' ) ); ?>
								<p class="description"><?php esc_html_e( 'Use this to block only Whole Court, Half Court 1, or another selectable option.', 'jmdl-web-booking-availability-manager' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Administrator override', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td><label><input type="checkbox" name="_wbam_block_allow_admin_override" value="1" <?php checked( $this->meta_bool( $record_id, '_wbam_block_allow_admin_override', true ) ); ?>> <?php esc_html_e( 'Allow authorized administrators to continue after a warning', 'jmdl-web-booking-availability-manager' ); ?></label></td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="wbam-form-actions">
				<?php submit_button( $is_new ? __( 'Create Blocked Date', 'jmdl-web-booking-availability-manager' ) : __( 'Save Blocked Date', 'jmdl-web-booking-availability-manager' ), 'primary', 'submit', false ); ?>
				<a class="button button-secondary" href="<?php echo esc_url( $this->url() ); ?>"><?php esc_html_e( 'Cancel', 'jmdl-web-booking-availability-manager' ); ?></a>
			</div>
		</form>
		<?php
	}

	/**
	 * Save all Blocked Date metadata.
	 *
	 * @param int $record_id Blocked Date ID.
	 */
	private function save_meta( int $record_id ): void {
		check_admin_referer( 'wbam_save_blocked_date', 'wbam_nonce' );
		$reason = isset( $_POST['_wbam_block_reason'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_block_reason'] ) ) : 'holiday';
		$reason = array_key_exists( $reason, $this->reason_options() ) ? $reason : 'other';

		$mode = isset( $_POST['_wbam_block_mode'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_block_mode'] ) ) : 'full_day';
		$mode = in_array( $mode, array( 'full_day', 'partial_day' ), true ) ? $mode : 'full_day';

		$start_date = $this->sanitize_date( isset( $_POST['_wbam_block_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_block_start_date'] ) ) : '' );
		$end_date   = $this->sanitize_date( isset( $_POST['_wbam_block_end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_block_end_date'] ) ) : '' );

		if ( ! $start_date ) {
			throw new \RuntimeException( esc_html__( 'A valid Start date is required.', 'jmdl-web-booking-availability-manager' ) );
		}

		if ( ! $end_date ) {
			$end_date = $start_date;
		}

		if ( $end_date < $start_date ) {
			throw new \RuntimeException( esc_html__( 'The ending date cannot be before the starting date.', 'jmdl-web-booking-availability-manager' ) );
		}

		$start_time = '00:00';
		$end_time   = '23:59';
		$next_day   = false;

		if ( 'partial_day' === $mode ) {
			$start_time = $this->sanitize_time( isset( $_POST['_wbam_block_start_time'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_block_start_time'] ) ) : '' );
			$end_time   = $this->sanitize_time( isset( $_POST['_wbam_block_end_time'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_block_end_time'] ) ) : '' );
			$next_day   = ! empty( $_POST['_wbam_block_end_next_day'] );

			if ( ! $start_time || ! $end_time ) {
				throw new \RuntimeException( esc_html__( 'A valid start and end time are required for a partial-day block.', 'jmdl-web-booking-availability-manager' ) );
			}
		}

		$priority       = min( 9999, absint( isset( $_POST['_wbam_block_priority'] ) ? wp_unslash( $_POST['_wbam_block_priority'] ) : 100 ) );
		$repeat_yearly  = ! empty( $_POST['_wbam_block_repeat_yearly'] );
		$admin_override = ! empty( $_POST['_wbam_block_allow_admin_override'] );
		$locations      = $this->sanitize_catalog_ids( isset( $_POST['_wbam_block_location_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['_wbam_block_location_ids'] ) ) : array(), CatalogPostTypes::LOCATION );
		$items          = $this->sanitize_catalog_ids( isset( $_POST['_wbam_block_item_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['_wbam_block_item_ids'] ) ) : array(), CatalogPostTypes::ITEM );
		$resources      = $this->sanitize_catalog_ids( isset( $_POST['_wbam_block_resource_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['_wbam_block_resource_ids'] ) ) : array(), CatalogPostTypes::RESOURCE );
		$options        = $this->sanitize_resource_option_keys( isset( $_POST['_wbam_block_resource_option_keys'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['_wbam_block_resource_option_keys'] ) ) : array() );

		update_post_meta( $record_id, '_wbam_block_reason', $reason );
		update_post_meta( $record_id, '_wbam_block_mode', $mode );
		update_post_meta( $record_id, '_wbam_block_start_date', $start_date );
		update_post_meta( $record_id, '_wbam_block_end_date', $end_date );
		update_post_meta( $record_id, '_wbam_block_start_time', $start_time );
		update_post_meta( $record_id, '_wbam_block_end_time', $end_time );
		update_post_meta( $record_id, '_wbam_block_end_next_day', $next_day );
		update_post_meta( $record_id, '_wbam_block_repeat_yearly', $repeat_yearly );
		update_post_meta( $record_id, '_wbam_block_priority', $priority );
		update_post_meta( $record_id, '_wbam_block_allow_admin_override', $admin_override );
		update_post_meta( $record_id, '_wbam_block_location_ids', $locations );
		update_post_meta( $record_id, '_wbam_block_item_ids', $items );
		update_post_meta( $record_id, '_wbam_block_resource_ids', $resources );
		update_post_meta( $record_id, '_wbam_block_resource_option_keys', $options );
	}

	/**
	 * Render a Catalog assignment checklist.
	 *
	 * @param string $name          Input name.
	 * @param string $post_type     Catalog type.
	 * @param int[]  $selected_ids  Selected IDs.
	 * @param string $empty_message Empty state.
	 */
	private function render_catalog_checklist( string $name, string $post_type, array $selected_ids, string $empty_message ): void {
		$posts = $this->get_catalog_posts( $post_type );

		if ( ! $posts ) {
			echo '<p class="description">' . esc_html( $empty_message ) . '</p>';
			return;
		}
		?>
		<div class="wbam-assignment-checklist">
			<?php foreach ( $posts as $catalog_post ) : ?>
				<?php
				$details     = array();
				$location_id = absint( get_post_meta( $catalog_post->ID, '_wbam_location_id', true ) );

				if ( $location_id ) {
					$details[] = get_the_title( $location_id );
				}

				$details[] = 'publish' === $catalog_post->post_status ? __( 'Active', 'jmdl-web-booking-availability-manager' ) : __( 'Inactive', 'jmdl-web-booking-availability-manager' );
				?>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( (string) $catalog_post->ID ); ?>" <?php checked( in_array( $catalog_post->ID, $selected_ids, true ) ); ?>>
					<span>
						<strong><?php echo esc_html( $catalog_post->post_title ); ?></strong>
						<small><?php echo esc_html( implode( ' · ', array_filter( $details ) ) ); ?></small>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render selectable options grouped by divisible Resource.
	 *
	 * @param string[] $selected Selected composite keys.
	 */
	private function render_resource_option_checklist( array $selected ): void {
		$rendered = 0;
		?>
		<div class="wbam-resource-option-groups">
			<?php foreach ( $this->get_catalog_posts( CatalogPostTypes::RESOURCE ) as $resource ) : ?>
				<?php
				$options = get_post_meta( $resource->ID, '_wbam_resource_options', true );

				if ( ! is_array( $options ) || ! $options ) {
					continue;
				}
				$rendered++;
				?>
				<fieldset class="wbam-resource-option-group">
					<legend><?php echo esc_html( $resource->post_title ); ?></legend>
					<?php foreach ( $options as $option ) : ?>
						<?php
						$key  = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';
						$name = isset( $option['name'] ) ? sanitize_text_field( (string) $option['name'] ) : $key;

						if ( ! $key ) {
							continue;
						}

						$composite = $resource->ID . '|' . $key;
						?>
						<label><input type="checkbox" name="_wbam_block_resource_option_keys[]" value="<?php echo esc_attr( $composite ); ?>" <?php checked( in_array( $composite, $selected, true ) ); ?>> <?php echo esc_html( $name ); ?></label>
					<?php endforeach; ?>
				</fieldset>
			<?php endforeach; ?>
			<?php if ( 0 === $rendered ) : ?>
				<p class="description"><?php esc_html_e( 'No divisible Resource options exist yet.', 'jmdl-web-booking-availability-manager' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Sanitize Catalog IDs.
	 *
	 * @param mixed  $raw_ids   Submitted IDs.
	 * @param string $post_type Expected post type.
	 *
	 * @return int[]
	 */
	private function sanitize_catalog_ids( $raw_ids, string $post_type ): array {
		$raw_ids = is_array( $raw_ids ) ? wp_unslash( $raw_ids ) : array();
		$ids     = array();

		foreach ( $raw_ids as $raw_id ) {
			$id = absint( $raw_id );

			if ( $id && $post_type === get_post_type( $id ) ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Sanitize selected Resource option composite keys.
	 *
	 * @param mixed $raw_keys Submitted values.
	 *
	 * @return string[]
	 */
	private function sanitize_resource_option_keys( $raw_keys ): array {
		$raw_keys = is_array( $raw_keys ) ? wp_unslash( $raw_keys ) : array();
		$valid    = $this->valid_resource_option_keys();
		$keys     = array();

		foreach ( $raw_keys as $raw_key ) {
			$key = sanitize_text_field( (string) $raw_key );

			if ( isset( $valid[ $key ] ) ) {
				$keys[] = $key;
			}
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Build valid Resource option lookup.
	 *
	 * @return array<string,bool>
	 */
	private function valid_resource_option_keys(): array {
		$valid = array();

		foreach ( $this->get_catalog_posts( CatalogPostTypes::RESOURCE ) as $resource ) {
			$options = get_post_meta( $resource->ID, '_wbam_resource_options', true );

			if ( ! is_array( $options ) ) {
				continue;
			}

			foreach ( $options as $option ) {
				$key = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';

				if ( $key ) {
					$valid[ $resource->ID . '|' . $key ] = true;
				}
			}
		}

		return $valid;
	}

	/**
	 * Get Catalog records.
	 *
	 * @param string $post_type Catalog post type.
	 *
	 * @return WP_Post[]
	 */
	private function get_catalog_posts( string $post_type ): array {
		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Get all Blocked Date records.
	 *
	 * @return WP_Post[]
	 */
	private function get_records(): array {
		return get_posts(
			array(
				'post_type'      => RulePostTypes::BLOCKED_DATE,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'meta_value',
				'meta_key'       => '_wbam_block_start_date',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Build Blocked Dates admin URL.
	 *
	 * @param array<string,mixed> $args Additional arguments.
	 */
	private function url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'wbam-rules',
					'tab'  => 'blocked',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Redirect with an error.
	 *
	 * @param string $error     Error code.
	 * @param int    $record_id Existing record ID.
	 */
	private function redirect_with_error( string $error, int $record_id = 0 ): void {
		$args = array( 'wbam_error' => $error );

		if ( $record_id ) {
			$args['rule_action'] = 'edit';
			$args['rule_id']     = $record_id;
		} else {
			$args['rule_action'] = 'new';
		}

		wp_safe_redirect( $this->url( $args ) );
		exit;
	}

	/**
	 * Capability guard.
	 */
	private function guard(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage WBAM Blocked Dates.', 'jmdl-web-booking-availability-manager' ) );
		}
	}

	/**
	 * Format assignment summary.
	 *
	 * @param int $record_id Blocked Date ID.
	 */
	private function format_scope_summary( int $record_id ): string {
		$parts = array();

		foreach (
			array(
				'_wbam_block_location_ids' => __( 'locations', 'jmdl-web-booking-availability-manager' ),
				'_wbam_block_item_ids'     => __( 'items', 'jmdl-web-booking-availability-manager' ),
				'_wbam_block_resource_ids' => __( 'resources', 'jmdl-web-booking-availability-manager' ),
			) as $key => $label
		) {
			$count = count( $this->get_id_list( $record_id, $key ) );

			if ( $count ) {
				$parts[] = $count . ' ' . $label;
			}
		}

		$options = count( $this->get_string_list( $record_id, '_wbam_block_resource_option_keys' ) );

		if ( $options ) {
			$parts[] = $options . ' ' . __( 'options', 'jmdl-web-booking-availability-manager' );
		}

		return $parts ? implode( ', ', $parts ) : __( 'Everything', 'jmdl-web-booking-availability-manager' );
	}

	/**
	 * Format date/time period.
	 *
	 * @param int $record_id Blocked Date ID.
	 */
	private function format_period( int $record_id ): string {
		$start = $this->meta_string( $record_id, '_wbam_block_start_date' );
		$end   = $this->meta_string( $record_id, '_wbam_block_end_date', $start );
		$mode  = $this->meta_string( $record_id, '_wbam_block_mode', 'full_day' );

		$date_text = $start === $end ? $start : $start . ' → ' . $end;

		if ( 'partial_day' !== $mode ) {
			return $date_text . ' · ' . __( 'Full day', 'jmdl-web-booking-availability-manager' );
		}

		$time_text = $this->meta_string( $record_id, '_wbam_block_start_time', '00:00' ) . '–' . $this->meta_string( $record_id, '_wbam_block_end_time', '23:59' );

		if ( $this->meta_bool( $record_id, '_wbam_block_end_next_day', false ) ) {
			$time_text .= '+1';
		}

		return $date_text . ' · ' . $time_text;
	}

	/**
	 * Reason labels.
	 *
	 * @return array<string,string>
	 */
	private function reason_options(): array {
		return array(
			'holiday'       => __( 'Holiday', 'jmdl-web-booking-availability-manager' ),
			'maintenance'   => __( 'Maintenance', 'jmdl-web-booking-availability-manager' ),
			'private_event' => __( 'Private event', 'jmdl-web-booking-availability-manager' ),
			'closure'       => __( 'General closure', 'jmdl-web-booking-availability-manager' ),
			'weather'       => __( 'Weather closure', 'jmdl-web-booking-availability-manager' ),
			'other'         => __( 'Other', 'jmdl-web-booking-availability-manager' ),
		);
	}

	/**
	 * Get one reason label.
	 *
	 * @param string $reason Stored reason.
	 */
	private function reason_label( string $reason ): string {
		$options = $this->reason_options();
		return isset( $options[ $reason ] ) ? $options[ $reason ] : $options['other'];
	}

	/**
	 * Sanitize YYYY-MM-DD.
	 *
	 * @param mixed $raw Raw date.
	 */
	private function sanitize_date( $raw ): string {
		$value = sanitize_text_field( wp_unslash( (string) $raw ) );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return '';
		}

		list( $year, $month, $day ) = array_map( 'absint', explode( '-', $value ) );

		return checkdate( $month, $day, $year ) ? $value : '';
	}

	/**
	 * Sanitize HH:MM.
	 *
	 * @param mixed $raw Raw time.
	 */
	private function sanitize_time( $raw ): string {
		$value = sanitize_text_field( wp_unslash( (string) $raw ) );

		if ( ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Get integer-list metadata.
	 *
	 * @param int    $record_id Record ID.
	 * @param string $key       Meta key.
	 *
	 * @return int[]
	 */
	private function get_id_list( int $record_id, string $key ): array {
		$value = $record_id ? get_post_meta( $record_id, $key, true ) : array();
		return is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ) : array();
	}

	/**
	 * Get string-list metadata.
	 *
	 * @param int    $record_id Record ID.
	 * @param string $key       Meta key.
	 *
	 * @return string[]
	 */
	private function get_string_list( int $record_id, string $key ): array {
		$value = $record_id ? get_post_meta( $record_id, $key, true ) : array();

		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $value ) ) ) );
	}

	/**
	 * Get string metadata.
	 *
	 * @param int    $record_id Record ID.
	 * @param string $key       Meta key.
	 * @param string $default   Fallback.
	 */
	private function meta_string( int $record_id, string $key, string $default = '' ): string {
		if ( ! $record_id || ! metadata_exists( 'post', $record_id, $key ) ) {
			return $default;
		}

		return (string) get_post_meta( $record_id, $key, true );
	}

	/**
	 * Get integer metadata.
	 *
	 * @param int    $record_id Record ID.
	 * @param string $key       Meta key.
	 * @param int    $default   Fallback.
	 */
	private function meta_int( int $record_id, string $key, int $default = 0 ): int {
		if ( ! $record_id || ! metadata_exists( 'post', $record_id, $key ) ) {
			return $default;
		}

		return absint( get_post_meta( $record_id, $key, true ) );
	}

	/**
	 * Get boolean metadata.
	 *
	 * @param int    $record_id Record ID.
	 * @param string $key       Meta key.
	 * @param bool   $default   Fallback.
	 */
	private function meta_bool( int $record_id, string $key, bool $default ): bool {
		if ( ! $record_id || ! metadata_exists( 'post', $record_id, $key ) ) {
			return $default;
		}

		return (bool) get_post_meta( $record_id, $key, true );
	}

	/**
	 * Metadata keys copied during duplication.
	 *
	 * @return string[]
	 */
	private function get_meta_keys(): array {
		return array(
			'_wbam_block_reason',
			'_wbam_block_mode',
			'_wbam_block_start_date',
			'_wbam_block_end_date',
			'_wbam_block_start_time',
			'_wbam_block_end_time',
			'_wbam_block_end_next_day',
			'_wbam_block_repeat_yearly',
			'_wbam_block_priority',
			'_wbam_block_allow_admin_override',
			'_wbam_block_location_ids',
			'_wbam_block_item_ids',
			'_wbam_block_resource_ids',
			'_wbam_block_resource_option_keys',
		);
	}

	/**
	 * Store a caught runtime error.
	 *
	 * @param \Throwable $exception Runtime exception or PHP Error.
	 * @param int        $record_id Blocked Date ID.
	 */
	private function store_runtime_error( \Throwable $exception, int $record_id ): void {
		$user_id = get_current_user_id();
		$details = array(
			'message' => sanitize_text_field( $exception->getMessage() ),
			'file'    => sanitize_file_name( basename( $exception->getFile() ) ),
			'line'    => absint( $exception->getLine() ),
			'post_id' => absint( $record_id ),
		);

		if ( $user_id ) {
			set_transient( 'wbam_blocked_date_error_' . $user_id, $details, 5 * MINUTE_IN_SECONDS );
		}

	}

	/**
	 * Get and clear the current administrator runtime error.
	 *
	 * @return array<string,mixed>
	 */
	private function pull_runtime_error(): array {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return array();
		}

		$key     = 'wbam_blocked_date_error_' . $user_id;
		$details = get_transient( $key );
		delete_transient( $key );

		return is_array( $details ) ? $details : array();
	}
}
