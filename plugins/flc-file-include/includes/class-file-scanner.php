<?php
/**
 * Scans the configured directory for HTML files.
 */
class FLC_File_Include_File_Scanner {

	/**
	 * Returns an array of HTML files in the configured directory,
	 * sorted by modification time descending (newest first).
	 *
	 * @param string $directory Absolute path to directory.
	 * @return array[] Each element has 'name' and 'modified' keys.
	 */
	public static function get_files( string $directory ): array {
		if ( empty( $directory ) || ! is_dir( $directory ) || ! is_readable( $directory ) ) {
			return array();
		}

		$files = array();

		foreach ( new DirectoryIterator( $directory ) as $file_info ) {
			if ( $file_info->isDot() || ! $file_info->isFile() ) {
				continue;
			}
			if ( ! self::is_html_file( $file_info->getFilename() ) ) {
				continue;
			}
			$files[] = array(
				'name'     => $file_info->getFilename(),
				'modified' => $file_info->getMTime(),
			);
		}

		usort( $files, static fn( $a, $b ) => $b['modified'] <=> $a['modified'] );

		return $files;
	}

	/**
	 * Whether a filename or path has an .html/.htm extension (case-insensitive).
	 */
	public static function is_html_file( string $path ): bool {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return in_array( $ext, array( 'html', 'htm' ), true );
	}

	/**
	 * REST API callback to list files in the configured directory.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_get_files() {
		$directory = flc_file_include_get_directory();
		$files     = self::get_files( $directory );
		return rest_ensure_response( $files );
	}
}
