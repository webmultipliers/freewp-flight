<?php
/**
 * The form that makes and changes a zone: its name, what it can show, where
 * it goes and on which content. The Zones screen and the first run print the
 * same fields.
 *
 * What is chosen is what is saved. Nothing is required but the name, which a
 * new zone's slug is made from; whatever is missing is listed as a problem.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Zones\Screen\Form;

use Freewp\Flight\Admin;
use Freewp\Flight\Records;
use Freewp\Flight\Spots;
use Freewp\Flight\Start;
use Freewp\Flight\Zones;
use Freewp\Flight\Zones\Screen;
use WP_Error;

/**
 * The admin-post actions and nonces: save a zone, delete one.
 */
const SAVE   = 'freewp_flight_zone_save';
const DELETE = 'freewp_flight_zone_delete';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_post_' . SAVE, __NAMESPACE__ . '\\save' );
	add_action( 'admin_post_' . DELETE, __NAMESPACE__ . '\\delete' );
}

/**
 * A spot with nothing chosen, for a new zone's form. Pure.
 *
 * @return spot_array
 */
function blank(): array {
	return [
		'id'      => 0,
		'slug'    => '',
		'name'    => '',
		'on'      => true,
		'formats' => [],
		'where'   => '',
		'number'  => 0,
		'pages'   => [],
		'rule'    => '',
		'terms'   => [],
		'min'     => 0,
	];
}

/**
 * A posted form as Spots\changes() takes it. A box nobody ticked isn't
 * posted, so each list the form holds is there even when empty. Pure.
 *
 * @param array<mixed> $posted The form, unslashed.
 * @return array<string, mixed>
 */
function posted( array $posted ): array {
	return [
		'name'    => $posted['name'] ?? '',
		'on'      => 'on' === ( $posted['state'] ?? '' ),
		'formats' => is_array( $posted['formats'] ?? null ) ? $posted['formats'] : [],
		'where'   => $posted['where'] ?? '',
		'number'  => $posted['number'] ?? '',
		'pages'   => is_array( $posted['pages'] ?? null ) ? $posted['pages'] : [],
		'rule'    => $posted['rule'] ?? '',
		'terms'   => is_array( $posted['terms'] ?? null ) ? $posted['terms'] : [],
		'min'     => $posted['min'] ?? '',
	];
}

/**
 * The terms a zone can be limited to, by ID: every public taxonomy that has
 * parents, such as categories.
 *
 * @return array<int, string> Names, with the taxonomy's where there are several.
 */
function terms(): array {
	$taxonomies = get_taxonomies(
		[
			'public'       => true,
			'hierarchical' => true,
		],
		'objects'
	);
	$found      = [] === $taxonomies ? [] : get_terms(
		[
			'taxonomy'   => array_keys( $taxonomies ),
			'hide_empty' => false,
			'orderby'    => 'name',
			'number'     => Records\MOST,
		]
	);
	$names      = [];
	foreach ( is_array( $found ) ? $found : [] as $term ) {
		if ( $term instanceof \WP_Term ) {
			$of = $taxonomies[ $term->taxonomy ]->labels->singular_name ?? $term->taxonomy;
			/* translators: 1: term name, 2: taxonomy name, such as Category. */
			$names[ $term->term_id ] = count( $taxonomies ) > 1 ? sprintf( __( '%1$s (%2$s)', 'freewp-flight' ), $term->name, is_string( $of ) ? $of : $term->taxonomy ) : $term->name;
		}
	}

	return $names;
}

/**
 * The names of the kinds of page.
 *
 * @return array<string, string>
 */
function page_labels(): array {
	$labels = [];
	foreach ( Spots\types() as $type => $name ) {
		$labels[ 'type:' . $type ] = $name;
	}

	return $labels + [
		'home'    => __( 'The blog page', 'freewp-flight' ),
		'archive' => __( 'Categories and archives', 'freewp-flight' ),
		'search'  => __( 'Search results', 'freewp-flight' ),
	];
}

/**
 * Print a group of checkboxes.
 *
 * @param string                    $name   The field.
 * @param array<int|string, string> $labels Choices.
 * @param array<int, int|string>    $chosen The saved values. One that isn't offered stays, and says so.
 * @param array<int|string, string> $shown  For each value, the places it belongs to, for the form's script.
 */
function checkboxes( string $name, array $labels, array $chosen, array $shown = [] ): void {
	foreach ( $chosen as $value ) {
		/* translators: %s: a saved value that no longer exists. */
		$labels[ $value ] ??= sprintf( __( '%s (gone)', 'freewp-flight' ), $value );
	}
	foreach ( $labels as $value => $label ) {
		printf(
			'<label%5$s><input type="checkbox" name="%1$s[]" value="%2$s"%3$s> %4$s</label>',
			esc_attr( $name ),
			esc_attr( (string) $value ),
			checked( in_array( (string) $value, array_map( 'strval', $chosen ), true ), true, false ),
			esc_html( $label ),
			isset( $shown[ $value ] ) ? ' data-flight-for="' . esc_attr( $shown[ $value ] ) . '"' : ''
		);
	}
}

/**
 * Print the fields.
 *
 * @param spot_array $spot The zone, or blank().
 */
function fields( array $spot ): void {
	$auto = implode( ' ', array_diff( Spots\WHERE, [ 'block' ] ) );
	?>
	<div class="flight-form">
		<div class="flight-form__column">
			<p class="flight-field">
				<label for="flight-zone-name"><?php esc_html_e( 'Name', 'freewp-flight' ); ?></label>
				<input type="text" id="flight-zone-name" name="name" value="<?php echo esc_attr( $spot['name'] ); ?>" maxlength="80" required autocomplete="off">
				<span class="description"><?php esc_html_e( 'Sponsors see it in their report. Such as "In articles".', 'freewp-flight' ); ?></span>
			</p>
			<p class="flight-field">
				<label for="flight-zone-where"><?php esc_html_e( 'Where it goes', 'freewp-flight' ); ?></label>
				<select id="flight-zone-where" name="where">
					<option value=""><?php esc_html_e( 'Choose a place', 'freewp-flight' ); ?></option>
					<?php foreach ( Spots\where_labels() as $where => $label ) : ?>
						<option value="<?php echo esc_attr( $where ); ?>"<?php selected( $spot['where'], $where ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<div class="flight-pair">
				<p class="flight-field" data-flight-for="<?php echo esc_attr( implode( ' ', Spots\NUMBERED ) ); ?>">
					<label for="flight-zone-number">
						<span data-flight-for="paragraph"><?php esc_html_e( 'After paragraph number', 'freewp-flight' ); ?></span>
						<span data-flight-for="heading"><?php esc_html_e( 'Before heading number', 'freewp-flight' ); ?></span>
						<span data-flight-for="list"><?php esc_html_e( 'After every how many posts', 'freewp-flight' ); ?></span>
					</label>
					<input type="number" class="small-text" id="flight-zone-number" name="number" min="1" max="<?php echo esc_attr( (string) Spots\MOST ); ?>" value="<?php echo $spot['number'] > 0 ? esc_attr( (string) $spot['number'] ) : ''; ?>">
				</p>
				<p class="flight-field" data-flight-for="paragraph heading middle">
					<label for="flight-zone-min"><?php esc_html_e( 'Skip articles shorter than', 'freewp-flight' ); ?></label>
					<span><input type="number" class="small-text" id="flight-zone-min" name="min" min="0" value="<?php echo $spot['min'] > 0 ? esc_attr( (string) $spot['min'] ) : ''; ?>"> <?php esc_html_e( 'words', 'freewp-flight' ); ?></span>
				</p>
			</div>
			<fieldset class="flight-field">
				<legend><?php esc_html_e( 'State', 'freewp-flight' ); ?></legend>
				<div class="flight-checks">
					<label><input type="radio" name="state" value="on"<?php checked( $spot['on'] ); ?>> <?php esc_html_e( 'On', 'freewp-flight' ); ?></label>
					<label><input type="radio" name="state" value="off"<?php checked( ! $spot['on'] ); ?>> <?php esc_html_e( 'Off: on no page, everything kept', 'freewp-flight' ); ?></label>
				</div>
			</fieldset>
		</div>
		<div class="flight-form__column">
			<fieldset class="flight-field">
				<legend><?php esc_html_e( 'What it can show', 'freewp-flight' ); ?></legend>
				<div class="flight-checks"><?php checkboxes( 'formats', array_combine( Zones\FORMATS, array_map( 'Freewp\\Flight\\Creative\\title', Zones\FORMATS ) ), $spot['formats'] ); ?></div>
			</fieldset>
			<fieldset class="flight-field" data-flight-for="<?php echo esc_attr( $auto ); ?>">
				<legend><?php esc_html_e( 'On these pages', 'freewp-flight' ); ?></legend>
				<div class="flight-checks"><?php checkboxes( 'pages', page_labels(), $spot['pages'], page_places() ); ?></div>
			</fieldset>
			<div data-flight-for="<?php echo esc_attr( $auto ); ?>">
				<p class="flight-field">
					<label for="flight-zone-rule"><?php esc_html_e( 'Categories', 'freewp-flight' ); ?></label>
					<select id="flight-zone-rule" name="rule">
						<option value=""<?php selected( $spot['rule'], '' ); ?>><?php esc_html_e( 'Every category', 'freewp-flight' ); ?></option>
						<option value="only"<?php selected( $spot['rule'], 'only' ); ?>><?php esc_html_e( 'Only the ones ticked', 'freewp-flight' ); ?></option>
						<option value="except"<?php selected( $spot['rule'], 'except' ); ?>><?php esc_html_e( 'Every one except the ones ticked', 'freewp-flight' ); ?></option>
					</select>
				</p>
				<fieldset class="flight-field" data-flight-rule>
					<legend class="screen-reader-text"><?php esc_html_e( 'Categories to tick', 'freewp-flight' ); ?></legend>
					<div class="flight-checks flight-checks--scroll" tabindex="0"><?php checkboxes( 'terms', terms(), $spot['terms'] ); ?></div>
				</fieldset>
			</div>
			<div class="flight-field" data-flight-for="block">
				<strong><?php esc_html_e( 'Put it where you like', 'freewp-flight' ); ?></strong>
				<?php by_hand( $spot['slug'], $spot['name'] ); ?>
			</div>
		</div>
	</div>
	<?php
}

/**
 * For each kind of page, the places that can be on it, for the form's script.
 *
 * @return array<string, string>
 */
function page_places(): array {
	$types  = array_keys( Spots\types() );
	$places = [];
	foreach ( Spots\WHERE as $where ) {
		foreach ( Spots\page_kinds( $where, $types ) as $page ) {
			$places[ $page ] = trim( ( $places[ $page ] ?? '' ) . ' ' . $where );
		}
	}

	return $places;
}

/**
 * Print how to place a zone by hand.
 *
 * @param string $slug The zone's slug, or '' before it is made.
 * @param string $name Its name.
 */
function by_hand( string $slug, string $name ): void {
	if ( '' === $slug ) {
		echo '<p>' . esc_html__( 'Once it is made, add it as a block, a shortcode or a line of PHP. This screen will show you each one.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<dl class="flight-hand">';
	/* translators: %s: zone name. */
	printf( '<dt>%1$s</dt><dd>%2$s</dd>', esc_html__( 'Block', 'freewp-flight' ), esc_html( sprintf( __( 'In any editor, add the block "Zone: %s".', 'freewp-flight' ), $name ) ) );
	printf( '<dt>%1$s</dt><dd><code>[%2$s zone="%3$s"]</code></dd>', esc_html__( 'Shortcode', 'freewp-flight' ), esc_html( Spots\Insert\SHORTCODE ), esc_html( $slug ) );
	printf( '<dt>%1$s</dt><dd><code>&lt;?php freewp_flight_print_zone( \'%2$s\' ); ?&gt;</code></dd>', esc_html__( 'PHP', 'freewp-flight' ), esc_html( $slug ) );
	echo '</dl>';
}

/**
 * Print the form's hidden fields.
 *
 * @param int    $id   The zone's record, or 0 for a new one.
 * @param string $from Where to go after: zones or start.
 */
function hidden( int $id, string $from ): void {
	wp_nonce_field( SAVE );
	printf( '<input type="hidden" name="action" value="%1$s"><input type="hidden" name="id" value="%2$d"><input type="hidden" name="from" value="%3$s">', esc_attr( SAVE ), (int) $id, esc_attr( $from ) );
}

/**
 * Stop anyone but an administrator.
 */
function administrators_only(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		wp_die( esc_html__( 'Only administrators can change zones.', 'freewp-flight' ), 403 );
	}
}

/**
 * The record a form names.
 */
function posted_id(): int {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Its callers check the nonce first.
	return isset( $_POST['id'] ) && is_numeric( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
}

/**
 * Save the form, then go back to where it was.
 */
function save(): void {
	administrators_only();
	check_admin_referer( SAVE );

	$id = posted_id();
	if ( $id > 0 && null === Spots\find( $id ) ) {
		wp_die( esc_html__( 'That zone is gone.', 'freewp-flight' ), 404 );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, HM.Security.ValidatedSanitizedInput.InputNotSanitized -- Spots\changes() keeps only values it knows, and makes the name plain text.
	$saved = Spots\write( $id, Spots\changes( posted( wp_unslash( $_POST ) ) ) );
	if ( $saved instanceof WP_Error ) {
		wp_die( esc_html__( 'A zone needs a name. Go back and give it one.', 'freewp-flight' ), 400 );
	}

	$spot = Spots\find( $saved );
	$to   = isset( $_POST['from'] ) && 'start' === $_POST['from'] ? Start\address() : Screen\address(
		$spot['slug'] ?? '',
		[
			'tab'   => 'settings',
			'saved' => 0 === $id ? 'made' : 'yes',
		]
	);
	wp_safe_redirect( $to );
	exit;
}

/**
 * Delete a zone that has no history.
 */
function delete(): void {
	administrators_only();
	check_admin_referer( DELETE );

	$id = posted_id();
	if ( null === Spots\find( $id ) || ! wp_delete_post( $id, true ) instanceof \WP_Post ) {
		wp_die( esc_html__( 'That zone has flights or counts, so it can be switched off but not deleted.', 'freewp-flight' ), 409 );
	}
	wp_safe_redirect( Screen\address( '', [ 'saved' => 'deleted' ] ) );
	exit;
}
