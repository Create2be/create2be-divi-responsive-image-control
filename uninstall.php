<?php
/** Removes the plugin settings when it is deleted. Not run by updates or deactivation. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Another copy of the plugin uses the same settings: keep them.
foreach ( glob( WP_PLUGIN_DIR . '/*/create2be-responsive-image-control.php' ) ?: [] as $c2b_copy ) {
	if ( realpath( dirname( $c2b_copy ) ) !== realpath( __DIR__ ) ) {
		return;
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $c2b_site ) {
		switch_to_blog( $c2b_site );
		delete_option( 'c2b_ric_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'c2b_ric_settings' );
}
