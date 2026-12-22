<?php
/**
 * Packages: the Packages screen, the list of packages beside the chosen one's
 * form. What is chosen is what is saved, and nothing is required but the
 * name; whatever is missing is listed as a problem.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Packages\Screen;

use Freewp\Flight\Admin;
use Freewp\Flight\Bookings;
use Freewp\Flight\Fields;
use Freewp\Flight\Packages;
use Freewp\Flight\Pages;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use Freewp\Flight\Zones\Screen as Panes;
use Freewp\Flight\Zones\Screen\Form;
use WP_Error;

/**
 * The screen's page slug.
 */
const SLUG = 'flight-packages';

/**
 * The admin-post actions and nonces: save a package, delete one.
 */
const SAVE   = 'freewp_flight_package_save';
const DELETE = 'freewp_flight_package_delete';

/**
 * Hook in.
 */
function bootstrap(): void {
	// After Zones, which is at 11 too and starts first.
	add_action( 'admin_menu', __NAMESPACE__ . '\\register', 11 );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\assets' );
	add_action( 'admin_post_' . SAVE, __NAMESPACE__ . '\\save' );
	add_action( 'admin_post_' . DELETE, __NAMESPACE__ . '\\delete' );
}

/**
 * Add Packages to the Flight menu.
 */
function register(): void {
	add_submenu_page( Admin\SLUG, __( 'Flight packages', 'freewp-flight' ), __( 'Packages', 'freewp-flight' ), Admin\CAPABILITY, SLUG, __NAMESPACE__ . '\\render' );
}

/**
 * The screen's style and scripts: the panes, and the search field for pages.
 *
 * @param string $hook The screen's hook.
 */
function assets( string $hook ): void {
	if ( str_ends_with( $hook, '_' . SLUG ) ) {
		Panes\enqueue();
		Fields\enqueue_pages();
	}
}

/**
 * The address of the screen, or of one package on it.
 *
 * @param int                   $id   The package, or 0.
 * @param array<string, string> $more More query arguments.
 */
function address( int $id = 0, array $more = [] ): string {
	return add_query_arg( array_filter( [
		'page'    => SLUG,
		'package' => $id > 0 ? (string) $id : '',
	] + $more ), admin_url( 'admin.php' ) );
}

/**
 * A package with nothing chosen, for a new one's form. Pure.
 *
 * @return package_array
 */
function blank(): array {
	return [
		'id'       => 0,
		'name'     => '',
		'offered'  => true,
		'about'    => '',
		'zones'    => [],
		'on'       => '',
		'length'   => 0,
		'unit'     => '',
		'first'    => false,
		'places'   => 0,
		'amount'   => '',
		'currency' => '',
		'tier'     => '',
	];
}

/**
 * A posted form as Packages\changes() takes it. The price is typed as money
 * is written; one that can't be read is kept as typed and listed as a
 * problem. Pure.
 *
 * @param array<mixed> $posted The form, unslashed.
 * @return array<string, mixed>
 */
function posted( array $posted ): array {
	$text     = static fn ( string $name ): string => is_string( $posted[ $name ] ?? null ) ? trim( $posted[ $name ] ) : '';
	$currency = strtoupper( $text( 'currency' ) );
	$amount   = Packages\amount( $text( 'price' ), $currency );

	return [
		'name'     => $text( 'name' ),
		'offered'  => 'on' === $text( 'state' ),
		'about'    => $text( 'about' ),
		'zones'    => is_array( $posted['zones'] ?? null ) ? $posted['zones'] : [],
		'on'       => $text( 'on' ),
		'length'   => $text( 'length' ),
		'unit'     => $text( 'unit' ),
		'first'    => 'yes' === $text( 'first' ),
		'places'   => $text( 'places' ),
		'amount'   => '' === $amount ? $text( 'price' ) : $amount,
		'currency' => $currency,
		'tier'     => $text( 'tier' ),
	];
}

/**
 * Print the screen.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}
	$packages = Packages\load();
	$id       = absint( Panes\asked( 'package' ) );
	$new      = 'yes' === Panes\asked( 'new' ) || [] === $packages;
	$chosen   = $new ? blank() : ( $packages[ $id ] ?? $packages[ array_key_first( $packages ) ] );

	echo '<div class="wrap flight-screen" id="flight-packages">';
	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Packages', 'freewp-flight' ) . '</h1> ';
	printf( '<a class="page-title-action" href="%1$s">%2$s</a><hr class="wp-header-end">', esc_url( address( 0, [ 'new' => 'yes' ] ) ), esc_html__( 'New package', 'freewp-flight' ) );
	notice();

	printf( '<div class="flight-panes flight-panes--two%s">', $new || $id > 0 ? ' is-chosen' : '' );
	printf( '<nav class="flight-panes__list" aria-label="%s"><ul>', esc_attr__( 'Your packages', 'freewp-flight' ) );
	foreach ( $packages as $package ) {
		printf(
			'<li><a href="%1$s" data-flight-package="%2$d"%3$s><strong>%4$s</strong><span>%5$s</span><span class="flight-state" data-state="%6$s">%7$s</span></a></li>',
			esc_url( address( $package['id'] ) ),
			(int) $package['id'],
			$package['id'] === $chosen['id'] ? ' aria-current="page"' : '',
			esc_html( $package['name'] ),
			esc_html( in_short( $package ) ),
			$package['offered'] ? 'live' : 'off',
			$package['offered'] ? esc_html__( 'Offered', 'freewp-flight' ) : esc_html__( 'Off', 'freewp-flight' )
		);
	}
	if ( [] === $packages ) {
		echo '<li class="flight-panes__none">' . esc_html__( 'None yet. Write the first one here, then book it as often as you like.', 'freewp-flight' ) . '</li>';
	}
	echo '</ul></nav><section class="flight-panes__detail" aria-labelledby="flight-package-title">';
	if ( [] !== $packages ) {
		printf( '<p class="flight-panes__back"><a href="%1$s">%2$s</a></p>', esc_url( address() ), esc_html__( 'All packages', 'freewp-flight' ) );
	}
	render_package( $chosen );
	echo '</section></div></div>';
}

/**
 * Say what was just done.
 */
function notice(): void {
	$said = [
		'made'    => __( 'The package is made.', 'freewp-flight' ),
		'yes'     => __( 'Saved. Bookings already made keep what they were booked with.', 'freewp-flight' ),
		'deleted' => __( 'The package is deleted.', 'freewp-flight' ),
	][ Panes\asked( 'saved' ) ] ?? '';
	if ( '' !== $said ) {
		printf( '<div class="notice notice-success is-dismissible" role="status" data-flight-saved><p>%s</p></div>', esc_html( $said ) );
	}
}

/**
 * A package in a few words: its price, its term and its places.
 *
 * @param package_array $package The package.
 */
function in_short( array $package ): string {
	return implode(
		' · ',
		[
			Packages\price( $package ),
			Packages\term_text( $package['length'], $package['unit'] ),
			/* translators: %d: number of places. */
			sprintf( _n( '%d place', '%d places', $package['places'], 'freewp-flight' ), $package['places'] ),
		]
	);
}

/**
 * Print one package's form.
 *
 * @param package_array $package The package, or blank().
 */
function render_package( array $package ): void {
	$new    = 0 === $package['id'];
	$action = admin_url( 'admin-post.php' );

	printf( '<header class="flight-detail"><h2 id="flight-package-title">%s</h2>', esc_html( $new ? __( 'New package', 'freewp-flight' ) : $package['name'] ) );
	if ( ! $new && $package['offered'] ) {
		printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( Bookings\Screen\address( 0, [
			'new'     => 'yes',
			'package' => (string) $package['id'],
		] ) ), esc_html__( 'Book it', 'freewp-flight' ) );
	}
	echo '</header>';
	foreach ( $new ? [] : Packages\found_problems( $package ) as $problem ) {
		printf( '<div class="notice notice-warning inline" data-flight-package-problem><p>%s</p></div>', esc_html( $problem ) );
	}

	printf( '<form method="post" action="%1$s" id="flight-package-form"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="id" value="%3$d">', esc_url( $action ), esc_attr( SAVE ), (int) $package['id'] );
	wp_nonce_field( SAVE );
	fields( $package );
	printf( '<p class="flight-actions"><button type="submit" class="button button-primary">%s</button>', $new ? esc_html__( 'Make the package', 'freewp-flight' ) : esc_html__( 'Save', 'freewp-flight' ) );
	if ( ! $new && ! Packages\in_use( $package['id'] ) ) {
		echo ' <button type="submit" form="flight-package-delete" class="button button-link-delete">' . esc_html__( 'Delete this package', 'freewp-flight' ) . '</button>';
	}
	echo '</p></form>';
	if ( ! $new ) {
		printf( '<form method="post" action="%1$s" id="flight-package-delete"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="id" value="%3$d">', esc_url( $action ), esc_attr( DELETE ), (int) $package['id'] );
		wp_nonce_field( DELETE );
		echo '</form>';
	}
}

/**
 * Print the fields.
 *
 * @param package_array $package The package.
 */
function fields( array $package ): void {
	$units = [
		'day'   => __( 'days', 'freewp-flight' ),
		'week'  => __( 'weeks', 'freewp-flight' ),
		'month' => __( 'months', 'freewp-flight' ),
	];
	$zones = array_map( static fn ( array $zone ): string => $zone['label'], Zones\all() );
	$price = Packages\typed( $package['amount'], $package['currency'] );
	?>
	<div class="flight-form">
		<div class="flight-form__column">
			<p class="flight-field">
				<label for="flight-package-name"><?php esc_html_e( 'Name', 'freewp-flight' ); ?></label>
				<input type="text" id="flight-package-name" name="name" value="<?php echo esc_attr( $package['name'] ); ?>" maxlength="80" required autocomplete="off">
			</p>
			<p class="flight-field">
				<label for="flight-package-about"><?php esc_html_e( 'What a sponsor gets', 'freewp-flight' ); ?></label>
				<textarea id="flight-package-about" name="about" rows="2"><?php echo esc_textarea( $package['about'] ); ?></textarea>
			</p>
			<div class="flight-pair">
				<div class="flight-field" role="group" aria-labelledby="flight-package-term">
					<strong id="flight-package-term"><?php esc_html_e( 'Runs for', 'freewp-flight' ); ?></strong>
					<span class="flight-together">
						<input type="number" class="small-text" name="length" aria-label="<?php esc_attr_e( 'How many', 'freewp-flight' ); ?>" min="1" max="<?php echo esc_attr( (string) Packages\MOST ); ?>" value="<?php echo $package['length'] > 0 ? esc_attr( (string) $package['length'] ) : ''; ?>">
						<select name="unit" aria-label="<?php esc_attr_e( 'Days, weeks or months', 'freewp-flight' ); ?>">
							<option value=""><?php esc_html_e( 'Choose', 'freewp-flight' ); ?></option>
							<?php foreach ( $units as $unit => $label ) : ?>
								<option value="<?php echo esc_attr( $unit ); ?>"<?php selected( $package['unit'], $unit ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<label><input type="checkbox" name="first" value="yes"<?php checked( $package['first'] ); ?>> <?php esc_html_e( 'Starts on the 1st', 'freewp-flight' ); ?></label>
				</div>
				<div class="flight-field" role="group" aria-labelledby="flight-package-price">
					<strong id="flight-package-price"><?php esc_html_e( 'Price', 'freewp-flight' ); ?></strong>
					<span class="flight-together">
						<input type="text" inputmode="decimal" name="price" size="8" aria-label="<?php esc_attr_e( 'Price', 'freewp-flight' ); ?>" value="<?php echo esc_attr( '' === $price ? $package['amount'] : $price ); ?>">
						<input type="text" name="currency" size="4" maxlength="3" aria-label="<?php esc_attr_e( 'Currency code', 'freewp-flight' ); ?>" placeholder="USD" value="<?php echo esc_attr( $package['currency'] ); ?>">
					</span>
					<span class="description"><?php esc_html_e( 'Leave empty for "Ask".', 'freewp-flight' ); ?></span>
				</div>
			</div>
			<fieldset class="flight-field">
				<legend><?php esc_html_e( 'State', 'freewp-flight' ); ?></legend>
				<div class="flight-checks">
					<label><input type="radio" name="state" value="on"<?php checked( $package['offered'] ); ?>> <?php esc_html_e( 'Offered', 'freewp-flight' ); ?></label>
					<label><input type="radio" name="state" value="off"<?php checked( ! $package['offered'] ); ?>> <?php esc_html_e( 'Off: no new bookings', 'freewp-flight' ); ?></label>
				</div>
			</fieldset>
		</div>
		<div class="flight-form__column">
			<fieldset class="flight-field">
				<legend><?php esc_html_e( 'Zones', 'freewp-flight' ); ?></legend>
				<div class="flight-checks"><?php Form\checkboxes( 'zones', $zones, $package['zones'] ); ?></div>
			</fieldset>
			<p class="flight-field">
				<label for="flight-package-places"><?php esc_html_e( 'Places', 'freewp-flight' ); ?></label>
				<input type="number" class="small-text" id="flight-package-places" name="places" min="1" max="<?php echo esc_attr( (string) Packages\MOST ); ?>" value="<?php echo $package['places'] > 0 ? esc_attr( (string) $package['places'] ) : ''; ?>">
				<span class="description"><?php esc_html_e( 'How many sponsors share it. Four is a quarter each when all are sold.', 'freewp-flight' ); ?></span>
			</p>
			<div class="flight-field flight-form__field">
				<label for="flight-package-on"><?php esc_html_e( 'Only on these pages', 'freewp-flight' ); ?></label>
				<input type="text" id="flight-package-on" name="on" value="<?php echo esc_attr( $package['on'] ); ?>" data-flight-pages="<?php echo esc_attr( (string) wp_json_encode( (object) Pages\labels( $package['on'] ) ) ); ?>">
				<span class="description"><?php esc_html_e( 'Pages, categories, tags or whole sections. Empty is everywhere its zones are.', 'freewp-flight' ); ?></span>
			</div>
			<fieldset class="flight-field">
				<legend><?php esc_html_e( 'Tier', 'freewp-flight' ); ?></legend>
				<div class="flight-checks">
					<?php foreach ( array_intersect_key( Schedule\tier_labels(), array_flip( Packages\TIERS ) ) as $tier => $label ) : ?>
						<label><input type="radio" name="tier" value="<?php echo esc_attr( $tier ); ?>"<?php checked( $package['tier'], $tier ); ?>> <?php echo esc_html( 'exclusive' === $tier ? __( 'Exclusive: one sponsor only', 'freewp-flight' ) : $label ); ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
		</div>
	</div>
	<?php
}

/**
 * Save the form, then go back to the package.
 */
function save(): void {
	Form\administrators_only();
	check_admin_referer( SAVE );

	$id = Form\posted_id();
	if ( $id > 0 && null === Packages\find( $id ) ) {
		wp_die( esc_html__( 'That package is gone.', 'freewp-flight' ), 404 );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, HM.Security.ValidatedSanitizedInput.InputNotSanitized -- Packages\changes() keeps only values it knows, and makes text plain.
	$changes = Packages\changes( posted( wp_unslash( $_POST ) ) );
	$saved   = '' === ( $changes['name'] ?? '' ) ? new WP_Error() : Packages\write( $id, $changes );
	if ( $saved instanceof WP_Error ) {
		wp_die( esc_html__( 'A package needs a name. Go back and give it one.', 'freewp-flight' ), 400 );
	}
	wp_safe_redirect( address( $saved, [ 'saved' => 0 === $id ? 'made' : 'yes' ] ) );
	exit;
}

/**
 * Delete a package that was never booked.
 */
function delete(): void {
	Form\administrators_only();
	check_admin_referer( DELETE );

	$id = Form\posted_id();
	if ( null === Packages\find( $id ) || ! wp_delete_post( $id, true ) instanceof \WP_Post ) {
		wp_die( esc_html__( 'That package has bookings, so it can be switched off but not deleted.', 'freewp-flight' ), 409 );
	}
	wp_safe_redirect( address( 0, [ 'saved' => 'deleted' ] ) );
	exit;
}
