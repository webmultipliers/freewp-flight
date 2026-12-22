<?php
/**
 * The Flights, Creatives and Sponsors lists, and the warnings on the
 * edit screens.
 *
 * Every key field has a column, so the schedule can be audited without
 * opening a record. Problems (Candidates\review()) show in the Flights list
 * and above the flight's edit screen; they never stop a save.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Lists;

use Freewp\Flight\Bookings;
use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Creative;
use Freewp\Flight\Fields;
use Freewp\Flight\Orders;
use Freewp\Flight\Pages;
use Freewp\Flight\Preview;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Query;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'manage_' . Records\PLACEMENT . '_posts_columns', __NAMESPACE__ . '\\flight_columns' );
	add_action( 'manage_' . Records\PLACEMENT . '_posts_custom_column', __NAMESPACE__ . '\\flight_cell', 10, 2 );
	add_filter( 'manage_edit-' . Records\PLACEMENT . '_sortable_columns', __NAMESPACE__ . '\\flight_sortable' );
	add_action( 'restrict_manage_posts', __NAMESPACE__ . '\\flight_filters' );
	add_action( 'pre_get_posts', __NAMESPACE__ . '\\flight_query' );

	add_filter( 'manage_' . Records\CREATIVE . '_posts_columns', __NAMESPACE__ . '\\creative_columns' );
	add_action( 'manage_' . Records\CREATIVE . '_posts_custom_column', __NAMESPACE__ . '\\creative_cell', 10, 2 );

	add_filter( 'manage_' . Records\ORDER . '_posts_columns', __NAMESPACE__ . '\\order_columns' );
	add_action( 'manage_' . Records\ORDER . '_posts_custom_column', __NAMESPACE__ . '\\order_cell', 10, 2 );

	add_filter( 'manage_edit-' . Records\BRAND . '_columns', __NAMESPACE__ . '\\brand_columns' );
	add_filter( 'manage_' . Records\BRAND . '_custom_column', __NAMESPACE__ . '\\brand_cell', 10, 3 );

	add_action( 'admin_notices', __NAMESPACE__ . '\\edit_screen_notice' );
}

/**
 * The flights, and each one's state and problems, that this request's
 * checks run against, read once.
 *
 * @return array{flights: list<flight_array>, review: array<int, array{state: string, problems: list<string>}>, orders: list<order_array>, packages: array<int, package_array>}
 */
function context(): array {
	return Context::get();
}

/**
 * One flight's state and problems. A flight in the trash isn't among those
 * read, so it is reviewed on its own.
 *
 * @param flight_array $flight The flight.
 * @return array{state: string, problems: list<string>}
 */
function reviewed( array $flight ): array {
	$context = context();

	return $context['review'][ $flight['id'] ] ?? Candidates\review( [ $flight ], $context['flights'] )[ $flight['id'] ];
}

/**
 * One flight's problems.
 *
 * @param int $post_id The flight.
 * @return list<string>
 */
function flight_problems( int $post_id ): array {
	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post ) {
		return [];
	}

	return reviewed( Schedule\from_post( $post ) )['problems'];
}

/**
 * The Flights list's columns.
 *
 * @param array<string, string> $columns WordPress's columns.
 * @return array<string, string>
 */
function flight_columns( array $columns ): array {
	return [
		'cb'                 => $columns['cb'] ?? '',
		'title'              => __( 'Flight', 'freewp-flight' ),
		'flight_sponsor'     => __( 'Sponsor', 'freewp-flight' ),
		'flight_creative' => __( 'Creative', 'freewp-flight' ),
		'flight_order'       => __( 'Order', 'freewp-flight' ),
		'flight_zone'        => __( 'Zone', 'freewp-flight' ),
		'flight_target'      => __( 'Where it runs', 'freewp-flight' ),
		'flight_tier'        => __( 'Tier', 'freewp-flight' ),
		'flight_weight'      => __( 'Weight', 'freewp-flight' ),
		'flight_starts'      => __( 'Starts', 'freewp-flight' ),
		'flight_ends'        => __( 'Ends', 'freewp-flight' ),
		'flight_state'       => __( 'State', 'freewp-flight' ),
		'flight_problems'    => __( 'Problems', 'freewp-flight' ),
		'flight_changed'     => __( 'Last changed', 'freewp-flight' ),
	];
}

/**
 * The sponsor names a creative is filed under.
 *
 * @param int $message_id The creative.
 */
function sponsor_names( int $message_id ): string {
	$terms = get_the_terms( $message_id, Records\BRAND );
	if ( ! is_array( $terms ) ) {
		return '';
	}
	$names = [];
	foreach ( $terms as $term ) {
		$names[] = $term->name;
	}
	return implode( ', ', $names );
}

/**
 * Who changed a record last, and when.
 *
 * @param \WP_Post $post The record.
 */
function changed( \WP_Post $post ): string {
	$user_id = get_post_meta( $post->ID, '_edit_last', true );
	$user    = is_numeric( $user_id ) ? get_userdata( (int) $user_id ) : false;
	$date    = get_option( 'date_format' );
	$time    = get_option( 'time_format' );
	$when    = get_post_modified_time( ( is_string( $date ) ? $date : 'Y-m-d' ) . ' ' . ( is_string( $time ) ? $time : 'H:i' ), false, $post );

	return trim( ( $user instanceof \WP_User ? $user->display_name . ', ' : '' ) . ( is_string( $when ) ? $when : '' ), ', ' );
}

/**
 * Print a cell of the Flights list.
 *
 * @param string $column  The column.
 * @param int    $post_id The flight.
 */
function flight_cell( string $column, int $post_id ): void {
	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post ) {
		return;
	}
	$flight = Schedule\from_post( $post );

	switch ( $column ) {
		case 'flight_sponsor':
			echo esc_html( $flight['parent'] > 0 ? sponsor_names( $flight['parent'] ) : '' );
			break;

		case 'flight_creative':
			if ( $flight['parent'] > 0 ) {
				printf( '<a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $flight['parent'] ) ), esc_html( get_the_title( $flight['parent'] ) ) );
			}
			break;

		case 'flight_order':
			if ( $flight['order'] > 0 ) {
				$title = get_the_title( $flight['order'] );
				printf( '<a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $flight['order'] ) ), esc_html( '' !== $title ? $title : '#' . $flight['order'] ) );
			}
			break;

		case 'flight_zone':
			$zone = Zones\get( $flight['zone'] );
			echo esc_html( null !== $zone ? $zone['label'] : $flight['zone'] );
			break;

		case 'flight_target':
			$aims = Pages\summary( $flight['rules'] ?? [] );
			if ( 'any' !== $flight['target'] || [] === $aims ) {
				array_unshift( $aims, Fields\target_options()[ $flight['target'] ] ?? $flight['target'] );
			}
			echo implode( '<br />', array_map( 'esc_html', $aims ) );
			break;

		case 'flight_tier':
			echo esc_html( Schedule\tier_labels()[ $flight['tier'] ] ?? $flight['tier'] );
			break;

		case 'flight_weight':
		case 'flight_starts':
		case 'flight_ends':
			echo esc_html( $flight[ substr( $column, 7 ) ] );
			break;

		case 'flight_state':
			$state = reviewed( $flight )['state'];
			printf( '<span data-flight-state="%1$s">%2$s</span>', esc_attr( $state ), esc_html( Schedule\state_labels()[ $state ] ?? $state ) );
			break;

		case 'flight_problems':
			print_problems( flight_problems( $post_id ) );
			break;

		case 'flight_changed':
			echo esc_html( changed( $post ) );
			break;
	}
}

/**
 * Print a list of problems in a list cell.
 *
 * @param string[] $problems The problems.
 */
function print_problems( array $problems ): void {
	if ( [] === $problems ) {
		return;
	}
	echo '<ul class="flight-problems" style="margin:0">';
	foreach ( $problems as $problem ) {
		echo '<li>' . esc_html( $problem ) . '</li>';
	}
	echo '</ul>';
}

/**
 * Sortable columns of the Flights list.
 *
 * @param array<string, string> $columns Sortable columns so far.
 * @return array<string, string>
 */
function flight_sortable( array $columns ): array {
	foreach ( [ 'zone', 'target', 'tier', 'weight', 'starts', 'ends' ] as $field ) {
		$columns[ 'flight_' . $field ] = 'flight_' . $field;
	}
	$columns['flight_creative'] = 'parent';
	$columns['flight_changed']     = 'modified';
	return $columns;
}

/**
 * A filter value from the list's address, when it is one of the choices.
 *
 * @param string   $name    The query variable.
 * @param string[] $choices What it may be.
 */
function filter_value( string $name, array $choices ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	$value = isset( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	return in_array( $value, $choices, true ) ? $value : '';
}

/**
 * Zone and tier filters above the Flights list.
 *
 * @param string $post_type The list's post type.
 */
function flight_filters( string $post_type ): void {
	if ( Records\PLACEMENT !== $post_type ) {
		return;
	}

	$zones = Fields\zone_options();
	$zone  = filter_value( 'flight_zone', array_map( 'strval', array_keys( $zones ) ) );
	echo '<label class="screen-reader-text" for="flight-filter-zone">' . esc_html__( 'Filter by zone', 'freewp-flight' ) . '</label>';
	echo '<select name="flight_zone" id="flight-filter-zone"><option value="">' . esc_html__( 'All zones', 'freewp-flight' ) . '</option>';
	foreach ( $zones as $slug => $label ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $slug ), selected( $zone, $slug, false ), esc_html( $label ) );
	}
	echo '</select>';

	$tiers = Schedule\tier_labels();
	$tier  = filter_value( 'flight_tier', array_keys( $tiers ) );
	echo '<label class="screen-reader-text" for="flight-filter-tier">' . esc_html__( 'Filter by tier', 'freewp-flight' ) . '</label>';
	echo '<select name="flight_tier" id="flight-filter-tier"><option value="">' . esc_html__( 'All tiers', 'freewp-flight' ) . '</option>';
	foreach ( $tiers as $slug => $label ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $slug ), selected( $tier, $slug, false ), esc_html( $label ) );
	}
	echo '</select>';
}

/**
 * Apply the Flights list's sorting and filters. wp-admin only.
 *
 * @param WP_Query $query The list's query.
 */
function flight_query( WP_Query $query ): void {
	if ( ! is_admin() || ! $query->is_main_query() || Records\PLACEMENT !== $query->get( 'post_type' ) ) {
		return;
	}

	$meta_query = [];
	$zone       = filter_value( 'flight_zone', array_map( 'strval', array_keys( Zones\all() ) ) );
	if ( '' !== $zone ) {
		$meta_query[] = [
			'key'   => Schedule\KEYS['zone'],
			'value' => $zone,
		];
	}
	$tier = filter_value( 'flight_tier', Schedule\TIERS );
	if ( '' !== $tier ) {
		$meta_query[] = [
			'key'   => Schedule\KEYS['tier'],
			'value' => $tier,
		];
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	$order = isset( $_GET['flight_order_id'] ) && is_scalar( $_GET['flight_order_id'] ) ? absint( $_GET['flight_order_id'] ) : 0;
	if ( $order > 0 ) {
		$meta_query[] = [
			'key'   => Orders\LINK,
			'value' => (string) $order,
		];
	}
	if ( [] !== $meta_query ) {
		$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- wp-admin list filter, never the front end.
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	$parent = isset( $_GET['flight_parent'] ) && is_scalar( $_GET['flight_parent'] ) ? absint( $_GET['flight_parent'] ) : 0;
	if ( $parent > 0 ) {
		$query->set( 'post_parent', $parent );
	}

	$orderby = $query->get( 'orderby' );
	if ( is_string( $orderby ) && in_array( $orderby, array_values( Schedule\KEYS ), true ) ) {
		$query->set( 'meta_key', $orderby ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- wp-admin list sorting, never the front end.
		$query->set( 'orderby', Schedule\KEYS['weight'] === $orderby ? 'meta_value_num' : 'meta_value' );
	}
}

/**
 * The Creatives list's columns.
 *
 * @param array<string, string> $columns WordPress's columns.
 * @return array<string, string>
 */
function creative_columns( array $columns ): array {
	unset( $columns['date'] );
	$columns['flight_format']   = __( 'Format', 'freewp-flight' );
	$columns['flight_flights']  = __( 'Flights', 'freewp-flight' );
	$columns['flight_problems'] = __( 'Problems', 'freewp-flight' );
	$columns['flight_preview']  = __( 'Preview link', 'freewp-flight' );
	$columns['flight_changed'] = __( 'Last changed', 'freewp-flight' );
	return $columns;
}

/**
 * Print a creative's preview link state.
 *
 * @param int $post_id The creative.
 */
function preview_cell( int $post_id ): void {
	$link = Preview\state_of( $post_id );
	$form = get_option( 'date_format' );
	$date = wp_date( is_string( $form ) && '' !== $form ? $form : 'Y-m-d', $link['expires'] );
	$date = is_string( $date ) ? $date : '';
	$says = [
		'none'    => __( 'None', 'freewp-flight' ),
		/* translators: %s: the date the link stops working. */
		'active'  => sprintf( __( 'Works until %s', 'freewp-flight' ), $date ),
		/* translators: %s: the date the link stopped working. */
		'expired' => sprintf( __( 'Expired %s', 'freewp-flight' ), $date ),
	];

	printf( '<span data-flight-preview-state="%1$s">%2$s</span>', esc_attr( $link['state'] ), esc_html( $says[ $link['state'] ] ?? '' ) );
}

/**
 * Print a cell of the Creatives list.
 *
 * @param string $column  The column.
 * @param int    $post_id The creative.
 */
function creative_cell( string $column, int $post_id ): void {
	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post ) {
		return;
	}
	if ( 'flight_changed' === $column ) {
		echo esc_html( changed( $post ) );
		return;
	}
	if ( 'flight_preview' === $column ) {
		preview_cell( $post_id );
		return;
	}
	if ( 'flight_format' === $column ) {
		$creative = Creative\of_post( $post );
		$kinds    = [
			'empty'    => __( 'Empty', 'freewp-flight' ),
			/* translators: %s: format name, such as Text ad. */
			'standard' => sprintf( __( 'Standard: %s', 'freewp-flight' ), Creative\title( $creative['format'] ) ),
			'custom'   => __( 'Custom', 'freewp-flight' ),
		];
		printf( '<span data-flight-kind="%1$s">%2$s</span>', esc_attr( $creative['kind'] ), esc_html( $kinds[ $creative['kind'] ] ?? '' ) );
		if ( 'standard' === $creative['kind'] ) {
			echo '<br><small>' . esc_html( implode( ' · ', array_filter( [ $creative['fields']['sponsored'] ?? '', $creative['fields']['desc'] ?? '' ] ) ) ) . '</small>';
		}
		return;
	}
	if ( 'flight_problems' === $column ) {
		print_problems( Creative\post_problems( $post ) );
		return;
	}
	if ( 'flight_flights' !== $column ) {
		return;
	}

	$counts = [];
	foreach ( context()['flights'] as $flight ) {
		if ( $flight['parent'] === $post_id ) {
			$state            = reviewed( $flight )['state'];
			$counts[ $state ] = ( $counts[ $state ] ?? 0 ) + 1;
		}
	}
	if ( [] === $counts ) {
		esc_html_e( 'None', 'freewp-flight' );
		return;
	}

	$parts  = [];
	$labels = Schedule\state_labels();
	foreach ( [ 'live', 'scheduled', 'ended', 'paused', 'draft' ] as $state ) {
		if ( isset( $counts[ $state ] ) ) {
			$parts[] = sprintf( '%1$s %2$d', $labels[ $state ], $counts[ $state ] );
		}
	}
	printf(
		'<a href="%1$s">%2$s</a>',
		esc_url( add_query_arg( [
			'post_type' => Records\PLACEMENT,
			'flight_parent' => $post_id,
		], admin_url( 'edit.php' ) ) ),
		esc_html( implode( ', ', $parts ) )
	);
}

/**
 * One order's problems.
 *
 * @param \WP_Post $post The order.
 * @return list<string>
 */
function order_problems( \WP_Post $post ): array {
	return Bookings\order_problems( Orders\from_post( $post ), context()['flights'], context()['orders'], context()['packages'] );
}

/**
 * The Orders list's columns.
 *
 * @param array<string, string> $columns WordPress's columns.
 * @return array<string, string>
 */
function order_columns( array $columns ): array {
	return [
		'cb'               => $columns['cb'] ?? '',
		'title'            => __( 'Order', 'freewp-flight' ),
		'flight_sponsor'   => __( 'Sponsor', 'freewp-flight' ),
		'flight_kind'      => __( 'Kind', 'freewp-flight' ),
		'flight_amount'    => __( 'Amount', 'freewp-flight' ),
		'flight_status'    => __( 'Status', 'freewp-flight' ),
		'flight_payment'   => __( 'Payment', 'freewp-flight' ),
		'flight_term'      => __( 'Term', 'freewp-flight' ),
		'flight_flights'   => __( 'Flights', 'freewp-flight' ),
		'flight_reference' => __( 'Reference', 'freewp-flight' ),
		'flight_problems'  => __( 'Problems', 'freewp-flight' ),
		'flight_changed'   => __( 'Last changed', 'freewp-flight' ),
	];
}

/**
 * Print a cell of the Orders list.
 *
 * @param string $column  The column.
 * @param int    $post_id The order.
 */
function order_cell( string $column, int $post_id ): void {
	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post ) {
		return;
	}
	$order = Orders\from_post( $post );

	switch ( $column ) {
		case 'flight_sponsor':
			echo esc_html( sponsor_names( $post_id ) );
			break;

		case 'flight_kind':
			echo esc_html( Orders\kind_labels()[ $order['kind'] ] ?? $order['kind'] );
			break;

		case 'flight_amount':
			$money = Orders\money( $order['amount'], $order['currency'] );
			echo esc_html( '' !== $money ? $money : trim( $order['amount'] . ' ' . $order['currency'] ) );
			break;

		case 'flight_status':
			printf( '<span data-flight-order-status="%1$s">%2$s</span>', esc_attr( $order['state'] ), esc_html( Orders\state_labels()[ $order['state'] ] ?? $order['state'] ) );
			break;

		case 'flight_payment':
			echo esc_html( Orders\payment_labels()[ $order['payment'] ] ?? $order['payment'] );
			if ( '' !== $order['due'] ) {
				/* translators: %s: a date. */
				echo '<br><small>' . esc_html( sprintf( __( 'Due %s', 'freewp-flight' ), $order['due'] ) ) . '</small>';
			}
			break;

		case 'flight_term':
			if ( '' !== $order['starts'] || '' !== $order['ends'] ) {
				/* translators: 1: start date, 2: end date. */
				echo esc_html( sprintf( __( '%1$s to %2$s', 'freewp-flight' ), $order['starts'], $order['ends'] ) );
			}
			break;

		case 'flight_flights':
			$count = 0;
			foreach ( context()['flights'] as $flight ) {
				if ( $flight['order'] === $post_id ) {
					++$count;
				}
			}
			if ( 0 === $count ) {
				esc_html_e( 'None', 'freewp-flight' );
				break;
			}
			printf(
				'<a href="%1$s">%2$d</a>',
				esc_url(
					add_query_arg(
						[
							'post_type'       => Records\PLACEMENT,
							'flight_order_id' => $post_id,
						],
						admin_url( 'edit.php' )
					)
				),
				(int) $count
			);
			break;

		case 'flight_reference':
			echo esc_html( $order['reference'] );
			break;

		case 'flight_problems':
			print_problems( order_problems( $post ) );
			break;

		case 'flight_changed':
			echo esc_html( changed( $post ) );
			break;
	}
}

/**
 * The Sponsors list's columns.
 *
 * @param array<string, string> $columns WordPress's columns.
 * @return array<string, string>
 */
function brand_columns( array $columns ): array {
	unset( $columns['description'] );
	$columns['flight_website'] = __( 'Website', 'freewp-flight' );
	if ( isset( $columns['posts'] ) ) {
		$columns['posts'] = __( 'Creatives and orders', 'freewp-flight' );
	}
	return $columns;
}

/**
 * A cell of the Sponsors list.
 *
 * @param string $content What is printed so far.
 * @param string $column  The column.
 * @param int    $term_id The sponsor.
 */
function brand_cell( string $content, string $column, int $term_id ): string {
	if ( 'flight_website' !== $column ) {
		return $content;
	}
	$website = get_term_meta( $term_id, Fields\WEBSITE, true );

	return is_string( $website ) && '' !== $website ? esc_html( $website ) : $content;
}

/**
 * What to know before editing a flight or a creative that is live or was
 * ever counted, or an empty string for any other. A note, not a problem:
 * nothing is wrong until the change is.
 *
 * @param \WP_Post $post The flight or creative.
 */
function in_use( \WP_Post $post ): string {
	if ( Records\PLACEMENT === $post->post_type ) {
		if ( [] !== Counting\served( [ $post->ID ] ) ) {
			return __( 'This flight has counts. A change applies from now on, and what is already counted stays under the creative, target and order it was counted with. For another order or another place, make a new flight.', 'freewp-flight' );
		}

		return 'live' === reviewed( Schedule\from_post( $post ) )['state'] ? __( 'This flight is live: a change reaches visitors at once.', 'freewp-flight' ) : '';
	}
	if ( Records\CREATIVE !== $post->post_type ) {
		return '';
	}
	if ( Counting\has_counted( $post->ID, 'creative_id' ) ) {
		return __( 'This creative has counts. If you change its message, the old and the new one share the same numbers. For a new message, make a new creative.', 'freewp-flight' );
	}
	foreach ( context()['flights'] as $flight ) {
		if ( $flight['parent'] === $post->ID && 'live' === reviewed( $flight )['state'] ) {
			return __( 'This creative is live: a change reaches visitors at once.', 'freewp-flight' );
		}
	}

	return '';
}

/**
 * Problems above a flight's, creative's or order's edit screen.
 */
function edit_screen_notice(): void {
	$screen = get_current_screen();
	if ( null === $screen || 'post' !== $screen->base || ! current_user_can( Records\CAPABILITY ) ) {
		return;
	}
	$post = get_post();
	if ( ! $post instanceof \WP_Post || 'auto-draft' === $post->post_status ) {
		return;
	}

	if ( Records\PLACEMENT === $screen->post_type && '' !== in_use( $post ) ) {
		echo '<div class="notice notice-info" data-flight-in-use><p>' . esc_html( in_use( $post ) ) . '</p></div>';
	}

	$problems = [];
	if ( Records\PLACEMENT === $screen->post_type ) {
		$problems = flight_problems( $post->ID );
	} elseif ( Records\CREATIVE === $screen->post_type ) {
		$problems = Creative\post_problems( $post );
	} elseif ( Records\ORDER === $screen->post_type ) {
		$problems = order_problems( $post );
	}

	if ( [] === $problems ) {
		return;
	}

	echo '<div class="notice notice-warning" data-flight-problems><p><strong>' . esc_html__( 'Flight found problems. They don\'t stop a save.', 'freewp-flight' ) . '</strong></p><ul>';
	foreach ( $problems as $problem ) {
		echo '<li>' . esc_html( $problem ) . '</li>';
	}
	echo '</ul></div>';
}
