<?php
/**
 * Reading a sponsorship's blocks, and what is wrong with a creative.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Creative;

/**
 * Creative\read(), problems() and the link checks.
 */
final class CreativeTest extends TestCase {

	/**
	 * A parsed text ad block as Blockstudio saves it.
	 *
	 * @param array<string, string> $fields The text ad's fields.
	 * @return array<string, mixed>
	 */
	private function text_ad( array $fields ): array {
		return [
			'blockName'    => 'freewp-flight/text',
			'attrs'        => [ 'blockstudio' => [ 'attributes' => $fields ] ],
			'innerBlocks'  => [],
			'innerHTML'    => '',
			'innerContent' => [],
		];
	}

	/**
	 * Whitespace between blocks, as parse_blocks() returns it.
	 *
	 * @return array<string, mixed>
	 */
	private function gap(): array {
		return [
			'blockName'    => null,
			'attrs'        => [],
			'innerBlocks'  => [],
			'innerHTML'    => "\n\n",
			'innerContent' => [ "\n\n" ],
		];
	}

	/**
	 * A complete, healthy text ad's fields.
	 *
	 * @return array<string, string>
	 */
	private function good(): array {
		return [
			'sponsored' => 'Kinsta',
			'desc'       => 'Managed WordPress hosting with a free first month.',
			'ctatext'        => 'Try Kinsta free',
			'url'        => 'https://kinsta.com/?ref=freewp',
		];
	}

	public function test_one_text_ad_is_a_standard_creative(): void {
		$creative = Creative\read( [ $this->gap(), $this->text_ad( $this->good() ), $this->gap() ] );

		$this->assertSame( 'standard', $creative['kind'] );
		$this->assertSame( 'text', $creative['format'] );
		$this->assertSame( $this->good(), $creative['fields'] );
		$this->assertSame( [], Creative\problems( $creative ) );
	}

	public function test_fields_are_trimmed_and_missing_ones_empty(): void {
		$creative = Creative\read( [ $this->text_ad( [ 'sponsored' => '  Kinsta ' ] ) ] );

		$this->assertSame( [ 'sponsored' => 'Kinsta', 'desc' => '', 'ctatext' => '', 'url' => '' ], $creative['fields'] );
	}

	public function test_attributes_saved_without_blockstudio_wrapper_still_read(): void {
		$block          = $this->text_ad( [] );
		$block['attrs'] = $this->good();

		$this->assertSame( $this->good(), Creative\read( [ $block ] )['fields'] );
	}

	public function test_empty_and_custom_canvases(): void {
		$this->assertSame( 'empty', Creative\read( [] )['kind'] );
		$this->assertSame( 'empty', Creative\read( [ $this->gap() ] )['kind'] );
		$this->assertSame( 'custom', Creative\read( [ $this->text_ad( $this->good() ), $this->text_ad( $this->good() ) ] )['kind'] );

		$paragraph = [
			'blockName'    => 'core/paragraph',
			'attrs'        => [],
			'innerBlocks'  => [],
			'innerHTML'    => '<p>Hi</p>',
			'innerContent' => [ '<p>Hi</p>' ],
		];
		$this->assertSame( 'custom', Creative\read( [ $paragraph ] )['kind'] );

		$this->assertStringContainsString( 'empty', Creative\problems( Creative\read( [] ) )[0] );
		$this->assertStringContainsString( 'custom creative', Creative\problems( Creative\read( [ $paragraph ] ) )[0] );
	}

	public function test_every_empty_field_is_named(): void {
		$problems = Creative\problems( Creative\read( [ $this->text_ad( [] ) ] ) );

		$this->assertSame( [ 'Sponsored by is empty.', 'Description is empty.', 'Call to action is empty.', 'Link is empty.' ], $problems );
	}

	public function test_fields_over_their_limits_are_named_never_cut(): void {
		$fields         = $this->good();
		$fields['desc'] = str_repeat( 'é', 141 );
		$creative       = Creative\read( [ $this->text_ad( $fields ) ] );

		$this->assertSame( str_repeat( 'é', 141 ), $creative['fields']['desc'] );
		$this->assertSame( [ 'Description is longer than its 140 characters.' ], Creative\problems( $creative ) );

		$fields['desc'] = str_repeat( 'é', 140 );
		$this->assertSame( [], Creative\problems( Creative\read( [ $this->text_ad( $fields ) ] ) ) );
	}

	public function test_a_link_that_is_not_a_web_address_is_named(): void {
		foreach ( [ 'javascript:alert(1)', 'kinsta.com', 'mailto:hi@kinsta.com', 'https://' ] as $url ) {
			$fields        = $this->good();
			$fields['url'] = $url;
			$problems      = Creative\problems( Creative\read( [ $this->text_ad( $fields ) ] ) );

			$this->assertCount( 1, $problems, $url );
			$this->assertStringContainsString( $url, $problems[0] );
		}
	}

	public function test_vague_link_words(): void {
		foreach ( [ 'Click here', 'click here!', 'Learn more…', 'HERE', 'Read  more' ] as $words ) {
			$this->assertTrue( Creative\is_vague( $words ), $words );
		}
		foreach ( [ 'Try Kinsta free', 'Get the plugin', 'Read the guide' ] as $words ) {
			$this->assertFalse( Creative\is_vague( $words ), $words );
		}
	}

	public function test_web_addresses(): void {
		$this->assertTrue( Creative\is_web_address( 'https://kinsta.com/' ) );
		$this->assertTrue( Creative\is_web_address( 'http://example.org/a?b=c&utm_source=freewp' ) );
		$this->assertFalse( Creative\is_web_address( 'https://localhost' ) );
		$this->assertFalse( Creative\is_web_address( 'ftp://kinsta.com/' ) );
	}
}
