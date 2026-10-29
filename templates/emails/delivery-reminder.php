<?php
/**
 * Template: Delivery reminder email.
 *
 * Variables available:
 *  - $order    WC_Order
 *  - $date     string (Y-m-d)
 *  - $slot_id  string
 */
defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<title><?php esc_html_e( 'Delivery Reminder', 'slotvane-for-woocommerce' ); ?></title>
</head>
<body style="background:#f1f5f9;font-family:-apple-system,Helvetica Neue,sans-serif;margin:0;padding:24px;">
<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,.08)">
	<div style="background:linear-gradient(135deg,#1e1b4b,#312e81);padding:24px 28px">
		<h1 style="color:#fff;margin:0;font-size:20px;font-weight:800">
			<?php echo esc_html( get_bloginfo( 'name' ) ); ?>
		</h1>
		<p style="color:rgba(255,255,255,.7);margin:4px 0 0;font-size:13px">
			<?php esc_html_e( 'Delivery Reminder', 'slotvane-for-woocommerce' ); ?>
		</p>
	</div>
	<div style="padding:28px">
		<p style="color:#1e293b;font-size:15px;margin-top:0">
			<?php
			printf(
				/* translators: %s: customer first name */
				esc_html__( 'Hi %s,', 'slotvane-for-woocommerce' ),
				esc_html( $order->get_billing_first_name() )
			);
			?>
		</p>
		<p style="color:#475569;font-size:14px">
			<?php esc_html_e( 'This is a friendly reminder that your delivery is scheduled for:', 'slotvane-for-woocommerce' ); ?>
		</p>

		<div style="background:#f1f5f9;border-left:4px solid #6366f1;padding:16px 20px;border-radius:6px;margin:20px 0">
			<table style="border-collapse:collapse">
				<tr>
					<td style="font-size:13px;color:#64748b;padding:4px 16px 4px 0"><?php esc_html_e( 'Order', 'slotvane-for-woocommerce' ); ?></td>
					<td style="font-size:14px;font-weight:700;color:#1e293b">#<?php echo esc_html( $order->get_order_number() ); ?></td>
				</tr>
				<tr>
					<td style="font-size:13px;color:#64748b;padding:4px 16px 4px 0"><?php esc_html_e( 'Delivery Date', 'slotvane-for-woocommerce' ); ?></td>
					<td style="font-size:14px;font-weight:700;color:#1e293b"><?php echo esc_html( Wpcdt_Helper::format_date( $date ) ); ?></td>
				</tr>
				<?php if ( $slot_id ) : ?>
					<tr>
						<td style="font-size:13px;color:#64748b;padding:4px 16px 4px 0"><?php esc_html_e( 'Time Slot', 'slotvane-for-woocommerce' ); ?></td>
						<td style="font-size:14px;font-weight:700;color:#1e293b"><?php echo esc_html( Wpcdt_Helper::get_slot_label( $slot_id ) ); ?></td>
					</tr>
				<?php endif; ?>
			</table>
		</div>

		<p style="color:#94a3b8;font-size:12px;text-align:center;margin-top:28px">
			<?php echo esc_html( get_bloginfo( 'name' ) ); ?> &mdash;
			<a href="<?php echo esc_url( get_permalink( wc_get_page_id( 'myaccount' ) ) ); ?>" style="color:#6366f1">
				<?php esc_html_e( 'View My Account', 'slotvane-for-woocommerce' ); ?>
			</a>
		</p>
	</div>
</div>
</body>
</html>
