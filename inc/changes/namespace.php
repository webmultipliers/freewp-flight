<?php
/**
 * The audit trail: each flight's and order's change log, and each order's
 * status log.
 *
 * A change log records who changed which field, when, from which value to
 * which, and how (in wp-admin, through an ability, or from WP-CLI). For an
 * order that is every field but its status (amount, kind, currency,
 * payment, term, reference, sponsor, title, publishing status); its status
 * goes to the status log, with its reason. All are written from WordPress's
 * own meta, term and post hooks, so every path that saves (Flight's own
 * panels, the abilities, WP-CLI) is logged the same way. A meta change is
 * logged only once it has been written: the value before is noted before
 * the write, and the row added after it, so a write that was stopped or
 * changed nothing leaves no row. Each entry is one post meta row; rows are
 * only ever added.
 *
 * entry(), status_entry(), rows(), field_label() and reason() are pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Changes;

use Freewp\Flight\Fields;
use Freewp\Flight\Orders;
use Freewp\Flight\Pages;
use Freewp\Flight\Records;
use Freewp\Flight\Rules;
use Freewp\Flight\Schedule;
use WP_Post;

/**
 * The post meta key of a flight's change log rows. Permanent.
 */
const LOG = 'flight_change';

/**
 * The post meta key of an order's status log rows. Permanent.
 */
const STATUS_LOG = 'flight_order_status_log';

/**
 * The order panel's field for the reason of a status change. It is read
 * when the order is saved and kept in the status log, never as a field.
 */
const REASON_FIELD = 'flight_order_reason';

/**
 * The longest reason kept, in characters.
 */
const REASON_LENGTH = 120;

/**
 * The most log rows shown or returned, newest first.
 */
const SHOWN = 100;

/**
 * How the change being made now was made, and the reason an ability gave
 * for a status change.
 *
 * @var array{via: string, reason: string}
 */
const NONE = [
	'via'    => '',
	'reason' => '',
];

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\before_add', 10, 3 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\before_update', 10, 3 );
	add_filter( 'delete_post_metadata', __NAMESPACE__ . '\\before_delete', 10, 3 );
	add_action( 'added_post_meta', __NAMESPACE__ . '\\after_write', 10, 4 );
	add_action( 'updated_post_meta', __NAMESPACE__ . '\\after_write', 10, 4 );
	add_action( 'deleted_post_meta', __NAMESPACE__ . '\\after_delete', 10, 3 );
	add_action( 'set_object_terms', __NAMESPACE__ . '\\terms_set', 10, 6 );
	add_action( 'post_updated', __NAMESPACE__ . '\\post_changed', 10, 3 );
	add_action( 'wp_insert_post', __NAMESPACE__ . '\\post_created', 10, 3 );
	add_action( 'wp_before_execute_ability', __NAMESPACE__ . '\\ability_starts' );
	add_action( 'wp_after_execute_ability', __NAMESPACE__ . '\\ability_ends' );
	add_action( 'add_meta_boxes', __NAMESPACE__ . '\\meta_boxes' );
}

/**
 * The state of the change being made now. Static, for this request only.
 *
 * @param array{via?: string, reason?: string}|null $set What to set, or null to read.
 * @return array{via: string, reason: string}
 */
function now( ?array $set = null ): array {
	static $via    = '';
	static $reason = '';
	if ( null !== $set ) {
		$via    = $set['via'] ?? $via;
		$reason = $set['reason'] ?? $reason;
	}
	return [
		'via'    => is_string( $via ) ? $via : '',
		'reason' => is_string( $reason ) ? $reason : '',
	];
}

/**
 * A Flight ability starts: what it changes is marked as made through it.
 *
 * @param string $name The ability's name.
 */
function ability_starts( string $name ): void {
	if ( str_starts_with( $name, 'freewp-flight/' ) ) {
		now( [ 'via' => 'ability' ] );
	}
}

/**
 * An ability ends: back to how the request was made, and no reason.
 */
function ability_ends(): void {
	now( NONE );
}

/**
 * Give the reason for the status change an ability is about to save.
 *
 * @param string $reason The reason.
 */
function give_reason( string $reason ): void {
	now( [ 'reason' => reason( $reason ) ] );
}

/**
 * How the change being made now is made.
 */
function via(): string {
	$via = now()['via'];
	if ( '' !== $via ) {
		return $via;
	}
	return defined( 'WP_CLI' ) && WP_CLI ? 'cli' : 'admin';
}

/**
 * A reason as kept: plain text on one line, at most REASON_LENGTH
 * characters. Pure.
 *
 * @param string $reason The reason given.
 */
function reason( string $reason ): string {
	$plain = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $reason ) ) );
	return mb_substr( $plain, 0, REASON_LENGTH );
}

/**
 * One flight change log row. Pure.
 *
 * @param string $field Which field: a meta key, or status, creative or title.
 * @param string $from  The value before.
 * @param string $to    The value after.
 * @param int    $user  Who, by user ID; 0 when nobody was signed in.
 * @param string $via   admin, ability or cli.
 * @param int    $at    When, Unix time.
 * @return array{at: int, user: int, via: string, field: string, from: string, to: string}
 */
function entry( string $field, string $from, string $to, int $user, string $via, int $at ): array {
	return [
		'at'    => $at,
		'user'  => $user,
		'via'   => $via,
		'field' => $field,
		'from'  => $from,
		'to'    => $to,
	];
}

/**
 * One order status log row. Pure.
 *
 * @param string $from   The status before.
 * @param string $to     The status after.
 * @param string $reason Why.
 * @param int    $user   Who, by user ID.
 * @param string $via    admin, ability or cli.
 * @param int    $at     When, Unix time.
 * @return array{at: int, user: int, via: string, from: string, to: string, reason: string}
 */
function status_entry( string $from, string $to, string $reason, int $user, string $via, int $at ): array {
	return [
		'at'     => $at,
		'user'   => $user,
		'via'    => $via,
		'from'   => $from,
		'to'     => $to,
		'reason' => $reason,
	];
}

/**
 * Stored log rows as entries, newest first, at most SHOWN. A row that isn't
 * one is skipped. Pure.
 *
 * @param array<mixed> $stored The meta rows.
 * @return list<array<string, int|string>>
 */
function rows( array $stored ): array {
	$rows = [];
	foreach ( $stored as $row ) {
		if ( ! is_array( $row ) || ! isset( $row['at'] ) || ! isset( $row['from'] ) || ! isset( $row['to'] ) || ! is_int( $row['at'] ) ) {
			continue;
		}
		$clean = [];
		foreach ( $row as $key => $value ) {
			if ( is_string( $key ) && ( is_int( $value ) || is_string( $value ) ) ) {
				$clean[ $key ] = $value;
			}
		}
		$rows[] = $clean;
	}
	// Stored oldest first: reversed, so changes in the same second keep their order once sorted.
	$rows = array_reverse( $rows );
	usort( $rows, fn( array $a, array $b ): int => $b['at'] <=> $a['at'] );

	return array_slice( $rows, 0, SHOWN );
}

/**
 * The fields of a flight that its change log follows, by meta key.
 *
 * @return array<string, string> Label by meta key.
 */
function watched(): array {
	return [
		Schedule\KEYS['zone']   => __( 'Zone', 'freewp-flight' ),
		Schedule\KEYS['target'] => __( 'Target', 'freewp-flight' ),
		Schedule\KEYS['starts'] => __( 'Starts', 'freewp-flight' ),
		Schedule\KEYS['ends']   => __( 'Ends', 'freewp-flight' ),
		Schedule\KEYS['tier']   => __( 'Tier', 'freewp-flight' ),
		Schedule\KEYS['weight'] => __( 'Weight', 'freewp-flight' ),
		Schedule\KEYS['cap']    => __( 'Cap', 'freewp-flight' ),
		Schedule\KEYS['goal']   => __( 'Goal', 'freewp-flight' ),
		Orders\LINK             => __( 'Order', 'freewp-flight' ),
		Rules\KEYS['on']        => __( 'Pages', 'freewp-flight' ),
		Rules\KEYS['except']    => __( 'Pages left out', 'freewp-flight' ),
		Rules\KEYS['devices']   => __( 'Devices', 'freewp-flight' ),
		Rules\KEYS['days']      => __( 'Days', 'freewp-flight' ),
		Rules\KEYS['opens']     => __( 'Hours from', 'freewp-flight' ),
		Rules\KEYS['closes']    => __( 'Hours to', 'freewp-flight' ),
	];
}

/**
 * The fields of an order that its change log follows, by meta key. Its
 * status is not one: it has the status log.
 *
 * @return array<string, string> Label by meta key.
 */
function watched_order(): array {
	return [
		Orders\KEYS['kind']      => __( 'Kind', 'freewp-flight' ),
		Orders\KEYS['amount']    => __( 'Amount', 'freewp-flight' ),
		Orders\KEYS['currency']  => __( 'Currency', 'freewp-flight' ),
		Orders\KEYS['payment']   => __( 'Payment', 'freewp-flight' ),
		Orders\KEYS['due']       => __( 'Due', 'freewp-flight' ),
		Orders\KEYS['starts']    => __( 'Term starts', 'freewp-flight' ),
		Orders\KEYS['ends']      => __( 'Term ends', 'freewp-flight' ),
		Orders\KEYS['reference'] => __( 'Reference', 'freewp-flight' ),
		Orders\KEYS['package']   => __( 'Package', 'freewp-flight' ),
		Orders\KEYS['places']    => __( 'Places', 'freewp-flight' ),
		Orders\KEYS['hold']      => __( 'Held until', 'freewp-flight' ),
	];
}

/**
 * A logged field's name for people.
 *
 * @param string $field The field.
 */
function field_label( string $field ): string {
	$labels = watched() + watched_order() + [
		'sponsor'  => __( 'Sponsor', 'freewp-flight' ),
		'status'   => __( 'Status', 'freewp-flight' ),
		'creative' => __( 'Creative', 'freewp-flight' ),
		'title'    => __( 'Title', 'freewp-flight' ),
		'created'  => __( 'Created', 'freewp-flight' ),
	];
	return $labels[ $field ] ?? $field;
}

/**
 * A meta value as logged: a scalar as text, anything else empty.
 *
 * @param mixed $value The value.
 */
function text( mixed $value ): string {
	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * The post type of a post, when it is a flight or an order.
 *
 * @param int $post_id The post.
 */
function kind( int $post_id ): string {
	$type = get_post_type( $post_id );
	return Records\PLACEMENT === $type || Records\ORDER === $type ? $type : '';
}

/**
 * Whether a meta key of a post is followed, and into which log: LOG,
 * STATUS_LOG, or '' when it isn't. Pure.
 *
 * @param string $type The post type.
 * @param string $key  The meta key.
 */
function log_for( string $type, string $key ): string {
	if ( Records\PLACEMENT === $type && isset( watched()[ $key ] ) ) {
		return LOG;
	}
	if ( Records\ORDER === $type && Orders\KEYS['state'] === $key ) {
		return STATUS_LOG;
	}
	if ( Records\ORDER === $type && isset( watched_order()[ $key ] ) ) {
		return LOG;
	}

	return '';
}

/**
 * The values followed fields had before the write being made now, by post
 * and key. Static, for this request only.
 *
 * @param string      $slot  Post ID and key.
 * @param string|null $value The value before, to note it; null to take it.
 * @return string|null The noted value when taken, or null when none was noted.
 */
function before( string $slot, ?string $value = null ): ?string {
	/**
	 * Values noted, by slot.
	 *
	 * @var array<string, string> $noted
	 */
	static $noted = [];
	if ( null !== $value ) {
		// Updating a missing key passes the update filter, then the add filter: both note the same value.
		$noted[ $slot ] = $value;
		return null;
	}
	$found = $noted[ $slot ] ?? null;
	unset( $noted[ $slot ] );

	return $found;
}

/**
 * Note a followed field's value before it is written.
 *
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 */
function note( int $post_id, string $key ): void {
	if ( '' !== log_for( kind( $post_id ), $key ) ) {
		before( $post_id . ':' . $key, text( get_post_meta( $post_id, $key, true ) ) );
	}
}

/**
 * Log a written change to a followed field, when its value changed.
 *
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @param string $to      The value now.
 */
function logged( int $post_id, string $key, string $to ): void {
	$log  = log_for( kind( $post_id ), $key );
	$from = before( $post_id . ':' . $key );
	if ( '' === $log ) {
		return;
	}
	$from ??= '';
	if ( $from === $to ) {
		return;
	}

	if ( STATUS_LOG === $log ) {
		$reason = now()['reason'];
		if ( '' === $reason ) {
			$reason = posted_reason( $post_id );
		}
		add_post_meta( $post_id, STATUS_LOG, status_entry( $from, $to, $reason, get_current_user_id(), via(), time() ) );
		return;
	}
	add_post_meta( $post_id, LOG, entry( $key, $from, $to, get_current_user_id(), via(), time() ) );
}

/**
 * The reason typed in the order panel, when its form is being saved.
 *
 * @param int $post_id The order.
 */
function posted_reason( int $post_id ): string {
	$nonce = isset( $_POST[ Fields\ORDER_NONCE ] ) && is_string( $_POST[ Fields\ORDER_NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ Fields\ORDER_NONCE ] ) ) : '';
	if ( '' === $nonce || false === wp_verify_nonce( $nonce, Fields\ORDER_ACTION ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return '';
	}
	$posted = isset( $_POST[ REASON_FIELD ] ) && is_string( $_POST[ REASON_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ REASON_FIELD ] ) ) : '';

	return reason( $posted );
}

/**
 * Before a meta value is added: note the value before.
 *
 * @param mixed  $check   Whether to short-circuit; passed on as it is.
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @return mixed
 */
function before_add( mixed $check, int $post_id, string $key ): mixed {
	if ( null === $check ) {
		note( $post_id, $key );
	}
	return $check;
}

/**
 * Before a meta value is updated: note the value before.
 *
 * @param mixed  $check   Whether to short-circuit; passed on as it is.
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @return mixed
 */
function before_update( mixed $check, int $post_id, string $key ): mixed {
	if ( null === $check ) {
		note( $post_id, $key );
	}
	return $check;
}

/**
 * Before a meta value is removed: note the value before.
 *
 * @param mixed  $check   Whether to short-circuit; passed on as it is.
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @return mixed
 */
function before_delete( mixed $check, int $post_id, string $key ): mixed {
	if ( null === $check ) {
		note( $post_id, $key );
	}
	return $check;
}

/**
 * A meta value was added or updated.
 *
 * @param int    $meta_id The row.
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @param mixed  $value   The value written.
 */
function after_write( int $meta_id, int $post_id, string $key, mixed $value ): void {
	unset( $meta_id );
	logged( $post_id, $key, text( $value ) );
}

/**
 * A meta value was removed.
 *
 * @param mixed  $meta_ids The rows.
 * @param int    $post_id  The post.
 * @param string $key      The meta key.
 */
function after_delete( mixed $meta_ids, int $post_id, string $key ): void {
	unset( $meta_ids );
	logged( $post_id, $key, '' );
}

/**
 * An order's sponsor changed: log it, by sponsor term ID.
 *
 * @param int          $object_id The post.
 * @param array<mixed> $terms     The terms given.
 * @param array<mixed> $tt_ids    The term taxonomy IDs now set.
 * @param string       $taxonomy  The taxonomy.
 * @param bool         $append    Whether they were added to the old ones.
 * @param array<mixed> $old_tt_ids The term taxonomy IDs before.
 */
function terms_set( int $object_id, array $terms, array $tt_ids, string $taxonomy, bool $append, array $old_tt_ids ): void {
	unset( $terms, $append );
	if ( Records\BRAND !== $taxonomy || Records\ORDER !== kind( $object_id ) ) {
		return;
	}
	$from = term_list( $old_tt_ids );
	$to   = term_list( $tt_ids );
	if ( $from !== $to ) {
		add_post_meta( $object_id, LOG, entry( 'sponsor', $from, $to, get_current_user_id(), via(), time() ) );
	}
}

/**
 * Sponsor term taxonomy IDs as their term IDs, sorted, comma separated.
 *
 * @param array<mixed> $tt_ids Term taxonomy IDs.
 */
function term_list( array $tt_ids ): string {
	$ids = [];
	foreach ( $tt_ids as $tt_id ) {
		$term = is_numeric( $tt_id ) ? get_term_by( 'term_taxonomy_id', (int) $tt_id, Records\BRAND ) : false;
		if ( $term instanceof \WP_Term ) {
			$ids[] = $term->term_id;
		}
	}
	sort( $ids );

	return implode( ',', $ids );
}

/**
 * A flight's status, creative or title changed, or an order's status or
 * title.
 *
 * @param int     $post_id The post.
 * @param WP_Post $after   The post now.
 * @param WP_Post $before  The post before.
 */
function post_changed( int $post_id, WP_Post $after, WP_Post $before ): void {
	if ( Records\PLACEMENT !== $after->post_type && Records\ORDER !== $after->post_type ) {
		return;
	}
	$fields = [
		'status' => [ $before->post_status, $after->post_status ],
		'title'  => [ $before->post_title, $after->post_title ],
	];
	if ( Records\PLACEMENT === $after->post_type ) {
		$fields['creative'] = [ (string) $before->post_parent, (string) $after->post_parent ];
	}
	foreach ( $fields as $field => [ $from, $to ] ) {
		if ( $from !== $to && 'auto-draft' !== $from ) {
			add_post_meta( $post_id, LOG, entry( $field, $from, $to, get_current_user_id(), via(), time() ) );
		}
	}
}

/**
 * A flight or an order is created: the first row of its log.
 *
 * @param int     $post_id The post.
 * @param WP_Post $post    The post.
 * @param bool    $update  Whether this is an update.
 */
function post_created( int $post_id, WP_Post $post, bool $update ): void {
	if ( $update || ( Records\PLACEMENT !== $post->post_type && Records\ORDER !== $post->post_type ) || 'auto-draft' === $post->post_status ) {
		return;
	}
	add_post_meta( $post_id, LOG, entry( 'created', '', $post->post_status, get_current_user_id(), via(), time() ) );
}

/**
 * A flight's or an order's change log, newest first.
 *
 * @param int $post_id The flight or order.
 * @return list<array<string, int|string>>
 */
function flight_log( int $post_id ): array {
	$stored = get_post_meta( $post_id, LOG, false );
	return rows( is_array( $stored ) ? $stored : [] );
}

/**
 * An order's status log, newest first.
 *
 * @param int $post_id The order.
 * @return list<array<string, int|string>>
 */
function status_log( int $post_id ): array {
	$stored = get_post_meta( $post_id, STATUS_LOG, false );
	return rows( is_array( $stored ) ? $stored : [] );
}

/**
 * The status changes in a log that have no reason; the first status an
 * order is given is not a change. Pure.
 *
 * @param list<array<string, int|string>> $log A status log.
 */
function unexplained( array $log ): int {
	return count( array_filter( $log, fn( array $row ): bool => '' !== $row['from'] && '' === ( $row['reason'] ?? '' ) ) );
}

/**
 * An order's problems from its status log: changes made without a reason.
 *
 * @param int $post_id The order.
 * @return list<string>
 */
function status_problems( int $post_id ): array {
	$missing = unexplained( status_log( $post_id ) );
	if ( 0 === $missing ) {
		return [];
	}
	/* translators: %d: number of status changes. */
	return [ sprintf( _n( '%d status change has no reason in the status log.', '%d status changes have no reason in the status log.', $missing, 'freewp-flight' ), $missing ) ];
}

/**
 * The log boxes on a flight's and an order's edit screen.
 */
function meta_boxes(): void {
	add_meta_box( 'flight-change-log', __( 'Change log', 'freewp-flight' ), __NAMESPACE__ . '\\print_flight_log', Records\PLACEMENT, 'normal', 'low' );
	add_meta_box( 'flight-status-log', __( 'Status log', 'freewp-flight' ), __NAMESPACE__ . '\\print_status_log', Records\ORDER, 'normal', 'low' );
	add_meta_box( 'flight-change-log', __( 'Change log', 'freewp-flight' ), __NAMESPACE__ . '\\print_flight_log', Records\ORDER, 'normal', 'low' );
}

/**
 * Who made a change, for people.
 *
 * @param array<string, int|string> $row A log row.
 */
function who( array $row ): string {
	$user = get_userdata( (int) ( $row['user'] ?? 0 ) );
	$name = $user instanceof \WP_User ? $user->display_name : __( 'Nobody signed in', 'freewp-flight' );
	$how  = [
		'admin'   => __( 'in wp-admin', 'freewp-flight' ),
		'ability' => __( 'through an ability', 'freewp-flight' ),
		'cli'     => __( 'from WP-CLI', 'freewp-flight' ),
	];
	return $name . ' ' . ( $how[ (string) ( $row['via'] ?? '' ) ] ?? '' );
}

/**
 * When, for people, in the site's time zone.
 *
 * @param array<string, int|string> $row A log row.
 */
function when( array $row ): string {
	return (string) wp_date( 'Y-m-d H:i', (int) $row['at'] );
}

/**
 * The change log box of a flight or an order.
 *
 * @param WP_Post $post The flight or order.
 */
function print_flight_log( WP_Post $post ): void {
	$log = flight_log( $post->ID );
	if ( [] === $log ) {
		echo '<p>' . esc_html__( 'No changes yet.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped" data-flight-log><thead><tr><th>' . esc_html__( 'When', 'freewp-flight' ) . '</th><th>' . esc_html__( 'Who', 'freewp-flight' ) . '</th><th>' . esc_html__( 'Field', 'freewp-flight' ) . '</th><th>' . esc_html__( 'From', 'freewp-flight' ) . '</th><th>' . esc_html__( 'To', 'freewp-flight' ) . '</th></tr></thead><tbody>';
	foreach ( $log as $row ) {
		printf(
			'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td></tr>',
			esc_html( when( $row ) ),
			esc_html( who( $row ) ),
			esc_html( field_label( (string) ( $row['field'] ?? '' ) ) ),
			esc_html( in_words( (string) ( $row['field'] ?? '' ), (string) $row['from'] ) ),
			esc_html( in_words( (string) ( $row['field'] ?? '' ), (string) $row['to'] ) )
		);
	}
	echo '</tbody></table>';
}

/**
 * A logged value as the box shows it: the pages a rule names by their names.
 *
 * @param string $field The field.
 * @param string $value The value.
 */
function in_words( string $field, string $value ): string {
	return in_array( $field, [ Rules\KEYS['on'], Rules\KEYS['except'] ], true ) ? implode( ', ', Pages\labels( $value ) ) : $value;
}

/**
 * The order's status log box.
 *
 * @param WP_Post $post The order.
 */
function print_status_log( WP_Post $post ): void {
	$log    = status_log( $post->ID );
	$labels = Orders\state_labels();
	if ( [] === $log ) {
		echo '<p>' . esc_html__( 'No status changes yet.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped" data-flight-status-log><thead><tr><th>' . esc_html__( 'When', 'freewp-flight' ) . '</th><th>' . esc_html__( 'Who', 'freewp-flight' ) . '</th><th>' . esc_html__( 'From', 'freewp-flight' ) . '</th><th>' . esc_html__( 'To', 'freewp-flight' ) . '</th><th>' . esc_html__( 'Reason', 'freewp-flight' ) . '</th></tr></thead><tbody>';
	foreach ( $log as $row ) {
		$reason = (string) ( $row['reason'] ?? '' );
		printf(
			'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td></tr>',
			esc_html( when( $row ) ),
			esc_html( who( $row ) ),
			esc_html( $labels[ (string) $row['from'] ] ?? (string) $row['from'] ),
			esc_html( $labels[ (string) $row['to'] ] ?? (string) $row['to'] ),
			'' === $reason ? '<em>' . esc_html__( 'No reason given', 'freewp-flight' ) . '</em>' : esc_html( $reason )
		);
	}
	echo '</tbody></table>';
}
