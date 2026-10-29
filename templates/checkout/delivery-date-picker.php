<?php
/**
 * Template: Delivery Date & Time Slot Picker (Checkout)
 *
 * Variables available:
 *  - $date_label    string
 *  - $slot_label    string
 *  - $slots_enabled bool
 *  - $selected_date string (Y-m-d or empty)
 *  - $selected_slot string (slot ID or empty)
 */
defined( 'ABSPATH' ) || exit;
?>

<div class="wpcdt-picker-wrapper" id="wpcdt-picker">

	<!-- ── Countdown banner ── -->
	<?php if ( Wpcdt_Helper::get_setting( 'countdown_enabled', 'no' ) === 'yes' ) : ?>
		<div class="wpcdt-countdown-banner" id="wpcdt-countdown"></div>
	<?php endif; ?>

	<!-- ── Section heading ── -->
	<div class="wpcdt-section-title">
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
		     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
			<rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
			<line x1="16" y1="2" x2="16" y2="6"></line>
			<line x1="8" y1="2" x2="8" y2="6"></line>
			<line x1="3" y1="10" x2="21" y2="10"></line>
		</svg>
		<?php echo esc_html( $date_label ?: esc_html__( 'Select Delivery Date', 'slotvane-for-woocommerce' ) ); ?>
	</div>

	<!-- ── Calendar ── -->
	<div class="wpcdt-calendar">
		<div class="wpcdt-cal-header">
			<button type="button" class="wpcdt-cal-nav wpcdt-cal-prev" aria-label="<?php esc_attr_e( 'Previous month', 'slotvane-for-woocommerce' ); ?>">&#8249;</button>
			<span class="wpcdt-cal-month-year"></span>
			<button type="button" class="wpcdt-cal-nav wpcdt-cal-next" aria-label="<?php esc_attr_e( 'Next month', 'slotvane-for-woocommerce' ); ?>">&#8250;</button>
		</div>
		<div class="wpcdt-cal-weekdays"></div>
		<div class="wpcdt-cal-days"></div>
	</div>

	<!-- ── Slot picker (shown after date is selected) ── -->
	<?php if ( $slots_enabled ) : ?>
		<div class="wpcdt-slots-wrapper" style="display:none">
			<p class="wpcdt-slots-label">
				<?php echo esc_html( $slot_label ?: esc_html__( 'Select Time Slot', 'slotvane-for-woocommerce' ) ); ?>
			</p>
			<div class="wpcdt-slots-grid"></div>
		</div>
	<?php endif; ?>

	<!-- ── Selection summary ── -->
	<div class="wpcdt-selection-summary"></div>

	<!-- ── Error notice ── -->
	<div class="wpcdt-error-notice"></div>

</div>

<?php /* Fragment target for WC checkout AJAX — updated by inject_date_fragment() on cart changes */ ?>
<span class="wpcdt-dates-fragment" style="display:none" data-shipping-key="<?php echo esc_attr( Wpcdt_Helper::get_cart_shipping_key() ); ?>"></span>
