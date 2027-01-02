<?php

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.NonceVerification.Missing -- Die Nonce-Prüfung erfolgt hier zentral über check_admin_referer(); Aufrufer mit POST-Pfaden sind dadurch abgesichert.

if ( ! function_exists( 'flzlib_ui_assert_admin_request' ) ) {
	/**
	 * Prüft Berechtigung und Nonce einer Backend-Seite (bei POST wird die Nonce geprüft).
	 *
	 * @param string $capability  Erforderliche Capability.
	 * @param string $nonce_action Nonce-Action für POST-Requests.
	 */
	function flzlib_ui_assert_admin_request(string $capability, string $nonce_action): void
	{
		if (!current_user_can($capability)) {
			wp_die(esc_html__('Keine Berechtigung.', 'flz-ibf-anmeldung'));
		}

		$request_method = isset($_SERVER['REQUEST_METHOD'])
			? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD']))
			: '';
		if ('post' === $request_method) {
			check_admin_referer($nonce_action);
		}
	}

	/**
	 * Prüft Berechtigung und Nonce eines CSV-Direktdownloads.
	 */
	function flzlib_ui_assert_csv_export_request(string $capability, string $nonce_action): void
	{
		if (!current_user_can($capability)) {
			wp_die(esc_html__('Keine Berechtigung.', 'flz-ibf-anmeldung'));
		}

		check_admin_referer($nonce_action);
	}

	/**
	 * Sichere Fehlergrenze für Backend-Seiten: loggen und generische Fehlermeldung rendern.
	 */
	function flzlib_ui_render_admin_error(Throwable $error, string $plugin_slug, string $context): void
	{
		if (function_exists('flzlib_log_error')) {
			flzlib_log_error($error, $plugin_slug, $context);
		} else {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback nur wenn zentrales Logging (flzlib_log_error) nicht geladen ist.
			error_log($plugin_slug . ' :: ' . $context . ' :: ' . $error->getMessage());
		}
		echo '<div class="notice notice-error"><p>'
			. esc_html__('Die Daten konnten nicht verarbeitet werden. Details stehen im Serverprotokoll.', 'flz-ibf-anmeldung')
			. '</p></div>';
	}
}
