<?php
/**
 * Brevo frontend integration functions.
 *
 * Intercepts Brevo (Sendinblue) form submissions on the init action before Brevo
 * terminates execution via wp_send_json(), firing the brevo_form_submit action so
 * goals and form submissions can be recorded.
 *
 * The request runs before Brevo handles it and anyone can post it, so it is
 * only passed on when it passes the first checks Brevo makes: its front-end
 * nonce and an existing Brevo form. That stops made-up form ids, but not a
 * replay of a real form: the nonce of logged-out visitors is the same for
 * everyone and printed on every page with a Brevo form. Brevo's later checks
 * (its API account, the captcha, the email address) need remote calls or
 * single-use tokens and Brevo fires no hook on success, so they are not
 * mirrored. Brevo up to 3.1.72 only checked that the nonce field is not empty;
 * on those versions a submission with an expired nonce is not tracked.
 *
 * @package Burst
 */

defined( 'ABSPATH' ) || die();

/**
 * Intercept Brevo form submission and fire the brevo_form_submit action.
 *
 * Side effect: fires brevo_form_submit once per request with the form id as
 * a string.
 */
function burst_maybe_track_brevo_form(): void {
	static $tracked = false;

	if ( $tracked ) {
		return;
	}

	if ( ! isset( $_POST['sib_form_action'] ) || 'subscribe_form_submit' !== sanitize_text_field( wp_unslash( $_POST['sib_form_action'] ) ) ) {
		return;
	}

	// Goals and Pro register their listeners before init priority 9, so with
	// none there is nothing to record and no reason to check the request.
	if ( ! has_action( 'brevo_form_submit' ) ) {
		return;
	}

	// Checked unsanitized, as Brevo does: trimming would accept a padded
	// nonce that Brevo rejects.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A nonce is only compared, never stored or output.
	$nonce = isset( $_POST['sib_security'] ) && is_string( $_POST['sib_security'] ) ? wp_unslash( $_POST['sib_security'] ) : '';
	if ( ! wp_verify_nonce( $nonce, 'sib_front_ajax_nonce' ) ) {
		return;
	}

	$form_id = burst_get_submitted_brevo_form_id();
	if ( 0 === $form_id ) {
		return;
	}

	$tracked = true;
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party integration hook.
	do_action( 'brevo_form_submit', (string) $form_id );
}
add_action( 'init', 'burst_maybe_track_brevo_form', 9 );

/**
 * The id of the Brevo form a submission is for, resolved as Brevo resolves it.
 *
 * Brevo accepts 'oldForm' for its legacy form, whose id is stored in the
 * sib_old_form_id option, and looks the form up with an integer cast (%d), so
 * '02' is form 2. The cast never yields a float, unlike absint(), and a
 * negative id stays negative. The form must exist in Brevo's forms table.
 *
 * @return int The form id, or 0 when the request names no existing Brevo form.
 */
function burst_get_submitted_brevo_form_id(): int {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller.
	$posted = isset( $_POST['sib_form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['sib_form_id'] ) ) : '';
	if ( 'oldForm' === $posted ) {
		$posted = (string) get_option( 'sib_old_form_id' );
	}

	$form_id = (int) $posted;
	if ( $form_id < 1 || ! burst_brevo_form_exists( $form_id ) ) {
		return 0;
	}

	return $form_id;
}

/**
 * Whether a form with this id exists in Brevo's forms table.
 *
 * When the table is missing the query fails and returns null, so the
 * submission is not passed on; Brevo's own lookup fails the same way.
 *
 * @param int $form_id Brevo form id.
 * @return bool True when the form exists.
 */
function burst_brevo_form_exists( int $form_id ): bool {
	global $wpdb;

	$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sib_model_forms WHERE id = %d", $form_id ) );

	return null !== $found;
}
