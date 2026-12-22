<?php
/**
 * The form that books a package on one screen, the fields it shares with the
 * other forms of a booking, and what is done when one is sent.
 *
 * The script (assets/bookings.js) shows the last day, the places taken on those days and
 * the sponsor's own messages as the form is filled. Without it the form works
 * the same, and says so after saving.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Bookings\Screen\Form;

use Freewp\Flight\Bookings;
use Freewp\Flight\Bookings\Actions;
use Freewp\Flight\Bookings\Screen;
use Freewp\Flight\Creative;
use Freewp\Flight\Fields;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones\Screen as Panes;
use Freewp\Flight\Zones\Screen\Form as Zone_Form;
use WP_Error;

/**
 * The admin-post action, also its nonce.
 */
const ACTION = 'freewp_flight_booking';

/**
 * What a form may do to a booking.
 */
const DOES = [ 'book', 'publish', 'message', 'move', 'hold', 'pause', 'resume', 'end', 'cancel', 'renew' ];

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\\receive' );
}

/**
 * The messages there are, each with its sponsor, by ID.
 *
 * @param int $sponsor Only this sponsor's, or 0 for every one.
 * @return array<int, array{name: string, sponsor: int}>
 */
function messages( int $sponsor = 0 ): array {
	$messages = [];
	foreach ( Records\every( Records\CREATIVE, [ 'publish', 'draft', 'pending', 'private', 'future' ] ) as $post ) {
		$of = Orders\sponsors( $post->ID );
		if ( 1 !== count( $of ) || ( $sponsor > 0 && $sponsor !== $of[0] ) ) {
			continue;
		}
		$name = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'freewp-flight' );
		/* translators: %s: message name. */
		$messages[ $post->ID ] = [
			'name'    => 'publish' === $post->post_status ? $name : sprintf( __( '%s (draft)', 'freewp-flight' ), $name ),
			'sponsor' => $of[0],
		];
	}

	return $messages;
}

/**
 * What the form's script needs of each package: its term, its places, its
 * price and who has it when.
 *
 * @param array<int, package_array> $packages The packages.
 * @param list<order_array>         $orders   Every order.
 * @return array<int, array{length: int, unit: string, first: bool, places: int, price: string, currency: string, taken: list<array{starts: string, ends: string, places: int}>}>
 */
function for_script( array $packages, array $orders ): array {
	$today = Schedule\today();
	$data  = [];
	foreach ( $packages as $package ) {
		$taken = [];
		foreach ( Bookings\during( $package['id'], $orders, $today, '9999-12-31', $today ) as $order ) {
			$taken[] = [
				'starts' => $order['starts'],
				'ends'   => $order['ends'],
				'places' => max( 1, $order['places'] ),
			];
		}
		$data[ $package['id'] ] = [
			'length'   => $package['length'],
			'unit'     => $package['unit'],
			'first'    => $package['first'],
			'places'   => $package['places'],
			'price'    => Packages\typed( $package['amount'], $package['currency'] ),
			'currency' => $package['currency'],
			'taken'    => $taken,
		];
	}

	return $data;
}

/**
 * Print the form for a new booking.
 *
 * @param list<order_array> $orders Every order.
 */
function render( array $orders ): void {
	$packages = array_filter( Packages\load(), static fn ( array $package ): bool => $package['offered'] );

	echo '<header class="flight-detail"><h2 id="flight-booking-title">' . esc_html__( 'New booking', 'freewp-flight' ) . '</h2></header>';
	if ( [] === $packages ) {
		printf(
			'<p>%1$s</p><p class="flight-actions"><a class="button button-primary" href="%2$s">%3$s</a> <a class="button" href="%4$s">%5$s</a></p>',
			esc_html__( 'You book from a package: what you sell, written once. Write one first, or build an order and its flights by hand.', 'freewp-flight' ),
			esc_url( Packages\Screen\address( 0, [ 'new' => 'yes' ] ) ),
			esc_html__( 'Write a package', 'freewp-flight' ),
			esc_url( admin_url( 'post-new.php?post_type=' . Records\ORDER ) ),
			esc_html__( 'Build it by hand', 'freewp-flight' )
		);
		return;
	}
	$chosen   = absint( Panes\asked( 'package' ) );
	$starts   = Panes\asked( 'starts' );
	$sponsors = Fields\sponsor_options();

	Screen\open_form( 0, 'book', 'flight-book' );
	?>
	<div class="flight-form">
		<div class="flight-form__column">
			<div class="flight-pair">
				<p class="flight-field">
					<label for="flight-sponsor"><?php esc_html_e( 'Sponsor', 'freewp-flight' ); ?></label>
					<select id="flight-sponsor" name="sponsor">
						<option value="0"><?php echo [] === $sponsors ? esc_html__( 'None yet', 'freewp-flight' ) : esc_html__( 'Choose one', 'freewp-flight' ); ?></option>
						<?php foreach ( $sponsors as $id => $name ) : ?>
							<option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p class="flight-field">
					<label for="flight-new-sponsor"><?php esc_html_e( 'or a new one', 'freewp-flight' ); ?></label>
					<input type="text" id="flight-new-sponsor" name="new_sponsor" maxlength="80" autocomplete="off">
				</p>
			</div>
			<p class="flight-field">
				<label for="flight-package"><?php esc_html_e( 'Package', 'freewp-flight' ); ?></label>
				<select id="flight-package" name="package" required data-flight-packages="<?php echo esc_attr( (string) wp_json_encode( for_script( $packages, $orders ) ) ); ?>">
					<?php if ( ! isset( $packages[ $chosen ] ) ) : ?>
						<option value=""><?php esc_html_e( 'Choose one', 'freewp-flight' ); ?></option>
					<?php endif; ?>
					<?php foreach ( $packages as $package ) : ?>
						<option value="<?php echo esc_attr( (string) $package['id'] ); ?>"<?php selected( $chosen, $package['id'] ); ?>><?php echo esc_html( $package['name'] . ', ' . Packages\Screen\in_short( $package ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php term_fields( Orders\is_day( $starts ) ? $starts : '', '', $packages[ $chosen ] ?? null ); ?>
			<p class="flight-taken" id="flight-taken" role="status" hidden></p>
			<div class="flight-pair">
				<p class="flight-field">
					<label for="flight-places"><?php esc_html_e( 'Places', 'freewp-flight' ); ?></label>
					<input type="number" class="small-text" id="flight-places" name="places" min="1" max="<?php echo esc_attr( (string) Packages\MOST ); ?>" value="1">
				</p>
				<?php hold_field( '' ); ?>
			</div>
		</div>
		<div class="flight-form__column">
			<div class="flight-pair">
				<p class="flight-field">
					<label for="flight-kind"><?php esc_html_e( 'Kind', 'freewp-flight' ); ?></label>
					<select id="flight-kind" name="kind">
						<?php foreach ( array_intersect_key( Orders\kind_labels(), array_flip( Orders\KINDS_FOR['paid'] ) ) as $kind => $label ) : ?>
							<option value="<?php echo esc_attr( $kind ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<div class="flight-field">
					<label for="flight-price"><?php esc_html_e( 'Price agreed', 'freewp-flight' ); ?></label>
					<span class="flight-together">
						<input type="text" inputmode="decimal" id="flight-price" name="price" size="8" aria-describedby="flight-price-help">
						<input type="text" id="flight-currency" name="currency" size="4" maxlength="3" aria-label="<?php esc_attr_e( 'Currency code', 'freewp-flight' ); ?>">
					</span>
					<span class="description" id="flight-price-help"><?php esc_html_e( 'Empty is the package\'s price.', 'freewp-flight' ); ?></span>
				</div>
			</div>
			<?php message_fields( messages(), 'later' ); ?>
			<p class="flight-actions"><button type="submit" class="button button-primary" data-flight-do="book"><?php esc_html_e( 'Book it', 'freewp-flight' ); ?></button></p>
		</div>
	</div>
	</form>
	<?php
}

/**
 * Print the two dates.
 *
 * @param string             $starts  The first day.
 * @param string             $ends    The last.
 * @param package_array|null $package The package the last day comes from, when it is left empty.
 */
function term_fields( string $starts, string $ends, ?array $package = null ): void {
	?>
	<div class="flight-pair">
		<p class="flight-field">
			<label for="flight-starts"><?php esc_html_e( 'First day', 'freewp-flight' ); ?></label>
			<input type="date" id="flight-starts" name="starts" value="<?php echo esc_attr( $starts ); ?>" required>
		</p>
		<p class="flight-field">
			<label for="flight-ends"><?php esc_html_e( 'Last day', 'freewp-flight' ); ?></label>
			<input type="date" id="flight-ends" name="ends" value="<?php echo esc_attr( $ends ); ?>"<?php echo null === $package ? '' : ' data-flight-term="' . esc_attr( (string) wp_json_encode( [ $package['length'], $package['unit'] ] ) ) . '"'; ?>>
			<?php if ( '' === $ends ) : ?>
				<span class="description"><?php esc_html_e( 'Empty is the package\'s term.', 'freewp-flight' ); ?></span>
			<?php endif; ?>
		</p>
	</div>
	<?php
}

/**
 * Print the day a hold ends.
 *
 * @param string $hold The day, or ''.
 */
function hold_field( string $hold ): void {
	?>
	<p class="flight-field">
		<label for="flight-hold"><?php esc_html_e( 'Hold until', 'freewp-flight' ); ?></label>
		<input type="date" id="flight-hold" name="hold" value="<?php echo esc_attr( $hold ); ?>">
		<span class="description"><?php esc_html_e( 'Then its places open again. Empty has no end.', 'freewp-flight' ); ?></span>
	</p>
	<?php
}

/**
 * Print the ways to give a message: one there is, a text ad written here, or
 * later.
 *
 * @param array<int, array{name: string, sponsor: int}> $messages From messages().
 * @param string                                        $chosen   The way chosen first.
 * @param bool                                          $later    Whether it can be given later.
 */
function message_fields( array $messages, string $chosen, bool $later = true ): void {
	$ways = ( $later ? [ 'later' => __( 'Later', 'freewp-flight' ) ] : [] ) + [
		'write' => __( 'Write a text ad', 'freewp-flight' ),
		'have'  => __( 'One they have', 'freewp-flight' ),
	];
	echo '<fieldset class="flight-field"><legend>' . esc_html__( 'Message', 'freewp-flight' ) . '</legend><div class="flight-checks">';
	foreach ( $ways as $way => $label ) {
		printf( '<label><input type="radio" name="way" value="%1$s"%2$s> %3$s</label>', esc_attr( $way ), checked( $way, $chosen, false ), esc_html( $label ) );
	}
	echo '</div></fieldset><p class="flight-field" data-flight-way="have"><label for="flight-message">' . esc_html__( 'Which one', 'freewp-flight' ) . '</label><select id="flight-message" name="message"><option value="0">' . esc_html__( 'Choose one', 'freewp-flight' ) . '</option>';
	foreach ( $messages as $id => $message ) {
		printf( '<option value="%1$d" data-sponsor="%2$d">%3$s</option>', (int) $id, (int) $message['sponsor'], esc_html( $message['name'] ) );
	}
	echo '</select></p><div data-flight-way="write" class="flight-pair">';
	foreach ( Creative\FORMATS['text'] as $name => $limit ) {
		printf(
			'<p class="flight-field" data-flight-text="%1$s"><label for="flight-text-%1$s">%2$s</label><input type="%3$s" id="flight-text-%1$s" name="text[%1$s]"%4$s></p>',
			esc_attr( $name ),
			esc_html( Creative\label( $name ) ),
			'url' === $name ? 'url' : 'text',
			$limit > 0 ? ' maxlength="' . esc_attr( (string) $limit ) . '"' : ''
		);
	}
	echo '</div>';
}

/**
 * A posted value as one line of text.
 *
 * @param string $name The field.
 */
function posted( string $name ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- receive() checks the nonce before any of this is read.
	return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
}

/**
 * The message a form gives: one the sponsor has, a text ad written in it, or
 * none.
 *
 * @param int $sponsor The sponsor.
 * @return int|WP_Error Its ID, or 0 for none.
 */
function posted_message( int $sponsor ): int|WP_Error {
	if ( 'have' === posted( 'way' ) ) {
		return absint( posted( 'message' ) );
	}
	if ( 'write' !== posted( 'way' ) ) {
		return 0;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- receive() checked it.
	$text   = isset( $_POST['text'] ) && is_array( $_POST['text'] ) ? map_deep( wp_unslash( $_POST['text'] ), 'sanitize_text_field' ) : [];
	$fields = [];
	foreach ( is_array( $text ) ? array_intersect_key( $text, Creative\FORMATS['text'] ) : [] as $name => $value ) {
		if ( is_string( $value ) && '' !== $value ) {
			$fields[ (string) $name ] = $value;
		}
	}

	return [] === $fields ? 0 : Actions\write_message( $sponsor, $fields );
}

/**
 * Book what the form asks for.
 *
 * @return int|WP_Error The order's ID.
 */
function book(): int|WP_Error {
	$currency = strtoupper( posted( 'currency' ) );
	$package  = Packages\find( absint( posted( 'package' ) ) );
	$currency = '' === $currency ? $package['currency'] ?? '' : $currency;
	$amount   = Packages\amount( posted( 'price' ), $currency );
	if ( '' !== posted( 'price' ) && '' === $amount ) {
		return Actions\refuse( __( 'That price isn\'t an amount in its currency, such as 250 or 250.00.', 'freewp-flight' ) );
	}
	if ( ! Orders\is_day( posted( 'starts' ) ) || null === $package ) {
		// Before a sponsor or a message is made for nothing.
		return Actions\refuse( __( 'Choose a package and a first day.', 'freewp-flight' ) );
	}
	$name    = posted( 'new_sponsor' );
	$sponsor = '' === $name ? absint( posted( 'sponsor' ) ) : Actions\sponsor_named( $name );
	if ( $sponsor instanceof WP_Error || 0 === $sponsor ) {
		return $sponsor instanceof WP_Error ? $sponsor : Actions\refuse( __( 'Choose a sponsor, or name a new one.', 'freewp-flight' ) );
	}
	$message = posted_message( $sponsor );

	return $message instanceof WP_Error ? $message : Actions\book(
		[
			'sponsor'  => $sponsor,
			'package'  => $package['id'],
			'starts'   => posted( 'starts' ),
			'ends'     => posted( 'ends' ),
			'places'   => absint( posted( 'places' ) ),
			'kind'     => 'comp' === posted( 'kind' ) ? 'comp' : 'paid',
			'amount'   => $amount,
			'currency' => $currency,
			'hold'     => posted( 'hold' ),
			'messages' => $message > 0 ? [ $message ] : [],
		]
	);
}

/**
 * Give a booking the message the form holds.
 *
 * @param int $id The order.
 * @return int|WP_Error The order's ID.
 */
function give_message( int $id ): int|WP_Error {
	$order = Actions\find( $id );
	if ( $order instanceof WP_Error ) {
		return $order;
	}
	$message = posted_message( $order['sponsors'][0] ?? 0 );
	if ( 0 === $message ) {
		return Actions\refuse( __( 'Choose a message or write one.', 'freewp-flight' ) );
	}

	return $message instanceof WP_Error ? $message : Actions\add_message( $id, $message, absint( posted( 'instead' ) ) );
}

/**
 * Do what a form asks, then go to the booking.
 */
function receive(): void {
	Zone_Form\administrators_only();
	check_admin_referer( ACTION );

	$id   = Zone_Form\posted_id();
	$does = posted( 'do' );
	$done = match ( $does ) {
		'book'    => book(),
		'publish' => Actions\publish( $id ),
		'message' => give_message( $id ),
		'move'    => Actions\move( $id, posted( 'starts' ), posted( 'ends' ) ),
		'hold'    => Actions\hold( $id, posted( 'hold' ) ),
		'pause'   => Actions\set_state( $id, 'paused', __( 'Paused from Bookings', 'freewp-flight' ) ),
		'resume'  => Actions\set_state( $id, 'authorized', __( 'Resumed from Bookings', 'freewp-flight' ) ),
		'end'     => Actions\end( $id, posted( 'reason' ) ),
		'cancel'  => Actions\set_state( $id, 'cancelled', posted( 'reason' ) ),
		'renew'   => Actions\renew( $id, posted( 'starts' ), posted( 'ends' ), posted( 'hold' ) ),
		default   => Actions\refuse( __( 'Nothing to do.', 'freewp-flight' ) ),
	};
	if ( $done instanceof WP_Error ) {
		wp_die(
			esc_html( $done->get_error_message() ),
			esc_html__( 'Not saved', 'freewp-flight' ),
			[
				'response'  => 400,
				'back_link' => true,
			]
		);
	}
	wp_safe_redirect( Screen\address( $done, array_filter( [
		'saved' => 'book' === $does ? 'booked' : $does,
		'tab'   => in_array( $does, [ 'move', 'hold' ], true ) ? 'dates' : '',
	] ) ) );
	exit;
}
