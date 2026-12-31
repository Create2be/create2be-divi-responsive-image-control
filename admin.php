<?php
namespace Create2be\ResponsiveImageControl;

defined( 'ABSPATH' ) || exit;

function sanitize_settings( $input ): array {
	$input = is_array( $input ) ? $input : [];
	$ids = $input['ids'] ?? [];
	$types = $input['types'] ?? [];
	$split = static fn( $value ) => is_string( $value ) ? preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY ) : (array) $value;
	$valid_ids = [];
	foreach ( $split( $ids ) as $id ) {
		if ( ( is_int( $id ) || is_string( $id ) ) && filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] ) ) {
			$valid_ids[] = (int) $id;
		}
	}
	$valid_types = [];
	foreach ( $split( $types ) as $type ) {
		if ( is_string( $type ) && preg_match( '/^[a-z0-9_-]{1,20}$/D', $type ) ) {
			$valid_types[] = $type;
		}
	}
	return [
		'simulation' => in_array( $input['simulation'] ?? false, [ true, 1, '1' ], true ),
		'ids' => array_values( array_unique( $valid_ids ) ),
		'types' => array_values( array_unique( $valid_types ) ),
	];
}

function decode_settings( string $json ): ?array {
	if ( strlen( $json ) > 65536 ) {
		return null;
	}
	$data = json_decode( $json, true, 8 );
	if ( ! is_array( $data ) || ( $data['schema'] ?? null ) !== 1 || ! is_array( $data['settings'] ?? null ) ) {
		return null;
	}
	$value = $data['settings'];
	$clean = sanitize_settings( $value );
	foreach ( $clean as $key => $field ) {
		if ( ! array_key_exists( $key, $value ) || $value[ $key ] !== $field ) {
			return null;
		}
	}
	return $clean;
}

add_action( 'admin_menu', static function () {
	add_options_page( 'Create2be – Divi Responsive Image Control', 'Create2be Image Control', 'manage_options', DOMAIN, __NAMESPACE__ . '\\settings_page' );
} );
add_action( 'admin_init', static function () {
	register_setting( 'c2b_ric', OPTION, [ 'type' => 'array', 'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings' ] );
} );
add_action( 'admin_post_c2b_ric_transfer', __NAMESPACE__ . '\\transfer' );
add_action( 'admin_post_c2b_ric_inspect', __NAMESPACE__ . '\\inspect_url' );
add_action( 'template_redirect', static function () {
	if ( diagnostic_enabled() ) {
		nocache_headers();
	}
} );
add_action( 'wp_footer', __NAMESPACE__ . '\\diagnostic_panel', 100 );

function settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$config = settings();
	$status = $_GET['c2b_status'] ?? '';
	?>
	<div class="wrap">
		<h1>Create2be – Divi Responsive Image Control</h1>
		<p><?php esc_html_e( 'Agency Edition. Add a c2b-img-* class to a native Divi 5 Image module to enable processing.', DOMAIN ); ?></p>
		<?php if ( $status === 'imported' || $status === 'invalid' ) : ?>
			<p role="status"><?php echo esc_html( $status === 'imported' ? __( 'Settings imported.', DOMAIN ) : __( 'Invalid settings file. Existing settings were kept.', DOMAIN ) ); ?></p>
		<?php endif; ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'c2b_ric' ); ?>
			<table class="form-table">
				<tr><th scope="row"><?php esc_html_e( 'Simulation', DOMAIN ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( OPTION ); ?>[simulation]" value="1" <?php checked( $config['simulation'] ); ?>>
					<?php esc_html_e( 'Calculate changes and keep the original markup.', DOMAIN ); ?></label></td></tr>
				<tr><th scope="row"><label for="c2b-ids"><?php esc_html_e( 'Excluded content IDs', DOMAIN ); ?></label></th>
					<td><input class="regular-text" id="c2b-ids" name="<?php echo esc_attr( OPTION ); ?>[ids]" value="<?php echo esc_attr( implode( ', ', $config['ids'] ) ); ?>"></td></tr>
				<tr><th scope="row"><label for="c2b-types"><?php esc_html_e( 'Excluded post types', DOMAIN ); ?></label></th>
					<td><input class="regular-text" id="c2b-types" name="<?php echo esc_attr( OPTION ); ?>[types]" value="<?php echo esc_attr( implode( ', ', $config['types'] ) ); ?>">
					<p class="description"><?php esc_html_e( 'Separate values with commas. Examples of post types: product, page, post.', DOMAIN ); ?></p></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Diagnostic', DOMAIN ); ?></h2>
		<p><?php esc_html_e( 'Open a public page on this site while signed in. Results for tagged modules appear at the bottom of the page.', DOMAIN ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="c2b_ric_inspect">
			<?php wp_nonce_field( 'c2b_ric_inspect' ); ?>
			<label for="c2b-url"><?php esc_html_e( 'Page URL', DOMAIN ); ?></label>
			<input id="c2b-url" class="regular-text" name="target" type="url" required placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>">
			<?php submit_button( __( 'Open diagnostic', DOMAIN ), 'secondary', 'submit', false ); ?>
		</form>

		<h2><?php esc_html_e( 'Import and export', DOMAIN ); ?></h2>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="c2b_ric_transfer">
			<?php wp_nonce_field( 'c2b_ric_transfer' ); ?>
			<button class="button" type="submit" name="operation" value="export"><?php esc_html_e( 'Export JSON', DOMAIN ); ?></button>
			<label for="c2b-json"><?php esc_html_e( 'Settings file', DOMAIN ); ?></label>
			<input id="c2b-json" type="file" name="settings_file" accept=".json,application/json">
			<button class="button" type="submit" name="operation" value="import"><?php esc_html_e( 'Import and replace settings', DOMAIN ); ?></button>
		</form>
	</div>
	<?php
}

function authorize_admin_action( string $action ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Access denied.', DOMAIN ), '', [ 'response' => 403 ] );
	}
	check_admin_referer( $action );
}

function transfer(): void {
	authorize_admin_action( 'c2b_ric_transfer' );
	$operation = $_POST['operation'] ?? null;
	if ( $operation === 'export' ) {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="create2be-image-control.json"' );
		echo wp_json_encode( [ 'schema' => 1, 'settings' => settings() ], JSON_PRETTY_PRINT );
		exit;
	}
	$file = $_FILES['settings_file'] ?? [];
	$config = null;
	if ( $operation === 'import' && ( $file['error'] ?? null ) === UPLOAD_ERR_OK
		&& is_int( $file['size'] ?? null ) && $file['size'] <= 65536
		&& is_string( $file['tmp_name'] ?? null ) && is_uploaded_file( $file['tmp_name'] ) ) {
		$json = file_get_contents( $file['tmp_name'], false, null, 0, 65537 );
		$config = is_string( $json ) ? decode_settings( $json ) : null;
	}
	if ( $config !== null ) {
		update_option( OPTION, $config );
	}
	wp_safe_redirect( add_query_arg( [ 'page' => DOMAIN, 'c2b_status' => $config !== null ? 'imported' : 'invalid' ], admin_url( 'options-general.php' ) ) );
	exit;
}

function inspect_url(): void {
	authorize_admin_action( 'c2b_ric_inspect' );
	$target = isset( $_POST['target'] ) && is_string( $_POST['target'] ) ? esc_url_raw( wp_unslash( $_POST['target'] ) ) : '';
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $target || wp_parse_url( $target, PHP_URL_HOST ) !== $host || ! wp_validate_redirect( $target, '' ) ) {
		wp_die( esc_html__( 'Enter a public URL on this site.', DOMAIN ), '', [ 'response' => 400 ] );
	}
	wp_safe_redirect( add_query_arg( 'c2b_diagnostic', wp_create_nonce( 'c2b_ric_diagnostic' ), $target ) );
	exit;
}

function diagnostic_enabled(): bool {
	$nonce = $_GET['c2b_diagnostic'] ?? null;
	return is_string( $nonce ) && current_user_can( 'manage_options' )
		&& (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'c2b_ric_diagnostic' );
}

function record_diagnostic( array $directives, string $status, array $changes = [] ): void {
	if ( ! diagnostic_enabled() ) {
		return;
	}
	$report = $GLOBALS['c2b_ric_report'] ?? [];
	if ( count( $report ) < 100 ) {
		$report[] = [ $directives, $status, $changes ];
		$GLOBALS['c2b_ric_report'] = $report;
	}
}

function diagnostic_panel(): void {
	if ( ! diagnostic_enabled() || empty( $GLOBALS['c2b_ric_report'] ) ) {
		return;
	}
	$labels = [
		'excluded' => __( 'Excluded', DOMAIN ),
		'invalid' => __( 'Unknown or conflicting directive', DOMAIN ),
		'markup' => __( 'Unsupported image markup', DOMAIN ),
		'unresolved' => __( 'Media or requested variant could not be resolved', DOMAIN ),
		'unchanged' => __( 'No change needed', DOMAIN ),
		'simulated' => __( 'Simulated', DOMAIN ),
		'applied' => __( 'Applied', DOMAIN ),
	];
	echo '<aside aria-label="Create2be"><h2>' . esc_html__( 'Create2be image diagnostic', DOMAIN ) . '</h2><ol>';
	foreach ( $GLOBALS['c2b_ric_report'] as [ $directives, $status, $changes ] ) {
		echo '<li><code>' . esc_html( 'c2b-img-' . implode( ' c2b-img-', $directives ) ) . '</code> ';
		echo esc_html( $labels[ $status ] );
		if ( $changes && $status !== 'unchanged' ) {
			echo '<pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( wp_json_encode( $changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre>';
		}
		echo '</li>';
	}
	echo '</ol></aside>';
}
