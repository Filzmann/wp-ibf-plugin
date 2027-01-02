<?php
/**
 * Deinstallation: entfernt Plugin-Optionen sowie Rolle und Capability.
 * Fortbildungen und Anmeldungen (Inhalte) bleiben erhalten; das Löschen von
 * Inhalten ist eine separate, ausdrücklich zu autorisierende Produktentscheidung.
 *
 * @package flzibf_anmeldung
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}

delete_option( 'flzibf_absender_name' );
delete_option( 'flzibf_absender_email' );
delete_option( 'flzibf_erinnerung_tage' );
delete_option( 'flzibf_aufbewahrung_monate' );
delete_option( 'flzibf_loeschlauf' );

// Sync-Kopplung (Vertrag flzibf-wp-sync-v1): ALLE Sync- und Health-Optionen
// restlos entfernen, inkl. Shared Secret, Health-Status, Event-Dedup,
// Logs, Test-/Initial-Ergebnisse, Notice, NC-URL, Retention und Flags.
delete_option( 'flzibf_sync_gekoppelt' );
delete_option( 'flzibf_sync_nc_url' );
delete_option( 'flzibf_sync_secret' );
delete_option( 'flzibf_legacy_prefix_migrated' );
delete_option( 'flzibf_sync_health' );
delete_option( 'flzibf_sync_events_seen' );
delete_option( 'flzibf_sync_notice' );
delete_option( 'flzibf_sync_retention_tage' );
delete_option( 'flzibf_sync_initial_result' );
delete_option( 'flzibf_sync_test_result' );
delete_option( 'flzibf_sync_last_result' );
delete_option( 'flzibf_sync_pseudonymized_log' );
delete_option( 'flzibf_sync_purge_log' );
delete_option( 'flzibf_health_lock' );

// Mail-Templates (Betreff + Text je Mailtyp).
$flzibf_mail_types = array( 'eingang', 'zusage', 'warteliste', 'platz_frei', 'fixiert', 'erinnerung' );
foreach ( $flzibf_mail_types as $flzibf_key ) {
	delete_option( 'flzibf_mail_' . $flzibf_key . '_subject' );
	delete_option( 'flzibf_mail_' . $flzibf_key . '_body' );
}

// Cron-Hooks entfernen (Erinnerungs-Mail + Healthcheck der Sync-Kopplung).
if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'flzibf_erinnerung_cron' );
	wp_clear_scheduled_hook( 'flzibf_health_cron' );
}

remove_role( 'flzibf_verwalter' );
$flzibf_admin = get_role( 'administrator' );
if ( $flzibf_admin ) {
	$flzibf_admin->remove_cap( 'flzibf_verwaltung' );
}
