<?php
/**
 * Reading a creative's blocks, and what is wrong with a creative.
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
			'sponsored' => 'Northwind',
			'desc'       => 'Managed WordPress hosting with a free first month.',
			'ctatext'        => 'Try Northwind free',
			'url'        => 'https://northwind.example/?ref=freewp',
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
		$creative = Creative\read( [ $this->text_ad( [ 'sponsored' => '  Northwind ' ] ) ] );

		$this->assertSame( [ 'sponsored' => 'Northwind', 'desc' => '', 'ctatext' => '', 'url' => '' ], $creative['fields'] );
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
		$this->assertSame( 'custom', Creative\read( [ $paragraph ] )['format'] );
		$this->assertSame( [], Creative\problems( Creative\read( [ $paragraph ] ) ) );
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
		foreach ( [ 'javascript:alert(1)', 'northwind.example', 'mailto:hi@northwind.example', 'https://' ] as $url ) {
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
		foreach ( [ 'Try Northwind free', 'Get the plugin', 'Read the guide' ] as $words ) {
			$this->assertFalse( Creative\is_vague( $words ), $words );
		}
	}

	/**
	 * A complete image ad's fields, and its images as of_post() finds them.
	 *
	 * @return array{kind: string, format: string, fields: array<string, string>, images: array<string, array{src: string, width: int, height: int, alt: string}>}
	 */
	private function image_ad(): array {
		return [
			'kind'   => 'standard',
			'format' => 'image',
			'fields' => [
				'sponsored' => 'Northwind',
				'title'     => 'Managed WordPress hosting, first month free',
				'desc'      => '',
				'ctatext'   => 'Try Northwind free',
				'url'       => 'https://northwind.example/',
				'img'       => '41',
				'icon'      => '',
			],
			'images' => [
				'img' => [
					'src'    => 'https://site.example/wp-content/uploads/northwind.png',
					'width'  => 1200,
					'height' => 628,
					'alt'    => 'The Northwind dashboard',
				],
			],
		];
	}

	public function test_one_image_ad_is_a_standard_creative_with_its_image_ids(): void {
		$block              = $this->text_ad( [] );
		$block['blockName'] = 'freewp-flight/image';
		$block['attrs']     = [
			'blockstudio' => [
				'attributes' => [
					'sponsored' => 'Northwind',
					'img'       => 41,
					'icon'      => [ 'ID' => 7 ],
				],
			],
		];
		$creative           = Creative\read( [ $block ] );

		$this->assertSame( 'standard', $creative['kind'] );
		$this->assertSame( 'image', $creative['format'] );
		$this->assertSame( '41', $creative['fields']['img'] );
		$this->assertSame( '7', $creative['fields']['icon'] );
		$this->assertSame( '', $creative['fields']['title'] );
	}

	public function test_an_image_ad_may_go_without_a_description_and_an_icon(): void {
		$this->assertSame( [], Creative\problems( $this->image_ad() ) );

		$empty           = $this->image_ad();
		$empty['fields'] = array_map( fn(): string => '', $empty['fields'] );
		$empty['images'] = [];
		$this->assertSame( [ 'Sponsored by is empty.', 'Title is empty.', 'Call to action is empty.', 'Link is empty.', 'Main image is empty.' ], Creative\problems( $empty ) );
	}

	public function test_image_problems_are_warnings_about_the_library_the_shape_and_the_words(): void {
		$creative                   = $this->image_ad();
		$creative['fields']['icon'] = '9';
		$creative['images']['img']  = [
			'src'    => 'https://site.example/wp-content/uploads/northwind.png',
			'width'  => 1200,
			'height' => 800,
			'alt'    => '',
		];
		$problems                   = Creative\problems( $creative );

		$this->assertCount( 3, $problems );
		$this->assertStringContainsString( 'The main image is 1.5 to 1', $problems[0] );
		$this->assertStringContainsString( 'alternative text', $problems[1] );
		$this->assertStringContainsString( "Icon isn't an image in the media library", $problems[2] );

		// Close enough to IAB's shape passes: 1200 by 630 is the common share size.
		$creative['images']['img']['height'] = 630;
		$creative['images']['img']['alt']    = 'The Northwind dashboard';
		$creative['images']['icon']          = [
			'src'    => 'https://site.example/wp-content/uploads/k.png',
			'width'  => 300,
			'height' => 300,
			'alt'    => '',
		];
		$this->assertSame( [], Creative\problems( $creative ) );

		// read() alone can't look in the library, so it never says an image is gone.
		$read = $creative;
		unset( $read['images'] );
		$this->assertSame( [], Creative\problems( $read ) );
	}

	public function test_image_ids_from_every_shape_a_files_field_saves(): void {
		$this->assertSame( 41, Creative\image_id( 41 ) );
		$this->assertSame( 41, Creative\image_id( '41' ) );
		$this->assertSame( 41, Creative\image_id( [ 'ID' => 41 ] ) );
		$this->assertSame( 41, Creative\image_id( [ 'id' => '41' ] ) );
		$this->assertSame( 41, Creative\image_id( [ [ 'id' => 41 ] ] ) );
		$this->assertSame( 41, Creative\image_id( [ 41 ] ) );
		$this->assertSame( 0, Creative\image_id( 0 ) );
		$this->assertSame( 0, Creative\image_id( 'https://x.com/a.png' ) );
		$this->assertSame( 0, Creative\image_id( null ) );
	}

	public function test_what_is_served_leaves_out_empty_fields_image_ids_and_bad_links(): void {
		$this->assertSame(
			[
				'sponsored' => 'Northwind',
				'title'     => 'Managed WordPress hosting, first month free',
				'ctatext'   => 'Try Northwind free',
				'url'       => 'https://northwind.example/',
			],
			Creative\served( $this->image_ad()['fields'] )
		);
		$this->assertSame( [ 'sponsored' => 'Northwind' ], Creative\served( [ 'sponsored' => 'Northwind', 'url' => 'northwind.example' ] ) );
	}

	public function test_a_custom_creative_warns_when_nothing_is_left_or_it_flies_in_several_zones(): void {
		\Brain\Monkey\Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );

		$this->assertSame( [], Creative\custom_problems( '<p>Hi <a href="https://x.com/" rel="sponsored nofollow noopener">there</a></p>', [ 'test-footer', 'test-footer' ] ) );
		$this->assertSame( [], Creative\custom_problems( '<figure><img src="https://x.com/a.png" alt=""></figure>', [] ) );

		$problems = Creative\custom_problems( '<div> </div>', [ 'category-header', 'test-footer' ] );
		$this->assertCount( 2, $problems );
		$this->assertStringContainsString( 'Nothing in this custom creative', $problems[0] );
		$this->assertStringContainsString( 'category-header, test-footer', $problems[1] );
	}

	public function test_a_custom_creative_loses_scripts_and_their_code(): void {
		$this->assertSame(
			'<p>Spring offer <a href="https://x.com/">See</a></p>',
			Creative\Custom\drop_hidden( '<p>Spring offer<script>window.flightBad = 1</SCRIPT> <a href="https://x.com/">See</a><style type="text/css">p{}</style></p>' )
		);
	}

	public function test_web_addresses(): void {
		$cases = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/web-addresses.json' ), true );
		$this->assertIsArray( $cases );
		foreach ( $cases['yes'] as $address ) {
			$this->assertTrue( Creative\is_web_address( $address ), $address );
		}
		foreach ( $cases['no'] as $address ) {
			$this->assertFalse( Creative\is_web_address( $address ), $address );
		}
	}

	public function test_the_script_and_the_panel_hold_the_same_rule(): void {
		$root = dirname( __DIR__, 2 );
		foreach ( [ 'blocks/zone/zone.view.js', 'assets/creative-panel.js' ] as $file ) {
			$this->assertStringContainsString( 'String.raw`' . Creative\WEB_ADDRESS . '`', (string) file_get_contents( $root . '/' . $file ), $file );
		}
	}

	public function test_only_the_blocks_a_custom_canvas_takes_are_prepared(): void {
		$block  = static fn ( ?string $name, array $inner = [], array $content = [] ): array => [
			'blockName'    => $name,
			'attrs'        => [],
			'innerBlocks'  => $inner,
			'innerHTML'    => implode( '', array_filter( $content, 'is_string' ) ),
			'innerContent' => $content,
		];
		$para   = $block( 'core/paragraph', [], [ '<p>Kept</p>' ] );
		$text   = $block( 'freewp-flight/text' );
		$embed  = $block( 'core/embed', [], [ '<figure>embed</figure>' ] );
		$blocks = [
			$block( 'core/group', [ $para, $text, $embed ], [ '<div class="wp-block-group">', null, null, null, '</div>' ] ),
			$block( null, [], [ "\n\n" ] ),
			$block( 'core/shortcode', [], [ '[gallery]' ] ),
			$block( 'core/heading', [], [ '<h2 class="wp-block-heading">Also kept</h2>' ] ),
		];
		$kept    = Creative\Custom\only_allowed( $blocks );

		$this->assertSame( [ 'core/group', null, 'core/heading' ], array_column( $kept, 'blockName' ) );
		$this->assertSame( [ 'core/paragraph' ], array_column( $kept[0]['innerBlocks'], 'blockName' ) );
		$this->assertSame( [ '<div class="wp-block-group">', null, '</div>' ], $kept[0]['innerContent'], 'One place for its one block.' );
		$this->assertSame( [ 'freewp-flight/text', 'core/embed', 'core/shortcode' ], Creative\Custom\left_out( $blocks ) );

		$problems = Creative\custom_problems( '<p>Kept</p>', [], Creative\Custom\left_out( $blocks ) );
		$this->assertStringContainsString( 'freewp-flight/text, core/embed, core/shortcode', $problems[0] );
	}

	public function test_a_custom_creative_keeps_only_wordpress_classes_and_library_images(): void {
		$this->assertSame( 'wp-block-button__link wp-element-button has-text-align-center', Creative\Custom\kept_classes( ' freewp-offer-row wp-block-button__link  wp-element-button x has-text-align-center ' ) );
		$this->assertSame( '', Creative\Custom\kept_classes( 'freewp-fz__cta offer' ) );

		$base = 'https://site.example/wp-content/uploads';
		$this->assertTrue( Creative\Custom\from_library( 'https://site.example/wp-content/uploads/2026/12/a.png', $base ) );
		$this->assertTrue( Creative\Custom\from_library( 'http://site.example/wp-content/uploads/a.png', $base ), 'Either scheme.' );
		$this->assertFalse( Creative\Custom\from_library( 'https://tracker.example/pixel.gif', $base ) );
		$this->assertFalse( Creative\Custom\from_library( 'https://site.example/wp-content/uploads-evil/a.png', $base ) );
		$this->assertFalse( Creative\Custom\from_library( 'https://site.example/wp-content/uploads/../../a.png', $base ) );
		$this->assertFalse( Creative\Custom\from_library( 'https://site.example.evil.example/wp-content/uploads/a.png', $base ) );
		$this->assertFalse( Creative\Custom\from_library( 'https://site.example/wp-content/uploads/a.png', '' ) );
	}

	public function test_the_script_keeps_the_same_classes(): void {
		$this->assertStringContainsString( 'String.raw`' . Creative\Custom\CLASSES . '`', (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/zone/zone.view.js' ) );
	}
}
