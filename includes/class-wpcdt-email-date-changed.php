<?php
/**
 * Date Changed Email.
 *
 * Extends WC_Email so it appears in WooCommerce >> Emails
 * and allows merchants to customize subject, heading, and type.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPCDT_Email_Date_Changed' ) ) {
	class WPCDT_Email_Date_Changed extends WC_Email {

		/**
		 * WooCommerce order object.
		 *
		 * @var WC_Order|null
		 */
		protected $order = null;

		/**
		 * Old delivery date (for template context).
		 *
		 * @var string
		 */
		protected $old_date = '';

		/**
		 * New delivery date (for template context).
		 *
		 * @var string
		 */
		protected $new_date = '';

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'wpcdt_date_changed';
			$this->customer_email = true;
			$this->title          = __( 'WPC Delivery Date & Time Slots: Date Changed Notification', 'slotvane-for-woocommerce' );
			$this->description    = __( 'Sent to customers when the admin updates their scheduled delivery date.', 'slotvane-for-woocommerce' );
			$this->template_html  = 'emails/wpcdt-date-changed.php';
			$this->template_plain = 'emails/plain/wpcdt-date-changed.php';
			$this->placeholders   = [
				'{order_number}'   => '',
				'{old_date}'       => '',
				'{new_date}'       => '',
				'{store_name}'     => get_bloginfo( 'name' ),
			];

			// Call parent constructor.
			parent::__construct();

			// Point to our own templates directory.
			$this->template_base = WPCDT_DIR . 'templates/';
		}

		/**
		 * Trigger — call this when admin changes the delivery date.
		 *
		 * @param int    $order_id WooCommerce order ID.
		 * @param string $old_date Old date (Y-m-d).
		 * @param string $new_date New date (Y-m-d).
		 */
		public function trigger( $order_id, $old_date, $new_date ) {
			$this->setup_locale();

			if ( ! $new_date ) {
				$this->restore_locale();

				return;
			}

			$this->order    = wc_get_order( $order_id );
			$this->old_date = $old_date;
			$this->new_date = $new_date;

			if ( ! $this->order instanceof WC_Order ) {
				$this->restore_locale();

				return;
			}

			$this->placeholders['{order_number}'] = $this->order->get_order_number();
			$this->placeholders['{old_date}']     = $old_date ? Wpcdt_Helper::format_date( $old_date ) : '';
			$this->placeholders['{new_date}']     = Wpcdt_Helper::format_date( $new_date );
			$this->recipient                      = $this->order->get_billing_email();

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

			$this->old_date = date_i18n( get_option( 'date_format' ), strtotime( '+2 days' ) );
			$this->new_date = date_i18n( get_option( 'date_format' ), strtotime( '+3 days' ) );

			$this->placeholders['{order_number}'] = $this->order ? $this->order->get_order_number() : '1234';
			$this->placeholders['{old_date}']     = $this->old_date;
			$this->placeholders['{new_date}']     = $this->new_date;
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
					'order'         => $this->order,
					'old_date'      => $this->old_date,
					'new_date'      => $this->new_date,
					'email_heading' => $this->get_heading(),
					'sent_to_admin' => false,
					'plain_text'    => false,
					'email'         => $this,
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
					'order'         => $this->order,
					'old_date'      => $this->old_date,
					'new_date'      => $this->new_date,
					'email_heading' => $this->get_heading(),
					'sent_to_admin' => false,
					'plain_text'    => true,
					'email'         => $this,
				],
				'',
				$this->template_base
			);
		}

		/**
		 * Default email subject.
		 */
		public function get_default_subject() {
			return __( 'Your delivery date has been updated — {store_name} Order #{order_number}', 'slotvane-for-woocommerce' );
		}

		/**
		 * Default email heading.
		 */
		public function get_default_heading() {
			return __( 'Delivery Date Updated to {new_date}', 'slotvane-for-woocommerce' );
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
