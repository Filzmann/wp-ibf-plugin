<?php
/**
 * WP-Cron für die Erinnerungs-Mail n Tage vor der Veranstaltung.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plant/räumt den täglichen Cron-Hook und verdrahtet den Handler.
 */
final class Flzibf_Cron {

	const HOOK = 'flzibf_erinnerung_cron';

	/**
	 * Hook registrieren (läuft bei plugins_loaded): ein gemeinsamer
	 * täglicher Wartungslauf (Erinnerungs-Mail + Löschlauf Aufbewahrung).
	 */
	public static function register(): void {
		add_action( self::HOOK, array( 'Flzibf_Service', 'daily_maintenance' ) );
	}

	/**
	 * Aktivierung: täglichen Cron planen (idempotent).
	 */
	public static function activate(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'daily', self::HOOK );
		}
	}

	/**
	 * Deaktivierung: Cron-Hook entfernen.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
