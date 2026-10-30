<?php
/**
 * Delivery Reminder Email.
 *
 * Extends WC_Email so it appears in WooCommerce >> Emails
 * and allows merchants to customize subject, heading, and type.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPCDT_Email_Reminder' ) ) {
	class WPCDT_Email_Reminder extends WC_Email {

		/**
		 * WooCommerce order object.
		 *
		 * @var WC_Order|null
		 */
		protected $order = null;

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'wpcdt_delivery_reminder';
			$this->customer_email = true;
			$this->title          = __( 'WPC Delivery Date & Time Slots: Delivery Reminder', 'slotvane-for-woocommerce' );
			$this->description    = __( 'Sent to customers before their scheduled delivery date as a reminder.', 'slotvane-for-woocommerce' );
			$this->template_html  = 'emails/wpcdt-delivery-reminder.php';
			$this->template_plain = 'emails/plain/wpcdt-delivery-reminder.php';
			$this->placeholders   = [
				'{order_number}'   => '',
				'{delivery_date}'  => '',
				'{delivery_slot}'  => '',
				'{store_name}'     => get_bloginfo( 'name' ),
			];

			// Call parent constructor.
			parent::__construct();

			// Point to our own templates directory.
			$this->template_base = WPCDT_DIR . 'templates/';
		}

		/**
		 * Trigger — call this to send the reminder.
		 *
		 * @param int $order_id WooCommerce order ID.
		 */
		public function trigger( $order_id ) {
			$this->setup_locale();

			$this->order = wc_get_order( $order_id );

			if ( ! $this->order instanceof WC_Order ) {
				$this->restore_locale();

				return;
			}

			$delivery_date = $this->order->get_meta( Wpcdt_Order::META_DATE );
			$slot_id       = $this->order->get_meta( Wpcdt_Order::META_SLOT );
			$slot          = $slot_id ? Wpcdt_Slots::get_slot( $slot_id ) : null;

			$this->placeholders['{order_number}']  = $this->order->get_order_number();
			$this->placeholders['{delivery_date}']  = $delivery_date ? Wpcdt_Helper::format_date( $delivery_date ) : '';
			$this->placeholders['{delivery_slot}']  = $slot ? ( $slot['name'] ?? '' ) : '';
			$this->recipient                         = $this->order->get_billing_email();

			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send(
					$this->get_recipient(),
					$this->get_subject(),
					$this->get_content(),
					$this->get_headers(),
					$this->get_attachments()
				);
			}

			$this->restore_locale();
		}

		/**
		 * Populate dummy data for WooCommerce email preview.
		 */
		private function set_dummy_data() {
			$orders = wc_get_orders( [ 'limit' => 1, 'status' => [ 'processing', 'completed' ] ] );

			if ( ! empty( $orders ) ) {
				$this->order = $orders[0];
			}

			$this->placeholders['{order_number}']  = $this->order ? $this->order->get_order_number() : '1234';
			$this->placeholders['{delivery_date}']  = date_i18n( get_option( 'date_format' ), strtotime( '+1 day' ) );
			$this->placeholders['{delivery_slot}']  = 'Morning (8AM - 12PM)';
		}

		/**
		 * Get HTML email content.
		 */
		public function get_content_html() {
			if ( ! $this->order instanceof WC_Order ) {
				$this->set_dummy_data();
			}

			return wc_get_template_html(
				$this->template_html,
				[
					'order'           => $this->order,
					'delivery_date'   => $this->placeholders['{delivery_date}'],
					'delivery_slot'   => $this->placeholders['{delivery_slot}'],
					'email_heading'   => $this->get_heading(),
					'sent_to_admin'   => false,
					'plain_text'      => false,
					'email'           => $this,
				],
				'',
				$this->template_base
			);
		}

		/**
		 * Get plain-text email content.
		 */
		public function get_content_plain() {
			if ( ! $this->order instanceof WC_Order ) {
				$this->set_dummy_data();
			}

			return wc_get_template_html(
				$this->template_plain,
				[
					'order'           => $this->order,
					'delivery_date'   => $this->placeholders['{delivery_date}'],
					'delivery_slot'   => $this->placeholders['{delivery_slot}'],
					'email_heading'   => $this->get_heading(),
					'sent_to_admin'   => false,
					'plain_text'      => true,
					'email'           => $this,
				],
				'',
				$this->template_base
			);
		}

		/**
		 * Default email subject.
		 */
		public function get_default_subject() {
			return __( 'Reminder: Your delivery from {store_name} is coming up — Order #{order_number}', 'slotvane-for-woocommerce' );
		}

		/**
		 * Default email heading.
		 */
		public function get_default_heading() {
			return __( 'Your Delivery is Scheduled for {delivery_date}', 'slotvane-for-woocommerce' );
		}

		/**
		 * Initialize settings form fields (shown in WooCommerce >> Emails).
		 */
		public function init_form_fields() {
			$this->form_fields = [
				'enabled'    => [
					'title'   => __( 'Enable/Disable', 'slotvane-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable this email notification', 'slotvane-for-woocommerce' ),
					'default' => 'yes',
				],
				'subject'    => [
					'title'       => __( 'Subject', 'slotvane-for-woocommerce' ),
					'type'        => 'text',
					'desc_tip'    => true,
					// translators: %s: default email subject or heading, depending on the field.
					'description' => sprintf( __( 'Leave blank to use the default: %s.', 'slotvane-for-woocommerce' ), $this->get_default_subject() ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
				],
				'heading'    => [
					'title'       => __( 'Email heading', 'slotvane-for-woocommerce' ),
					'type'        => 'text',
					'desc_tip'    => true,
					// translators: %s: default email subject or heading, depending on the field.
					'description' => sprintf( __( 'Leave blank to use the default: %s.', 'slotvane-for-woocommerce' ), $this->get_default_heading() ),
					'placeholder' => $this->get_default_heading(),
					'default'     => '',
				],
				'email_type' => [
					'title'       => __( 'Email type', 'slotvane-for-woocommerce' ),
					'type'        => 'select',
					'description' => __( 'Choose which format of email to send.', 'slotvane-for-woocommerce' ),
					'default'     => 'html',
					'class'       => 'email_type wc-enhanced-select',
					'options'     => $this->get_email_type_options(),
					'desc_tip'    => true,
				],
			];
		}
	}
}
