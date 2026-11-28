<?php

namespace WBAM\Admin;

use WBAM\Activator;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the WBAM administrator sitemap and placeholder screens.
 *
 * WordPress supports one submenu level. WBAM therefore exposes the main
 * sections in the WordPress sidebar and renders each section's child pages
 * as cards. Child routes are registered as hidden admin pages so they can
 * be implemented one by one without changing the sitemap.
 */
final class Menu {

	/**
	 * Top-level admin page slug.
	 */
	private const ROOT_SLUG = 'wbam-dashboard';

	/**
	 * JMDL plugins currently grouped under the shared menu.
	 *
	 * @var array<int,array<string,string>>
	 */
	private $jmdl_grouped_menu_items = array();

	/**
	 * Top-level JMDL menu slugs hidden while the shared JMDL hub is active.
	 *
	 * @var array<int,string>
	 */
	private $jmdl_hidden_top_level_slugs = array();

	/**
	 * Sitemap definition.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private $sections = array();

	/**
	 * Lookup table for hidden child routes.
	 *
	 * @var array<string,array<string,string>>
	 */
	private $routes = array();

	/**
	 * Custom Catalog administrator.
	 *
	 * @var Catalog|null
	 */
	private $catalog = null;

	/**
	 * Custom Rules administrator.
	 *
	 * @var Rules|null
	 */
	private $rules = null;

	/**
	 * Custom Booking administrator.
	 *
	 * @var Bookings|null
	 */
	private $bookings = null;

	/** @var Customers|null */
	private $customers = null;

	/**
	 * Set up the sitemap.
	 */
	public function __construct( Catalog $catalog = null, Rules $rules = null, Bookings $bookings = null, Customers $customers = null ) {
		$this->catalog   = $catalog;
		$this->rules     = $rules;
		$this->bookings  = $bookings;
		$this->customers = $customers;
		$this->sections = $this->get_sections();
		$this->build_route_lookup();
	}

	/**
	 * Register WordPress hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_menu', array( $this, 'group_jmdl_admin_menus' ), 9999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'output_jmdl_menu_icon_styles' ) );
		add_filter( 'parent_file', array( $this, 'force_wbam_parent_menu_active' ) );
		add_filter( 'submenu_file', array( $this, 'force_wbam_submenu_active' ) );
		add_filter( 'admin_body_class', array( $this, 'add_wbam_admin_body_class' ) );
add_filter( 'admin_body_class', array( $this, 'jmdl_admin_body_class' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_footer', array( $this, 'render_app_shell_template' ) );
		add_action( 'admin_notices', array( $this, 'show_activation_notice' ) );
		add_action( 'wp_ajax_wbam_smtp_test', array( $this, 'ajax_smtp_test' ) );
		add_action( 'wp_ajax_wbam_email_template_test', array( $this, 'ajax_email_template_test' ) );
	}

	/**
	 * Official colored JMDL brand icon bundled with WBAM.
	 */
	private function jmdl_brand_icon_url(): string {
		return WBAM_URL . 'assets/admin/images/jmdl-menu-icon.png';
	}

	/**
	 * Official JMDL Plugins wordmark used in WBAM admin headers.
	 */
	private function jmdl_title_logo_url(): string {
		return WBAM_URL . 'assets/admin/images/jmdl-plugins-title-logo.png';
	}

	/**
	 * Register the top-level menu, section pages, and hidden child pages.
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'JMDL Web Booking & Availability Manager', 'jmdl-web-booking-availability-manager' ),
			__( 'JMDL Web Booking & Availability Manager', 'jmdl-web-booking-availability-manager' ),
			Activator::CAPABILITY,
			self::ROOT_SLUG,
			array( $this, 'render_dashboard' ),
			$this->jmdl_brand_icon_url(),
			56
		);

		add_submenu_page(
			self::ROOT_SLUG,
			__( 'WBAM Dashboard', 'jmdl-web-booking-availability-manager' ),
			__( 'Dashboard', 'jmdl-web-booking-availability-manager' ),
			Activator::CAPABILITY,
			self::ROOT_SLUG,
			array( $this, 'render_dashboard' )
		);

		foreach ( $this->sections as $section_key => $section ) {
			if ( 'dashboard' === $section_key ) {
				continue;
			}

			$section_slug = $section['slug'];

			$callback = function () use ( $section_key ) {
				$this->render_section( $section_key );
			};

			if ( 'bookings' === $section_key && $this->bookings ) {
				$callback = array( $this->bookings, 'render_page' );
			} elseif ( 'customers' === $section_key && $this->customers ) {
				$callback = array( $this->customers, 'render_page' );
			} elseif ( 'catalog' === $section_key && $this->catalog ) {
				$callback = array( $this->catalog, 'render_page' );
			} elseif ( 'rules' === $section_key && $this->rules ) {
				$callback = array( $this->rules, 'render_page' );
			} elseif ( 'modules' === $section_key ) {
				$callback = array( $this, 'render_modules_page' );
			} elseif ( 'shortcodes' === $section_key ) {
				$callback = array( $this, 'render_shortcodes_page' );
			} elseif ( 'settings' === $section_key ) {
				$callback = array( $this, 'render_settings_page' );
			}

			add_submenu_page(
				self::ROOT_SLUG,
				sprintf(
					/* translators: %s: WBAM section label. */
					__( 'WBAM — %s', 'jmdl-web-booking-availability-manager' ),
					$section['label']
				),
				$section['label'],
				Activator::CAPABILITY,
				$section_slug,
				$callback
			);

			foreach ( $section['children'] as $child ) {
				if ( ! empty( $child['url'] ) ) {
					continue;
				}

				add_submenu_page(
					self::ROOT_SLUG,
					sprintf(
						/* translators: %s: WBAM page label. */
						__( 'WBAM — %s', 'jmdl-web-booking-availability-manager' ),
						$child['label']
					),
					$child['label'],
					Activator::CAPABILITY,
					$child['slug'],
					function () use ( $section_key, $child ) {
						$this->render_placeholder( $section_key, $child );
					}
				);

				// Keep child routes available, but do not clutter the WP sidebar.
				remove_submenu_page( self::ROOT_SLUG, $child['slug'] );
			}
		}
	}





	/**
	 * Add a durable body class for every WBAM admin screen.
	 *
	 * The shared JMDL menu has its own persistent submenu behavior, so this
	 * class lets the final CSS state keep WBAM selected after hover/flyout
	 * scripts finish manipulating WordPress menu classes.
	 */
	public function add_wbam_admin_body_class( $classes ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 === strpos( $page, 'wbam-' ) ) {
			$classes .= ' wbam-admin-screen wbam-plugin-active wbam-shell-pending';
		}
		return $classes;
	}

	/**
	 * Keep WBAM highlighted while navigating any WBAM admin page.
	 *
	 * When multiple JMDL plugins are active the parent is the shared `jmdl`
	 * menu. When WBAM is standalone, WordPress uses `wbam-dashboard`.
	 */
	public function force_wbam_parent_menu_active( $parent_file ) {
		if ( ! is_admin() ) {
			return $parent_file;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 !== strpos( $page, 'wbam-' ) ) {
			return $parent_file;
		}

		global $menu;
		foreach ( (array) $menu as $row ) {
			if ( isset( $row[2] ) && 'jmdl' === $row[2] ) {
				return 'jmdl';
			}
		}

		return 'wbam-dashboard';
	}

	/**
	 * Keep the WBAM plugin row selected inside the shared JMDL submenu.
	 */
	public function force_wbam_submenu_active( $submenu_file ) {
		if ( ! is_admin() ) {
			return $submenu_file;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 === strpos( $page, 'wbam-' ) ) {
			return 'wbam-dashboard';
		}

		return $submenu_file;
	}

	/**
	 * Keep the JMDL/WBAM image icon aligned like a native WordPress admin icon.
	 *
	 * This runs on every wp-admin screen because WBAM may be shown either as
	 * its own top-level menu (one active JMDL plugin) or under the shared JMDL
	 * parent (two or more active JMDL plugins).
	 */
	public function output_jmdl_menu_icon_styles(): void {
		wp_enqueue_style(
			'wbam-jmdl-menu-layout',
			WBAM_URL . 'assets/admin/css/jmdl-menu-layout.css',
			array(),
			WBAM_VERSION
		);
	}

	/**
	 * Combine active JMDL plugins under one shared top-level menu.
	 *
	 * The behavior matches the JMDL Anti-Spam / Role Access / Xtend Suite
	 * convention: one JMDL plugin remains standalone; two or more are grouped.
	 */
	public function group_jmdl_admin_menus(): void {
		global $menu, $submenu;

		if ( ! is_array( $menu ) ) {
			return;
		}

		$items = array();

		foreach ( $menu as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry[0], $entry[1], $entry[2] ) ) {
				continue;
			}

			$title = trim( wp_strip_all_tags( (string) $entry[0] ) );
			$slug  = (string) $entry[2];

			if ( 'jmdl' === $slug || 0 !== stripos( $title, 'JMDL ' ) ) {
				continue;
			}

			$items[ $slug ] = array(
				'title'      => $title,
				'capability' => (string) $entry[1],
				'slug'       => $slug,
			);
		}

		if ( count( $items ) < 2 ) {
			$this->jmdl_grouped_menu_items      = array();
			$this->jmdl_hidden_top_level_slugs = array();
			return;
		}

		uasort(
			$items,
			static function ( array $left, array $right ): int {
				return strnatcasecmp( $left['title'], $right['title'] );
			}
		);

		$can_access_any = false;
		foreach ( $items as $item ) {
			if ( current_user_can( $item['capability'] ) ) {
				$can_access_any = true;
				break;
			}
		}

		if ( ! $can_access_any ) {
			return;
		}

		$shared_exists = false;
		foreach ( $menu as $entry ) {
			if ( is_array( $entry ) && isset( $entry[2] ) && 'jmdl' === (string) $entry[2] ) {
				$shared_exists = true;
				break;
			}
		}

		if ( ! $shared_exists ) {
			add_menu_page(
				__( 'JMDL', 'jmdl-web-booking-availability-manager' ),
				__( 'JMDL', 'jmdl-web-booking-availability-manager' ),
				'read',
				'jmdl',
				array( $this, 'render_jmdl_hub' ),
				$this->jmdl_brand_icon_url(),
				65
			);
		}

		/*
		 * Shared JMDL icon contract: first custom icon wins.
		 * WBAM supplies its bundled JMDL icon only when the shared parent has no
		 * custom icon yet (or still uses a generic WordPress dashicon). This lets
		 * Anti-Spam, Role Access, Xtend, and future JMDL plugins share the same
		 * parent without repeatedly overwriting one another's branding.
		 */
		foreach ( $menu as $menu_index => $menu_entry ) {
			if ( ! is_array( $menu_entry ) || ! isset( $menu_entry[2] ) || 'jmdl' !== (string) $menu_entry[2] ) {
				continue;
			}

			$current_icon = isset( $menu_entry[6] ) ? trim( (string) $menu_entry[6] ) : '';
			$generic_icons = array( '', 'dashicons-admin-plugins', 'dashicons-admin-generic' );
			if ( in_array( $current_icon, $generic_icons, true ) ) {
				$menu[ $menu_index ][6] = $this->jmdl_brand_icon_url();
			}
			break;
		}


		if ( ! isset( $submenu['jmdl'] ) || ! is_array( $submenu['jmdl'] ) ) {
			$submenu['jmdl'] = array();
		}

		$existing = array();
		foreach ( $submenu['jmdl'] as $row ) {
			if ( is_array( $row ) && isset( $row[2] ) ) {
				$existing[ (string) $row[2] ] = true;
			}
		}

		foreach ( $items as $item ) {
			if ( ! current_user_can( $item['capability'] ) || isset( $existing[ $item['slug'] ] ) ) {
				continue;
			}

			$submenu['jmdl'][] = array(
				$item['title'],
				$item['capability'],
				$item['slug'],
			);
		}

		/*
		 * Remove the original JMDL plugin top-level rows from WordPress's menu
		 * registry once the shared JMDL parent is active. This is stronger and
		 * more reliable than CSS hiding and prevents duplicate menu entries when
		 * another JMDL plugin (notably Role Access Manager) also participates in
		 * shared-menu detection.
		 *
		 * remove_menu_page() only removes the visible top-level row. The admin
		 * page callbacks remain registered and are still reachable through the
		 * shared JMDL submenu entries.
		 */
		foreach ( $items as $item ) {
			if ( 'jmdl' === $item['slug'] ) {
				continue;
			}
			remove_menu_page( $item['slug'] );
		}

		$this->jmdl_grouped_menu_items      = array_values( $items );
		$this->jmdl_hidden_top_level_slugs = array_keys( $items );
	}

	/**
	 * Add WBAM main sections beneath its plugin entry in the shared JMDL menu.
	 * WordPress supports one submenu level, so the arrow prefix provides the
	 * visual hierarchy while preserving the common JMDL parent.
	 *
	 * @param array<string,array<int,array<int,mixed>>> $submenu WordPress submenu registry.
	 */
	private function add_wbam_sections_to_shared_jmdl_menu( array &$submenu ): void {
		if ( ! isset( $submenu['jmdl'] ) || ! is_array( $submenu['jmdl'] ) ) {
			return;
		}

		$root_index = null;
		foreach ( $submenu['jmdl'] as $index => $row ) {
			if ( is_array( $row ) && isset( $row[2] ) && self::ROOT_SLUG === (string) $row[2] ) {
				$root_index = (int) $index;
				break;
			}
		}

		if ( null === $root_index || ! current_user_can( Activator::CAPABILITY ) ) {
			return;
		}

		$existing = array();
		foreach ( $submenu['jmdl'] as $row ) {
			if ( is_array( $row ) && isset( $row[2] ) ) {
				$existing[ (string) $row[2] ] = true;
			}
		}

		$rows = array();
		foreach ( $this->sections as $section_key => $section ) {
			$menu_target = 'admin.php?page=' . $section['slug'];
			if ( 'dashboard' === $section_key || empty( $section['slug'] ) || isset( $existing[ $section['slug'] ] ) || isset( $existing[ $menu_target ] ) ) {
				continue;
			}
			$rows[] = array(
				'<span class="jmdl-wbam-child-menu">' . esc_html( $section['label'] ) . '</span>',
				Activator::CAPABILITY,
				'admin.php?page=' . $section['slug'],
			);
		}

		if ( $rows ) {
			array_splice( $submenu['jmdl'], $root_index + 1, 0, $rows );
		}
	}

	/**
	 * Determine whether the current request belongs to WBAM.
	 *
	 * This is intentionally independent of shared-menu state so it can be used
	 * while the shared JMDL submenu is still being constructed.
	 */
	private function is_wbam_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return self::ROOT_SLUG === $page || 0 === strpos( $page, 'wbam-' );
	}

	/**
	 * Resolve the main WBAM section for the current route.
	 */
	private function current_wbam_section_slug(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( self::ROOT_SLUG === $page ) {
			return self::ROOT_SLUG;
		}

		foreach ( $this->sections as $section_key => $section ) {
			if ( 'dashboard' === $section_key ) {
				continue;
			}
			if ( $page === $section['slug'] ) {
				return 'admin.php?page=' . $section['slug'];
			}
			foreach ( $section['children'] as $child ) {
				if ( empty( $child['url'] ) && $page === $child['slug'] ) {
					return 'admin.php?page=' . $section['slug'];
				}
			}
		}

		return self::ROOT_SLUG;
	}

	/**
	 * Hide original JMDL top-level entries when the shared menu is active.
	 */
	public function hide_grouped_jmdl_top_level_menus(): void {
		if ( empty( $this->jmdl_hidden_top_level_slugs ) ) {
			return;
		}
		$selectors = array();
		foreach ( $this->jmdl_hidden_top_level_slugs as $slug ) {
			$selectors[] = '#' . sanitize_html_class( 'toplevel_page_' . $slug );
		}
		if ( ! $selectors ) {
			return;
		}
		wp_add_inline_style( 'wbam-jmdl-menu-layout', implode( ',', $selectors ) . '{display:none!important;}' );
	}

	/**
	 * Add an admin body class while WBAM is the active plugin inside the shared JMDL menu.
	 */
	public function jmdl_admin_body_class( string $classes ): string {
		if ( $this->is_current_grouped_jmdl_page() ) {
			$classes .= ' wbam-jmdl-active-plugin';
		}
		return $classes;
	}

	/**
	 * Keep the JMDL parent highlighted on every WBAM screen.
	 *
	 * @param string $parent_file Current WordPress parent file.
	 */
	public function jmdl_parent_file( string $parent_file ): string {
		if ( $this->is_current_grouped_jmdl_page() ) {
			return 'jmdl';
		}

		return $parent_file;
	}

	/**
	 * Highlight WBAM's shared submenu entry while any WBAM child screen is open.
	 *
	 * @param string|null $submenu_file Current submenu file.
	 *
	 * @return string|null
	 */
	public function jmdl_submenu_file( $submenu_file ) {
		if ( $this->is_current_grouped_jmdl_page() ) {
			return self::ROOT_SLUG;
		}

		return $submenu_file;
	}

	/**
	 * Determine whether the current administrator page belongs to WBAM while
	 * the shared JMDL menu is active.
	 */
	private function is_current_grouped_jmdl_page(): bool {
		if ( empty( $this->jmdl_hidden_top_level_slugs ) ) {
			return false;
		}

		return $this->is_wbam_request();
	}

	/**
	 * Fallback shared JMDL hub when WBAM is the plugin that creates the parent.
	 */
	public function render_jmdl_hub(): void {
		if ( ! current_user_can( 'read' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'jmdl-web-booking-availability-manager' ) );
		}

		echo '<div class="wrap wbam-wrap wbam-jmdl-hub">';
		echo '<div class="wbam-jmdl-hero">';
		echo '<h1>' . esc_html__( 'JMDL', 'jmdl-web-booking-availability-manager' ) . ' <span>' . esc_html__( 'hub', 'jmdl-web-booking-availability-manager' ) . '</span></h1>';
		echo '<p>' . esc_html__( 'Installed JMDL plugins', 'jmdl-web-booking-availability-manager' ) . '</p>';
		echo '<strong>' . esc_html__( 'Shared JMDL menu', 'jmdl-web-booking-availability-manager' ) . '</strong>';
		echo '</div><div class="wbam-jmdl-hub-grid">';

		foreach ( $this->jmdl_grouped_menu_items as $item ) {
			if ( ! current_user_can( $item['capability'] ) ) {
				continue;
			}

			echo '<a class="wbam-jmdl-hub-card" href="' .
				esc_url( admin_url( 'admin.php?page=' . rawurlencode( $item['slug'] ) ) ) .
				'"><strong>' . esc_html( $item['title'] ) .
				'</strong><span>' . esc_html__( 'Open plugin settings', 'jmdl-web-booking-availability-manager' ) .
				'</span></a>';
		}

		echo '</div></div>';
	}

	/**
	 * Load the administrator stylesheet only on WBAM screens.
	 *
	 * @param string $hook_suffix Current admin hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		unset( $hook_suffix );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 0 !== strpos( $page, 'wbam-' ) ) {
			return;
		}

		wp_enqueue_style(
			'wbam-admin',
			WBAM_URL . 'assets/admin/css/admin.css',
			array(),
			WBAM_VERSION
		);

		wp_enqueue_script(
			'wbam-jmdl-menu-layer',
			WBAM_URL . 'assets/admin/js/jmdl-menu-layer.js',
			array(),
			WBAM_VERSION,
			true
		);

		wp_enqueue_script(
			'wbam-admin-shell',
			WBAM_URL . 'assets/admin/js/admin-shell.js',
			array(),
			WBAM_VERSION,
			true
		);

		if ( 'wbam-settings' === $page ) {
			wp_enqueue_script(
				'wbam-admin-settings',
				WBAM_URL . 'assets/admin/js/settings.js',
				array(),
				WBAM_VERSION,
				true
			);
			wp_localize_script(
				'wbam-admin-settings',
				'WBAMAdminSettings',
				array(
					'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
					'smtpNonce'  => wp_create_nonce( 'wbam_smtp_test' ),
					'emailNonce' => wp_create_nonce( 'wbam_email_template_test' ),
				)
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		if ( 'wbam-settings' === $page && isset( $_GET['tab'] ) && 'email_notifications' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Show a one-time activation message.
	 */
	public function show_activation_notice(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			return;
		}

		if ( ! get_transient( 'wbam_activation_notice' ) ) {
			return;
		}

		delete_transient( 'wbam_activation_notice' );
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<strong><?php esc_html_e( 'WBAM is ready.', 'jmdl-web-booking-availability-manager' ); ?></strong>
				<?php esc_html_e( 'Core Catalog, Availability Rules, booking reservations, and Services & Add-ons are installed.', 'jmdl-web-booking-availability-manager' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the main dashboard.
	 */

	/**
	 * Render the Core module marketplace/manager.
	 *
	 * Core may describe separately distributed extensions. No extension code or
	 * restricted functionality is bundled inside the WordPress.org plugin.
	 */
	public function render_modules_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view WBAM extensions.', 'jmdl-web-booking-availability-manager' ) );
		}

		$catalog = array(
			'resource-conflicts' => array(
				'name'        => __( 'Resource Conflict Engine', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'Shared resources, divisible spaces, court/room segments, quantity pools, and advanced cross-item conflict checking.', 'jmdl-web-booking-availability-manager' ),
			),
			'advanced-pricing' => array(
				'name'        => __( 'Advanced Pricing', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'Seasonal, peak/off-peak, date/time, option, and layered pricing rules.', 'jmdl-web-booking-availability-manager' ),
			),
			'payments' => array(
				'name'        => __( 'Payments & Deposits', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'Deposits, staged payments, balances, proof workflows, refunds, and extended payment handling.', 'jmdl-web-booking-availability-manager' ),
			),
			'communications' => array(
				'name'        => __( 'Advanced Communications', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'Additional document, agreement, reminder, template, and notification tools.', 'jmdl-web-booking-availability-manager' ),
			),
			'workflow' => array(
				'name'        => __( 'Workflow Automation', 'jmdl-web-booking-availability-manager' ),
				'description' => __( 'Approval chains, waiting lists, additional automation, custom statuses, and requirements workflows.', 'jmdl-web-booking-availability-manager' ),
			),
		);
		$available = apply_filters( 'wbam_available_modules', array() );

		echo '<div class="wrap wbam-wrap wbam-modules-wrap">';
		echo '<header class="wbam-page-header wbam-jmdl-header"><div class="wbam-jmdl-header__brand">';
		echo '<h1 class="wbam-brand-title"><img class="wbam-brand-title__logo" src="' . esc_url( WBAM_URL . 'assets/admin/images/jmdl-plugins-title-logo.png' ) . '" alt="' . esc_attr__( 'JMDL Plugins', 'jmdl-web-booking-availability-manager' ) . '"><span class="wbam-brand-title__product">' . esc_html__( 'Web Booking & Availability Manager', 'jmdl-web-booking-availability-manager' ) . '</span><span class="wbam-version">' . esc_html( 'v' . WBAM_VERSION ) . '</span></h1>';
		echo '<p>' . esc_html__( 'Booking, availability, pricing, add-ons, and customer scheduling for WordPress.', 'jmdl-web-booking-availability-manager' ) . '</p>';
		echo '<div class="wbam-header-meta-row"><strong class="wbam-header-badge">' . esc_html__( 'Extensions', 'jmdl-web-booking-availability-manager' ) . '</strong><span class="wbam-header-page-description">' . esc_html__( 'Separate JMDL plugins', 'jmdl-web-booking-availability-manager' ) . '</span></div>';
		echo '</div></header>';
		echo '<div class="wbam-breadcrumb"><a href="' . esc_url( admin_url( 'admin.php?page=wbam-dashboard' ) ) . '">' . esc_html__( 'WBAM', 'jmdl-web-booking-availability-manager' ) . '</a><span>/</span><strong>' . esc_html__( 'Extensions', 'jmdl-web-booking-availability-manager' ) . '</strong></div>';
		echo '<div class="wbam-page-shell"><div class="wbam-panel">';
		echo '<h1>' . esc_html__( 'Optional Extensions', 'jmdl-web-booking-availability-manager' ) . '</h1>';
		echo '<p>' . esc_html__( 'These features are not included or locked inside WBAM Core. They may be provided by separate plugins installed independently. WBAM Core remains fully functional without them.', 'jmdl-web-booking-availability-manager' ) . '</p>';
		echo '<div class="wbam-module-grid">';
		foreach ( $catalog as $slug => $module ) {
			$is_available = array_key_exists( $slug, (array) $available );
			echo '<article class="wbam-module-card' . ( $is_available ? ' is-available' : '' ) . '"><div class="wbam-module-card__content">';
			echo '<h2>' . esc_html( $module['name'] ) . '</h2><p>' . esc_html( $module['description'] ) . '</p>';
			echo '<span class="wbam-module-status">' . ( $is_available ? esc_html__( 'Separate extension installed', 'jmdl-web-booking-availability-manager' ) : esc_html__( 'Separate extension — not included', 'jmdl-web-booking-availability-manager' ) ) . '</span>';
			echo '</div></article>';
		}
		echo '</div></div></div></div>';
	}

	public function render_dashboard(): void {
		$this->open_page(
			__( 'Dashboard', 'jmdl-web-booking-availability-manager' ),
			__( 'Booking analytics and recent activity', 'jmdl-web-booking-availability-manager' )
		);

		$booking_ids = get_posts(
			array(
				'post_type'      => 'wbam_booking',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$now = current_time( 'timestamp' );
		$month_start = strtotime( wp_date( 'Y-m-01 00:00:00', $now ) );
		$month_end   = strtotime( wp_date( 'Y-m-t 23:59:59', $now ) );
		$upcoming = 0;
		$month_value = 0.0;
		$customers = array();
		foreach ( $booking_ids as $booking_id ) {
			$start_ts = absint( get_post_meta( $booking_id, '_wbam_booking_start_ts', true ) );
			if ( $start_ts >= $now ) { $upcoming++; }
			$created_ts = absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) );
			if ( ! $created_ts ) { $created_ts = (int) get_post_time( 'U', true, $booking_id ); }
			if ( $created_ts >= $month_start && $created_ts <= $month_end ) {
				$month_value += (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true );
			}
			$email = strtolower( trim( (string) get_post_meta( $booking_id, '_wbam_customer_email', true ) ) );
			$name  = trim( (string) get_post_meta( $booking_id, '_wbam_customer_name', true ) );
			$key   = $email ?: strtolower( $name );
			if ( '' !== $key ) {
				if ( ! isset( $customers[ $key ] ) ) { $customers[ $key ] = array( 'name' => $name ?: $email, 'email' => $email, 'count' => 0, 'value' => 0.0 ); }
				$customers[ $key ]['count']++;
				$customers[ $key ]['value'] += (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true );
			}
		}
		usort( $customers, static function( $a, $b ) { return $b['count'] <=> $a['count']; } );
		$latest = array_slice( $booking_ids, 0, 10 );
		$top_customers = array_slice( $customers, 0, 5 );
		?>
		<div class="wbam-dashboard-heading">
			<div><h2><?php esc_html_e( 'Dashboard', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'A quick view of booking activity and customer demand.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-bookings&tab=create' ) ); ?>"><?php esc_html_e( 'Create Booking', 'jmdl-web-booking-availability-manager' ); ?></a>
		</div>
		<div class="wbam-analytics-grid">
			<div class="wbam-stat-card"><span><?php esc_html_e( 'Total Bookings', 'jmdl-web-booking-availability-manager' ); ?></span><strong><?php echo esc_html( number_format_i18n( count( $booking_ids ) ) ); ?></strong></div>
			<div class="wbam-stat-card"><span><?php esc_html_e( 'Upcoming Bookings', 'jmdl-web-booking-availability-manager' ); ?></span><strong><?php echo esc_html( number_format_i18n( $upcoming ) ); ?></strong></div>
			<div class="wbam-stat-card"><span><?php esc_html_e( 'This Month Booking Value', 'jmdl-web-booking-availability-manager' ); ?></span><strong><?php echo esc_html( 'PHP ' . number_format_i18n( $month_value, 2 ) ); ?></strong></div>
			<div class="wbam-stat-card"><span><?php esc_html_e( 'Customers', 'jmdl-web-booking-availability-manager' ); ?></span><strong><?php echo esc_html( number_format_i18n( count( $customers ) ) ); ?></strong></div>
		</div>
		<div class="wbam-dashboard-columns">
			<section class="wbam-panel wbam-dashboard-panel">
				<div class="wbam-panel-title"><h2><?php esc_html_e( 'Latest Bookings', 'jmdl-web-booking-availability-manager' ); ?></h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-bookings&tab=all' ) ); ?>"><?php esc_html_e( 'View all', 'jmdl-web-booking-availability-manager' ); ?></a></div>
				<div class="wbam-table-scroll"><table class="widefat striped wbam-dashboard-table"><thead><tr><th><?php esc_html_e( 'Reference', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Customer', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Schedule', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Total', 'jmdl-web-booking-availability-manager' ); ?></th></tr></thead><tbody>
				<?php if ( empty( $latest ) ) : ?><tr><td colspan="5"><?php esc_html_e( 'No bookings yet.', 'jmdl-web-booking-availability-manager' ); ?></td></tr><?php else : foreach ( $latest as $booking_id ) :
					$ref = (string) get_post_meta( $booking_id, '_wbam_reference', true );
					$name = (string) get_post_meta( $booking_id, '_wbam_customer_name', true );
					$date = (string) get_post_meta( $booking_id, '_wbam_booking_date', true );
					$time = (string) get_post_meta( $booking_id, '_wbam_booking_start_time', true );
					$status = \WBAM\Bookings\Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
					$status_labels = \WBAM\Bookings\Workflow::labels();
					$status_label = isset( $status_labels[ $status ] ) ? $status_labels[ $status ] : ucwords( str_replace( '_', ' ', $status ?: 'booking_received' ) );
					$total = (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ); ?>
					<tr><td><strong><?php echo esc_html( $ref ?: '#' . $booking_id ); ?></strong></td><td><?php echo esc_html( $name ?: '—' ); ?></td><td><?php echo esc_html( trim( $date . ' ' . $time ) ?: '—' ); ?></td><td><span class="wbam-booking-status wbam-booking-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_label ); ?></span></td><td><?php echo esc_html( 'PHP ' . number_format_i18n( $total, 2 ) ); ?></td></tr>
				<?php endforeach; endif; ?></tbody></table></div>
			</section>
			<section class="wbam-panel wbam-dashboard-panel">
				<div class="wbam-panel-title"><h2><?php esc_html_e( 'Top Customers', 'jmdl-web-booking-availability-manager' ); ?></h2><span><?php esc_html_e( 'Top 5 by bookings', 'jmdl-web-booking-availability-manager' ); ?></span></div>
				<div class="wbam-top-customers">
				<?php if ( empty( $top_customers ) ) : ?><p><?php esc_html_e( 'Customer activity will appear here after bookings are created.', 'jmdl-web-booking-availability-manager' ); ?></p><?php else : $rank=0; foreach ( $top_customers as $customer ) : $rank++; ?>
					<div class="wbam-customer-row"><span class="wbam-customer-rank"><?php echo esc_html( (string) $rank ); ?></span><div class="wbam-customer-copy"><strong><?php echo esc_html( $customer['name'] ); ?></strong><?php if ( $customer['email'] ) : ?><small><?php echo esc_html( $customer['email'] ); ?></small><?php endif; ?></div><div class="wbam-customer-count"><strong><?php echo esc_html( (string) $customer['count'] ); ?></strong><small><?php esc_html_e( 'bookings', 'jmdl-web-booking-availability-manager' ); ?></small></div></div>
				<?php endforeach; endif; ?>
				</div>
			</section>
		</div>
		<?php
		$this->close_page();
	}



	/** Send an SMTP test without reloading the Settings screen. */
	public function ajax_smtp_test(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to test WBAM SMTP.', 'jmdl-web-booking-availability-manager' ) ), 403 );
		}
		check_ajax_referer( 'wbam_smtp_test', 'nonce' );
		$recipient = isset( $_POST['recipient'] ) ? sanitize_email( wp_unslash( $_POST['recipient'] ) ) : '';
		$ok = \WBAM\Bookings\SmtpMailer::test( $recipient );
		if ( $ok ) {
			wp_send_json_success( array( 'message' => __( 'SMTP test email was accepted for delivery. Check the recipient inbox and spam folder.', 'jmdl-web-booking-availability-manager' ) ) );
		}
		$error = \WBAM\Bookings\SmtpMailer::last_error();
		/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
		$message = $error ? sprintf( __( 'SMTP test failed: %s', 'jmdl-web-booking-availability-manager' ), $error ) : __( 'SMTP test failed. Check the saved host, port, encryption, authentication, and sender settings.', 'jmdl-web-booking-availability-manager' );
		wp_send_json_error( array( 'message' => $message ) );
	}

	/** Send one configured booking email template test without reloading the Settings screen. */
	public function ajax_email_template_test(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to test WBAM email notifications.', 'jmdl-web-booking-availability-manager' ) ), 403 );
		}
		check_ajax_referer( 'wbam_email_template_test', 'nonce' );
		$key = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
		$recipient = isset( $_POST['recipient'] ) ? sanitize_email( wp_unslash( $_POST['recipient'] ) ) : '';
		if ( ! $recipient || ! is_email( $recipient ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid test recipient email address.', 'jmdl-web-booking-availability-manager' ) ) );
		}
		$ok = \WBAM\Bookings\EmailManager::send_test_template( $key, $recipient );
		if ( $ok ) {
			wp_send_json_success( array( 'message' => __( 'Test booking email was accepted for delivery using built-in sample booking data. Check the inbox and spam folder.', 'jmdl-web-booking-availability-manager' ) ) );
		}
		$error = \WBAM\Bookings\SmtpMailer::last_error();
		/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
		$message = $error ? sprintf( __( 'Test booking email failed: %s', 'jmdl-web-booking-availability-manager' ), $error ) : __( 'Test booking email could not be sent. Check the selected template, recipient, and WBAM SMTP settings.', 'jmdl-web-booking-availability-manager' );
		wp_send_json_error( array( 'message' => $message ) );
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage WBAM settings.', 'jmdl-web-booking-availability-manager' ) );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		// Backward compatibility for the pre-dev90 combined Notifications URL.
		if ( 'notifications' === $tab ) { $tab = 'browser_notifications'; }
		if ( ! in_array( $tab, array( 'general', 'payment', 'email_notifications', 'smtp', 'browser_notifications' ), true ) ) { $tab = 'general'; }
		$saved = false;

		if ( 'general' === $tab && isset( $_POST['wbam_general_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wbam_general_settings_nonce'] ) ), 'wbam_save_general_settings' ) ) {
			$country = isset( $_POST['wbam_default_country'] ) ? sanitize_text_field( wp_unslash( $_POST['wbam_default_country'] ) ) : 'Philippines';
			if ( '' === trim( $country ) ) { $country = 'Philippines'; }
			update_option( 'wbam_default_country', $country, false );
			update_option( 'wbam_thank_you_redirect_enabled', isset( $_POST['wbam_thank_you_redirect_enabled'] ) ? '1' : '0', false );
			$thank_you_url = isset( $_POST['wbam_thank_you_redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['wbam_thank_you_redirect_url'] ) ) : '';
			update_option( 'wbam_thank_you_redirect_url', $thank_you_url, false );
			$saved = true;
		}

		if ( 'payment' === $tab && isset( $_POST['wbam_payment_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wbam_payment_settings_nonce'] ) ), 'wbam_save_payment_settings' ) ) {
			update_option( 'wbam_payment_partial_enabled', isset( $_POST['wbam_payment_partial_enabled'] ) ? '1' : '0', false );
			update_option( 'wbam_payment_offline_enabled', isset( $_POST['wbam_payment_offline_enabled'] ) ? '1' : '0', false );
			update_option( 'wbam_payment_auto_cancel_enabled', isset( $_POST['wbam_payment_auto_cancel_enabled'] ) ? '1' : '0', false );
			$auto_cancel_value = isset( $_POST['wbam_payment_auto_cancel_value'] ) ? absint( $_POST['wbam_payment_auto_cancel_value'] ) : 24;
			$auto_cancel_value = min( 9999, max( 1, $auto_cancel_value ) );
			$auto_cancel_unit = isset( $_POST['wbam_payment_auto_cancel_unit'] ) ? sanitize_key( wp_unslash( $_POST['wbam_payment_auto_cancel_unit'] ) ) : 'hours';
			if ( ! in_array( $auto_cancel_unit, array( 'minutes', 'hours', 'days' ), true ) ) { $auto_cancel_unit = 'hours'; }
			update_option( 'wbam_payment_auto_cancel_value', $auto_cancel_value, false );
			update_option( 'wbam_payment_auto_cancel_unit', $auto_cancel_unit, false );
			update_option( 'wbam_payment_auto_complete_enabled', isset( $_POST['wbam_payment_auto_complete_enabled'] ) ? '1' : '0', false );
			$allowed = array_keys( \WBAM\Bookings\PaymentManager::method_labels() );
			$methods = isset( $_POST['wbam_payment_offline_methods'] ) && is_array( $_POST['wbam_payment_offline_methods'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['wbam_payment_offline_methods'] ) ) : array();
			$methods = array_values( array_intersect( $allowed, $methods ) );
			if ( ! $methods ) { $methods = array( 'manual' ); }
			update_option( 'wbam_payment_offline_methods', $methods, false );

			// Re-evaluate lifecycle rules immediately after saving timing settings.
			// The normal request-level safety lock may have been set earlier on init,
			// so clear it before invoking the lifecycle hook with the new values.
			delete_transient( 'wbam_booking_lifecycle_lock' );
			do_action( 'wbam_booking_lifecycle_tick' );

			$saved = true;
		}


		if ( 'smtp' === $tab && isset( $_POST['wbam_smtp_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wbam_smtp_settings_nonce'] ) ), 'wbam_save_smtp_settings' ) ) {
			update_option( 'wbam_smtp_host', isset( $_POST['wbam_smtp_host'] ) ? sanitize_text_field( wp_unslash( $_POST['wbam_smtp_host'] ) ) : '', false );
			$port = isset( $_POST['wbam_smtp_port'] ) ? absint( $_POST['wbam_smtp_port'] ) : 587;
			update_option( 'wbam_smtp_port', min( 65535, max( 1, $port ) ), false );
			$encryption = isset( $_POST['wbam_smtp_encryption'] ) ? sanitize_key( wp_unslash( $_POST['wbam_smtp_encryption'] ) ) : 'tls';
			if ( ! in_array( $encryption, array( 'tls', 'ssl', 'none' ), true ) ) { $encryption = 'tls'; }
			update_option( 'wbam_smtp_encryption', $encryption, false );
			update_option( 'wbam_smtp_auth', isset( $_POST['wbam_smtp_auth'] ) ? '1' : '0', false );
			update_option( 'wbam_smtp_username', isset( $_POST['wbam_smtp_username'] ) ? sanitize_text_field( wp_unslash( $_POST['wbam_smtp_username'] ) ) : '', false );
			$password = isset( $_POST['wbam_smtp_password'] ) ? (string) wp_unslash( $_POST['wbam_smtp_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- SMTP passwords must preserve punctuation exactly.
			if ( '' !== $password ) { update_option( 'wbam_smtp_password', $password, false ); }
			update_option( 'wbam_smtp_from_email', isset( $_POST['wbam_smtp_from_email'] ) ? sanitize_email( wp_unslash( $_POST['wbam_smtp_from_email'] ) ) : '', false );
			update_option( 'wbam_smtp_from_name', isset( $_POST['wbam_smtp_from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wbam_smtp_from_name'] ) ) : '', false );

			$saved = true;
		}

		if ( 'browser_notifications' === $tab && isset( $_POST['wbam_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wbam_settings_nonce'] ) ), 'wbam_save_settings' ) ) {
			update_option( 'wbam_admin_new_booking_alerts', isset( $_POST['wbam_admin_new_booking_alerts'] ) ? '1' : '0', false );
			update_option( 'wbam_admin_desktop_notifications', isset( $_POST['wbam_admin_desktop_notifications'] ) ? '1' : '0', false );
			update_option( 'wbam_admin_booking_view_modal', isset( $_POST['wbam_admin_booking_view_modal'] ) ? '1' : '0', false );
			$saved = true;
		}

		if ( 'email_notifications' === $tab && isset( $_POST['wbam_email_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wbam_email_settings_nonce'] ) ), 'wbam_save_email_settings' ) ) {
			$recipients = isset( $_POST['wbam_email_admin_recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wbam_email_admin_recipients'] ) ) : '';
			update_option( 'wbam_email_admin_recipients', $recipients, false );
			$global_email = isset( $_POST['wbam_email_global'] ) && is_array( $_POST['wbam_email_global'] ) ? wp_unslash( $_POST['wbam_email_global'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by EmailManager::sanitize_global_settings().
			update_option( 'wbam_email_global_settings', \WBAM\Bookings\EmailManager::sanitize_global_settings( $global_email ), false );
			$templates = isset( $_POST['wbam_email_templates'] ) && is_array( $_POST['wbam_email_templates'] ) ? wp_unslash( $_POST['wbam_email_templates'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by EmailManager::sanitize_templates().
			update_option( 'wbam_email_templates', \WBAM\Bookings\EmailManager::sanitize_templates( $templates ), false );

			$saved = true;
		}

		$settings_description = __( 'General booking and customer defaults', 'jmdl-web-booking-availability-manager' );
		if ( 'payment' === $tab ) {
			$settings_description = __( 'Payment and offline payment behavior', 'jmdl-web-booking-availability-manager' );
		}
		if ( 'email_notifications' === $tab ) {
			$settings_description = __( 'Transactional email templates and recipients', 'jmdl-web-booking-availability-manager' );
		} elseif ( 'smtp' === $tab ) {
			$settings_description = __( 'WBAM SMTP email delivery', 'jmdl-web-booking-availability-manager' );
		} elseif ( 'browser_notifications' === $tab ) {
			$settings_description = __( 'Administrator browser alerts and notification controls', 'jmdl-web-booking-availability-manager' );
		}
		// Render WBAM notices before the branded page wrapper/header so WordPress-style
		// notices never become part of the JMDL hero/header layout.
		if ( $saved ) {
			echo '<div class="wrap wbam-pre-header-notices">';
			if ( $saved ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'WBAM settings saved.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
			}
			echo '</div>';
		}

		$this->open_page( __( 'Settings', 'jmdl-web-booking-availability-manager' ), $settings_description );

		if ( 'general' === $tab ) {
			$default_country = (string) get_option( 'wbam_default_country', 'Philippines' );
			$countries = array(
				'Afghanistan','Albania','Algeria','Andorra','Angola','Antigua and Barbuda','Argentina','Armenia','Australia','Austria','Azerbaijan',
				'Bahamas','Bahrain','Bangladesh','Barbados','Belarus','Belgium','Belize','Benin','Bhutan','Bolivia','Bosnia and Herzegovina','Botswana','Brazil','Brunei','Bulgaria','Burkina Faso','Burundi',
				'Cabo Verde','Cambodia','Cameroon','Canada','Central African Republic','Chad','Chile','China','Colombia','Comoros','Congo','Costa Rica','Croatia','Cuba','Cyprus','Czechia',
				'Democratic Republic of the Congo','Denmark','Djibouti','Dominica','Dominican Republic','Ecuador','Egypt','El Salvador','Equatorial Guinea','Eritrea','Estonia','Eswatini','Ethiopia',
				'Fiji','Finland','France','Gabon','Gambia','Georgia','Germany','Ghana','Greece','Grenada','Guatemala','Guinea','Guinea-Bissau','Guyana',
				'Haiti','Honduras','Hungary','Iceland','India','Indonesia','Iran','Iraq','Ireland','Israel','Italy','Ivory Coast','Jamaica','Japan','Jordan',
				'Kazakhstan','Kenya','Kiribati','Kuwait','Kyrgyzstan','Laos','Latvia','Lebanon','Lesotho','Liberia','Libya','Liechtenstein','Lithuania','Luxembourg',
				'Madagascar','Malawi','Malaysia','Maldives','Mali','Malta','Marshall Islands','Mauritania','Mauritius','Mexico','Micronesia','Moldova','Monaco','Mongolia','Montenegro','Morocco','Mozambique','Myanmar',
				'Namibia','Nauru','Nepal','Netherlands','New Zealand','Nicaragua','Niger','Nigeria','North Korea','North Macedonia','Norway','Oman','Pakistan','Palau','Palestine','Panama','Papua New Guinea','Paraguay','Peru','Philippines','Poland','Portugal',
				'Qatar','Romania','Russia','Rwanda','Saint Kitts and Nevis','Saint Lucia','Saint Vincent and the Grenadines','Samoa','San Marino','Sao Tome and Principe','Saudi Arabia','Senegal','Serbia','Seychelles','Sierra Leone','Singapore','Slovakia','Slovenia','Solomon Islands','Somalia','South Africa','South Korea','South Sudan','Spain','Sri Lanka','Sudan','Suriname','Sweden','Switzerland','Syria',
				'Taiwan','Tajikistan','Tanzania','Thailand','Timor-Leste','Togo','Tonga','Trinidad and Tobago','Tunisia','Turkey','Turkmenistan','Tuvalu','Uganda','Ukraine','United Arab Emirates','United Kingdom','United States','Uruguay','Uzbekistan','Vanuatu','Vatican City','Venezuela','Vietnam','Yemen','Zambia','Zimbabwe'
			);
			if ( class_exists( '\\WC_Countries' ) ) {
				$wc_countries = new \WC_Countries();
				$wc_names = $wc_countries->get_countries();
				if ( is_array( $wc_names ) && ! empty( $wc_names ) ) {
					$countries = array_values( $wc_names );
				}
			}
			if ( ! in_array( $default_country, $countries, true ) ) {
				$countries[] = $default_country;
			}
			natcasesort( $countries );
			?>
			<div class="wbam-panel wbam-settings-page">
				<div class="wbam-panel-title"><div><h2><?php esc_html_e( 'General', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'Configure global booking defaults used by the frontend form.', 'jmdl-web-booking-availability-manager' ); ?></p></div></div>
				<form method="post">
					<?php wp_nonce_field( 'wbam_save_general_settings', 'wbam_general_settings_nonce' ); ?>
					<div class="wbam-settings-note">
						<strong><?php esc_html_e( 'Customer address', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<p><?php esc_html_e( 'WBAM does not detect the visitor country. Select the country or region that should be used by your booking form.', 'jmdl-web-booking-availability-manager' ); ?></p>
						<label style="display:block;max-width:520px"><span style="display:block;font-weight:600;margin-bottom:8px"><?php esc_html_e( 'Default Country / Region', 'jmdl-web-booking-availability-manager' ); ?></span><select class="regular-text" name="wbam_default_country" required><?php foreach ( $countries as $country_name ) : ?><option value="<?php echo esc_attr( $country_name ); ?>" <?php selected( $default_country, $country_name ); ?>><?php echo esc_html( $country_name ); ?></option><?php endforeach; ?></select></label>
						<p class="description"><?php esc_html_e( 'When set to Philippines, WBAM uses Province → City / Municipality → Barangay dropdowns. Other countries use standard State / Province and City fields.', 'jmdl-web-booking-availability-manager' ); ?></p>
					</div>

					<?php
					$thank_you_redirect_enabled = '1' === (string) get_option( 'wbam_thank_you_redirect_enabled', '0' );
					$thank_you_redirect_url = (string) get_option( 'wbam_thank_you_redirect_url', '' );
					?>
					<div class="wbam-settings-note" style="margin-top:18px">
						<strong><?php esc_html_e( 'Thank-you page', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<p><?php esc_html_e( 'Choose whether WBAM should show its built-in booking confirmation or redirect customers to another page after a successful booking.', 'jmdl-web-booking-availability-manager' ); ?></p>
						<label style="display:flex;align-items:center;gap:12px;margin:12px 0 14px">
							<span style="font-weight:600"><?php esc_html_e( 'Redirect after booking', 'jmdl-web-booking-availability-manager' ); ?></span>
							<span class="wbam-module-toggle"><input type="checkbox" name="wbam_thank_you_redirect_enabled" value="1" <?php checked( $thank_you_redirect_enabled ); ?> data-wbam-thank-you-toggle><span class="wbam-module-toggle__slider" aria-hidden="true"></span></span>
						</label>
						<label data-wbam-thank-you-url-wrap <?php echo $thank_you_redirect_enabled ? '' : 'hidden'; ?> style="display:block;max-width:720px">
							<span style="display:block;font-weight:600;margin-bottom:8px"><?php esc_html_e( 'Redirect URL', 'jmdl-web-booking-availability-manager' ); ?></span>
							<input type="url" class="regular-text" name="wbam_thank_you_redirect_url" value="<?php echo esc_attr( $thank_you_redirect_url ); ?>" placeholder="https://example.com/thank-you/" style="width:100%;max-width:720px">
							<p class="description"><?php esc_html_e( 'Leave redirect disabled to use WBAM’s built-in Booking received screen.', 'jmdl-web-booking-availability-manager' ); ?></p>
						</label>
					</div>

					<?php submit_button( __( 'Save General Settings', 'jmdl-web-booking-availability-manager' ) ); ?>
				</form>
			</div>
			<?php
			$this->close_page();
			return;
		}

		if ( 'payment' === $tab ) {
			$partial = '1' === (string) get_option( 'wbam_payment_partial_enabled', '1' );
			$offline = '1' === (string) get_option( 'wbam_payment_offline_enabled', '1' );
			$auto_cancel = \WBAM\Bookings\Lifecycle::auto_cancel_enabled();
			$auto_cancel_value = \WBAM\Bookings\Lifecycle::auto_cancel_value();
			$auto_cancel_unit = \WBAM\Bookings\Lifecycle::auto_cancel_unit();
			$auto_complete = \WBAM\Bookings\Lifecycle::auto_complete_enabled();
			$enabled_methods = array_keys( \WBAM\Bookings\PaymentManager::enabled_method_labels() );
			$method_labels = \WBAM\Bookings\PaymentManager::method_labels();
			?>
			<div class="wbam-panel wbam-settings-page">
				<div class="wbam-panel-title"><div><h2><?php esc_html_e( 'Payment', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'Configure the Core payment workflow used by administrators.', 'jmdl-web-booking-availability-manager' ); ?></p></div></div>
				<form method="post">
					<?php wp_nonce_field( 'wbam_save_payment_settings', 'wbam_payment_settings_nonce' ); ?>
					<div class="wbam-settings-list">
						<label class="wbam-settings-option wbam-settings-option--leading-checkbox">
							<input type="checkbox" name="wbam_payment_partial_enabled" value="1" <?php checked( $partial ); ?>>
							<span><strong><?php esc_html_e( 'Enable Partial Payment', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Allow administrators to record less than the remaining booking balance. When disabled, Partial Payment is removed from WBAM status/action controls and offline payments must cover the full remaining balance.', 'jmdl-web-booking-availability-manager' ); ?></small></span>
						</label>
						<label class="wbam-settings-option wbam-settings-option--leading-checkbox">
							<input type="checkbox" name="wbam_payment_offline_enabled" value="1" <?php checked( $offline ); ?>>
							<span><strong><?php esc_html_e( 'Enable Offline / Manual Payments', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Allow administrators to record payments from Quick View and Edit Booking.', 'jmdl-web-booking-availability-manager' ); ?></small></span>
						</label>
						<div class="wbam-settings-option wbam-settings-option--stacked wbam-settings-option--leading-checkbox wbam-settings-option--auto-cancel">
							<input type="checkbox" name="wbam_payment_auto_cancel_enabled" value="1" <?php checked( $auto_cancel ); ?>>
							<div class="wbam-settings-option-copy">
								<strong><?php esc_html_e( 'Auto-cancel Pending Payment bookings', 'jmdl-web-booking-availability-manager' ); ?></strong>
								<small><?php esc_html_e( 'Start the payment deadline when the booking is received. If payment is still not recorded after this window, WBAM cancels the booking and releases its availability.', 'jmdl-web-booking-availability-manager' ); ?></small>
								<div class="wbam-settings-inline-control wbam-settings-inline-control--below">
									<input type="number" min="1" max="9999" step="1" name="wbam_payment_auto_cancel_value" value="<?php echo esc_attr( (string) $auto_cancel_value ); ?>" aria-label="<?php esc_attr_e( 'Auto-cancel delay', 'jmdl-web-booking-availability-manager' ); ?>">
									<select name="wbam_payment_auto_cancel_unit" aria-label="<?php esc_attr_e( 'Auto-cancel delay unit', 'jmdl-web-booking-availability-manager' ); ?>">
										<option value="minutes" <?php selected( $auto_cancel_unit, 'minutes' ); ?>><?php esc_html_e( 'Minutes', 'jmdl-web-booking-availability-manager' ); ?></option>
										<option value="hours" <?php selected( $auto_cancel_unit, 'hours' ); ?>><?php esc_html_e( 'Hours', 'jmdl-web-booking-availability-manager' ); ?></option>
										<option value="days" <?php selected( $auto_cancel_unit, 'days' ); ?>><?php esc_html_e( 'Days', 'jmdl-web-booking-availability-manager' ); ?></option>
									</select>
								</div>
							</div>
						</div>
						<label class="wbam-settings-option wbam-settings-option--leading-checkbox">
							<input type="checkbox" name="wbam_payment_auto_complete_enabled" value="1" <?php checked( $auto_complete ); ?>>
							<span><strong><?php esc_html_e( 'Auto-complete Paid bookings', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'When enabled, a Paid booking becomes Completed after its booking end time. When disabled, it remains Paid until an administrator changes it later.', 'jmdl-web-booking-availability-manager' ); ?></small></span>
						</label>
					</div>
					<div class="wbam-settings-note wbam-payment-method-settings">
						<strong><?php esc_html_e( 'Offline payment methods', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<p><?php esc_html_e( 'Choose which methods administrators may select when recording an offline payment.', 'jmdl-web-booking-availability-manager' ); ?></p>
						<div class="wbam-payment-method-options">
						<?php foreach ( $method_labels as $key => $label ) : ?>
							<label><input type="checkbox" name="wbam_payment_offline_methods[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $enabled_methods, true ) ); ?>> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
						</div>
					</div>
					<?php submit_button( __( 'Save Payment Settings', 'jmdl-web-booking-availability-manager' ) ); ?>
				</form>
			</div>
			<?php
			$this->close_page();
			return;
		}


		if ( 'smtp' === $tab ) {
			$smtp = \WBAM\Bookings\SmtpMailer::settings();
			$current_user = wp_get_current_user();
			$smtp_test_recipient = $current_user && $current_user->user_email ? $current_user->user_email : (string) get_option( 'admin_email', '' );
			?>
			<div class="wbam-panel wbam-settings-page wbam-smtp-settings-page">
				<div class="wbam-panel-title"><div><h2><?php esc_html_e( 'SMTP', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'Primary SMTP delivery for WBAM booking emails. Other WordPress emails are not changed.', 'jmdl-web-booking-availability-manager' ); ?></p></div></div>
				<form method="post">
					<?php wp_nonce_field( 'wbam_save_smtp_settings', 'wbam_smtp_settings_nonce' ); ?>
<div class="wbam-settings-note wbam-smtp-card">
						<strong><?php esc_html_e( 'SMTP Server', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<p><?php esc_html_e( 'Enter the SMTP details supplied by your email provider or hosting provider.', 'jmdl-web-booking-availability-manager' ); ?></p>
						<div class="wbam-smtp-server-layout">
							<div class="wbam-smtp-server-left">
								<label><span><?php esc_html_e( 'SMTP Host', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" name="wbam_smtp_host" value="<?php echo esc_attr( (string) $smtp['host'] ); ?>" placeholder="smtp.example.com" autocomplete="off"></label>
								<label class="wbam-smtp-auth-toggle"><span><?php esc_html_e( 'Authentication', 'jmdl-web-booking-availability-manager' ); ?></span><label class="wbam-settings-toggle"><input type="checkbox" name="wbam_smtp_auth" value="1" <?php checked( ! empty( $smtp['auth'] ) ); ?>><span><?php esc_html_e( 'Use SMTP authentication', 'jmdl-web-booking-availability-manager' ); ?></span></label></label>
							</div>
							<div class="wbam-smtp-server-right">
								<label><span><?php esc_html_e( 'Port', 'jmdl-web-booking-availability-manager' ); ?></span><input type="number" min="1" max="65535" name="wbam_smtp_port" value="<?php echo esc_attr( (string) $smtp['port'] ); ?>"></label>
								<label><span><?php esc_html_e( 'Encryption', 'jmdl-web-booking-availability-manager' ); ?></span><select name="wbam_smtp_encryption"><option value="tls" <?php selected( $smtp['encryption'], 'tls' ); ?>>TLS</option><option value="ssl" <?php selected( $smtp['encryption'], 'ssl' ); ?>>SSL</option><option value="none" <?php selected( $smtp['encryption'], 'none' ); ?>><?php esc_html_e( 'None', 'jmdl-web-booking-availability-manager' ); ?></option></select></label>
								<label><span><?php esc_html_e( 'Username', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" name="wbam_smtp_username" value="<?php echo esc_attr( (string) $smtp['username'] ); ?>" autocomplete="off"></label>
								<label><span><?php esc_html_e( 'Password', 'jmdl-web-booking-availability-manager' ); ?></span><input type="password" name="wbam_smtp_password" value="" placeholder="<?php echo esc_attr( ! empty( $smtp['password'] ) ? __( 'Saved — leave blank to keep current password', 'jmdl-web-booking-availability-manager' ) : __( 'SMTP password', 'jmdl-web-booking-availability-manager' ) ); ?>" autocomplete="new-password"><small><?php esc_html_e( 'For security, the saved password is never displayed here.', 'jmdl-web-booking-availability-manager' ); ?></small></label>
							</div>
						</div>
					</div>

					<div class="wbam-settings-note wbam-smtp-card">
						<strong><?php esc_html_e( 'Sender', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<p><?php esc_html_e( 'Use a From Email accepted by your SMTP provider. Many providers require this to match the authenticated mailbox or an approved sender.', 'jmdl-web-booking-availability-manager' ); ?></p>
						<div class="wbam-smtp-grid wbam-smtp-grid--two">
							<label><span><?php esc_html_e( 'From Email', 'jmdl-web-booking-availability-manager' ); ?></span><input type="email" name="wbam_smtp_from_email" value="<?php echo esc_attr( (string) $smtp['from_email'] ); ?>" placeholder="booking@example.com"></label>
							<label><span><?php esc_html_e( 'From Name', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" name="wbam_smtp_from_name" value="<?php echo esc_attr( (string) $smtp['from_name'] ); ?>" placeholder="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>"></label>
						</div>
					</div>

					<div class="wbam-settings-note wbam-smtp-test-card">
						<div><strong><?php esc_html_e( 'Send SMTP Test', 'jmdl-web-booking-availability-manager' ); ?></strong><p><?php esc_html_e( 'Send a simple WBAM test message using the currently saved SMTP settings.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
						<div class="wbam-smtp-test-row"><input type="email" id="wbam-smtp-test-recipient" value="<?php echo esc_attr( $smtp_test_recipient ); ?>" placeholder="name@example.com"><button type="button" class="button" id="wbam-smtp-send-test"><?php esc_html_e( 'Send Test', 'jmdl-web-booking-availability-manager' ); ?></button></div><div id="wbam-smtp-test-result" class="wbam-smtp-test-result" aria-live="polite"></div>
					</div>

					<?php submit_button( __( 'Save SMTP Settings', 'jmdl-web-booking-availability-manager' ) ); ?>
				</form>
			</div>
			<?php
			$this->close_page();
			return;
		}

		if ( 'browser_notifications' === $tab ) {
		$alerts  = '1' === (string) get_option( 'wbam_admin_new_booking_alerts', '1' );
		$desktop = '1' === (string) get_option( 'wbam_admin_desktop_notifications', '1' );
		$modal   = '1' === (string) get_option( 'wbam_admin_booking_view_modal', '1' );

		?>
		<div class="wbam-panel wbam-settings-page">
			<div class="wbam-panel-title"><div><h2><?php esc_html_e( 'Browser Notifications', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'Control in-dashboard alerts, browser permission prompts, and administrator booking-view behavior.', 'jmdl-web-booking-availability-manager' ); ?></p></div></div>
			<form method="post">
				<?php wp_nonce_field( 'wbam_save_settings', 'wbam_settings_nonce' ); ?>
				<div class="wbam-settings-list">
					<label class="wbam-settings-option"><span><strong><?php esc_html_e( 'New booking alerts', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Show an in-dashboard notification when a new booking arrives while any WordPress admin page is open.', 'jmdl-web-booking-availability-manager' ); ?></small></span><input type="checkbox" name="wbam_admin_new_booking_alerts" value="1" <?php checked( $alerts ); ?>></label>
					<label class="wbam-settings-option"><span><strong><?php esc_html_e( 'Desktop/browser notification prompt', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'When new booking alerts are enabled, offer the administrator the browser permission control for background desktop notifications.', 'jmdl-web-booking-availability-manager' ); ?></small></span><input type="checkbox" name="wbam_admin_desktop_notifications" value="1" <?php checked( $desktop ); ?>></label>
					<label class="wbam-settings-option"><span><strong><?php esc_html_e( 'Open booking details in View modal', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Use the quick booking details popup from All Bookings. When disabled, View opens the full Edit Booking screen instead.', 'jmdl-web-booking-availability-manager' ); ?></small></span><input type="checkbox" name="wbam_admin_booking_view_modal" value="1" <?php checked( $modal ); ?>></label>
				</div>
				<?php submit_button( __( 'Save Notification Settings', 'jmdl-web-booking-availability-manager' ) ); ?>
			</form>
			<div class="wbam-settings-note"><strong><?php esc_html_e( 'Browser permission note', 'jmdl-web-booking-availability-manager' ); ?></strong><p><?php esc_html_e( 'Desktop notifications also require permission from the browser. WBAM can request that permission, but WordPress cannot grant it automatically.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
			<div class="wbam-settings-note wbam-browser-notification-status"><strong><?php esc_html_e( 'This browser', 'jmdl-web-booking-availability-manager' ); ?></strong><p><?php esc_html_e( 'Permission status:', 'jmdl-web-booking-availability-manager' ); ?> <b id="wbam-notification-permission">—</b></p><p><button type="button" class="button button-secondary" id="wbam-enable-desktop-notifications"><?php esc_html_e( 'Enable desktop notifications', 'jmdl-web-booking-availability-manager' ); ?></button> <button type="button" class="button" id="wbam-test-desktop-notification"><?php esc_html_e( 'Test notification', 'jmdl-web-booking-availability-manager' ); ?></button></p><small><?php esc_html_e( 'These controls affect only the browser/device you are using now. Each browser must grant permission separately.', 'jmdl-web-booking-availability-manager' ); ?></small></div>
			<div id="wbam-notification-test-result" class="wbam-settings-note" style="display:none;margin-top:12px"></div>
			<div class="wbam-settings-note wbam-notification-help" style="margin-top:12px"><strong><?php esc_html_e( 'How to enable desktop notifications', 'jmdl-web-booking-availability-manager' ); ?></strong><p><?php esc_html_e( 'Desktop notifications must be allowed in both your browser and your computer. Use the steps below on each browser/device used by an administrator.', 'jmdl-web-booking-availability-manager' ); ?></p><div class="wbam-notification-help-grid">
				<div class="wbam-notification-help-card"><h4>Google Chrome</h4><ol><li><?php esc_html_e( 'Open WBAM → Settings → Browser Notifications and click Enable desktop notifications.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'When Chrome asks, choose Allow.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'If permission was blocked before: click the site controls icon beside the address bar → Site settings → Notifications → Allow, then reload the page.', 'jmdl-web-booking-availability-manager' ); ?></li></ol></div>
				<div class="wbam-notification-help-card"><h4>Microsoft Edge</h4><ol><li><?php esc_html_e( 'Open WBAM → Settings → Browser Notifications and click Enable desktop notifications.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'Choose Allow when Edge asks.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'If blocked before: click the lock/site controls icon → Permissions for this site → Notifications → Allow, then reload.', 'jmdl-web-booking-availability-manager' ); ?></li></ol></div>
				<div class="wbam-notification-help-card"><h4>Mozilla Firefox</h4><ol><li><?php esc_html_e( 'Open WBAM → Settings → Browser Notifications and click Enable desktop notifications.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'Choose Allow Notifications when Firefox asks.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'If blocked before: click the permissions icon near the address bar, clear the blocked notification permission, reload, then enable again.', 'jmdl-web-booking-availability-manager' ); ?></li></ol></div>
				<div class="wbam-notification-help-card"><h4>Safari (macOS)</h4><ol><li><?php esc_html_e( 'Open Safari Settings → Websites → Notifications.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'Set this WordPress site to Allow.', 'jmdl-web-booking-availability-manager' ); ?></li><li><?php esc_html_e( 'Then return to WBAM → Settings → Browser Notifications and use Test notification.', 'jmdl-web-booking-availability-manager' ); ?></li></ol></div>
			</div><div class="wbam-notification-os-note"><strong><?php esc_html_e( 'Also check your computer', 'jmdl-web-booking-availability-manager' ); ?></strong><p><?php esc_html_e( 'Windows: Settings → System → Notifications → make sure your browser is On and Do not disturb is Off. macOS: System Settings → Notifications → select your browser → Allow Notifications.', 'jmdl-web-booking-availability-manager' ); ?></p></div><p><strong><?php esc_html_e( 'Final check:', 'jmdl-web-booking-availability-manager' ); ?></strong> <?php esc_html_e( 'Click Test notification. You should see the WBAM in-admin toast and, when desktop permission is working, a system notification banner.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
		</div>
		<?php
			$this->close_page();
			return;
		}

		$email_definitions = \WBAM\Bookings\EmailManager::template_definitions();
		$partial_payment_email_enabled = \WBAM\Bookings\EmailManager::partial_payment_enabled();
		$email_visible_definitions = array_filter( $email_definitions, static function( $definition ) use ( $partial_payment_email_enabled ) {
			return $partial_payment_email_enabled || 'partial_payment' !== (string) ( $definition['event'] ?? '' );
		} );
		$email_placeholders = \WBAM\Bookings\EmailManager::placeholders();
		$email_admin_recipients = trim( (string) get_option( 'wbam_email_admin_recipients', '' ) );
		if ( '' === $email_admin_recipients ) { $email_admin_recipients = (string) get_option( 'admin_email', '' ); }
		$current_user = wp_get_current_user();
		$email_test_recipient = $current_user && $current_user->user_email ? $current_user->user_email : (string) get_option( 'admin_email', '' );
		$email_global = \WBAM\Bookings\EmailManager::global_settings();
		?>
        <div class="wbam-panel wbam-settings-page">
            <div class="wbam-panel-title"><div><h2><?php esc_html_e( 'Email Notifications', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'Configure the global WBAM email design and the messages sent for each booking event.', 'jmdl-web-booking-availability-manager' ); ?></p></div></div>
            <form method="post" id="wbam-email-settings-form" class="wbam-email-settings wbam-email-settings--global">
                <?php wp_nonce_field( 'wbam_save_email_settings', 'wbam_email_settings_nonce' ); ?>

                <div class="wbam-email-global-card">
                    <div class="wbam-email-section-heading"><h3><?php esc_html_e( 'Global Email Design', 'jmdl-web-booking-availability-manager' ); ?></h3><p><?php esc_html_e( 'Used by every customer and administrator booking email in WBAM Core.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
                    <div class="wbam-email-logo-row">
                        <div class="wbam-email-logo-preview" id="wbam-email-logo-preview">
                            <?php if ( ! empty( $email_global['logo_url'] ) ) : ?><img src="<?php echo esc_url( $email_global['logo_url'] ); ?>" alt=""><?php else : ?><span><?php esc_html_e( 'No logo selected', 'jmdl-web-booking-availability-manager' ); ?></span><?php endif; ?>
                        </div>
                        <div class="wbam-email-logo-controls">
                            <input type="hidden" id="wbam-email-logo-url" name="wbam_email_global[logo_url]" value="<?php echo esc_attr( (string) $email_global['logo_url'] ); ?>">
                            <div><button type="button" class="button" id="wbam-email-logo-select"><?php esc_html_e( 'Upload / Select Logo', 'jmdl-web-booking-availability-manager' ); ?></button> <button type="button" class="button" id="wbam-email-logo-remove"><?php esc_html_e( 'Remove Logo', 'jmdl-web-booking-availability-manager' ); ?></button></div>
                            <div class="wbam-email-logo-size"><label><?php esc_html_e( 'Logo Max Width', 'jmdl-web-booking-availability-manager' ); ?><input type="number" min="40" max="600" name="wbam_email_global[logo_width]" value="<?php echo esc_attr( (string) $email_global['logo_width'] ); ?>"><span>px</span></label><label><?php esc_html_e( 'Logo Max Height', 'jmdl-web-booking-availability-manager' ); ?><input type="number" min="30" max="300" name="wbam_email_global[logo_height]" value="<?php echo esc_attr( (string) $email_global['logo_height'] ); ?>"><span>px</span></label></div>
                        </div>
                    </div>
                    <div class="wbam-email-global-grid">
                        <label class="wbam-email-field"><span><?php esc_html_e( 'From Name', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" name="wbam_email_global[from_name]" value="<?php echo esc_attr( (string) $email_global['from_name'] ); ?>"><small><?php esc_html_e( 'The sender name shown in the recipient’s email application.', 'jmdl-web-booking-availability-manager' ); ?></small></label>
                        <label class="wbam-email-field"><span><?php esc_html_e( 'Admin recipient email(s)', 'jmdl-web-booking-availability-manager' ); ?></span><textarea name="wbam_email_admin_recipients" rows="2" placeholder="admin@example.com"><?php echo esc_textarea( $email_admin_recipients ); ?></textarea><small><?php esc_html_e( 'Separate multiple addresses with commas, spaces, semicolons, or new lines.', 'jmdl-web-booking-availability-manager' ); ?></small></label>
                    </div>
                </div>

                <div class="wbam-email-placeholders"><strong><?php esc_html_e( 'Available placeholders', 'jmdl-web-booking-availability-manager' ); ?></strong><div><?php foreach ( $email_placeholders as $placeholder => $description ) : ?><code title="<?php echo esc_attr( $description ); ?>"><?php echo esc_html( $placeholder ); ?></code><?php endforeach; ?></div></div>

                <div class="wbam-email-template-card">
                    <div class="wbam-email-section-heading"><h3><?php esc_html_e( 'Email Templates', 'jmdl-web-booking-availability-manager' ); ?></h3><p><?php esc_html_e( 'Customer and administrator emails now have independent generated sections and Paid receipt attachment settings.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
                    <div class="wbam-email-group-tabs" role="tablist"><button type="button" class="button wbam-email-group-tab is-active" data-email-group="customer" aria-selected="true"><?php esc_html_e( 'Customer Emails', 'jmdl-web-booking-availability-manager' ); ?></button><button type="button" class="button wbam-email-group-tab" data-email-group="admin" aria-selected="false"><?php esc_html_e( 'Admin Emails — All Bookings', 'jmdl-web-booking-availability-manager' ); ?></button></div>

                    <?php foreach ( array( 'customer' => __( 'Customer Emails', 'jmdl-web-booking-availability-manager' ), 'admin' => __( 'Admin Emails', 'jmdl-web-booking-availability-manager' ) ) as $email_group_key => $email_group_label ) :
                        $group_sections = isset( $email_global[ $email_group_key . '_sections' ] ) && is_array( $email_global[ $email_group_key . '_sections' ] ) ? $email_global[ $email_group_key . '_sections' ] : array(); ?>
                        <div class="wbam-email-group-panel" data-email-group-panel="<?php echo esc_attr( $email_group_key ); ?>" <?php echo 'customer' === $email_group_key ? '' : 'hidden'; ?>>
                            <div class="wbam-email-generated-card wbam-email-generated-card--inside-tab">
                                <div class="wbam-email-section-heading"><h3><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 echo esc_html( sprintf( __( '%s — Generated Email Sections', 'jmdl-web-booking-availability-manager' ), $email_group_label ) ); ?></h3><p><?php esc_html_e( 'Choose which generated booking details appear after the custom message for this email group.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
                                <label class="wbam-email-check-row"><input type="checkbox" name="wbam_email_global[<?php echo esc_attr( $email_group_key ); ?>_sections][show_customer_information]" value="1" <?php checked( '1', (string) ( $group_sections['show_customer_information'] ?? '1' ) ); ?>><span><strong><?php esc_html_e( 'Customer Information', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Customer name, email, phone number, and address.', 'jmdl-web-booking-availability-manager' ); ?></small></span></label>
                                <label class="wbam-email-check-row"><input type="checkbox" name="wbam_email_global[<?php echo esc_attr( $email_group_key ); ?>_sections][show_booking_information]" value="1" <?php checked( '1', (string) ( $group_sections['show_booking_information'] ?? '1' ) ); ?>><span><strong><?php esc_html_e( 'Booking Information', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Reference, Venue / Court, Bookable Item, schedule, status, and booking notes.', 'jmdl-web-booking-availability-manager' ); ?></small></span></label>
                                <label class="wbam-email-check-row"><input type="checkbox" name="wbam_email_global[<?php echo esc_attr( $email_group_key ); ?>_sections][show_payment_information]" value="1" <?php checked( '1', (string) ( $group_sections['show_payment_information'] ?? '1' ) ); ?>><span><strong><?php esc_html_e( 'Payment Information', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Total, paid amount, and remaining balance when applicable.', 'jmdl-web-booking-availability-manager' ); ?></small></span></label>
                                <label class="wbam-email-check-row"><input type="checkbox" name="wbam_email_global[<?php echo esc_attr( $email_group_key ); ?>_sections][show_services]" value="1" <?php checked( '1', (string) ( $group_sections['show_services'] ?? '1' ) ); ?>><span><strong><?php esc_html_e( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Shows selected add-ons only when the booking contains them.', 'jmdl-web-booking-availability-manager' ); ?></small></span></label>
                                <label class="wbam-email-check-row wbam-email-check-row--receipt"><input type="checkbox" name="wbam_email_global[<?php echo esc_attr( $email_group_key ); ?>_sections][attach_paid_receipt]" value="1" <?php checked( '1', (string) ( $group_sections['attach_paid_receipt'] ?? '0' ) ); ?>><span><strong><?php esc_html_e( 'Attach Receipt PDF to Paid notification', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'When enabled, the Paid email for this group includes a generated PDF receipt with booking and payment details.', 'jmdl-web-booking-availability-manager' ); ?></small></span></label>
                            </div>

                            <div class="wbam-email-template-list">
                            <?php foreach ( $email_visible_definitions as $key => $definition ) : if ( $email_group_key !== (string) $definition['group'] ) { continue; } $template = \WBAM\Bookings\EmailManager::template( $key ); ?>
                                <details class="wbam-email-template" data-email-group="<?php echo esc_attr( $definition['group'] ); ?>">
                                    <summary><span class="wbam-email-template-label"><?php echo esc_html( $definition['label'] ); ?></span><span class="wbam-email-template-actions"><label class="wbam-email-template-toggle" title="<?php esc_attr_e( 'Enable or disable this email', 'jmdl-web-booking-availability-manager' ); ?>"><span class="wbam-module-toggle"><input type="checkbox" name="wbam_email_templates[<?php echo esc_attr( $key ); ?>][enabled]" value="1" <?php checked( ! empty( $template['enabled'] ) ); ?>><span class="wbam-module-toggle__slider" aria-hidden="true"></span></span><span class="wbam-email-template-state-text"><?php echo ! empty( $template['enabled'] ) ? esc_html__( 'Enabled', 'jmdl-web-booking-availability-manager' ) : esc_html__( 'Disabled', 'jmdl-web-booking-availability-manager' ); ?></span></label><span class="wbam-email-template-chevron" aria-hidden="true"></span></span></summary>
                                    <div class="wbam-email-template-body">
                                        <label class="wbam-email-field wbam-email-field--wide"><span><?php esc_html_e( 'Email Subject', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" name="wbam_email_templates[<?php echo esc_attr( $key ); ?>][subject]" value="<?php echo esc_attr( $template['subject'] ); ?>"></label>
                                        <label class="wbam-email-field wbam-email-field--wide"><span><?php esc_html_e( 'Email Heading', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" name="wbam_email_templates[<?php echo esc_attr( $key ); ?>][heading]" value="<?php echo esc_attr( $template['heading'] ); ?>"></label>
                                        <div class="wbam-email-field wbam-email-field--wide"><span><?php esc_html_e( 'Email Content', 'jmdl-web-booking-availability-manager' ); ?></span><?php wp_editor( (string) $template['message'], 'wbam_email_message_' . sanitize_key( $key ), array( 'textarea_name' => 'wbam_email_templates[' . $key . '][message]', 'textarea_rows' => 8, 'media_buttons' => false, 'teeny' => true ) ); ?><small><?php esc_html_e( 'Use the placeholders above anywhere in the message. The generated sections selected above are added below this content.', 'jmdl-web-booking-availability-manager' ); ?></small></div>
                                    </div>
                                </details>
                            <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="wbam-email-footer-card">
                    <div class="wbam-email-section-heading"><h3><?php esc_html_e( 'Global Footer', 'jmdl-web-booking-availability-manager' ); ?></h3><p><?php esc_html_e( 'Shown at the bottom of all WBAM booking emails.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
                    <?php wp_editor( (string) $email_global['footer'], 'wbam_email_global_footer', array( 'textarea_name' => 'wbam_email_global[footer]', 'textarea_rows' => 5, 'media_buttons' => false, 'teeny' => true ) ); ?>
                </div>

                <div class="wbam-email-test-box">
                    <div><strong><?php esc_html_e( 'Send test email', 'jmdl-web-booking-availability-manager' ); ?></strong><small><?php esc_html_e( 'Uses built-in sample booking data. No real customer data is used.', 'jmdl-web-booking-availability-manager' ); ?></small></div>
                    <select id="wbam-email-test-template" name="wbam_email_test_template"><?php foreach ( $email_visible_definitions as $key => $definition ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $definition['label'] ); ?></option><?php endforeach; ?></select>
                    <input type="email" id="wbam-email-test-recipient" name="wbam_email_test_recipient" value="<?php echo esc_attr( $email_test_recipient ); ?>" placeholder="name@example.com">
                    <button type="button" class="button" id="wbam-email-send-test"><?php esc_html_e( 'Send Test Email', 'jmdl-web-booking-availability-manager' ); ?></button>
                    <div id="wbam-email-test-result" class="wbam-email-test-result" aria-live="polite"></div>
                </div>

                <?php submit_button( __( 'Save Email Settings', 'jmdl-web-booking-availability-manager' ) ); ?>
            </form>
        </div>
		</div>
		<?php
		$this->close_page();
	}
	public function render_shortcodes_page(): void {
		$this->open_page( __( 'Shortcodes', 'jmdl-web-booking-availability-manager' ), __( 'Frontend booking form shortcodes and filters', 'jmdl-web-booking-availability-manager' ) );
		?>
		<div class="wbam-panel wbam-shortcodes-page">
			<div class="wbam-panel-title"><div><h2><?php esc_html_e( 'Booking Form Shortcodes', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'Create a WordPress page and paste the shortcode that matches the booking experience you want.', 'jmdl-web-booking-availability-manager' ); ?></p></div></div>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Use case', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Shortcode', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Customer sees', 'jmdl-web-booking-availability-manager' ); ?></th></tr></thead><tbody>
			<tr><td><?php esc_html_e( 'All available items', 'jmdl-web-booking-availability-manager' ); ?></td><td><code>[wbam_booking_form]</code></td><td><?php esc_html_e( 'Customer chooses the Venue / Court and then a Bookable Item.', 'jmdl-web-booking-availability-manager' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'One Venue / Court', 'jmdl-web-booking-availability-manager' ); ?></td><td><code>[wbam_booking_form location="venue-court-slug"]</code></td><td><?php esc_html_e( 'Replace venue-court-slug with the slug shown below the Venue / Court name in Catalog → Venues / Courts. The customer then chooses only from Bookable Items assigned to that Venue / Court.', 'jmdl-web-booking-availability-manager' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Single Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></td><td><code>[wbam_booking_form item="bookable-item-slug"]</code></td><td><?php esc_html_e( 'Replace bookable-item-slug with the slug shown below the Bookable Item name in Catalog → Bookable Items. Its assigned Venue / Court is detected automatically.', 'jmdl-web-booking-availability-manager' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Selected Bookable Items', 'jmdl-web-booking-availability-manager' ); ?></td><td><code>[wbam_booking_form items="bookable-item-slug-1,bookable-item-slug-2"]</code></td><td><?php esc_html_e( 'Enter two or more Bookable Item slugs separated by commas. The customer chooses only from those items, and each item uses its assigned Venue / Court automatically.', 'jmdl-web-booking-availability-manager' ); ?></td></tr>
			</tbody></table>
			<div class="wbam-shortcode-filters"><h3><?php esc_html_e( 'How to find the slug', 'jmdl-web-booking-availability-manager' ); ?></h3><p class="description"><?php esc_html_e( 'Slugs are shown below each Venue / Court and Bookable Item name in Catalog. Copy the needed slug into the shortcode. When item or items is used, its assigned Venue / Court is detected automatically.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
		</div>
		<?php
		$this->close_page();
	}

	/**
	 * Render a main section and its child-page sitemap.
	 *
	 * @param string $section_key Section key.
	 */
	private function render_section( string $section_key ): void {
		if ( ! isset( $this->sections[ $section_key ] ) ) {
			wp_die( esc_html__( 'WBAM section not found.', 'jmdl-web-booking-availability-manager' ) );
		}

		$section = $this->sections[ $section_key ];

		$this->open_page( $section['label'], $section['description'] );
		?>
		<div class="wbam-breadcrumb">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::ROOT_SLUG ) ); ?>">
				<?php esc_html_e( 'WBAM', 'jmdl-web-booking-availability-manager' ); ?>
			</a>
			<span>/</span>
			<strong><?php echo esc_html( $section['label'] ); ?></strong>
		</div>

		<div class="wbam-grid">
			<?php foreach ( $section['children'] as $child ) : ?>
				<a class="wbam-card" href="<?php echo esc_url( $this->get_child_url( $child ) ); ?>">
					<h2><?php echo esc_html( $child['label'] ); ?></h2>
					<p><?php echo esc_html( $child['description'] ); ?></p>
					<span class="wbam-card__action">
						<?php esc_html_e( 'Open page', 'jmdl-web-booking-availability-manager' ); ?>
						<span class="dashicons dashicons-arrow-right-alt2"></span>
					</span>
				</a>
			<?php endforeach; ?>
		</div>
		<?php
		$this->close_page();
	}

	/**
	 * Render a placeholder for a feature that will be developed later.
	 *
	 * @param string $section_key Parent section key.
	 * @param array  $child       Child page definition.
	 */
	private function render_placeholder( string $section_key, array $child ): void {
		$section = $this->sections[ $section_key ];

		if ( 'wbam-calendar-design' === $child['slug'] ) {
			$this->render_calendar_design_settings( $section, $child );
			return;
		}

		$this->open_page( $child['label'], $child['description'] );
		?>
		<div class="wbam-breadcrumb">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::ROOT_SLUG ) ); ?>">
				<?php esc_html_e( 'WBAM', 'jmdl-web-booking-availability-manager' ); ?>
			</a>
			<span>/</span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $section['slug'] ) ); ?>">
				<?php echo esc_html( $section['label'] ); ?>
			</a>
			<span>/</span>
			<strong><?php echo esc_html( $child['label'] ); ?></strong>
		</div>

		<div class="wbam-empty-state">
			<span class="dashicons dashicons-hammer"></span>
			<h2><?php esc_html_e( 'Page registered and ready for development', 'jmdl-web-booking-availability-manager' ); ?></h2>
			<p>
				<?php esc_html_e( 'This route is part of the permanent WBAM sitemap. We can now add its fields, database records, permissions, REST endpoints, and business rules without changing the menu structure.', 'jmdl-web-booking-availability-manager' ); ?>
			</p>
			<p class="wbam-route">
				<code><?php echo esc_html( 'admin.php?page=' . $child['slug'] ); ?></code>
			</p>
			<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $section['slug'] ) ); ?>">
				<?php
				printf(
					/* translators: %s: parent section label. */
					esc_html__( 'Back to %s', 'jmdl-web-booking-availability-manager' ),
					esc_html( $section['label'] )
				);
				?>
			</a>
		</div>
		<?php
		$this->close_page();
	}


	/**
	 * Render frontend date/time selector settings.
	 *
	 * @param array<string,mixed> $section Parent section.
	 * @param array<string,string> $child Child definition.
	 */
	private function render_calendar_design_settings( array $section, array $child ): void {
		if ( isset( $_POST['wbam_calendar_design_save'] ) ) {
			check_admin_referer( 'wbam_calendar_design' );
			$date_selector = isset( $_POST['wbam_frontend_date_selector'] ) ? sanitize_key( wp_unslash( $_POST['wbam_frontend_date_selector'] ) ) : 'calendar';
			$time_selector = isset( $_POST['wbam_frontend_time_selector'] ) ? sanitize_key( wp_unslash( $_POST['wbam_frontend_time_selector'] ) ) : 'grid';
			$horizon       = isset( $_POST['wbam_frontend_date_horizon'] ) ? absint( $_POST['wbam_frontend_date_horizon'] ) : 90;
			update_option( 'wbam_frontend_date_selector', in_array( $date_selector, array( 'calendar', 'dropdown', 'native' ), true ) ? $date_selector : 'calendar' );
			update_option( 'wbam_frontend_time_selector', in_array( $time_selector, array( 'grid', 'dropdown' ), true ) ? $time_selector : 'grid' );
			update_option( 'wbam_frontend_date_horizon', min( 120, max( 30, $horizon ) ) );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Calendar design settings saved.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		}

		$date_selector = get_option( 'wbam_frontend_date_selector', 'calendar' );
		$time_selector = get_option( 'wbam_frontend_time_selector', 'grid' );
		$horizon       = min( 120, max( 30, absint( get_option( 'wbam_frontend_date_horizon', 90 ) ) ) );

		$this->open_page( $child['label'], $child['description'] );
		?>
		<div class="wbam-breadcrumb">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::ROOT_SLUG ) ); ?>"><?php esc_html_e( 'WBAM', 'jmdl-web-booking-availability-manager' ); ?></a>
			<span>/</span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $section['slug'] ) ); ?>"><?php echo esc_html( $section['label'] ); ?></a>
			<span>/</span><strong><?php echo esc_html( $child['label'] ); ?></strong>
		</div>
		<form method="post" class="wbam-panel" style="max-width:820px">
			<?php wp_nonce_field( 'wbam_calendar_design' ); ?>
			<h2><?php esc_html_e( 'Frontend schedule selector', 'jmdl-web-booking-availability-manager' ); ?></h2>
			<p><?php esc_html_e( 'These settings control [wbam_booking_form]. Availability Rules remain the source of truth.', 'jmdl-web-booking-availability-manager' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="wbam_frontend_date_selector"><?php esc_html_e( 'Date selector', 'jmdl-web-booking-availability-manager' ); ?></label></th><td>
					<select name="wbam_frontend_date_selector" id="wbam_frontend_date_selector">
						<option value="calendar" <?php selected( $date_selector, 'calendar' ); ?>><?php esc_html_e( 'Availability Calendar (recommended)', 'jmdl-web-booking-availability-manager' ); ?></option>
						<option value="dropdown" <?php selected( $date_selector, 'dropdown' ); ?>><?php esc_html_e( 'Available Dates Dropdown', 'jmdl-web-booking-availability-manager' ); ?></option>
						<option value="native" <?php selected( $date_selector, 'native' ); ?>><?php esc_html_e( 'Native Date Picker', 'jmdl-web-booking-availability-manager' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Calendar and Dropdown show only dates that contain at least one complete slot for the selected duration.', 'jmdl-web-booking-availability-manager' ); ?></p>
				</td></tr>
				<tr><th scope="row"><label for="wbam_frontend_time_selector"><?php esc_html_e( 'Time selector', 'jmdl-web-booking-availability-manager' ); ?></label></th><td>
					<select name="wbam_frontend_time_selector" id="wbam_frontend_time_selector">
						<option value="grid" <?php selected( $time_selector, 'grid' ); ?>><?php esc_html_e( 'Display All Available Time Blocks', 'jmdl-web-booking-availability-manager' ); ?></option>
						<option value="dropdown" <?php selected( $time_selector, 'dropdown' ); ?>><?php esc_html_e( 'Available Times Dropdown', 'jmdl-web-booking-availability-manager' ); ?></option>
					</select>
				</td></tr>
				<tr><th scope="row"><label for="wbam_frontend_date_horizon"><?php esc_html_e( 'Date search horizon', 'jmdl-web-booking-availability-manager' ); ?></label></th><td>
					<input type="number" min="30" max="120" step="1" name="wbam_frontend_date_horizon" id="wbam_frontend_date_horizon" value="<?php echo esc_attr( $horizon ); ?>"> <?php esc_html_e( 'days', 'jmdl-web-booking-availability-manager' ); ?>
					<p class="description"><?php esc_html_e( 'WBAM pre-checks these dates so unavailable dates can be disabled or omitted.', 'jmdl-web-booking-availability-manager' ); ?></p>
				</td></tr>
			</table>
			<p class="submit"><button class="button button-primary" type="submit" name="wbam_calendar_design_save" value="1"><?php esc_html_e( 'Save Changes', 'jmdl-web-booking-availability-manager' ); ?></button></p>
		</form>
		<?php
		$this->close_page();
	}

	/**
	 * Output the persistent WBAM application sidebar template.
	 */
	public function render_app_shell_template(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 !== strpos( $page, 'wbam-' ) ) { return; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$current = $page . ( $tab ? ':' . $tab : '' );
		$links = array(
			array( 'type'=>'link', 'label'=>__( 'Dashboard', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-dashboard', 'url'=>admin_url( 'admin.php?page=wbam-dashboard' ), 'match'=>array('wbam-dashboard') ),
			array( 'type'=>'group', 'label'=>__( 'Bookings', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-calendar-alt', 'children'=>array(
				array( 'label'=>__( 'All Bookings', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-bookings&tab=all' ), 'match'=>array('wbam-bookings','wbam-bookings:all','wbam-bookings:create','wbam-bookings:holds','wbam-bookings:activity') ),
				array( 'label'=>__( 'Calendar', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-bookings&tab=calendar' ), 'match'=>array('wbam-bookings:calendar') ),
			) ),
			array( 'type'=>'link', 'label'=>__( 'Customers', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-groups', 'url'=>admin_url( 'admin.php?page=wbam-customers' ), 'match'=>array('wbam-customers') ),
			array( 'type'=>'group', 'label'=>__( 'Catalog', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-store', 'children'=>array(
				array( 'label'=>__( 'Venues / Courts', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-catalog&tab=locations' ), 'match'=>array('wbam-catalog','wbam-catalog:locations') ),
				array( 'label'=>__( 'Bookable Items', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-catalog&tab=items' ), 'match'=>array('wbam-catalog:items') ),
				array( 'label'=>__( 'Resources', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-catalog&tab=resources' ), 'match'=>array('wbam-catalog:resources') ),
				array( 'label'=>__( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-catalog&tab=services' ), 'match'=>array('wbam-catalog:services') ),
			) ),
			array( 'type'=>'group', 'label'=>__( 'Rules', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-filter', 'children'=>array(
				array( 'label'=>__( 'Availability', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-rules&tab=availability' ), 'match'=>array('wbam-rules','wbam-rules:availability') ),
				array( 'label'=>__( 'Price Discounts', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-rules&tab=pricing' ), 'match'=>array('wbam-rules:pricing') ),
			) ),
			array( 'type'=>'link', 'label'=>__( 'Shortcodes', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-shortcode', 'url'=>admin_url( 'admin.php?page=wbam-shortcodes' ), 'match'=>array('wbam-shortcodes') ),
			array( 'type'=>'group', 'label'=>__( 'Settings', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-admin-generic', 'children'=>array(
				array( 'label'=>__( 'General', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-settings&tab=general' ), 'match'=>array('wbam-settings','wbam-settings:general') ),
				array( 'label'=>__( 'Payment', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-settings&tab=payment' ), 'match'=>array('wbam-settings','wbam-settings:payment') ),
				array( 'label'=>__( 'Email Notifications', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-settings&tab=email_notifications' ), 'match'=>array('wbam-settings:email_notifications') ),
				array( 'label'=>__( 'SMTP', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-settings&tab=smtp' ), 'match'=>array('wbam-settings:smtp') ),
				array( 'label'=>__( 'Browser Notifications', 'jmdl-web-booking-availability-manager' ), 'url'=>admin_url( 'admin.php?page=wbam-settings&tab=browser_notifications' ), 'match'=>array('wbam-settings:browser_notifications','wbam-settings:notifications') ),
			) ),
			array( 'type'=>'link', 'label'=>__( 'Modules', 'jmdl-web-booking-availability-manager' ), 'icon'=>'dashicons-screenoptions', 'url'=>admin_url( 'admin.php?page=wbam-modules' ), 'match'=>array('wbam-modules'), 'highlight'=>true ),
		);
		echo '<template id="wbam-app-sidebar-template"><aside class="wbam-app-sidebar" aria-label="' . esc_attr__( 'WBAM navigation', 'jmdl-web-booking-availability-manager' ) . '">';
		echo '<div class="wbam-sidebar-title"><span class="dashicons dashicons-calendar-alt"></span><div><strong>WBAM</strong><small>' . esc_html__( 'Core', 'jmdl-web-booking-availability-manager' ) . '</small></div></div><nav>';
		foreach ( $links as $item ) {
			if ( 'group' === $item['type'] ) {
				$group_active=false; foreach($item['children'] as $child){ if(in_array($current,$child['match'],true)){ $group_active=true; break; } }
				echo '<div class="wbam-sidebar-group' . ( $group_active ? ' is-active' : '' ) . '"><div class="wbam-sidebar-group-title"><span class="dashicons ' . esc_attr($item['icon']) . '"></span><span>' . esc_html($item['label']) . '</span></div><div class="wbam-sidebar-children">';
				foreach ( $item['children'] as $child ) { $active=in_array($current,$child['match'],true); echo '<a class="wbam-sidebar-link wbam-sidebar-child' . ($active?' is-active':'') . '" href="' . esc_url($child['url']) . '">' . esc_html($child['label']) . '</a>'; }
				echo '</div></div>';
			} else {
				$active=in_array($current,$item['match'],true); echo '<a class="wbam-sidebar-link wbam-sidebar-root' . ($active?' is-active':'') . (!empty($item['highlight'])?' is-highlighted':'') . '" href="' . esc_url($item['url']) . '"><span class="dashicons ' . esc_attr($item['icon']) . '"></span><span>' . esc_html($item['label']) . '</span></a>';
			}
		}
		echo '</nav></aside></template>';
	}

	/**
	 * Open a WBAM page wrapper.
	 *
	 * @param string $title       Page title.
	 * @param string $description Page description.
	 */
	private function open_page( string $title, string $description ): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access WBAM.', 'jmdl-web-booking-availability-manager' ) );
		}

		$is_dashboard = __( 'Dashboard', 'jmdl-web-booking-availability-manager' ) === $title;
		$tagline      = $is_dashboard
			? __( 'Booking analytics, customers, and recent activity', 'jmdl-web-booking-availability-manager' )
			: __( 'Flexible booking, availability, resources, pricing, and customer scheduling for WordPress.', 'jmdl-web-booking-availability-manager' );
		$badge        = $is_dashboard
			? __( 'Booking & availability management', 'jmdl-web-booking-availability-manager' )
			: $title;
		?>
		<div class="wrap wbam-wrap">
			<header class="wbam-page-header wbam-jmdl-header">
				<div class="wbam-jmdl-header__brand">
					<h1 class="wbam-brand-title">
						<img class="wbam-brand-title__logo" src="<?php echo esc_url( $this->jmdl_title_logo_url() ); ?>" alt="<?php esc_attr_e( 'JMDL Plugins', 'jmdl-web-booking-availability-manager' ); ?>">
						<span class="wbam-brand-title__product"><?php esc_html_e( 'Web Booking & Availability Manager', 'jmdl-web-booking-availability-manager' ); ?></span>
						<span class="wbam-version"><?php echo esc_html( 'v' . WBAM_VERSION ); ?></span>
					</h1>
					<p><?php echo esc_html( $tagline ); ?></p>
					<div class="wbam-header-meta-row">
						<strong class="wbam-header-badge"><?php echo esc_html( $badge ); ?></strong>
						<?php if ( ! $is_dashboard && '' !== trim( $description ) ) : ?>
							<span class="wbam-header-page-description"><?php echo esc_html( $description ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			</header>
		<?php
	}
	/**
	 * Close a WBAM page wrapper.
	 */
	private function close_page(): void {
		echo '</div>';
	}

	/**
	 * Build child route lookup.
	 */
	private function build_route_lookup(): void {
		foreach ( $this->sections as $section_key => $section ) {
			foreach ( $section['children'] as $child ) {
				if ( ! empty( $child['url'] ) ) {
					continue;
				}
				$this->routes[ $child['slug'] ] = array(
					'section' => $section_key,
					'label'   => $child['label'],
				);
			}
		}
	}

	/**
	 * Return the administrator URL for a sitemap child page.
	 *
	 * @param array<string,string> $child Child definition.
	 */
	private function get_child_url( array $child ): string {
		if ( ! empty( $child['url'] ) ) {
			return admin_url( $child['url'] );
		}

		return admin_url( 'admin.php?page=' . $child['slug'] );
	}

	/**
	 * Return the full administrator sitemap.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function get_sections(): array {
		return array(
			'dashboard' => array(
				'label'       => __( 'Dashboard', 'jmdl-web-booking-availability-manager' ),
				'slug'        => self::ROOT_SLUG,
				'icon'        => 'dashicons-dashboard',
				'description' => __( 'Overview, daily activity, and the WBAM development sitemap.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(),
			),
			'bookings' => array(
				'label'       => __( 'Bookings', 'jmdl-web-booking-availability-manager' ),
				'slug'        => 'wbam-bookings',
				'icon'        => 'dashicons-calendar-alt',
				'description' => __( 'Create, review, schedule, and audit bookings.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(
					$this->child( __( 'All Bookings', 'jmdl-web-booking-availability-manager' ), 'wbam-all-bookings', __( 'Search and manage every booking.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-bookings&tab=all' ),
					$this->child( __( 'Create Booking', 'jmdl-web-booking-availability-manager' ), 'wbam-create-booking', __( 'Create a booking from the administrator area.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-bookings&tab=create' ),
					$this->child( __( 'Booking Calendar', 'jmdl-web-booking-availability-manager' ), 'wbam-booking-calendar', __( 'View bookings by date, location, item, and resource.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-bookings&tab=calendar' ),
					$this->child( __( 'Activity', 'jmdl-web-booking-availability-manager' ), 'wbam-booking-activity', __( 'Review status changes and administrator actions.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-bookings&tab=activity' ),
				),
			),
			'customers' => array(
				'label'       => __( 'Customers', 'jmdl-web-booking-availability-manager' ),
				'slug'        => 'wbam-customers',
				'icon'        => 'dashicons-groups',
				'description' => __( 'Manage customer contact details and booking history.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(),
			),
			'catalog' => array(
				'label'       => __( 'Catalog', 'jmdl-web-booking-availability-manager' ),
				'slug'        => 'wbam-catalog',
				'icon'        => 'dashicons-store',
				'description' => __( 'Define locations, bookable items, and services or add-ons.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(
					$this->child( __( 'Venues / Courts', 'jmdl-web-booking-availability-manager' ), 'wbam-locations', __( 'Physical venues, branches, or operating locations.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-catalog&tab=locations' ),
					$this->child( __( 'Bookable Items', 'jmdl-web-booking-availability-manager' ), 'wbam-bookable-items', __( 'Activities, venues, rooms, courts, and other offerings.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-catalog&tab=items' ),
					$this->child( __( 'Resources', 'jmdl-web-booking-availability-manager' ), 'wbam-resources', __( 'Physical courts, rooms, fields, equipment pools, and shared conflict targets.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-catalog&tab=resources' ),
					$this->child( __( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ), 'wbam-services-addons', __( 'Optional or required item-specific add-ons with simple quantity and pricing rules.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-catalog&tab=services' ),
				),
			),
			'rules' => array(
				'label'       => __( 'Rules', 'jmdl-web-booking-availability-manager' ),
				'slug'        => 'wbam-rules',
				'icon'        => 'dashicons-filter',
				'description' => __( 'Availability overrides and general price discounts.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(
					$this->child( __( 'Availability', 'jmdl-web-booking-availability-manager' ), 'wbam-availability-rules', __( 'Operating schedules, closures, and booking availability.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-rules&tab=availability' ),
					$this->child( __( 'Blocked Dates', 'jmdl-web-booking-availability-manager' ), 'wbam-blocked-dates', __( 'Whole-day or partial-day closures that override normal availability.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-rules&tab=blocked' ),
					$this->child( __( 'Price Discounts', 'jmdl-web-booking-availability-manager' ), 'wbam-price-discounts', __( 'General percentage or fixed discounts.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-rules&tab=pricing' ),
				),
			),
			'shortcodes' => array(
				'label'       => __( 'Shortcodes', 'jmdl-web-booking-availability-manager' ),
				'slug'        => 'wbam-shortcodes',
				'icon'        => 'dashicons-shortcode',
				'description' => __( 'Frontend booking form shortcodes and filters.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(),
			),
			'settings' => array(
				'label'       => __( 'Settings', 'jmdl-web-booking-availability-manager' ),
				'slug'        => 'wbam-settings',
				'icon'        => 'dashicons-admin-generic',
				'description' => __( 'Configure WBAM Core payment and notification behavior.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(
					$this->child( __( 'Payment', 'jmdl-web-booking-availability-manager' ), 'wbam-settings-payment', __( 'Partial payment and offline payment behavior.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-settings&tab=payment' ),
					$this->child( __( 'Email Notifications', 'jmdl-web-booking-availability-manager' ), 'wbam-settings-email-notifications', __( 'Transactional customer and administrator email templates.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-settings&tab=email_notifications' ),
					$this->child( __( 'SMTP', 'jmdl-web-booking-availability-manager' ), 'wbam-settings-smtp', __( 'SMTP delivery for WBAM booking emails.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-settings&tab=smtp' ),
					$this->child( __( 'Browser Notifications', 'jmdl-web-booking-availability-manager' ), 'wbam-settings-browser-notifications', __( 'Administrator booking alerts and browser notification controls.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-settings&tab=browser_notifications' ),
				),
			),
			'modules' => array(
				'label'       => __( 'Modules', 'jmdl-web-booking-availability-manager' ),
				'slug'        => 'wbam-modules',
				'icon'        => 'dashicons-screenoptions',
				'description' => __( 'View optional JMDL extensions that are distributed separately and are not included in WBAM Core.', 'jmdl-web-booking-availability-manager' ),
				'children'    => array(
					$this->child( __( 'Resource Conflict Engine', 'jmdl-web-booking-availability-manager' ), 'wbam-module-resource-conflicts', __( 'Shared resources, divisible spaces, segments, and advanced conflict logic.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-modules' ),
					$this->child( __( 'Advanced Pricing', 'jmdl-web-booking-availability-manager' ), 'wbam-module-advanced-pricing', __( 'Seasonal, peak/off-peak, option, and layered pricing.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-modules' ),
					$this->child( __( 'Payments & Deposits', 'jmdl-web-booking-availability-manager' ), 'wbam-module-payments', __( 'Deposits, staged payments, balances, and payment workflows.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-modules' ),
					$this->child( __( 'Advanced Communications', 'jmdl-web-booking-availability-manager' ), 'wbam-module-communications', __( 'PDFs, agreements, reminders, and richer messaging.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-modules' ),
					$this->child( __( 'Workflow Automation', 'jmdl-web-booking-availability-manager' ), 'wbam-module-workflow', __( 'Approvals, waiting lists, auto-cancel, and custom booking statuses.', 'jmdl-web-booking-availability-manager' ), 'admin.php?page=wbam-modules' ),
				),
			),

		);
	}

	/**
	 * Create one child-page definition.
	 *
	 * @param string $label       Page label.
	 * @param string $slug        Admin page slug.
	 * @param string $description Page description.
	 * @param string $url         Optional native administrator route.
	 *
	 * @return array<string,string>
	 */
	private function child( string $label, string $slug, string $description, string $url = '' ): array {
		return array(
			'label'       => $label,
			'slug'        => $slug,
			'description' => $description,
			'url'         => $url,
		);
	}
}
