<?php
/**
 * Settings: Flight's settings screen, in tabs, each its own page.
 *
 * Label (the wording every zone prints before its creative), Counting (the
 * counting switch, with its history, and the daily ceiling), Previews (how
 * long a sponsor's preview link works), Abilities (what programs and the MCP connector can do, and where they are switched
 * on) and Data (whether deleting Flight deletes its data). Each tab saves on
 * its own through admin-post, checking a nonce and the person's capability.
 *
 * clean() is pure and tested on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Settings;

use Freewp\Flight\Abilities\Switches;
use Freewp\Flight\Admin;
use Freewp\Flight\Admin\Overview;
use Freewp\Flight\Counting;
use Freewp\Flight\Delivery;
use Freewp\Flight\Manifest;
use Freewp\Flight\Preview;

/**
 * The Settings screen's page slug.
 */
const SLUG = 'flight-settings';

/**
 * The admin-post action that saves a tab.
 */
const SAVE = 'freewp_flight_settings';

/**
 * The option that says whether deleting Flight deletes its data: `yes`, or
 * anything else for no. Permanent.
 */
const REMOVE = 'freewp_flight_remove_data';

/**
 * The longest label, in characters.
 */
const LABEL_MAX = 40;

/**
 * Hook in.
 */
function bootstrap(): void {
	// After Zones and Report, so Settings comes last in the Flight menu.
	add_action( 'admin_menu', __NAMESPACE__ . '\\register', 12 );
	add_action( 'admin_post_' . SAVE, __NAMESPACE__ . '\\save' );
}

/**
 * Add Settings to the Flight menu.
 */
function register(): void {
	add_submenu_page(
		Admin\SLUG,
		__( 'Flight settings', 'freewp-flight' ),
		__( 'Settings', 'freewp-flight' ),
		Admin\CAPABILITY,
		SLUG,
		__NAMESPACE__ . '\\render'
	);
}

/**
 * The tabs.
 *
 * @return array<string, string> Tab names by slug.
 */
function tabs(): array {
	return [
		'label'     => __( 'Label', 'freewp-flight' ),
		'counting'  => __( 'Counting', 'freewp-flight' ),
		'previews'  => __( 'Previews', 'freewp-flight' ),
		'abilities' => __( 'Abilities', 'freewp-flight' ),
		'data'      => __( 'Data', 'freewp-flight' ),
	];
}

/**
 * What a tab's form sends, made safe to store. Only the fields of that tab
 * are returned; anything else is ignored. Pure.
 *
 * @param string       $tab   A key of tabs().
 * @param array<mixed> $input What the form sent, unslashed.
 * @return array{label?: string, counting?: bool, ceiling?: int, preview_days?: int, remove?: bool, abilities?: array<string, bool>}
 */
function clean( string $tab, array $input ): array {
	if ( 'label' === $tab ) {
		$label = is_string( $input['label'] ?? null ) ? trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $input['label'] ) ) ?? '' ) : '';

		return [ 'label' => mb_substr( $label, 0, LABEL_MAX ) ];
	}
	if ( 'counting' === $tab ) {
		$ceiling = is_numeric( $input['ceiling'] ?? null ) ? (int) $input['ceiling'] : 0;

		return [
			'counting' => 'on' === ( $input['counting'] ?? '' ),
			'ceiling'  => max( 0, $ceiling ),
		];
	}
	if ( 'previews' === $tab ) {
		return [ 'preview_days' => Preview\days( $input['preview_days'] ?? null ) ];
	}
	if ( 'data' === $tab ) {
		return [ 'remove' => 'yes' === ( $input['remove'] ?? '' ) ];
	}
	if ( 'abilities' === $tab ) {
		return [ 'abilities' => Switches\clean( $input['abilities'] ?? null ) ];
	}

	return [];
}

/**
 * Save one tab, then go back to it.
 */
function save(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		wp_die( esc_html__( 'Only administrators can change Flight\'s settings.', 'freewp-flight' ), 403 );
	}
	check_admin_referer( SAVE );

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by check_admin_referer() above.
	$tab = isset( $_POST['tab'] ) && is_string( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, HM.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked above; clean() sanitizes every field it keeps.
	$values = clean( $tab, wp_unslash( $_POST ) );

	if ( isset( $values['label'] ) ) {
		if ( '' === $values['label'] ) {
			delete_option( Delivery\LABEL );
		} else {
			update_option( Delivery\LABEL, $values['label'], false );
		}
		Manifest\mark();
	}
	if ( isset( $values['counting'] ) ) {
		Counting\turn( $values['counting'], get_current_user_id() );
	}
	if ( isset( $values['ceiling'] ) ) {
		if ( $values['ceiling'] > 0 ) {
			update_option( Counting\CEILING, $values['ceiling'], false );
		} else {
			delete_option( Counting\CEILING );
		}
	}
	if ( isset( $values['preview_days'] ) ) {
		update_option( Preview\DAYS, $values['preview_days'], false );
	}
	if ( isset( $values['abilities'] ) ) {
		update_option( Switches\OPTION, $values['abilities'], false );
	}
	if ( isset( $values['remove'] ) ) {
		update_option( REMOVE, $values['remove'] ? 'yes' : 'no', false );
	}

	wp_safe_redirect(
		add_query_arg(
			[
				'page'  => SLUG,
				'tab'   => isset( tabs()[ $tab ] ) ? $tab : 'label',
				'saved' => '1',
			],
			admin_url( 'admin.php' )
		)
	);
	exit;
}

/**
 * Open a tab's form.
 *
 * @param string $tab   A key of tabs().
 * @param bool   $table Whether to open the settings table too; a tab that
 *                      prints its own table passes false.
 */
function open_form( string $tab, bool $table = true ): void {
	printf( '<form method="post" action="%1$s" id="flight-settings-%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $tab ) );
	printf( '<input type="hidden" name="action" value="%s" />', esc_attr( SAVE ) );
	printf( '<input type="hidden" name="tab" value="%s" />', esc_attr( $tab ) );
	wp_nonce_field( SAVE );
	if ( $table ) {
		echo '<table class="form-table" role="presentation"><tbody>';
	}
}

/**
 * Close a tab's form.
 */
function close_form(): void {
	echo '</tbody></table>';
	submit_button( __( 'Save', 'freewp-flight' ) );
	echo '</form>';
}

/**
 * Print the Settings screen.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}

	$tab = Overview\current_tab( tabs() );

	echo '<div class="wrap" id="flight-settings">';
	echo '<h1>' . esc_html__( 'Flight settings', 'freewp-flight' ) . '</h1>';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows that a save happened.
	if ( isset( $_GET['saved'] ) ) {
		echo '<div class="notice notice-success inline" data-flight-saved><p>' . esc_html__( 'Saved.', 'freewp-flight' ) . '</p></div>';
	}
	Overview\tab_bar( SLUG, tabs(), $tab );

	if ( 'counting' === $tab ) {
		render_counting();
	} elseif ( 'previews' === $tab ) {
		render_previews();
	} elseif ( 'abilities' === $tab ) {
		render_abilities();
	} elseif ( 'data' === $tab ) {
		render_data();
	} else {
		render_label();
	}

	echo '</div>';
}

/**
 * Print the Label tab.
 */
function render_label(): void {
	$stored = get_option( Delivery\LABEL );

	open_form( 'label' );
	printf(
		'<tr><th scope="row"><label for="flight-label">%1$s</label></th><td><input type="text" class="regular-text" id="flight-label" name="label" maxlength="%2$d" value="%3$s" placeholder="%4$s" /><p class="description">%5$s</p></td></tr>',
		esc_html__( 'Label', 'freewp-flight' ),
		(int) LABEL_MAX,
		esc_attr( is_string( $stored ) ? $stored : '' ),
		esc_attr__( 'Sponsored', 'freewp-flight' ),
		esc_html__( 'Every zone prints this before its creative. Leave it empty for "Sponsored". Pages show a new wording once their cache is cleared.', 'freewp-flight' )
	);
	close_form();
}

/**
 * Print the Counting tab.
 */
function render_counting(): void {
	$stored = get_option( Counting\CEILING );

	open_form( 'counting' );
	printf(
		'<tr><th scope="row">%1$s</th><td><fieldset><label><input type="radio" name="counting" value="on"%2$s /> %3$s</label><br /><label><input type="radio" name="counting" value="off"%4$s /> %5$s</label><p class="description">%6$s</p></fieldset></td></tr>',
		esc_html__( 'Counting', 'freewp-flight' ),
		checked( Counting\switched_on(), true, false ),
		esc_html__( 'On: zones count served and viewable impressions and clicks (on production only)', 'freewp-flight' ),
		checked( Counting\switched_on(), false, false ),
		esc_html__( 'Off: zones still fill, and nothing is counted', 'freewp-flight' ),
		esc_html__( 'Each change is recorded, so the report names the hours that were not counted.', 'freewp-flight' )
	);
	printf(
		'<tr><th scope="row"><label for="flight-ceiling">%1$s</label></th><td><input type="number" min="0" step="1" class="small-text" id="flight-ceiling" name="ceiling" value="%2$s" placeholder="%3$d" /><p class="description">%4$s</p></td></tr>',
		esc_html__( 'Daily ceiling', 'freewp-flight' ),
		esc_attr( is_numeric( $stored ) ? (string) (int) $stored : '' ),
		(int) Counting\DEFAULT_CEILING,
		/* translators: %s: the built-in ceiling. */
		esc_html( sprintf( __( 'The most one flight may count of each kind in a day; more is refused as "Ceiling". Leave it empty for %s.', 'freewp-flight' ), number_format_i18n( Counting\DEFAULT_CEILING ) ) )
	);
	close_form();

	$history = array_reverse( Counting\history() );
	echo '<h2 id="flight-switch-heading">' . esc_html__( 'Switch history', 'freewp-flight' ) . '</h2>';
	if ( [] === $history ) {
		echo '<p>' . esc_html__( 'Counting has never been switched off.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped" id="flight-switch-history" aria-labelledby="flight-switch-heading"><tbody>';
	foreach ( array_slice( $history, 0, 50 ) as $turn ) {
		$user = $turn['by'] > 0 ? get_userdata( $turn['by'] ) : false;
		printf(
			'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td></tr>',
			esc_html( wp_date( 'Y-m-d H:i', $turn['at'] ) ?: '' ),
			$turn['on'] ? esc_html__( 'Turned on', 'freewp-flight' ) : esc_html__( 'Turned off', 'freewp-flight' ),
			esc_html( false !== $user ? $user->display_name : __( 'the command line', 'freewp-flight' ) )
		);
	}
	echo '</tbody></table>';
}

/**
 * Print the Abilities tab: Flight's abilities, with a switch for each one
 * that changes something.
 */
function render_abilities(): void {
	echo '<p>' . esc_html__( 'What programs, the REST API and the MCP connector can do with Flight. Each checks for an administrator. The MCP connector lists an ability only once it is switched on in Easy MCP AI > Tools > Abilities. Every ability that changes something has a box and can be switched off here; a switched-off ability says so when run. Those that only read are always on.', 'freewp-flight' ) . '</p>';

	$abilities = function_exists( 'wp_get_abilities' ) ? wp_get_abilities() : [];
	open_form( 'abilities', false );
	echo '<table class="widefat striped" id="flight-abilities"><thead><tr>';
	foreach ( [ __( 'On', 'freewp-flight' ), __( 'Ability', 'freewp-flight' ), __( 'What it does', 'freewp-flight' ), __( 'Kind', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	foreach ( $abilities as $ability ) {
		if ( ! $ability instanceof \WP_Ability || ! str_starts_with( $ability->get_name(), 'freewp-flight/' ) ) {
			continue;
		}
		$name  = substr( $ability->get_name(), strlen( 'freewp-flight/' ) );
		$meta  = $ability->get_meta();
		$notes = is_array( $meta['annotations'] ?? null ) ? $meta['annotations'] : [];
		$kind  = __( 'Write', 'freewp-flight' );
		if ( ! empty( $notes['readonly'] ) ) {
			$kind = __( 'Read', 'freewp-flight' );
		} elseif ( ! empty( $notes['destructive'] ) ) {
			$kind = __( 'Destructive', 'freewp-flight' );
		}
		if ( isset( Switches\SWITCHABLE[ $name ] ) ) {
			$switch = sprintf(
				'<input type="checkbox" name="abilities[]" value="%1$s" id="flight-ability-%1$s" aria-label="%2$s"%3$s />',
				esc_attr( $name ),
				/* translators: %s: the ability's name. */
				esc_attr( sprintf( __( 'Switch on %s', 'freewp-flight' ), $ability->get_name() ) ),
				checked( Switches\on( $name ), true, false )
			);
		} else {
			$switch = esc_html__( 'Always', 'freewp-flight' );
		}
		printf(
			'<tr data-flight-ability="%1$s"><td>%4$s</td><td><code>%1$s</code></td><td>%2$s</td><td>%3$s</td></tr>',
			esc_html( $ability->get_name() ),
			esc_html( $ability->get_description() ),
			esc_html( $kind ),
			$switch // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from escaped parts.
		);
	}
	close_form();
}

/**
 * Print the Previews tab.
 */
function render_previews(): void {
	open_form( 'previews' );
	printf(
		'<tr><th scope="row"><label for="flight-preview-days">%1$s</label></th><td><input type="number" class="small-text" id="flight-preview-days" name="preview_days" min="1" max="%2$d" step="1" value="%3$d" /> %4$s<p class="description">%5$s</p></td></tr>',
		esc_html__( 'A preview link works for', 'freewp-flight' ),
		(int) Preview\MOST_DAYS,
		(int) Preview\lifetime(),
		esc_html__( 'days', 'freewp-flight' ),
		esc_html__( 'Applies to links made from now on. A link already sent keeps its date; turn it off on its creative to stop it sooner.', 'freewp-flight' )
	);
	close_form();
}

/**
 * Print the Data tab.
 */
function render_data(): void {
	$remove = 'yes' === get_option( REMOVE );

	open_form( 'data' );
	printf(
		'<tr><th scope="row">%1$s</th><td><fieldset><label><input type="radio" name="remove" value="no"%2$s /> %3$s</label><br /><label><input type="radio" name="remove" value="yes"%4$s /> %5$s</label><p class="description">%6$s</p></fieldset></td></tr>',
		esc_html__( 'When Flight is deleted', 'freewp-flight' ),
		checked( $remove, false, false ),
		esc_html__( 'Keep its data, so reinstalling Flight brings everything back', 'freewp-flight' ),
		checked( $remove, true, false ),
		esc_html__( 'Delete its data', 'freewp-flight' ),
		esc_html__( 'Deleting removes the totals, the filtered counts, every sponsor, creative, order and flight, and Flight\'s settings. Switching Flight off never removes anything.', 'freewp-flight' )
	);
	close_form();
}
