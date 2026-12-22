<?php
/**
 * The fields on flights, orders and sponsors.
 *
 * A flight's schedule and an order's terms are entered in two panels Flight
 * draws itself with WordPress's meta box API, and stored as plain post meta
 * under Schedule\KEYS and Orders\KEYS, so they read with get_post_meta().
 * Nothing is filled in: every field starts empty, what is saved is what was
 * chosen, and an emptied field removes its value. A value the panel can no
 * longer offer (a zone that is gone, a deleted category)
 * stays chosen and is kept, so saving never changes a field nobody touched.
 *
 * A flight's creative is its parent post; a flight names its order in
 * Orders\LINK. An order's sponsor is the sponsor term it is filed under.
 *
 * A sponsor's website is a plain term field on the sponsor's own form.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Fields;

use Freewp\Flight;
use Freewp\Flight\Abilities;
use Freewp\Flight\Changes;
use Freewp\Flight\Counting;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Post;

/**
 * The sponsor's website, as term meta. Permanent.
 */
const WEBSITE = 'flight_website';

/**
 * The field that chooses a flight's creative, saved as its parent. Not meta.
 */
const CREATIVE = 'flight_creative';

/**
 * The field that chooses an order's sponsor, saved as its sponsor term. Not
 * meta.
 */
const SPONSOR = 'flight_order_sponsor';

/**
 * The Sponsor field's value for "leave it filed as it is", offered only when
 * an order is filed under more than one sponsor.
 */
const KEEP = 'keep';

/**
 * The nonce fields and actions of the two panels.
 */
const FLIGHT_NONCE  = 'flight_schedule_nonce';
const FLIGHT_ACTION = 'flight-save-schedule';
const ORDER_NONCE   = 'flight_order_nonce';
const ORDER_ACTION  = 'flight-save-order';

/**
 * The statuses of the creatives and orders a flight can choose.
 */
const CHOOSABLE = [ 'publish', 'future', 'draft', 'pending', 'private' ];

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register_meta', 11 );
	add_action( 'add_meta_boxes_' . Records\PLACEMENT, __NAMESPACE__ . '\\add_flight_panel' );
	add_action( 'add_meta_boxes_' . Records\ORDER, __NAMESPACE__ . '\\add_order_panel' );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\panel_assets' );
	add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\\set_creative', 10, 2 );
	add_action( 'save_post_' . Records\PLACEMENT, __NAMESPACE__ . '\\save_flight', 10, 2 );
	add_action( 'save_post_' . Records\ORDER, __NAMESPACE__ . '\\save_order', 10, 2 );
	add_action( Records\BRAND . '_add_form_fields', __NAMESPACE__ . '\\website_add_field' );
	add_action( Records\BRAND . '_edit_form_fields', __NAMESPACE__ . '\\website_edit_field' );
	add_action( 'created_' . Records\BRAND, __NAMESPACE__ . '\\save_website' );
	add_action( 'edited_' . Records\BRAND, __NAMESPACE__ . '\\save_website' );
}

/**
 * Only administrators may write Flight's fields.
 */
function can_edit(): bool {
	return current_user_can( Records\CAPABILITY );
}

/**
 * Declare the stored fields, so WordPress knows them and only administrators
 * can write them.
 */
function register_meta(): void {
	foreach ( Schedule\KEYS as $key ) {
		register_post_meta(
			Records\PLACEMENT,
			$key,
			[
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => false,
				'auth_callback' => __NAMESPACE__ . '\\can_edit',
			]
		);
	}

	register_post_meta(
		Records\PLACEMENT,
		Orders\LINK,
		[
			'type'          => 'string',
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => __NAMESPACE__ . '\\can_edit',
		]
	);

	foreach ( Orders\KEYS as $name => $key ) {
		$args = [
			'type'          => 'string',
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => __NAMESPACE__ . '\\can_edit',
		];
		if ( 'reference' === $name ) {
			$args['sanitize_callback'] = 'Freewp\\Flight\\Orders\\reference';
		}
		register_post_meta( Records\ORDER, $key, $args );
	}

	register_term_meta(
		Records\BRAND,
		WEBSITE,
		[
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => false,
			'sanitize_callback' => __NAMESPACE__ . '\\web_address',
			'auth_callback'     => __NAMESPACE__ . '\\can_edit',
		]
	);
}

/**
 * A web address, or an empty string for anything else. Pure.
 *
 * @param mixed $value What was entered.
 */
function web_address( mixed $value ): string {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value  = trim( $value );
	$scheme = wp_parse_url( $value, PHP_URL_SCHEME );

	return in_array( $scheme, [ 'http', 'https' ], true ) ? esc_url_raw( $value ) : '';
}

/**
 * The choices for a flight's Target field: Any, then each term of each
 * taxonomy a registered zone aims at. PHP turns the term IDs into integer
 * keys; the stored value is the same number as text.
 *
 * @return array<int|string, string>
 */
function target_options(): array {
	$options = [ 'any' => __( 'Any (chosen on purpose)', 'freewp-flight' ) ];

	foreach ( Schedule\targets() as $term_id => $taxonomy ) {
		$term     = get_term( $term_id, $taxonomy );
		$tax      = get_taxonomy( $taxonomy );
		$tax_name = $tax instanceof \WP_Taxonomy && is_string( $tax->labels->singular_name ) ? $tax->labels->singular_name : $taxonomy;
		if ( $term instanceof \WP_Term ) {
			/* translators: 1: term name, 2: taxonomy name, such as Offer category. */
			$options[ (string) $term_id ] = sprintf( __( '%1$s (%2$s)', 'freewp-flight' ), $term->name, $tax_name );
		}
	}

	return $options;
}

/**
 * The choices for a flight's Zone field.
 *
 * @return array<string, string>
 */
function zone_options(): array {
	$options = [];
	foreach ( Zones\all() as $slug => $zone ) {
		/* translators: 1: zone label, 2: zone slug. */
		$options[ $slug ] = sprintf( __( '%1$s (%2$s)', 'freewp-flight' ), $zone['label'], $slug );
	}
	return $options;
}

/**
 * The choices for a field that names a record: every creative or order not
 * in the trash, by title, with its status when it isn't published.
 *
 * @param string $type The post type.
 * @return array<int, string> Post IDs => what the field shows.
 */
function record_options( string $type ): array {
	$posts = Records\every( $type, CHOOSABLE );
	usort( $posts, __NAMESPACE__ . '\\by_title' );

	$statuses = get_post_statuses();
	$options  = [];
	foreach ( $posts as $post ) {
		$title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'freewp-flight' );
		if ( 'publish' !== $post->post_status ) {
			$status = $statuses[ $post->post_status ] ?? ( 'future' === $post->post_status ? __( 'Scheduled', 'freewp-flight' ) : $post->post_status );
			/* translators: 1: title, 2: status, such as Draft. */
			$title = sprintf( __( '%1$s (%2$s)', 'freewp-flight' ), $title, $status );
		}
		/* translators: 1: title, 2: post ID. */
		$options[ $post->ID ] = sprintf( __( '%1$s, #%2$d', 'freewp-flight' ), $title, $post->ID );
	}

	return $options;
}

/**
 * Order two posts by title, then by ID.
 *
 * @param WP_Post $a One post.
 * @param WP_Post $b The other.
 */
function by_title( WP_Post $a, WP_Post $b ): int {
	$order = strcasecmp( $a->post_title, $b->post_title );

	return 0 !== $order ? $order : $a->ID <=> $b->ID;
}

/**
 * The choices for an order's Sponsor field.
 *
 * @return array<int, string> Term IDs => names.
 */
function sponsor_options(): array {
	$terms = get_terms(
		[
			'taxonomy'   => Records\BRAND,
			'hide_empty' => false,
			'orderby'    => 'name',
			'number'     => Records\MOST,
		]
	);

	$options = [];
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$options[ $term->term_id ] = $term->name;
			}
		}
	}

	return $options;
}

/**
 * A select field's choices, with the saved value kept when the field no
 * longer offers it, so saving the form never drops it. Pure.
 *
 * @param array<int|string, string> $options The choices.
 * @param string                    $value   The saved value.
 * @param string                    $missing How to show a saved value that isn't offered; %s is the value.
 * @return array<string, string>
 */
function choices( array $options, string $value, string $missing ): array {
	$choices = [];
	foreach ( $options as $key => $label ) {
		$choices[ (string) $key ] = $label;
	}
	if ( '' !== $value && ! array_key_exists( $value, $choices ) ) {
		$choices[ $value ] = sprintf( $missing, $value );
	}

	return $choices;
}

/**
 * The input type a date or number field is printed as. A saved value the
 * browser's own date or number input can't show is printed as text, so it
 * is seen and kept rather than silently emptied. Pure.
 *
 * @param string $type  The field's type: date, number or text.
 * @param string $value The saved value.
 */
function input_type( string $type, string $value ): string {
	if ( '' === $value ) {
		return $type;
	}
	if ( 'date' === $type && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return 'text';
	}
	if ( 'number' === $type && ! is_numeric( $value ) ) {
		return 'text';
	}

	return $type;
}

/**
 * The meta values a panel's posted form sets: each key that was posted,
 * trimmed. An empty value removes the field. An order's reference keeps a
 * plain ID only. Keys not posted are left out, so they are not touched. Pure.
 *
 * @param string[]             $keys   The meta keys the panel holds.
 * @param array<string, mixed> $posted The posted form, unslashed.
 * @return array<string, string>
 */
function meta_from( array $keys, array $posted ): array {
	$meta = [];
	foreach ( $keys as $key ) {
		if ( ! isset( $posted[ $key ] ) || ! is_string( $posted[ $key ] ) ) {
			continue;
		}
		$value        = trim( $posted[ $key ] );
		$meta[ $key ] = Orders\KEYS['reference'] === $key ? Orders\reference( $value ) : $value;
	}

	return $meta;
}

/**
 * The sponsor terms a posted Sponsor field files an order under, or null to
 * leave it as filed. Pure.
 *
 * @param string    $posted  The posted value: a term ID, '' for none, or KEEP.
 * @param int[]     $current The sponsors it is filed under now.
 * @param int[]     $known   Every sponsor's term ID.
 * @return list<int>|null
 */
function sponsor_terms( string $posted, array $current, array $known ): ?array {
	if ( KEEP === $posted ) {
		return null;
	}
	$chosen = '' === $posted ? [] : [ (int) $posted ];
	if ( [] !== $chosen && ! in_array( $chosen[0], $known, true ) ) {
		return null;
	}
	sort( $current );

	return $chosen === $current ? null : $chosen;
}

/**
 * The flight's Schedule panel's fields.
 *
 * @return list<array<string, mixed>>
 */
function flight_fields(): array {
	return [
		[
			'id'          => CREATIVE,
			'name'        => __( 'Creative', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => record_options( Records\CREATIVE ),
			'placeholder' => __( 'Choose a creative', 'freewp-flight' ),
			/* translators: %s: post ID. */
			'missing'     => __( '#%s (in the trash, deleted or not a creative)', 'freewp-flight' ),
			'desc'        => __( 'The creative this flight places. It is saved as the flight\'s parent.', 'freewp-flight' ),
		],
		[
			'id'          => Orders\LINK,
			'name'        => __( 'Order', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => record_options( Records\ORDER ),
			'placeholder' => __( 'Choose an order', 'freewp-flight' ),
			/* translators: %s: post ID. */
			'missing'     => __( '#%s (in the trash, deleted or not an order)', 'freewp-flight' ),
			'desc'        => __( 'The order that authorizes and funds this flight. A Paid or Exclusive flight shows only under an Authorized Paid or Comp order of the same sponsor. A House flight can run without one.', 'freewp-flight' ),
		],
		[
			'id'          => Schedule\KEYS['zone'],
			'name'        => __( 'Zone', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => zone_options(),
			'placeholder' => __( 'Choose a zone', 'freewp-flight' ),
			/* translators: %s: zone slug. */
			'missing'     => __( '%s (not one of this site\'s zones)', 'freewp-flight' ),
			'desc'        => __( 'Your zones, made under Flight > Zones or placed by your theme.', 'freewp-flight' ),
		],
		[
			'id'          => Schedule\KEYS['target'],
			'name'        => __( 'Target', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => target_options(),
			'placeholder' => __( 'Choose a target', 'freewp-flight' ),
			/* translators: %s: term ID. */
			'missing'     => __( '#%s (no zone aims at it)', 'freewp-flight' ),
			'desc'        => __( 'Any shows wherever no flight of the same tier names the exact target. A flight that names a category never shows where a zone asks for Any.', 'freewp-flight' ),
		],
		[
			'id'   => Schedule\KEYS['starts'],
			'name' => __( 'Starts', 'freewp-flight' ),
			'type' => 'date',
			'desc' => __( 'In the site\'s time zone. The start day is included.', 'freewp-flight' ),
		],
		[
			'id'   => Schedule\KEYS['ends'],
			'name' => __( 'Ends', 'freewp-flight' ),
			'type' => 'date',
			'desc' => __( 'The end day is included. Leave it empty only for a House flight that runs on.', 'freewp-flight' ),
		],
		[
			'id'          => Schedule\KEYS['tier'],
			'name'        => __( 'Tier', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => Schedule\tier_labels(),
			'placeholder' => __( 'Choose a tier', 'freewp-flight' ),
			'desc'        => __( 'Exclusive wins over Paid, and Paid over House.', 'freewp-flight' ),
		],
		[
			'id'   => Schedule\KEYS['weight'],
			'name' => __( 'Weight', 'freewp-flight' ),
			'type' => 'number',
			'min'  => 1,
			'desc' => __( 'Its share among flights of the same tier, zone and target. Two flights at 1 take turns evenly.', 'freewp-flight' ),
		],
		[
			'id'   => Schedule\KEYS['cap'],
			'name' => __( 'Frequency cap', 'freewp-flight' ),
			'type' => 'number',
			'min'  => 1,
			'desc' => __( 'Stored, not enforced: on hold, because enforcing it needs storage on the reader\'s device.', 'freewp-flight' ),
		],
		[
			'id'   => Schedule\KEYS['goal'],
			'name' => __( 'Goal', 'freewp-flight' ),
			'type' => 'number',
			'min'  => 1,
			'desc' => __( 'Served impressions to deliver. Once it has served this many, the flight stops showing at once. Leave it empty to run to the end date, which is safer for a Paid flight: a script that loads your pages can use up a goal.', 'freewp-flight' ),
		],
	];
}

/**
 * The order's panel's fields.
 *
 * @param \WP_Term[] $sponsors The sponsors the order is filed under now.
 * @return list<array<string, mixed>>
 */
function order_fields( array $sponsors ): array {
	$sponsor = [
		'id'          => SPONSOR,
		'name'        => __( 'Sponsor', 'freewp-flight' ),
		'type'        => 'select',
		'options'     => sponsor_options(),
		'placeholder' => __( 'Choose a sponsor', 'freewp-flight' ),
		'desc'        => __( 'The sponsor this order is with. Every flight linked to the order must be for this sponsor.', 'freewp-flight' ),
	];
	if ( count( $sponsors ) > 1 ) {
		// Several sponsors can only come from outside this panel. Saving
		// leaves them as they are unless one is chosen here.
		$sponsor['placeholder'] = sprintf(
			/* translators: %s: sponsor names. */
			__( 'Leave as filed: %s', 'freewp-flight' ),
			implode( ', ', names( $sponsors ) )
		);
		$sponsor['empty'] = KEEP;
	}

	return [
		$sponsor,
		[
			'id'          => Orders\KEYS['kind'],
			'name'        => __( 'Kind', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => Orders\kind_labels(),
			'placeholder' => __( 'Choose a kind', 'freewp-flight' ),
			'desc'        => __( 'Paid is cash. House puts an assigned value on our own inventory. Comp or barter is nothing charged, or value given up. A make-good is not a kind: link its flights to the original Paid order.', 'freewp-flight' ),
		],
		[
			'id'   => Orders\KEYS['amount'],
			'name' => __( 'Amount', 'freewp-flight' ),
			'type' => 'number',
			'min'  => 0,
			'desc' => __( 'One whole number in the currency\'s smallest unit: 75000 for 750.00. The kind says whether it is cash or assigned value.', 'freewp-flight' ),
		],
		[
			'id'        => Orders\KEYS['currency'],
			'name'      => __( 'Currency', 'freewp-flight' ),
			'type'      => 'text',
			'size'      => 4,
			'maxlength' => 3,
			'desc'      => __( 'Three-letter ISO code in capitals, such as USD.', 'freewp-flight' ),
		],
		[
			'id'          => Orders\KEYS['state'],
			'name'        => __( 'Status', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => Orders\state_labels(),
			'placeholder' => __( 'Choose a status', 'freewp-flight' ),
			'desc'        => __( 'Only an Authorized order lets its flights show. For a make-good, set a Completed order back to Authorized and extend its term.', 'freewp-flight' ),
		],
		[
			'id'          => Orders\KEYS['payment'],
			'name'        => __( 'Payment state', 'freewp-flight' ),
			'type'        => 'select',
			'options'     => Orders\payment_labels(),
			'placeholder' => __( 'Choose a payment state', 'freewp-flight' ),
			'desc'        => __( 'For your records. It never stops or starts a flight.', 'freewp-flight' ),
		],
		[
			'id'   => Orders\KEYS['due'],
			'name' => __( 'Payment due', 'freewp-flight' ),
			'type' => 'date',
			'desc' => __( 'Optional.', 'freewp-flight' ),
		],
		[
			'id'   => Orders\KEYS['starts'],
			'name' => __( 'Term starts', 'freewp-flight' ),
			'type' => 'date',
			'desc' => __( 'In the site\'s time zone. The start day is included.', 'freewp-flight' ),
		],
		[
			'id'   => Orders\KEYS['ends'],
			'name' => __( 'Term ends', 'freewp-flight' ),
			'type' => 'date',
			'desc' => __( 'The end day is included.', 'freewp-flight' ),
		],
		[
			'id'   => Orders\KEYS['reference'],
			'name' => __( 'External reference', 'freewp-flight' ),
			'type' => 'text',
			'desc' => __( 'A plain ID, such as a payment or invoice number. A web address is never kept.', 'freewp-flight' ),
		],
		[
			'id'        => Changes\REASON_FIELD,
			'name'      => __( 'Reason for a status change', 'freewp-flight' ),
			'type'      => 'text',
			'maxlength' => Changes\REASON_LENGTH,
			'desc'      => __( 'Required when you change the status, such as "Paused: creative update". It goes into the status log below, with who and when. It is not kept as a field, so it starts empty each time.', 'freewp-flight' ),
		],
	];
}

/**
 * Add the Schedule panel to a flight's screen.
 */
function add_flight_panel(): void {
	add_meta_box( 'flight-schedule', __( 'Schedule', 'freewp-flight' ), __NAMESPACE__ . '\\print_flight_panel', Records\PLACEMENT, 'normal', 'high' );
}

/**
 * Add the Order panel to an order's screen.
 */
function add_order_panel(): void {
	add_meta_box( 'flight-order', __( 'Order', 'freewp-flight' ), __NAMESPACE__ . '\\print_order_panel', Records\ORDER, 'normal', 'high' );
}

/**
 * Print a flight's Schedule panel.
 *
 * @param WP_Post $post The flight.
 */
function print_flight_panel( WP_Post $post ): void {
	wp_nonce_field( FLIGHT_ACTION, FLIGHT_NONCE );

	$values = [ CREATIVE => $post->post_parent > 0 ? (string) $post->post_parent : '' ];
	foreach ( array_merge( [ Orders\LINK ], array_values( Schedule\KEYS ) ) as $key ) {
		$values[ $key ] = stored( $post->ID, $key );
	}

	print_fields( flight_fields(), $values );
	print_booking_check( $post->ID );
}

/**
 * The live Exclusive check under the Schedule panel: the published
 * Exclusive flights it is checked against, for the panel's script, and the
 * place its warning appears. A warning only: saving is never stopped.
 *
 * @param int $post_id The flight being edited.
 */
function print_booking_check( int $post_id ): void {
	$exclusive = [];
	foreach ( Schedule\load( [ 'publish' ] ) as $flight ) {
		if ( $flight['id'] !== $post_id && 'exclusive' === $flight['tier'] ) {
			$exclusive[] = [
				'id'     => $flight['id'],
				'title'  => '' !== $flight['title'] ? $flight['title'] : __( '(no title)', 'freewp-flight' ),
				'zone'   => $flight['zone'],
				'target' => $flight['target'],
				'starts' => $flight['starts'],
				'ends'   => $flight['ends'],
			];
		}
	}

	printf(
		'<div class="notice notice-warning inline" id="flight-booking-check" role="status" data-flight-exclusive="%s" hidden><p></p></div>',
		esc_attr( (string) wp_json_encode( $exclusive ) )
	);
}

/**
 * The Schedule panel's script, on a flight's edit screen only.
 */
function panel_assets(): void {
	$screen = get_current_screen();
	if ( null === $screen || 'post' !== $screen->base || Records\PLACEMENT !== $screen->post_type ) {
		return;
	}

	wp_enqueue_script(
		'flight-schedule-panel',
		plugins_url( 'assets/schedule-panel.js', dirname( __DIR__, 2 ) . '/freewp-flight.php' ),
		[ 'wp-i18n' ],
		Flight\VERSION,
		true
	);
	wp_set_script_translations( 'flight-schedule-panel', 'freewp-flight' );
}

/**
 * Print an order's panel.
 *
 * @param WP_Post $post The order.
 */
function print_order_panel( WP_Post $post ): void {
	wp_nonce_field( ORDER_ACTION, ORDER_NONCE );

	$sponsors = sponsors_of( $post->ID );
	$values   = [
		SPONSOR              => 1 === count( $sponsors ) ? (string) $sponsors[0]->term_id : '',
		Changes\REASON_FIELD => '',
	];
	foreach ( Orders\KEYS as $key ) {
		$values[ $key ] = stored( $post->ID, $key );
	}

	print_fields( order_fields( $sponsors ), $values );
}

/**
 * A stored meta value as text, '' when there is none.
 *
 * @param int    $post_id The record.
 * @param string $key     The meta key.
 */
function stored( int $post_id, string $key ): string {
	$value = get_post_meta( $post_id, $key, true );

	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * The sponsors an order is filed under.
 *
 * @param int $post_id The order.
 * @return list<\WP_Term>
 */
function sponsors_of( int $post_id ): array {
	$terms = get_the_terms( $post_id, Records\BRAND );

	return is_array( $terms ) ? array_values( $terms ) : [];
}

/**
 * The names of terms.
 *
 * @param \WP_Term[] $terms The terms.
 * @return string[]
 */
function names( array $terms ): array {
	$names = [];
	foreach ( $terms as $term ) {
		$names[] = $term->name;
	}

	return $names;
}

/**
 * Print a panel's fields as a form table.
 *
 * @param list<array<string, mixed>> $fields The fields.
 * @param array<string, string>      $values Their saved values by ID.
 */
function print_fields( array $fields, array $values ): void {
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( $fields as $field ) {
		$id    = is_string( $field['id'] ?? null ) ? $field['id'] : '';
		$value = $values[ $id ] ?? '';
		$desc  = is_string( $field['desc'] ?? null ) ? $field['desc'] : '';
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( is_string( $field['name'] ?? null ) ? $field['name'] : '' ) . '</label></th><td>';
		print_input( $field, $id, $value );
		if ( '' !== $desc ) {
			echo '<p class="description" id="' . esc_attr( $id . '-description' ) . '">' . esc_html( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * A field's choices, keeping only text labels.
 *
 * @param mixed $options The field's options.
 * @return array<string, string>
 */
function labels( mixed $options ): array {
	$labels = [];
	if ( is_array( $options ) ) {
		foreach ( $options as $key => $label ) {
			if ( is_string( $label ) ) {
				$labels[ (string) $key ] = $label;
			}
		}
	}

	return $labels;
}

/**
 * Print one field's input.
 *
 * @param array<string, mixed> $field The field.
 * @param string               $id    Its ID, also its form name.
 * @param string               $value Its saved value.
 */
function print_input( array $field, string $id, string $value ): void {
	$type = is_string( $field['type'] ?? null ) ? $field['type'] : 'text';

	if ( 'select' === $type ) {
		$options     = labels( $field['options'] ?? [] );
		$missing     = is_string( $field['missing'] ?? null ) ? $field['missing'] : '%s';
		$placeholder = is_string( $field['placeholder'] ?? null ) ? $field['placeholder'] : '';
		$empty       = is_string( $field['empty'] ?? null ) ? $field['empty'] : '';
		printf( '<select name="%1$s" id="%1$s" aria-describedby="%2$s">', esc_attr( $id ), esc_attr( $id . '-description' ) );
		printf( '<option value="%1$s">%2$s</option>', esc_attr( $empty ), esc_html( $placeholder ) );
		foreach ( choices( $options, $value, $missing ) as $key => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $key, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		return;
	}

	$attributes = '';
	if ( isset( $field['min'] ) && is_int( $field['min'] ) ) {
		$attributes .= sprintf( ' min="%d" step="1"', $field['min'] );
	}
	if ( isset( $field['maxlength'] ) && is_int( $field['maxlength'] ) ) {
		$attributes .= sprintf( ' maxlength="%d"', $field['maxlength'] );
	}
	if ( isset( $field['size'] ) && is_int( $field['size'] ) ) {
		$attributes .= sprintf( ' size="%d"', $field['size'] );
	} else {
		$attributes .= ' class="regular-text"';
	}

	printf(
		'<input type="%1$s" name="%2$s" id="%2$s" value="%3$s" aria-describedby="%4$s"%5$s />',
		esc_attr( input_type( $type, $value ) ),
		esc_attr( $id ),
		esc_attr( $value ),
		esc_attr( $id . '-description' ),
		$attributes // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from integers and fixed text only.
	);
}

/**
 * Whether a panel's form is the one being saved for this post, by this
 * user. An autosave never carries the panel.
 *
 * @param int    $post_id The post.
 * @param string $nonce   The panel's nonce field.
 * @param string $action  The panel's nonce action.
 */
function posted_panel( int $post_id, string $nonce, string $action ): bool {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return false;
	}
	$sent = isset( $_POST[ $nonce ] ) && is_string( $_POST[ $nonce ] ) ? sanitize_text_field( wp_unslash( $_POST[ $nonce ] ) ) : '';

	return '' !== $sent && false !== wp_verify_nonce( $sent, $action ) && current_user_can( 'edit_post', $post_id ) && can_edit();
}

/**
 * The posted values of the given fields, unslashed and cleaned as text.
 *
 * @param string[] $keys The field names.
 * @return array<string, string>
 */
function posted( array $keys ): array {
	$posted = [];
	foreach ( $keys as $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by posted_panel() before any caller reads this.
		if ( isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
			$posted[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		}
	}

	return $posted;
}

/**
 * Set the flight's creative as its parent, before the post is written, so
 * the save is one write and never loops back into save_post.
 *
 * @param array<string, mixed> $data    The post as it will be written.
 * @param array<string, mixed> $postarr What was asked for, with its ID.
 * @return array<string, mixed>
 */
function set_creative( array $data, array $postarr ): array {
	$post_id = isset( $postarr['ID'] ) && is_numeric( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
	if ( Records\PLACEMENT !== ( $data['post_type'] ?? '' ) || $post_id < 1 || ! posted_panel( $post_id, FLIGHT_NONCE, FLIGHT_ACTION ) ) {
		return $data;
	}
	$posted = posted( [ CREATIVE ] );
	if ( ! isset( $posted[ CREATIVE ] ) ) {
		return $data;
	}

	$creative = (int) $posted[ CREATIVE ];
	if ( 0 === $creative || Records\CREATIVE === get_post_type( $creative ) ) {
		$data['post_parent'] = $creative;
	}

	return $data;
}

/**
 * Save a flight's Schedule panel.
 *
 * @param int     $post_id The flight.
 * @param WP_Post $post    The flight.
 */
function save_flight( int $post_id, WP_Post $post ): void {
	if ( Records\PLACEMENT !== $post->post_type || ! posted_panel( $post_id, FLIGHT_NONCE, FLIGHT_ACTION ) ) {
		return;
	}
	$keys = array_merge( [ Orders\LINK ], array_values( Schedule\KEYS ) );
	Abilities\write_meta( $post_id, meta_from( $keys, posted( $keys ) ) );
}

/**
 * Save an order's panel: its terms, then its sponsor.
 *
 * @param int     $post_id The order.
 * @param WP_Post $post    The order.
 */
function save_order( int $post_id, WP_Post $post ): void {
	if ( Records\ORDER !== $post->post_type || ! posted_panel( $post_id, ORDER_NONCE, ORDER_ACTION ) ) {
		return;
	}
	$keys = array_values( Orders\KEYS );
	Abilities\write_meta( $post_id, meta_from( $keys, posted( $keys ) ) );

	$posted = posted( [ SPONSOR ] );
	if ( ! isset( $posted[ SPONSOR ] ) ) {
		return;
	}
	$current = [];
	foreach ( sponsors_of( $post_id ) as $term ) {
		$current[] = $term->term_id;
	}
	$terms = sponsor_terms( $posted[ SPONSOR ], $current, array_keys( sponsor_options() ) );
	if ( null !== $terms ) {
		wp_set_object_terms( $post_id, $terms, Records\BRAND );
	}
}

/**
 * The Website field on the Add sponsor form.
 */
function website_add_field(): void {
	wp_nonce_field( 'flight_website', 'flight_website_nonce' );
	?>
	<div class="form-field">
		<label for="flight-website"><?php esc_html_e( 'Website', 'freewp-flight' ); ?></label>
		<input type="url" name="flight_website" id="flight-website" value="" />
		<p><?php esc_html_e( 'The sponsor\'s own site. Only web addresses are kept.', 'freewp-flight' ); ?></p>
	</div>
	<?php
}

/**
 * The Website field on the Edit sponsor form.
 *
 * @param \WP_Term $term The sponsor.
 */
function website_edit_field( \WP_Term $term ): void {
	$value = get_term_meta( $term->term_id, WEBSITE, true );
	if ( Counting\has_counted( $term->term_id ) ) {
		?>
		<tr class="form-field" data-flight-slug-locked>
			<th scope="row"><?php esc_html_e( 'Slug locked', 'freewp-flight' ); ?></th>
			<td><p class="description"><?php esc_html_e( 'Impressions are counted for this sponsor, so its slug stays as it is: the counts and your analytics events carry it. Change the name instead.', 'freewp-flight' ); ?></p></td>
		</tr>
		<?php
	}
	?>
	<tr class="form-field">
		<th scope="row"><label for="flight-website"><?php esc_html_e( 'Website', 'freewp-flight' ); ?></label></th>
		<td>
			<?php wp_nonce_field( 'flight_website', 'flight_website_nonce' ); ?>
			<input type="url" name="flight_website" id="flight-website" value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>" />
			<p class="description"><?php esc_html_e( 'The sponsor\'s own site. Only web addresses are kept.', 'freewp-flight' ); ?></p>
		</td>
	</tr>
	<?php
}

/**
 * Save the Website field.
 *
 * @param int $term_id The sponsor.
 */
function save_website( int $term_id ): void {
	if ( $term_id < 1 || ! isset( $_POST['flight_website_nonce'] ) || ! isset( $_POST['flight_website'] ) || ! can_edit() ) {
		return;
	}
	$nonce   = wp_unslash( $_POST['flight_website_nonce'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked as a nonce next.
	$website = wp_unslash( $_POST['flight_website'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by web_address().
	if ( ! is_string( $nonce ) || ! is_string( $website ) || ! wp_verify_nonce( sanitize_text_field( $nonce ), 'flight_website' ) ) {
		return;
	}

	$value = web_address( sanitize_text_field( $website ) );

	if ( '' === $value ) {
		delete_term_meta( $term_id, WEBSITE );
		return;
	}

	update_term_meta( $term_id, WEBSITE, $value );
}
