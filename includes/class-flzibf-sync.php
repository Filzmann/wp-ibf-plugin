<?php
/**
 * Orchestrierung des bidirektionalen IBF-WP-Syncs (Vertrag ibf-wp-sync-v1).
 *
 * - Event-Erzeugung + signierter Versand an NC bei save_post/delete_post von
 *   Fortbildungen und Anmeldungen inkl. Statusänderungen.
 * - Koppelungsmodus: öffentliches Formular schließt/öffnet sich automatisch
 *   anhand des NC-Healthchecks (Schwelle ca. 5 Minuten).
 * - Pseudonymisierung/Löschung der personenbezogenen Daten nach ACK sowie
 *   Pufferfrist (Default 30 Tage) bei NC-Ausfall.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/trait-flzibf-sync-core.php';
require_once dirname(__DIR__) . '/backend/trait-flzibf-sync-admin.php';

/**
 * Koordinator des Syncs (Hooks, Koppelungsmodus, Pseudonymisierung).
 */
final class Flzibf_Sync {

	const OPTION_RETENTION_TAGE = 'flzibf_sync_retention_tage';
	const OPTION_PSEUDO_LOG     = 'flzibf_sync_pseudonymized_log';
	const OPTION_PURGE_LOG      = 'flzibf_sync_purge_log';
	const DEFAULT_RETENTION     = 30;
	const NONCE_SYNC            = 'flzibf_sync_save';
	const NONCE_INITIAL         = 'flzibf_sync_initial';
	const NONCE_TEST            = 'flzibf_sync_test';
	const NONCE_TERMINE_CSV     = 'flzibf_termine_csv';
	const NONCE_TERMINE_META    = 'flzibf_termine_meta';
	const HOOK_HEALTH           = 'flzibf_health_cron';
	const SCHEDULE_HEALTH       = 'flzibf_health';
	const LOCK_HEALTH           = 'flzibf_health_lock';
	const NONCE_TERMINE_UNDO    = 'flzibf_termine_undo';
	const PAGE_SLUG             = 'flzibf_sync';
	const EVENTS_OPTION         = 'flzibf_sync_events_seen';
	const OPTION_INITIAL_RESULT = 'flzibf_sync_initial_result';
	const OPTION_TEST_RESULT    = 'flzibf_sync_test_result';
	const OPTION_NOTICE         = 'flzibf_sync_notice';

	/**
	 * Unterdrückt den Event-Versand (Echo-Schleife), während ein Event des
	 * Rückkanals (NC→WP) lokal angewendet wird.
	 */
	public static bool $suppress_dispatch = false;

	use Flzibf_Sync_Core_Trait;
	use Flzibf_Sync_Backend_Trait;
}
