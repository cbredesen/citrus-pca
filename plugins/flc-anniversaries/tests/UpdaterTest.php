<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests the release-selection logic shared by every plugin's updater.
 * Identical in each plugin apart from the class name (CI enforces this).
 */
class UpdaterTest extends TestCase {

	private const SLUG = 'flc-example';
	private const BASE = 'https://github.com/cbredesen/citrus-pca/releases';

	private static function release( string $tag, array $overrides = array(), ?array $assets = null ): array {
		$version = preg_replace( '/^.*-v/', '', $tag );
		return array_merge(
			array(
				'tag_name'     => $tag,
				'draft'        => false,
				'prerelease'   => false,
				'html_url'     => self::BASE . "/tag/$tag",
				'body'         => "Notes for $tag",
				'published_at' => '2026-11-29T00:00:00Z',
				'assets'       => $assets ?? array(
					array(
						'name'                 => self::SLUG . "-$version.zip",
						'state'                => 'uploaded',
						'browser_download_url' => self::BASE . "/download/$tag/" . self::SLUG . "-$version.zip",
					),
				),
			),
			$overrides
		);
	}

	private static function select( array $releases ): ?array {
		return FLC_Anniversaries_Updater::select_release( $releases, self::SLUG );
	}

	public function test_picks_highest_version_regardless_of_order(): void {
		$best = self::select(
			array(
				self::release( 'flc-example-v1.9.0' ),
				self::release( 'flc-example-v1.10.0' ),
				self::release( 'flc-example-v1.2.3' ),
			)
		);

		$this->assertSame( '1.10.0', $best['version'] );
		$this->assertSame( self::BASE . '/download/flc-example-v1.10.0/flc-example-1.10.0.zip', $best['package'] );
		$this->assertSame( self::BASE . '/tag/flc-example-v1.10.0', $best['url'] );
		$this->assertSame( 'Notes for flc-example-v1.10.0', $best['notes'] );
	}

	public function test_ignores_other_plugins_releases(): void {
		$best = self::select(
			array(
				self::release( 'flc-example-v1.0.0' ),
				self::release( 'flc-example-other-v9.0.0' ),
				self::release( 'flc-other-v9.0.0' ),
			)
		);

		$this->assertSame( '1.0.0', $best['version'] );
	}

	public function test_ignores_drafts_prereleases_and_malformed_tags(): void {
		$best = self::select(
			array(
				self::release( 'flc-example-v1.0.0' ),
				self::release( 'flc-example-v2.0.0', array( 'draft' => true ) ),
				self::release( 'flc-example-v3.0.0', array( 'prerelease' => true ) ),
				self::release( 'flc-example-v4.0' ),
				self::release( 'flc-example-v5.0.0-beta' ),
				self::release( 'v6.0.0' ),
				'not-an-array',
			)
		);

		$this->assertSame( '1.0.0', $best['version'] );
	}

	public function test_requires_a_matching_uploaded_zip_from_this_repo(): void {
		$tag  = 'flc-example-v2.0.0';
		$zip  = 'flc-example-2.0.0.zip';
		$best = self::select(
			array(
				self::release( 'flc-example-v1.0.0' ),
				self::release( 'flc-example-v2.0.0', array(), array() ), // no assets
				self::release( 'flc-example-v2.1.0', array(), array( array( 'name' => 'flc-example-2.0.0.zip', 'state' => 'uploaded', 'browser_download_url' => self::BASE . "/download/$tag/$zip" ) ) ), // wrong version in name
				self::release( 'flc-example-v2.2.0', array(), array( array( 'name' => 'flc-example-2.2.0.zip', 'state' => 'starter', 'browser_download_url' => self::BASE . '/download/flc-example-v2.2.0/flc-example-2.2.0.zip' ) ) ), // upload incomplete
				self::release( 'flc-example-v2.3.0', array(), array( array( 'name' => 'flc-example-2.3.0.zip', 'state' => 'uploaded', 'browser_download_url' => 'https://evil.example/flc-example-2.3.0.zip' ) ) ), // off-site URL
				self::release( 'flc-example-v2.4.0', array(), array( array( 'name' => 'flc-example-2.4.0.zip', 'state' => 'uploaded', 'browser_download_url' => 'https://github.com/someone-else/repo/releases/download/x/flc-example-2.4.0.zip' ) ) ), // other repo
			)
		);

		$this->assertSame( '1.0.0', $best['version'] );
	}

	public function test_untrusted_release_page_url_falls_back_to_releases_list(): void {
		$best = self::select( array( self::release( 'flc-example-v1.0.0', array( 'html_url' => 'javascript:alert(1)' ) ) ) );

		$this->assertSame( self::BASE, $best['url'] );
	}

	public function test_no_matching_release_returns_null(): void {
		$this->assertNull( self::select( array() ) );
		$this->assertNull( self::select( array( self::release( 'flc-other-v1.0.0' ) ) ) );
	}
}
