<?php
/**
 * Zones made in wp-admin: which pages they are on, what is wrong with one,
 * what a form or an ability saves, their slugs, and where in an article they
 * go.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use Freewp\Flight\Spots;
use Freewp\Flight\Spots\Html;
use Freewp\Flight\Start;
use Freewp\Flight\Zones;
use Freewp\Flight\Zones\Screen\Form;

/**
 * Spots, Spots\Html\place(), Form\posted() and Start\step().
 */
final class SpotsTest extends TestCase {

	/**
	 * A zone after paragraph 3 of posts, with changes.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return spot_array
	 */
	private function spot( array $changes = [] ): array {
		/**
		 * The whole shape.
		 *
		 * @var spot_array $spot
		 */
		$spot = array_merge(
			[
				'id'      => 5,
				'slug'    => 'in-articles',
				'name'    => 'In articles',
				'on'      => true,
				'formats' => [ 'text' ],
				'where'   => 'paragraph',
				'number'  => 3,
				'pages'   => [ 'type:post' ],
				'rule'    => '',
				'terms'   => [],
				'min'     => 0,
			],
			$changes
		);

		return $spot;
	}

	public function test_a_zone_is_only_on_the_pages_chosen(): void {
		$post = [
			'page'  => 'type:post',
			'terms' => [ 4, 9 ],
		];
		self::assertTrue( Spots\matches( $this->spot(), $post ) );
		self::assertFalse( Spots\matches( $this->spot( [ 'on' => false ] ), $post ) );
		self::assertFalse( Spots\matches( $this->spot( [ 'pages' => [ 'type:page' ] ] ), $post ) );
		self::assertFalse( Spots\matches( $this->spot( [ 'pages' => [] ] ), $post ) );
		self::assertFalse( Spots\matches( $this->spot(), $post + [ 'off' => true ] ) );
		self::assertFalse(
			Spots\matches(
				$this->spot(),
				[
					'page'  => '',
					'terms' => [],
				]
			)
		);
	}

	public function test_categories_limit_it(): void {
		$post = [
			'page'  => 'type:post',
			'terms' => [ 4, 9 ],
		];
		$only = [ 'rule' => 'only' ];
		$not  = [ 'rule' => 'except' ];
		self::assertTrue( Spots\matches( $this->spot( $only + [ 'terms' => [ 9 ] ] ), $post ) );
		self::assertFalse( Spots\matches( $this->spot( $only + [ 'terms' => [ 5 ] ] ), $post ) );
		self::assertFalse( Spots\matches( $this->spot( $only ), $post ) );
		self::assertFalse( Spots\matches( $this->spot( $not + [ 'terms' => [ 9 ] ] ), $post ) );
		self::assertTrue( Spots\matches( $this->spot( $not + [ 'terms' => [ 5 ] ] ), $post ) );
		// Terms left from an earlier choice do nothing without a rule.
		self::assertTrue( Spots\matches( $this->spot( [ 'terms' => [ 5 ] ] ), $post ) );
	}

	public function test_problems_say_what_is_missing(): void {
		self::assertSame( [], Spots\problems( $this->spot() ) );
		self::assertSame(
			[],
			Spots\problems(
				$this->spot(
					[
						'where'  => 'block',
						'pages'  => [],
						'number' => 0,
					]
				)
			)
		);
		self::assertStringContainsString( 'theme has a zone', Spots\problems( $this->spot(), true )[0] );
		self::assertStringContainsString( 'No kind of message', Spots\problems( $this->spot( [ 'formats' => [] ] ) )[0] );
		self::assertStringContainsString( 'isn\'t chosen', Spots\problems( $this->spot( [ 'where' => '' ] ) )[0] );
		self::assertStringContainsString( 'from 1 to', Spots\problems( $this->spot( [ 'number' => 0 ] ) )[0] );
		// A list of posts isn't an article, and the other way round.
		self::assertStringContainsString( 'No kind of page', Spots\problems( $this->spot( [ 'pages' => [ 'home' ] ] ) )[0] );
		self::assertStringContainsString( 'No kind of page', Spots\problems( $this->spot( [ 'where' => 'list' ] ) )[0] );
		self::assertStringContainsString( 'none is chosen', Spots\problems( $this->spot( [ 'rule' => 'only' ] ) )[0] );
	}

	public function test_only_what_was_given_and_is_known_is_saved(): void {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );

		self::assertSame( [ 'meta' => [] ], Spots\changes( [] ) );
		self::assertSame(
			[
				'meta' => [
					Spots\KEYS['formats'] => 'text,custom',
					Spots\KEYS['where']   => 'list',
					Spots\KEYS['pages']   => 'home,type:post',
					Spots\KEYS['rule']    => '',
					Spots\KEYS['terms']   => '4,9',
					Spots\KEYS['number']  => '3',
					Spots\KEYS['min']     => '',
				],
				'name' => 'In lists',
				'on'   => true,
			],
			Spots\changes(
				[
					'name'    => ' In  <b>lists</b> ',
					'on'      => true,
					'formats' => [ 'custom', 'text', 'video' ],
					'where'   => 'list',
					'pages'   => [ 'home', 'type:post', 'elsewhere', [ 'x' ] ],
					'rule'    => 'maybe',
					'terms'   => [ '4', 9, '-1', 'x' ],
					'number'  => '3',
					'min'     => '-20',
				]
			)
		);
	}

	public function test_a_form_with_nothing_ticked_clears_the_lists(): void {
		$posted = Form\posted(
			[
				'name'  => 'Top',
				'state' => 'off',
			]
		);
		self::assertFalse( $posted['on'] );
		self::assertSame( [], $posted['formats'] );
		self::assertSame( [], $posted['pages'] );
	}

	public function test_a_slug_is_valid_and_new(): void {
		self::assertSame( 'in-articles', Spots\new_slug( 'in-articles', [] ) );
		self::assertSame( 'in-articles-3', Spots\new_slug( 'in-articles', [ 'in-articles', 'in-articles-2' ] ) );
		foreach ( [ '', '3-columns', '%e6%97%a5%e6%9c%ac', str_repeat( 'long-name-', 9 ) ] as $clean ) {
			self::assertMatchesRegularExpression( Zones\SLUG, Spots\new_slug( $clean, [] ) );
		}
	}

	public function test_each_place_has_its_kinds_of_page(): void {
		self::assertSame( [ 'type:post', 'type:page' ], Spots\page_kinds( 'middle', [ 'post', 'page' ] ) );
		self::assertSame( Spots\LISTS, Spots\page_kinds( 'list', [ 'post' ] ) );
		self::assertSame( [ 'type:post', 'home', 'archive', 'search' ], Spots\page_kinds( 'footer', [ 'post' ] ) );
		self::assertSame( [], Spots\page_kinds( 'block', [ 'post' ] ) );
	}

	/**
	 * An article: P, H2, P, UL, H2, P, ten bytes each.
	 *
	 * @return list<array{tag: string, start: int, end: int, words: int}>
	 */
	private function article(): array {
		$outline = [];
		foreach ( [ 'P', 'H2', 'P', 'UL', 'H2', 'P' ] as $i => $tag ) {
			$outline[] = [
				'tag'   => $tag,
				'start' => $i * 10,
				'end'   => $i * 10 + 10,
				'words' => 'H2' === $tag ? 2 : 50,
			];
		}

		return $outline;
	}

	public function test_places_in_an_article(): void {
		$article = $this->article();
		self::assertSame( 0, Html\place( $article, 'before', 0, 60 ) );
		self::assertSame( 60, Html\place( $article, 'after', 0, 60 ) );
		self::assertSame( 30, Html\place( $article, 'paragraph', 2, 60 ) );
		self::assertNull( Html\place( $article, 'paragraph', 4, 60 ) );
		self::assertSame( 40, Html\place( $article, 'heading', 2, 60 ) );
		self::assertNull( Html\place( $article, 'heading', 3, 60 ) );
		// Half the words are read by the end of the second paragraph.
		self::assertSame( 30, Html\place( $article, 'middle', 0, 60 ) );
		// One element, such as a page builder's, has no inside to use.
		self::assertNull( Html\place( array_slice( $article, 0, 1 ), 'middle', 0, 10 ) );
	}

	public function test_the_first_run_goes_zone_then_message_then_done(): void {
		self::assertSame( 1, Start\step( 0, 0 ) );
		self::assertSame( 1, Start\step( 0, 3 ) );
		self::assertSame( 2, Start\step( 1, 0 ) );
		self::assertSame( 3, Start\step( 1, 1 ) );
	}
}
