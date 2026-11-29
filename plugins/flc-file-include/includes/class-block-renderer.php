<?php
/**
 * Server-side render callback for the File Include block.
 *
 * render() is WordPress glue. The helpers it uses (resolve_file_path,
 * extract_body, strip_unsafe_markup) have no WordPress dependency beyond
 * wp_basename(), so they are unit tested directly.
 */
class FLC_File_Include_Block_Renderer {

	/**
	 * Elements removed together with their contents before the allowlist
	 * pass. wp_kses() drops disallowed tags but keeps their inner text, which
	 * would otherwise leak raw CSS/JS/etc. into the page as visible text.
	 */
	const STRIP_ELEMENTS = array( 'style', 'script', 'noscript', 'template', 'iframe', 'object', 'embed', 'svg', 'math' );

	/**
	 * Render the block on the front end.
	 *
	 * @param array $attributes Block attributes.
	 * @return string HTML output.
	 */
	public static function render( array $attributes ): string {
		$directory = flc_file_include_get_directory();

		if ( ! is_dir( $directory ) ) {
			return self::editor_error( __( 'No files available. Contact the site administrator.', 'flc-file-include' ) );
		}

		$mode          = isset( $attributes['mode'] ) ? $attributes['mode'] : 'latest';
		$selected_file = isset( $attributes['selectedFile'] ) ? (string) $attributes['selectedFile'] : '';

		if ( 'latest' === $mode ) {
			$files = FLC_File_Include_File_Scanner::get_files( $directory );
			if ( empty( $files ) ) {
				return self::editor_error( __( 'File Include: No HTML files found in the configured directory.', 'flc-file-include' ) );
			}
			$filename = $files[0]['name'];
		} else {
			if ( '' === $selected_file ) {
				return self::editor_error( __( 'File Include: No file selected. Edit this block to choose a file.', 'flc-file-include' ) );
			}
			$filename = $selected_file;
		}

		$real_filepath = self::resolve_file_path( $directory, $filename );

		if ( null === $real_filepath ) {
			return self::editor_error( __( 'File Include: Invalid file path.', 'flc-file-include' ) );
		}

		$html = file_get_contents( $real_filepath ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $html ) {
			return self::editor_error( __( 'File Include: Could not read file.', 'flc-file-include' ) );
		}

		$output = '';

		if ( ! empty( $attributes['showRawLink'] ) ) {
			$relative_dir = ltrim( str_replace( '\\', '/', flc_file_include_get_relative_directory() ), '/' );
			$file_url     = trailingslashit( site_url() ) . $relative_dir . '/' . rawurlencode( wp_basename( $real_filepath ) );
			$output      .= '<p class="flc-file-include-raw-link"><a href="' . esc_url( $file_url ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'View original HTML file', 'flc-file-include' )
				. '</a></p>';
		}

		$output .= '<div class="flc-file-include-content">' . self::sanitize( self::extract_body( $html ) ) . '</div>';

		return $output;
	}

	/**
	 * Resolves a filename to an absolute path inside $directory, or null if
	 * the file is missing, isn't an .html/.htm file, or resolves (e.g. via a
	 * symlink) outside the directory. Any directory components in $filename
	 * are discarded, so only files directly in $directory can be selected.
	 *
	 * @param string $directory Absolute path of the configured directory.
	 * @param string $filename  Filename from the block attributes or scanner.
	 * @return string|null Real path of the file, or null if not allowed.
	 */
	public static function resolve_file_path( string $directory, string $filename ): ?string {
		$filename = wp_basename( $filename );

		if ( '' === $filename || ! FLC_File_Include_File_Scanner::is_html_file( $filename ) ) {
			return null;
		}

		$real_directory = realpath( $directory );
		$real_filepath  = realpath( rtrim( $directory, '/\\' ) . DIRECTORY_SEPARATOR . $filename );

		if (
			false === $real_directory ||
			false === $real_filepath ||
			! is_file( $real_filepath ) ||
			! FLC_File_Include_File_Scanner::is_html_file( $real_filepath ) ||
			strncmp( $real_filepath, $real_directory . DIRECTORY_SEPARATOR, strlen( $real_directory ) + 1 ) !== 0
		) {
			return null;
		}

		return $real_filepath;
	}

	/**
	 * Makes an included HTML fragment safe to inject into the page: removes
	 * dangerous/noisy elements and inline styles, then runs the result
	 * through the same allowlist WordPress applies to post content. This
	 * strips event-handler attributes, javascript: URLs, forms, and any
	 * other markup an untrusted file could use for XSS or defacement.
	 */
	private static function sanitize( string $html ): string {
		return wp_kses_post( self::strip_unsafe_markup( $html ) );
	}

	/**
	 * Removes STRIP_ELEMENTS (with their contents) and all style/on*
	 * attributes from an HTML fragment.
	 *
	 * @param string $html HTML fragment.
	 * @return string Cleaned HTML.
	 */
	public static function strip_unsafe_markup( string $html ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		// Wrap in a full document so DOMDocument has proper context and UTF-8 is preserved.
		$wrapped = '<html><head><meta charset="UTF-8"></head><body><div id="flc-file-include-root">' . $html . '</div></body></html>';

		$dom              = new DOMDocument();
		$previous_errors  = libxml_use_internal_errors( true );
		$dom->loadHTML( $wrapped, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_errors );

		$xpath = new DOMXPath( $dom );

		$element_query = implode( ' | ', array_map( static fn( $tag ) => '//' . $tag, self::STRIP_ELEMENTS ) );
		foreach ( iterator_to_array( $xpath->query( $element_query ) ) as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}

		foreach ( iterator_to_array( $xpath->query( '//@*' ) ) as $attr ) {
			$name = strtolower( $attr->nodeName );
			if ( 'style' === $name || str_starts_with( $name, 'on' ) ) {
				$attr->ownerElement->removeAttributeNode( $attr );
			}
		}

		$root = $dom->getElementById( 'flc-file-include-root' );
		if ( ! $root ) {
			return '';
		}

		$output = '';
		foreach ( $root->childNodes as $child ) {
			$output .= $dom->saveHTML( $child );
		}

		return $output;
	}

	/**
	 * Returns the inner content of <body>, or the input with any <html> and
	 * <head> wrappers removed if there is no <body>.
	 */
	public static function extract_body( string $html ): string {
		if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $html, $matches ) ) {
			return trim( $matches[1] );
		}

		$html = preg_replace( '/<head[^>]*>.*?<\/head>/is', '', $html );
		$html = preg_replace( '/<\/?html[^>]*>/i', '', $html );

		return trim( $html );
	}

	/**
	 * Error messages are shown only to users who can edit posts; visitors
	 * see nothing.
	 */
	private static function editor_error( string $message ): string {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<p class="flc-file-include-error">' . esc_html( $message ) . '</p>';
	}
}
