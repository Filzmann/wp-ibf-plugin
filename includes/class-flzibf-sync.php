<?php

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-flzibf-sync-core.php';
require_once dirname(__DIR__) . '/backend/class-flzibf-sync-admin.php';

/**
 * Schlanker Koordinator des Syncs: verdrahtet die fachlichen Klassen
 * (Flzibf_Sync_Core, Flzibf_Sync_Admin) an die WordPress-Hooks.
 */
final class Flzibf_Sync {

	/**
	 * Hooks registrieren (läuft nach Flzibf_Plugin::boot).
	 */
	public static function register(): void {
		// Event-Versand WP→NC.
		add_action( 'save_post', array( 'Flzibf_Sync_Core', 'on_save_post' ), 20, 1 );
		add_action( 'delete_post', array( 'Flzibf_Sync_Core', 'on_delete_post' ), 20, 1 );

		// Rückkanal NC→WP (signierte REST-Endpunkte).
		add_action( 'rest_api_init', array( 'Flzibf_Sync_Rest', 'register_routes' ) );

		// Koppelungsmodus: Formular schließen/öffnen.
		add_action( 'admin_post_' . Flzibf_Frontend::ACTION_SUBMIT, array( 'Flzibf_Sync_Core', 'guard_submit' ), 1 );
		add_action( 'admin_post_nopriv_' . Flzibf_Frontend::ACTION_SUBMIT, array( 'Flzibf_Sync_Core', 'guard_submit' ), 1 );
		add_filter( 'do_shortcode_tag', array( 'Flzibf_Sync_Core', 'filter_shortcode_output' ), 10, 4 );
		add_filter( 'render_block_flz-ibf/anmeldung', array( 'Flzibf_Sync_Core', 'filter_block_output' ), 10, 1 );

		// Healthcheck-Cron: eigenes 5-Minuten-Schedule + Event (Handler prüft
		// selbst, ob gekoppelt ist; geplant wird bei Aktivierung und per
		// admin_init-Fallback, falls das Event fehlt).
		add_filter( 'cron_schedules', array( 'Flzibf_Sync_Core', 'filter_cron_schedules' ) );
		add_action( Flzibf_Sync_Core::HOOK_HEALTH, array( 'Flzibf_Sync_Core', 'cron_healthcheck' ) );

		// Tägliche Wartung: Healthcheck + Pufferfrist (additiv zum bestehenden Cron-Hook).
		add_action( 'flzibf_erinnerung_cron', array( 'Flzibf_Sync_Core', 'daily_maintenance' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( 'Flzibf_Sync_Admin', 'add_menu' ) );
			add_action( 'admin_init', array( 'Flzibf_Sync_Admin', 'handle_admin_requests' ) );
			add_action( 'admin_notices', array( 'Flzibf_Sync_Admin', 'render_admin_notices' ) );
			add_action( 'admin_post_flzibf_termine_csv', array( 'Flzibf_Sync_Admin', 'handle_termine_csv' ) );
			add_action( 'admin_post_flzibf_termine_undo', array( 'Flzibf_Sync_Admin', 'handle_termine_undo' ) );
			add_action( 'add_meta_boxes', array( 'Flzibf_Sync_Admin', 'add_termine_meta_box' ) );
			add_action( 'save_post_' . Flzibf_Store::CPT_FORTBILDUNG, array( 'Flzibf_Sync_Admin', 'save_termine_meta_box' ), 30, 1 );
			add_action( 'admin_enqueue_scripts', array( 'Flzibf_Sync_Admin', 'enqueue_termine_admin_assets' ) );
			add_action( 'admin_init', array( 'Flzibf_Sync_Core', 'ensure_health_cron' ) );
		}
	}

	public static function activate(): void {
		Flzibf_Sync_Core::activate();
	}

	public static function deactivate(): void {
		Flzibf_Sync_Core::deactivate();
	}
}
