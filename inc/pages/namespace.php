<?php
/**
 * Pages: which page a zone is on, for the flights aimed at pages.
 *
 * Every page that can hold a zone names itself once in its head, the same
 * for every visitor: `<meta name="flight-page" content="post:12">`. The
 * zone's script sends that name with its question, and keys() looks up here,
 * on the server, what the page is: its type, its categories and tags and
 * their parents, whether it is the home page. The name is all a visitor's
 * browser says about it, so a rule can't be talked round.
 *
 * A page's keys are what a flight's rules name (inc/rules/).
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Pages;

use Freewp\Flight\Dependencies;
use Freewp\Flight\Rules;
use Freewp\Flight\Spots;
use Freewp\Flight\Zones;
use WP_Post;
use WP_Post_Type;
use WP_Taxonomy;
use WP_Term;

/**
 * A page that is none of the others: an author's, a date's, a 404.
 */
const OTHER = 'other';

/**
 * What a page may call itself.
 */
const NAME = '/^(?:home|search|other|(?:post|term):[1-9]\d{0,18}|archive:[a-z0-9_-]{1,20})$/D';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'wp_head', __NAMESPACE__ . '\\print_name' );
}

/**
 * Name the page in its head.
 */
function print_name(): void {
	if ( Dependencies\ready() && [] !== Zones\all() ) {
		printf( '<meta name="flight-page" content="%s" />' . "\n", esc_attr( here() ) );
	}
}

/**
 * What the page being printed calls itself.
 */
function here(): string {
	$about = get_queried_object();
	if ( is_404() ) {
		return OTHER;
	}
	if ( is_search() ) {
		return 'search';
	}
	if ( is_home() ) {
		return is_front_page() ? 'home' : 'archive:post';
	}
	if ( is_singular() && $about instanceof WP_Post ) {
		return 'post:' . $about->ID;
	}
	if ( $about instanceof WP_Term ) {
		return 'term:' . $about->term_id;
	}

	return is_post_type_archive() && $about instanceof WP_Post_Type ? 'archive:' . $about->name : OTHER;
}

/**
 * A page's name as sent, or '' for anything that isn't one.
 *
 * @param mixed $name What was sent.
 */
function name( mixed $name ): string {
	return is_string( $name ) && 1 === preg_match( NAME, $name ) ? $name : '';
}

/**
 * The keys of a page, for the rules: none for a page that didn't say.
 *
 * What a zone asks for counts too: a list filtered to a category is about
 * that category.
 *
 * @param string $name   From name().
 * @param string $target What the zone asks for: a term's number or "any".
 * @return list<string>
 */
function keys( string $name, string $target = 'any' ): array {
	if ( '' === $name ) {
		return [];
	}

	[ $kind, $value ] = explode( ':', $name . ':' );
	$keys             = [ $name ];
	$terms            = [];

	$front = 'page' === get_option( 'show_on_front' );
	if ( 'home' === $name && ! $front ) {
		$keys[] = 'archive:post';
	}
	if ( 'archive:post' === $name && $front ) {
		$keys[] = 'post:' . option_id( 'page_for_posts' );
	}
	if ( 'post' === $kind ) {
		$post = get_post( (int) $value );
		if ( ! $post instanceof WP_Post || ! is_post_publicly_viewable( $post ) ) {
			return [ OTHER ];
		}
		$keys[] = 'type:' . $post->post_type;
		if ( $front && option_id( 'page_on_front' ) === $post->ID ) {
			$keys[] = 'home';
		}
		$terms = terms_of( $post );
	}
	foreach ( [ 'term' === $kind ? (int) $value : 0, (int) $target ] as $term_id ) {
		$term = $term_id > 0 ? get_term( $term_id ) : null;
		if ( $term instanceof WP_Term ) {
			$terms[] = $term;
		}
	}
	foreach ( Spots\Insert\with_parents( $terms ) as $term_id ) {
		$keys[] = 'term:' . $term_id;
	}

	return array_values( array_unique( $keys ) );
}

/**
 * The page a setting names, or 0.
 *
 * @param string $option The setting.
 */
function option_id( string $option ): int {
	$value = get_option( $option );

	return is_numeric( $value ) ? (int) $value : 0;
}

/**
 * A post's terms in every public taxonomy.
 *
 * @param WP_Post $post The post.
 * @return list<WP_Term>
 */
function terms_of( WP_Post $post ): array {
	$found = [];
	foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
		$terms = $taxonomy->public ? get_the_terms( $post, $taxonomy->name ) : [];
		$found = array_merge( $found, is_array( $terms ) ? array_values( $terms ) : [] );
	}

	return $found;
}

/**
 * The pages that are always offered: the home page, search results, and
 * each public post type's own pages and list.
 *
 * @return array<string, string> Name by key.
 */
function kinds(): array {
	$kinds = [
		'home'   => __( 'Home page', 'freewp-flight' ),
		'search' => __( 'Search results', 'freewp-flight' ),
	];
	foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $type ) {
		if ( 'attachment' === $type->name ) {
			continue;
		}
		$name = is_string( $type->labels->name ) ? $type->labels->name : $type->name;
		/* translators: %s: a post type's plural name, such as Posts. */
		$kinds[ 'type:' . $type->name ] = sprintf( __( 'All %s', 'freewp-flight' ), $name );
		if ( 'post' === $type->name || false !== $type->has_archive ) {
			/* translators: %s: a post type's plural name, such as Posts. */
			$kinds[ 'archive:' . $type->name ] = sprintf( __( 'The list of %s', 'freewp-flight' ), $name );
		}
	}

	return $kinds;
}

/**
 * What a key names, for people, or '' when it no longer exists.
 *
 * @param string $key The key.
 */
function label( string $key ): string {
	$kinds = kinds();
	if ( isset( $kinds[ $key ] ) ) {
		return $kinds[ $key ];
	}

	[ $kind, $value ] = explode( ':', $key . ':' );
	if ( 'term' === $kind ) {
		$term     = get_term( (int) $value );
		$taxonomy = $term instanceof WP_Term ? get_taxonomy( $term->taxonomy ) : false;
		if ( $term instanceof WP_Term && $taxonomy instanceof WP_Taxonomy ) {
			$type = is_string( $taxonomy->labels->singular_name ) ? $taxonomy->labels->singular_name : $taxonomy->name;
			/* translators: 1: a page's or category's name, 2: what it is, such as Category. */
			return sprintf( __( '%1$s (%2$s)', 'freewp-flight' ), html_entity_decode( $term->name, ENT_QUOTES ), $type );
		}
	}
	if ( 'post' === $kind ) {
		$post = get_post( (int) $value );
		$type = $post instanceof WP_Post && 'trash' !== $post->post_status ? get_post_type_object( $post->post_type ) : null;
		if ( $post instanceof WP_Post && null !== $type && $type->public ) {
			$title = '' !== $post->post_title ? $post->post_title : '#' . $post->ID;
			$name  = is_string( $type->labels->singular_name ) ? $type->labels->singular_name : $type->name;
			/* translators: 1: a page's or category's name, 2: what it is, such as Category. */
			return sprintf( __( '%1$s (%2$s)', 'freewp-flight' ), html_entity_decode( $title, ENT_QUOTES ), $name );
		}
	}

	return '';
}

/**
 * The names of a stored list of pages. One that is gone keeps its key.
 *
 * @param string $stored The stored list.
 * @return array<string, string> Name by key, each name once.
 */
function labels( string $stored ): array {
	$labels = [];
	foreach ( Rules\parts( $stored ) as $key ) {
		$label = label( $key );
		if ( '' === $label ) {
			/* translators: %s: what is stored, such as post:12. */
			$label = sprintf( __( '%s (gone)', 'freewp-flight' ), $key );
		}
		if ( in_array( $label, $labels, true ) ) {
			$label .= ' ' . $key;
		}
		$labels[ $key ] = $label;
	}

	return $labels;
}

/**
 * The pages a flight's rules name that no longer exist.
 *
 * @param string $stored The stored list.
 * @return list<string>
 */
function gone( string $stored ): array {
	return array_values( array_filter( Rules\parts( $stored ), static fn ( string $key ): bool => '' === label( $key ) ) );
}

/**
 * A device's name, for screens.
 *
 * @return array<string, string>
 */
function device_labels(): array {
	return [
		'phone'   => __( 'Phone', 'freewp-flight' ),
		'tablet'  => __( 'Tablet', 'freewp-flight' ),
		'desktop' => __( 'Desktop', 'freewp-flight' ),
	];
}

/**
 * The days' short names from Monday, by their number.
 *
 * @return array<int, string>
 */
function day_labels(): array {
	global $wp_locale;
	$labels = [];
	foreach ( range( 1, 7 ) as $day ) {
		$labels[ $day ] = $wp_locale instanceof \WP_Locale ? $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $day % 7 ) ) : (string) $day;
	}

	return $labels;
}

/**
 * A flight's rules in words, one part for each rule it has.
 *
 * @param array<string, string> $stored Each rule's stored text, by its name in Rules\KEYS.
 * @return list<string>
 */
function summary( array $stored ): array {
	$words = [];
	$on    = labels( $stored['on'] ?? '' );
	if ( [] !== $on ) {
		$words[] = implode( ', ', $on );
	}
	$except = labels( $stored['except'] ?? '' );
	if ( [] !== $except ) {
		/* translators: %s: names of pages. */
		$words[] = sprintf( __( 'Not on %s', 'freewp-flight' ), implode( ', ', $except ) );
	}
	foreach ( [
		'devices' => device_labels(),
		'days' => day_labels(),
	] as $name => $labels ) {
		$chosen = Rules\parts( $stored[ $name ] ?? '' );
		if ( [] !== $chosen ) {
			$words[] = implode( ', ', array_map( static fn ( string $one ): string => $labels[ $one ] ?? $one, $chosen ) );
		}
	}
	$opens  = $stored['opens'] ?? '';
	$closes = $stored['closes'] ?? '';
	if ( '' !== $opens || '' !== $closes ) {
		/* translators: 1: a time, such as 09:00, 2: a later one. */
		$words[] = sprintf( __( '%1$s to %2$s', 'freewp-flight' ), '' === $opens ? '00:00' : $opens, '' === $closes ? '24:00' : $closes );
	}

	return $words;
}
