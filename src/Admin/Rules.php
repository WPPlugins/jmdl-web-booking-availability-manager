<?php

namespace WBAM\Admin;

use WBAM\Activator;
use WBAM\Catalog\PostTypes as CatalogPostTypes;
use WBAM\Rules\PostTypes as RulePostTypes;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Custom WBAM Rules administrator.
 */
final class Rules {

	/**
	 * Rules tabs.
	 *
	 * @var array<string,array<string,string>>
	 */
	private $tabs = array();

	/**
	 * Day labels in display order.
	 *
	 * @var array<string,string>
	 */
	private $days = array();

	/** @var BlockedDates|null */
	private $blocked_dates = null;

	/** @var PricingRules|null */
	private $pricing_rules = null;

	/**
	 * Set up labels.
	 */
	public function __construct( BlockedDates $blocked_dates = null, PricingRules $pricing_rules = null ) {
		$this->blocked_dates = $blocked_dates;
		$this->pricing_rules = $pricing_rules;
		$this->tabs = array(
			'availability' => array(
				'label'       => __( 'Availability', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'Special schedule/date/time overrides for the normal Catalog availability.', 'jmdl-web-booking-availability-manager' ),
			),
			'blocked' => array(
				'label'       => __( 'Blocked Dates', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'Whole-day or partial-day closures that override normal availability.', 'jmdl-web-booking-availability-manager' ),
			),
			'pricing' => array(
				'label'       => __( 'Price Discounts', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'General percentage or fixed discounts for matching bookings.', 'jmdl-web-booking-availability-manager' ),
			),
		);

		$this->days = array(
			'monday'    => __( 'Monday', 'jmdl-web-booking-availability-manager' ),
			'tuesday'   => __( 'Tuesday', 'jmdl-web-booking-availability-manager' ),
			'wednesday' => __( 'Wednesday', 'jmdl-web-booking-availability-manager' ),
			'thursday'  => __( 'Thursday', 'jmdl-web-booking-availability-manager' ),
			'friday'    => __( 'Friday', 'jmdl-web-booking-availability-manager' ),
			'saturday'  => __( 'Saturday', 'jmdl-web-booking-availability-manager' ),
			'sunday'    => __( 'Sunday', 'jmdl-web-booking-availability-manager' ),
		);
	}

	/**
	 * Register administrator hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_wbam_save_availability_rule', array( $this, 'handle_save' ) );
		add_action( 'admin_post_wbam_delete_availability_rule', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_wbam_duplicate_availability_rule', array( $this, 'handle_duplicate' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Load Rules JavaScript on the custom screen.
	 *
	 * @param string $hook_suffix Current hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		unset( $hook_suffix );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 'wbam-rules' !== $page ) {
			return;
		}

		$script_path    = WBAM_PATH . 'assets/admin/js/availability-rules.js';
		$script_version = file_exists( $script_path ) ? (string) filemtime( $script_path ) : WBAM_VERSION;

		wp_enqueue_script(
			'wbam-availability-rules',
			WBAM_URL . 'assets/admin/js/availability-rules.js',
			array(),
			$script_version,
			true
		);
	}

	/**
	 * Render the Rules screen.
	 */
	public function render_page(): void {
		$this->guard();

		$tab    = $this->get_active_tab();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$action = isset( $_GET['rule_action'] ) ? sanitize_key( wp_unslash( $_GET['rule_action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$id     = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;

		if ( ! in_array( $action, array( 'new', 'edit' ), true ) ) {
			$action = '';
		}
		?>
		<div class="wrap wbam-wrap wbam-rules-wrap">
			<header class="wbam-page-header wbam-jmdl-header">
				<div class="wbam-jmdl-header__brand">
					<h1 class="wbam-brand-title">
						<img class="wbam-brand-title__logo" src="<?php echo esc_url( WBAM_URL . 'assets/admin/images/jmdl-plugins-title-logo.png' ); ?>" alt="<?php esc_attr_e( 'JMDL Plugins', 'jmdl-web-booking-availability-manager' ); ?>">
						<span class="wbam-brand-title__product"><?php esc_html_e( 'Web Booking & Availability Manager', 'jmdl-web-booking-availability-manager' ); ?></span>
						<span class="wbam-version"><?php echo esc_html( 'v' . WBAM_VERSION ); ?></span>
					</h1>
					<p><?php esc_html_e( 'Booking, availability, add-ons, and customer scheduling for WordPress.', 'jmdl-web-booking-availability-manager' ); ?></p>
					<div class="wbam-header-meta-row">
						<strong class="wbam-header-badge"><?php esc_html_e( 'Rules', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<span class="wbam-header-page-description"><?php esc_html_e( 'Availability & pricing rules', 'jmdl-web-booking-availability-manager' ); ?></span>
					</div>
				</div>
			</header>

			<div class="wbam-breadcrumb">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-dashboard' ) ); ?>"><?php esc_html_e( 'WBAM', 'jmdl-web-booking-availability-manager' ); ?></a>
				<span>/</span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-rules' ) ); ?>"><?php esc_html_e( 'Rules', 'jmdl-web-booking-availability-manager' ); ?></a>
				<span>/</span>
				<strong><?php echo esc_html( $this->tabs[ $tab ]['label'] ); ?></strong>
			</div>

			<div class="notice notice-warning inline wbam-inline-notice">
				<p>
					<strong><?php esc_html_e( 'Rules override the normal Catalog defaults when they match.', 'jmdl-web-booking-availability-manager' ); ?></strong>
					<?php esc_html_e( 'Use Catalog for normal weekly availability and the normal Bookable Item price. Availability Rules control schedule/date/time. Price Discounts reduce the normal Bookable Item base price when they match.', 'jmdl-web-booking-availability-manager' ); ?>
				</p>
			</div>

			<nav class="nav-tab-wrapper wbam-settings-tabs wbam-rules-tabs" aria-label="<?php esc_attr_e( 'Rule sections', 'jmdl-web-booking-availability-manager' ); ?>">
				<?php foreach ( $this->tabs as $tab_key => $definition ) : ?>
					<a href="<?php echo esc_url( $this->rules_url( $tab_key ) ); ?>" class="nav-tab <?php echo $tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $definition['label'] ); ?>
						<?php if ( 'availability' === $tab_key ) : ?>
							<span class="wbam-tab-count"><?php echo esc_html( (string) $this->count_rules() ); ?></span>
						<?php elseif ( 'blocked' === $tab_key && $this->blocked_dates ) : ?>
							<span class="wbam-tab-count"><?php echo esc_html( (string) $this->blocked_dates->count_records() ); ?></span>
						<?php elseif ( 'pricing' === $tab_key && $this->pricing_rules ) : ?>
							<span class="wbam-tab-count"><?php echo esc_html( (string) $this->pricing_rules->count_records() ); ?></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( 'blocked' === $tab && $this->blocked_dates ) {
				$this->blocked_dates->render_notice();
			} elseif ( 'pricing' === $tab && $this->pricing_rules ) {
				$this->pricing_rules->render_notice();
			} else {
				$this->render_notice();
			}
			?>

			<section class="wbam-settings-panel">
				<?php
				if ( 'blocked' === $tab && $this->blocked_dates ) {
					$this->blocked_dates->render_content( $action, $id );
				} elseif ( 'pricing' === $tab && $this->pricing_rules ) {
					$this->pricing_rules->render_content( $action, $id );
				} elseif ( 'new' === $action || 'edit' === $action ) {
					$this->render_form( $id );
				} else {
					$this->render_list();
				}
				?>
			</section>

			<footer class="wbam-admin-footer">
				<p><strong><?php esc_html_e( 'JMDL Web Booking & Availability Manager (WBAM)', 'jmdl-web-booking-availability-manager' ); ?></strong></p>
				<p><?php echo esc_html( 'Version ' . WBAM_VERSION ); ?></p>
			<p><?php esc_html_e( 'Developed by Jmarck Lascano', 'jmdl-web-booking-availability-manager' ); ?></p>
				
			</footer>
		</div>
		<?php
	}

	/**
	 * Save an availability rule.
	 */
	public function handle_save(): void {
		$this->guard();
		check_admin_referer( 'wbam_save_availability_rule', 'wbam_nonce' );

		$rule_id = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;
		$title   = isset( $_POST['rule_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_name'] ) ) : '';
		$content = isset( $_POST['rule_description'] ) ? wp_kses_post( wp_unslash( $_POST['rule_description'] ) ) : '';
		$status  = isset( $_POST['rule_status'] ) ? sanitize_key( wp_unslash( $_POST['rule_status'] ) ) : 'publish';
		$status  = in_array( $status, array( 'publish', 'draft' ), true ) ? $status : 'publish';

		if ( '' === $title ) {
			$this->redirect_with_error( 'missing_name', $rule_id );
		}

		if ( $rule_id && get_post_type( $rule_id ) !== RulePostTypes::AVAILABILITY_RULE ) {
			$this->redirect_with_error( 'invalid_rule' );
		}

		try {
			$post_data = array(
				'post_type'    => RulePostTypes::AVAILABILITY_RULE,
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => $status,
			);

			if ( $rule_id ) {
				$post_data['ID'] = $rule_id;
				$result          = wp_update_post( wp_slash( $post_data ), true );
			} else {
				$result = wp_insert_post( wp_slash( $post_data ), true );
			}

			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( $result->get_error_message() );
			}

			$rule_id = absint( $result );
			$this->save_rule_meta( $rule_id );
		} catch ( \Throwable $exception ) {
			$this->store_runtime_error( $exception, $rule_id );
			$this->redirect_with_error( 'runtime_save_error', $rule_id );
		}

		wp_safe_redirect(
			$this->rules_url(
				'availability',
				array( 'wbam_notice' => 'saved' )
			)
		);
		exit;
	}

	/**
	 * Delete one rule.
	 */
	public function handle_delete(): void {
		$this->guard();

		$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;

		if ( ! $rule_id || get_post_type( $rule_id ) !== RulePostTypes::AVAILABILITY_RULE ) {
			$this->redirect_with_error( 'invalid_rule' );
		}

		check_admin_referer( 'wbam_delete_availability_rule_' . $rule_id );

		if ( ! wp_delete_post( $rule_id, true ) ) {
			$this->redirect_with_error( 'delete_failed' );
		}

		wp_safe_redirect(
			$this->rules_url(
				'availability',
				array( 'wbam_notice' => 'deleted' )
			)
		);
		exit;
	}

	/**
	 * Duplicate one rule.
	 */
	public function handle_duplicate(): void {
		$this->guard();

		$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;

		if ( ! $rule_id || get_post_type( $rule_id ) !== RulePostTypes::AVAILABILITY_RULE ) {
			$this->redirect_with_error( 'invalid_rule' );
		}

		check_admin_referer( 'wbam_duplicate_availability_rule_' . $rule_id );

		$source = get_post( $rule_id );

		if ( ! $source ) {
			$this->redirect_with_error( 'invalid_rule' );
		}

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => RulePostTypes::AVAILABILITY_RULE,
					'post_title'   => sprintf(
						/* translators: %s: source rule name. */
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
			update_post_meta( $new_id, $meta_key, get_post_meta( $rule_id, $meta_key, true ) );
		}

		wp_safe_redirect(
			$this->rules_url(
				'availability',
				array(
					'rule_action' => 'edit',
					'rule_id'     => absint( $new_id ),
					'wbam_notice' => 'duplicated',
				)
			)
		);
		exit;
	}

	/**
	 * Render the availability-rule list.
	 */
	private function render_list(): void {
		$rules = $this->get_rules();
		?>
		<div class="wbam-section-heading">
			<div>
				<h2><?php esc_html_e( 'Availability Rules', 'jmdl-web-booking-availability-manager' ); ?></h2>
				<p><?php esc_html_e( 'Create simple date and time availability rules for one Bookable Item.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( $this->rules_url( 'availability', array( 'rule_action' => 'new' ) ) ); ?>">
				<?php esc_html_e( 'Add Availability Rule', 'jmdl-web-booking-availability-manager' ); ?>
			</a>
		</div>

		<div class="wbam-table-scroll">
			<table class="widefat striped wbam-catalog-table wbam-rules-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Rule', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Effect', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Applies To', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Effective Dates', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th class="wbam-actions-column"><?php esc_html_e( 'Actions', 'jmdl-web-booking-availability-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $rules ) : ?>
						<tr>
							<td colspan="6" class="wbam-empty-row">
								<?php esc_html_e( 'No availability rules have been created yet.', 'jmdl-web-booking-availability-manager' ); ?>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rules as $rule ) : ?>
							<?php $this->render_rule_row( $rule ); ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render one rule row.
	 *
	 * @param WP_Post $rule Rule post.
	 */
	private function render_rule_row( WP_Post $rule ): void {
		$edit_url = $this->rules_url(
			'availability',
			array(
				'rule_action' => 'edit',
				'rule_id'     => $rule->ID,
			)
		);
		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'wbam_delete_availability_rule',
					'rule_id' => $rule->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'wbam_delete_availability_rule_' . $rule->ID
		);
		$duplicate_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'wbam_duplicate_availability_rule',
					'rule_id' => $rule->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'wbam_duplicate_availability_rule_' . $rule->ID
		);
		$effect = (string) get_post_meta( $rule->ID, '_wbam_rule_effect', true );
		?>
		<tr>
			<td>
				<strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $rule->post_title ); ?></a></strong>
				<?php if ( $rule->post_content ) : ?>
					<div class="wbam-row-description"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $rule->post_content ), 16 ) ); ?></div>
				<?php endif; ?>
			</td>
			<td>
				<span class="wbam-rule-effect wbam-rule-effect--<?php echo esc_attr( $effect ?: 'available' ); ?>">
					<?php echo 'unavailable' === $effect ? esc_html__( 'Unavailable', 'jmdl-web-booking-availability-manager' ) : esc_html__( 'Available', 'jmdl-web-booking-availability-manager' ); ?>
				</span>
			</td>
			<td><?php echo esc_html( $this->format_scope_summary( $rule->ID ) ); ?></td>
			<td><?php echo esc_html( $this->format_effective_dates( $rule->ID ) ); ?></td>
			<td>
				<span class="wbam-status-badge wbam-status-<?php echo esc_attr( $rule->post_status ); ?>">
					<?php echo 'publish' === $rule->post_status ? esc_html__( 'Active', 'jmdl-web-booking-availability-manager' ) : esc_html__( 'Inactive', 'jmdl-web-booking-availability-manager' ); ?>
				</span>
			</td>
			<td class="wbam-row-actions">
				<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'jmdl-web-booking-availability-manager' ); ?></a>
				<a href="<?php echo esc_url( $duplicate_url ); ?>"><?php esc_html_e( 'Duplicate', 'jmdl-web-booking-availability-manager' ); ?></a>
				<a class="button-link-delete wbam-delete-link" href="<?php echo esc_url( $delete_url ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Delete this availability rule permanently?', 'jmdl-web-booking-availability-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'jmdl-web-booking-availability-manager' ); ?></a>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render the rule form.
	 *
	 * @param int $rule_id Existing rule ID.
	 */
	private function render_form( int $rule_id ): void {
		$rule = null;

		if ( $rule_id ) {
			$rule = get_post( $rule_id );

			if ( ! $rule || RulePostTypes::AVAILABILITY_RULE !== $rule->post_type ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The selected availability rule could not be found.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
				return;
			}
		}

		$is_new   = ! $rule;
		$schedule = $this->get_schedule( $rule_id );
		$effective_ranges = $rule_id ? get_post_meta( $rule_id, '_wbam_effective_ranges', true ) : array();
		if ( ! is_array( $effective_ranges ) || ! $effective_ranges ) {
			$legacy_start = $this->meta_string( $rule_id, '_wbam_effective_start' );
			$legacy_end   = $this->meta_string( $rule_id, '_wbam_effective_end' );
			if ( $legacy_start || $legacy_end ) {
				$legacy_whole = $rule_id ? $this->meta_bool( $rule_id, '_wbam_effective_whole_day', true ) : true;
				$effective_ranges = array( array(
					'start' => $legacy_start,
					'end' => $legacy_end,
					'mode' => $legacy_whole ? 'whole_day' : 'hours',
					'start_time' => $this->meta_string( $rule_id, '_wbam_effective_start_time', '08:00' ),
					'end_time' => $this->meta_string( $rule_id, '_wbam_effective_end_time', '17:00' ),
				) );
			}
		}
		if ( ! $effective_ranges ) {
			$effective_ranges = array( array( 'start' => '', 'end' => '', 'mode' => 'whole_day', 'start_time' => '08:00', 'end_time' => '17:00' ) );
		}

		$selected_location_ids = $this->get_id_list( $rule_id, '_wbam_location_ids' );
		$selected_item_ids     = $this->get_id_list( $rule_id, '_wbam_item_ids' );
		$assignment_location   = $selected_location_ids ? absint( reset( $selected_location_ids ) ) : 0;
		$assignment_locations  = $this->get_catalog_posts( CatalogPostTypes::LOCATION );
		$assignment_items      = $this->get_catalog_posts( CatalogPostTypes::ITEM );
		?>
		<div class="wbam-section-heading">
			<div>
				<h2>
					<?php
					echo esc_html(
						$is_new
							? __( 'Add Availability Rule', 'jmdl-web-booking-availability-manager' )
							: sprintf(
								/* translators: %s: rule name. */
								__( 'Edit: %s', 'jmdl-web-booking-availability-manager' ),
								$rule->post_title
							)
					);
					?>
				</h2>
				<p><?php esc_html_e( 'Configure when matching locations, Bookable Items, resources, and resource options may be booked.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>
			<a class="button" href="<?php echo esc_url( $this->rules_url( 'availability' ) ); ?>">
				<?php esc_html_e( 'Back to list', 'jmdl-web-booking-availability-manager' ); ?>
			</a>
		</div>

		<form class="wbam-catalog-form wbam-rule-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wbam_save_availability_rule">
			<input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) $rule_id ); ?>">
			<?php wp_nonce_field( 'wbam_save_availability_rule', 'wbam_nonce' ); ?>

			<div class="wbam-form-card">
				<h3><?php esc_html_e( 'General', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<table class="form-table wbam-form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="rule_name"><?php esc_html_e( 'Rule name', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td><input class="regular-text" type="text" id="rule_name" name="rule_name" required value="<?php echo esc_attr( $rule ? $rule->post_title : '' ); ?>" placeholder="<?php esc_attr_e( 'Sports Deck regular hours', 'jmdl-web-booking-availability-manager' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="rule_description"><?php esc_html_e( 'Description', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td><textarea class="large-text" rows="4" id="rule_description" name="rule_description"><?php echo esc_textarea( $rule ? $rule->post_content : '' ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="rule_status"><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<?php $status = $rule ? $rule->post_status : 'publish'; ?>
								<select id="rule_status" name="rule_status">
									<option value="publish" <?php selected( $status, 'publish' ); ?>><?php esc_html_e( 'Active', 'jmdl-web-booking-availability-manager' ); ?></option>
									<option value="draft" <?php selected( $status, 'draft' ); ?>><?php esc_html_e( 'Inactive', 'jmdl-web-booking-availability-manager' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="_wbam_rule_effect"><?php esc_html_e( 'Rule effect', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<?php $effect = $this->meta_string( $rule_id, '_wbam_rule_effect', 'available' ); ?>
								<select id="_wbam_rule_effect" name="_wbam_rule_effect">
									<option value="available" <?php selected( $effect, 'available' ); ?>><?php esc_html_e( 'Available during the configured schedule', 'jmdl-web-booking-availability-manager' ); ?></option>
									<option value="unavailable" <?php selected( $effect, 'unavailable' ); ?>><?php esc_html_e( 'Unavailable during the configured schedule', 'jmdl-web-booking-availability-manager' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Use Available for normal operating hours. Use Unavailable for recurring closures such as weekly maintenance.', 'jmdl-web-booking-availability-manager' ); ?></p>
							</td>
						</tr>
						<tr data-wbam-rule-reason-row <?php echo 'unavailable' === $effect ? '' : 'hidden'; ?>>
							<th scope="row"><label for="_wbam_rule_reason"><?php esc_html_e( 'Reason', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td><select id="_wbam_rule_reason" name="_wbam_rule_reason">
								<?php $rule_reason = $this->meta_string( $rule_id, '_wbam_rule_reason', 'maintenance' ); ?>
								<option value="maintenance" <?php selected( $rule_reason, 'maintenance' ); ?>><?php esc_html_e( 'Maintenance', 'jmdl-web-booking-availability-manager' ); ?></option>
								<option value="holiday" <?php selected( $rule_reason, 'holiday' ); ?>><?php esc_html_e( 'Holiday', 'jmdl-web-booking-availability-manager' ); ?></option>
								<option value="private_event" <?php selected( $rule_reason, 'private_event' ); ?>><?php esc_html_e( 'Private event', 'jmdl-web-booking-availability-manager' ); ?></option>
								<option value="closure" <?php selected( $rule_reason, 'closure' ); ?>><?php esc_html_e( 'General closure', 'jmdl-web-booking-availability-manager' ); ?></option>
								<option value="weather" <?php selected( $rule_reason, 'weather' ); ?>><?php esc_html_e( 'Weather closure', 'jmdl-web-booking-availability-manager' ); ?></option>
								<option value="other" <?php selected( $rule_reason, 'other' ); ?>><?php esc_html_e( 'Other', 'jmdl-web-booking-availability-manager' ); ?></option>
							</select><p class="description"><?php esc_html_e( 'Used on the frontend calendar when this rule makes time unavailable.', 'jmdl-web-booking-availability-manager' ); ?></p></td>
						</tr>
						<input type="hidden" name="_wbam_rule_priority" value="10">
						<tr>
							<th scope="row"><?php esc_html_e( 'Effective date range', 'jmdl-web-booking-availability-manager' ); ?></th>
							<td>
								<?php
								$first_effective_range = $effective_ranges ? $effective_ranges[0] : array();
								$range_start = isset( $first_effective_range['start'] ) ? (string) $first_effective_range['start'] : $this->meta_string( $rule_id, '_wbam_effective_start', '' );
								$range_end = isset( $first_effective_range['end'] ) ? (string) $first_effective_range['end'] : $this->meta_string( $rule_id, '_wbam_effective_end', '' );
								?>
								<?php
								$range_mode = isset( $first_effective_range['mode'] ) ? (string) $first_effective_range['mode'] : ( $this->meta_bool( $rule_id, '_wbam_effective_whole_day', true ) ? 'whole_day' : 'set_hours' );
								$range_start_time = isset( $first_effective_range['start_time'] ) ? (string) $first_effective_range['start_time'] : $this->meta_string( $rule_id, '_wbam_effective_start_time', '08:00' );
								$range_end_time = isset( $first_effective_range['end_time'] ) ? (string) $first_effective_range['end_time'] : $this->meta_string( $rule_id, '_wbam_effective_end_time', '17:00' );
								?>
								<div class="wbam-core-availability-range">
									<label><span><?php esc_html_e( 'Start date', 'jmdl-web-booking-availability-manager' ); ?></span><input type="date" name="_wbam_effective_start" value="<?php echo esc_attr( $range_start ); ?>" required></label>
									<label><span><?php esc_html_e( 'End date', 'jmdl-web-booking-availability-manager' ); ?></span><input type="date" name="_wbam_effective_end" value="<?php echo esc_attr( $range_end ); ?>" required></label>
									<label><span><?php esc_html_e( 'Time', 'jmdl-web-booking-availability-manager' ); ?></span><select name="_wbam_effective_mode" data-wbam-core-availability-mode><option value="whole_day" <?php selected( $range_mode, 'whole_day' ); ?>><?php esc_html_e( 'All day', 'jmdl-web-booking-availability-manager' ); ?></option><option value="set_hours" <?php selected( in_array( $range_mode, array( 'set_hours', 'hours' ), true ) ); ?>><?php esc_html_e( 'Set hours', 'jmdl-web-booking-availability-manager' ); ?></option></select></label>
									<div class="wbam-core-availability-hours" data-wbam-core-availability-hours <?php echo in_array( $range_mode, array( 'set_hours', 'hours' ), true ) ? '' : 'hidden'; ?>>
										<label><span><?php esc_html_e( 'Start hour', 'jmdl-web-booking-availability-manager' ); ?></span><select name="_wbam_effective_start_time"><?php for ( $h = 0; $h < 24; $h++ ) : $hv = sprintf( '%02d:00', $h ); ?><option value="<?php echo esc_attr( $hv ); ?>" <?php selected( $range_start_time, $hv ); ?>><?php echo esc_html( sprintf( '%02d', $h ) ); ?></option><?php endfor; ?></select></label>
										<label><span><?php esc_html_e( 'End hour', 'jmdl-web-booking-availability-manager' ); ?></span><select name="_wbam_effective_end_time"><?php for ( $h = 0; $h < 24; $h++ ) : $hv = sprintf( '%02d:00', $h ); ?><option value="<?php echo esc_attr( $hv ); ?>" <?php selected( $range_end_time, $hv ); ?>><?php echo esc_html( sprintf( '%02d', $h ) ); ?></option><?php endfor; ?></select></label>
									</div>
								</div>
								<p class="description"><?php esc_html_e( 'Core supports one date and time range per Availability Rule. Create another rule for another range.', 'jmdl-web-booking-availability-manager' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>


			<div class="wbam-form-card wbam-rule-assignment-card">
				<h3><?php esc_html_e( 'Assignment', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<p><?php esc_html_e( 'Choose one Court / Location, then choose one Bookable Item from that location.', 'jmdl-web-booking-availability-manager' ); ?></p>
				<div class="wbam-rule-location-assignment" data-wbam-rule-location-assignment>
					<label class="wbam-rule-location-field">
						<span><?php esc_html_e( 'Court / Location', 'jmdl-web-booking-availability-manager' ); ?></span>
						<select name="_wbam_assignment_location_id" data-wbam-rule-location-select required>
							<option value="0"><?php esc_html_e( 'Select Court / Location', 'jmdl-web-booking-availability-manager' ); ?></option>
							<?php foreach ( $assignment_locations as $location ) : ?>
								<option value="<?php echo esc_attr( (string) $location->ID ); ?>" <?php selected( $assignment_location, $location->ID ); ?>><?php echo esc_html( $location->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="wbam-rule-item-field">
						<span><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></span>
						<select name="_wbam_assignment_item_id" data-wbam-rule-item-select required>
							<option value="0"><?php esc_html_e( 'Select Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></option>
							<?php foreach ( $assignment_items as $item ) : $item_location_id = absint( get_post_meta( $item->ID, '_wbam_location_id', true ) ); ?>
								<option value="<?php echo esc_attr( (string) $item->ID ); ?>" data-location-id="<?php echo esc_attr( (string) $item_location_id ); ?>" <?php selected( in_array( $item->ID, $selected_item_ids, true ) ); ?>><?php echo esc_html( $item->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>
			</div>
			<div class="notice notice-info inline wbam-inline-notice">
				<p>
					<strong><?php esc_html_e( 'Availability Engine:', 'jmdl-web-booking-availability-manager' ); ?></strong>
					<?php esc_html_e( 'This rule is used by the Core availability engine for matching booking dates and times.', 'jmdl-web-booking-availability-manager' ); ?>
				</p>
			</div>

			<div class="wbam-form-actions">
				<?php
				submit_button(
					$is_new
						? __( 'Create Availability Rule', 'jmdl-web-booking-availability-manager' )
						: __( 'Save Availability Rule', 'jmdl-web-booking-availability-manager' ),
					'primary',
					'submit',
					false
				);
				?>
				<a class="button button-secondary" href="<?php echo esc_url( $this->rules_url( 'availability' ) ); ?>"><?php esc_html_e( 'Cancel', 'jmdl-web-booking-availability-manager' ); ?></a>
			</div>
		</form>

		<?php
	}

	/**
	 * Save rule metadata.
	 *
	 * @param int $rule_id Rule ID.
	 */
	private function save_rule_meta( int $rule_id ): void {
		check_admin_referer( 'wbam_save_availability_rule', 'wbam_nonce' );
		$effect = isset( $_POST['_wbam_rule_effect'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_rule_effect'] ) ) : 'available';
		$effect = in_array( $effect, array( 'available', 'unavailable' ), true ) ? $effect : 'available';

		$priority = min( 9999, absint( isset( $_POST['_wbam_rule_priority'] ) ? $_POST['_wbam_rule_priority'] : 10 ) );
		$start = $this->sanitize_date( isset( $_POST['_wbam_effective_start'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_effective_start'] ) ) : '' );
		$end = $this->sanitize_date( isset( $_POST['_wbam_effective_end'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_effective_end'] ) ) : '' );
		if ( $start && ! $end ) { $end = $start; }
		if ( $end && ! $start ) { $start = $end; }
		if ( $start && $end && $end < $start ) { $end = $start; }
		$range_mode = isset( $_POST['_wbam_effective_mode'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_effective_mode'] ) ) : 'whole_day';
		$range_mode = in_array( $range_mode, array( 'hours', 'set_hours' ), true ) ? 'hours' : 'whole_day';
		$range_start_time = isset( $_POST['_wbam_effective_start_time'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_effective_start_time'] ) ) : '08:00';
		$range_end_time = isset( $_POST['_wbam_effective_end_time'] ) ? sanitize_text_field( wp_unslash( $_POST['_wbam_effective_end_time'] ) ) : '17:00';
		if ( ! preg_match( '/^(?:[01]\d|2[0-3]):00$/', $range_start_time ) ) { $range_start_time = '08:00'; }
		if ( ! preg_match( '/^(?:[01]\d|2[0-3]):00$/', $range_end_time ) ) { $range_end_time = '17:00'; }
		if ( 'whole_day' === $range_mode ) { $range_start_time = '00:00'; $range_end_time = '23:00'; }
		$effective_ranges = $start ? array( array( 'start' => $start, 'end' => $end, 'mode' => $range_mode, 'start_time' => $range_start_time, 'end_time' => $range_end_time ) ) : array();

		$locations = array();
		$items = array();
		$location_id = isset( $_POST['_wbam_assignment_location_id'] ) ? absint( $_POST['_wbam_assignment_location_id'] ) : 0;
		$item_id = isset( $_POST['_wbam_assignment_item_id'] ) ? absint( $_POST['_wbam_assignment_item_id'] ) : 0;
		if ( $location_id && CatalogPostTypes::LOCATION === get_post_type( $location_id ) ) {
			$locations = array( $location_id );
			if ( $item_id && CatalogPostTypes::ITEM === get_post_type( $item_id ) && $location_id === absint( get_post_meta( $item_id, '_wbam_location_id', true ) ) ) {
				$items = array( $item_id );
			}
		}
		$resources = array();
		$resource_options = array();
		// Core rules use only the effective date/time range; no weekly schedule is configured.
		$schedule = array();

		update_post_meta( $rule_id, '_wbam_rule_effect', $effect );
		$reason = isset( $_POST['_wbam_rule_reason'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_rule_reason'] ) ) : 'maintenance';
		$reason = in_array( $reason, array( 'maintenance','holiday','private_event','closure','weather','other' ), true ) ? $reason : 'other';
		if ( 'unavailable' === $effect ) { update_post_meta( $rule_id, '_wbam_rule_reason', $reason ); } else { delete_post_meta( $rule_id, '_wbam_rule_reason' ); }
		update_post_meta( $rule_id, '_wbam_rule_priority', $priority );
		update_post_meta( $rule_id, '_wbam_effective_ranges', $effective_ranges );
		// Keep legacy single-range meta synchronized with the first row for backward compatibility.
		$first_range = $effective_ranges ? $effective_ranges[0] : array( 'start' => '', 'end' => '', 'mode' => 'whole_day', 'start_time' => '08:00', 'end_time' => '17:00' );
		update_post_meta( $rule_id, '_wbam_effective_start', $first_range['start'] );
		update_post_meta( $rule_id, '_wbam_effective_end', $first_range['end'] );
		update_post_meta( $rule_id, '_wbam_effective_whole_day', 'whole_day' === $first_range['mode'] );
		update_post_meta( $rule_id, '_wbam_effective_start_time', $first_range['start_time'] );
		update_post_meta( $rule_id, '_wbam_effective_end_time', $first_range['end_time'] );
		update_post_meta( $rule_id, '_wbam_location_ids', $locations );
		update_post_meta( $rule_id, '_wbam_item_ids', $items );
		update_post_meta( $rule_id, '_wbam_resource_ids', $resources );
		update_post_meta( $rule_id, '_wbam_resource_option_keys', $resource_options );
		update_post_meta( $rule_id, '_wbam_weekly_schedule', $schedule );
	}

	/**
	 * Render a Catalog checklist.
	 *
	 * @param string $name          Field name.
	 * @param string $post_type     Catalog post type.
	 * @param int[]  $selected_ids  Selected IDs.
	 * @param string $empty_message Message when there are no records.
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
				$details = array();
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
	 * Render all selectable options from divisible resources.
	 *
	 * @param string[] $selected Selected composite keys.
	 */
	private function render_resource_option_checklist( array $selected ): void {
		$resources = $this->get_catalog_posts( CatalogPostTypes::RESOURCE );
		$rendered  = 0;
		?>
		<div class="wbam-resource-option-groups">
			<?php foreach ( $resources as $resource ) : ?>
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
						$option_key  = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';
						$option_name = isset( $option['name'] ) ? sanitize_text_field( (string) $option['name'] ) : $option_key;

						if ( '' === $option_key ) {
							continue;
						}

						$composite = $resource->ID . '|' . $option_key;
						?>
						<label><input type="checkbox" name="_wbam_resource_option_keys[]" value="<?php echo esc_attr( $composite ); ?>" <?php checked( in_array( $composite, $selected, true ) ); ?>> <?php echo esc_html( $option_name ); ?></label>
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
	 * @param mixed  $raw_ids   Submitted values.
	 * @param string $post_type Expected type.
	 *
	 * @return int[]
	 */
	private function sanitize_catalog_ids( $raw_ids, string $post_type ): array {
		$raw_ids = is_array( $raw_ids ) ? wp_unslash( $raw_ids ) : array();
		$ids     = array();

		foreach ( $raw_ids as $raw_id ) {
			$id = absint( $raw_id );

			if ( $id && get_post_type( $id ) === $post_type ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Sanitize selected resource option composite keys.
	 *
	 * @param mixed $raw_keys Submitted keys.
	 *
	 * @return string[]
	 */
	private function sanitize_resource_option_keys( $raw_keys ): array {
		$raw_keys = is_array( $raw_keys ) ? wp_unslash( $raw_keys ) : array();
		$valid    = $this->get_valid_resource_option_keys();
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
	 * Build a valid composite-key lookup.
	 *
	 * @return array<string,bool>
	 */
	private function get_valid_resource_option_keys(): array {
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
	 * Sanitize the weekly schedule.
	 *
	 * @param mixed $raw_schedule Submitted schedule.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function sanitize_schedule( $raw_schedule ): array {
		$raw_schedule = is_array( $raw_schedule ) ? wp_unslash( $raw_schedule ) : array();
		$schedule     = array();

		foreach ( $this->days as $day_key => $label ) {
			unset( $label );

			$row      = isset( $raw_schedule[ $day_key ] ) && is_array( $raw_schedule[ $day_key ] ) ? $raw_schedule[ $day_key ] : array();
			$enabled  = ! empty( $row['enabled'] );
			$start    = $this->sanitize_time( isset( $row['start'] ) ? $row['start'] : '08:00', '08:00' );
			$end      = $this->sanitize_time( isset( $row['end'] ) ? $row['end'] : '17:00', '17:00' );
			$next_day = ! empty( $row['next_day'] );

			$schedule[] = array(
				'day'      => $day_key,
				'enabled'  => $enabled,
				'start'    => $start,
				'end'      => $end,
				'next_day' => $next_day,
			);
		}

		return $schedule;
	}

	/**
	 * Get schedule indexed by day.
	 *
	 * @param int $rule_id Rule ID.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function get_schedule( int $rule_id ): array {
		$stored = $rule_id ? get_post_meta( $rule_id, '_wbam_weekly_schedule', true ) : array();
		$map    = array();

		if ( is_array( $stored ) ) {
			foreach ( $stored as $row ) {
				if ( is_array( $row ) && ! empty( $row['day'] ) && isset( $this->days[ $row['day'] ] ) ) {
					$map[ $row['day'] ] = array(
						'enabled'  => ! empty( $row['enabled'] ),
						'start'    => $this->sanitize_time( isset( $row['start'] ) ? $row['start'] : '08:00', '08:00' ),
						'end'      => $this->sanitize_time( isset( $row['end'] ) ? $row['end'] : '17:00', '17:00' ),
						'next_day' => ! empty( $row['next_day'] ),
					);
				}
			}
		}

		foreach ( $this->days as $day_key => $label ) {
			unset( $label );

			if ( ! isset( $map[ $day_key ] ) ) {
				$map[ $day_key ] = array(
					'enabled'  => false,
					'start'    => '08:00',
					'end'      => '17:00',
					'next_day' => false,
				);
			}
		}

		return $map;
	}

	/**
	 * Sanitize a date.
	 *
	 * @param mixed $value Submitted date.
	 */
	private function sanitize_date( $value ): string {
		$value = sanitize_text_field( wp_unslash( (string) $value ) );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return '';
		}

		$parts = array_map( 'intval', explode( '-', $value ) );

		return checkdate( $parts[1], $parts[2], $parts[0] ) ? $value : '';
	}

	/**
	 * Sanitize a 24-hour time.
	 *
	 * @param mixed  $value    Submitted value.
	 * @param string $fallback Fallback value.
	 */
	private function sanitize_time( $value, string $fallback ): string {
		$value = sanitize_text_field( (string) $value );

		if ( ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value ) ) {
			return $fallback;
		}

		return $value;
	}

	/**
	 * Get Catalog posts.
	 *
	 * @param string $post_type Catalog type.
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
	 * Get all rules.
	 *
	 * @return WP_Post[]
	 */
	private function get_rules(): array {
		return get_posts(
			array(
				'post_type'      => RulePostTypes::AVAILABILITY_RULE,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'meta_key'       => '_wbam_rule_priority',
				'orderby'        => array(
					'meta_value_num' => 'DESC',
					'title'          => 'ASC',
				),
			)
		);
	}

	/**
	 * Count rules.
	 */
	private function count_rules(): int {
		return count( $this->get_rules() );
	}

	/**
	 * Get integer list metadata.
	 *
	 * @param int    $rule_id Rule ID.
	 * @param string $key     Meta key.
	 *
	 * @return int[]
	 */
	private function get_id_list( int $rule_id, string $key ): array {
		$value = $rule_id ? get_post_meta( $rule_id, $key, true ) : array();
		return is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ) : array();
	}

	/**
	 * Get string-list metadata.
	 *
	 * @param int    $rule_id Rule ID.
	 * @param string $key     Meta key.
	 *
	 * @return string[]
	 */
	private function get_string_list( int $rule_id, string $key ): array {
		$value = $rule_id ? get_post_meta( $rule_id, $key, true ) : array();

		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'strval', $value ) ) ) );
	}

	/**
	 * Get string metadata.
	 *
	 * @param int    $rule_id Rule ID.
	 * @param string $key     Meta key.
	 * @param string $default Fallback.
	 */
	private function meta_string( int $rule_id, string $key, string $default = '' ): string {
		$value = $rule_id ? get_post_meta( $rule_id, $key, true ) : '';
		return '' === (string) $value ? $default : (string) $value;
	}

	/**
	 * Get integer metadata.
	 *
	 * @param int    $rule_id Rule ID.
	 * @param string $key     Meta key.
	 * @param int    $default Fallback.
	 */
	private function meta_int( int $rule_id, string $key, int $default ): int {
		if ( ! $rule_id || ! metadata_exists( 'post', $rule_id, $key ) ) {
			return $default;
		}

		return absint( get_post_meta( $rule_id, $key, true ) );
	}

	/**
	 * Get boolean metadata.
	 *
	 * @param int    $rule_id Rule ID.
	 * @param string $key     Meta key.
	 * @param bool   $default Fallback.
	 */
	private function meta_bool( int $rule_id, string $key, bool $default ): bool {
		if ( ! $rule_id || ! metadata_exists( 'post', $rule_id, $key ) ) {
			return $default;
		}

		return (bool) get_post_meta( $rule_id, $key, true );
	}

	/**
	 * Format scope summary.
	 *
	 * @param int $rule_id Rule ID.
	 */
	private function format_scope_summary( int $rule_id ): string {
		$parts = array();

		foreach (
			array(
				'_wbam_location_ids' => __( 'locations', 'jmdl-web-booking-availability-manager' ),
				'_wbam_item_ids'     => __( 'items', 'jmdl-web-booking-availability-manager' ),
				'_wbam_resource_ids' => __( 'resources', 'jmdl-web-booking-availability-manager' ),
			) as $key => $label
		) {
			$count = count( $this->get_id_list( $rule_id, $key ) );

			if ( $count ) {
				$parts[] = $count . ' ' . $label;
			}
		}

		$options = count( $this->get_string_list( $rule_id, '_wbam_resource_option_keys' ) );

		if ( $options ) {
			$parts[] = $options . ' ' . __( 'options', 'jmdl-web-booking-availability-manager' );
		}

		return $parts ? implode( ', ', $parts ) : __( 'Everything', 'jmdl-web-booking-availability-manager' );
	}

	/**
	 * Format weekly schedule summary.
	 *
	 * @param int $rule_id Rule ID.
	 */
	private function format_weekly_summary( int $rule_id ): string {
		$schedule = $this->get_schedule( $rule_id );
		$enabled  = array();

		foreach ( $schedule as $day_key => $row ) {
			if ( ! empty( $row['enabled'] ) ) {
				$enabled[] = substr( $this->days[ $day_key ], 0, 3 ) . ' ' . $row['start'] . '–' . $row['end'] . ( ! empty( $row['next_day'] ) ? '+1' : '' );
			}
		}

		if ( ! $enabled ) {
			return __( 'No days enabled', 'jmdl-web-booking-availability-manager' );
		}

		if ( count( $enabled ) > 3 ) {
			return implode( ', ', array_slice( $enabled, 0, 3 ) ) . sprintf(
				/* translators: %d: additional enabled days. */
				__( ' +%d more', 'jmdl-web-booking-availability-manager' ),
				count( $enabled ) - 3
			);
		}

		return implode( ', ', $enabled );
	}

	/**
	 * Format effective dates.
	 *
	 * @param int $rule_id Rule ID.
	 */
	private function format_effective_dates( int $rule_id ): string {
		$ranges = get_post_meta( $rule_id, '_wbam_effective_ranges', true );
		if ( ! is_array( $ranges ) || ! $ranges ) {
			$start = $this->meta_string( $rule_id, '_wbam_effective_start' );
			$end   = $this->meta_string( $rule_id, '_wbam_effective_end' );
			if ( ! $start && ! $end ) { return __( 'Ongoing', 'jmdl-web-booking-availability-manager' ); }
			return $start && $end ? $start . ' → ' . $end : ( $start ? __( 'From ', 'jmdl-web-booking-availability-manager' ) . $start : __( 'Until ', 'jmdl-web-booking-availability-manager' ) . $end );
		}
		$labels = array();
		foreach ( $ranges as $range ) {
			if ( empty( $range['start'] ) && empty( $range['end'] ) ) { continue; }
			$label = (string) ( $range['start'] ?? '' );
			if ( ! empty( $range['end'] ) && $range['end'] !== $range['start'] ) { $label .= ' → ' . $range['end']; }
			if ( isset( $range['mode'] ) && 'hours' === $range['mode'] ) { $label .= ' ' . ( $range['start_time'] ?? '08:00' ) . '–' . ( $range['end_time'] ?? '17:00' ); }
			$labels[] = $label;
		}
		if ( ! $labels ) { return __( 'Ongoing', 'jmdl-web-booking-availability-manager' ); }
		/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
		return count( $labels ) > 2 ? implode( ', ', array_slice( $labels, 0, 2 ) ) . sprintf( __( ' +%d more', 'jmdl-web-booking-availability-manager' ), count( $labels ) - 2 ) : implode( ', ', $labels );
	}

	/**
	 * Return all rule metadata keys.
	 *
	 * @return string[]
	 */
	private function get_meta_keys(): array {
		return array(
			'_wbam_rule_effect',
			'_wbam_rule_reason',
			'_wbam_rule_priority',
			'_wbam_effective_ranges',
			'_wbam_effective_start',
			'_wbam_effective_end',
			'_wbam_effective_whole_day',
			'_wbam_effective_start_time',
			'_wbam_effective_end_time',
			'_wbam_min_duration',
			'_wbam_max_duration',
			'_wbam_booking_interval',
			'_wbam_min_notice_hours',
			'_wbam_max_advance_days',
			'_wbam_align_start_times',
			'_wbam_allow_admin_override',
			'_wbam_location_ids',
			'_wbam_item_ids',
			'_wbam_resource_ids',
			'_wbam_resource_option_keys',
			'_wbam_weekly_schedule',
		);
	}

	/**
	 * Render notices.
	 */
	private function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$notice = isset( $_GET['wbam_notice'] ) ? sanitize_key( wp_unslash( $_GET['wbam_notice'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$error  = isset( $_GET['wbam_error'] ) ? sanitize_key( wp_unslash( $_GET['wbam_error'] ) ) : '';

		$notice_messages = array(
			'saved'      => __( 'Availability rule saved.', 'jmdl-web-booking-availability-manager' ),
			'deleted'    => __( 'Availability rule deleted.', 'jmdl-web-booking-availability-manager' ),
			'duplicated' => __( 'Availability rule duplicated as an inactive draft.', 'jmdl-web-booking-availability-manager' ),
		);

		if ( isset( $notice_messages[ $notice ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $notice_messages[ $notice ] ) . '</p></div>';
		}

		if ( $error ) {
			$error_messages = array(
				'missing_name'       => __( 'Please enter a rule name.', 'jmdl-web-booking-availability-manager' ),
				'invalid_rule'       => __( 'The selected availability rule is invalid.', 'jmdl-web-booking-availability-manager' ),
				'delete_failed'      => __( 'WordPress could not delete the availability rule.', 'jmdl-web-booking-availability-manager' ),
				'duplicate_failed'   => __( 'WordPress could not duplicate the availability rule.', 'jmdl-web-booking-availability-manager' ),
				'runtime_save_error' => __( 'WBAM stopped an availability-rule save error before WordPress displayed a critical-error page.', 'jmdl-web-booking-availability-manager' ),
			);
			$message = isset( $error_messages[ $error ] ) ? $error_messages[ $error ] : __( 'An unexpected availability-rule error occurred.', 'jmdl-web-booking-availability-manager' );

			echo '<div class="notice notice-error"><p><strong>' . esc_html( $message ) . '</strong></p>';

			if ( 'runtime_save_error' === $error ) {
				$details = $this->pull_runtime_error();

				if ( $details ) {
					echo '<p><code>' . esc_html(
						sprintf(
							/* translators: 1: message, 2: file name, 3: line number. */
							__( '%1$s — %2$s, line %3$d', 'jmdl-web-booking-availability-manager' ),
							isset( $details['message'] ) ? (string) $details['message'] : __( 'Unknown error', 'jmdl-web-booking-availability-manager' ),
							isset( $details['file'] ) ? (string) $details['file'] : __( 'unknown file', 'jmdl-web-booking-availability-manager' ),
							isset( $details['line'] ) ? absint( $details['line'] ) : 0
						)
					) . '</code></p>';
				}
			}

			echo '</div>';
		}
	}

	/**
	 * Store caught runtime error details.
	 *
	 * @param \Throwable $exception Error.
	 * @param int        $rule_id   Rule ID.
	 */
	private function store_runtime_error( \Throwable $exception, int $rule_id ): void {
		$user_id = get_current_user_id();
		$details = array(
			'message' => sanitize_text_field( $exception->getMessage() ),
			'file'    => sanitize_file_name( basename( $exception->getFile() ) ),
			'line'    => absint( $exception->getLine() ),
			'rule_id' => absint( $rule_id ),
		);

		if ( $user_id ) {
			set_transient( 'wbam_rules_runtime_error_' . $user_id, $details, 5 * MINUTE_IN_SECONDS );
		}

	}

	/**
	 * Get and clear caught runtime details.
	 *
	 * @return array<string,mixed>
	 */
	private function pull_runtime_error(): array {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return array();
		}

		$key     = 'wbam_rules_runtime_error_' . $user_id;
		$details = get_transient( $key );
		delete_transient( $key );

		return is_array( $details ) ? $details : array();
	}

	/**
	 * Current Rules tab.
	 */
	private function get_active_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'availability';
		return isset( $this->tabs[ $tab ] ) ? $tab : 'availability';
	}

	/**
	 * Build a Rules URL.
	 *
	 * @param string              $tab  Tab.
	 * @param array<string,mixed> $args Extra query arguments.
	 */
	private function rules_url( string $tab, array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'wbam-rules',
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Redirect after an error.
	 *
	 * @param string $error   Error code.
	 * @param int    $rule_id Optional rule ID.
	 */
	private function redirect_with_error( string $error, int $rule_id = 0 ): void {
		$args = array(
			'wbam_error' => $error,
		);

		if ( $rule_id ) {
			$args['rule_action'] = 'edit';
			$args['rule_id']     = $rule_id;
		} else {
			$args['rule_action'] = 'new';
		}

		wp_safe_redirect( $this->rules_url( 'availability', $args ) );
		exit;
	}

	/**
	 * Capability guard.
	 */
	private function guard(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage WBAM Rules.', 'jmdl-web-booking-availability-manager' ) );
		}
	}
}
