<?php

/**
 * Minimal stand-ins for the few WordPress functions the tested helpers use.
 * Copied from WordPress core so behavior matches production.
 */
if ( ! function_exists( 'wp_basename' ) ) {
	function wp_basename( $path, $suffix = '' ) {
		return urldecode( basename( str_replace( array( '%2F', '%5C' ), '/', urlencode( $path ) ), $suffix ) );
	}
}

require_once __DIR__ . '/../includes/class-file-scanner.php';
require_once __DIR__ . '/../includes/class-block-renderer.php';
require_once __DIR__ . '/../includes/class-updater.php';
