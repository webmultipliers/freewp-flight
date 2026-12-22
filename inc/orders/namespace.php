<?php
/**
 * Orders: the commercial agreement that authorizes flights.
 *
 * An order is a FLIGHT_ORDER post filed under one sponsor, with its kind,
 * amount, status, payment state, term and reference in post meta (KEYS). One
 * booked from a package (inc/packages/) also has the package, how many of its
 * places it takes and the day its hold ends (inc/bookings/). A flight links to its order by the order's ID, in the flight's LINK meta.
 *
 * gate() is the one place that decides whether a flight's order lets it
 * show; the Flights list, the status line and delivery all ask it.
 * problems() names what is wrong with an order. Both are pure.
 *
 * Nothing here is public: orders have no REST route, and nothing about an
 * order goes into a decision, a page event or Fathom.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Orders;

use Freewp\Flight\Records;
use Freewp\Flight\Schedule;

/**
 * The flight's meta key that holds its order's ID. Permanent.
 */
const LINK = 'flight_order';

/**
 * The order's meta keys. Permanent.
 */
const KEYS = [
	'kind'      => 'flight_order_kind',
	'amount'    => 'flight_order_amount',
	'currency'  => 'flight_order_currency',
	'state'     => 'flight_order_status',
	'payment'   => 'flight_order_payment',
	'due'       => 'flight_order_due',
	'starts'    => 'flight_order_starts',
	'ends'      => 'flight_order_ends',
	'reference' => 'flight_order_reference',
	'package'   => 'flight_order_package',
	'places'    => 'flight_order_places',
	'hold'      => 'flight_order_hold',
];

/**
 * Kinds of order. A make-good is not a kind: its flights link to the
 * original paid order.
 */
const KINDS = [ 'paid', 'house', 'comp' ];

/**
 * An order's own statuses. Only `authorized` delivers.
 */
const STATES = [ 'draft', 'authorized', 'paused', 'completed', 'cancelled' ];

/**
 * Payment states. They never affect delivery.
 */
const PAYMENTS = [ 'unpaid', 'paid', 'overdue' ];

/**
 * Currencies whose smallest unit isn't a hundredth (ISO 4217).
 */
const EXPONENTS = [
	'BIF' => 0,
	'CLP' => 0,
	'DJF' => 0,
	'GNF' => 0,
	'ISK' => 0,
	'JPY' => 0,
	'KMF' => 0,
	'KRW' => 0,
	'PYG' => 0,
	'RWF' => 0,
	'UGX' => 0,
	'VND' => 0,
	'VUV' => 0,
	'XAF' => 0,
	'XOF' => 0,
	'XPF' => 0,
	'BHD' => 3,
	'IQD' => 3,
	'JOD' => 3,
	'KWD' => 3,
	'LYD' => 3,
	'OMR' => 3,
	'TND' => 3,
];

/**
 * The kinds' names.
 *
 * @return array<string, string>
 */
function kind_labels(): array {
	return [
		'paid'  => __( 'Paid (cash)', 'freewp-flight' ),
		'house' => __( 'House (assigned value)', 'freewp-flight' ),
		'comp'  => __( 'Comp or barter', 'freewp-flight' ),
	];
}

/**
 * The statuses' names.
 *
 * @return array<string, string>
 */
function state_labels(): array {
	return [
		'draft'      => __( 'Draft', 'freewp-flight' ),
		'authorized' => __( 'Authorized', 'freewp-flight' ),
		'paused'     => __( 'Paused', 'freewp-flight' ),
		'completed'  => __( 'Completed', 'freewp-flight' ),
		'cancelled'  => __( 'Cancelled', 'freewp-flight' ),
	];
}

/**
 * The payment states' names.
 *
 * @return array<string, string>
 */
function payment_labels(): array {
	return [
		'unpaid'  => __( 'Unpaid', 'freewp-flight' ),
		'paid'    => __( 'Paid', 'freewp-flight' ),
		'overdue' => __( 'Overdue', 'freewp-flight' ),
	];
}

/**
 * The order kinds each tier may run under. A tier that isn't here runs
 * under no order.
 */
const KINDS_FOR = [
	'exclusive' => [ 'paid', 'comp' ],
	'paid'      => [ 'paid', 'comp' ],
	'house'     => [ 'house' ],
];

/**
 * Whether a day is a real calendar day written Y-m-d. Pure.
 *
 * @param string $day The day.
 */
function is_day( string $day ): bool {
	$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $day );

	return false !== $parsed && $parsed->format( 'Y-m-d' ) === $day;
}

/**
 * Whether an order's term is whole: two real days, the end not before the
 * start. Pure.
 *
 * @param string $starts The term's first day.
 * @param string $ends   Its last day.
 */
function has_term( string $starts, string $ends ): bool {
	return is_day( $starts ) && is_day( $ends ) && $ends >= $starts;
}

/**
 * Why a flight's order stops it showing, or '' when it doesn't. Pure.
 *
 * - Paid and Exclusive flights need an order, of kind paid or comp.
 * - A House flight may run without one; with one, it is a house order.
 * - Any linked order must exist, be published and be Authorized, be filed
 *   under exactly one sponsor, that of the flight's creative, and have a
 *   whole term that shares a day with the flight's dates. The term bounds
 *   delivery: the flight shows only on days of both (Schedule\running()).
 *
 * @param string           $tier     The flight's tier.
 * @param int              $order_id The order the flight names, or 0.
 * @param order_array|null $order    That order, or null when it doesn't exist.
 * @param int[]            $sponsors The sponsors of the flight's creative.
 * @param string           $starts   The flight's first day, or ''.
 * @param string           $ends     The flight's last day, or '' when it runs on.
 * @return string '', or missing, gone, trash, unpublished, unauthorized, kind, sponsors, sponsor, term, outside.
 */
function gate( string $tier, int $order_id, ?array $order, array $sponsors, string $starts = '', string $ends = '' ): string {
	$needs = in_array( $tier, [ 'paid', 'exclusive' ], true );

	if ( 0 === $order_id ) {
		return $needs ? 'missing' : '';
	}
	if ( null === $order ) {
		return 'gone';
	}
	if ( 'trash' === $order['status'] ) {
		return 'trash';
	}
	if ( 'publish' !== $order['status'] ) {
		return 'unpublished';
	}
	if ( 'authorized' !== $order['state'] ) {
		return 'unauthorized';
	}
	if ( ! in_array( $order['kind'], KINDS_FOR[ $tier ] ?? [], true ) ) {
		return 'kind';
	}
	if ( 1 !== count( $order['sponsors'] ) ) {
		return 'sponsors';
	}
	if ( [] === array_intersect( $order['sponsors'], $sponsors ) ) {
		return 'sponsor';
	}
	if ( ! has_term( $order['starts'], $order['ends'] ) ) {
		return 'term';
	}
	if ( '' !== $starts && ( $starts > $order['ends'] || ( '' !== $ends && $ends < $order['starts'] ) ) ) {
		return 'outside';
	}

	return '';
}

/**
 * A gate's reason in words.
 *
 * @param string $gate From gate().
 */
function gate_problem( string $gate ): string {
	$problems = [
		'missing'      => __( 'No order is chosen. A Paid or Exclusive flight never shows without an Authorized order.', 'freewp-flight' ),
		'gone'         => __( 'Its order no longer exists, so it never shows. Choose another order.', 'freewp-flight' ),
		'trash'        => __( 'Its order is in the trash, so it never shows.', 'freewp-flight' ),
		'unpublished'  => __( 'Its order is not published, so it doesn\'t show yet.', 'freewp-flight' ),
		'unauthorized' => __( 'Its order is not Authorized, so it doesn\'t show.', 'freewp-flight' ),
		'kind'         => __( 'Its order is the wrong kind for its tier, so it never shows. A Paid or Exclusive flight needs a Paid or Comp order, and a House flight a House order.', 'freewp-flight' ),
		'sponsors'     => __( 'Its order is not filed under exactly one sponsor, so it never shows.', 'freewp-flight' ),
		'sponsor'      => __( 'Its order belongs to a different sponsor than its creative, so it never shows.', 'freewp-flight' ),
		'term'         => __( 'Its order has no whole term (a start and an end date), so it never shows.', 'freewp-flight' ),
		'outside'      => __( 'Its dates share no day with its order\'s term, so it never shows.', 'freewp-flight' ),
	];

	return $problems[ $gate ] ?? '';
}

/**
 * An amount in a currency's smallest unit, written out. Pure.
 *
 * @param string $amount   Whole number of the smallest unit, such as 75000.
 * @param string $currency ISO code, such as USD.
 * @return string Such as "750.00 USD"; '' when the amount isn't a whole number.
 */
function money( string $amount, string $currency ): string {
	if ( ! ctype_digit( $amount ) ) {
		return '';
	}
	$exponent = EXPONENTS[ $currency ] ?? 2;
	$digits   = str_pad( ltrim( $amount, '0' ), $exponent + 1, '0', STR_PAD_LEFT );
	$whole    = 0 === $exponent ? $digits : substr( $digits, 0, -$exponent );
	$whole    = strrev( implode( ',', str_split( strrev( $whole ), 3 ) ) );
	$written  = 0 === $exponent ? $whole : $whole . '.' . substr( $digits, -$exponent );

	return trim( $written . ' ' . $currency );
}

/**
 * A plain reference, or '' for anything that looks like a web address. Pure.
 *
 * A reference is a payment or invoice number. A link to a document would
 * let whoever holds it open that document, so links are never kept.
 *
 * @param mixed $value What was entered.
 */
function reference( mixed $value ): string {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$value = trim( (string) $value );

	// One line: a link in any form (a scheme, //host, www.) is never kept.
	$value = trim( (string) preg_replace( '/\s+/', ' ', $value ) );

	return 1 === preg_match( '#://|^//|^www\.|^(?:https?|ftp|mailto|javascript|data|file|tel|sms):#i', $value ) ? '' : $value;
}

/**
 * What is wrong with an order. Problems are warnings. Pure.
 *
 * @param order_array        $order   The order.
 * @param list<flight_array> $flights Every flight.
 * @param string          $today   Today in the site's time zone, Y-m-d.
 * @return list<string>
 */
function problems( array $order, array $flights, string $today ): array {
	$problems = [];

	if ( 1 !== count( $order['sponsors'] ) ) {
		$problems[] = __( 'An order is filed under exactly one sponsor.', 'freewp-flight' );
	}
	if ( ! in_array( $order['kind'], KINDS, true ) ) {
		$problems[] = __( 'No kind is chosen.', 'freewp-flight' );
	}
	if ( ! ctype_digit( $order['amount'] ) ) {
		$problems[] = __( 'Its amount must be a whole number in the currency\'s smallest unit: 75000 for 750.00.', 'freewp-flight' );
	}
	if ( 1 !== preg_match( '/^[A-Z]{3}$/', $order['currency'] ) ) {
		$problems[] = __( 'Its currency must be a three-letter ISO code in capitals, such as USD.', 'freewp-flight' );
	}
	if ( ! in_array( $order['state'], STATES, true ) ) {
		$problems[] = __( 'No status is chosen, so it authorizes nothing.', 'freewp-flight' );
	}
	if ( 'paid' === $order['kind'] && ! in_array( $order['payment'], PAYMENTS, true ) ) {
		$problems[] = __( 'No payment state is chosen.', 'freewp-flight' );
	}
	if ( 'paid' === $order['kind'] && ctype_digit( $order['amount'] ) && 0 === (int) $order['amount'] ) {
		$problems[] = __( 'It is Paid but its amount is 0. Comp or barter is the kind for nothing charged.', 'freewp-flight' );
	}
	if ( '' !== $order['due'] && ! is_day( $order['due'] ) ) {
		$problems[] = __( 'Its due date must be a real day, written YYYY-MM-DD.', 'freewp-flight' );
	} elseif ( 'unpaid' === $order['payment'] && '' !== $order['due'] && $today > $order['due'] ) {
		$problems[] = __( 'Its payment is past due and still marked Unpaid. Mark it Overdue or Paid. This never stops its flights.', 'freewp-flight' );
	}
	if ( 'authorized' === $order['state'] && 'overdue' === $order['payment'] ) {
		$problems[] = __( 'It is Authorized and its payment is Overdue. Its flights still show, because payment never stops them. Pause the order to stop them, or mark it Paid once it is paid.', 'freewp-flight' );
	}

	if ( '' === $order['starts'] || '' === $order['ends'] ) {
		$problems[] = __( 'Its term needs a start and an end date. Without one it authorizes nothing.', 'freewp-flight' );
	} elseif ( ! is_day( $order['starts'] ) || ! is_day( $order['ends'] ) ) {
		$problems[] = __( 'Its term\'s dates must be real days, written YYYY-MM-DD.', 'freewp-flight' );
	} elseif ( $order['ends'] < $order['starts'] ) {
		$problems[] = __( 'Its term ends before it starts.', 'freewp-flight' );
	} elseif ( 'authorized' === $order['state'] && $today > $order['ends'] ) {
		$problems[] = __( 'Its term has ended and it is still Authorized. Its flights no longer show. Mark it Completed, or extend the term for a make-good.', 'freewp-flight' );
	}

	if ( 'authorized' === $order['state'] && 'publish' !== $order['status'] && 'trash' !== $order['status'] ) {
		$problems[] = __( 'It is Authorized but not published, so it authorizes nothing yet.', 'freewp-flight' );
	}

	foreach ( $flights as $flight ) {
		if ( $flight['order'] === $order['id'] && 'sponsor' === $flight['gate'] ) {
			/* translators: 1: flight's title, 2: its ID. */
			$problems[] = sprintf( __( 'Flight "%1$s" (#%2$d) is for a different sponsor, so it never shows.', 'freewp-flight' ), $flight['title'], $flight['id'] );
		}
	}

	return $problems;
}

/**
 * One stored field as trimmed text.
 *
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 */
function meta( int $post_id, string $key ): string {
	$value = get_post_meta( $post_id, $key, true );

	return is_scalar( $value ) ? trim( (string) $value ) : '';
}

/**
 * The sponsors a record is filed under.
 *
 * @param int $post_id A creative or an order.
 * @return list<int>
 */
function sponsors( int $post_id ): array {
	$terms = $post_id > 0 ? get_the_terms( $post_id, Records\BRAND ) : false;
	$ids   = [];
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			$ids[] = $term->term_id;
		}
	}

	return $ids;
}

/**
 * An order from its post.
 *
 * @param \WP_Post $post The order.
 * @return order_array
 */
function from_post( \WP_Post $post ): array {
	return [
		'id'        => $post->ID,
		'title'     => $post->post_title,
		'status'    => $post->post_status,
		'state'     => meta( $post->ID, KEYS['state'] ),
		'kind'      => meta( $post->ID, KEYS['kind'] ),
		'amount'    => meta( $post->ID, KEYS['amount'] ),
		'currency'  => meta( $post->ID, KEYS['currency'] ),
		'payment'   => meta( $post->ID, KEYS['payment'] ),
		'due'       => meta( $post->ID, KEYS['due'] ),
		'starts'    => meta( $post->ID, KEYS['starts'] ),
		'ends'      => meta( $post->ID, KEYS['ends'] ),
		'reference' => meta( $post->ID, KEYS['reference'] ),
		'package'   => absint( meta( $post->ID, KEYS['package'] ) ),
		'places'    => absint( meta( $post->ID, KEYS['places'] ) ),
		'hold'      => meta( $post->ID, KEYS['hold'] ),
		'sponsors'  => sponsors( $post->ID ),
	];
}

/**
 * An order by its ID, or null when there is none.
 *
 * @param int $order_id The order.
 * @return order_array|null
 */
function get( int $order_id ): ?array {
	$post = $order_id > 0 ? get_post( $order_id ) : null;

	return $post instanceof \WP_Post && Records\ORDER === $post->post_type ? from_post( $post ) : null;
}

/**
 * Every order that is not in the trash: all of them (Records\every()).
 *
 * @return list<order_array>
 */
function load(): array {
	return array_map(
		__NAMESPACE__ . '\\from_post',
		Records\every( Records\ORDER, [ 'publish', 'future', 'draft', 'pending', 'private' ] )
	);
}

/**
 * What a flight's order means for it: the order's ID, its gate and its term.
 *
 * @param \WP_Post $flight The flight's post.
 * @param string   $tier   The flight's tier.
 * @return array{order: int, gate: string, order_starts: string, order_ends: string, package: int}
 */
function of_flight( \WP_Post $flight, string $tier ): array {
	$order_id = absint( meta( $flight->ID, LINK ) );
	$order    = get( $order_id );
	$starts   = meta( $flight->ID, Schedule\KEYS['starts'] );
	$ends     = meta( $flight->ID, Schedule\KEYS['ends'] );

	return [
		'order'        => $order_id,
		'gate'         => gate( $tier, $order_id, $order, sponsors( $flight->post_parent ), $starts, $ends ),
		'order_starts' => null !== $order ? $order['starts'] : '',
		'order_ends'   => null !== $order ? $order['ends'] : '',
		'package'      => null !== $order ? $order['package'] : 0,
	];
}

/**
 * Whether any flight, trashed ones included, links to an order.
 *
 * @param int $order_id The order.
 */
function has_flights( int $order_id ): bool {
	$found = get_posts(
		[
			'post_type'        => Records\PLACEMENT,
			'post_status'      => 'any,trash,auto-draft',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs only when an administrator deletes an order.
			'meta_key'         => LINK,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, HM.Performance.SlowMetaQuery.slow_query_meta_value -- Runs only when an administrator deletes an order.
			'meta_value'       => (string) $order_id,
		]
	);

	return [] !== $found;
}
