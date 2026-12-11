<?php
/**
 * Minimal WordPress / WooCommerce stand-ins so the plugin file loads outside WordPress.
 * Hooks are recorded in $GLOBALS['fsb_hooks'] so the tests can see where the bar is attached.
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['fsb_options']  = [];
$GLOBALS['fsb_hooks']    = [];
$GLOBALS['fsb_subtotal'] = 0.0;
$GLOBALS['fsb_zones']    = [];

function get_file_data( $file, $headers ) {
	$data = file_get_contents( $file, false, null, 0, 8192 );
	$out  = [];
	foreach ( $headers as $key => $name ) {
		$out[ $key ] = preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':(.*)$/mi', $data, $m ) ? trim( $m[1] ) : '';
	}
	return $out;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['fsb_hooks'][] = [ $hook, $callback, $priority ];
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	add_action( $hook, $callback, $priority, $args );
}
function add_shortcode( $tag, $callback ) {
	add_action( 'shortcode:' . $tag, $callback );
}
function load_plugin_textdomain( ...$args ) {}
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function get_option( $name, $default = false ) { return $GLOBALS['fsb_options'][ $name ] ?? $default; }
function __( $text, $domain = 'default' ) { return $text; }
function apply_filters( $hook, $value ) { return $value; }
function wp_kses_post( $html ) { return $html; }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function wc_price( $amount ) { return '<span class="amount">' . number_format( $amount, 2, ',', '.' ) . '€</span>'; }

class WooCommerce {}

function WC() {
	static $wc = null;
	if ( null === $wc ) {
		$wc       = new stdClass();
		$wc->cart = new class() {
			public function get_displayed_subtotal() {
				return $GLOBALS['fsb_subtotal'];
			}
		};
	}
	return $wc;
}

/** A shipping method as a zone lists it. */
class FSB_Test_Method {
	public $id;
	public $enabled;
	private $options;

	public function __construct( $id, $options = [], $enabled = 'yes' ) {
		$this->id      = $id;
		$this->options = $options;
		$this->enabled = $enabled;
	}

	public function get_option( $key ) {
		return $this->options[ $key ] ?? '';
	}
}

class WC_Shipping_Zones {
	public static function get_zones() {
		return $GLOBALS['fsb_zones'];
	}
}

class WC_Shipping_Zone {
	public function __construct( $id ) {}
	public function get_shipping_methods() {
		return [ new FSB_Test_Method( 'free_shipping', [ 'requires' => 'min_amount', 'min_amount' => '80' ] ) ];
	}
}
