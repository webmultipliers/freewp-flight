<?php
/**
 * Putting zones made in wp-admin into pages, with no change to the theme.
 *
 * - In an article: `the_content`, on the article's own page.
 * - In a list of posts: a block theme's post list as it is printed, or a
 *   classic theme's loop, held until its end so the zone can be a list item
 *   where each post is one.
 * - Under the header and above the footer: the page from `wp_body_open` to
 *   `wp_footer`, in any theme.
 *
 * The page stays the same for every visitor: which zones it holds depends on
 * the page alone. A zone prints through the zone block, so a theme's own look
 * for it applies here too. Nothing here runs when no zone asks for it.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Spots\Insert;

use Freewp\Flight\Spots;
use Freewp\Flight\Spots\Editor;
use Freewp\Flight\Spots\Html;
use WP_Post;
use WP_Query;
use WP_Term;

/**
 * Marks where a zone may go in a classic theme's loop, until the loop ends.
 */
const MARK = '<!--freewp-flight-spot-->';

/**
 * The shortcode. Permanent: it is in stored content.
 */
const SHORTCODE = 'freewp_flight_zone';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register_shortcode' );
	add_action( 'wp_head', __NAMESPACE__ . '\\style' );
	// After WordPress has made the content's blocks, paragraphs and shortcodes.
	add_filter( 'the_content', __NAMESPACE__ . '\\in_article', 15 );
	add_filter( 'render_block_core/post-template', __NAMESPACE__ . '\\in_block_list', 10, 3 );
	add_action( 'loop_start', __NAMESPACE__ . '\\loop_start' );
	add_action( 'the_post', __NAMESPACE__ . '\\mark_post', 10, 2 );
	add_action( 'loop_end', __NAMESPACE__ . '\\loop_end' );
	add_action( 'wp_body_open', __NAMESPACE__ . '\\hold_page', PHP_INT_MAX );
	add_action( 'wp_footer', __NAMESPACE__ . '\\print_page', PHP_INT_MIN );
}

/**
 * What the page is, for Spots\matches(): its kind, the terms it is about
 * (a post's categories and their parents, or a category page's own), and
 * whether its author switched zones off on it.
 *
 * @return array{page: string, terms: list<int>, off: bool}
 */
function page(): array {
	$about = get_queried_object();
	$page  = [
		'page'  => '',
		'terms' => [],
		'off'   => false,
	];

	if ( is_feed() || is_404() || is_embed() ) {
		return $page;
	}
	if ( is_singular() && $about instanceof WP_Post ) {
		return [
			'page'  => 'type:' . $about->post_type,
			'terms' => post_terms( $about ),
			'off'   => Editor\is_off( $about->ID ),
		];
	}
	if ( is_search() ) {
		$page['page'] = 'search';
	} elseif ( is_home() ) {
		$page['page'] = 'home';
	} elseif ( is_archive() ) {
		$page['page'] = 'archive';
	}
	if ( $about instanceof WP_Term ) {
		$page['terms'] = with_parents( [ $about ] );
	}

	return $page;
}

/**
 * A post's terms in every taxonomy that has parents, with their parents.
 *
 * @param WP_Post $post The post.
 * @return list<int>
 */
function post_terms( WP_Post $post ): array {
	$found = [];
	foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
		$terms = $taxonomy->public && $taxonomy->hierarchical ? get_the_terms( $post, $taxonomy->name ) : [];
		$found = array_merge( $found, is_array( $terms ) ? array_values( $terms ) : [] );
	}

	return with_parents( $found );
}

/**
 * Some terms' IDs and their parents'.
 *
 * @param WP_Term[] $terms The terms.
 * @return list<int>
 */
function with_parents( array $terms ): array {
	$ids = [];
	foreach ( $terms as $term ) {
		$ids[] = $term->term_id;
		$ids   = array_merge( $ids, array_map( 'absint', get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) );
	}

	return array_values( array_unique( $ids ) );
}

/**
 * The switched-on spots with one of some places that belong on this page and
 * have what they need.
 *
 * @param string[] $where Some of Spots\WHERE.
 * @return list<spot_array>
 */
function here( array $where ): array {
	$spots = array_values( array_filter( Spots\all(), static fn ( array $spot ): bool => $spot['on'] && in_array( $spot['where'], $where, true ) && ( ! in_array( $spot['where'], Spots\NUMBERED, true ) || $spot['number'] > 0 ) ) );
	if ( [] === $spots ) {
		return [];
	}
	$page = page();

	return array_values( array_filter( $spots, static fn ( array $spot ): bool => Spots\matches( $spot, $page ) ) );
}

/**
 * A zone as the block prints it.
 *
 * @param string $slug   The zone's slug.
 * @param string $target A term's number, "any", or empty.
 */
function zone( string $slug, string $target = '' ): string {
	return render_block(
		[
			'blockName'    => 'freewp-flight/zone',
			'attrs'        => [
				'blockstudio' => [
					'attributes' => [
						'zone'   => $slug,
						'target' => $target,
					],
				],
			],
			'innerBlocks'  => [],
			'innerHTML'    => '',
			'innerContent' => [],
		]
	);
}

/**
 * A spot's zone in the element Flight puts it in the page with, or '' when it
 * prints nothing.
 *
 * @param spot_array $spot  The spot.
 * @param bool       $first Whether it is the first on the page, which "Show me where" opens at.
 */
function wrapped( array $spot, bool $first = true ): string {
	$zone = zone( $spot['slug'] );
	if ( '' === trim( $zone ) ) {
		return '';
	}

	return sprintf(
		'<div class="flight-spot"%1$s data-flight-spot="%2$s">%3$s</div>',
		$first ? ' id="' . esc_attr( anchor( $spot['slug'] ) ) . '"' : '',
		esc_attr( $spot['where'] ),
		$zone
	);
}

/**
 * The id a zone Flight puts in a page can be linked to by.
 *
 * @param string $slug The zone's slug.
 */
function anchor( string $slug ): string {
	return 'flight-spot-' . $slug;
}

/**
 * Put zones in an article, on its own page.
 *
 * @param mixed $content The article's content.
 * @return mixed
 */
function in_article( mixed $content ): mixed {
	if ( ! is_string( $content ) || '' === trim( $content ) || ! is_singular() || ! in_the_loop() || get_the_ID() !== get_queried_object_id() || doing_filter( 'get_the_excerpt' ) || post_password_required() ) {
		return $content;
	}
	$zones = [];
	foreach ( here( Spots\IN_ARTICLE ) as $spot ) {
		$zones[] = [
			'where'  => $spot['where'],
			'number' => $spot['number'],
			'min'    => $spot['min'],
			'zone'   => wrapped( $spot ),
		];
	}

	return [] === $zones ? $content : Html\insert( $content, $zones );
}

/**
 * Put zones in a block theme's list of posts: the page's own list, not
 * another one beside it.
 *
 * @param string               $html     The list.
 * @param array<string, mixed> $block    The block.
 * @param \WP_Block            $instance The block, with its context.
 */
function in_block_list( string $html, array $block, \WP_Block $instance ): string {
	unset( $block );
	$query = $instance->context['query'] ?? null;
	if ( ! is_array( $query ) || true !== ( $query['inherit'] ?? null ) ) {
		return $html;
	}
	foreach ( here( [ 'list' ] ) as $spot ) {
		$html = Html\between( $html, $spot['number'], wrapped( $spot ), wrapped( $spot, false ) );
	}

	return $html;
}

/**
 * What a hold on the page's output remembers: its level, and its zones.
 *
 * @param string                                                  $name loop or page.
 * @param array{level: int, spots: list<spot_array>}|false|null $set  What to remember, false to forget, null to ask.
 * @return array{level: int, spots: list<spot_array>}|null
 */
function held( string $name, array|false|null $set = null ): ?array {
	/**
	 * The holds, by name.
	 *
	 * @var array<string, array{level: int, spots: list<spot_array>}> $holds
	 */
	static $holds = [];
	if ( false === $set ) {
		unset( $holds[ $name ] );
	} elseif ( null !== $set ) {
		$holds[ $name ] = $set;
	}

	return $holds[ $name ] ?? null;
}

/**
 * Hold a classic theme's main loop, when a zone goes in it.
 *
 * @param WP_Query $query The query whose loop starts.
 */
function loop_start( WP_Query $query ): void {
	if ( wp_is_block_theme() || ! $query->is_main_query() || $query->is_singular() || null !== held( 'loop' ) ) {
		return;
	}
	$spots = here( [ 'list' ] );
	if ( [] !== $spots ) {
		ob_start();
		held(
			'loop',
			[
				'level' => ob_get_level(),
				'spots' => $spots,
			]
		);
	}
}

/**
 * Mark the start of each post in the held loop.
 *
 * @param WP_Post  $post  The post.
 * @param WP_Query $query Its query.
 */
function mark_post( WP_Post $post, WP_Query $query ): void {
	unset( $post );
	$held = held( 'loop' );
	if ( null !== $held && $query->is_main_query() && ob_get_level() === $held['level'] ) {
		echo MARK; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, HM.Security.EscapeOutput.OutputNotEscaped -- A constant comment, taken out again in loop_end().
	}
}

/**
 * Print the held loop with its zones in.
 *
 * @param WP_Query $query The query whose loop ends.
 */
function loop_end( WP_Query $query ): void {
	$held = held( 'loop' );
	if ( null === $held || ! $query->is_main_query() ) {
		return;
	}
	held( 'loop', false );
	if ( ob_get_level() !== $held['level'] ) {
		return;
	}
	// The first piece is what came before the first post.
	$pieces = explode( MARK, (string) ob_get_clean() );
	$first  = [];
	foreach ( $pieces as $i => $piece ) {
		$zones = '';
		foreach ( $i > 0 ? $held['spots'] : [] as $spot ) {
			if ( 0 === $i % $spot['number'] ) {
				$zones                 .= Html\beside( $piece, wrapped( $spot, ! isset( $first[ $spot['slug'] ] ) ) );
				$first[ $spot['slug'] ] = true;
			}
		}
		echo $piece . $zones; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, HM.Security.EscapeOutput.OutputNotEscaped -- The theme's own output, held above, with zones the block escaped.
	}
}

/**
 * Hold the page's body, when a zone goes under its header or above its
 * footer.
 */
function hold_page(): void {
	$spots = null === held( 'page' ) ? here( [ 'header', 'footer' ] ) : [];
	if ( [] !== $spots ) {
		ob_start();
		held(
			'page',
			[
				'level' => ob_get_level(),
				'spots' => $spots,
			]
		);
	}
}

/**
 * Print the held body with its zones in.
 */
function print_page(): void {
	$held = held( 'page' );
	if ( null === $held || ob_get_level() !== $held['level'] ) {
		return;
	}
	held( 'page', false );
	$zones = [
		'header' => '',
		'footer' => '',
	];
	$html  = (string) ob_get_clean();
	foreach ( $held['spots'] as $spot ) {
		$zones[ $spot['where'] ] .= wrapped( $spot );
	}
	echo Html\around( $html, $zones['header'], $zones['footer'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, HM.Security.EscapeOutput.OutputNotEscaped -- The page's own output, held above, with zones the block escaped.
}

/**
 * The room around a zone Flight puts in the page. The zone's own look is the
 * block's; this is here because a theme may replace that. A closed zone takes
 * no space at all.
 */
function style(): void {
	if ( [] === array_filter( Spots\all(), static fn ( array $spot ): bool => $spot['on'] && 'block' !== $spot['where'] ) ) {
		return;
	}
	echo '<style id="flight-spots">.flight-spot{margin-block:1.5em;clear:both;scroll-margin-block:6em}.flight-spot-item{list-style:none}.flight-spot:has(>[data-flight-zone][hidden]),.flight-spot-item:has([data-flight-zone][hidden]){display:none}[data-flight-spot="header"],[data-flight-spot="footer"]{box-sizing:border-box;width:min(100%,100vw - var(--wp--style--root--padding-left,1rem) - var(--wp--style--root--padding-right,1rem));max-width:var(--wp--style--global--wide-size,75rem);margin-inline:auto}[data-flight-spot="list"]{width:min(100%,100vw - 3rem);max-width:var(--wp--style--global--content-size,45rem);margin-inline:auto}@media (scripting:none){.flight-spot,.flight-spot-item{display:none}}</style>' . "\n";
}

/**
 * Register the shortcode.
 */
function register_shortcode(): void {
	add_shortcode( SHORTCODE, __NAMESPACE__ . '\\shortcode' );
}

/**
 * The shortcode: [freewp_flight_zone zone="sidebar"].
 *
 * @param array<int|string, string>|string $attributes zone, and optionally target.
 */
function shortcode( array|string $attributes ): string {
	$attributes = is_array( $attributes ) ? $attributes : [];

	return zone( $attributes['zone'] ?? '', $attributes['target'] ?? '' );
}

/**
 * A real page a spot is on, with the inspector on, opened at the zone: what
 * "Show me where" opens. '' when it is placed by hand or no page has it.
 *
 * @param spot_array $spot The spot.
 */
function sample( array $spot ): string {
	$url = page_with( $spot );

	return '' === $url ? '' : add_query_arg( 'flight-inspect', '1', $url ) . '#' . anchor( $spot['slug'] );
}

/**
 * The address of a page a spot is on, or ''. For an article, the newest one
 * it fits.
 *
 * @param spot_array $spot The spot.
 */
function page_with( array $spot ): string {
	if ( 'block' === $spot['where'] || ! $spot['on'] ) {
		return '';
	}
	$types = [];
	foreach ( $spot['pages'] as $page ) {
		if ( str_starts_with( $page, 'type:' ) ) {
			$types[] = substr( $page, 5 );
		}
	}
	$posts = [] === $types || 'list' === $spot['where'] ? [] : get_posts(
		[
			'post_type'        => $types,
			'post_status'      => 'publish',
			'posts_per_page'   => 20,
			'has_password'     => false,
			'no_found_rows'    => true,
			'suppress_filters' => false,
		]
	);
	foreach ( $posts as $post ) {
		if ( $post instanceof WP_Post && fits( $spot, $post ) ) {
			return (string) get_permalink( $post );
		}
	}
	if ( in_array( $spot['where'], Spots\IN_ARTICLE, true ) ) {
		return '';
	}

	$term = 'only' === $spot['rule'] && isset( $spot['terms'][0] ) ? get_term( $spot['terms'][0] ) : null;
	if ( $term instanceof WP_Term && in_array( 'archive', $spot['pages'], true ) ) {
		$url = get_term_link( $term );
		return is_string( $url ) ? $url : '';
	}
	if ( in_array( 'home', $spot['pages'], true ) ) {
		$url = get_post_type_archive_link( 'post' );
		return is_string( $url ) ? $url : home_url( '/' );
	}
	if ( in_array( 'archive', $spot['pages'], true ) ) {
		$terms = get_terms(
			[
				'taxonomy' => 'category',
				'number'   => 1,
				'orderby'  => 'count',
				'order'    => 'DESC',
			]
		);
		$url   = is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ? get_term_link( $terms[0] ) : '';
		return is_string( $url ) ? $url : '';
	}

	return in_array( 'search', $spot['pages'], true ) ? get_search_link( 'a' ) : '';
}

/**
 * Whether an article has the place a spot asks for, read from what its author
 * wrote.
 *
 * @param spot_array $spot The spot.
 * @param WP_Post    $post The article.
 */
function fits( array $spot, WP_Post $post ): bool {
	$page = [
		'page'  => 'type:' . $post->post_type,
		'terms' => post_terms( $post ),
		'off'   => Editor\is_off( $post->ID ),
	];
	if ( ! Spots\matches( $spot, $page ) ) {
		return false;
	}
	if ( ! in_array( $spot['where'], Spots\IN_ARTICLE, true ) ) {
		return true;
	}
	$html    = has_blocks( $post ) ? do_blocks( $post->post_content ) : wpautop( $post->post_content );
	$outline = Html\outline( $html );

	return array_sum( array_column( $outline, 'words' ) ) >= $spot['min'] && null !== Html\place( $outline, $spot['where'], $spot['number'], strlen( $html ) );
}
