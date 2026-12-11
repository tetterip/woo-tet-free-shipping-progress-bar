<?php
/**
 * Zero-dependency tests: php tests/run.php
 */

require __DIR__ . '/stubs.php';
require __DIR__ . '/../woo-tet-free-shipping-progress-bar.php';

$pass = 0;
$fail = 0;

function check( string $label, $expected, $actual ) {
	global $pass, $fail;
	if ( $expected === $actual ) {
		$pass++;
		echo "  ✓ {$label}\n";
	} else {
		$fail++;
		echo "  ✗ {$label}: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n";
	}
}

function free( $requires, $min_amount, $enabled = 'yes' ) {
	return new FSB_Test_Method( 'free_shipping', [ 'requires' => $requires, 'min_amount' => $min_amount ], $enabled );
}

/** Hooks ttrp_init() attaches the bar to, for these settings: [ "hook@priority", … ]. */
function hooks_for( array $settings ): array {
	$GLOBALS['fsb_options'] = [ 'ttrp_settings' => $settings ];
	$GLOBALS['fsb_hooks']   = [];
	ttrp_init();
	$out = [];
	foreach ( $GLOBALS['fsb_hooks'] as [ $hook, $callback, $priority ] ) {
		if ( in_array( $callback, [ 'ttrp_render_shipping_progress_bar', 'ttrp_block_inject_bar', 'ttrp_maybe_render_after_template' ], true ) ) {
			$out[] = "{$hook}@{$priority}";
		}
	}
	return $out;
}

function bar( float $subtotal ): string {
	$GLOBALS['fsb_subtotal'] = $subtotal;
	ob_start();
	ttrp_render_shipping_progress_bar();
	return (string) ob_get_clean();
}

echo "Version\n";
check( 'TTRP_FSB_VERSION comes from the header', 1, preg_match( '/^\d+\.\d+\.\d+$/', TTRP_FSB_VERSION ) );

echo "\nThresholds\n";
check( 'minimum amount', [ 50.0 ], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ free( 'min_amount', '50' ) ] ] ] ) );
check( '"either" and "both" count', [ 60.0, 70.0 ], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ free( 'either', '60' ), free( 'both', '70' ) ] ] ] ) );
check( 'coupon only does not count', [], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ free( 'coupon', '50' ) ] ] ] ) );
check( 'no requirement does not count', [], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ free( '', '50' ) ] ] ] ) );
check( 'disabled method ignored', [], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ free( 'min_amount', '50', 'no' ) ] ] ] ) );
check( 'zero amount ignored', [], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ free( 'min_amount', '0' ) ] ] ] ) );
check( 'other methods ignored', [], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ new FSB_Test_Method( 'flat_rate', [ 'requires' => 'min_amount', 'min_amount' => '50' ] ) ] ] ] ) );
check( 'zone without methods', [], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [] ], [] ] ) );
check( 'decimal amount', [ 49.9 ], ttrp_thresholds_from_zones( [ [ 'shipping_methods' => [ free( 'min_amount', '49.90' ) ] ] ] ) );
$GLOBALS['fsb_zones'] = [ [ 'shipping_methods' => [ free( 'min_amount', '100' ) ] ], [ 'shipping_methods' => [ free( 'either', '120' ) ] ] ];
check( 'lowest across zones, "Rest of the world" (80) included', 80.0, ttrp_free_shipping_threshold() );

echo "\nBar\n";
$html = bar( 20 );
check( 'message with the remaining amount', 1, preg_match( '/Add <span class="amount">60,00€<\/span> more for free shipping!/', $html ) );
check( 'fill width', 1, preg_match( '/width: 25%;/', $html ) );
check( 'not qualified class', 0, preg_match( '/is-qualified/', $html ) );
$html = bar( 80 );
check( 'qualified at the threshold', 1, preg_match( '/is-qualified/', $html ) );
check( 'qualified message', 1, preg_match( '/<strong>🎉 You have free shipping!<\/strong>/', $html ) );
check( 'full bar', 1, preg_match( '/width: 100%;/', $html ) );
check( 'never over 100%', 1, preg_match( '/width: 100%;/', bar( 500 ) ) );
check( 'empty cart: 0%', 1, preg_match( '/width: 0%;/', bar( 0 ) ) );
$GLOBALS['fsb_options'] = [ 'ttrp_settings' => [ 'msg_progress' => 'Μόνο {amount} ακόμα!' ] ];
check( 'custom message', 1, preg_match( '/Μόνο <span class="amount">30,00€<\/span> ακόμα!/', bar( 50 ) ) );
check( 'block injection puts the bar first', 0, strpos( ltrim( ttrp_block_inject_bar( '<div>button</div>' ) ), '<div class="ttrp-shipping-progress' ) );
check( 'mini cart template only', '', ( function () { ob_start(); ttrp_maybe_render_after_template( 'cart/cart.php' ); return ob_get_clean(); } )() );

echo "\nSettings\n";
$GLOBALS['fsb_options'] = [ 'ttrp_settings' => [ 'color_main' => '', 'msg_qualified' => 'Done' ] ];
check( 'empty value falls back to the default', '#008481', ttrp_setting( 'color_main' ) );
check( 'saved value', 'Done', ttrp_setting( 'msg_qualified' ) );
check( 'unknown key', '', ttrp_setting( 'nope' ) );

echo "\nPlacement\n";
check( 'defaults: before cart totals, mini cart, blocks', [ 'woocommerce_after_template_part@10', 'woocommerce_widget_shopping_cart_before_buttons@5', 'woocommerce_before_cart_totals@10', 'render_block_woocommerce/proceed-to-checkout-block@10', 'render_block_woocommerce/mini-cart-footer-block@10' ], hooks_for( [] ) );
check( 'before the checkout button: priority 19, before WooCommerce\'s 20', true, in_array( 'woocommerce_proceed_to_checkout@19', hooks_for( [ 'cart_position' => 'before_checkout_button' ] ), true ) );
check( 'unknown position falls back', true, in_array( 'woocommerce_before_cart_totals@10', hooks_for( [ 'cart_position' => 'sideways' ] ), true ) );
check( 'cart off', [ 'woocommerce_after_template_part@10', 'woocommerce_widget_shopping_cart_before_buttons@5', 'render_block_woocommerce/mini-cart-footer-block@10' ], hooks_for( [ 'show_in_cart' => 'no' ] ) );
check( 'mini cart off', [ 'woocommerce_before_cart_totals@10', 'render_block_woocommerce/proceed-to-checkout-block@10' ], hooks_for( [ 'show_in_mini_cart' => 'no' ] ) );

echo "\nColours\n";
check( 'hex to rgb', [ 0, 132 / 255, 129 / 255 ], ttrp_hex_to_rgb( '#008481' ) );
check( 'short hex', ttrp_hex_to_rgb( '#ffcc00' ), ttrp_hex_to_rgb( 'fc0' ) );
check( 'background: 15% of the main colour', 'rgba(0,132,129,0.15)', ttrp_derive_bg_color( '#008481' ) );
check( 'bar end: lighter, same hue', '#04fff9', ttrp_derive_bar_end_color( '#008481' ) );
check( 'bar end: lightness capped at 75%', '#bfbfbf', ttrp_derive_bar_end_color( '#eeeeee' ) );
check( 'grey stays grey', '#8c8c8c', ttrp_derive_bar_end_color( '#4c4c4c' ) );
foreach ( [ '#008481', '#c32e2e', '#3d5afe', '#123456' ] as $hex ) {
	list( $r, $g, $b ) = ttrp_hex_to_rgb( $hex );
	list( $h, $s, $l ) = ttrp_rgb_to_hsl( $r, $g, $b );
	check( "hsl round trip {$hex}", $hex, ttrp_hsl_to_hex( $h, $s, $l ) );
}

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
