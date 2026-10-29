<?php
/**
 * Date Changed – HTML email template.
 *
 * Variables: $order, $old_date, $new_date, $email_heading, $email
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce hook
?>

	<p><?php esc_html_e( 'We wanted to let you know that the delivery date for your order has been updated.', 'slotvane-for-woocommerce' ); ?></p>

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
			<?php if ( $old_date ) : ?>
			<tr>
				<td style="background:#f9fafb; padding: 14px 20px; border-bottom: 1px solid #e5e7eb;">
					<strong style="font-size:13px; color:#374151;"><?php esc_html_e( 'Previous Date', 'slotvane-for-woocommerce' ); ?></strong>
				</td>
				<td style="padding: 14px 20px; border-bottom: 1px solid #e5e7eb;">
					<span style="font-size:13px; color:#6b7280; text-decoration:line-through;"><?php echo esc_html( $old_date ); ?></span>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<td style="background:#f9fafb; padding: 14px 20px;">
					<strong style="font-size:13px; color:#374151;"><?php esc_html_e( 'New Date', 'slotvane-for-woocommerce' ); ?></strong>
				</td>
				<td style="padding: 14px 20px;">
					<span style="font-size:13px; color:#10b981; font-weight:bold;"><?php echo esc_html( $new_date ); ?></span>
				</td>
			</tr>
		</table>
	</div>

	<p><?php esc_html_e( 'If you have any questions about your delivery, please contact us.', 'slotvane-for-woocommerce' ); ?></p>

	<p><?php esc_html_e( 'Thank you for your patience!', 'slotvane-for-woocommerce' ); ?></p>

<?php do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WooCommerce hook
