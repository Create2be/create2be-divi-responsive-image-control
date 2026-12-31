<?php
// Run from the CLI with the path to an unpacked WordPress core.
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$path = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( $path . '/wp-includes/version.php' ) ) {
	fwrite( STDERR, "Usage: php tests/run.php /path/to/wordpress\n" );
	exit( 2 );
}

define( 'ABSPATH', $path . '/' );
define( 'WPINC', 'wp-includes' );
require ABSPATH . WPINC . '/version.php';
foreach ( [ 'compat', 'load', 'plugin', 'functions', 'formatting', 'kses', 'http', 'class-wp-token-map', 'shortcodes', 'media', 'utf8' ] as $file ) {
	$source = ABSPATH . WPINC . '/' . $file . '.php';
	if ( is_file( $source ) ) {
		require_once $source;
	}
}
spl_autoload_register( static function ( $class ) {
	if ( str_starts_with( $class, 'WP_HTML_' ) ) {
		require_once ABSPATH . WPINC . '/html-api/class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
	}
} );

require ABSPATH . WPINC . '/html-api/html5-named-character-references.php';

const URL = 'https://example.test/uploads/sample.png';
const BASE = 'https://example.test/uploads/';
$option = [];
$loop_id = 17;
$queried_id = 34;
$current_screen = null;
$builder = false;
$diagnostic_user = false;

function is_feed() { return false; }
function is_embed() { return false; }
function is_preview() { return false; }
function is_singular() { return true; }
function is_post_type_archive() { return false; }
function get_the_ID() { return $GLOBALS['loop_id']; }
function get_queried_object_id() { return $GLOBALS['queried_id']; }
function get_post_type( $id ) { return $id === 17 ? 'product' : 'page'; }
function et_fb_is_enabled() { return $GLOBALS['builder']; }
function get_post_mime_type( $id ) { return $id === 881 ? 'image/gif' : ( in_array( $id, [ 860, 861 ], true ) ? 'image/png' : false ); }
function wp_attachment_is_image( $id ) { return (bool) get_post_mime_type( $id ); }
function wp_get_attachment_url( $id ) { return $id === 861 ? BASE . 'translated.png' : URL; }
function current_user_can( $cap ) { return $GLOBALS['diagnostic_user'] && $cap === 'manage_options'; }
function wp_verify_nonce( $nonce, $action ) { return $nonce === 'test' && $action === 'c2b_ric_diagnostic'; }
function __( $message, $domain = '' ) { return $message; }
function esc_html__( $message, $domain = '' ) { return esc_html( __( $message, $domain ) ); }
function wp_get_attachment_metadata( $id ) {
	$file = $id === 861 ? 'translated' : 'sample';
	return [
		'file' => $file . '.png', 'width' => 1707, 'height' => 1074,
		'sizes' => [
			'thumbnail' => [ 'file' => $file . '-150x150.png', 'width' => 150, 'height' => 150 ],
			'event-card' => [ 'file' => $file . '-1280x805.png', 'width' => 1280, 'height' => 805 ],
			'large' => [ 'file' => $file . '-980x617.png', 'width' => 980, 'height' => 617 ],
			'medium_large' => [ 'file' => $file . '-480x302.png', 'width' => 480, 'height' => 302 ],
			'woocommerce_thumbnail' => [ 'file' => $file . '-300x300.png', 'width' => 300, 'height' => 300 ],
		],
	];
}


add_filter( 'pre_attachment_url_to_postid', static fn( $value, $url ) => $url === URL ? 860 : 0, 10, 2 );
add_filter( 'pre_option_blog_charset', static fn() => 'UTF-8' );
add_filter( 'pre_option_c2b_ric_settings', static fn() => $GLOBALS['option'] );
add_filter( 'pre_option', static function ( $value ) { return $value === false ? 0 : $value; } );
add_image_size( 'event-card', 1280 );
add_image_size( 'woocommerce_thumbnail', 300, 300, true );

require dirname( __DIR__ ) . '/create2be-responsive-image-control.php';

function module( string $classes = '', ?string $image = null ): string {
	return '<div class="shell"><div class="et_pb_module et_pb_image ' . $classes . '"><a href="' . URL . '"><span class="et_pb_image_wrap">'
		. ( $image ?? '<img fetchpriority="high" loading="lazy" decoding="async" src="' . URL
		. '" width="1707" height="1074" class="wp-image-860" alt="Jazz &amp; café" srcset="' . URL
		. ' 1707w, ' . BASE . 'sample-1280x805.png 1280w, ' . BASE . 'sample-980x617.png 980w, '
		. BASE . 'sample-480x302.png 480w" sizes="(max-width: 480px) 480px, 1707px">' )
		. '</span></a></div></div>';
}
function render( string $html, string $module = 'divi/image' ): string {
	return apply_filters( 'divi_module_wrapper_render', $html, [ 'name' => $module ] );
}
function attr( string $html, string $attribute ) {
	$processor = new WP_HTML_Tag_Processor( $html );
	$processor->next_tag( 'IMG' );
	return $processor->get_attribute( $attribute );
}
function check( string $name, bool $condition ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAIL ' . $name );
	}
	++$GLOBALS['passed'];
	echo "PASS $name\n";
}

$passed = 0;
echo "PHP " . PHP_VERSION . " / WordPress $wp_version core components\n";
$tagged = module( 'c2b-img-max-980 c2b-img-lazy c2b-img-auto' );
$out = render( $tagged );
check( 'Cap 980 src and intrinsic dimensions', attr( $out, 'src' ) === BASE . 'sample-980x617.png' && attr( $out, 'width' ) === '980' && attr( $out, 'height' ) === '617' );
check( 'Cap 480/980 srcset only', attr( $out, 'srcset' ) === BASE . 'sample-480x302.png 480w, ' . BASE . 'sample-980x617.png 980w' );
check( 'Auto fallback and no high priority on explicit lazy', attr( $out, 'sizes' ) === 'auto, (max-width: 980px) 100vw, 980px' && attr( $out, 'loading' ) === 'lazy' && attr( $out, 'fetchpriority' ) === null );
check( 'Alt and anchor preserved', attr( $out, 'alt' ) === 'Jazz & café' && str_contains( $out, 'href="' . URL . '"' ) );
check( 'Idempotence', render( $out ) === $out );
check( 'Byte-identical untagged module', render( module() ) === module() );
check( 'Other Divi module and legacy name untouched', render( $tagged, 'divi/blurb' ) === $tagged && render( $tagged, 'et_pb_image' ) === $tagged );
$ancestor = str_replace( 'class="shell"', 'class="shell c2b-img-lazy"', module() );
check( 'Ancestor class cannot opt in', render( $ancestor ) === $ancestor );
$img_class = str_replace( 'wp-image-860', 'wp-image-860 c2b-img-lcp', module() );
check( 'IMG class cannot opt in', render( $img_class ) === $img_class );
$outside = '<div class="et_pb_image c2b-img-lcp"></div><img src="' . URL . '">';
check( 'Sibling image cannot be edited', render( $outside ) === $outside );
$custom_image = '<div class="et_pb_image c2b-img-lcp"><img src="' . URL . '"></div>';
check( 'Custom image outside the native span cannot be edited', render( $custom_image ) === $custom_image );

$ignored = module( 'c2b-img-lcp c2b-img-ignore c2b-img-unknown' );
check( 'Ignore takes priority regardless of directive order', render( $ignored ) === $ignored );
$option = [ 'ids' => '34' ];
check( 'Queried page exclusion during a loop', render( $tagged ) === $tagged );
$option = [ 'ids' => '17' ];
check( 'Loop item exclusion', render( $tagged ) === $tagged );
$option = [ 'types' => 'product' ];
check( 'WooCommerce post type exclusion', render( $tagged ) === $tagged );
$option = [ 'simulation' => true ];
$_GET['c2b_diagnostic'] = 'test';
check( 'Simulation preserves exact original markup', render( $tagged ) === $tagged );
check( 'Unauthorized diagnostic collects no report', empty( $GLOBALS['c2b_ric_report'] ) );
$diagnostic_user = true;
$_GET['c2b_diagnostic'] = 'wrong';
render( $tagged );
check( 'Invalid diagnostic nonce collects no report', empty( $GLOBALS['c2b_ric_report'] ) );
$_GET['c2b_diagnostic'] = 'test';
check( 'Authorized diagnostic retains the original image in simulation', render( $tagged ) === $tagged );
check( 'Diagnostic records proposed changes and exclusions', $GLOBALS['c2b_ric_report'][0][1] === 'simulated'
	&& $GLOBALS['c2b_ric_report'][0][2]['width'] === 980 && render( $ignored ) === $ignored
	&& $GLOBALS['c2b_ric_report'][1][1] === 'excluded' );
ob_start();
Create2be\ResponsiveImageControl\diagnostic_panel();
$report_html = ob_get_clean();
check( 'Authorized footer report renders', str_contains( $report_html, 'Create2be image diagnostic' ) && str_contains( $report_html, '980x617' ) );
$diagnostic_user = false;
unset( $_GET['c2b_diagnostic'] );

$option = [];
$builder = true;
check( 'Visual Builder bypass', render( $tagged ) === $tagged );
$builder = false;
$current_screen = new class { public function in_admin() { return true; } };
check( 'Admin rendering bypass', render( $tagged ) === $tagged );
$current_screen = null;
$tagged_lcp = str_replace( 'sizes="', 'sizes="auto, ', module( 'c2b-img-lcp c2b-img-lazy' ) );
$lcp = render( $tagged_lcp );
check( 'LCP wins over lazy and removes auto prefix', attr( $lcp, 'loading' ) === 'eager' && attr( $lcp, 'fetchpriority' ) === 'high' && ! str_starts_with( attr( $lcp, 'sizes' ), 'auto' ) );
$hero = render( module( 'c2b-img-max-1280 c2b-img-lcp' ) );
check( 'Cap 1280 hero excludes 1707', attr( $hero, 'width' ) === '1280' && ! str_contains( attr( $hero, 'srcset' ), '1707w' ) );
$single = render( module( 'c2b-img-max-980 c2b-img-max-500 c2b-img-auto' ) );
check( 'Smallest cap wins, singleton srcset keeps the cap explicit', attr( $single, 'width' ) === '480' && attr( $single, 'srcset' ) === BASE . 'sample-480x302.png 480w' && attr( $single, 'sizes' ) === 'auto, (max-width: 480px) 100vw, 480px' );
check( 'Custom size', attr( render( module( 'c2b-img-event-card' ) ), 'width' ) === '1280' );
check( 'Native medium_large alias', attr( render( module( 'c2b-img-medium-large' ) ), 'width' ) === '480' );
check( 'WooCommerce alias and square crop', attr( render( module( 'c2b-img-woo-thumbnail' ) ), 'width' ) === '300' );
check( 'Full preserves the WP full candidate', str_contains( attr( render( module( 'c2b-img-full' ) ), 'srcset' ), '1707w' ) );
foreach ( [ 'c2b-img-medium c2b-img-lcp', 'c2b-img-max-300 c2b-img-lcp', 'c2b-img-unknown c2b-img-lcp', 'c2b-img-full c2b-img-large' ] as $classes ) {
	$original = module( $classes );
	check( 'Atomic fallback for ' . $classes, render( $original ) === $original );
}
$translated = module( 'c2b-img-max-980', '<img class="wp-image-861" src="' . BASE . 'translated.png">' );
check( 'Translated attachment uses its own inventory', attr( render( $translated ), 'src' ) === BASE . 'translated-980x617.png' );
$stale = module( 'c2b-img-max-980', '<img class="wp-image-861" src="' . URL . '?cache=1">' );
check( 'Stale ID falls back to matching attachment URL', attr( render( $stale ), 'src' ) === BASE . 'sample-980x617.png' );
$derivative = module( 'c2b-img-max-980', '<img src="' . BASE . 'sample-1280x805.png">' );
check( 'Verified intermediate URL resolves without a wp-image class', attr( render( $derivative ), 'src' ) === BASE . 'sample-980x617.png' );
$unverified = module( 'c2b-img-max-980', '<img src="' . BASE . 'sample-170x200.png">' );
check( 'Unverified intermediate URL keeps native markup', render( $unverified ) === $unverified );

foreach ( [
	'<picture><source srcset="' . URL . '"><img src="' . URL . '"></picture>',
	'<img src="' . URL . '"><img src="' . URL . '">',
	'<img src="' . URL . '" data-src="' . URL . '">',
	'<img src="https://other.test/sample.png" class="wp-image-860">',
] as $index => $markup ) {
	$original = module( 'c2b-img-max-980', $markup );
	check( 'Protected or unresolved markup ' . $index, render( $original ) === $original );
}

$settings = Create2be\ResponsiveImageControl\sanitize_settings( [ 'simulation' => '1', 'ids' => '34, -1, 17, 34', 'types' => 'post, product, INVALID' ] );
check( 'Settings sanitization', $settings === [ 'simulation' => true, 'ids' => [ 34, 17 ], 'types' => [ 'post', 'product' ] ] );
check( 'Settings JSON round trip', Create2be\ResponsiveImageControl\decode_settings( json_encode( [ 'schema' => 1, 'settings' => $settings ] ) ) === $settings );
check( 'Invalid JSON and unknown schema rejected', Create2be\ResponsiveImageControl\decode_settings( 'broken' ) === null && Create2be\ResponsiveImageControl\decode_settings( '{"schema":2,"settings":{}}' ) === null );
echo "$passed checks passed.\n";
