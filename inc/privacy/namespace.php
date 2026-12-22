<?php
/**
 * Privacy: the text Flight suggests for the site's privacy policy.
 *
 * WordPress's privacy policy guide (Settings > Privacy) collects a section
 * from each plugin. Flight's says what it counts and what it keeps, so a
 * site owner can copy it into their policy. It is a suggestion only: the
 * policy is the owner's to write. Flight keeps no personal data, so it adds
 * no exporter or eraser.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Privacy;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_init', __NAMESPACE__ . '\\suggest' );
}

/**
 * Add Flight's section to the privacy policy guide.
 */
function suggest(): void {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	wp_add_privacy_policy_content( __( 'FreeWP Flight', 'freewp-flight' ), wp_kses_post( wpautop( text(), false ) ) );
}

/**
 * The suggested text, as plain paragraphs.
 */
function text(): string {
	return implode(
		"\n\n",
		[
			__( 'Some pages show sponsored messages, chosen by this site when the page asks for them, from the page you are on and nothing about you. We count how many times each message is shown, seen and clicked. We also count how often a place for a message stays empty. We keep only totals per day: nothing that identifies you, your device or the pages you visit.', 'freewp-flight' ),
			__( 'No cookies are set and nothing is stored on your device for this. To limit how often one sender is counted, the server uses a scrambled, shortened form of your network address that can\'t be turned back into it. It is held in memory for a few minutes and never written down. So that nothing is counted twice, the server also keeps a scrambled copy of each message\'s one-time code for about a day. The code says which message was shown, or which place stayed empty, and nothing about you. Opening a sponsor\'s private preview link keeps the same scrambled form of your address for up to five minutes, to limit how often it can be asked for.', 'freewp-flight' ),
			__( 'Sponsored messages are served from this site. No advertising network or outside script is involved, and a sponsor\'s link is only followed if you click it.', 'freewp-flight' ),
		]
	);
}
