<?php
/**
 * How a site learns of a new release.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Updates;

/**
 * Updates\feed() and from_releases(), and the files scripts/update-feed.php writes.
 */
final class UpdatesTest extends TestCase {

	/**
	 * Folders to delete.
	 *
	 * @var list<string>
	 */
	private array $folders = [];

	protected function tearDown(): void {
		foreach ( $this->folders as $folder ) {
			exec( 'rm -rf ' . escapeshellarg( $folder ) );
		}
		parent::tearDown();
	}

	/**
	 * A folder that holds these files.
	 *
	 * @param list<string> $files Paths in it.
	 */
	private function folder( array $files ): string {
		$folder          = sys_get_temp_dir() . '/flight-updates-' . uniqid();
		$this->folders[] = $folder;
		mkdir( $folder );
		foreach ( $files as $file ) {
			@mkdir( dirname( $folder . '/' . $file ), 0777, true );
			touch( $folder . '/' . $file );
		}
		return $folder;
	}

	public function test_each_download_reads_its_own_file(): void {
		$latest = 'https://github.com/webmultipliers/freewp-flight/releases/latest/download/';

		$this->assertSame( $latest . 'freewp-flight.json', Updates\feed( false ) );
		$this->assertSame( $latest . 'freewp-flight-bundled.json', Updates\feed( true ) );
	}

	public function test_only_a_release_zip_is_updated_from_releases(): void {
		$this->assertTrue( Updates\from_releases( $this->folder( [ 'vendor/autoload.php' ] ) ) );
		$this->assertFalse( Updates\from_releases( $this->folder( [ 'freewp-flight.php' ] ) ), 'Deployed from the repository.' );
		$this->assertFalse( Updates\from_releases( $this->folder( [ 'vendor/autoload.php', '.git/HEAD' ] ) ), 'A checkout with its tools installed.' );
		$this->assertFalse( Updates\from_releases( $this->folder( [ 'vendor/autoload.php', '.git' ] ) ), 'A Git worktree or submodule.' );
	}

	public function test_the_file_beside_a_zip_describes_that_zip(): void {
		$root = dirname( __DIR__, 2 );
		foreach ( [ 'freewp-flight', 'freewp-flight-bundled' ] as $zip ) {
			$json = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $root . '/scripts/update-feed.php' ) . ' ' . escapeshellarg( $root ) . " {$zip} '2026-12-22 04:00:00'" );
			$feed = json_decode( (string) $json, true );

			$version = \Freewp\Flight\VERSION;
			$this->assertIsArray( $feed );
			$this->assertSame( $version, $feed['version'] );
			$this->assertSame( "https://github.com/webmultipliers/freewp-flight/releases/download/v{$version}/{$zip}.zip", $feed['download_url'] );
			$this->assertSame( 'freewp-flight', $feed['slug'], 'Both downloads are the same plugin.' );
			$this->assertSame( '8.2', $feed['requires_php'] );
			$this->assertSame( '2026-12-22 04:00:00', $feed['last_updated'] );
		}
	}
}
