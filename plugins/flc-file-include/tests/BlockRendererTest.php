<?php

use PHPUnit\Framework\TestCase;

class BlockRendererTest extends TestCase {

	private string $root;
	private string $dir;

	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/flc-file-include-renderer-' . bin2hex( random_bytes( 4 ) );
		$this->dir  = "$this->root/html-files";
		mkdir( $this->dir, 0777, true );
		file_put_contents( "$this->dir/results.html", '<p>ok</p>' );
		file_put_contents( "$this->dir/secret.php", '<?php // secret' );
		file_put_contents( "$this->root/outside.html", '<p>outside</p>' );
	}

	protected function tearDown(): void {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $f ) {
			$f->isDir() && ! $f->isLink() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
		}
		rmdir( $this->root );
	}

	// --- resolve_file_path -------------------------------------------------

	public function test_resolves_html_file_in_directory(): void {
		$this->assertSame( realpath( "$this->dir/results.html" ), FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, 'results.html' ) );
	}

	public function test_rejects_non_html_file(): void {
		$this->assertNull( FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, 'secret.php' ) );
	}

	public function test_rejects_missing_or_empty_filename(): void {
		$this->assertNull( FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, 'missing.html' ) );
		$this->assertNull( FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, '' ) );
	}

	public function test_path_traversal_is_neutralized(): void {
		// Directory components are stripped, so this looks for html-files/outside.html, which doesn't exist.
		$this->assertNull( FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, '../outside.html' ) );
		$this->assertNull( FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, '..\\outside.html' ) );
		$this->assertSame( realpath( "$this->dir/results.html" ), FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, '/etc/../results.html' ) );
	}

	public function test_rejects_symlink_pointing_outside_directory(): void {
		symlink( "$this->root/outside.html", "$this->dir/link.html" );
		$this->assertNull( FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, 'link.html' ) );
	}

	public function test_rejects_html_symlink_to_non_html_file(): void {
		symlink( "$this->dir/secret.php", "$this->dir/secret.html" );
		$this->assertNull( FLC_File_Include_Block_Renderer::resolve_file_path( $this->dir, 'secret.html' ) );
	}

	// --- extract_body --------------------------------------------------------

	public function test_extract_body_returns_inner_body(): void {
		$html = '<html><head><title>T</title></head><BODY class="x"><p>Hi</p></BODY></html>';
		$this->assertSame( '<p>Hi</p>', FLC_File_Include_Block_Renderer::extract_body( $html ) );
	}

	public function test_extract_body_without_body_strips_wrappers(): void {
		$html = '<html><head><title>T</title></head><p>Hi</p></html>';
		$this->assertSame( '<p>Hi</p>', FLC_File_Include_Block_Renderer::extract_body( $html ) );
	}

	public function test_extract_body_passes_fragment_through(): void {
		$this->assertSame( '<p>Hi</p>', FLC_File_Include_Block_Renderer::extract_body( "  <p>Hi</p>\n" ) );
	}

	// --- strip_unsafe_markup -------------------------------------------------

	public function test_removes_script_style_and_embedded_elements_with_their_content(): void {
		$html = '<p>keep</p><script>alert(1)</script><style>p{color:red}</style>'
			. '<noscript>ns</noscript><iframe src="https://evil.test">if</iframe>'
			. '<object data="x">obj</object><embed src="x"><svg><script>alert(2)</script></svg>'
			. '<template><img src=x onerror=alert(3)></template>';

		$out = FLC_File_Include_Block_Renderer::strip_unsafe_markup( $html );

		$this->assertSame( '<p>keep</p>', $out );
	}

	public function test_removes_style_and_event_handler_attributes(): void {
		$html = '<td class="c" style="color:red" onclick="x()" ONMOUSEOVER="y()" align="left">v</td>';

		$out = FLC_File_Include_Block_Renderer::strip_unsafe_markup( '<table><tr>' . $html . '</tr></table>' );

		$this->assertStringContainsString( 'class="c"', $out );
		$this->assertStringContainsString( 'align="left"', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'style=', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'onclick', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'onmouseover', $out );
	}

	public function test_empty_input_is_returned_unchanged(): void {
		$this->assertSame( '', FLC_File_Include_Block_Renderer::strip_unsafe_markup( '' ) );
		$this->assertSame( "  \n", FLC_File_Include_Block_Renderer::strip_unsafe_markup( "  \n" ) );
	}

	public function test_axware_fixture_keeps_results_table_and_drops_styles(): void {
		$html = file_get_contents( __DIR__ . '/fixtures/axware-results.html' );

		$out = FLC_File_Include_Block_Renderer::strip_unsafe_markup( FLC_File_Include_Block_Renderer::extract_body( $html ) );

		$this->assertStringNotContainsStringIgnoringCase( '<style', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'style=', $out );
		$this->assertStringNotContainsString( '.rowhigh', $out ); // CSS text must not leak as visible text.
		$this->assertSame( substr_count( strtolower( $html ), '<table' ), substr_count( $out, '<table' ) );
		$this->assertSame( substr_count( strtolower( $html ), '<td' ), substr_count( $out, '<td' ) );
	}
}
