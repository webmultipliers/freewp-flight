<?php
/**
 * Offering a GitHub release as an update.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use Freewp\Flight\Updates;

/**
 * Updates\version(), package(), offer() and details().
 */
final class UpdatesTest extends TestCase {

	private const ZIP = 'https://github.com/webmultipliers/freewp-flight/releases/download/v0.21.0/freewp-flight.zip';

	/**
	 * A release as GitHub's API describes it.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed>
	 */
	private function release( array $changes = [] ): array {
		return array_merge(
			[
				'tag_name'   => 'v0.21.0',
				'html_url'   => 'https://github.com/webmultipliers/freewp-flight/releases/tag/v0.21.0',
				'draft'      => false,
				'prerelease' => false,
				'body'       => "Flight 0.21.0.\n\n- <b>Bold</b> claim",
				'assets'     => [
					[
						'name'                 => 'freewp-flight.zip.sha256',
						'browser_download_url' => 'https://github.com/webmultipliers/freewp-flight/releases/download/v0.21.0/freewp-flight.zip.sha256',
					],
					[
						'name'                 => 'freewp-flight.zip',
						'browser_download_url' => self::ZIP,
					],
				],
			],
			$changes
		);
	}

	public function test_a_newer_release_is_offered(): void {
		$this->assertSame(
			[
				'slug'    => 'freewp-flight',
				'version' => '0.21.0',
				'url'     => 'https://github.com/webmultipliers/freewp-flight/releases/tag/v0.21.0',
				'package' => self::ZIP,
			],
			Updates\offer( $this->release(), '0.20.0', 'freewp-flight' )
		);
	}

	public function test_the_same_or_an_older_release_is_not(): void {
		$this->assertSame( [], Updates\offer( $this->release(), '0.21.0', 'freewp-flight' ) );
		$this->assertSame( [], Updates\offer( $this->release(), '0.22.1', 'freewp-flight' ) );
	}

	public function test_drafts_prereleases_and_odd_tags_are_not(): void {
		$this->assertSame( [], Updates\offer( $this->release( [ 'draft' => true ] ), '0.20.0', 'freewp-flight' ) );
		$this->assertSame( [], Updates\offer( $this->release( [ 'prerelease' => true ] ), '0.20.0', 'freewp-flight' ) );
		foreach ( [ '0.21.0-beta.1', 'latest', '', 'v0.21', 'v0.21.0 ' ] as $tag ) {
			$this->assertSame( '', Updates\version( $this->release( [ 'tag_name' => $tag ] ) ), $tag );
		}
		$this->assertSame( '0.21.0', Updates\version( $this->release( [ 'tag_name' => '0.21.0' ] ) ), 'A tag without the v.' );
		$this->assertSame( [], Updates\offer( [], '0.20.0', 'freewp-flight' ), 'A release that could not be read.' );
	}

	public function test_only_this_repositorys_zip_is_installed(): void {
		$elsewhere = [
			'https://github.com/someone/freewp-flight/releases/download/v0.21.0/freewp-flight.zip',
			'https://github.com/webmultipliers/freewp-flight/releases/download/v0.21.0/other.zip',
			'http://github.com/webmultipliers/freewp-flight/releases/download/v0.21.0/freewp-flight.zip',
			'https://github.com.evil.example/webmultipliers/freewp-flight/releases/download/v0.21.0/freewp-flight.zip',
		];
		foreach ( $elsewhere as $url ) {
			$release = $this->release( [ 'assets' => [ [ 'name' => 'freewp-flight.zip', 'browser_download_url' => $url ] ] ] );
			$this->assertSame( '', Updates\package( $release ), $url );
			$this->assertSame( [], Updates\offer( $release, '0.20.0', 'freewp-flight' ), $url );
		}
		$this->assertSame( [], Updates\offer( $this->release( [ 'assets' => [] ] ), '0.20.0', 'freewp-flight' ), 'No zip.' );
	}

	public function test_a_release_page_elsewhere_falls_back_to_the_repository(): void {
		$offer = Updates\offer( $this->release( [ 'html_url' => 'https://evil.example/' ] ), '0.20.0', 'freewp-flight' );
		$this->assertSame( 'https://github.com/webmultipliers/freewp-flight', $offer['url'] ?? '' );
	}

	public function test_details_show_the_notes_as_text(): void {
		Functions\when( 'esc_html' )->alias( static fn ( string $text ): string => htmlspecialchars( $text, ENT_QUOTES ) );

		$details = Updates\details( $this->release(), 'freewp-flight' );

		$this->assertSame( '0.21.0', $details['version'] ?? '' );
		$this->assertSame( self::ZIP, $details['download_link'] ?? '' );
		$this->assertStringContainsString( '&lt;b&gt;Bold&lt;/b&gt;', $details['sections']['changelog'] ?? '' );
		$this->assertSame( [], Updates\details( $this->release( [ 'prerelease' => true ] ), 'freewp-flight' ) );
	}
}
