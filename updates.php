<?php
namespace Create2be\ResponsiveImageControl;

defined( 'ABSPATH' ) || exit;

// Same value as the Update URI header. Also the base of every address used below.
const REPOSITORY = 'https://github.com/Create2be/create2be-divi-responsive-image-control';

add_filter( 'update_plugins_github.com', __NAMESPACE__ . '\\offer_update', 10, 3 );
add_filter( 'plugins_api', __NAMESPACE__ . '\\update_details', 10, 3 );

/**
 * Reads the description of the latest release. Published by .github/workflows/release.yml.
 * No GitHub API call, hence no quota. WordPress limits how often updates are checked.
 */
function latest_release(): ?array {
	$response = wp_safe_remote_get( REPOSITORY . '/releases/latest/download/update.json', [
		'timeout' => 5,
		'limit_response_size' => 8192,
		'user-agent' => 'WordPress', // The default value would disclose the site address.
	] );
	if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
		return null;
	}
	$release = json_decode( wp_remote_retrieve_body( $response ), true, 4 );
	foreach ( [ 'version', 'requires', 'requires_php', 'tested' ] as $key ) {
		if ( ! is_string( $release[ $key ] ?? null ) || ! preg_match( '/^\d+(\.\d+){1,3}$/D', $release[ $key ] ) ) {
			return null;
		}
	}
	return $release;
}

function offer_update( $update, $plugin, $file ) {
	if ( ( $plugin['UpdateURI'] ?? '' ) !== REPOSITORY || $file !== plugin_basename( __DIR__ . '/' . DOMAIN . '.php' ) ) {
		return $update;
	}
	$release = latest_release();
	if ( ! $release ) {
		return $update;
	}
	return [
		'slug' => DOMAIN,
		'version' => $release['version'],
		'url' => REPOSITORY,
		// Built here, so that the release file cannot point to another address.
		'package' => REPOSITORY . '/releases/download/' . $release['version'] . '/' . basename( REPOSITORY ) . '.zip',
		'requires' => $release['requires'],
		'requires_php' => $release['requires_php'],
		'tested' => $release['tested'],
	];
}

/** Content of the "View details" window. */
function update_details( $result, $action, $args ) {
	if ( $action !== 'plugin_information' || ( ( (object) $args )->slug ?? '' ) !== DOMAIN ) {
		return $result;
	}
	$release = latest_release();
	if ( ! $release ) {
		return new \WP_Error( 'c2b_ric_release', __( 'The latest version could not be read from GitHub.', DOMAIN ) );
	}
	$link = '<p><a href="' . esc_url( REPOSITORY . '/releases' ) . '" target="_blank" rel="noopener">GitHub</a></p>';
	return (object) [
		'name' => 'Create2be – Divi Responsive Image Control',
		'slug' => DOMAIN,
		'version' => $release['version'],
		'author' => '<a href="https://create2.be">Create2be</a>',
		'homepage' => REPOSITORY,
		'requires' => $release['requires'],
		'requires_php' => $release['requires_php'],
		'tested' => $release['tested'],
		'download_link' => REPOSITORY . '/releases/download/' . $release['version'] . '/' . basename( REPOSITORY ) . '.zip',
		'sections' => [ 'changelog' => $link ],
	];
}
