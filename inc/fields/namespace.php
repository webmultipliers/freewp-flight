<?php
/**
 * The fields on flights and orders (Meta Box) and on sponsors.
 *
 * A flight's schedule is entered in Meta Box field panels and stored as
 * plain post meta under Schedule\KEYS, so it reads with get_post_meta() and
 * survives Meta Box being switched off. The creative is the flight's
 * parent. Nothing is filled in: every field starts empty, and what is saved
 * is what was chosen.
 *
 * An order's terms are a second panel, stored under Orders\KEYS; its
 * sponsor is the sponsor term it is filed under. A flight names its order
 * in Orders\LINK.
 *
 * A sponsor's website is a plain term field. Meta Box needs a separate
 * extension for term fields, and one field doesn't justify a second
 * dependency.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Fields;

use Freewp\Flight\Changes;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;

/**
 * The sponsor's website, as term meta. Permanent.
 */
const WEBSITE = 'flight_website';

/**
 * How many creatives or orders a flight's Creative and Order fields load at a
 * time. They load more as the list scrolls or a search is typed, and always
 * hold the saved one, so none is ever out of reach.
 */
const LIMIT = 200;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register_meta', 11 );
	add_filter( 'rwmb_meta_boxes', __NAMESPACE__ . '\\meta_boxes' );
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
 * The flight's and the order's field panels.
 *
 * @param mixed[] $boxes Meta boxes so far.
 * @return mixed[]
 */
function meta_boxes( array $boxes ): array {
	$boxes[] = [
		'id'         => 'flight-schedule',
		'title'      => __( 'Schedule', 'freewp-flight' ),
		'post_types' => [ Records\PLACEMENT ],
		'context'    => 'normal',
		'priority'   => 'high',
		'fields'     => [
			[
				'id'          => 'flight_creative',
				'name'        => __( 'Creative', 'freewp-flight' ),
				'type'        => 'post',
				'post_type'   => [ Records\CREATIVE ],
				'parent'      => true,
				'field_type'  => 'select_advanced',
				'ajax'        => true,
				'placeholder' => __( 'Choose a creative', 'freewp-flight' ),
				'query_args'  => [
					'post_status'    => [ 'publish', 'future', 'draft', 'pending', 'private' ],
					'posts_per_page' => LIMIT,
					'orderby'        => 'title',
					'order'          => 'ASC',
				],
				'desc'        => __( 'The creative this flight places. It is saved as the flight\'s parent.', 'freewp-flight' ),
			],
			[
				'id'          => Orders\LINK,
				'name'        => __( 'Order', 'freewp-flight' ),
				'type'        => 'post',
				'post_type'   => [ Records\ORDER ],
				'field_type'  => 'select_advanced',
				'ajax'        => true,
				'placeholder' => __( 'Choose an order', 'freewp-flight' ),
				'query_args'  => [
					'post_status'    => [ 'publish', 'future', 'draft', 'pending', 'private' ],
					'posts_per_page' => LIMIT,
					'orderby'        => 'title',
					'order'          => 'ASC',
				],
				'desc'        => __( 'The order that authorizes and funds this flight. A Paid or Exclusive flight shows only under an Authorized Paid or Comp order of the same sponsor. A House flight can run without one.', 'freewp-flight' ),
			],
			[
				'id'          => Schedule\KEYS['zone'],
				'name'        => __( 'Zone', 'freewp-flight' ),
				'type'        => 'select',
				'options'     => zone_options(),
				'placeholder' => __( 'Choose a zone', 'freewp-flight' ),
				'desc'        => __( 'The zones the active theme places.', 'freewp-flight' ),
			],
			[
				'id'          => Schedule\KEYS['target'],
				'name'        => __( 'Target', 'freewp-flight' ),
				'type'        => 'select',
				'options'     => target_options(),
				'placeholder' => __( 'Choose a target', 'freewp-flight' ),
				'desc'        => __( 'Any shows wherever no flight of the same tier names the exact target. A flight that names a category never shows where a zone asks for Any.', 'freewp-flight' ),
			],
			[
				'id'       => Schedule\KEYS['starts'],
				'name'     => __( 'Starts', 'freewp-flight' ),
				'type'     => 'date',
				'desc'     => __( 'In the site\'s time zone. The start day is included.', 'freewp-flight' ),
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
				'id'       => Schedule\KEYS['weight'],
				'name'     => __( 'Weight', 'freewp-flight' ),
				'type'     => 'number',
				'min'      => 1,
				'step'     => 1,
				'desc'     => __( 'Its share among flights of the same tier, zone and target. Two flights at 1 take turns evenly.', 'freewp-flight' ),
			],
			[
				'id'   => Schedule\KEYS['cap'],
				'name' => __( 'Frequency cap', 'freewp-flight' ),
				'type' => 'number',
				'min'  => 1,
				'step' => 1,
				'desc' => __( 'Stored, not enforced: on hold, because enforcing it needs storage on the reader\'s device.', 'freewp-flight' ),
			],
			[
				'id'   => Schedule\KEYS['goal'],
				'name' => __( 'Goal', 'freewp-flight' ),
				'type' => 'number',
				'min'  => 1,
				'step' => 1,
				'desc' => __( 'Impressions to deliver. Stored now, used once pacing is built.', 'freewp-flight' ),
			],
		],
	];

	$boxes[] = [
		'id'         => 'flight-order',
		'title'      => __( 'Order', 'freewp-flight' ),
		'post_types' => [ Records\ORDER ],
		'context'    => 'normal',
		'priority'   => 'high',
		'fields'     => [
			[
				'id'          => 'flight_order_sponsor',
				'name'        => __( 'Sponsor', 'freewp-flight' ),
				'type'        => 'taxonomy',
				'taxonomy'    => Records\BRAND,
				'field_type'  => 'select',
				'placeholder' => __( 'Choose a sponsor', 'freewp-flight' ),
				'add_new'     => false,
				'desc'        => __( 'The sponsor this order is with. Every flight linked to the order must be for this sponsor.', 'freewp-flight' ),
			],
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
				'step' => 1,
				'desc' => __( 'One whole number in the currency\'s smallest unit: 75000 for 750.00. The kind says whether it is cash or assigned value.', 'freewp-flight' ),
			],
			[
				'id'         => Orders\KEYS['currency'],
				'name'       => __( 'Currency', 'freewp-flight' ),
				'type'       => 'text',
				'size'       => 4,
				'attributes' => [ 'maxlength' => 3 ],
				'desc'       => __( 'Three-letter ISO code in capitals, such as USD.', 'freewp-flight' ),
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
				'id'         => Changes\REASON_FIELD,
				'name'       => __( 'Reason for a status change', 'freewp-flight' ),
				'type'       => 'text',
				'save_field' => false,
				'attributes' => [ 'maxlength' => Changes\REASON_LENGTH ],
				'desc'       => __( 'Required when you change the status, such as "Paused: creative update". It goes into the status log below, with who and when. It is not kept as a field, so it starts empty each time.', 'freewp-flight' ),
			],
		],
	];

	return $boxes;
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
