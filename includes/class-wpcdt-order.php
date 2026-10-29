<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcdt_Order' ) ) {
	class Wpcdt_Order {
		protected static $instance = null;

		/** Order meta key for chosen delivery date. */
		const META_DATE = '_wpcdt_delivery_date';

		/** Order meta key for chosen delivery slot ID. */
		const META_SLOT = '_wpcdt_delivery_slot';

		/** Order meta key for change log. */
		const META_LOG = '_wpcdt_delivery_log';

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		protected function __construct() {
			// Persist delivery date/slot when order is created
			add_action( 'woocommerce_checkout_create_order', [ $this, 'save_to_order' ], 10, 2 );

			// Increment capacity after order is placed
			add_action( 'woocommerce_checkout_order_created', [ $this, 'increment_capacity' ], 10, 1 );

			// Decrement capacity when order is cancelled/refunded
			add_action( 'woocommerce_order_status_cancelled', [ $this, 'decrement_capacity' ], 10, 1 );
			add_action( 'woocommerce_order_status_refunded', [ $this, 'decrement_capacity' ], 10, 1 );

			// Admin: add delivery date column to orders list
			add_filter( 'manage_woocommerce_page_wc-orders_columns', [ $this, 'add_orders_column' ] );
			add_filter( 'manage_edit-shop_order_columns', [ $this, 'add_orders_column' ] );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', [ $this, 'orders_column_content' ], 10, 2 );
			add_action( 'manage_shop_order_posts_custom_column', [ $this, 'orders_column_content' ], 10, 2 );

			// Admin: meta box on order detail page
			add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );

			// Admin: AJAX save delivery date from order detail
			add_action( 'wp_ajax_wpcdt_save_order_delivery', [ $this, 'ajax_save_order_delivery' ] );

			// Add slot fee to cart
			add_action( 'woocommerce_cart_calculate_fees', [ $this, 'add_slot_fee' ] );

			// Display on order confirmation / My Account
			add_action( 'woocommerce_order_details_after_order_table_items', [ $this, 'show_on_order_page' ] );
		}

		/**
		 * Save delivery date & slot from session to order meta.
		 *
		 * @param \WC_Order $order  WooCommerce order.
		 * @param array     $data   Checkout POST data.
		 */
		public function save_to_order( $order, $data ) {
			$date    = WC()->session ? WC()->session->get( 'wpcdt_delivery_date' ) : '';
			$slot_id = WC()->session ? WC()->session->get( 'wpcdt_delivery_slot' ) : '';

			if ( $date ) {
				$order->update_meta_data( self::META_DATE, sanitize_text_field( $date ) );
			}

			if ( $slot_id ) {
				$order->update_meta_data( self::META_SLOT, sanitize_text_field( $slot_id ) );
			}

			// Initial log entry
			if ( $date ) {
				$log   = [];
				$log[] = [
					'date'    => $date,
					'slot_id' => $slot_id,
					'by'      => 'customer',
					'at'      => current_time( 'mysql' ),
				];
				$order->update_meta_data( self::META_LOG, $log );
			}
		}

		/**
		 * Increment slot capacity counter after order is created.
		 *
		 * @param \WC_Order $order WooCommerce order.
		 */
		public function increment_capacity( $order ) {
			$date    = $order->get_meta( self::META_DATE );
			$slot_id = $order->get_meta( self::META_SLOT );

			if ( $date && $slot_id ) {
				Wpcdt_Capacity::increment( $date, $slot_id );
				// Release the transient lock — the committed order now counts instead
				Wpcdt_Capacity::release_slot_lock( $date, $slot_id );
			}
		}

		/**
		 * Decrement slot capacity counter when order is cancelled/refunded.
		 *
		 * @param int $order_id WooCommerce order ID.
		 */
		public function decrement_capacity( $order_id ) {
			$order   = wc_get_order( $order_id );
			$date    = $order ? $order->get_meta( self::META_DATE ) : '';
			$slot_id = $order ? $order->get_meta( self::META_SLOT ) : '';

			if ( $date && $slot_id ) {
				Wpcdt_Capacity::decrement( $date, $slot_id );
			}
		}

		/**
		 * Add "Delivery Date" column to WooCommerce orders list.
		 *
		 * @param array $columns Existing columns.
		 *
		 * @return array
		 */
		public function add_orders_column( $columns ) {
			$new = [];

			foreach ( $columns as $key => $value ) {
				$new[ $key ] = $value;

				if ( $key === 'order_date' ) {
					$new['wpcdt_delivery_date'] = esc_html__( 'Delivery Date', 'slotvane-for-woocommerce' );
				}
			}

			return $new;
		}

		/**
		 * Render content for the delivery date column.
		 *
		 * @param string             $column   Column key.
		 * @param \WC_Order|int $order_or_id  Order object or ID.
		 */
		public function orders_column_content( $column, $order_or_id ) {
			if ( $column !== 'wpcdt_delivery_date' ) {
				return;
			}

			$order   = is_numeric( $order_or_id ) ? wc_get_order( $order_or_id ) : $order_or_id;
			$date    = $order ? $order->get_meta( self::META_DATE ) : '';
			$slot_id = $order ? $order->get_meta( self::META_SLOT ) : '';

			if ( $date ) {
				echo '<div class="wpcdt-col-date">' . esc_html( Wpcdt_Helper::format_date( $date ) ) . '</div>';
				if ( $slot_id ) {
					$slot      = Wpcdt_Slots::get_slot( $slot_id );
					$slot_name = $slot['name'] ?? $slot_id;
					$time_from = $slot['time_from'] ?? '';
					$time_to   = $slot['time_to'] ?? '';
					$time_str  = ( $time_from && $time_to ) ? ' (' . $time_from . ' - ' . $time_to . ')' : '';
					echo '<div class="wpcdt-col-slot">' . esc_html( $slot_name . $time_str ) . '</div>';
				}
			} else {
				echo '<span style="color:#ccc">—</span>';
			}
		}

		/**
		 * Add delivery date meta box to order detail page.
		 */
		public function add_meta_box() {
			// Support both legacy CPT and HPOS
			$screens = [ 'shop_order', 'woocommerce_page_wc-orders' ];

			foreach ( $screens as $screen ) {
				add_meta_box(
					'wpcdt_delivery_date',
					esc_html__( 'Delivery Date & Time', 'slotvane-for-woocommerce' ),
					[ $this, 'meta_box_content' ],
					$screen,
					'side',
					'default'
				);
			}
		}

		/**
		 * Render the delivery date meta box content.
		 *
		 * @param \WP_Post|\WC_Order $post_or_order Post or order object.
		 */
		public function meta_box_content( $post_or_order ) {
			$order   = is_a( $post_or_order, 'WC_Order' ) ? $post_or_order : wc_get_order( $post_or_order->ID );
			$date    = $order ? $order->get_meta( self::META_DATE ) : '';
			$slot_id = $order ? $order->get_meta( self::META_SLOT ) : '';
			$slots   = Wpcdt_Slots::get_slots( true );
			$log     = $order ? (array) $order->get_meta( self::META_LOG ) : [];
			?>
			<div class="wpcdt-order-meta-box">
				<p>
					<label for="wpcdt_delivery_date_field">
						<strong><?php esc_html_e( 'Delivery Date', 'slotvane-for-woocommerce' ); ?></strong>
					</label>
					<input type="date"
					       id="wpcdt_delivery_date_field"
					       name="wpcdt_delivery_date"
					       value="<?php echo esc_attr( $date ); ?>"
					       class="wpcdt-date-input">
				</p>

				<?php if ( ! empty( $slots ) ) : ?>
					<p>
						<label for="wpcdt_delivery_slot_field">
							<strong><?php esc_html_e( 'Time Slot', 'slotvane-for-woocommerce' ); ?></strong>
						</label>
						<select id="wpcdt_delivery_slot_field" name="wpcdt_delivery_slot" class="wpcdt-slot-select">
							<option value=""><?php esc_html_e( '— No slot —', 'slotvane-for-woocommerce' ); ?></option>
							<?php foreach ( $slots as $slot ) : ?>
								<option value="<?php echo esc_attr( $slot['id'] ?? '' ); ?>"
									<?php selected( $slot_id, $slot['id'] ?? '' ); ?>>
									<?php echo esc_html( $slot['name'] ?? '' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endif; ?>

				<p>
					<button type="button"
					        class="button wpcdt-save-order-delivery"
					        data-order-id="<?php echo esc_attr( $order ? $order->get_id() : 0 ); ?>"
					        data-nonce="<?php echo esc_attr( wp_create_nonce( 'wpcdt-order-delivery' ) ); ?>">
						<?php esc_html_e( 'Save', 'slotvane-for-woocommerce' ); ?>
					</button>
				</p>

				<?php if ( ! empty( $log ) ) : ?>
					<hr>
					<p><strong><?php esc_html_e( 'Change Log', 'slotvane-for-woocommerce' ); ?></strong></p>
					<ul class="wpcdt-change-log">
						<?php foreach ( array_reverse( $log ) as $entry ) : ?>
							<li>
								<small>
									<?php echo esc_html( Wpcdt_Helper::format_date( $entry['date'] ?? '' ) ); ?>
									<?php if ( ! empty( $entry['slot_id'] ) ) : ?>
										— <?php echo esc_html( Wpcdt_Helper::get_slot_label( $entry['slot_id'] ) ); ?>
									<?php endif; ?>
									<br><?php echo esc_html( $entry['by'] ?? '' ); ?>
									· <?php echo esc_html( $entry['at'] ?? '' ); ?>
								</small>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * AJAX handler to save delivery date/slot from the order meta box.
		 */
		public function ajax_save_order_delivery() {
			check_ajax_referer( 'wpcdt-order-delivery', 'nonce' );

			if ( ! current_user_can( 'edit_shop_orders' ) ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'slotvane-for-woocommerce' ) ] );
			}

			$order_id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
			$new_date    = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
			$new_slot_id = isset( $_POST['slot_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slot_id'] ) ) : '';

			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				wp_send_json_error( [ 'message' => esc_html__( 'Order not found.', 'slotvane-for-woocommerce' ) ] );
			}

			$old_date = $order->get_meta( self::META_DATE );
			$old_slot = $order->get_meta( self::META_SLOT );

			// Decrement old capacity before updating
			if ( $old_date && $old_slot && ( $old_date !== $new_date || $old_slot !== $new_slot_id ) ) {
				Wpcdt_Capacity::decrement( $old_date, $old_slot );
			}

			// Save new values
			$order->update_meta_data( self::META_DATE, $new_date );
			$order->update_meta_data( self::META_SLOT, $new_slot_id );

			// Append to change log
			$log   = (array) $order->get_meta( self::META_LOG );
			$log[] = [
				'date'    => $new_date,
				'slot_id' => $new_slot_id,
				'by'      => 'admin',
				'at'      => current_time( 'mysql' ),
			];
			$order->update_meta_data( self::META_LOG, $log );
			$order->save();

			// Increment new capacity
			if ( $new_date && $new_slot_id ) {
				Wpcdt_Capacity::increment( $new_date, $new_slot_id );
			}

			// Optionally fire action to send notification email
			do_action( 'wpcdt_delivery_date_changed', $order->get_id(), $old_date, $new_date );

			wp_send_json_success( [
				'message'      => esc_html__( 'Saved successfully.', 'slotvane-for-woocommerce' ),
				'display_date' => $new_date ? Wpcdt_Helper::format_date( $new_date ) : '',
				'display_slot' => $new_slot_id ? Wpcdt_Helper::get_slot_label( $new_slot_id ) : '',
			] );
		}

		/**
		 * Add slot surcharge fee to cart.
		 *
		 * @param \WC_Cart $cart WooCommerce cart.
		 */
		public function add_slot_fee( $cart ) {
			if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
				return;
			}

			$slot_id = WC()->session ? WC()->session->get( 'wpcdt_delivery_slot' ) : '';

			if ( ! $slot_id ) {
				return;
			}

			// The selected slot may be restricted to specific shipping zones / methods.
			// If the customer switched to a shipping option it does not allow, discard the selection.
			if ( ! Wpcdt_Slots::is_slot_allowed_for_cart( $slot_id ) ) {
				$date = WC()->session->get( 'wpcdt_delivery_date' );

				if ( $date ) {
					Wpcdt_Capacity::release_slot_lock( $date, $slot_id );
				}

				WC()->session->set( 'wpcdt_delivery_slot', '' );

				return;
			}

			$fee = Wpcdt_Slots::calculate_slot_fee( $slot_id, $cart->get_subtotal() );

			if ( $fee > 0 ) {
				$slot_name = Wpcdt_Helper::get_slot_label( $slot_id );
				/* translators: %s: slot name */
				$fee_label = sprintf( esc_html__( 'Delivery Slot: %s', 'slotvane-for-woocommerce' ), $slot_name );
				$cart->add_fee( $fee_label, $fee, true );
			}
		}

		/**
		 * Show delivery date info on order confirmation page and My Account.
		 *
		 * @param \WC_Order $order WooCommerce order.
		 */
		public function show_on_order_page( $order ) {
			$date    = $order->get_meta( self::META_DATE );
			$slot_id = $order->get_meta( self::META_SLOT );

			if ( ! $date ) {
				return;
			}

			echo '<tr><td colspan="2"><strong>' . esc_html__( 'Delivery Information', 'slotvane-for-woocommerce' ) . '</strong></td></tr>';
			echo '<tr>';
			echo '<td>' . esc_html__( 'Delivery Date', 'slotvane-for-woocommerce' ) . '</td>';
			echo '<td>' . esc_html( Wpcdt_Helper::format_date( $date ) ) . '</td>';
			echo '</tr>';

			if ( $slot_id ) {
				echo '<tr>';
				echo '<td>' . esc_html__( 'Time Slot', 'slotvane-for-woocommerce' ) . '</td>';
				echo '<td>' . esc_html( Wpcdt_Helper::get_slot_label( $slot_id ) ) . '</td>';
				echo '</tr>';
			}
		}

		/**
		 * Static getter for order delivery date.
		 *
		 * @param int $order_id WooCommerce order ID.
		 *
		 * @return string
		 */
		public static function get_date( $order_id ) {
			$order = wc_get_order( $order_id );

			return $order ? (string) $order->get_meta( self::META_DATE ) : '';
		}

		/**
		 * Static getter for order delivery slot.
		 *
		 * @param int $order_id WooCommerce order ID.
		 *
		 * @return string
		 */
		public static function get_slot( $order_id ) {
			$order = wc_get_order( $order_id );

			return $order ? (string) $order->get_meta( self::META_SLOT ) : '';
		}
	}

	/**
	 * Shortcut function for Wpcdt_Order singleton.
	 *
	 * @return Wpcdt_Order
	 */
	function Wpcdt_Order() {
		return Wpcdt_Order::instance();
	}
}
