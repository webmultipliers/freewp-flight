<?php
/**
 * The audit trail: each flight's change log and each order's status log.
 *
 * A flight's log records who changed which field, when, from which value
 * to which, and how (in wp-admin, through an ability, or from WP-CLI). An
 * order's log records each change of its status with its reason. Both are
 * written from WordPress's own meta and post hooks, so every path that
 * saves (the Meta Box panel, the abilities, WP-CLI) is logged the same way.
 * Each entry is one post meta row; rows are only ever added.
 *
 * entry(), status_entry(), rows(), field_label() and reason() are pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Changes;

use Freewp\Flight\Orders;
use Freewp\Flight\Records;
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
	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\before_add', 10, 4 );
	add_filter( 'update_post_metadata', __NAMESPACE__ . '\\before_update', 10, 4 );
	add_filter( 'delete_post_metadata', __NAMESPACE__ . '\\before_delete', 10, 3 );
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
	];
}

/**
 * A logged field's name for people.
 *
 * @param string $field The field.
 */
function field_label( string $field ): string {
	$labels = watched() + [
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
 * Log a change to a meta value of a flight or an order, when it changes.
 *
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @param string $to      The new value.
 */
function meta_changing( int $post_id, string $key, string $to ): void {
	$kind = kind( $post_id );
	if ( '' === $kind ) {
		return;
	}
	if ( Records\ORDER === $kind && Orders\KEYS['state'] !== $key ) {
		return;
	}
	if ( Records\PLACEMENT === $kind && ! isset( watched()[ $key ] ) ) {
		return;
	}

	$from = text( get_post_meta( $post_id, $key, true ) );
	if ( $from === $to ) {
		return;
	}

	if ( Records\ORDER === $kind ) {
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
	$nonce = isset( $_POST['nonce_flight-order'] ) && is_string( $_POST['nonce_flight-order'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce_flight-order'] ) ) : '';
	if ( '' === $nonce || false === wp_verify_nonce( $nonce, 'rwmb-save-flight-order' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return '';
	}
	$posted = isset( $_POST[ REASON_FIELD ] ) && is_string( $_POST[ REASON_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ REASON_FIELD ] ) ) : '';

	return reason( $posted );
}

/**
 * Before a meta value is added.
 *
 * @param mixed  $check   Whether to short-circuit; passed on as it is.
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @param mixed  $value   The value.
 * @return mixed
 */
function before_add( mixed $check, int $post_id, string $key, mixed $value ): mixed {
	if ( LOG !== $key && STATUS_LOG !== $key ) {
		meta_changing( $post_id, $key, text( $value ) );
	}
	return $check;
}

/**
 * Before a meta value is updated. Updating a key the post doesn't have yet
 * adds it, and the add filter logs that, so it is left to that one.
 *
 * @param mixed  $check   Whether to short-circuit; passed on as it is.
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @param mixed  $value   The value.
 * @return mixed
 */
function before_update( mixed $check, int $post_id, string $key, mixed $value ): mixed {
	if ( metadata_exists( 'post', $post_id, $key ) ) {
		meta_changing( $post_id, $key, text( $value ) );
	}
	return $check;
}

/**
 * Before a meta value is removed.
 *
 * @param mixed  $check   Whether to short-circuit; passed on as it is.
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 * @return mixed
 */
function before_delete( mixed $check, int $post_id, string $key ): mixed {
	if ( LOG !== $key && STATUS_LOG !== $key ) {
		meta_changing( $post_id, $key, '' );
	}
	return $check;
}

/**
 * A flight's status, creative or title changed.
 *
 * @param int     $post_id The post.
 * @param WP_Post $after   The post now.
 * @param WP_Post $before  The post before.
 */
function post_changed( int $post_id, WP_Post $after, WP_Post $before ): void {
	if ( Records\PLACEMENT !== $after->post_type ) {
		return;
	}
	$fields = [
		'status'   => [ $before->post_status, $after->post_status ],
		'creative' => [ (string) $before->post_parent, (string) $after->post_parent ],
		'title'    => [ $before->post_title, $after->post_title ],
	];
	foreach ( $fields as $field => [ $from, $to ] ) {
		if ( $from !== $to && 'auto-draft' !== $from ) {
			add_post_meta( $post_id, LOG, entry( $field, $from, $to, get_current_user_id(), via(), time() ) );
		}
	}
}

/**
 * A flight is created: the first row of its log.
 *
 * @param int     $post_id The post.
 * @param WP_Post $post    The post.
 * @param bool    $update  Whether this is an update.
 */
function post_created( int $post_id, WP_Post $post, bool $update ): void {
	if ( $update || Records\PLACEMENT !== $post->post_type || 'auto-draft' === $post->post_status ) {
		return;
	}
	add_post_meta( $post_id, LOG, entry( 'created', '', $post->post_status, get_current_user_id(), via(), time() ) );
}

/**
 * A flight's change log, newest first.
 *
 * @param int $post_id The flight.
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
 * The flight's change log box.
 *
 * @param WP_Post $post The flight.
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
			esc_html( (string) $row['from'] ),
			esc_html( (string) $row['to'] )
		);
	}
	echo '</tbody></table>';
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
