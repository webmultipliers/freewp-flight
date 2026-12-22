<?php
/**
 * Spots: zones made in wp-admin.
 *
 * A spot is a FLIGHT_SPOT post: its title is the zone's name, published
 * means switched on and draft switched off, and post meta holds its
 * permanent slug, its formats and where it goes. Each one is registered as a
 * zone after the theme's, so flights, decisions, counting and reports treat
 * both alike.
 *
 * Where it goes is one of WHERE: placed by hand (the block, the shortcode or
 * PHP), or put in by Flight: in an article, in a list of posts, or under the
 * site's header or above its footer (Spots\Insert). The kinds of page and
 * the categories say on which content.
 *
 * Nothing is filled in and no field is required: a spot with something
 * missing is saved, and problems() says what. matches() and the rest that
 * decide are pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Spots;

use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Error;
use WP_Post;

/**
 * The meta keys of a spot's fields. Permanent: stored in the database.
 */
const KEYS = [
	'slug'    => 'flight_spot_slug',
	'formats' => 'flight_spot_formats',
	'where'   => 'flight_spot_where',
	'number'  => 'flight_spot_number',
	'pages'   => 'flight_spot_pages',
	'rule'    => 'flight_spot_rule',
	'terms'   => 'flight_spot_terms',
	'min'     => 'flight_spot_min',
];

/**
 * Where a zone can go. `block` is placed by hand. Permanent.
 */
const WHERE = [ 'paragraph', 'heading', 'middle', 'before', 'after', 'list', 'header', 'footer', 'block' ];

/**
 * The ones inside an article's content.
 */
const IN_ARTICLE = [ 'paragraph', 'heading', 'middle', 'before', 'after' ];

/**
 * The ones that take a number.
 */
const NUMBERED = [ 'paragraph', 'heading', 'list' ];

/**
 * The kinds of page that list posts.
 */
const LISTS = [ 'home', 'archive', 'search' ];

/**
 * How the chosen categories limit a zone; empty is no limit.
 */
const RULES = [ '', 'only', 'except' ];

/**
 * The most a number may be.
 */
const MOST = 100;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'save_post_' . Records\SPOT, __NAMESPACE__ . '\\refresh' );
	add_action( 'trashed_post', __NAMESPACE__ . '\\on_gone' );
	add_action( 'deleted_post', __NAMESPACE__ . '\\on_gone', 10, 2 );
	add_filter( 'pre_delete_post', __NAMESPACE__ . '\\guard_delete', 10, 2 );
}

/**
 * A comma-separated list as stored, as its parts. Pure.
 *
 * @param string $value The stored value.
 * @return list<string>
 */
function parts( string $value ): array {
	return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), static fn ( string $part ): bool => '' !== $part ) );
}

/**
 * One spot record as the functions here see it.
 *
 * @param WP_Post $post The spot.
 * @return spot_array
 */
function from_post( WP_Post $post ): array {
	$meta = [];
	foreach ( KEYS as $name => $key ) {
		$meta[ $name ] = Schedule\meta( $post->ID, $key );
	}

	return [
		'id'      => $post->ID,
		'slug'    => $meta['slug'],
		'name'    => $post->post_title,
		'on'      => 'publish' === $post->post_status,
		'formats' => array_values( array_intersect( Zones\FORMATS, parts( $meta['formats'] ) ) ),
		'where'   => $meta['where'],
		'number'  => absint( $meta['number'] ),
		'pages'   => parts( $meta['pages'] ),
		'rule'    => $meta['rule'],
		'terms'   => array_map( 'absint', parts( $meta['terms'] ) ),
		'min'     => absint( $meta['min'] ),
	];
}

/**
 * Every spot, oldest first.
 *
 * @return list<spot_array>
 */
function load(): array {
	return array_reverse( array_map( __NAMESPACE__ . '\\from_post', Records\every( Records\SPOT, [ 'publish', 'draft' ] ) ) );
}

/**
 * The spots registered as zones this request, by slug.
 *
 * @param array<string, spot_array>|null $set The spots, once read; null to ask.
 * @return array<string, spot_array>
 */
function all( ?array $set = null ): array {
	/**
	 * The spots, kept for the request.
	 *
	 * @var array<string, spot_array> $spots
	 */
	static $spots = [];
	if ( null !== $set ) {
		$spots = $set;
	}

	return $spots;
}

/**
 * Register every spot as a zone, after the theme's. One whose slug the
 * theme uses is left out: the theme's zone keeps it.
 */
function register_zones(): void {
	$spots = [];
	foreach ( load() as $spot ) {
		if ( 1 !== preg_match( Zones\SLUG, $spot['slug'] ) || null !== Zones\get( $spot['slug'] ) ) {
			continue;
		}
		$spots[ $spot['slug'] ] = $spot;
		Zones\Registry::add( $spot['slug'], zone( $spot ) );
	}
	all( $spots );
}

/**
 * A spot as the zone it is registered as. Pure but for its words.
 *
 * @param spot_array $spot The spot.
 * @return zone_array
 */
function zone( array $spot ): array {
	return [
		'label'    => '' !== $spot['name'] ? $spot['name'] : $spot['slug'],
		'target'   => 'none',
		'formats'  => $spot['formats'],
		// One landmark at most of each: under the header and above the footer.
		// In an article or a list, many would repeat one name.
		'landmark' => in_array( $spot['where'], [ 'header', 'footer' ], true ),
		'size'     => where_text( $spot ),
		'source'   => 'site',
		'off'      => ! $spot['on'],
	];
}

/**
 * Read the spots again after one changed, and rebuild the candidate list
 * from them at the end of the request.
 */
function refresh(): void {
	Zones\Registry::forget_site();
	register_zones();
	Candidates\mark();
}

/**
 * A spot was trashed or deleted.
 *
 * @param int          $post_id The post.
 * @param WP_Post|null $post    What it was, when WordPress says.
 */
function on_gone( int $post_id, ?WP_Post $post = null ): void {
	if ( Records\SPOT === ( null !== $post ? $post->post_type : get_post_type( $post_id ) ) ) {
		refresh();
	}
}

/**
 * Whether a zone has a history: a flight names it, trashed ones included, or
 * something was counted in it. It can then be switched off, not deleted.
 *
 * @param string $slug The zone's slug.
 */
function in_use( string $slug ): bool {
	$flights = get_posts(
		[
			'post_type'        => Records\PLACEMENT,
			'post_status'      => 'any,trash',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => false,
			'meta_key'         => Schedule\KEYS['zone'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One row, only in wp-admin.
			'meta_value'       => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, HM.Performance.SlowMetaQuery.slow_query_meta_value -- The same.
		]
	);

	return [] !== $flights || Counting\zone_counted( $slug );
}

/**
 * A zone with a history is never deleted for good.
 *
 * @param WP_Post|false|null $delete Whether to go ahead; null to let WordPress decide.
 * @param WP_Post            $post   The post about to be deleted.
 * @return WP_Post|false|null
 */
function guard_delete( WP_Post|false|null $delete, WP_Post $post ): WP_Post|false|null {
	return Records\SPOT === $post->post_type && in_use( Schedule\meta( $post->ID, KEYS['slug'] ) ) ? false : $delete;
}

/**
 * Whether a spot shows on a page. Pure.
 *
 * @param spot_array                                     $spot The spot.
 * @param array{page: string, terms: list<int>, off?: bool} $page What the page is (Insert\page()).
 */
function matches( array $spot, array $page ): bool {
	if ( ! $spot['on'] || true === ( $page['off'] ?? false ) || '' === $page['page'] || ! in_array( $page['page'], $spot['pages'], true ) ) {
		return false;
	}
	if ( 'only' === $spot['rule'] ) {
		return [] !== array_intersect( $spot['terms'], $page['terms'] );
	}

	return 'except' !== $spot['rule'] || [] === array_intersect( $spot['terms'], $page['terms'] );
}

/**
 * The kinds of page a place can be on. Pure.
 *
 * @param string   $where One of WHERE.
 * @param string[] $types The site's public post types.
 * @return list<string> home, archive, search and type:<post type>.
 */
function page_kinds( string $where, array $types ): array {
	$articles = array_map( static fn ( string $type ): string => 'type:' . $type, array_values( $types ) );
	if ( in_array( $where, IN_ARTICLE, true ) ) {
		return $articles;
	}
	if ( 'list' === $where ) {
		return LISTS;
	}

	return 'block' === $where ? [] : array_merge( $articles, LISTS );
}

/**
 * What is wrong with a spot: one sentence per problem. Pure.
 *
 * @param spot_array $spot  The spot.
 * @param bool       $taken Whether the theme has a zone with its slug.
 * @return list<string>
 */
function problems( array $spot, bool $taken = false ): array {
	$problems = [];
	if ( $taken ) {
		/* translators: %s: zone slug. */
		$problems[] = sprintf( __( 'Your theme has a zone with the slug "%s" too, so this one isn\'t used.', 'freewp-flight' ), $spot['slug'] );
	}
	if ( '' === $spot['name'] ) {
		$problems[] = __( 'It has no name.', 'freewp-flight' );
	}
	if ( [] === $spot['formats'] ) {
		$problems[] = __( 'No kind of message is chosen, so nothing can show in it.', 'freewp-flight' );
	}
	if ( ! in_array( $spot['where'], WHERE, true ) ) {
		$problems[] = __( 'Where it goes isn\'t chosen, so it is on no page.', 'freewp-flight' );
		return $problems;
	}
	if ( in_array( $spot['where'], NUMBERED, true ) && ( $spot['number'] < 1 || $spot['number'] > MOST ) ) {
		/* translators: %d: the highest number. */
		$problems[] = sprintf( __( 'Its number must be from 1 to %d, so it is on no page yet.', 'freewp-flight' ), MOST );
	}
	if ( 'block' !== $spot['where'] ) {
		$kinds = array_filter( $spot['pages'], static fn ( string $page ): bool => in_array( $page, LISTS, true ) ? ! in_array( $spot['where'], IN_ARTICLE, true ) : 'list' !== $spot['where'] );
		if ( [] === $kinds ) {
			$problems[] = __( 'No kind of page is chosen, so it is on no page.', 'freewp-flight' );
		}
		if ( 'only' === $spot['rule'] && [] === $spot['terms'] ) {
			$problems[] = __( 'It shows only in the categories you choose, and none is chosen.', 'freewp-flight' );
		}
	}

	return $problems;
}

/**
 * A slug for a new zone, made from its name once and never changed. Pure.
 *
 * @param string   $clean The name, as WordPress makes a slug from it.
 * @param string[] $taken Slugs already used.
 */
function new_slug( string $clean, array $taken ): string {
	$base = trim( (string) preg_replace( '/-+/', '-', (string) preg_replace( '/[^a-z0-9-]+/', '', $clean ) ), '-' );
	if ( '' === $base || 1 !== preg_match( '/^[a-z]/', $base ) ) {
		$base = rtrim( 'zone-' . $base, '-' );
	}
	$base = rtrim( substr( $base, 0, 36 ), '-' );
	$slug = $base;
	for ( $i = 2; in_array( $slug, $taken, true ); $i++ ) {
		$slug = $base . '-' . $i;
	}

	return $slug;
}

/**
 * Every slug a new zone can't have: the theme's, and every spot's, trashed
 * ones too.
 *
 * @return list<string>
 */
function taken(): array {
	$slugs = array_map( 'strval', array_keys( Zones\all() ) );
	foreach ( Records\every( Records\SPOT, [ 'publish', 'draft', 'trash' ] ) as $post ) {
		$slugs[] = Schedule\meta( $post->ID, KEYS['slug'] );
	}

	return $slugs;
}

/**
 * What a posted form or an ability's input changes on a spot, only for the
 * fields given. Values Flight doesn't know are left out of lists; a choice it
 * doesn't know is kept out, and problems() then says what is missing. Pure.
 *
 * @param array<mixed> $input name, on, formats, where, number, pages, rule, terms, min.
 * @return array{name?: string, on?: bool, meta: array<string, string>}
 */
function changes( array $input ): array {
	$changes = [ 'meta' => [] ];
	if ( is_scalar( $input['name'] ?? null ) ) {
		$changes['name'] = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $input['name'] ) ) );
	}
	if ( is_bool( $input['on'] ?? null ) ) {
		$changes['on'] = $input['on'];
	}

	$listed = static fn ( mixed $value ): array => array_values( array_unique( array_map( 'strval', array_filter( is_array( $value ) ? $value : [], 'is_scalar' ) ) ) );
	if ( isset( $input['formats'] ) ) {
		$changes['meta'][ KEYS['formats'] ] = implode( ',', array_intersect( Zones\FORMATS, $listed( $input['formats'] ) ) );
	}
	if ( isset( $input['where'] ) ) {
		$changes['meta'][ KEYS['where'] ] = in_array( $input['where'], WHERE, true ) ? $input['where'] : '';
	}
	if ( isset( $input['pages'] ) ) {
		$changes['meta'][ KEYS['pages'] ] = implode( ',', array_filter( $listed( $input['pages'] ), static fn ( string $page ): bool => in_array( $page, LISTS, true ) || 1 === preg_match( '/^type:[a-z0-9_-]{1,20}$/', $page ) ) );
	}
	if ( isset( $input['rule'] ) ) {
		$changes['meta'][ KEYS['rule'] ] = in_array( $input['rule'], RULES, true ) ? $input['rule'] : '';
	}
	if ( isset( $input['terms'] ) ) {
		$changes['meta'][ KEYS['terms'] ] = implode( ',', array_filter( $listed( $input['terms'] ), static fn ( string $term ): bool => ctype_digit( $term ) && (int) $term > 0 ) );
	}
	foreach ( [ 'number', 'min' ] as $name ) {
		if ( is_scalar( $input[ $name ] ?? null ) ) {
			$number                          = (int) $input[ $name ];
			$changes['meta'][ KEYS[ $name ] ] = $number > 0 ? (string) $number : '';
		}
	}

	return $changes;
}

/**
 * Save a new spot, or changes to one.
 *
 * @param int                                                             $post_id The spot, or 0 for a new one.
 * @param array{name?: string, on?: bool, meta: array<string, string>} $changes From changes().
 * @return int|WP_Error Its ID.
 */
function write( int $post_id, array $changes ): int|WP_Error {
	$meta = $changes['meta'];
	$post = [];
	if ( isset( $changes['name'] ) ) {
		$post['post_title'] = $changes['name'];
	}
	if ( isset( $changes['on'] ) ) {
		$post['post_status'] = $changes['on'] ? 'publish' : 'draft';
	}
	if ( 0 === $post_id ) {
		$meta[ KEYS['slug'] ] = new_slug( sanitize_title( $changes['name'] ?? '' ), taken() );
	}

	// WordPress writes meta_input before it says the post is saved, so
	// refresh() reads the whole record.
	$data  = wp_slash(
		$post + [
			'post_type'  => Records\SPOT,
			'meta_input' => $meta,
		]
	);
	$saved = 0 === $post_id
		? wp_insert_post( $data + [ 'post_status' => 'draft' ], true )
		: wp_update_post( $data + [ 'ID' => $post_id ], true );

	return $saved;
}

/**
 * The registered spot with an ID, or null.
 *
 * @param int $post_id The spot.
 * @return spot_array|null
 */
function find( int $post_id ): ?array {
	$post = $post_id > 0 ? get_post( $post_id ) : null;

	return $post instanceof WP_Post && Records\SPOT === $post->post_type && 'trash' !== $post->post_status ? from_post( $post ) : null;
}

/**
 * Whether a spot's slug is a zone the theme registers.
 *
 * @param string $slug The slug.
 */
function taken_by_theme( string $slug ): bool {
	$zone = Zones\get( $slug );

	return null !== $zone && 'site' !== ( $zone['source'] ?? '' );
}

/**
 * The names of the places, for screens.
 *
 * @return array<string, string>
 */
function where_labels(): array {
	return [
		'paragraph' => __( 'In an article, after a paragraph', 'freewp-flight' ),
		'heading'   => __( 'In an article, before a heading', 'freewp-flight' ),
		'middle'    => __( 'In the middle of an article', 'freewp-flight' ),
		'before'    => __( 'Before an article\'s content', 'freewp-flight' ),
		'after'     => __( 'After an article\'s content', 'freewp-flight' ),
		'list'      => __( 'In a list of posts', 'freewp-flight' ),
		'header'    => __( 'Under the site\'s header', 'freewp-flight' ),
		'footer'    => __( 'Above the site\'s footer', 'freewp-flight' ),
		'block'     => __( 'Where I put it: block, shortcode or PHP', 'freewp-flight' ),
	];
}

/**
 * Where a spot goes, in a few words.
 *
 * @param spot_array $spot The spot.
 */
function where_text( array $spot ): string {
	return match ( $spot['where'] ) {
		/* translators: %d: a number. */
		'paragraph' => sprintf( __( 'After paragraph %d', 'freewp-flight' ), $spot['number'] ),
		/* translators: %d: a number. */
		'heading'   => sprintf( __( 'Before heading %d', 'freewp-flight' ), $spot['number'] ),
		/* translators: %d: a number. */
		'list'      => sprintf( _n( 'After every %d post in a list', 'After every %d posts in a list', max( 1, $spot['number'] ), 'freewp-flight' ), $spot['number'] ),
		'block'     => __( 'Placed by hand', 'freewp-flight' ),
		''          => __( 'Not placed yet', 'freewp-flight' ),
		default     => where_labels()[ $spot['where'] ] ?? $spot['where'],
	};
}

/**
 * The site's public post types that have a page of their own, by name.
 *
 * @return array<string, string> Names for people by post type.
 */
function types(): array {
	$types = [];
	foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $type ) {
		if ( 'attachment' !== $type->name ) {
			$types[ $type->name ] = is_string( $type->labels->name ) ? $type->labels->name : $type->name;
		}
	}

	return $types;
}
