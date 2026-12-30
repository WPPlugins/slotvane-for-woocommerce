<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Admin' ) ) {
	class Wpcdt_Admin {
		protected static $instance = null;
		protected static $settings = [];

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {
			self::$settings = Wpcdt_Helper::get_settings();

			// Admin menu
			add_action( 'admin_menu', [ $this, 'admin_menu' ] );

			// Register settings
			add_action( 'admin_init', [ $this, 'register_settings' ] );

			// Enqueue admin scripts
			add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );

			// Plugin action links
			add_filter( 'plugin_action_links_' . plugin_basename( WPCDT_FILE ), [ $this, 'action_links' ] );

			// AJAX handlers
			add_action( 'wp_ajax_wpcdt_add_slot', [ $this, 'ajax_add_slot' ] );
			add_action( 'wp_ajax_wpcdt_add_blocked_date', [ $this, 'ajax_add_blocked_date' ] );
			add_action( 'wp_ajax_wpcdt_add_lead_time_rule', [ $this, 'ajax_add_lead_time_rule' ] );
			add_action( 'wp_ajax_wpcdt_import_settings', [ $this, 'ajax_import_settings' ] );

			// Invalidate calendar cache when settings are updated
			add_action( 'update_option_wpcdt_settings', [ 'Wpcdt_Calendar', 'invalidate_cache' ] );
			add_action( 'update_option_wpcdt_blocked_dates', [ 'Wpcdt_Calendar', 'invalidate_cache' ] );
			add_action( 'update_option_wpcdt_lead_time_rules', [ 'Wpcdt_Calendar', 'invalidate_cache' ] );
		}

		/**
		 * Register admin menu page under WPClever parent.
		 */
		public function admin_menu() {
			add_submenu_page(
				'wpclever',
				esc_html__( 'WPC Slotvane - Delivery Date & Time Slots', 'slotvane-for-woocommerce' ),
				esc_html__( 'Delivery Date & Time', 'slotvane-for-woocommerce' ),
				'manage_options',
				'wpclever-wpcdt',
				[ $this, 'admin_menu_content' ]
			);
		}

		/**
		 * Register all settings groups.
		 */
		public function register_settings() {
			register_setting( 'wpcdt_settings', 'wpcdt_settings', [
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
			] );

			register_setting( 'wpcdt_slots', 'wpcdt_slots', [
				'sanitize_callback' => [ $this, 'sanitize_slots' ],
			] );

			register_setting( 'wpcdt_lead_time_rules', 'wpcdt_lead_time_rules', [
				'sanitize_callback' => [ $this, 'sanitize_lead_time_rules' ],
			] );

			register_setting( 'wpcdt_blocked_dates', 'wpcdt_blocked_dates', [
				'sanitize_callback' => [ Wpcdt_Helper::class, 'sanitize_blocked_dates' ],
			] );
		}

		/**
		 * Sanitize settings array.
		 * Uses a hidden _tab field to detect which tab is saving so that
		 * only that tab's fields overwrite the DB — other tabs' settings are preserved.
		 *
		 * @param array $input Raw input from POST.
		 *
		 * @return array
		 */
		public function sanitize_settings( $input ) {
			// Merge with existing settings so unsubmitted fields are NOT wiped
			$output = (array) get_option( 'wpcdt_settings', [] );

			if ( ! is_array( $input ) ) {
				return $output;
			}

			$tab        = isset( $input['_tab'] ) && is_scalar( $input['_tab'] ) ? sanitize_key( (string) $input['_tab'] ) : 'settings';
			$valid_days = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ];

			// ── Tab: Settings ────────────────────────────────────────
			if ( in_array( $tab, [ 'settings', 'all', 'notifications', 'reschedule' ], true ) ) {
				$output['enabled']           = ! empty( $input['enabled'] ) ? 'yes' : 'no';
				$output['date_required']     = ! empty( $input['date_required'] ) ? 'yes' : 'no';
				$output['slots_enabled']     = ! empty( $input['slots_enabled'] ) ? 'yes' : 'no';
				$output['slot_required']     = ! empty( $input['slot_required'] ) ? 'yes' : 'no';
				$output['min_lead_time']     = absint( $input['min_lead_time'] ?? 1 );
				$output['max_days_ahead']    = absint( $input['max_days_ahead'] ?? 30 );
				$output['max_orders_day']    = absint( $input['max_orders_day'] ?? 0 );
				$output['cutoff_time']       = sanitize_text_field( $input['cutoff_time'] ?? '' );
				// Checkboxes: empty array is valid (no working days selected)
				$output['working_days']      = isset( $input['working_days'] ) && is_array( $input['working_days'] )
					? array_values( array_intersect( array_map( 'sanitize_key', $input['working_days'] ), $valid_days ) )
					: [];
				$output['date_format']       = sanitize_text_field( $input['date_format'] ?? 'D, M j, Y' );
				$first_day                   = absint( $input['first_day_of_week'] ?? 1 );
				$output['first_day_of_week'] = in_array( $first_day, [ 0, 1 ], true ) ? $first_day : 1;
				$output['date_label']        = sanitize_text_field( $input['date_label'] ?? '' );
				$output['slot_label']        = sanitize_text_field( $input['slot_label'] ?? '' );
				$slot_style                  = isset( $input['slot_style'] ) && is_scalar( $input['slot_style'] ) ? (string) $input['slot_style'] : 'grid';
				$output['slot_style']        = in_array( $slot_style, [ 'grid', 'dropdown' ], true ) ? $slot_style : 'grid';

				$allowed_positions           = Wpcdt_Helper::get_allowed_checkout_positions();
				$submitted_position          = sanitize_text_field( $input['checkout_position'] ?? 'woocommerce_review_order_before_payment' );
				$output['checkout_position'] = in_array( $submitted_position, $allowed_positions, true )
					? $submitted_position
					: 'woocommerce_review_order_before_payment';

				$output['countdown_enabled'] = ! empty( $input['countdown_enabled'] ) ? 'yes' : 'no';
				$output['countdown_text']    = sanitize_text_field( $input['countdown_text'] ?? '' );

				// Notifications settings
				$output['reminder_enabled']   = ! empty( $input['reminder_enabled'] ) ? 'yes' : 'no';
				$output['reminder_days']      = absint( $input['reminder_days'] ?? 1 );
				$output['notify_date_change'] = ! empty( $input['notify_date_change'] ) ? 'yes' : 'no';

				// Reschedule settings
				$output['reschedule_enabled']         = ! empty( $input['reschedule_enabled'] ) ? 'yes' : 'no';
				$output['reschedule_max_times']       = absint( $input['reschedule_max_times'] ?? 2 );
				$output['reschedule_min_days_before'] = absint( $input['reschedule_min_days_before'] ?? 1 );
				$output['reschedule_notify_admin']    = ! empty( $input['reschedule_notify_admin'] ) ? 'yes' : 'no';
				$output['reschedule_allowed_statuses'] = isset( $input['reschedule_allowed_statuses'] ) && is_array( $input['reschedule_allowed_statuses'] )
					? array_map( 'sanitize_text_field', $input['reschedule_allowed_statuses'] )
					: [ 'processing', 'on-hold' ];
			}

			return $output;
		}

		/**
		 * Sanitize slots array.
		 *
		 * @param array $input Raw input.
		 *
		 * @return array
		 */
		public function sanitize_slots( $input ) {
			if ( ! is_array( $input ) ) {
				return [];
			}

			$output       = [];
			$valid_days   = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ];

			foreach ( $input as $slot ) {
				if ( ! is_array( $slot ) ) {
					continue;
				}

				$clean              = [];
				$clean['id']        = sanitize_key( $slot['id'] ?? Wpcdt_Helper::generate_key() );
				$clean['name']      = sanitize_text_field( $slot['name'] ?? '' );
				$clean['time_from'] = sanitize_text_field( $slot['time_from'] ?? '' );
				$clean['time_to']   = sanitize_text_field( $slot['time_to'] ?? '' );
				$clean['fee']       = max( 0, floatval( $slot['fee'] ?? 0 ) );
				$fee_type           = isset( $slot['fee_type'] ) && is_scalar( $slot['fee_type'] ) ? (string) $slot['fee_type'] : 'fixed';
				$clean['fee_type']  = in_array( $fee_type, [ 'fixed', 'percent' ], true ) ? $fee_type : 'fixed';
				$clean['capacity']  = '' !== ( $slot['capacity'] ?? '' ) ? absint( $slot['capacity'] ) : '';
				$clean['status']    = ( ( $slot['status'] ?? '' ) === 'active' ) ? 'active' : 'inactive';
				// Days: empty array = all days; non-empty = only those days
				$submitted_days     = isset( $slot['days'] ) && is_array( $slot['days'] ) ? $slot['days'] : [];
				$clean['days']      = array_values( array_intersect( array_map( 'sanitize_key', $submitted_days ), $valid_days ) );
				// Category and shipping restrictions are premium-only features; enforce empty in the Free edition
				$clean['restricted_categories'] = [];
				$clean['restricted_shipping']   = [];

				if ( ! empty( $clean['id'] ) ) {
					$output[] = $clean;
				}
			}

			return $output;
		}

		/**
		 * Enqueue admin scripts and styles.
		 *
		 * @param string $hook Current admin page hook.
		 */
		public function admin_enqueue_scripts( $hook ) {
			$screen         = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$screen_id      = $screen ? $screen->id : '';
			$is_plugin_page = strpos( $hook, 'wpclever-wpcdt' ) !== false;
			$is_order_page  = in_array( $screen_id, [ 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ], true );

			if ( ! $is_plugin_page && ! $is_order_page ) {
				return;
			}

			$style_deps  = [ 'woocommerce_admin_styles' ];
			$script_deps = [ 'jquery' ];

			if ( $is_plugin_page ) {
				// Shared date picker
				wp_enqueue_style( 'wpcdpk', WPCDT_URI . 'assets/libs/wpcdpk/css/datepicker.css', [], WPCDT_VERSION );
				wp_enqueue_script( 'wpcdpk', WPCDT_URI . 'assets/libs/wpcdpk/js/datepicker.js', [ 'jquery' ], WPCDT_VERSION, true );

				// hint.css tooltips
				wp_enqueue_style( 'hint-css', WPCDT_URI . 'assets/libs/hint/hint.min.css', [], '2.7.0' );

				$style_deps[]  = 'hint-css';
				$script_deps[] = 'jquery-ui-sortable';
				$script_deps[] = 'wc-enhanced-select';
				$script_deps[] = 'selectWoo';
			}

			// Admin styles
			wp_enqueue_style( 'wpcdt-backend', WPCDT_URI . 'assets/css/backend.css', $style_deps, WPCDT_VERSION );

			// Admin scripts
			wp_enqueue_script( 'wpcdt-backend', WPCDT_URI . 'assets/js/backend.js', $script_deps, WPCDT_VERSION, true );

			wp_localize_script( 'wpcdt-backend', 'wpcdt_backend_vars', [
				'nonce' => current_user_can( 'manage_options' ) ? wp_create_nonce( 'wpcdt-backend-security' ) : '',
			] );
		}

		/**
		 * Add settings link in plugin list.
		 *
		 * @param array $links Existing links.
		 *
		 * @return array
		 */
		public function action_links( $links ) {
			$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=wpclever-wpcdt' ) ) . '">' . esc_html__( 'Settings', 'slotvane-for-woocommerce' ) . '</a>';
			array_unshift( $links, $settings_link );

			return $links;
		}

		/**
		 * Render the full admin settings page.
		 */
		public function admin_menu_content() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
			self::$settings = Wpcdt_Helper::get_settings();
			?>
			<div class="wrap wpcdt-settings-wrap">

				<!-- ── Header ── -->
				<div class="wpcdt-settings-header">
					<div class="wpcdt-settings-header-inner">
						<div class="wpcdt-header-left">
							<div class="wpcdt-logo">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
								     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
									<line x1="16" y1="2" x2="16" y2="6"></line>
									<line x1="8" y1="2" x2="8" y2="6"></line>
									<line x1="3" y1="10" x2="21" y2="10"></line>
									<circle cx="8" cy="15" r="1" fill="currentColor"></circle>
									<circle cx="12" cy="15" r="1" fill="currentColor"></circle>
									<circle cx="16" cy="15" r="1" fill="currentColor"></circle>
								</svg>
							</div>
							<div>
								<h1>
									<?php echo esc_html__( 'WPC Slotvane - Delivery Date & Time Slots', 'slotvane-for-woocommerce' ) . ' ' . esc_html( WPCDT_VERSION ); ?>
								</h1>
								<p class="wpcdt-tagline">
									<?php esc_html_e( 'Let customers choose their delivery date and time slot at checkout.', 'slotvane-for-woocommerce' ); ?>
								</p>
							</div>
						</div>
					</div>
				</div>

				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['settings-updated'] ) && sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) ) {
					?>
					<div class="notice notice-success is-dismissible">
						<p><?php esc_html_e( 'Settings saved.', 'slotvane-for-woocommerce' ); ?></p>
					</div>
					<?php
				}
				?>

				<!-- ── Navigation tabs ── -->
				<div class="wpcdt-admin-nav">
					<div class="wpcdt-nav-container">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcdt&tab=settings' ) ); ?>"
						   class="wpcdt-nav-item <?php echo $active_tab === 'settings' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Settings', 'slotvane-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcdt&tab=lead_time' ) ); ?>"
						   class="wpcdt-nav-item <?php echo $active_tab === 'lead_time' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Per-Category Lead Time', 'slotvane-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcdt&tab=slots' ) ); ?>"
						   class="wpcdt-nav-item <?php echo $active_tab === 'slots' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Time Slots', 'slotvane-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcdt&tab=blocked' ) ); ?>"
						   class="wpcdt-nav-item <?php echo $active_tab === 'blocked' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Blocked Dates', 'slotvane-for-woocommerce' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcdt&tab=export' ) ); ?>"
						   class="wpcdt-nav-item <?php echo $active_tab === 'export' ? 'active' : ''; ?>">
							<?php esc_html_e( 'Import / Export', 'slotvane-for-woocommerce' ); ?>
						</a>
					</div>
				</div>

				<!-- ── Tab content ── -->
				<div class="wpcdt-tab-content">
					<?php
					if ( $active_tab === 'settings' ) {
						$this->tab_settings();
					} elseif ( $active_tab === 'lead_time' ) {
						$this->tab_lead_time_rules();
					} elseif ( $active_tab === 'slots' ) {
						$this->tab_slots();
					} elseif ( $active_tab === 'blocked' ) {
						$this->tab_blocked_dates();
					} elseif ( $active_tab === 'export' ) {
						$this->tab_export();
					}
					?>
				</div>
			</div><!-- .wpcdt-settings-wrap -->
			<?php
		}

		/* ──────────────────────────────────────────────────────────────
		 * TAB: General Settings
		 * ────────────────────────────────────────────────────────────── */
		protected function tab_settings() {
			$s = self::$settings;

			$enabled           = ( $s['enabled'] ?? 'yes' ) === 'yes';
			$date_required     = ( $s['date_required'] ?? 'yes' ) === 'yes';
			$slots_enabled     = ( $s['slots_enabled'] ?? 'yes' ) === 'yes';
			$slot_required     = ( $s['slot_required'] ?? 'no' ) === 'yes';
			$min_lead          = $s['min_lead_time'] ?? 1;
			$max_ahead         = $s['max_days_ahead'] ?? 30;
			$cutoff            = $s['cutoff_time'] ?? '';
			$max_orders_day    = absint( $s['max_orders_day'] ?? 0 );
			$working_days      = $s['working_days'] ?? [ 'mon', 'tue', 'wed', 'thu', 'fri' ];
			$date_format       = $s['date_format'] ?? 'D, M j, Y';
			$first_day         = $s['first_day_of_week'] ?? 1;
			$date_label        = $s['date_label'] ?? '';
			$slot_label        = $s['slot_label'] ?? '';
			$slot_style        = $s['slot_style'] ?? 'grid';
			$checkout_position = $s['checkout_position'] ?? 'woocommerce_review_order_before_payment';
			$countdown_enabled = ( $s['countdown_enabled'] ?? 'no' ) === 'yes';
			$countdown_text    = $s['countdown_text'] ?? '';

			$reminder_enabled           = ( $s['reminder_enabled'] ?? 'yes' ) === 'yes';
			$reminder_days              = $s['reminder_days'] ?? 1;
			$notify_date_change         = ( $s['notify_date_change'] ?? 'yes' ) === 'yes';

			$reschedule_enabled         = ( $s['reschedule_enabled'] ?? 'no' ) === 'yes';
			$reschedule_max_times       = $s['reschedule_max_times'] ?? 2;
			$reschedule_min_days_before = $s['reschedule_min_days_before'] ?? 1;
			$reschedule_notify_admin    = ( $s['reschedule_notify_admin'] ?? 'yes' ) === 'yes';
			$reschedule_allowed_statuses = $s['reschedule_allowed_statuses'] ?? [ 'processing', 'on-hold' ];
			$all_order_statuses         = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : [];

			$days_of_week = [
				'sun' => esc_html__( 'Sunday', 'slotvane-for-woocommerce' ),
				'mon' => esc_html__( 'Monday', 'slotvane-for-woocommerce' ),
				'tue' => esc_html__( 'Tuesday', 'slotvane-for-woocommerce' ),
				'wed' => esc_html__( 'Wednesday', 'slotvane-for-woocommerce' ),
				'thu' => esc_html__( 'Thursday', 'slotvane-for-woocommerce' ),
				'fri' => esc_html__( 'Friday', 'slotvane-for-woocommerce' ),
				'sat' => esc_html__( 'Saturday', 'slotvane-for-woocommerce' ),
			];
			?>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpcdt_settings' ); ?>
				<input type="hidden" name="wpcdt_settings[_tab]" value="settings">

				<!-- ── Card: Delivery Rules ── -->
				<div class="wpcdt-card">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Delivery Rules', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc"><?php esc_html_e( 'Configure general delivery constraints and working days.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<!-- Enable plugin -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Enable Delivery Date Picker', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Show the delivery date picker at checkout.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[enabled]" value="yes" <?php checked( $enabled ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
						</div>
					</div>

					<!-- Date required -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Delivery Date Required', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Customers must select a delivery date before placing an order.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[date_required]" value="yes" <?php checked( $date_required ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
						</div>
					</div>

					<!-- Enable time slots -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Enable Time Slots', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Show time slot selection after choosing a date.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[slots_enabled]" value="yes" <?php checked( $slots_enabled ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
						</div>
					</div>

					<!-- Time slot required (visible only when slots_enabled = yes) -->
					<div class="wpcdt-settings-row" id="wpcdt-slot-required-row"
					     style="<?php echo $slots_enabled ? '' : 'display:none'; ?>">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Time Slot Required', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Customers must select a time slot before placing an order. Only applies when Time Slots are enabled.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[slot_required]" value="yes"
								       id="wpcdt-slot-required-toggle"
								       <?php checked( $slot_required ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
						</div>
					</div>

					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Minimum Lead Time (days)', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<input type="number" name="wpcdt_settings[min_lead_time]" value="<?php echo esc_attr( $min_lead ); ?>" min="0" max="365" class="small-text">
							<p class="wpcdt-settings-desc">
								<?php esc_html_e( 'Default lead time applied to all products. 0 = same day, 1 = tomorrow.', 'slotvane-for-woocommerce' ); ?>
								<?php printf(
									'<a href="%s" class="wpcdt-lead-time-link">%s &rarr;</a>',
									esc_url( admin_url( 'admin.php?page=wpclever-wpcdt&tab=lead_time' ) ),
									esc_html__( 'Per-Category Lead Time', 'slotvane-for-woocommerce' )
								); ?>
							</p>
						</div>
					</div>

					<!-- Maximum days ahead -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Maximum Days Ahead', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Customers can book delivery at most this many days in advance.', 'slotvane-for-woocommerce' ); ?></p>
							<input type="number" name="wpcdt_settings[max_days_ahead]" value="<?php echo esc_attr( $max_ahead ); ?>" min="1" max="365" class="small-text">
						</div>
					</div>

					<!-- Cutoff time -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Daily Cutoff Time', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Orders placed after this time will have lead time calculated from the next day. Leave empty to disable.', 'slotvane-for-woocommerce' ); ?></p>
							<input type="time" name="wpcdt_settings[cutoff_time]" value="<?php echo esc_attr( $cutoff ); ?>" class="regular-text">
						</div>
					</div>

					<!-- Max orders per day -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Max Orders Per Day', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<input type="number" name="wpcdt_settings[max_orders_day]" value="<?php echo esc_attr( $max_orders_day ); ?>" min="0" class="small-text">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Maximum total delivery orders per calendar day. Dates that reach this limit will be blocked on the calendar. Set to 0 for unlimited.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<!-- Working days -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Working Days', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<div class="wpcdt-days-grid">
								<?php foreach ( $days_of_week as $dow_key => $dow_label ) : ?>
									<?php // Keys are non-numeric strings (sun/mon/...) — no int-cast issue ?>
									<label class="wpcdt-day-toggle <?php echo in_array( $dow_key, (array) $working_days, true ) ? 'active' : ''; ?>">
										<input type="checkbox"
										       name="wpcdt_settings[working_days][]"
										       value="<?php echo esc_attr( $dow_key ); ?>"
											<?php checked( in_array( $dow_key, (array) $working_days, true ) ); ?>>
										<?php echo esc_html( substr( $dow_label, 0, 3 ) ); ?>
									</label>
								<?php endforeach; ?>
							</div>
							<p class="wpcdt-settings-desc">
								<?php esc_html_e( 'Select days when delivery is available.', 'slotvane-for-woocommerce' ); ?>
								<?php printf(
									'<a href="%s" class="wpcdt-lead-time-link">%s &rarr;</a>',
									esc_url( admin_url( 'admin.php?page=wpclever-wpcdt&tab=blocked' ) ),
									esc_html__( 'Blocked Dates', 'slotvane-for-woocommerce' )
								); ?>
							</p>
						</div>
					</div>
				</div>

				<!-- ── Card: Display ── -->
				<div class="wpcdt-card" style="margin-top:24px">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Display Settings', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc"><?php esc_html_e( 'Customize labels, date format, and checkout position.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<!-- Checkout position -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Checkout Position', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<select name="wpcdt_settings[checkout_position]">
								<option value="woocommerce_review_order_before_payment" <?php selected( $checkout_position, 'woocommerce_review_order_before_payment' ); ?>>
									<?php esc_html_e( 'Before Payment Methods', 'slotvane-for-woocommerce' ); ?>
								</option>
								<option value="woocommerce_before_order_notes" <?php selected( $checkout_position, 'woocommerce_before_order_notes' ); ?>>
									<?php esc_html_e( 'Before Order Notes', 'slotvane-for-woocommerce' ); ?>
								</option>
								<option value="woocommerce_after_order_notes" <?php selected( $checkout_position, 'woocommerce_after_order_notes' ); ?>>
									<?php esc_html_e( 'After Order Notes', 'slotvane-for-woocommerce' ); ?>
								</option>
								<option value="woocommerce_checkout_before_customer_details" <?php selected( $checkout_position, 'woocommerce_checkout_before_customer_details' ); ?>>
									<?php esc_html_e( 'Before Customer Details', 'slotvane-for-woocommerce' ); ?>
								</option>
								<option value="none" <?php selected( $checkout_position, 'none' ); ?>>
									<?php esc_html_e( 'None (manual placement)', 'slotvane-for-woocommerce' ); ?>
								</option>
							</select>
							<p class="wpcdt-settings-desc">
								<?php esc_html_e( 'Choose where to place the date picker automatically at checkout. If set to None, use shortcode [wpcdt_picker] for manual placement.', 'slotvane-for-woocommerce' ); ?>
							</p>
						</div>
					</div>

					<!-- Date label -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Date Field Label', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<input type="text" name="wpcdt_settings[date_label]"
							       value="<?php echo esc_attr( $date_label ); ?>"
							       placeholder="<?php esc_attr_e( 'Delivery Date', 'slotvane-for-woocommerce' ); ?>"
							       class="regular-text">
						</div>
					</div>

					<!-- Slot label -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Time Slot Field Label', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<input type="text" name="wpcdt_settings[slot_label]"
							       value="<?php echo esc_attr( $slot_label ); ?>"
							       placeholder="<?php esc_attr_e( 'Delivery Time Slot', 'slotvane-for-woocommerce' ); ?>"
							       class="regular-text">
						</div>
					</div>

					<!-- Slot display style -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Time Slot Display Style', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<select name="wpcdt_settings[slot_style]">
								<option value="grid" <?php selected( $slot_style, 'grid' ); ?>>
									<?php esc_html_e( 'Grid (Buttons)', 'slotvane-for-woocommerce' ); ?>
								</option>
								<option value="dropdown" <?php selected( $slot_style, 'dropdown' ); ?>>
									<?php esc_html_e( 'Dropdown (Select)', 'slotvane-for-woocommerce' ); ?>
								</option>
							</select>
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Choose how time slots are presented to customers at checkout.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<!-- Date format -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Date Display Format', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'PHP date format string used when displaying dates.', 'slotvane-for-woocommerce' ); ?></p>
							<input type="text" name="wpcdt_settings[date_format]"
							       value="<?php echo esc_attr( $date_format ); ?>"
							       class="regular-text">
							<p class="description">
								<?php
								/* translators: %s: example date */
								printf( esc_html__( 'Preview: %s', 'slotvane-for-woocommerce' ), '<strong>' . esc_html( date_i18n( $date_format ) ) . '</strong>' );
								?>
							</p>
						</div>
					</div>

					<!-- First day of week -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'First Day of Week', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<select name="wpcdt_settings[first_day_of_week]">
								<option value="0" <?php selected( $first_day, 0 ); ?>><?php esc_html_e( 'Sunday', 'slotvane-for-woocommerce' ); ?></option>
								<option value="1" <?php selected( $first_day, 1 ); ?>><?php esc_html_e( 'Monday', 'slotvane-for-woocommerce' ); ?></option>
							</select>
						</div>
					</div>
				</div>

				<!-- ── Card: Countdown Timer ── -->
				<div class="wpcdt-card" style="margin-top:24px">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Countdown Timer', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc"><?php esc_html_e( 'Display "Order within X hours for delivery on [date]" message.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Enable Countdown', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[countdown_enabled]" value="yes" <?php checked( $countdown_enabled ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
						</div>
					</div>

					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Countdown Text', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Use [TIME] for remaining time and [DATE] for next available date.', 'slotvane-for-woocommerce' ); ?></p>
							<input type="text" name="wpcdt_settings[countdown_text]"
							       value="<?php echo esc_attr( $countdown_text ); ?>"
							       placeholder="<?php esc_attr_e( 'Order within [TIME] for delivery on [DATE]', 'slotvane-for-woocommerce' ); ?>"
							       class="large-text">
						</div>
					</div>
				</div>

				<!-- ── Card: Email Notifications ── -->
				<div class="wpcdt-card" style="margin-top:24px">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Email Notifications', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc"><?php esc_html_e( 'Configure automatic email notifications for delivery events.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Delivery Reminder Email', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Send a reminder email to the customer before delivery.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[reminder_enabled]" value="yes" <?php checked( $reminder_enabled ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email&section=wpcdt_delivery_reminder' ) ); ?>"
							   class="wpcdt-email-customize-link"
							   target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Customize email →', 'slotvane-for-woocommerce' ); ?>
							</a>
						</div>
					</div>

					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Send Reminder X Days Before', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<input type="number" name="wpcdt_settings[reminder_days]"
							       value="<?php echo esc_attr( $reminder_days ); ?>"
							       min="1" max="30" class="small-text">
							<?php esc_html_e( 'day(s) before delivery', 'slotvane-for-woocommerce' ); ?>
						</div>
					</div>

					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Notify Customer on Date Change', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Send email when admin changes the delivery date.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[notify_date_change]" value="yes" <?php checked( $notify_date_change ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email&section=wpcdt_date_changed' ) ); ?>"
							   class="wpcdt-email-customize-link"
							   target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Customize email →', 'slotvane-for-woocommerce' ); ?>
							</a>
						</div>
					</div>
				</div>

				<!-- ── Card: Customer Rescheduling ── -->
				<div class="wpcdt-card" style="margin-top:24px">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Customer Rescheduling', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc"><?php esc_html_e( 'Allow customers to change their delivery date from the My Account portal. Default: disabled.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<!-- Enable/Disable -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Enable Customer Rescheduling', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'When enabled, customers can reschedule their delivery date from My Account. Disabled by default.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[reschedule_enabled]" value="yes" <?php checked( $reschedule_enabled ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
							<span class="wpcdt-badge-off"><?php esc_html_e( 'Off by default', 'slotvane-for-woocommerce' ); ?></span>
						</div>
					</div>

					<!-- Max reschedule attempts -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Maximum Reschedule Attempts', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'How many times a customer can reschedule per order. Set to 0 for unlimited.', 'slotvane-for-woocommerce' ); ?></p>
							<input type="number" name="wpcdt_settings[reschedule_max_times]"
							       value="<?php echo esc_attr( $reschedule_max_times ); ?>"
							       min="0" max="99" class="small-text">
							<span class="description"><?php esc_html_e( '0 = unlimited', 'slotvane-for-woocommerce' ); ?></span>
						</div>
					</div>

					<!-- Minimum days before delivery -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Minimum Days Before Delivery', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Customer must reschedule at least X day(s) before the current scheduled delivery date.', 'slotvane-for-woocommerce' ); ?></p>
							<input type="number" name="wpcdt_settings[reschedule_min_days_before]"
							       value="<?php echo esc_attr( $reschedule_min_days_before ); ?>"
							       min="0" max="30" class="small-text">
							<?php esc_html_e( 'day(s) before delivery', 'slotvane-for-woocommerce' ); ?>
						</div>
					</div>

					<!-- Allowed order statuses -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Allowed Order Statuses', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Only orders with these statuses can be rescheduled.', 'slotvane-for-woocommerce' ); ?></p>
							<div class="wpcdt-checkbox-group">
								<?php foreach ( $all_order_statuses as $status_key => $status_label ) : ?>
									<?php $status_slug = str_replace( 'wc-', '', $status_key ); ?>
									<label class="wpcdt-checkbox-item">
										<input type="checkbox"
										       name="wpcdt_settings[reschedule_allowed_statuses][]"
										       value="<?php echo esc_attr( $status_slug ); ?>"
											<?php checked( in_array( $status_slug, (array) $reschedule_allowed_statuses, true ) ); ?>>
										<?php echo esc_html( $status_label ); ?>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					</div>

					<!-- Notify admin -->
					<div class="wpcdt-settings-row">
						<div class="wpcdt-settings-label">
							<strong><?php esc_html_e( 'Notify Admin on Customer Reschedule', 'slotvane-for-woocommerce' ); ?></strong>
						</div>
						<div class="wpcdt-settings-field">
							<p class="wpcdt-settings-desc"><?php esc_html_e( 'Send admin an email whenever a customer reschedules a delivery.', 'slotvane-for-woocommerce' ); ?></p>
							<label class="wpcdt-switch">
								<input type="checkbox" name="wpcdt_settings[reschedule_notify_admin]" value="yes" <?php checked( $reschedule_notify_admin ); ?>>
								<span class="wpcdt-slider"></span>
							</label>
						</div>
					</div>
				</div>

				<div class="wpcdt-submit-row">
					<?php submit_button( '', 'primary', 'submit', false ); ?>
				</div>
			</form>
			<?php
		}

		/* ──────────────────────────────────────────────────────────────
		 * TAB: Time Slots
		 * ────────────────────────────────────────────────────────────── */
		protected function tab_slots() {
			$slots = Wpcdt_Helper::get_slots();
			?>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpcdt_slots' ); ?>

				<div class="wpcdt-card">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Time Slots', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc"><?php esc_html_e( 'Define time slots customers can choose from. Drag to reorder.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<div class="wpcdt-slots-container" id="wpcdt-slots-list">
						<?php
						if ( ! empty( $slots ) ) {
							foreach ( $slots as $idx => $slot ) {
								$this->render_slot_row( $idx, $slot );
							}
						}
						?>
					</div>

					<div class="wpcdt-add-item" id="wpcdt-add-slot">
						<span>+</span> <?php esc_html_e( 'Add New Slot', 'slotvane-for-woocommerce' ); ?>
					</div>
				</div>

				<div class="wpcdt-submit-row">
					<?php submit_button( '', 'primary', 'submit', false ); ?>
				</div>
			</form>
			<?php
		}

		/**
		 * Render a single slot row (used by tab_slots and AJAX add_slot).
		 *
		 * @param int|string $idx  Slot array index.
		 * @param array      $slot Slot data.
		 */
		public function render_slot_row( $idx, $slot = [] ) {
			$slot      = array_merge( Wpcdt_Slots::get_base_slot(), $slot );
			$slot_days = isset( $slot['days'] ) && is_array( $slot['days'] ) ? $slot['days'] : [];
			$all_days  = [
				'sun' => __( 'Sun', 'slotvane-for-woocommerce' ),
				'mon' => __( 'Mon', 'slotvane-for-woocommerce' ),
				'tue' => __( 'Tue', 'slotvane-for-woocommerce' ),
				'wed' => __( 'Wed', 'slotvane-for-woocommerce' ),
				'thu' => __( 'Thu', 'slotvane-for-woocommerce' ),
				'fri' => __( 'Fri', 'slotvane-for-woocommerce' ),
				'sat' => __( 'Sat', 'slotvane-for-woocommerce' ),
			];
			?>
			<div class="wpcdt-slot-item" data-index="<?php echo esc_attr( $idx ); ?>">
				<div class="wpcdt-slot-header">
					<span class="wpcdt-slot-handle dashicons dashicons-menu"></span>
					<span class="wpcdt-slot-name-preview">
						<?php echo esc_html( $slot['name'] ?: esc_html__( 'New Slot', 'slotvane-for-woocommerce' ) ); ?>
					</span>
					<div class="wpcdt-slot-actions">
						<label class="wpcdt-switch wpcdt-switch-sm">
							<input type="checkbox"
							       name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][status]"
							       value="active"
							       <?php checked( ( $slot['status'] ?? 'active' ) === 'active' ); ?>>
							<span class="wpcdt-slider"></span>
						</label>
						<span class="wpcdt-slot-remove">&#x2715;</span>
					</div>
				</div>

				<div class="wpcdt-slot-body">
					<input type="hidden" name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][id]" value="<?php echo esc_attr( $slot['id'] ?: Wpcdt_Helper::generate_key() ); ?>">

					<div class="wpcdt-slot-grid">
						<div class="wpcdt-slot-field">
							<label><?php esc_html_e( 'Name', 'slotvane-for-woocommerce' ); ?></label>
							<input type="text"
							       name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][name]"
							       value="<?php echo esc_attr( $slot['name'] ); ?>"
							       placeholder="<?php esc_attr_e( 'e.g. Morning (9AM–12PM)', 'slotvane-for-woocommerce' ); ?>"
							       class="regular-text wpcdt-slot-name-input">
						</div>

						<div class="wpcdt-slot-field">
							<label><?php esc_html_e( 'From', 'slotvane-for-woocommerce' ); ?></label>
							<input type="time"
							       name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][time_from]"
							       value="<?php echo esc_attr( $slot['time_from'] ); ?>">
						</div>

						<div class="wpcdt-slot-field">
							<label><?php esc_html_e( 'To', 'slotvane-for-woocommerce' ); ?></label>
							<input type="time"
							       name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][time_to]"
							       value="<?php echo esc_attr( $slot['time_to'] ); ?>">
						</div>

						<div class="wpcdt-slot-field">
							<label><?php esc_html_e( 'Max Orders / Day', 'slotvane-for-woocommerce' ); ?></label>
							<input type="number"
							       name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][capacity]"
							       value="<?php echo esc_attr( $slot['capacity'] ); ?>"
							       min="0"
							       placeholder="<?php esc_attr_e( '0 = unlimited', 'slotvane-for-woocommerce' ); ?>">
						</div>

						<div class="wpcdt-slot-field">
							<label><?php esc_html_e( 'Surcharge', 'slotvane-for-woocommerce' ); ?></label>
							<div class="wpcdt-fee-row">
								<input type="number"
								       name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][fee]"
								       value="<?php echo esc_attr( $slot['fee'] ); ?>"
								       min="0"
								       step="0.01"
								       placeholder="0"
								       class="small-text">
								<select name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][fee_type]">
									<option value="fixed" <?php selected( $slot['fee_type'], 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'slotvane-for-woocommerce' ); ?></option>
									<option value="percent" <?php selected( $slot['fee_type'], 'percent' ); ?>><?php esc_html_e( '%', 'slotvane-for-woocommerce' ); ?></option>
								</select>
							</div>
						</div>
					</div>

					<!-- ── Available Days ── -->
					<div class="wpcdt-slot-days-row">
						<label class="wpcdt-slot-days-label">
							<?php esc_html_e( 'Available Days', 'slotvane-for-woocommerce' ); ?>
							<span class="wpcdt-slot-days-hint"><?php esc_html_e( '(leave all unchecked = every working day)', 'slotvane-for-woocommerce' ); ?></span>
						</label>
						<div class="wpcdt-slot-days-grid">
							<?php foreach ( $all_days as $day_key => $day_label ) : ?>
								<label class="wpcdt-slot-day-toggle <?php echo in_array( $day_key, $slot_days, true ) ? 'active' : ''; ?>">
									<input type="checkbox"
									       name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][days][]"
									       value="<?php echo esc_attr( $day_key ); ?>"
										<?php checked( in_array( $day_key, $slot_days, true ) ); ?>>
									<?php echo esc_html( $day_label ); ?>
								</label>
							<?php endforeach; ?>
						</div>
					</div>

					<!-- ── Restrict to Categories ── -->
					<?php
					$all_categories     = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ] );
					$restricted_cat_ids = array_map( 'absint', (array) ( $slot['restricted_categories'] ?? [] ) );
					?>
					<?php if ( ! is_wp_error( $all_categories ) && ! empty( $all_categories ) ) : ?>
					<div class="wpcdt-slot-days-row wpcdt-premium-locked">
						<label class="wpcdt-slot-days-label" for="wpcdt_slot_cats_<?php echo esc_attr( $idx ); ?>">
							<?php esc_html_e( 'Restrict to Categories', 'slotvane-for-woocommerce' ); ?>
							<span class="wpcdt-slot-days-hint"><?php esc_html_e( '(empty = available for all products)', 'slotvane-for-woocommerce' ); ?></span>
						</label>
						<select id="wpcdt_slot_cats_<?php echo esc_attr( $idx ); ?>"
						        name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][restricted_categories][]"
						        class="wpcdt-cats-select"
						        multiple="multiple"
						        disabled="disabled"
						        data-placeholder="<?php esc_attr_e( 'Select categories…', 'slotvane-for-woocommerce' ); ?>"
						        style="width:100%">
							<?php foreach ( $all_categories as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat->term_id ); ?>"
									<?php selected( in_array( $cat->term_id, $restricted_cat_ids, true ) ); ?>>
									<?php echo esc_html( $cat->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<span class="wpcdt-premium-note">
							<?php
							echo wp_kses(
								sprintf(
									/* translators: %s: link to the premium version */
									__( 'This feature is only available in the %s.', 'slotvane-for-woocommerce' ),
									'<a href="' . esc_url( 'https://wpclever.net/downloads/delivery-date-time-slots/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Premium version', 'slotvane-for-woocommerce' ) . '</a>'
								),
								[ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ]
							);
							?>
						</span>
					</div>
					<?php endif; ?>

					<!-- ── Restrict to Shipping (zones / methods) ── -->
					<?php
					$ship_zones          = Wpcdt_Helper::get_shipping_zones_with_methods();
					$restricted_shipping = array_map( 'strval', (array) ( $slot['restricted_shipping'] ?? [] ) );
					?>
					<?php if ( ! empty( $ship_zones ) ) : ?>
					<div class="wpcdt-slot-days-row wpcdt-premium-locked">
						<label class="wpcdt-slot-days-label" for="wpcdt_slot_shipping_<?php echo esc_attr( $idx ); ?>">
							<?php esc_html_e( 'Restrict to Shipping', 'slotvane-for-woocommerce' ); ?>
							<span class="wpcdt-slot-days-hint"><?php esc_html_e( '(pick a whole zone or specific methods; empty = available for all shipping options)', 'slotvane-for-woocommerce' ); ?></span>
						</label>
						<select id="wpcdt_slot_shipping_<?php echo esc_attr( $idx ); ?>"
						        name="wpcdt_slots[<?php echo esc_attr( $idx ); ?>][restricted_shipping][]"
						        class="wpcdt-ship-select"
						        multiple="multiple"
						        disabled="disabled"
						        data-placeholder="<?php esc_attr_e( 'Select shipping zones / methods…', 'slotvane-for-woocommerce' ); ?>">
							<?php foreach ( $ship_zones as $zone_id => $zone_info ) : ?>
								<?php if ( empty( $zone_info['methods'] ) ) : ?>
									<?php continue; ?>
								<?php endif; ?>
								<optgroup label="<?php echo esc_attr( $zone_info['name'] ); ?>">
									<option value="<?php echo esc_attr( 'zone:' . $zone_id ); ?>"
										<?php selected( in_array( 'zone:' . $zone_id, $restricted_shipping, true ) ); ?>>
										<?php
										/* translators: %s: shipping zone name */
										echo esc_html( sprintf( __( 'All methods in %s', 'slotvane-for-woocommerce' ), $zone_info['name'] ) );
										?>
									</option>
									<?php foreach ( $zone_info['methods'] as $instance_id => $method_title ) : ?>
										<option value="<?php echo esc_attr( 'method:' . $instance_id ); ?>"
											<?php selected( in_array( 'method:' . $instance_id, $restricted_shipping, true ) ); ?>>
											<?php echo esc_html( $method_title ); ?>
										</option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
						<span class="wpcdt-premium-note">
							<?php
							echo wp_kses(
								sprintf(
									/* translators: %s: link to the premium version */
									__( 'This feature is only available in the %s.', 'slotvane-for-woocommerce' ),
									'<a href="' . esc_url( 'https://wpclever.net/downloads/delivery-date-time-slots/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Premium version', 'slotvane-for-woocommerce' ) . '</a>'
								),
								[ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ]
							);
							?>
						</span>
					</div>
					<?php endif; ?>
				</div><!-- .wpcdt-slot-body -->
			</div><!-- .wpcdt-slot-item -->
			<?php
		}

		/* ──────────────────────────────────────────────────────────────
		 * TAB: Blocked Dates
		 * ────────────────────────────────────────────────────────────── */
		protected function tab_blocked_dates() {
			$blocked = Wpcdt_Helper::get_blocked_dates();
			?>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpcdt_blocked_dates' ); ?>

				<div class="wpcdt-card">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Blocked Dates', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc"><?php esc_html_e( 'Add holidays and other dates when delivery is unavailable.', 'slotvane-for-woocommerce' ); ?></p>
						</div>
					</div>

					<div class="wpcdt-blocked-list" id="wpcdt-blocked-list">
						<?php
						foreach ( $blocked as $idx => $entry ) {
							$this->render_blocked_date_row( $idx, $entry );
						}
						?>
					</div>

					<div class="wpcdt-add-item" id="wpcdt-add-blocked">
						<span>+</span> <?php esc_html_e( 'Add Blocked Date', 'slotvane-for-woocommerce' ); ?>
					</div>
				</div>

				<div class="wpcdt-submit-row">
					<?php submit_button( '', 'primary', 'submit', false ); ?>
				</div>
			</form>
			<?php
		}

		/**
		 * Render a single blocked date row.
		 *
		 * @param int   $idx   Row index.
		 * @param array $entry Blocked date data.
		 */
		public function render_blocked_date_row( $idx, $entry = [] ) {
			?>
			<div class="wpcdt-blocked-item">
				<input type="date"
				       name="wpcdt_blocked_dates[<?php echo esc_attr( $idx ); ?>][date]"
				       value="<?php echo esc_attr( $entry['date'] ?? '' ); ?>"
				       class="wpcdt-blocked-date-input">
				<input type="text"
				       name="wpcdt_blocked_dates[<?php echo esc_attr( $idx ); ?>][label]"
				       value="<?php echo esc_attr( $entry['label'] ?? '' ); ?>"
				       placeholder="<?php esc_attr_e( 'Label (optional, e.g. Holiday)', 'slotvane-for-woocommerce' ); ?>"
				       class="regular-text">
				<span class="wpcdt-blocked-remove">&#x2715;</span>
			</div>
			<?php
		}


		/* ──────────────────────────────────────────────────────────────
		 * TAB: Import / Export
		 * ────────────────────────────────────────────────────────────── */
		protected function tab_export() {
			$all_settings = [
				'settings'        => Wpcdt_Helper::get_settings(),
				'slots'           => Wpcdt_Helper::get_slots(),
				'blocked_dates'   => Wpcdt_Helper::get_blocked_dates(),
				'lead_time_rules' => (array) get_option( 'wpcdt_lead_time_rules', [] ),
			];
			?>
			<div class="wpcdt-card">
				<div class="wpcdt-card-header">
					<div>
						<h2 class="wpcdt-card-title"><?php esc_html_e( 'Import / Export', 'slotvane-for-woocommerce' ); ?></h2>
						<p class="wpcdt-card-desc"><?php esc_html_e( 'Backup or migrate all plugin settings (settings, slots, blocked dates).', 'slotvane-for-woocommerce' ); ?></p>
					</div>
				</div>

				<div class="wpcdt-settings-row">
					<div class="wpcdt-settings-label">
						<strong><?php esc_html_e( 'Export Settings', 'slotvane-for-woocommerce' ); ?></strong>
					</div>
					<div class="wpcdt-settings-field">
						<p class="wpcdt-settings-desc"><?php esc_html_e( 'Copy the JSON below and save it to back up your configuration.', 'slotvane-for-woocommerce' ); ?></p>
						<textarea class="wpcdt-export-area" rows="8" readonly><?php echo esc_textarea( wp_json_encode( $all_settings, JSON_PRETTY_PRINT ) ); ?></textarea>
						<button type="button" class="button" id="wpcdt-copy-export">
							<?php esc_html_e( 'Copy to Clipboard', 'slotvane-for-woocommerce' ); ?>
						</button>
					</div>
				</div>

				<div class="wpcdt-settings-row">
					<div class="wpcdt-settings-label">
						<strong><?php esc_html_e( 'Import Settings', 'slotvane-for-woocommerce' ); ?></strong>
					</div>
					<div class="wpcdt-settings-field">
						<p class="wpcdt-settings-desc"><?php esc_html_e( 'Paste a previously exported JSON to restore settings.', 'slotvane-for-woocommerce' ); ?></p>
						<textarea class="wpcdt-import-area" rows="8" placeholder="<?php esc_attr_e( 'Paste JSON here...', 'slotvane-for-woocommerce' ); ?>"></textarea>
						<button type="button" class="button button-primary" id="wpcdt-do-import"
						        data-nonce="<?php echo esc_attr( wp_create_nonce( 'wpcdt-backend-security' ) ); ?>">
							<?php esc_html_e( 'Import & Save', 'slotvane-for-woocommerce' ); ?>
						</button>
						<span class="wpcdt-import-status"></span>
					</div>
				</div>
			</div>
			<?php
		}

		/* ──────────────────────────────────────────────────────────────
		 * AJAX handlers
		 * ────────────────────────────────────────────────────────────── */

		/**
		 * AJAX: Return HTML for a new blank slot row.
		 */
		public function ajax_add_slot() {
			check_ajax_referer( 'wpcdt-backend-security', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}

			$idx = absint( $_POST['idx'] ?? 0 );
			ob_start();
			$this->render_slot_row( $idx );
			$html = ob_get_clean();

			wp_send_json_success( [ 'html' => $html ] );
		}

		/**
		 * AJAX: Return HTML for a new blocked date row.
		 */
		public function ajax_add_blocked_date() {
			check_ajax_referer( 'wpcdt-backend-security', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}

			$idx = absint( $_POST['idx'] ?? 0 );
			ob_start();
			$this->render_blocked_date_row( $idx );
			$html = ob_get_clean();

			wp_send_json_success( [ 'html' => $html ] );
		}

		/**
		 * AJAX: Import all settings from JSON.
		 */
		public function ajax_import_settings() {
			check_ajax_referer( 'wpcdt-backend-security', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'slotvane-for-woocommerce' ) ] );
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload is decoded and sanitized per option group below.
			$raw  = isset( $_POST['json'] ) ? wp_unslash( $_POST['json'] ) : '';
			$data = json_decode( $raw, true );

			if ( ! is_array( $data ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Invalid JSON.', 'slotvane-for-woocommerce' ) ] );
			}

			if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
				update_option( 'wpcdt_settings', $this->sanitize_settings( $data['settings'] ) );
			}

			if ( isset( $data['slots'] ) && is_array( $data['slots'] ) ) {
				update_option( 'wpcdt_slots', $this->sanitize_slots( $data['slots'] ) );
			}

			if ( isset( $data['blocked_dates'] ) && is_array( $data['blocked_dates'] ) ) {
				update_option( 'wpcdt_blocked_dates', Wpcdt_Helper::sanitize_blocked_dates( $data['blocked_dates'] ) );
			}

			if ( isset( $data['lead_time_rules'] ) && is_array( $data['lead_time_rules'] ) ) {
				update_option( 'wpcdt_lead_time_rules', $this->sanitize_lead_time_rules( $data['lead_time_rules'] ) );
			}

			Wpcdt_Calendar::invalidate_cache();

			wp_send_json_success( [ 'message' => esc_html__( 'Settings imported successfully.', 'slotvane-for-woocommerce' ) ] );
		}

		/* ──────────────────────────────────────────────────────────────
		 * TAB: Per-Category Lead Time
		 * ────────────────────────────────────────────────────────────── */
		protected function tab_lead_time_rules() {
			$rules = (array) get_option( 'wpcdt_lead_time_rules', [] );
			?>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpcdt_lead_time_rules' ); ?>

				<div class="wpcdt-card">
					<div class="wpcdt-card-header">
						<div>
							<h2 class="wpcdt-card-title"><?php esc_html_e( 'Per-Category Lead Time', 'slotvane-for-woocommerce' ); ?></h2>
							<p class="wpcdt-card-desc">
								<?php esc_html_e( 'Set a different minimum lead time for specific product categories. When a customer\'s cart contains products from a matching category, the highest applicable lead time is used. If no rule matches, the default lead time from Settings is used.', 'slotvane-for-woocommerce' ); ?>
							</p>
						</div>
					</div>

					<div class="wpcdt-lead-time-rules-list" id="wpcdt-lead-time-rules-list">
						<?php
						foreach ( $rules as $idx => $rule ) {
							$this->render_lead_time_rule_row( $idx, $rule );
						}
						?>
					</div>

					<div class="wpcdt-add-item" id="wpcdt-add-lead-time-rule">
						<span>+</span> <?php esc_html_e( 'Add Rule', 'slotvane-for-woocommerce' ); ?>
					</div>
				</div>

				<div class="wpcdt-submit-row">
					<?php submit_button( '', 'primary', 'submit', false ); ?>
				</div>
			</form>
			<?php
		}

		/**
		 * Render a single lead-time rule row.
		 *
		 * @param int   $idx  Row index.
		 * @param array $rule Rule data.
		 */
		public function render_lead_time_rule_row( $idx, $rule = [] ) {
			$lead_time      = absint( $rule['lead_time'] ?? 0 );
			$rule_cats      = array_map( 'absint', (array) ( $rule['categories'] ?? [] ) );
			$all_categories = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ] );
			?>
			<div class="wpcdt-lead-time-rule-item" data-index="<?php echo esc_attr( $idx ); ?>">
				<div class="wpcdt-lead-time-rule-grid">
					<div class="wpcdt-lead-time-rule-field">
						<label><?php esc_html_e( 'Lead Time (days)', 'slotvane-for-woocommerce' ); ?></label>
						<input type="number"
						       name="wpcdt_lead_time_rules[<?php echo esc_attr( $idx ); ?>][lead_time]"
						       value="<?php echo esc_attr( $lead_time ); ?>"
						       min="0"
						       max="365"
						       class="small-text">
					</div>

					<div class="wpcdt-lead-time-rule-field wpcdt-lead-time-rule-cats">
						<label><?php esc_html_e( 'Apply to Categories', 'slotvane-for-woocommerce' ); ?></label>
						<?php if ( ! is_wp_error( $all_categories ) && ! empty( $all_categories ) ) : ?>
						<select name="wpcdt_lead_time_rules[<?php echo esc_attr( $idx ); ?>][categories][]"
						        class="wpcdt-cats-select"
						        multiple="multiple"
						        data-placeholder="<?php esc_attr_e( 'Select categories…', 'slotvane-for-woocommerce' ); ?>"
						        style="width:100%">
							<?php foreach ( $all_categories as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat->term_id ); ?>"
									<?php selected( in_array( $cat->term_id, $rule_cats, true ) ); ?>>
									<?php echo esc_html( $cat->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php endif; ?>
					</div>

					<div class="wpcdt-lead-time-rule-remove-wrap">
						<span class="wpcdt-lead-time-rule-remove" title="<?php esc_attr_e( 'Remove', 'slotvane-for-woocommerce' ); ?>">&#x2715;</span>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Sanitize per-category lead time rules.
		 *
		 * @param array $input Raw POST input.
		 *
		 * @return array
		 */
		public function sanitize_lead_time_rules( $input ) {
			if ( ! is_array( $input ) ) {
				return [];
			}

			$output = [];

			foreach ( $input as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}

				$lead_time  = absint( $rule['lead_time'] ?? 0 );
				$categories = isset( $rule['categories'] ) && is_array( $rule['categories'] )
					? array_values( array_filter( array_map( 'absint', $rule['categories'] ) ) )
					: [];

				// A rule with no categories configured is useless — skip it
				if ( empty( $categories ) ) {
					continue;
				}

				$output[] = [
					'lead_time'  => $lead_time,
					'categories' => $categories,
				];
			}

			return $output;
		}

		/**
		 * AJAX: Return HTML for a new lead time rule row.
		 */
		public function ajax_add_lead_time_rule() {
			check_ajax_referer( 'wpcdt-backend-security', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( -1 );
			}

			$idx = absint( $_POST['idx'] ?? 0 );
			ob_start();
			$this->render_lead_time_rule_row( $idx );
			$html = ob_get_clean();

			wp_send_json_success( [ 'html' => $html ] );
		}
	}

	/**
	 * Shortcut function for Wpcdt_Admin singleton.
	 *
	 * @return Wpcdt_Admin
	 */
	function Wpcdt_Admin() {
		return Wpcdt_Admin::instance();
	}
}
