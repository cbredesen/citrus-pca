<?php

use PHPUnit\Framework\TestCase;

class FileScannerTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/flc-file-include-scanner-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir );
	}

	protected function tearDown(): void {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $f ) {
			$f->isDir() && ! $f->isLink() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
		}
		rmdir( $this->dir );
	}

	private function make( string $name, int $mtime ): void {
		file_put_contents( "$this->dir/$name", '<p>x</p>' );
		touch( "$this->dir/$name", $mtime );
	}

	public function test_returns_html_files_newest_first(): void {
		$this->make( 'old.html', 1000 );
		$this->make( 'newest.htm', 3000 );
		$this->make( 'middle.HTML', 2000 );

		$names = array_column( FLC_File_Include_File_Scanner::get_files( $this->dir ), 'name' );

		$this->assertSame( [ 'newest.htm', 'middle.HTML', 'old.html' ], $names );
	}

	public function test_ignores_non_html_files_and_subdirectories(): void {
		$this->make( 'page.html', 1000 );
		$this->make( 'notes.txt', 2000 );
		$this->make( 'script.php', 3000 );
		$this->make( 'page.html.bak', 4000 );
		mkdir( "$this->dir/sub.html" );

		$names = array_column( FLC_File_Include_File_Scanner::get_files( $this->dir ), 'name' );

		$this->assertSame( [ 'page.html' ], $names );
	}

	public function test_missing_directory_returns_empty(): void {
		$this->assertSame( [], FLC_File_Include_File_Scanner::get_files( "$this->dir/nope" ) );
		$this->assertSame( [], FLC_File_Include_File_Scanner::get_files( '' ) );
	}

	public function test_is_html_file(): void {
		$this->assertTrue( FLC_File_Include_File_Scanner::is_html_file( 'a.html' ) );
		$this->assertTrue( FLC_File_Include_File_Scanner::is_html_file( '/x/y/A.HTM' ) );
		$this->assertFalse( FLC_File_Include_File_Scanner::is_html_file( 'wp-config.php' ) );
		$this->assertFalse( FLC_File_Include_File_Scanner::is_html_file( 'a.html.php' ) );
		$this->assertFalse( FLC_File_Include_File_Scanner::is_html_file( 'html' ) );
	}
}
