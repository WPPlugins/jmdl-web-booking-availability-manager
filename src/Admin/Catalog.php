<?php

namespace WBAM\Admin;

use WBAM\Activator;
use WBAM\Catalog\PostTypes;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Custom WBAM Catalog administrator.
 *
 * Catalog records continue to use private WordPress post types internally so
 * they remain compatible with WordPress and REST. Administrators never enter
 * the WordPress post editor; all CRUD actions happen inside this tabbed screen.
 */
final class Catalog {

	/**
	 * Supported catalog tabs.
	 *
	 * @var array<string,array<string,string>>
	 */
	private $tabs = array();

	/**
	 * Set up labels.
	 */
	public function __construct() {
		$this->tabs = array(
			'locations' => array(
				'label'     => __( 'Venues / Courts', 'jmdl-web-booking-availability-manager' ),
				'singular'  => __( 'Venue / Court', 'jmdl-web-booking-availability-manager' ),
				'post_type' => PostTypes::LOCATION,
			),
			'items' => array(
				'label'     => __( 'Bookable Items', 'jmdl-web-booking-availability-manager' ),
				'singular'  => __( 'Bookable Item', 'jmdl-web-booking-availability-manager' ),
				'post_type' => PostTypes::ITEM,
			),
			'resources' => array(
				'label'     => __( 'Resources', 'jmdl-web-booking-availability-manager' ),
				'singular'  => __( 'Resource', 'jmdl-web-booking-availability-manager' ),
				'post_type' => PostTypes::RESOURCE,
			),
			'services' => array(
				'label'     => __( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ),
				'singular'  => __( 'Service or Add-on', 'jmdl-web-booking-availability-manager' ),
				'post_type' => PostTypes::SERVICE,
			),
		);
	}

	/**
	 * Register custom Catalog hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_wbam_save_catalog_entity', array( $this, 'handle_save' ) );
		add_action( 'admin_post_wbam_save_resource_options', array( $this, 'handle_save_resource_options' ) );
		add_action( 'admin_post_wbam_delete_catalog_entity', array( $this, 'handle_delete' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Load Catalog JavaScript only on the WBAM Catalog page.
	 *
	 * @param string $hook_suffix Current hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		unset( $hook_suffix );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 'wbam-catalog' !== $page ) {
			return;
		}

		wp_enqueue_script(
			'wbam-catalog',
			WBAM_URL . 'assets/admin/js/catalog.js',
			array(),
			WBAM_VERSION,
			true
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$resource_id = isset( $_GET['entity_id'] ) ? absint( $_GET['entity_id'] ) : 0;
		$option_items = array();
		if ( 'resource-options' === $tab && $resource_id ) {
			$location_id = absint( get_post_meta( $resource_id, '_wbam_location_id', true ) );
			foreach ( $this->items_assigned_to_resource( $resource_id, $location_id ) as $item ) {
				$option_items[] = array( 'id' => $item->ID, 'name' => $item->post_title );
			}
		}
		wp_localize_script( 'wbam-catalog', 'WBAMCatalogData', array( 'resourceOptionItems' => $option_items ) );
	}

	/**
	 * Render the complete Catalog page.
	 */
	public function render_page(): void {
		$this->guard();

		$tab    = $this->get_active_tab();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$action = isset( $_GET['catalog_action'] ) ? sanitize_key( wp_unslash( $_GET['catalog_action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$id     = isset( $_GET['entity_id'] ) ? absint( $_GET['entity_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		if ( ! $id && isset( $_GET['wbam_edit'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
			$id = absint( $_GET['wbam_edit'] );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		if ( $id && isset( $_GET['wbam_edit'] ) && ! $action ) {
			$action = 'edit';
		}

		if ( ! in_array( $action, array( 'new', 'edit' ), true ) ) {
			$action = '';
		}

		?>
		<div class="wrap wbam-wrap wbam-catalog-wrap">
			<header class="wbam-page-header wbam-jmdl-header">
				<div class="wbam-jmdl-header__brand">
					<h1 class="wbam-brand-title">
						<img class="wbam-brand-title__logo" src="<?php echo esc_url( WBAM_URL . 'assets/admin/images/jmdl-plugins-title-logo.png' ); ?>" alt="<?php esc_attr_e( 'JMDL Plugins', 'jmdl-web-booking-availability-manager' ); ?>">
						<span class="wbam-brand-title__product"><?php esc_html_e( 'Web Booking & Availability Manager', 'jmdl-web-booking-availability-manager' ); ?></span>
						<span class="wbam-version"><?php echo esc_html( 'v' . WBAM_VERSION ); ?></span>
					</h1>
					<p><?php esc_html_e( 'Booking, availability, pricing, add-ons, and customer scheduling for WordPress.', 'jmdl-web-booking-availability-manager' ); ?></p>
					<div class="wbam-header-meta-row">
						<strong class="wbam-header-badge"><?php esc_html_e( 'Catalog', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<span class="wbam-header-page-description"><?php esc_html_e( 'Catalog setup', 'jmdl-web-booking-availability-manager' ); ?></span>
					</div>
				</div>
			</header>

			<div class="wbam-breadcrumb">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-dashboard' ) ); ?>"><?php esc_html_e( 'WBAM', 'jmdl-web-booking-availability-manager' ); ?></a>
				<span>/</span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-catalog' ) ); ?>"><?php esc_html_e( 'Catalog', 'jmdl-web-booking-availability-manager' ); ?></a>
				<span>/</span>
				<strong><?php echo esc_html( $this->tabs[ $tab ]['label'] ); ?></strong>
			</div>

			<nav class="nav-tab-wrapper wbam-settings-tabs" aria-label="<?php esc_attr_e( 'Catalog sections', 'jmdl-web-booking-availability-manager' ); ?>">
				<?php foreach ( $this->tabs as $tab_key => $definition ) : ?>
					<?php
					$count = $this->count_posts( $definition['post_type'] );
					$url   = $this->catalog_url( $tab_key );
					?>
					<a href="<?php echo esc_url( $url ); ?>" class="nav-tab <?php echo $tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $definition['label'] ); ?>
						<span class="wbam-tab-count"><?php echo esc_html( (string) $count ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php $this->render_notice(); ?>

			<section class="wbam-settings-panel">
				<?php
				if ( 'resource-options' === $tab ) {
					if ( 'edit' === $action && $id ) {
						$this->render_resource_options_form( $id );
					} else {
						$this->render_resource_options_list();
					}
				} elseif ( 'new' === $action || 'edit' === $action ) {
					$this->render_form( $tab, $id );
				} else {
					$this->render_list( $tab );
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
	 * Save a Catalog record from the custom administrator form.
	 */
	public function handle_save(): void {
		$this->guard();
		check_admin_referer( 'wbam_save_catalog_entity', 'wbam_nonce' );

		$tab = isset( $_POST['catalog_tab'] ) ? sanitize_key( wp_unslash( $_POST['catalog_tab'] ) ) : '';

		if ( ! isset( $this->tabs[ $tab ] ) ) {
			$this->redirect_with_error( 'locations', 'invalid_tab' );
		}

		$post_type = $this->tabs[ $tab ]['post_type'];
		$post_id   = isset( $_POST['entity_id'] ) ? absint( $_POST['entity_id'] ) : 0;
		$title     = isset( $_POST['catalog_name'] ) ? sanitize_text_field( wp_unslash( $_POST['catalog_name'] ) ) : '';
		$slug      = isset( $_POST['catalog_slug'] ) ? sanitize_title( wp_unslash( $_POST['catalog_slug'] ) ) : '';
		$content   = isset( $_POST['catalog_description'] ) ? wp_kses_post( wp_unslash( $_POST['catalog_description'] ) ) : '';
		$status    = isset( $_POST['catalog_status'] ) ? sanitize_key( wp_unslash( $_POST['catalog_status'] ) ) : 'publish';
		$status    = in_array( $status, array( 'publish', 'draft' ), true ) ? $status : 'publish';

		if ( '' === $slug ) {
			$slug = sanitize_title( $title );
		}

		if ( '' === $title ) {
			$this->redirect_with_error( $tab, 'missing_name', $post_id );
		}

		if ( $post_id && get_post_type( $post_id ) !== $post_type ) {
			$this->redirect_with_error( $tab, 'invalid_record' );
		}

		// When duration increments follow the selected duration, the minimum
		// duration is also the duration step. A finite maximum therefore has
		// to be an exact multiple of the minimum (e.g. 2 -> 2,4,6...).
		if ( 'items' === $tab && ! empty( $_POST['_wbam_item_increment_by_duration'] ) ) {
			$min_hours = max( 1, absint( isset( $_POST['_wbam_item_min_duration_hours'] ) ? wp_unslash( $_POST['_wbam_item_min_duration_hours'] ) : 1 ) );
			$max_hours = absint( isset( $_POST['_wbam_item_max_duration_hours'] ) ? wp_unslash( $_POST['_wbam_item_max_duration_hours'] ) : 0 );
			if ( $max_hours > 0 && 0 !== ( $max_hours % $min_hours ) ) {
				$this->redirect_with_error( $tab, 'invalid_duration_multiple', $post_id );
			}
		}

		$original_post_id = $post_id;

		try {
			$post_data = array(
				'post_type'    => $post_type,
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $content,
				'post_status'  => $status,
			);

			if ( $post_id ) {
				$post_data['ID'] = $post_id;
				$result          = wp_update_post( wp_slash( $post_data ), true );
			} else {
				$result = wp_insert_post( wp_slash( $post_data ), true );
			}

			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( $result->get_error_message() );
			}

			$post_id = absint( $result );

			switch ( $tab ) {
				case 'locations':
					$this->save_location( $post_id );
					break;

				case 'items':
					$this->save_item( $post_id );
					break;

				case 'resources':
					$this->save_resource( $post_id );
					break;

				case 'services':
					$this->save_service( $post_id );
					break;
			}
		} catch ( \Throwable $exception ) {
			$this->store_runtime_error( $exception, $tab, $post_id );

			$redirect_id = $post_id ?: $original_post_id;
			$this->redirect_with_error( $tab, 'runtime_save_error', $redirect_id );
		}

		$redirect_args = array(
			'page'        => 'wbam-catalog',
			'tab'         => $tab,
			'wbam_notice' => 'saved',
		);

		// All Catalog editors return to their respective list after create/update.

		wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Permanently delete one Catalog record after confirmation.
	 */
	public function handle_delete(): void {
		$this->guard();

		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$post_id = isset( $_GET['entity_id'] ) ? absint( $_GET['entity_id'] ) : 0;

		if ( ! isset( $this->tabs[ $tab ] ) || ! $post_id ) {
			$this->redirect_with_error( 'locations', 'invalid_record' );
		}

		check_admin_referer( 'wbam_delete_catalog_entity_' . $post_id );

		if ( get_post_type( $post_id ) !== $this->tabs[ $tab ]['post_type'] ) {
			$this->redirect_with_error( $tab, 'invalid_record' );
		}

		$result = wp_delete_post( $post_id, true );

		if ( ! $result ) {
			$this->redirect_with_error( $tab, 'delete_failed' );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => 'wbam-catalog',
					'tab'         => $tab,
					'wbam_notice' => 'deleted',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render list table for one Catalog type.
	 *
	 * @param string $tab Active tab.
	 */
	private function render_list( string $tab ): void {
		$definition = $this->tabs[ $tab ];
		$posts      = $this->get_catalog_posts( $definition['post_type'] );
		?>
		<div class="wbam-section-heading">
			<div>
				<h2><?php echo esc_html( $definition['label'] ); ?></h2>
				<p><?php echo esc_html( $this->get_tab_description( $tab ) ); ?></p>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( $this->catalog_url( $tab, array( 'catalog_action' => 'new' ) ) ); ?>">
				<?php
				printf(
					/* translators: %s: singular Catalog record label. */
					esc_html__( 'Add %s', 'jmdl-web-booking-availability-manager' ),
					esc_html( $definition['singular'] )
				);
				?>
			</a>
		</div>

		<?php if ( 'items' === $tab ) : ?>
			<div class="notice notice-info inline wbam-inline-notice">
				<p>
					<strong><?php esc_html_e( 'Pricing:', 'jmdl-web-booking-availability-manager' ); ?></strong>
					<?php esc_html_e( 'The Bookable Item price is the normal/default price. Pricing Rules are special overrides and replace it only when a matching Pricing Rule applies.', 'jmdl-web-booking-availability-manager' ); ?>
				</p>
			</div>
			<div class="notice notice-info inline wbam-inline-notice">
				<p>
					<strong><?php esc_html_e( 'Assigning Court and Locker:', 'jmdl-web-booking-availability-manager' ); ?></strong>
					<?php esc_html_e( 'Edit a Bookable Item, then assign the Services & Add-ons that customers may select for that item.', 'jmdl-web-booking-availability-manager' ); ?>
				</p>
			</div>
		<?php endif; ?>

		<div class="wbam-table-scroll">
			<table class="widefat striped wbam-catalog-table">
				<thead>
					<?php $this->render_list_header( $tab ); ?>
				</thead>
				<tbody>
					<?php if ( ! $posts ) : ?>
						<tr>
							<td colspan="8" class="wbam-empty-row">
								<?php
								printf(
									/* translators: %s: plural Catalog label. */
									esc_html__( 'No %s have been created yet.', 'jmdl-web-booking-availability-manager' ),
									esc_html( strtolower( $definition['label'] ) )
								);
								?>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $posts as $catalog_post ) : ?>
							<?php $this->render_list_row( $tab, $catalog_post ); ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render a create/edit form.
	 *
	 * @param string $tab     Active tab.
	 * @param int    $post_id Existing record ID.
	 */
	private function render_form( string $tab, int $post_id ): void {
		$definition = $this->tabs[ $tab ];
		$post       = null;

		if ( $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post || $post->post_type !== $definition['post_type'] ) {
				?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The selected Catalog record could not be found.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
				<?php
				return;
			}
		}

		$is_new = ! $post;
		?>
		<div class="wbam-section-heading">
			<div>
				<h2>
					<?php
					echo esc_html(
						$is_new
							? sprintf(
								/* translators: %s: singular Catalog label. */
								__( 'Add %s', 'jmdl-web-booking-availability-manager' ),
								$definition['singular']
							)
							: sprintf(
								/* translators: %s: Catalog record title. */
								__( 'Edit: %s', 'jmdl-web-booking-availability-manager' ),
								$post->post_title
							)
					);
					?>
				</h2>
				<p><?php echo esc_html( $this->get_tab_description( $tab ) ); ?></p>
			</div>
			<a class="button" href="<?php echo esc_url( $this->catalog_url( $tab ) ); ?>">
				<?php esc_html_e( 'Back to list', 'jmdl-web-booking-availability-manager' ); ?>
			</a>
		</div>

		<form class="wbam-catalog-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wbam_save_catalog_entity">
			<input type="hidden" name="catalog_tab" value="<?php echo esc_attr( $tab ); ?>">
			<input type="hidden" name="entity_id" value="<?php echo esc_attr( (string) $post_id ); ?>">
			<?php wp_nonce_field( 'wbam_save_catalog_entity', 'wbam_nonce' ); ?>

			<div class="wbam-form-card">
				<h3><?php esc_html_e( 'General', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<table class="form-table wbam-form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="catalog_name"><?php esc_html_e( 'Name', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<input class="regular-text" type="text" id="catalog_name" name="catalog_name" required value="<?php echo esc_attr( $post ? $post->post_title : '' ); ?>">
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="catalog_slug"><?php esc_html_e( 'Slug', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<input class="regular-text code" type="text" id="catalog_slug" name="catalog_slug" value="<?php echo esc_attr( $post ? $post->post_name : '' ); ?>" placeholder="<?php esc_attr_e( 'Generated from the name', 'jmdl-web-booking-availability-manager' ); ?>">
								<p class="description">
									<?php esc_html_e( 'Editable internal identifier for this Catalog record. Use lowercase letters, numbers, and hyphens. WordPress may append a number when the slug is already used.', 'jmdl-web-booking-availability-manager' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="catalog_description"><?php esc_html_e( 'Description', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<textarea class="large-text" rows="5" id="catalog_description" name="catalog_description"><?php echo esc_textarea( $post ? $post->post_content : '' ); ?></textarea>
							</td>
						</tr>
						<?php if ( 'services' === $tab ) : ?>
							<?php $this->render_service_target_fields( $post_id ); ?>
							<tr>
								<th scope="row"><label for="_wbam_base_price"><?php esc_html_e( 'Base price', 'jmdl-web-booking-availability-manager' ); ?></label></th>
								<td><input type="number" min="0" step="0.01" id="_wbam_base_price" name="_wbam_base_price" value="<?php echo esc_attr( (string) (float) get_post_meta( $post_id, '_wbam_base_price', true ) ); ?>"></td>
							</tr>
						<?php endif; ?>
						<tr>
							<th scope="row"><label for="catalog_status"><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<?php $status = $post ? $post->post_status : 'publish'; ?>
								<select id="catalog_status" name="catalog_status">
									<option value="publish" <?php selected( $status, 'publish' ); ?>><?php esc_html_e( 'Active', 'jmdl-web-booking-availability-manager' ); ?></option>
									<option value="draft" <?php selected( $status, 'draft' ); ?>><?php esc_html_e( 'Inactive', 'jmdl-web-booking-availability-manager' ); ?></option>
								</select>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<?php
			switch ( $tab ) {
				case 'locations':
					$this->render_location_fields( $post_id );
					break;

				case 'items':
					$this->render_item_fields( $post_id );
					break;

				case 'resources':
					$this->render_resource_fields( $post_id );
					break;

				case 'services':
					break;
			}
			?>

			<div class="wbam-form-actions">
				<?php
				submit_button(
					$is_new
						? sprintf(
							/* translators: %s: singular Catalog label. */
							__( 'Create %s', 'jmdl-web-booking-availability-manager' ),
							$definition['singular']
						)
						: sprintf(
							/* translators: %s: singular Catalog label. */
							__( 'Save %s', 'jmdl-web-booking-availability-manager' ),
							$definition['singular']
						),
					'primary',
					'submit',
					false
				);
				?>
				<a class="button button-secondary" href="<?php echo esc_url( $this->catalog_url( $tab ) ); ?>">
					<?php esc_html_e( 'Cancel', 'jmdl-web-booking-availability-manager' ); ?>
				</a>
			</div>
		</form>
		<?php
	}



	/**
	 * Render Venue / Court fields.
	 *
	 * Venue / Court records own the default weekly availability inherited by
	 * Bookable Items in that venue.
	 *
	 * @param int $post_id Venue / Court ID.
	 */
	private function render_location_fields( int $post_id ): void {
		$location_type = $this->get_location_type( $post_id );
		?>
		<div class="wbam-form-card">
			<h3><?php esc_html_e( 'Venue / Court setup', 'jmdl-web-booking-availability-manager' ); ?></h3>
			<table class="form-table wbam-form-table" role="presentation"><tbody>
				<tr>
					<th scope="row"><label for="_wbam_location_type"><?php esc_html_e( 'Type', 'jmdl-web-booking-availability-manager' ); ?></label></th>
					<td><select id="_wbam_location_type" name="_wbam_location_type"><?php foreach ( $this->get_item_types() as $type_key => $type_label ) : ?><option value="<?php echo esc_attr( $type_key ); ?>" <?php selected( $location_type, $type_key ); ?>><?php echo esc_html( $type_label ); ?></option><?php endforeach; ?></select><p class="description"><?php esc_html_e( 'Bookable Items assigned to this Venue / Court inherit this Type.', 'jmdl-web-booking-availability-manager' ); ?></p></td>
				</tr>
			</tbody></table>
		</div>
		<?php
		$this->render_catalog_availability_fields( $post_id, 'location' );
	}

	/**
	 * Render Bookable Item Core fields.
	 *
	 * Resource membership is intentionally managed from Catalog > Resources so
	 * the shared-court relationship has one clear source of truth.
	 *
	 * @param int $post_id Bookable Item ID.
	 */
	private function render_item_fields( int $post_id ): void {
		$location_id = absint( get_post_meta( $post_id, '_wbam_location_id', true ) );
		$item_type   = $location_id ? $this->get_location_type( $location_id ) : 'activity';

		$price_mode   = sanitize_key( (string) get_post_meta( $post_id, '_wbam_item_price_mode', true ) );
		$price_mode   = in_array( $price_mode, array( 'per_hour', 'fixed' ), true ) ? $price_mode : 'per_hour';
		$price_amount = max( 0, (float) get_post_meta( $post_id, '_wbam_item_price_amount', true ) );

		$legacy_max_bookings = absint( get_post_meta( $post_id, '_wbam_item_max_bookings', true ) );
		$min_bookings = absint( get_post_meta( $post_id, '_wbam_item_min_bookings', true ) );
		$min_bookings = $min_bookings > 0 ? $min_bookings : 1;
		$max_bookings = absint( get_post_meta( $post_id, '_wbam_item_max_bookings_per_time', true ) );
		if ( ! $max_bookings && $legacy_max_bookings ) { $max_bookings = $legacy_max_bookings; }
		$min_minutes  = max( 60, absint( get_post_meta( $post_id, '_wbam_item_min_duration_minutes', true ) ) );
		$max_minutes  = absint( get_post_meta( $post_id, '_wbam_item_max_duration_minutes', true ) );
		$min_hours    = max( 1, (int) ceil( $min_minutes / 60 ) );
		$max_hours    = $max_minutes ? max( $min_hours, (int) ceil( $max_minutes / 60 ) ) : 0;

		$min_advance_value = absint( get_post_meta( $post_id, '_wbam_item_min_advance_value', true ) );
		$max_advance_value = absint( get_post_meta( $post_id, '_wbam_item_max_advance_value', true ) );
		$min_advance_unit  = sanitize_key( (string) get_post_meta( $post_id, '_wbam_item_min_advance_unit', true ) ) ?: 'days';
		$max_advance_unit  = sanitize_key( (string) get_post_meta( $post_id, '_wbam_item_max_advance_unit', true ) ) ?: 'months';
		$buffer_value      = absint( get_post_meta( $post_id, '_wbam_item_buffer_value', true ) );
		$buffer_unit       = sanitize_key( (string) get_post_meta( $post_id, '_wbam_item_buffer_unit', true ) ) ?: 'minutes';

		$service_ids  = $this->get_id_list( $post_id, '_wbam_service_ids' );
		$resource_ids = $this->get_id_list( $post_id, '_wbam_resource_ids' );
		?>
		<div class="wbam-form-card">
			<h3><?php esc_html_e( 'Bookable Item setup', 'jmdl-web-booking-availability-manager' ); ?></h3>
			<table class="form-table wbam-form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="_wbam_location_id"><?php esc_html_e( 'Venue / Court', 'jmdl-web-booking-availability-manager' ); ?></label></th>
						<td><?php $this->render_post_select( '_wbam_location_id', PostTypes::LOCATION, $location_id, __( 'Select Venue / Court', 'jmdl-web-booking-availability-manager' ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Type', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td><strong><?php echo esc_html( $this->get_item_types()[ $item_type ] ?? __( 'Activity', 'jmdl-web-booking-availability-manager' ) ); ?></strong><p class="description"><?php esc_html_e( 'Inherited from the selected Venue / Court. Change it from Catalog → Venues / Courts.', 'jmdl-web-booking-availability-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Resource', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td>
							<?php $this->render_related_names( $resource_ids ); ?>
							<p class="description"><?php esc_html_e( 'Manage shared-court/resource assignments from Catalog → Resources.', 'jmdl-web-booking-availability-manager' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<div class="wbam-form-card">
			<h3><?php esc_html_e( 'Pricing & booking rules', 'jmdl-web-booking-availability-manager' ); ?></h3>
			<table class="form-table wbam-form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Pricing', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td class="wbam-inline-fields">
							<label><?php esc_html_e( 'Price type', 'jmdl-web-booking-availability-manager' ); ?>
								<select name="_wbam_item_price_mode">
									<option value="per_hour" <?php selected( $price_mode, 'per_hour' ); ?>><?php esc_html_e( 'Per hour', 'jmdl-web-booking-availability-manager' ); ?></option>
									<option value="fixed" <?php selected( $price_mode, 'fixed' ); ?>><?php esc_html_e( 'Fixed per booking', 'jmdl-web-booking-availability-manager' ); ?></option>
								</select>
							</label>
							<label><?php esc_html_e( 'Amount', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="0" step="0.01" name="_wbam_item_price_amount" value="<?php echo esc_attr( (string) $price_amount ); ?>"></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Duration', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td class="wbam-inline-fields">
							<label><?php esc_html_e( 'Minimum hours', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="1" step="1" name="_wbam_item_min_duration_hours" value="<?php echo esc_attr( (string) $min_hours ); ?>"></label>
							<label><?php esc_html_e( 'Maximum hours', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="0" step="1" name="_wbam_item_max_duration_hours" value="<?php echo esc_attr( (string) $max_hours ); ?>"></label>
							<p class="description"><?php esc_html_e( 'Use 0 for no separate maximum.', 'jmdl-web-booking-availability-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Bookings per time', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td class="wbam-inline-fields">
							<label><?php esc_html_e( 'Minimum', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="1" step="1" name="_wbam_item_min_bookings" value="<?php echo esc_attr( (string) $min_bookings ); ?>"></label>
							<label><?php esc_html_e( 'Maximum', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="0" step="1" name="_wbam_item_max_bookings_per_time" value="<?php echo esc_attr( (string) $max_bookings ); ?>"></label>
							<p class="description"><?php esc_html_e( 'Use 0 for no maximum. Resource conflicts still apply.', 'jmdl-web-booking-availability-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Advance booking & buffer', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td class="wbam-rule-triple">
							<label><span><?php esc_html_e( 'Minimum advance', 'jmdl-web-booking-availability-manager' ); ?></span><span class="wbam-number-unit"><input type="number" min="0" step="1" name="_wbam_item_min_advance_value" value="<?php echo esc_attr( (string) $min_advance_value ); ?>"><?php $this->render_time_unit_select( '_wbam_item_min_advance_unit', $min_advance_unit ); ?></span></label>
							<label><span><?php esc_html_e( 'Maximum advance', 'jmdl-web-booking-availability-manager' ); ?></span><span class="wbam-number-unit"><input type="number" min="0" step="1" name="_wbam_item_max_advance_value" value="<?php echo esc_attr( (string) $max_advance_value ); ?>"><?php $this->render_time_unit_select( '_wbam_item_max_advance_unit', $max_advance_unit ); ?></span></label>
							<label><span><?php esc_html_e( 'Buffer', 'jmdl-web-booking-availability-manager' ); ?></span><span class="wbam-number-unit"><input type="number" min="0" step="1" name="_wbam_item_buffer_value" value="<?php echo esc_attr( (string) $buffer_value ); ?>"><select name="_wbam_item_buffer_unit"><option value="minutes" <?php selected( $buffer_unit, 'minutes' ); ?>><?php esc_html_e( 'Minutes', 'jmdl-web-booking-availability-manager' ); ?></option><option value="hours" <?php selected( $buffer_unit, 'hours' ); ?>><?php esc_html_e( 'Hours', 'jmdl-web-booking-availability-manager' ); ?></option></select></span></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Time increments', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td>
							<label class="wbam-settings-toggle"><input type="checkbox" name="_wbam_item_increment_by_duration" value="1" <?php checked( (bool) get_post_meta( $post_id, '_wbam_item_increment_by_duration', true ) ); ?>><span><?php esc_html_e( 'Follow selected duration', 'jmdl-web-booking-availability-manager' ); ?></span></label>
							<p class="description"><?php esc_html_e( 'When enabled, the minimum duration becomes the step for both duration choices and start times. Example: minimum 2 hours allows 2, 4, 6, 8… hours; minimum 3 hours allows 3, 6, 9… hours, limited by the maximum duration and actual availability.', 'jmdl-web-booking-availability-manager' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<?php
		$service_ids = $this->service_ids_for_item( $post_id, $location_id );
		?>
		<div class="wbam-form-card">
			<h3><?php esc_html_e( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Managed from Catalog → Services & Add-ons.', 'jmdl-web-booking-availability-manager' ); ?></p>
			<div class="wbam-readonly-addon-list">
				<?php if ( $service_ids ) : ?>
					<?php foreach ( $service_ids as $service_id ) : $stock_map = get_post_meta( $post_id, '_wbam_service_stock', true ); $stock_map = is_array( $stock_map ) ? $stock_map : array(); $qty = isset( $stock_map[ $service_id ] ) ? absint( $stock_map[ $service_id ] ) : 0; ?>
						<div class="wbam-readonly-addon"><strong><?php echo esc_html( get_the_title( $service_id ) ); ?></strong><span><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 echo esc_html( 0 === $qty ? __( 'Unlimited', 'jmdl-web-booking-availability-manager' ) : sprintf( __( 'Available: %d', 'jmdl-web-booking-availability-manager' ), $qty ) ); ?></span></div>
					<?php endforeach; ?>
				<?php else : ?>
					<span class="description"><?php esc_html_e( 'No Services or Add-ons are currently assigned to this Bookable Item.', 'jmdl-web-booking-availability-manager' ); ?></span>
				<?php endif; ?>
			</div>
		</div>
		<?php

		$this->render_catalog_availability_fields( $post_id, 'item' );
	}


	/** Resolve Services/Add-ons whose Service-side assignment includes one Item. */
	private function service_ids_for_item( int $item_id, int $location_id ): array {
		unset( $location_id );
		$ids = array();
		foreach ( $this->get_catalog_posts( PostTypes::SERVICE ) as $service ) {
			if ( in_array( $item_id, $this->get_id_list( $service->ID, '_wbam_item_ids' ), true ) ) {
				$ids[] = $service->ID;
			}
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/** Keep each Service's derived _wbam_item_ids list synchronized for one Item. */
	private function sync_item_service_memberships( int $item_id, array $selected_service_ids ): void {
		$selected_service_ids = array_values( array_unique( array_filter( array_map( 'absint', $selected_service_ids ) ) ) );
		foreach ( $this->get_catalog_posts( PostTypes::SERVICE ) as $service ) {
			$items = $this->get_id_list( $service->ID, '_wbam_item_ids' );
			$items = array_values( array_diff( $items, array( $item_id ) ) );
			if ( in_array( $service->ID, $selected_service_ids, true ) ) {
				$items[] = $item_id;
			}
			$items = array_values( array_unique( array_filter( array_map( 'absint', $items ) ) ) );
			update_post_meta( $service->ID, '_wbam_item_ids', $items );
		}
	}

	/** Resolve a Venue / Court Type, with migration fallback from existing Items. */
	private function get_location_type( int $location_id ): string {
		$type = sanitize_key( (string) get_post_meta( $location_id, '_wbam_location_type', true ) );
		if ( array_key_exists( $type, $this->get_item_types() ) ) { return $type; }
		foreach ( $this->get_catalog_posts( PostTypes::ITEM ) as $item ) {
			if ( absint( get_post_meta( $item->ID, '_wbam_location_id', true ) ) !== $location_id ) { continue; }
			$legacy = sanitize_key( (string) get_post_meta( $item->ID, '_wbam_item_type', true ) );
			if ( array_key_exists( $legacy, $this->get_item_types() ) ) { return $legacy; }
		}
		return 'activity';
	}

	/** Render an advance-booking unit selector. */
	private function render_time_unit_select( string $name, string $selected ): void {
		$units = array(
			'hours'  => __( 'Hours', 'jmdl-web-booking-availability-manager' ),
			'days'   => __( 'Days', 'jmdl-web-booking-availability-manager' ),
			'weeks'  => __( 'Weeks', 'jmdl-web-booking-availability-manager' ),
			'months' => __( 'Months', 'jmdl-web-booking-availability-manager' ),
		);
		?>
		<select name="<?php echo esc_attr( $name ); ?>">
			<?php foreach ( $units as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Render Resource conflict-group setup.
	 *
	 * A Resource represents one physical capacity/conflict pool inside a Venue / Court.
	 * Any checked Bookable Items share that Resource and therefore conflict when their
	 * reservations overlap. Unchecked items remain independent.
	 *
	 * @param int $post_id Resource ID.
	 */
	private function render_resource_fields( int $post_id ): void {
		$location_id = absint( get_post_meta( $post_id, '_wbam_location_id', true ) );
		$mode        = sanitize_key( (string) get_post_meta( $post_id, '_wbam_resource_mode', true ) );
		$mode        = array_key_exists( $mode, $this->get_resource_modes() ) ? $mode : 'exclusive';
		$quantity    = max( 1, absint( get_post_meta( $post_id, '_wbam_total_quantity', true ) ) );
		$item_ids    = $this->get_id_list( $post_id, '_wbam_item_ids' );
		?>
		<div class="wbam-form-card wbam-resource-setup-card" data-wbam-resource-setup>
			<h3><?php esc_html_e( 'Resource sharing & conflicts', 'jmdl-web-booking-availability-manager' ); ?></h3>
			<p><?php esc_html_e( 'Use a Resource to define which Bookable Items share the same physical court, hall, room, field, or capacity. Items checked below will block each other when their booking times overlap. Items not checked are not affected.', 'jmdl-web-booking-availability-manager' ); ?></p>
			<table class="form-table wbam-form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="_wbam_location_id"><?php esc_html_e( 'Venue / Court', 'jmdl-web-booking-availability-manager' ); ?></label></th>
						<td>
							<?php $this->render_post_select( '_wbam_location_id', PostTypes::LOCATION, $location_id, __( 'Select Venue / Court', 'jmdl-web-booking-availability-manager' ) ); ?>
							<p class="description"><?php esc_html_e( 'Only Bookable Items from this Venue / Court can belong to this Resource.', 'jmdl-web-booking-availability-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Conflict behavior', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td>
							<strong><?php esc_html_e( 'Shared court / resource', 'jmdl-web-booking-availability-manager' ); ?></strong>
							<p class="description"><?php esc_html_e( 'WBAM Core treats this Resource as one exclusive physical conflict group. Any overlapping booking for one checked Bookable Item blocks the same time for every other checked item.', 'jmdl-web-booking-availability-manager' ); ?></p>
							<input type="hidden" name="_wbam_resource_mode" value="exclusive">
							<input type="hidden" name="_wbam_total_quantity" value="1">
						</td>
					</tr>
				</tbody>
			</table>

			<div class="wbam-resource-assignment-section">
				<h4><?php esc_html_e( 'Used by Bookable Items', 'jmdl-web-booking-availability-manager' ); ?></h4>
				<p class="description"><?php esc_html_e( 'Check every Bookable Item that uses this same physical Resource. For example, two activities that share one physical court should both be assigned to the same Resource; unrelated activities should remain unassigned.', 'jmdl-web-booking-availability-manager' ); ?></p>
				<?php $this->render_assignment_checklist( 'wbam_item_ids', PostTypes::ITEM, $item_ids, __( 'Create Bookable Items first, then assign them to this Resource.', 'jmdl-web-booking-availability-manager' ) ); ?>
			</div>

			<div class="notice notice-info inline wbam-inline-notice wbam-resource-conflict-example">
				<p><strong><?php esc_html_e( 'Conflict example:', 'jmdl-web-booking-availability-manager' ); ?></strong> <?php esc_html_e( 'If two Bookable Items are both assigned here, a booking for either item blocks the same Resource for the overlapping time. Unassigned Bookable Items are unaffected.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the single Core assignment target for a Service/Add-on.
	 *
	 * Core intentionally supports one assignment target only. A target can be
	 * either a Location/Court (all Bookable Items in that location) or one
	 * specific Bookable Item. Shared inventory can be provided by a separate extension and is not included in Core.
	 *
	 * @param int $post_id Service ID.
	 */
	private function render_service_target_fields( int $post_id ): void {
		$locations = $this->get_catalog_posts( PostTypes::LOCATION );
		$items     = $this->get_catalog_posts( PostTypes::ITEM );
		$type      = sanitize_key( (string) get_post_meta( $post_id, '_wbam_assignment_type', true ) );
		$target_id = absint( get_post_meta( $post_id, '_wbam_assignment_target_id', true ) );
		$enabled_items = $this->get_id_list( $post_id, '_wbam_item_ids' );
		if ( ! in_array( $type, array( 'location', 'item' ), true ) ) {
			$type = 1 === count( $enabled_items ) ? 'item' : 'location';
			$target_id = 'item' === $type ? (int) reset( $enabled_items ) : 0;
		}
		$stock_by_item = array();
		foreach ( $items as $item ) {
			$stock_map = get_post_meta( $item->ID, '_wbam_service_stock', true );
			$stock_map = is_array( $stock_map ) ? $stock_map : array();
			$stock_by_item[ $item->ID ] = isset( $stock_map[ $post_id ] ) ? max( 0, absint( $stock_map[ $post_id ] ) ) : 0;
		}
		?>
		<tr class="wbam-service-assignment-row">
			<th scope="row"><label for="wbam_assignment_type"><?php esc_html_e( 'Assign to', 'jmdl-web-booking-availability-manager' ); ?></label></th>
			<td>
				<div class="wbam-inline-fields wbam-service-target-fields" data-wbam-service-target>
					<label><span><?php esc_html_e( 'Choose by', 'jmdl-web-booking-availability-manager' ); ?></span><select id="wbam_assignment_type" name="_wbam_assignment_type" data-wbam-assignment-type><option value="location" <?php selected( $type, 'location' ); ?>><?php esc_html_e( 'Court / Location', 'jmdl-web-booking-availability-manager' ); ?></option><option value="item" <?php selected( $type, 'item' ); ?>><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></option></select></label>
					<label data-wbam-location-target <?php echo 'location' !== $type ? 'hidden' : ''; ?>><span><?php esc_html_e( 'Court / Location', 'jmdl-web-booking-availability-manager' ); ?></span><select name="_wbam_assignment_location_id" data-wbam-location-select><option value="0"><?php esc_html_e( 'Select Court / Location', 'jmdl-web-booking-availability-manager' ); ?></option><?php foreach ( $locations as $location ) : ?><option value="<?php echo esc_attr( (string) $location->ID ); ?>" <?php selected( 'location' === $type ? $target_id : 0, $location->ID ); ?>><?php echo esc_html( $location->post_title ); ?></option><?php endforeach; ?></select></label>
					<label data-wbam-item-target <?php echo 'item' !== $type ? 'hidden' : ''; ?>><span><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></span><select name="_wbam_assignment_item_id" data-wbam-item-select><option value="0"><?php esc_html_e( 'Select Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></option><?php foreach ( $items as $item ) : ?><?php $location_name = $this->get_related_title( absint( get_post_meta( $item->ID, '_wbam_location_id', true ) ) ); ?><option value="<?php echo esc_attr( (string) $item->ID ); ?>" <?php selected( 'item' === $type ? $target_id : 0, $item->ID ); ?>><?php echo esc_html( $item->post_title . ( $location_name ? ' — ' . $location_name : '' ) ); ?></option><?php endforeach; ?></select></label>
				</div>
				<div class="wbam-service-core-item-config" data-wbam-service-item-config>
					<p class="description"><?php esc_html_e( 'Enable the Bookable Items that may use this add-on and set each item\'s available quantity. Use 0 for unlimited.', 'jmdl-web-booking-availability-manager' ); ?></p>
					<?php foreach ( $locations as $location ) : ?><div class="wbam-service-location-items" data-wbam-location-items="<?php echo esc_attr( (string) $location->ID ); ?>" <?php echo ( 'location' === $type && $target_id === $location->ID ) ? '' : 'hidden'; ?>><?php $has_items=false; foreach ( $items as $item ) : if ( absint( get_post_meta( $item->ID, '_wbam_location_id', true ) ) !== $location->ID ) { continue; } $has_items=true; ?><label class="wbam-service-item-stock-row"><span class="wbam-service-item-enable"><input type="checkbox" name="wbam_service_item_enabled[]" value="<?php echo esc_attr( (string) $item->ID ); ?>" <?php checked( in_array( $item->ID, $enabled_items, true ) ); ?>><strong><?php echo esc_html( $item->post_title ); ?></strong></span><span class="wbam-service-item-quantity"><span><?php esc_html_e( 'Available quantity', 'jmdl-web-booking-availability-manager' ); ?></span><input type="number" min="0" step="1" name="wbam_service_item_stock[<?php echo esc_attr( (string) $item->ID ); ?>]" value="<?php echo esc_attr( (string) ( $stock_by_item[ $item->ID ] ?? 0 ) ); ?>"></span></label><?php endforeach; ?><?php if ( ! $has_items ) : ?><p class="description"><?php esc_html_e( 'No Bookable Items belong to this Court / Location yet.', 'jmdl-web-booking-availability-manager' ); ?></p><?php endif; ?></div><?php endforeach; ?>
					<div data-wbam-direct-item <?php echo 'item' === $type ? '' : 'hidden'; ?>><?php foreach ( $items as $item ) : ?><label class="wbam-service-item-stock-row" data-wbam-direct-item-row="<?php echo esc_attr( (string) $item->ID ); ?>" <?php echo ( 'item' === $type && $target_id === $item->ID ) ? '' : 'hidden'; ?>><span><strong><?php echo esc_html( $item->post_title ); ?></strong></span><span class="wbam-service-item-quantity"><span><?php esc_html_e( 'Available quantity', 'jmdl-web-booking-availability-manager' ); ?></span><input type="number" min="0" step="1" name="wbam_service_direct_item_stock[<?php echo esc_attr( (string) $item->ID ); ?>]" value="<?php echo esc_attr( (string) ( $stock_by_item[ $item->ID ] ?? 0 ) ); ?>"></span></label><?php endforeach; ?></div>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render Service/Add-on pricing and quantity fields.
	 *
	 * @param int $post_id Service ID.
	 */
	private function render_service_fields( int $post_id ): void {
		?>
		<div class="wbam-form-card">
			<h3><?php esc_html_e( 'Service or Add-on setup', 'jmdl-web-booking-availability-manager' ); ?></h3>
			<p><?php esc_html_e( 'Configure customer quantity rules and pricing here. Core stock is set per Bookable Item in the assignment section above.', 'jmdl-web-booking-availability-manager' ); ?></p>
			<table class="form-table wbam-form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Quantity rules', 'jmdl-web-booking-availability-manager' ); ?></th>
						<td class="wbam-inline-fields">
							<label><?php esc_html_e( 'Minimum', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="0" step="1" name="_wbam_min_quantity" value="<?php echo esc_attr( (string) absint( get_post_meta( $post_id, '_wbam_min_quantity', true ) ) ); ?>"></label>
							<label><?php esc_html_e( 'Maximum', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="0" step="1" name="_wbam_max_quantity" value="<?php echo esc_attr( (string) absint( get_post_meta( $post_id, '_wbam_max_quantity', true ) ) ); ?>"></label>
							<label><?php esc_html_e( 'Default', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="0" step="1" name="_wbam_default_quantity" value="<?php echo esc_attr( (string) absint( get_post_meta( $post_id, '_wbam_default_quantity', true ) ) ); ?>"></label>
							<label><?php esc_html_e( 'Step', 'jmdl-web-booking-availability-manager' ); ?> <input type="number" min="1" step="1" name="_wbam_quantity_step" value="<?php echo esc_attr( (string) max( 1, absint( get_post_meta( $post_id, '_wbam_quantity_step', true ) ) ) ); ?>"></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="_wbam_base_price"><?php esc_html_e( 'Base price', 'jmdl-web-booking-availability-manager' ); ?></label></th>
						<td><input type="number" min="0" step="0.01" id="_wbam_base_price" name="_wbam_base_price" value="<?php echo esc_attr( (string) (float) get_post_meta( $post_id, '_wbam_base_price', true ) ); ?>"></td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render weekly availability for Location and Bookable Item.
	 *
	 * Location is the default layer. Bookable Item may inherit Location or
	 * override it. Resource records intentionally do not own weekly schedules.
	 */
	private function render_catalog_availability_fields( int $post_id, string $scope ): void {
		if ( 'resource' === $scope ) {
			return;
		}

		$mode = 'location' === $scope
			? 'override'
			: sanitize_key( (string) get_post_meta( $post_id, '_wbam_catalog_availability_mode', true ) );

		if ( 'item' === $scope && ! in_array( $mode, array( 'inherit', 'override' ), true ) ) {
			$mode = 'inherit';
		}

		$slot_step = absint( get_post_meta( $post_id, '_wbam_catalog_slot_step_minutes', true ) );
		$slot_step = in_array( $slot_step, array( 30, 60 ), true ) ? $slot_step : 60;

		if ( 'item' === $scope && 'inherit' === $mode ) {
			$location_id = absint( get_post_meta( $post_id, '_wbam_location_id', true ) );
			if ( $location_id ) {
				$inherited_step = absint( get_post_meta( $location_id, '_wbam_catalog_slot_step_minutes', true ) );
				if ( in_array( $inherited_step, array( 30, 60 ), true ) ) {
					$slot_step = $inherited_step;
				}
			}
		}

		$schedule = $this->get_catalog_schedule( $post_id );
		$days     = $this->catalog_days();

		$title = 'location' === $scope
			? __( 'Default weekly availability', 'jmdl-web-booking-availability-manager' )
			: __( 'Bookable Item weekly availability', 'jmdl-web-booking-availability-manager' );

		$description = 'location' === $scope
			? __( 'Set the normal operating days and hours for this Venue / Court. Bookable Items inherit this schedule unless they have their own override. Special Rules can override either schedule when they match.', 'jmdl-web-booking-availability-manager' )
			: __( 'Use the Venue / Court schedule or override it for this Bookable Item. Special Rules remain the final availability override when they match.', 'jmdl-web-booking-availability-manager' );
		?>
		<div class="wbam-form-card wbam-catalog-availability-card" data-wbam-catalog-availability data-wbam-availability-scope="<?php echo esc_attr( $scope ); ?>">
			<h3><?php echo esc_html( $title ); ?></h3>
			<p><?php echo esc_html( $description ); ?></p>

			<?php if ( 'location' === $scope ) : ?>
				<input type="hidden" name="_wbam_catalog_availability_scope" value="location">
				<input type="hidden" name="_wbam_catalog_availability_mode" value="override">
			<?php else : ?>
				<p class="wbam-inline-fields">
					<label>
						<?php esc_html_e( 'Schedule source', 'jmdl-web-booking-availability-manager' ); ?>
						<select name="_wbam_catalog_availability_mode" data-wbam-catalog-availability-mode>
							<option value="inherit" <?php selected( $mode, 'inherit' ); ?>>
								<?php esc_html_e( 'Inherit Venue / Court', 'jmdl-web-booking-availability-manager' ); ?>
							</option>
							<option value="override" <?php selected( $mode, 'override' ); ?>>
								<?php esc_html_e( 'Override Venue / Court availability', 'jmdl-web-booking-availability-manager' ); ?>
							</option>
						</select>
					</label>
				</p>
				<input type="hidden" name="_wbam_catalog_availability_scope" value="item">
			<?php endif; ?>

			<div class="wbam-catalog-schedule" data-wbam-catalog-schedule <?php echo ( 'item' === $scope && 'override' !== $mode ) ? 'hidden' : ''; ?>>
				<div class="wbam-slot-step-row">
					<label for="_wbam_catalog_slot_step_minutes"><strong><?php esc_html_e( 'Default Time Slot Step', 'jmdl-web-booking-availability-manager' ); ?></strong></label>
					<select id="_wbam_catalog_slot_step_minutes" name="_wbam_catalog_slot_step_minutes" data-wbam-slot-step>
						<option value="30" <?php selected( $slot_step, 30 ); ?>><?php esc_html_e( '30 minutes', 'jmdl-web-booking-availability-manager' ); ?></option>
						<option value="60" <?php selected( $slot_step, 60 ); ?>><?php esc_html_e( '1 hour', 'jmdl-web-booking-availability-manager' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Controls the start-time interval for this schedule. With 1 hour selected, times use whole hours. With 30 minutes selected, minutes are limited to :00 and :30.', 'jmdl-web-booking-availability-manager' ); ?></p>
				</div>

				<div class="wbam-table-scroll">
					<table class="widefat striped wbam-catalog-schedule-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Available', 'jmdl-web-booking-availability-manager' ); ?></th>
								<th><?php esc_html_e( 'Day', 'jmdl-web-booking-availability-manager' ); ?></th>
								<th><?php esc_html_e( 'Hours', 'jmdl-web-booking-availability-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $days as $day_key => $day_label ) : ?>
								<?php
								$day = isset( $schedule[ $day_key ] ) && is_array( $schedule[ $day_key ] )
									? $schedule[ $day_key ]
									: array( 'enabled' => false, 'periods' => array() );
								$periods = isset( $day['periods'] ) && is_array( $day['periods'] ) ? $day['periods'] : array();
								if ( ! $periods ) {
									$periods = array(
										array(
											'start'    => '08:00',
											'end'      => '17:00',
											'next_day' => false,
										),
									);
								}
								?>
								<tr data-wbam-catalog-day="<?php echo esc_attr( $day_key ); ?>">
									<td>
										<input type="checkbox"
											name="wbam_catalog_schedule[<?php echo esc_attr( $day_key ); ?>][enabled]"
											value="1"
											data-wbam-catalog-day-enabled
											<?php checked( ! empty( $day['enabled'] ) ); ?>>
									</td>
									<td><strong><?php echo esc_html( $day_label ); ?></strong></td>
									<td>
										<div class="wbam-catalog-periods" data-wbam-catalog-periods="<?php echo esc_attr( $day_key ); ?>">
											<?php foreach ( array_values( $periods ) as $index => $period ) : ?>
												<?php
												$start_value = isset( $period['start'] ) && preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', (string) $period['start'] ) ? (string) $period['start'] : '08:00';
												$end_value   = isset( $period['end'] ) && preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', (string) $period['end'] ) ? (string) $period['end'] : '17:00';
												?>
												<div class="wbam-catalog-period" data-wbam-catalog-period>
													<?php $this->render_admin_time_control( "wbam_catalog_schedule[{$day_key}][periods][{$index}][start]", $start_value, 'start' ); ?>
													<span>–</span>
													<?php $this->render_admin_time_control( "wbam_catalog_schedule[{$day_key}][periods][{$index}][end]", $end_value, 'end' ); ?>
													<label class="wbam-catalog-next-day">
														<input type="checkbox"
															name="wbam_catalog_schedule[<?php echo esc_attr( $day_key ); ?>][periods][<?php echo esc_attr( (string) $index ); ?>][next_day]"
															value="1"
															<?php checked( ! empty( $period['next_day'] ) ); ?>>
														<?php esc_html_e( 'Next day', 'jmdl-web-booking-availability-manager' ); ?>
													</label>
													<button type="button" class="button-link-delete" data-wbam-remove-catalog-period>
														<?php esc_html_e( 'Remove', 'jmdl-web-booking-availability-manager' ); ?>
													</button>
												</div>
											<?php endforeach; ?>
										</div>
										<button type="button" class="button-link" data-wbam-add-catalog-period="<?php echo esc_attr( $day_key ); ?>">
											+ <?php esc_html_e( 'Add hours', 'jmdl-web-booking-availability-manager' ); ?>
										</button>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<p class="description">
					<?php esc_html_e( 'Admin times use 24-hour format. Multiple time ranges may be added to one day. For hours that cross midnight, check Next day.', 'jmdl-web-booking-availability-manager' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a 24-hour admin time picker backed by a hidden HH:MM field.
	 */
	private function render_admin_time_control( string $name, string $value, string $kind ): void {
		$parts  = explode( ':', $value );
		$hour   = isset( $parts[0] ) ? max( 0, min( 23, (int) $parts[0] ) ) : 0;
		$minute = isset( $parts[1] ) ? (int) $parts[1] : 0;
		$minute = $minute >= 30 ? 30 : 0;
		?>
		<span class="wbam-admin-time" data-wbam-admin-time data-kind="<?php echo esc_attr( $kind ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( sprintf( '%02d:%02d', $hour, $minute ) ); ?>" data-wbam-time-value>
			<select data-wbam-time-hour aria-label="<?php esc_attr_e( 'Hour', 'jmdl-web-booking-availability-manager' ); ?>">
				<?php for ( $h = 0; $h < 24; $h++ ) : ?>
					<option value="<?php echo esc_attr( sprintf( '%02d', $h ) ); ?>" <?php selected( $hour, $h ); ?>><?php echo esc_html( sprintf( '%02d', $h ) ); ?></option>
				<?php endfor; ?>
			</select>
			<span class="wbam-time-separator">:</span>
			<select data-wbam-time-minute aria-label="<?php esc_attr_e( 'Minute', 'jmdl-web-booking-availability-manager' ); ?>">
				<option value="00" <?php selected( $minute, 0 ); ?>>00</option>
				<option value="30" <?php selected( $minute, 30 ); ?>>30</option>
			</select>
			<span class="wbam-time-minute-fixed" data-wbam-time-minute-fixed hidden>00</span>
		</span>
		<?php
	}

	/**
	 * Save one Catalog availability layer.
	 */
	private function save_catalog_availability( int $post_id, string $scope ): void {
		check_admin_referer( 'wbam_save_catalog_entity', 'wbam_nonce' );
		if ( 'resource' === $scope ) {
			delete_post_meta( $post_id, '_wbam_catalog_availability_mode' );
			delete_post_meta( $post_id, '_wbam_catalog_weekly_schedule' );
			return;
		}

		if ( 'location' === $scope ) {
			$mode = 'override';
		} else {
			$mode = isset( $_POST['_wbam_catalog_availability_mode'] )
				? sanitize_key( wp_unslash( $_POST['_wbam_catalog_availability_mode'] ) )
				: 'inherit';
			$mode = in_array( $mode, array( 'inherit', 'override' ), true ) ? $mode : 'inherit';
		}

		$slot_step = isset( $_POST['_wbam_catalog_slot_step_minutes'] )
			? absint( wp_unslash( $_POST['_wbam_catalog_slot_step_minutes'] ) )
			: 60;
		$slot_step = in_array( $slot_step, array( 30, 60 ), true ) ? $slot_step : 60;

		$schedule = $this->sanitize_catalog_schedule(
			isset( $_POST['wbam_catalog_schedule'] ) ? map_deep( wp_unslash( $_POST['wbam_catalog_schedule'] ), 'sanitize_text_field' ) : array()
		);

		update_post_meta( $post_id, '_wbam_catalog_availability_mode', $mode );
		update_post_meta( $post_id, '_wbam_catalog_slot_step_minutes', $slot_step );
		update_post_meta( $post_id, '_wbam_catalog_weekly_schedule', $schedule );
	}

	/**
	 * @return array<string,array{enabled:bool,periods:array<int,array{start:string,end:string,next_day:bool}>}>
	 */
	private function sanitize_catalog_schedule( $raw ): array {
		$raw      = is_array( $raw ) ? $raw : array();
		$schedule = array();

		foreach ( $this->catalog_days() as $day_key => $label ) {
			unset( $label );

			$row     = isset( $raw[ $day_key ] ) && is_array( $raw[ $day_key ] ) ? $raw[ $day_key ] : array();
			$periods = array();

			if ( ! empty( $row['periods'] ) && is_array( $row['periods'] ) ) {
				foreach ( $row['periods'] as $period ) {
					if ( ! is_array( $period ) ) {
						continue;
					}

					$start = isset( $period['start'] ) ? sanitize_text_field( (string) $period['start'] ) : '';
					$end   = isset( $period['end'] ) ? sanitize_text_field( (string) $period['end'] ) : '';

					if ( ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end ) ) {
						continue;
					}

					$periods[] = array(
						'start'    => $start,
						'end'      => $end,
						'next_day' => ! empty( $period['next_day'] ),
					);
				}
			}

			$schedule[ $day_key ] = array(
				'enabled' => ! empty( $row['enabled'] ),
				'periods' => $periods,
			);
		}

		return $schedule;
	}

	/**
	 * @return array<string,array{enabled:bool,periods:array<int,array{start:string,end:string,next_day:bool}>}>
	 */
	private function get_catalog_schedule( int $post_id ): array {
		$stored = get_post_meta( $post_id, '_wbam_catalog_weekly_schedule', true );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();

		foreach ( $this->catalog_days() as $day_key => $label ) {
			unset( $label );
			$row = isset( $stored[ $day_key ] ) && is_array( $stored[ $day_key ] ) ? $stored[ $day_key ] : array();

			$out[ $day_key ] = array(
				'enabled' => ! empty( $row['enabled'] ),
				'periods' => ! empty( $row['periods'] ) && is_array( $row['periods'] ) ? array_values( $row['periods'] ) : array(),
			);
		}

		return $out;
	}

	/** @return array<string,string> */
	private function catalog_days(): array {
		return array(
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
	 * Save Location metadata.
	 *
	 * @param int $post_id Location ID.
	 */
	private function save_location( int $post_id ): void {
		check_admin_referer( 'wbam_save_catalog_entity', 'wbam_nonce' );
		$location_type = isset( $_POST['_wbam_location_type'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_location_type'] ) ) : $this->get_location_type( $post_id );
		$location_type = array_key_exists( $location_type, $this->get_item_types() ) ? $location_type : 'activity';
		update_post_meta( $post_id, '_wbam_location_type', $location_type );
		$this->save_catalog_availability( $post_id, 'location' );
	}

	/**
	 * Save Bookable Item and synchronize assignments.
	 *
	 * @param int $post_id Item ID.
	 */
	private function save_item( int $post_id ): void {
		check_admin_referer( 'wbam_save_catalog_entity', 'wbam_nonce' );
		$location_id  = $this->sanitize_related_id( isset( $_POST['_wbam_location_id'] ) ? absint( wp_unslash( $_POST['_wbam_location_id'] ) ) : 0, PostTypes::LOCATION );
		$item_type    = $location_id ? $this->get_location_type( $location_id ) : 'activity';
		$resource_ids = $this->get_id_list( $post_id, '_wbam_resource_ids' ); // Preserve for future Resource Conflict add-on.

		update_post_meta( $post_id, '_wbam_location_id', $location_id );
		update_post_meta( $post_id, '_wbam_item_type', $item_type );
		update_post_meta( $post_id, '_wbam_resource_ids', $resource_ids );

		// Service/Add-on assignment is owned by the Service record. Rebuild this
		// derived item list whenever an Item is saved or moved to another location.
		$service_ids = $this->service_ids_for_item( $post_id, $location_id );
		update_post_meta( $post_id, '_wbam_service_ids', $service_ids );
		$this->sync_item_service_memberships( $post_id, $service_ids );


		$price_mode = isset( $_POST['_wbam_item_price_mode'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_item_price_mode'] ) ) : 'per_hour';
		$price_mode = in_array( $price_mode, array( 'per_hour', 'fixed' ), true ) ? $price_mode : 'per_hour';
		$price_amount = max( 0, (float) sanitize_text_field( isset( $_POST['_wbam_item_price_amount'] ) ? wp_unslash( $_POST['_wbam_item_price_amount'] ) : '0' ) );
		$min_bookings = max( 1, absint( isset( $_POST['_wbam_item_min_bookings'] ) ? wp_unslash( $_POST['_wbam_item_min_bookings'] ) : 1 ) );
		$max_bookings = absint( isset( $_POST['_wbam_item_max_bookings_per_time'] ) ? wp_unslash( $_POST['_wbam_item_max_bookings_per_time'] ) : 0 );
		if ( $max_bookings > 0 && $max_bookings < $min_bookings ) { $max_bookings = $min_bookings; }
		$min_duration_minutes = max( 60, absint( isset( $_POST['_wbam_item_min_duration_hours'] ) ? wp_unslash( $_POST['_wbam_item_min_duration_hours'] ) : 1 ) * 60 );
		$max_duration_hours = absint( isset( $_POST['_wbam_item_max_duration_hours'] ) ? wp_unslash( $_POST['_wbam_item_max_duration_hours'] ) : 0 );
		$max_duration_minutes = $max_duration_hours ? max( $min_duration_minutes, $max_duration_hours * 60 ) : 0;
		$min_advance_value = absint( isset( $_POST['_wbam_item_min_advance_value'] ) ? wp_unslash( $_POST['_wbam_item_min_advance_value'] ) : 0 );
		$max_advance_value = absint( isset( $_POST['_wbam_item_max_advance_value'] ) ? wp_unslash( $_POST['_wbam_item_max_advance_value'] ) : 0 );
		$min_advance_unit = isset( $_POST['_wbam_item_min_advance_unit'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_item_min_advance_unit'] ) ) : 'days';
		$max_advance_unit = isset( $_POST['_wbam_item_max_advance_unit'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_item_max_advance_unit'] ) ) : 'months';
		$min_advance_unit = in_array( $min_advance_unit, array( 'hours', 'days', 'weeks', 'months' ), true ) ? $min_advance_unit : 'days';
		$max_advance_unit = in_array( $max_advance_unit, array( 'hours', 'days', 'weeks', 'months' ), true ) ? $max_advance_unit : 'months';
		$buffer_value = absint( isset( $_POST['_wbam_item_buffer_value'] ) ? $_POST['_wbam_item_buffer_value'] : 0 );
		$buffer_unit = isset( $_POST['_wbam_item_buffer_unit'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_item_buffer_unit'] ) ) : 'minutes';
		$buffer_unit = in_array( $buffer_unit, array( 'minutes', 'hours' ), true ) ? $buffer_unit : 'minutes';
		$buffer_minutes = 'hours' === $buffer_unit ? $buffer_value * 60 : $buffer_value;

		update_post_meta( $post_id, '_wbam_item_price_mode', $price_mode );
		update_post_meta( $post_id, '_wbam_item_price_amount', $price_amount );
		update_post_meta( $post_id, '_wbam_item_min_bookings', $min_bookings );
		update_post_meta( $post_id, '_wbam_item_max_bookings_per_time', $max_bookings );
		update_post_meta( $post_id, '_wbam_item_max_bookings', $max_bookings ); // Legacy compatibility.
		update_post_meta( $post_id, '_wbam_item_min_duration_minutes', $min_duration_minutes );
		update_post_meta( $post_id, '_wbam_item_max_duration_minutes', $max_duration_minutes );
		update_post_meta( $post_id, '_wbam_item_min_advance_value', $min_advance_value );
		update_post_meta( $post_id, '_wbam_item_min_advance_unit', $min_advance_unit );
		update_post_meta( $post_id, '_wbam_item_max_advance_value', $max_advance_value );
		update_post_meta( $post_id, '_wbam_item_max_advance_unit', $max_advance_unit );
		update_post_meta( $post_id, '_wbam_item_buffer_value', $buffer_value );
		update_post_meta( $post_id, '_wbam_item_buffer_unit', $buffer_unit );
		update_post_meta( $post_id, '_wbam_item_buffer_minutes', $buffer_minutes );
		update_post_meta( $post_id, '_wbam_item_increment_by_duration', ! empty( $_POST['_wbam_item_increment_by_duration'] ) );

		$this->save_catalog_availability( $post_id, 'item' );

		$this->sync_item_to_entities( $post_id, PostTypes::RESOURCE, '_wbam_item_ids', $resource_ids );
	}

	/**
	 * Save Resource and synchronize assignments.
	 *
	 * @param int $post_id Resource ID.
	 */
	private function save_resource( int $post_id ): void {
		check_admin_referer( 'wbam_save_catalog_entity', 'wbam_nonce' );
		$location_id = $this->sanitize_related_id( isset( $_POST['_wbam_location_id'] ) ? absint( wp_unslash( $_POST['_wbam_location_id'] ) ) : 0, PostTypes::LOCATION );
		$mode        = 'exclusive';
		$quantity    = 1;
		$item_ids    = $this->sanitize_id_list( isset( $_POST['wbam_item_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['wbam_item_ids'] ) ) : array(), PostTypes::ITEM );

		// A Resource belongs to one Venue / Court. Reject stale/mismatched Item
		// assignments so shared-resource conflicts can never cross venues by accident.
		if ( $location_id ) {
			$item_ids = array_values(
				array_filter(
					$item_ids,
					static function ( int $item_id ) use ( $location_id ): bool {
						return absint( get_post_meta( $item_id, '_wbam_location_id', true ) ) === $location_id;
					}
				)
			);
		} else {
			$item_ids = array();
		}

		update_post_meta( $post_id, '_wbam_location_id', $location_id );
		update_post_meta( $post_id, '_wbam_resource_mode', $mode );
		update_post_meta( $post_id, '_wbam_total_quantity', $quantity );
		update_post_meta( $post_id, '_wbam_item_ids', $item_ids );
		delete_post_meta( $post_id, '_wbam_catalog_availability_mode' );
		delete_post_meta( $post_id, '_wbam_catalog_weekly_schedule' );

		// Keep both sides synchronized. The availability engine reads
		// _wbam_resource_ids from Bookable Items when resolving Core conflicts.
		$this->sync_entity_to_items( $post_id, '_wbam_resource_ids', $item_ids );
	}

	/**
	 * Save Service/Add-on and synchronize assignments.
	 *
	 * @param int $post_id Service ID.
	 */
	private function save_service( int $post_id ): void {
		check_admin_referer( 'wbam_save_catalog_entity', 'wbam_nonce' );
		$min = isset( $_POST['_wbam_min_quantity'] ) ? max( 0, absint( $_POST['_wbam_min_quantity'] ) ) : max( 0, absint( get_post_meta( $post_id, '_wbam_min_quantity', true ) ) );
		$max = isset( $_POST['_wbam_max_quantity'] ) ? max( 0, absint( $_POST['_wbam_max_quantity'] ) ) : max( 0, absint( get_post_meta( $post_id, '_wbam_max_quantity', true ) ) );
		$default = isset( $_POST['_wbam_default_quantity'] ) ? max( 0, absint( $_POST['_wbam_default_quantity'] ) ) : max( 0, absint( get_post_meta( $post_id, '_wbam_default_quantity', true ) ) );
		$step = isset( $_POST['_wbam_quantity_step'] ) ? max( 1, absint( $_POST['_wbam_quantity_step'] ) ) : max( 1, absint( get_post_meta( $post_id, '_wbam_quantity_step', true ) ) );
		$price = isset( $_POST['_wbam_base_price'] ) ? max( 0, (float) sanitize_text_field( wp_unslash( $_POST['_wbam_base_price'] ) ) ) : 0;
		$assignment_type = isset( $_POST['_wbam_assignment_type'] ) ? sanitize_key( wp_unslash( $_POST['_wbam_assignment_type'] ) ) : 'location';
		$assignment_type = in_array( $assignment_type, array( 'location', 'item' ), true ) ? $assignment_type : 'location';
		$target_id=0; $location_id=0; $item_ids=array();
		if ( 'item' === $assignment_type ) {
			$target_id = $this->sanitize_related_id( isset( $_POST['_wbam_assignment_item_id'] ) ? absint( wp_unslash( $_POST['_wbam_assignment_item_id'] ) ) : 0, PostTypes::ITEM );
			if ( $target_id ) { $item_ids=array($target_id); $location_id=absint(get_post_meta($target_id,'_wbam_location_id',true)); }
		} else {
			$target_id = $this->sanitize_related_id( isset( $_POST['_wbam_assignment_location_id'] ) ? absint( wp_unslash( $_POST['_wbam_assignment_location_id'] ) ) : 0, PostTypes::LOCATION );
			$location_id=$target_id;
			$posted_enabled = isset($_POST['wbam_service_item_enabled']) && is_array($_POST['wbam_service_item_enabled']) ? array_map( 'absint', wp_unslash($_POST['wbam_service_item_enabled']) ) : array();
			foreach ( $posted_enabled as $raw_item_id ) { $item_id=$this->sanitize_related_id($raw_item_id,PostTypes::ITEM); if($item_id && absint(get_post_meta($item_id,'_wbam_location_id',true))===$location_id){$item_ids[]=$item_id;} }
			$item_ids=array_values(array_unique($item_ids));
		}
		$posted_location_stock = isset( $_POST['wbam_service_item_stock'] ) && is_array( $_POST['wbam_service_item_stock'] ) ? array_map( 'absint', wp_unslash( $_POST['wbam_service_item_stock'] ) ) : array();
		$posted_direct_stock   = isset( $_POST['wbam_service_direct_item_stock'] ) && is_array( $_POST['wbam_service_direct_item_stock'] ) ? array_map( 'absint', wp_unslash( $_POST['wbam_service_direct_item_stock'] ) ) : array();
		$posted_stock          = 'item' === $assignment_type ? $posted_direct_stock : $posted_location_stock;
		foreach ( $this->get_catalog_posts( PostTypes::ITEM ) as $item ) {
			$stock_map = get_post_meta( $item->ID, '_wbam_service_stock', true );
			$stock_map = is_array( $stock_map ) ? $stock_map : array();
			if ( in_array( $item->ID, $item_ids, true ) ) {
				$stock_map[ $post_id ] = isset( $posted_stock[ $item->ID ] ) ? max( 0, absint( $posted_stock[ $item->ID ] ) ) : 0;
			} else {
				unset( $stock_map[ $post_id ] );
			}
			update_post_meta( $item->ID, '_wbam_service_stock', $stock_map );
		}
		update_post_meta($post_id,'_wbam_inventory_mode','core_item'); update_post_meta($post_id,'_wbam_inventory_scope','item'); delete_post_meta($post_id,'_wbam_total_quantity');
		update_post_meta($post_id,'_wbam_min_quantity',$min); update_post_meta($post_id,'_wbam_max_quantity',$max); update_post_meta($post_id,'_wbam_default_quantity',$default); update_post_meta($post_id,'_wbam_quantity_step',$step); update_post_meta($post_id,'_wbam_base_price',$price);
		update_post_meta($post_id,'_wbam_assignment_type',$assignment_type); update_post_meta($post_id,'_wbam_assignment_target_id',$target_id); update_post_meta($post_id,'_wbam_location_id',$location_id); update_post_meta($post_id,'_wbam_item_ids',$item_ids); delete_post_meta($post_id,'_wbam_item_rules');
		$this->sync_entity_to_items( $post_id, '_wbam_service_ids', $item_ids );
	}

	/**
	 * Render table headers.
	 *
	 * @param string $tab Active tab.
	 */
	private function render_list_header( string $tab ): void {
		?>
		<tr>
			<th><?php esc_html_e( 'Name', 'jmdl-web-booking-availability-manager' ); ?></th>
			<?php if ( 'locations' === $tab ) : ?>
				<th><?php esc_html_e( 'Bookable Items', 'jmdl-web-booking-availability-manager' ); ?></th>
			<?php elseif ( 'items' === $tab ) : ?>
				<th><?php esc_html_e( 'Type', 'jmdl-web-booking-availability-manager' ); ?></th>
				<th><?php esc_html_e( 'Venue / Court', 'jmdl-web-booking-availability-manager' ); ?></th>
				<th><?php esc_html_e( 'Resources', 'jmdl-web-booking-availability-manager' ); ?></th>
				<th><?php esc_html_e( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ); ?></th>
				<th><?php esc_html_e( 'Price', 'jmdl-web-booking-availability-manager' ); ?></th>
			<?php elseif ( 'resources' === $tab ) : ?>
				<th><?php esc_html_e( 'Venue / Court', 'jmdl-web-booking-availability-manager' ); ?></th>
				<th><?php esc_html_e( 'Used by Bookable Items', 'jmdl-web-booking-availability-manager' ); ?></th>
			<?php else : ?>
				<th><?php esc_html_e( 'Assigned Items', 'jmdl-web-booking-availability-manager' ); ?></th>
				<th><?php esc_html_e( 'Available Quantity', 'jmdl-web-booking-availability-manager' ); ?></th>
				<th><?php esc_html_e( 'Base Price', 'jmdl-web-booking-availability-manager' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></th>
			<th class="wbam-actions-column"><?php esc_html_e( 'Actions', 'jmdl-web-booking-availability-manager' ); ?></th>
		</tr>
		<?php
	}

	/**
	 * Render one list row.
	 *
	 * @param string  $tab  Active tab.
	 * @param WP_Post $post Catalog post.
	 */
	private function render_list_row( string $tab, WP_Post $post ): void {
		$edit_url   = $this->catalog_url(
			$tab,
			array(
				'catalog_action' => 'edit',
				'entity_id'      => $post->ID,
				'wbam_edit'      => $post->ID,
			)
		);
		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'    => 'wbam_delete_catalog_entity',
					'tab'       => $tab,
					'entity_id' => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'wbam_delete_catalog_entity_' . $post->ID
		);
		?>
		<tr>
			<td>
				<div class="wbam-catalog-title">
					<strong><a data-wbam-catalog-edit href="<?php echo esc_url( $edit_url ); ?>"><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 echo esc_html( $post->post_title ?: sprintf( __( '(no title) #%d', 'jmdl-web-booking-availability-manager' ), $post->ID ) ); ?></a></strong>
					<?php if ( $post->post_name ) : ?>
						<code class="wbam-catalog-slug"><?php echo esc_html( $post->post_name ); ?></code>
					<?php endif; ?>
				</div>
				<?php if ( $post->post_content ) : ?>
					<div class="wbam-row-description"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $post->post_content ), 18 ) ); ?></div>
				<?php endif; ?>
			</td>
			<?php if ( 'locations' === $tab ) : ?>
				<td><?php echo esc_html( (string) $this->count_related_by_location( PostTypes::ITEM, $post->ID ) ); ?></td>
			<?php elseif ( 'items' === $tab ) : ?>
				<td><?php echo esc_html( $this->get_item_types()[ (string) get_post_meta( $post->ID, '_wbam_item_type', true ) ] ?? __( 'Activity', 'jmdl-web-booking-availability-manager' ) ); ?></td>
				<td><?php echo esc_html( $this->get_related_title( absint( get_post_meta( $post->ID, '_wbam_location_id', true ) ) ) ); ?></td>
				<td><?php $this->render_related_names( $this->get_id_list( $post->ID, '_wbam_resource_ids' ) ); ?></td>
				<td><?php $this->render_related_names( $this->get_id_list( $post->ID, '_wbam_service_ids' ) ); ?></td>
				<td>
					<?php
					$price_mode   = (string) get_post_meta( $post->ID, '_wbam_item_price_mode', true ) ?: 'per_hour';
					$price_amount = max( 0, (float) get_post_meta( $post->ID, '_wbam_item_price_amount', true ) );
					$currency     = (string) get_option( 'wbam_currency', 'PHP' );

					if ( $price_amount > 0 ) {
						echo esc_html(
							sprintf(
								'%1$s %2$s%3$s',
								$currency,
								number_format_i18n( $price_amount, 2 ),
								'per_hour' === $price_mode ? ' / hour' : ' / booking'
							)
						);
					} else {
						echo esc_html__( 'Not set', 'jmdl-web-booking-availability-manager' );
					}
					?>
				</td>
			<?php elseif ( 'resources' === $tab ) : ?>
				<td><?php echo esc_html( $this->get_related_title( absint( get_post_meta( $post->ID, '_wbam_location_id', true ) ) ) ); ?></td>
				<td><?php $this->render_related_names( $this->get_id_list( $post->ID, '_wbam_item_ids' ) ); ?></td>
			<?php else : ?>
				<td><?php $this->render_related_names( $this->get_id_list( $post->ID, '_wbam_item_ids' ) ); ?></td>
				<td><?php echo esc_html( $this->format_service_item_stock_summary( $post->ID ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (float) get_post_meta( $post->ID, '_wbam_base_price', true ), 2 ) ); ?></td>
			<?php endif; ?>
			<td><span class="wbam-status-badge wbam-status-<?php echo esc_attr( $post->post_status ); ?>"><?php echo 'publish' === $post->post_status ? esc_html__( 'Active', 'jmdl-web-booking-availability-manager' ) : esc_html__( 'Inactive', 'jmdl-web-booking-availability-manager' ); ?></span></td>
			<td class="wbam-row-actions">
				<a class="button button-small" data-wbam-catalog-edit href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'jmdl-web-booking-availability-manager' ); ?></a>
				<a class="button-link-delete wbam-delete-link" href="<?php echo esc_url( $delete_url ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Delete this Catalog record permanently?', 'jmdl-web-booking-availability-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'jmdl-web-booking-availability-manager' ); ?></a>
			</td>
		</tr>
		<?php
	}

	/** Summarize Core per-Bookable-Item stock for a Service/Add-on. */
	private function format_service_item_stock_summary( int $service_id ): string {
		$item_ids = $this->get_id_list( $service_id, '_wbam_item_ids' );
		if ( ! $item_ids ) {
			return '—';
		}
		$parts = array();
		foreach ( $item_ids as $item_id ) {
			$stock_map = get_post_meta( $item_id, '_wbam_service_stock', true );
			$stock_map = is_array( $stock_map ) ? $stock_map : array();
			$qty = isset( $stock_map[ $service_id ] ) ? max( 0, absint( $stock_map[ $service_id ] ) ) : 0;
			$name = get_the_title( $item_id );
			/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
			$parts[] = sprintf( '%s: %s', $name ?: '#' . $item_id, 0 === $qty ? __( 'Unlimited', 'jmdl-web-booking-availability-manager' ) : number_format_i18n( $qty ) );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Render assignment checklist with useful location and status labels.
	 *
	 * @param string $name          Field name.
	 * @param string $post_type     Catalog post type.
	 * @param int[]  $selected_ids  Selected IDs.
	 * @param string $empty_message Message when there are no records.
	 */
	private function render_assignment_checklist( string $name, string $post_type, array $selected_ids, string $empty_message, int $location_filter = 0 ): void {
		$posts = $this->get_catalog_posts( $post_type );
		if ( $location_filter ) {
			$posts = array_values( array_filter( $posts, static function ( WP_Post $post ) use ( $location_filter ): bool {
				return absint( get_post_meta( $post->ID, '_wbam_location_id', true ) ) === $location_filter;
			} ) );
		}

		if ( ! $posts ) {
			echo '<p class="description">' . esc_html( $empty_message ) . '</p>';
			return;
		}
		?>
		<div class="wbam-assignment-checklist" data-wbam-assignment-checklist data-post-type="<?php echo esc_attr( $post_type ); ?>">
			<?php foreach ( $posts as $catalog_post ) : ?>
				<?php
				$location_id   = absint( get_post_meta( $catalog_post->ID, '_wbam_location_id', true ) );
				$location_name = $location_id ? get_the_title( $location_id ) : '';
				?>
				<label data-wbam-assignment-location="<?php echo esc_attr( (string) $location_id ); ?>">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( (string) $catalog_post->ID ); ?>" <?php checked( in_array( $catalog_post->ID, $selected_ids, true ) ); ?>>
					<span>
						<strong><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 echo esc_html( $catalog_post->post_title ?: sprintf( __( '(no title) #%d', 'jmdl-web-booking-availability-manager' ), $catalog_post->ID ) ); ?></strong>
						<small>
							<?php
							$details = array();
							if ( $location_name ) {
								$details[] = $location_name;
							}
							$details[] = 'publish' === $catalog_post->post_status ? __( 'Active', 'jmdl-web-booking-availability-manager' ) : __( 'Inactive', 'jmdl-web-booking-availability-manager' );
							echo esc_html( implode( ' · ', $details ) );
							?>
						</small>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
	}


	/**
	 * Return Bookable Items that currently use a Resource.
	 *
	 * @return WP_Post[]
	 */
	private function items_assigned_to_resource( int $resource_id, int $location_id = 0 ): array {
		$items = $this->get_catalog_posts( PostTypes::ITEM );
		return array_values(
			array_filter(
				$items,
				function ( WP_Post $item ) use ( $resource_id, $location_id ): bool {
					if ( $location_id && absint( get_post_meta( $item->ID, '_wbam_location_id', true ) ) !== $location_id ) {
						return false;
					}
					return in_array( $resource_id, $this->get_id_list( $item->ID, '_wbam_resource_ids' ), true );
				}
			)
		);
	}

	/** Filter IDs to records belonging to one Location. */
	private function filter_ids_by_location( array $ids, int $location_id ): array {
		if ( ! $location_id ) {
			return array();
		}
		return array_values(
			array_filter(
				array_map( 'absint', $ids ),
				static function ( int $id ) use ( $location_id ): bool {
					return absint( get_post_meta( $id, '_wbam_location_id', true ) ) === $location_id;
				}
			)
		);
	}

	/** Render Resource Options overview. */
	private function render_resource_options_list(): void {
		$resources = $this->get_catalog_posts( PostTypes::RESOURCE );
		?>
		<div class="wbam-panel-header">
			<div><h2><?php esc_html_e( 'Resource Options', 'jmdl-web-booking-availability-manager' ); ?></h2>
			<p><?php esc_html_e( 'Configure physical segments and customer-selectable options for Divisible Resources. Option visibility can be limited to specific Bookable Items.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
		</div>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Resource', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Location', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Mode', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Used by Items', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Structure', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Actions', 'jmdl-web-booking-availability-manager' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $resources as $resource ) : ?>
				<?php $mode = sanitize_key( (string) get_post_meta( $resource->ID, '_wbam_resource_mode', true ) ); $location_id = absint( get_post_meta( $resource->ID, '_wbam_location_id', true ) ); $items = $this->items_assigned_to_resource( $resource->ID, $location_id ); ?>
				<tr>
					<td><strong><?php echo esc_html( $resource->post_title ); ?></strong></td>
					<td><?php echo esc_html( $this->get_related_title( $location_id ) ); ?></td>
					<td><?php echo esc_html( $this->get_resource_modes()[ $mode ] ?? ucfirst( $mode ) ); ?></td>
					<td><?php echo esc_html( $items ? implode( ', ', wp_list_pluck( $items, 'post_title' ) ) : '—' ); ?></td>
					<td><?php echo esc_html( $this->format_resource_structure( $resource->ID ) ); ?></td>
					<td><?php if ( 'divisible' === $mode ) : ?><a class="button button-small" href="<?php echo esc_url( $this->catalog_url( 'resource-options', array( 'catalog_action' => 'edit', 'entity_id' => $resource->ID ) ) ); ?>"><?php esc_html_e( 'Manage Options', 'jmdl-web-booking-availability-manager' ); ?></a><?php else : ?><span class="description"><?php esc_html_e( 'Divisible only', 'jmdl-web-booking-availability-manager' ); ?></span><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** Render one Divisible Resource's segment and option editor. */
	private function render_resource_options_form( int $resource_id ): void {
		if ( PostTypes::RESOURCE !== get_post_type( $resource_id ) ) { $this->render_resource_options_list(); return; }
		$mode = sanitize_key( (string) get_post_meta( $resource_id, '_wbam_resource_mode', true ) );
		$location_id = absint( get_post_meta( $resource_id, '_wbam_location_id', true ) );
		$segments = get_post_meta( $resource_id, '_wbam_segments', true ); $segments = is_array( $segments ) ? $segments : array();
		$options = get_post_meta( $resource_id, '_wbam_resource_options', true ); $options = is_array( $options ) ? $options : array();
		$assigned_items = $this->items_assigned_to_resource( $resource_id, $location_id );
		?>
		<div class="wbam-panel-header"><div><h2><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 echo esc_html( sprintf( __( 'Resource Options: %s', 'jmdl-web-booking-availability-manager' ), get_the_title( $resource_id ) ) ); ?></h2><p><?php esc_html_e( 'Physical segments drive conflicts. Each customer-selectable option can be limited to the Bookable Items that should see it.', 'jmdl-web-booking-availability-manager' ); ?></p></div><a class="button" href="<?php echo esc_url( $this->catalog_url( 'resource-options' ) ); ?>"><?php esc_html_e( 'Back to list', 'jmdl-web-booking-availability-manager' ); ?></a></div>
		<?php if ( 'divisible' !== $mode ) : ?><div class="notice notice-warning inline"><p><?php esc_html_e( 'Only Divisible Resources use Resource Options. Change the Resource mode to Divisible first.', 'jmdl-web-booking-availability-manager' ); ?></p></div><?php return; endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wbam_save_resource_options"><input type="hidden" name="resource_id" value="<?php echo esc_attr( (string) $resource_id ); ?>">
			<?php wp_nonce_field( 'wbam_save_resource_options_' . $resource_id, 'wbam_nonce' ); ?>
			<div class="wbam-form-card"><h3><?php esc_html_e( 'Physical segments', 'jmdl-web-booking-availability-manager' ); ?></h3><p><?php esc_html_e( 'Create the smallest physical areas. Any two options that use at least one of the same segments conflict automatically.', 'jmdl-web-booking-availability-manager' ); ?></p>
			<table class="widefat striped wbam-repeater-table" data-wbam-segments-table><thead><tr><th><?php esc_html_e( 'Segment name', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Key', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Action', 'jmdl-web-booking-availability-manager' ); ?></th></tr></thead><tbody>
			<?php foreach ( array_values( $segments ) as $index => $segment ) : ?><tr data-wbam-segment-row data-index="<?php echo esc_attr( (string) $index ); ?>"><td><input class="regular-text" data-wbam-segment-name type="text" name="wbam_segments[<?php echo esc_attr( (string) $index ); ?>][name]" value="<?php echo esc_attr( (string) ( $segment['name'] ?? '' ) ); ?>"></td><td><input class="regular-text code" data-wbam-segment-key type="text" name="wbam_segments[<?php echo esc_attr( (string) $index ); ?>][key]" value="<?php echo esc_attr( (string) ( $segment['key'] ?? '' ) ); ?>"></td><td><button type="button" class="button-link-delete" data-wbam-remove-row><?php esc_html_e( 'Remove', 'jmdl-web-booking-availability-manager' ); ?></button></td></tr><?php endforeach; ?>
			</tbody></table><p><button type="button" class="button" data-wbam-add-segment><?php esc_html_e( 'Add segment', 'jmdl-web-booking-availability-manager' ); ?></button></p></div>
			<div class="wbam-form-card"><h3><?php esc_html_e( 'Customer-selectable options', 'jmdl-web-booking-availability-manager' ); ?></h3><p><?php esc_html_e( 'Example: one Resource option may be available only to one Bookable Item, while other Resource options can be shared by several items.', 'jmdl-web-booking-availability-manager' ); ?></p>
			<table class="widefat striped wbam-repeater-table" data-wbam-options-table><thead><tr><th><?php esc_html_e( 'Option', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Key', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Assigned Bookable Items', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Pricing', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Uses segments', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Action', 'jmdl-web-booking-availability-manager' ); ?></th></tr></thead><tbody>
			<?php foreach ( array_values( $options ) as $index => $option ) : $selected_segments = isset( $option['segments'] ) && is_array( $option['segments'] ) ? array_map( 'sanitize_title', $option['segments'] ) : array(); $selected_items = isset( $option['item_ids'] ) && is_array( $option['item_ids'] ) ? array_map( 'absint', $option['item_ids'] ) : array(); if ( ! $selected_items ) { $selected_items = array_map( static function ( WP_Post $p ): int { return $p->ID; }, $assigned_items ); } ?>
			<tr data-wbam-option-row data-index="<?php echo esc_attr( (string) $index ); ?>"><td><input class="regular-text" data-wbam-option-name type="text" name="wbam_options[<?php echo esc_attr( (string) $index ); ?>][name]" value="<?php echo esc_attr( (string) ( $option['name'] ?? '' ) ); ?>"></td><td><input class="regular-text code" data-wbam-option-key type="text" name="wbam_options[<?php echo esc_attr( (string) $index ); ?>][key]" value="<?php echo esc_attr( (string) ( $option['key'] ?? '' ) ); ?>"></td>
			<td><div class="wbam-segment-checklist"><?php foreach ( $assigned_items as $item ) : ?><label><input type="checkbox" name="wbam_options[<?php echo esc_attr( (string) $index ); ?>][item_ids][]" value="<?php echo esc_attr( (string) $item->ID ); ?>" <?php checked( in_array( $item->ID, $selected_items, true ) ); ?>> <?php echo esc_html( $item->post_title ); ?></label><?php endforeach; ?></div></td>
			<td><?php $ps = sanitize_key( (string) ( $option['price_source'] ?? 'inherit' ) ); $pm = sanitize_key( (string) ( $option['price_mode'] ?? 'per_hour' ) ); $pa = max( 0, (float) ( $option['price_amount'] ?? 0 ) ); ?><select name="wbam_options[<?php echo esc_attr( (string) $index ); ?>][price_source]" data-wbam-option-price-source><option value="inherit" <?php selected( $ps, 'inherit' ); ?>><?php esc_html_e( 'Inherit Item price', 'jmdl-web-booking-availability-manager' ); ?></option><option value="override" <?php selected( $ps, 'override' ); ?>><?php esc_html_e( 'Override price', 'jmdl-web-booking-availability-manager' ); ?></option></select><div class="wbam-option-price-fields" <?php echo 'override' !== $ps ? 'hidden' : ''; ?>><select name="wbam_options[<?php echo esc_attr( (string) $index ); ?>][price_mode]"><option value="per_hour" <?php selected( $pm, 'per_hour' ); ?>><?php esc_html_e( 'Per hour', 'jmdl-web-booking-availability-manager' ); ?></option><option value="fixed" <?php selected( $pm, 'fixed' ); ?>><?php esc_html_e( 'Fixed / booking', 'jmdl-web-booking-availability-manager' ); ?></option></select><input type="number" min="0" step="0.01" name="wbam_options[<?php echo esc_attr( (string) $index ); ?>][price_amount]" value="<?php echo esc_attr( (string) $pa ); ?>"></div></td>
			<td><div class="wbam-segment-checklist" data-wbam-option-segments><?php foreach ( $segments as $segment ) : $sk = sanitize_title( (string) ( $segment['key'] ?? '' ) ); if ( ! $sk ) continue; ?><label><input type="checkbox" name="wbam_options[<?php echo esc_attr( (string) $index ); ?>][segments][]" value="<?php echo esc_attr( $sk ); ?>" <?php checked( in_array( $sk, $selected_segments, true ) ); ?>> <?php echo esc_html( (string) ( $segment['name'] ?? $sk ) ); ?></label><?php endforeach; ?></div></td><td><button type="button" class="button-link-delete" data-wbam-remove-row><?php esc_html_e( 'Remove', 'jmdl-web-booking-availability-manager' ); ?></button></td></tr>
			<?php endforeach; ?></tbody></table><p><button type="button" class="button" data-wbam-add-option><?php esc_html_e( 'Add selectable option', 'jmdl-web-booking-availability-manager' ); ?></button></p></div>
			<?php submit_button( __( 'Save Resource Options', 'jmdl-web-booking-availability-manager' ) ); ?>
		</form>
		<?php
	}

	/** Save Resource Options from the dedicated tab. */
	public function handle_save_resource_options(): void {
		$this->guard();
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		if ( ! $resource_id || PostTypes::RESOURCE !== get_post_type( $resource_id ) ) { $this->redirect_with_error( 'resource-options', 'invalid_record' ); }
		check_admin_referer( 'wbam_save_resource_options_' . $resource_id, 'wbam_nonce' );
		if ( 'divisible' !== sanitize_key( (string) get_post_meta( $resource_id, '_wbam_resource_mode', true ) ) ) { $this->redirect_with_error( 'resource-options', 'invalid_record', $resource_id ); }
		$segments = $this->sanitize_segments( isset( $_POST['wbam_segments'] ) ? map_deep( wp_unslash( $_POST['wbam_segments'] ), 'sanitize_text_field' ) : array() );
		$options  = $this->sanitize_resource_options( isset( $_POST['wbam_options'] ) ? map_deep( wp_unslash( $_POST['wbam_options'] ), 'sanitize_text_field' ) : array(), $segments, $resource_id );
		update_post_meta( $resource_id, '_wbam_segments', $segments );
		update_post_meta( $resource_id, '_wbam_resource_options', $options );
		wp_safe_redirect( add_query_arg( array( 'page' => 'wbam-catalog', 'tab' => 'resource-options', 'catalog_action' => 'edit', 'entity_id' => $resource_id, 'wbam_notice' => 'saved' ), admin_url( 'admin.php' ) ) ); exit;
	}

	/**
	 * Render service assignment table.
	 *
	 * @param int   $service_id Service ID.
	 * @param int[] $item_ids   Assigned items.
	 */
	private function render_service_assignment_rules( int $service_id, array $item_ids ): void {
		$items = $this->get_catalog_posts( PostTypes::ITEM );

		if ( ! $items ) {
			echo '<p class="description">' . esc_html__( 'Create at least one Bookable Item first.', 'jmdl-web-booking-availability-manager' ) . '</p>';
			return;
		}

		$stored_rules = get_post_meta( $service_id, '_wbam_item_rules', true );
		$rule_map     = array();

		if ( is_array( $stored_rules ) ) {
			foreach ( $stored_rules as $rule ) {
				if ( is_array( $rule ) && ! empty( $rule['item_id'] ) ) {
					$rule_map[ absint( $rule['item_id'] ) ] = $rule;
				}
			}
		}
		?>
		<div class="wbam-table-scroll">
			<table class="widefat striped wbam-assignment-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Use', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Minimum', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Maximum', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Default', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Step', 'jmdl-web-booking-availability-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $index => $item ) : ?>
						<?php
						$rule     = isset( $rule_map[ $item->ID ] ) ? $rule_map[ $item->ID ] : array();
						$assigned = in_array( $item->ID, $item_ids, true );
						?>
						<tr>
							<td>
								<input type="hidden" name="wbam_service_item_rules[<?php echo esc_attr( (string) $index ); ?>][item_id]" value="<?php echo esc_attr( (string) $item->ID ); ?>">
								<input type="checkbox" name="wbam_service_item_rules[<?php echo esc_attr( (string) $index ); ?>][assigned]" value="1" <?php checked( $assigned ); ?>>
							</td>
							<td>
								<strong><?php echo esc_html( $item->post_title ); ?></strong>
								<?php $this->render_small_location( $item->ID ); ?>
							</td>
							<td><input type="number" min="0" step="1" name="wbam_service_item_rules[<?php echo esc_attr( (string) $index ); ?>][min]" value="<?php echo esc_attr( isset( $rule['min'] ) ? (string) absint( $rule['min'] ) : '' ); ?>" placeholder="<?php esc_attr_e( 'Global', 'jmdl-web-booking-availability-manager' ); ?>"></td>
							<td><input type="number" min="0" step="1" name="wbam_service_item_rules[<?php echo esc_attr( (string) $index ); ?>][max]" value="<?php echo esc_attr( isset( $rule['max'] ) ? (string) absint( $rule['max'] ) : '' ); ?>" placeholder="<?php esc_attr_e( 'Global', 'jmdl-web-booking-availability-manager' ); ?>"></td>
							<td><input type="number" min="0" step="1" name="wbam_service_item_rules[<?php echo esc_attr( (string) $index ); ?>][default]" value="<?php echo esc_attr( isset( $rule['default'] ) ? (string) absint( $rule['default'] ) : '' ); ?>" placeholder="<?php esc_attr_e( 'Global', 'jmdl-web-booking-availability-manager' ); ?>"></td>
							<td><input type="number" min="1" step="1" name="wbam_service_item_rules[<?php echo esc_attr( (string) $index ); ?>][step]" value="<?php echo esc_attr( isset( $rule['step'] ) ? (string) max( 1, absint( $rule['step'] ) ) : '' ); ?>" placeholder="<?php esc_attr_e( 'Global', 'jmdl-web-booking-availability-manager' ); ?>"></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="description"><?php esc_html_e( 'Assign this add-on to the Bookable Items where it should appear. Leave override fields blank to use the default quantity rules.', 'jmdl-web-booking-availability-manager' ); ?></p>
		<?php
	}

	/**
	 * Store a caught Catalog runtime error for the current administrator.
	 *
	 * @param \Throwable $exception Runtime exception or PHP Error.
	 * @param string     $tab       Catalog tab.
	 * @param int        $post_id   Catalog record ID when available.
	 */
	private function store_runtime_error( \Throwable $exception, string $tab, int $post_id ): void {
		$user_id = get_current_user_id();

		$details = array(
			'message' => sanitize_text_field( $exception->getMessage() ),
			'file'    => sanitize_file_name( basename( $exception->getFile() ) ),
			'line'    => absint( $exception->getLine() ),
			'tab'     => sanitize_key( $tab ),
			'post_id' => absint( $post_id ),
		);

		if ( $user_id ) {
			set_transient( 'wbam_catalog_runtime_error_' . $user_id, $details, 5 * MINUTE_IN_SECONDS );
		}

	}

	/**
	 * Retrieve and delete the current administrator's last Catalog error.
	 *
	 * @return array<string,mixed>
	 */
	private function pull_runtime_error(): array {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return array();
		}

		$key     = 'wbam_catalog_runtime_error_' . $user_id;
		$details = get_transient( $key );
		delete_transient( $key );

		return is_array( $details ) ? $details : array();
	}

	/**
	 * Render standard Catalog notices.
	 */
	private function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$notice = isset( $_GET['wbam_notice'] ) ? sanitize_key( wp_unslash( $_GET['wbam_notice'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$error  = isset( $_GET['wbam_error'] ) ? sanitize_key( wp_unslash( $_GET['wbam_error'] ) ) : '';

		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Catalog record saved. Assignments have been synchronized.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		} elseif ( 'deleted' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Catalog record deleted.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		}

		if ( $error ) {
			$messages = array(
				'invalid_tab'        => __( 'The selected Catalog section is invalid.', 'jmdl-web-booking-availability-manager' ),
				'missing_name'       => __( 'Please enter a name before saving.', 'jmdl-web-booking-availability-manager' ),
				'invalid_record'     => __( 'The selected Catalog record is invalid.', 'jmdl-web-booking-availability-manager' ),
				'invalid_duration_multiple' => __( 'When Follow selected duration is enabled, Maximum hours must be 0 or an exact multiple of Minimum hours.', 'jmdl-web-booking-availability-manager' ),
				'save_failed'        => __( 'WordPress could not save the Catalog record.', 'jmdl-web-booking-availability-manager' ),
				'delete_failed'      => __( 'WordPress could not delete the Catalog record.', 'jmdl-web-booking-availability-manager' ),
				'runtime_save_error' => __( 'WBAM stopped a Catalog save error before WordPress displayed a critical-error page.', 'jmdl-web-booking-availability-manager' ),
			);
			$message = isset( $messages[ $error ] ) ? $messages[ $error ] : __( 'An unexpected Catalog error occurred.', 'jmdl-web-booking-availability-manager' );
			echo '<div class="notice notice-error"><p><strong>' . esc_html( $message ) . '</strong></p>';

			if ( 'runtime_save_error' === $error ) {
				$details = $this->pull_runtime_error();

				if ( $details ) {
					echo '<p><code>' . esc_html(
						sprintf(
							/* translators: 1: error message, 2: PHP file name, 3: line number. */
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
	 * Get current Catalog tab.
	 */
	private function get_active_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'locations';
		return isset( $this->tabs[ $tab ] ) ? $tab : 'locations';
	}

	/**
	 * Build one Catalog URL.
	 *
	 * @param string              $tab  Catalog tab.
	 * @param array<string,mixed> $args Additional query args.
	 */
	private function catalog_url( string $tab, array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'wbam-catalog',
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Redirect after a failed operation.
	 *
	 * @param string $tab     Catalog tab.
	 * @param string $error   Error code.
	 * @param int    $post_id Optional current record.
	 */
	private function redirect_with_error( string $tab, string $error, int $post_id = 0 ): void {
		$args = array(
			'page'       => 'wbam-catalog',
			'tab'        => isset( $this->tabs[ $tab ] ) ? $tab : 'locations',
			'wbam_error' => $error,
		);

		if ( $post_id ) {
			$args['catalog_action'] = 'edit';
			$args['entity_id']      = $post_id;
		} else {
			$args['catalog_action'] = 'new';
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Capability guard.
	 */
	private function guard(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the WBAM Catalog.', 'jmdl-web-booking-availability-manager' ) );
		}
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
	 * Count records for a tab.
	 *
	 * @param string $post_type Catalog post type.
	 */
	private function count_posts( string $post_type ): int {
		return count( $this->get_catalog_posts( $post_type ) );
	}

	/**
	 * Render a Catalog post select.
	 *
	 * @param string $name        Input name.
	 * @param string $post_type   Catalog post type.
	 * @param int    $selected    Selected ID.
	 * @param string $empty_label Empty option.
	 */
	private function render_post_select( string $name, string $post_type, int $selected, string $empty_label ): void {
		$posts = $this->get_catalog_posts( $post_type );
		?>
		<select id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>">
			<option value="0"><?php echo esc_html( $empty_label ); ?></option>
			<?php foreach ( $posts as $catalog_post ) : ?>
				<option value="<?php echo esc_attr( (string) $catalog_post->ID ); ?>" <?php selected( $selected, $catalog_post->ID ); ?>>
					<?php echo esc_html( $catalog_post->post_title ); ?>
					<?php echo 'draft' === $catalog_post->post_status ? esc_html__( ' — Inactive', 'jmdl-web-booking-availability-manager' ) : ''; ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Get normalized ID-list metadata.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 *
	 * @return int[]
	 */
	private function get_id_list( int $post_id, string $key ): array {
		$value = get_post_meta( $post_id, $key, true );
		return is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ) : array();
	}

	/**
	 * Sanitize one related ID.
	 *
	 * @param mixed  $raw_id    Submitted value.
	 * @param string $post_type Expected post type.
	 */
	private function sanitize_related_id( $raw_id, string $post_type ): int {
		$id = absint( $raw_id );
		return $id && get_post_type( $id ) === $post_type ? $id : 0;
	}

	/**
	 * Sanitize Catalog relationship IDs.
	 *
	 * @param mixed  $raw_ids   Submitted IDs.
	 * @param string $post_type Expected post type.
	 *
	 * @return int[]
	 */
	private function sanitize_id_list( $raw_ids, string $post_type ): array {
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
	 * Sanitize physical resource segments.
	 *
	 * @param mixed $raw_segments Submitted rows.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function sanitize_segments( $raw_segments ): array {
		$raw_segments = is_array( $raw_segments ) ? wp_unslash( $raw_segments ) : array();
		$segments     = array();
		$seen         = array();

		foreach ( $raw_segments as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			$key  = isset( $row['key'] ) ? sanitize_title( $row['key'] ) : sanitize_title( $name );

			if ( '' === $name || '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$segments[]   = array(
				'name' => $name,
				'key'  => $key,
			);
		}

		return $segments;
	}

	/**
	 * Sanitize selectable resource options.
	 *
	 * @param mixed                                         $raw_options Submitted rows.
	 * @param array<int,array<string,string>>                $segments   Valid segments.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function sanitize_resource_options( $raw_options, array $segments, int $resource_id = 0 ): array {
		$raw_options = is_array( $raw_options ) ? wp_unslash( $raw_options ) : array();
		$valid_keys  = wp_list_pluck( $segments, 'key' );
		$allowed_item_ids = $resource_id ? array_map( static function ( WP_Post $item ): int { return $item->ID; }, $this->items_assigned_to_resource( $resource_id, absint( get_post_meta( $resource_id, '_wbam_location_id', true ) ) ) ) : array();
		$options     = array();
		$seen        = array();

		foreach ( $raw_options as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			$key  = isset( $row['key'] ) ? sanitize_title( $row['key'] ) : sanitize_title( $name );

			if ( '' === $name || '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}

			$selected = isset( $row['segments'] ) && is_array( $row['segments'] )
				? array_map( 'sanitize_title', $row['segments'] )
				: array();
			$selected = array_values( array_intersect( array_unique( $selected ), $valid_keys ) );

			if ( ! $selected ) {
				continue;
			}

			$price_source = isset( $row['price_source'] ) ? sanitize_key( $row['price_source'] ) : 'inherit';
			$price_source = in_array( $price_source, array( 'inherit', 'override' ), true ) ? $price_source : 'inherit';
			$price_mode = isset( $row['price_mode'] ) ? sanitize_key( $row['price_mode'] ) : 'per_hour';
			$price_mode = in_array( $price_mode, array( 'per_hour', 'fixed' ), true ) ? $price_mode : 'per_hour';
			$price_amount = isset( $row['price_amount'] ) ? max( 0, (float) $row['price_amount'] ) : 0.0;
			$selected_items = isset( $row['item_ids'] ) && is_array( $row['item_ids'] ) ? array_values( array_intersect( array_map( 'absint', wp_unslash( $row['item_ids'] ) ), $allowed_item_ids ) ) : array();

			$seen[ $key ] = true;
			$options[]    = array(
				'name'         => $name,
				'key'          => $key,
				'segments'     => $selected,
				'price_source' => $price_source,
				'price_mode'   => $price_mode,
				'price_amount' => $price_amount,
				'item_ids'     => $selected_items,
			);
		}

		return $options;
	}

	/**
	 * Sanitize per-item Service assignment rows.
	 *
	 * @param mixed $raw_rules Submitted rules.
	 *
	 * @return array<int,array<string,int>>
	 */
	private function sanitize_service_item_rules( $raw_rules ): array {
		$raw_rules = is_array( $raw_rules ) ? wp_unslash( $raw_rules ) : array();
		$rules     = array();
		$seen      = array();

		foreach ( $raw_rules as $row ) {
			if ( ! is_array( $row ) || empty( $row['assigned'] ) ) {
				continue;
			}

			$item_id = isset( $row['item_id'] ) ? absint( $row['item_id'] ) : 0;

			if ( ! $item_id || get_post_type( $item_id ) !== PostTypes::ITEM || isset( $seen[ $item_id ] ) ) {
				continue;
			}

			$seen[ $item_id ] = true;
			$rule             = array( 'item_id' => $item_id );

			foreach ( array( 'min', 'max', 'default' ) as $field ) {
				if ( isset( $row[ $field ] ) && '' !== (string) $row[ $field ] ) {
					$rule[ $field ] = absint( $row[ $field ] );
				}
			}

			if ( isset( $rule['min'], $rule['max'] ) && $rule['max'] > 0 && $rule['max'] < $rule['min'] ) {
				$rule['max'] = $rule['min'];
			}

			if ( isset( $rule['default'] ) ) {
				if ( isset( $rule['min'] ) ) {
					$rule['default'] = max( $rule['min'], $rule['default'] );
				}
				if ( isset( $rule['max'] ) && $rule['max'] > 0 ) {
					$rule['default'] = min( $rule['max'], $rule['default'] );
				}
			}

			if ( isset( $row['step'] ) && '' !== (string) $row['step'] ) {
				$rule['step'] = max( 1, absint( $row['step'] ) );
			}

			$rules[] = $rule;
		}

		return $rules;
	}

	/**
	 * Synchronize an Item to Resource/Service records.
	 *
	 * @param int    $item_id      Item ID.
	 * @param string $entity_type  Resource or Service post type.
	 * @param string $entity_key   Entity-side assignment key.
	 * @param int[]  $selected_ids Selected entity IDs.
	 */
	private function sync_item_to_entities( int $item_id, string $entity_type, string $entity_key, array $selected_ids ): void {
		$entity_ids = get_posts(
			array(
				'post_type'      => $entity_type,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);

		foreach ( $entity_ids as $entity_id ) {
			$current = $this->get_id_list( $entity_id, $entity_key );

			if ( in_array( $entity_id, $selected_ids, true ) ) {
				$current[] = $item_id;
			} else {
				$current = array_values( array_diff( $current, array( $item_id ) ) );
			}

			$current = array_values( array_unique( array_filter( array_map( 'absint', $current ) ) ) );
			update_post_meta( $entity_id, $entity_key, $current );

			if ( PostTypes::SERVICE === $entity_type && ! in_array( $entity_id, $selected_ids, true ) ) {
				$this->remove_service_rule( $entity_id, $item_id );
			}
		}
	}

	/**
	 * Synchronize a Resource/Service to Item records.
	 *
	 * @param int    $entity_id     Resource or Service ID.
	 * @param string $item_meta_key Item-side assignment key.
	 * @param int[]  $selected_ids  Selected Item IDs.
	 */
	private function sync_entity_to_items( int $entity_id, string $item_meta_key, array $selected_ids ): void {
		$item_ids = get_posts(
			array(
				'post_type'      => PostTypes::ITEM,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);

		foreach ( $item_ids as $item_id ) {
			$current = $this->get_id_list( $item_id, $item_meta_key );

			if ( in_array( $item_id, $selected_ids, true ) ) {
				$current[] = $entity_id;
			} else {
				$current = array_values( array_diff( $current, array( $entity_id ) ) );
			}

			$current = array_values( array_unique( array_filter( array_map( 'absint', $current ) ) ) );
			update_post_meta( $item_id, $item_meta_key, $current );
		}
	}

	/**
	 * Remove a stale item override from one Service.
	 *
	 * @param int $service_id Service ID.
	 * @param int $item_id    Item ID.
	 */
	private function remove_service_rule( int $service_id, int $item_id ): void {
		$rules = get_post_meta( $service_id, '_wbam_item_rules', true );

		if ( ! is_array( $rules ) ) {
			return;
		}

		$rules = array_values(
			array_filter(
				$rules,
				static function ( $rule ) use ( $item_id ): bool {
					return ! is_array( $rule ) || absint( isset( $rule['item_id'] ) ? $rule['item_id'] : 0 ) !== $item_id;
				}
			)
		);

		update_post_meta( $service_id, '_wbam_item_rules', $rules );
	}

	/**
	 * Get item-type options.
	 *
	 * @return array<string,string>
	 */
	private function get_item_types(): array {
		return array(
			'activity'  => __( 'Activity', 'jmdl-web-booking-availability-manager' ),
			'venue'     => __( 'Venue', 'jmdl-web-booking-availability-manager' ),
			'room'      => __( 'Room', 'jmdl-web-booking-availability-manager' ),
			'court'     => __( 'Court', 'jmdl-web-booking-availability-manager' ),
			'equipment' => __( 'Equipment', 'jmdl-web-booking-availability-manager' ),
			'other'     => __( 'Other', 'jmdl-web-booking-availability-manager' ),
		);
	}

	/**
	 * Get resource modes.
	 *
	 * @return array<string,string>
	 */
	private function get_resource_modes(): array {
		return array(
			'exclusive' => __( 'Shared court / resource', 'jmdl-web-booking-availability-manager' ),
		);
	}

	/**
	 * Get service inventory modes.
	 *
	 * @return array<string,string>
	 */
	private function get_inventory_modes(): array {
		return array(
			'unlimited'   => __( 'Unlimited', 'jmdl-web-booking-availability-manager' ),
			'shared'      => __( 'Shared finite quantity', 'jmdl-web-booking-availability-manager' ),
			'dedicated'   => __( 'Dedicated quantity per Bookable Item', 'jmdl-web-booking-availability-manager' ),
			'individual'  => __( 'Individually tracked units', 'jmdl-web-booking-availability-manager' ),
		);
	}

	/**
	 * Return explanatory tab text.
	 *
	 * @param string $tab Tab key.
	 */
	private function get_tab_description( string $tab ): string {
		$descriptions = array(
			'locations' => __( 'Create venues, branches, and operating locations.', 'jmdl-web-booking-availability-manager' ),
			'items'     => __( 'Create courts, rooms, services, activities, or other customer-facing booking choices.', 'jmdl-web-booking-availability-manager' ),
			'resources' => __( 'Create physical Resources and define their capacity/conflict mode. Assign Resources from Bookable Items.', 'jmdl-web-booking-availability-manager' ),
			'resource-options' => __( 'Configure physical segments and customer-selectable options for Divisible Resources.', 'jmdl-web-booking-availability-manager' ),
			'services'  => __( 'Create optional or required additions such as lockers, equipment, chairs, cleaning, or staff.', 'jmdl-web-booking-availability-manager' ),
		);

		return $descriptions[ $tab ];
	}

	/**
	 * Format a Location address.
	 *
	 * @param int $post_id Location ID.
	 */
	private function format_address( int $post_id ): string {
		$parts = array(
			get_post_meta( $post_id, '_wbam_address_1', true ),
			get_post_meta( $post_id, '_wbam_city', true ),
			get_post_meta( $post_id, '_wbam_region', true ),
			get_post_meta( $post_id, '_wbam_country', true ),
		);

		return implode( ', ', array_filter( array_map( 'strval', $parts ) ) );
	}

	/**
	 * Count records assigned to a Location.
	 *
	 * @param string $post_type  Catalog post type.
	 * @param int    $location_id Location ID.
	 */
	private function count_related_by_location( string $post_type, int $location_id ): int {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_key'       => '_wbam_location_id',
				'meta_value'     => $location_id,
			)
		);

		return count( $ids );
	}

	/**
	 * Get a related Catalog title or fallback.
	 *
	 * @param int $post_id Related ID.
	 */
	private function get_related_title( int $post_id ): string {
		if ( ! $post_id ) {
			return '—';
		}

		$title = get_the_title( $post_id );
		return $title ? $title : '—';
	}

	/**
	 * Render compact related names.
	 *
	 * @param int[] $ids Related IDs.
	 */
	private function render_related_names( array $ids ): void {
		if ( ! $ids ) {
			echo '—';
			return;
		}

		$names = array();

		foreach ( $ids as $id ) {
			$title = get_the_title( $id );
			if ( $title ) {
				$names[] = $title;
			}
		}

		echo esc_html( $names ? implode( ', ', $names ) : '—' );
	}

	/**
	 * Format Resource segment structure.
	 *
	 * @param int $post_id Resource ID.
	 */
	private function format_resource_structure( int $post_id ): string {
		$mode = (string) get_post_meta( $post_id, '_wbam_resource_mode', true );

		if ( 'divisible' === $mode ) {
			$segments = get_post_meta( $post_id, '_wbam_segments', true );
			$options  = get_post_meta( $post_id, '_wbam_resource_options', true );
			return sprintf(
				/* translators: 1: segment count, 2: option count. */
				__( '%1$d segments / %2$d options', 'jmdl-web-booking-availability-manager' ),
				is_array( $segments ) ? count( $segments ) : 0,
				is_array( $options ) ? count( $options ) : 0
			);
		}

		if ( 'quantity' === $mode ) {
			return sprintf(
				/* translators: %d: resource quantity. */
				__( 'Quantity: %d', 'jmdl-web-booking-availability-manager' ),
				max( 1, absint( get_post_meta( $post_id, '_wbam_total_quantity', true ) ) )
			);
		}

		return '—';
	}

	/**
	 * Format Service inventory.
	 *
	 * @param int $post_id Service ID.
	 */
	private function format_service_inventory( int $post_id ): string {
		$mode  = (string) get_post_meta( $post_id, '_wbam_inventory_mode', true );
		$modes = $this->get_inventory_modes();
		$label = isset( $modes[ $mode ] ) ? $modes[ $mode ] : $modes['unlimited'];

		if ( 'unlimited' !== $mode ) {
			$label .= ' (' . absint( get_post_meta( $post_id, '_wbam_total_quantity', true ) ) . ')';
		}

		return $label;
	}

	/**
	 * Format Service scope.
	 *
	 * @param int $post_id Service ID.
	 */
	private function format_service_scope( int $post_id ): string {
		$scope = (string) get_post_meta( $post_id, '_wbam_inventory_scope', true );

		if ( 'location' === $scope ) {
			return $this->get_related_title( absint( get_post_meta( $post_id, '_wbam_location_id', true ) ) );
		}

		return __( 'Global', 'jmdl-web-booking-availability-manager' );
	}

	/**
	 * Render a small Location label for an Item.
	 *
	 * @param int $post_id Item ID.
	 */
	private function render_small_location( int $post_id ): void {
		$location_id = absint( get_post_meta( $post_id, '_wbam_location_id', true ) );

		if ( $location_id ) {
			echo '<small class="wbam-item-location">' . esc_html( get_the_title( $location_id ) ) . '</small>';
		}
	}
}
