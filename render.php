<?php
namespace Create2be\ResponsiveImageControl;

defined( 'ABSPATH' ) || exit;

function settings(): array {
	return sanitize_settings( get_option( OPTION, [] ) );
}

function tokens( $value ): array {
	return is_string( $value ) ? preg_split( '/[\x09\x0A\x0C\x0D ]+/', $value, -1, PREG_SPLIT_NO_EMPTY ) : [];
}

function allow_frontend(): bool {
	return ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		&& ! is_feed() && ! is_embed() && ! is_preview()
		&& ! ( function_exists( 'et_fb_is_enabled' ) && et_fb_is_enabled() );
}

function excluded_context( array $settings ): bool {
	$ids = [ get_the_ID() ];
	if ( is_singular() ) {
		$ids[] = get_queried_object_id();
	}
	if ( is_post_type_archive() ) {
		$archive = get_queried_object();
		if ( $archive instanceof \WP_Post_Type && in_array( $archive->name, $settings['types'], true ) ) {
			return true;
		}
	}
	foreach ( array_filter( array_unique( $ids ) ) as $id ) {
		if ( in_array( (int) $id, $settings['ids'], true ) || in_array( get_post_type( $id ), $settings['types'], true ) ) {
			return true;
		}
	}
	return false;
}

function render_module( $html, $args ) {
	if ( ( $args['name'] ?? null ) !== 'divi/image' || ! is_string( $html )
		|| ! str_contains( $html, 'c2b-img-' ) || ! allow_frontend() ) {
		return $html;
	}

	// Require the native module wrapper and track its depth to prove image ownership.
	$image = \WP_HTML_Processor::create_fragment( $html );
	if ( ! $image || ! $image->next_tag( [ 'class_name' => 'et_pb_image' ] ) ) {
		return $html;
	}
	$depth = $image->get_current_depth();
	$classes = tokens( $image->get_attribute( 'class' ) );
	$directives = array_values( array_unique( array_map(
		static fn( $class ) => substr( $class, 8 ),
		array_filter( $classes, static fn( $class ) => str_starts_with( $class, 'c2b-img-' ) )
	) ) );
	if ( ! $directives ) {
		return $html;
	}

	$config = settings();
	if ( in_array( 'ignore', $directives, true ) || excluded_context( $config ) ) {
		record_diagnostic( $directives, 'excluded' );
		return $html;
	}

	$plan = image_plan( $directives );
	if ( ! $plan ) {
		record_diagnostic( $directives, 'invalid' );
		return $html;
	}

	// Validate containment before patching only the original image attributes.
	$found = false;
	$wrap_depth = null;
	$scan = $image;
	while ( $scan->next_tag() ) {
		$tag_depth = $scan->get_current_depth();
		if ( $tag_depth <= $depth ) {
			break;
		}
		if ( in_array( $scan->get_tag(), [ 'PICTURE', 'SOURCE', 'TEMPLATE', 'NOSCRIPT', 'SVG' ], true )
			|| $scan->has_class( 'et_pb_image' ) ) {
			record_diagnostic( $directives, 'markup' );
			return $html;
		}
		if ( $wrap_depth !== null && $tag_depth <= $wrap_depth ) {
			$wrap_depth = null;
		}
		if ( $scan->has_class( 'et_pb_image_wrap' ) ) {
			$wrap_depth = $tag_depth;
		}
		if ( $scan->get_tag() === 'IMG' ) {
			if ( $found || $wrap_depth === null || $tag_depth <= $wrap_depth ) {
				record_diagnostic( $directives, 'markup' );
				return $html;
			}
			$found = true;
		}
	}
	if ( ! $found || $scan->get_last_error() ) {
		record_diagnostic( $directives, 'markup' );
		return $html;
	}
	$image = new \WP_HTML_Tag_Processor( $html );
	$image->next_tag( [ 'class_name' => 'et_pb_image' ] );
	$image->next_tag( 'IMG' );
	$source = $image->get_attribute( 'src' );
	if ( ! url_identity( $source ) || has_deferred_source( $image ) ) {
		record_diagnostic( $directives, 'markup' );
		return $html;
	}

	$changes = image_changes( $image, $plan, $source );
	if ( $changes === null ) {
		record_diagnostic( $directives, 'unresolved' );
		return $html;
	}
	foreach ( $changes as $attribute => $value ) {
		if ( $value === null ) {
			$image->remove_attribute( $attribute );
		} elseif ( $image->get_attribute( $attribute ) !== (string) $value ) {
			$image->set_attribute( $attribute, (string) $value );
		}
	}
	$result = $image->get_updated_html();
	record_diagnostic( $directives, $result === $html ? 'unchanged' : ( $config['simulation'] ? 'simulated' : 'applied' ), $changes );
	return $config['simulation'] ? $html : $result;
}

function has_deferred_source( \WP_HTML_Tag_Processor $image ): bool {
	foreach ( [ 'data-src', 'data-srcset', 'data-sizes', 'data-lazy-src', 'data-lazy-srcset', 'data-original', 'data-litespeed-src', 'data-et-multi-view' ] as $attribute ) {
		if ( $image->get_attribute( $attribute ) !== null ) {
			return true;
		}
	}
	return false;
}

function image_plan( array $directives ): ?array {
	$plan = [ 'size' => null, 'max' => null, 'auto' => false, 'loading' => null ];
	$sizes = array_merge( [ 'full' ], get_intermediate_image_sizes() );

	foreach ( $directives as $directive ) {
		if ( $directive === 'auto' ) {
			$plan['auto'] = true;
		} elseif ( in_array( $directive, [ 'lazy', 'lcp' ], true ) ) {
			// A repeated classification is harmless. LCP takes priority over lazy.
			if ( $plan['loading'] !== 'lcp' ) {
				$plan['loading'] = $directive;
			}
		} elseif ( preg_match( '/^max-([1-9][0-9]{0,8})$/D', $directive, $match ) ) {
			$width = (int) $match[1];
			$plan['max'] = min( $plan['max'] ?? $width, $width );
		} else {
			$alias = match ( $directive ) {
				'medium-large' => 'medium_large',
				'woo-thumbnail' => 'woocommerce_thumbnail',
				default => $directive,
			};
			$size = in_array( $alias, $sizes, true ) ? $alias : str_replace( '-', '_', $alias );
			if ( ! in_array( $size, $sizes, true ) || ( $plan['size'] !== null && $plan['size'] !== $size ) ) {
				return null;
			}
			$plan['size'] = $size;
		}
	}
	return $plan;
}

function image_changes( \WP_HTML_Tag_Processor $image, array $plan, string $source ): ?array {
	$changes = [];
	$loading = strtolower( (string) $image->get_attribute( 'loading' ) );
	$native_sizes = $image->get_attribute( 'sizes' );
	$srcset = $image->get_attribute( 'srcset' );
	$fallback = is_string( $native_sizes ) ? preg_replace( '/^\s*auto\s*(?:,\s*|$)/i', '', $native_sizes ) : '';
	$native_auto = is_string( $native_sizes ) && $fallback !== $native_sizes;

	if ( $plan['size'] !== null || $plan['max'] !== null ) {
		$inventory = resolve_inventory( $image, $source );
		$selection = $inventory ? select_sources( $inventory, $plan ) : null;
		if ( ! $selection ) {
			return null;
		}
		[ $selected, $candidates ] = $selection;
		// An explicit singleton also prevents core from rebuilding an uncapped srcset later.
		$srcset = implode( ', ', array_map(
			static fn( $candidate ) => $candidate['url'] . ' ' . $candidate['width'] . 'w',
			$candidates
		) );
		$fallback = sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', $selected['width'] );
		$changes = [
			'src' => $selected['url'], 'width' => $selected['width'], 'height' => $selected['height'],
			'srcset' => $srcset, 'sizes' => $fallback,
		];
	}

	if ( $plan['loading'] === 'lazy' ) {
		$loading = 'lazy';
		$changes['loading'] = $loading;
		$changes['fetchpriority'] = null;
		$changes['decoding'] = 'async';
	} elseif ( $plan['loading'] === 'lcp' ) {
		$loading = 'eager';
		$changes['loading'] = $loading;
		$changes['fetchpriority'] = 'high';
	}
	if ( $loading === 'lazy' && ( $plan['auto'] || $native_auto ) && is_string( $srcset )
		&& preg_match( '/\s[1-9][0-9]*w\s*(?:,|$)/', $srcset ) ) {
		$changes['sizes'] = 'auto, ' . ( $fallback ?: '100vw' );
	} elseif ( $native_auto && $loading !== 'lazy' && ! array_key_exists( 'sizes', $changes ) ) {
		$changes['sizes'] = $fallback ?: ( $srcset ? '100vw' : null );
	}
	return $changes;
}

function url_identity( $url ): ?string {
	if ( ! is_string( $url ) || preg_match( '/[\x00-\x20,]/', $url ) ) {
		return null;
	}
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), [ 'http', 'https' ], true )
		|| empty( $parts['host'] ) || empty( $parts['path'] ) || isset( $parts['user'] ) ) {
		return null;
	}
	return strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . rawurldecode( $parts['path'] );
}

function attachment_inventory( int $id ): array {
	static $cache = [];
	$key = get_current_blog_id() . ':' . $id;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$cache[ $key ] = [];
	$meta = wp_get_attachment_metadata( $id );
	$mime = get_post_mime_type( $id );
	if ( ! is_array( $meta ) || ! is_string( $mime ) || ! str_starts_with( $mime, 'image/' )
		|| in_array( $mime, [ 'image/svg+xml', 'image/gif' ], true ) ) {
		return [];
	}
	$metadata = [ 'full' => $meta ] + (array) ( $meta['sizes'] ?? [] );
	foreach ( $metadata as $name => $entry ) {
		if ( empty( $entry['file'] ) || empty( $entry['width'] ) || empty( $entry['height'] ) ) {
			continue;
		}
		$resolved = wp_get_attachment_image_src( $id, $name );
		$url = $resolved[0] ?? null;
		$identity = url_identity( $url );
		if ( ! $identity || wp_basename( $identity ) !== wp_basename( $entry['file'] )
			|| ( $name !== 'full' && empty( $resolved[3] ) ) ) {
			continue;
		}
		$cache[ $key ][ $name ] = [
			'url' => $url, 'identity' => $identity, 'width' => (int) $entry['width'], 'height' => (int) $entry['height'],
		];
	}
	return $cache[ $key ];
}

function resolve_inventory( \WP_HTML_Tag_Processor $image, string $source ): array {
	static $url_ids = [];
	$identity = url_identity( $source );
	foreach ( tokens( $image->get_attribute( 'class' ) ) as $class ) {
		if ( preg_match( '/^wp-image-([1-9][0-9]*)$/D', $class, $match ) ) {
			$inventory = attachment_inventory( (int) $match[1] );
			if ( in_array( $identity, array_column( $inventory, 'identity' ), true ) ) {
				return $inventory;
			}
		}
	}
	$key = get_current_blog_id() . ':' . $identity;
	if ( ! isset( $url_ids[ $key ] ) ) {
		$source_url = substr( $source, 0, strcspn( $source, '?#' ) );
		$id = attachment_url_to_postid( $source_url );
		if ( ! $id ) {
			// WordPress URL lookup indexes the attachment path, not its intermediate files.
			$parent_url = preg_replace( '/-[1-9][0-9]*x[1-9][0-9]*(?=\.[a-z0-9]+$)/i', '', $source_url );
			$id = $parent_url !== $source_url ? attachment_url_to_postid( $parent_url ) : 0;
		}
		$url_ids[ $key ] = (int) $id;
	}
	$inventory = $url_ids[ $key ] ? attachment_inventory( $url_ids[ $key ] ) : [];
	return in_array( $identity, array_column( $inventory, 'identity' ), true ) ? $inventory : [];
}

function select_sources( array $inventory, array $plan ): ?array {
	$anchor = $inventory[ $plan['size'] ?? 'full' ] ?? null;
	if ( ! $anchor ) {
		return null;
	}
	$limit = $plan['max'] ?? PHP_INT_MAX;
	if ( $plan['size'] !== null ) {
		$limit = min( $limit, $anchor['width'] );
	}
	$candidates = [];
	foreach ( $inventory as $candidate ) {
		if ( $candidate['width'] <= $limit && wp_image_matches_ratio(
			$anchor['width'], $anchor['height'], $candidate['width'], $candidate['height']
		) ) {
			$candidates[ $candidate['width'] ] ??= $candidate;
		}
	}
	if ( ! $candidates ) {
		return null;
	}
	if ( $anchor['width'] <= $limit && $plan['size'] !== null ) {
		$candidates[ $anchor['width'] ] = $anchor;
	}
	ksort( $candidates, SORT_NUMERIC );
	return [ end( $candidates ), $candidates ];
}
