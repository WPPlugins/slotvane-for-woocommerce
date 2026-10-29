<?php
/**
 * Delivery Reminder – HTML email template.
 *
 * Variables: $order, $delivery_date, $delivery_slot, $email_heading, $email
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce hook
?>

	<p><?php esc_html_e( 'Hi there! This is a friendly reminder that your delivery is coming up soon.', 'slotvane-for-woocommerce' ); ?></p>

	<div style="margin: 30px 0; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden;">
		<table cellpadding="0" cellspacing="0" style="width:100%; border-collapse: collapse;">
			<tr>
				<td style="background:#f9fafb; padding: 14px 20px; border-bottom: 1px solid #e5e7eb; width: 40%;">
					<strong style="font-size:13px; color:#374151;"><?php esc_html_e( 'Order', 'slotvane-for-woocommerce' ); ?></strong>
				</td>
				<td style="padding: 14px 20px; border-bottom: 1px solid #e5e7eb;">
					<span style="font-size:13px; color:#111827;">#<?php echo esc_html( $order ? $order->get_order_number() : '' ); ?></span>
				</td>
			</tr>
			<tr>
				<td style="background:#f9fafb; padding: 14px 20px; border-bottom: 1px solid #e5e7eb;">
					<strong style="font-size:13px; color:#374151;"><?php esc_html_e( 'Delivery Date', 'slotvane-for-woocommerce' ); ?></strong>
				</td>
				<td style="padding: 14px 20px; border-bottom: 1px solid #e5e7eb;">
					<span style="font-size:13px; color:#10b981; font-weight:bold;"><?php echo esc_html( $delivery_date ); ?></span>
				</td>
			</tr>
			<?php if ( $delivery_slot ) : ?>
			<tr>
				<td style="background:#f9fafb; padding: 14px 20px;">
					<strong style="font-size:13px; color:#374151;"><?php esc_html_e( 'Time Slot', 'slotvane-for-woocommerce' ); ?></strong>
				</td>
				<td style="padding: 14px 20px;">
					<span style="font-size:13px; color:#111827;"><?php echo esc_html( $delivery_slot ); ?></span>
				</td>
			</tr>
			<?php endif; ?>
		</table>
	</div>

	<p><?php esc_html_e( 'Please make sure someone is available to receive the delivery at the scheduled time.', 'slotvane-for-woocommerce' ); ?></p>

	<p><?php esc_html_e( 'Thank you for your order!', 'slotvane-for-woocommerce' ); ?></p>

<?php do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce hook
