<?php
/**
 * Updates this plugin from GitHub Releases instead of WordPress.org.
 *
 * Releases are published by .github/workflows/release.yml in
 * https://github.com/cbredesen/citrus-pca: each is tagged
 * "<slug>-v<x.y.z>" and carries the plugin zip as "<slug>-<x.y.z>.zip".
 *
 * WordPress (5.8+) sends the update check for any plugin whose
 * "Update URI" header is on github.com through the
 * update_plugins_github.com filter; this class answers it for its own
 * plugin only, and supplies the "View details" popup via plugins_api.
 *
 * Every plugin in this repo ships an identical copy of this file apart
 * from the class name (CI enforces this), so edit all copies together.
 * select_release() is pure PHP and unit tested; the rest is WordPress glue.
 */
class FLC_Anniversaries_Updater {

	const REPO = 'cbredesen/citrus-pca';

	/** How long a successful release lookup is cached (6 hours). */
	const CACHE_TTL = 21600;

	/** How long to wait before retrying after a failed lookup (1 hour). */
	const ERROR_TTL = 3600;

	private string $basename;
	private string $slug;
	private string $name;
	private string $version;

	/**
	 * @param string $plugin_file Absolute path of the plugin's main file (__FILE__).
	 * @param string $name        Plugin display name.
	 * @param string $version     Installed version.
	 */
	public function __construct( string $plugin_file, string $name, string $version ) {
		$this->basename = plugin_basename( $plugin_file );
		$this->slug     = dirname( $this->basename );
		$this->name     = $name;
		$this->version  = $version;
	}

	public function register(): void {
		add_filter( 'update_plugins_github.com', array( $this, 'check_update' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
	}

	/**
	 * @param array|false $update      Update data from earlier filters, or false.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin basename being checked.
	 * @return array|false
	 */
	public function check_update( $update, $plugin_data, $plugin_file ) {
		if ( $plugin_file !== $this->basename ) {
			return $update;
		}

		$release = $this->latest_release();

		// WordPress compares 'version' with the installed version and only
		// offers the update (or auto-updates) when it is newer. With no
		// release found, report the installed version anyway: WordPress only
		// enables the plugin's auto-update toggle when it gets update info
		// here, whether or not an update is available.
		return array(
			'id'      => $plugin_data['UpdateURI'] ?? '',
			'slug'    => $this->slug,
			'plugin'  => $this->basename,
			'version' => $release['version'] ?? $this->version,
			'url'     => $release['url'] ?? 'https://github.com/' . self::REPO . '/releases',
			'package' => $release['package'] ?? '',
		);
	}

	/**
	 * Supplies the "View version x.y.z details" popup.
	 *
	 * @param false|object|array $result
	 * @param string             $action
	 * @param object             $args
	 * @return false|object|array
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || $args->slug !== $this->slug ) {
			return $result;
		}

		$release = $this->latest_release();
		if ( null === $release ) {
			return $result;
		}

		return (object) array(
			'name'          => $this->name,
			'slug'          => $this->slug,
			'version'       => $release['version'],
			'homepage'      => $release['url'],
			'download_link' => $release['package'],
			'last_updated'  => $release['published'],
			'sections'      => array(
				'changelog' => wpautop( esc_html( $release['notes'] ) ),
			),
		);
	}

	/**
	 * Newest published release for this plugin, cached in a site transient.
	 * Clicking "Check again" on Dashboard > Updates bypasses the cache.
	 *
	 * @return array{version: string, package: string, url: string, notes: string, published: string}|null
	 */
	private function latest_release(): ?array {
		$cache_key = str_replace( '-', '_', $this->slug ) . '_update_release';
		$cached    = get_site_transient( $cache_key );

		$force = is_admin() && isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $force && is_array( $cached ) && array_key_exists( 'release', $cached ) ) {
			return $cached['release'];
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases?per_page=100',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					// GitHub requires a User-Agent; this one avoids sending the site URL.
					'User-Agent' => $this->slug . '/' . $this->version,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			// Back off for an hour rather than retrying on every check (GitHub
			// rate-limits unauthenticated requests). On a forced check the
			// still-cached release, if any, keeps being served.
			$previous = is_array( $cached ) && array_key_exists( 'release', $cached ) ? $cached['release'] : null;
			set_site_transient( $cache_key, array( 'release' => $previous ), self::ERROR_TTL );
			return $previous;
		}

		$releases = json_decode( wp_remote_retrieve_body( $response ), true );
		$release  = self::select_release( is_array( $releases ) ? $releases : array(), $this->slug );

		set_site_transient( $cache_key, array( 'release' => $release ), self::CACHE_TTL );

		return $release;
	}

	/**
	 * Picks the highest-versioned published (non-draft, non-prerelease)
	 * release tagged "<slug>-v<x.y.z>" that has a "<slug>-<x.y.z>.zip" asset
	 * hosted on this repository's releases.
	 *
	 * @param array  $releases Decoded response of GET /repos/{owner}/{repo}/releases.
	 * @param string $slug     Plugin directory name, e.g. "flc-anniversaries".
	 * @return array{version: string, package: string, url: string, notes: string, published: string}|null
	 */
	public static function select_release( array $releases, string $slug ): ?array {
		$tag_pattern    = '/^' . preg_quote( $slug, '/' ) . '-v(\d+\.\d+\.\d+)$/';
		$download_base  = 'https://github.com/' . self::REPO . '/releases/download/';
		$release_prefix = 'https://github.com/' . self::REPO . '/releases/';
		$best           = null;

		foreach ( $releases as $release ) {
			if ( ! is_array( $release ) || ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) {
				continue;
			}

			if ( ! preg_match( $tag_pattern, (string) ( $release['tag_name'] ?? '' ), $matches ) ) {
				continue;
			}
			$version = $matches[1];

			$package = null;
			foreach ( (array) ( $release['assets'] ?? array() ) as $asset ) {
				if (
					is_array( $asset ) &&
					( $asset['name'] ?? '' ) === "$slug-$version.zip" &&
					( $asset['state'] ?? 'uploaded' ) === 'uploaded' &&
					str_starts_with( (string) ( $asset['browser_download_url'] ?? '' ), $download_base )
				) {
					$package = $asset['browser_download_url'];
					break;
				}
			}

			if ( null === $package ) {
				continue;
			}

			if ( null === $best || version_compare( $version, $best['version'], '>' ) ) {
				$url  = (string) ( $release['html_url'] ?? '' );
				$best = array(
					'version'   => $version,
					'package'   => $package,
					'url'       => str_starts_with( $url, $release_prefix ) ? $url : 'https://github.com/' . self::REPO . '/releases',
					'notes'     => (string) ( $release['body'] ?? '' ),
					'published' => (string) ( $release['published_at'] ?? '' ),
				);
			}
		}

		return $best;
	}
}
