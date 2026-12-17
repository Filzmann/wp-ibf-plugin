<?php
/**
 * Deinstallation: entfernt Plugin-Optionen sowie Rolle und Capability.
 * Fortbildungen und Anmeldungen (Inhalte) bleiben erhalten; das Löschen von
 * Inhalten ist eine separate, ausdrücklich zu autorisierende Produktentscheidung.
 *
 * @package flz_ibf_anmeldung
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) || ! defined( 'ABSPATH' ) ) {
	exit;
}

delete_option( 'flz_ibf_absender_name' );
delete_option( 'flz_ibf_absender_email' );
delete_option( 'flz_ibf_erinnerung_tage' );
delete_option( 'flz_ibf_aufbewahrung_monate' );
delete_option( 'flz_ibf_loeschlauf' );

// Sync-Kopplung (Vertrag ibf-wp-sync-v1): ALLE Sync- und Health-Optionen
// restlos entfernen, inkl. Shared Secret, Health-Status, Event-Dedup,
// Logs, Test-/Initial-Ergebnisse, Notice, NC-URL, Retention und Flags.
delete_option( 'flz_ibf_sync_gekoppelt' );
delete_option( 'flz_ibf_sync_nc_url' );
delete_option( 'flz_ibf_sync_secret' );
delete_option( 'flz_ibf_sync_health' );
delete_option( 'flz_ibf_sync_events_seen' );
delete_option( 'flz_ibf_sync_notice' );
delete_option( 'flz_ibf_sync_retention_tage' );
delete_option( 'flz_ibf_sync_initial_result' );
delete_option( 'flz_ibf_sync_test_result' );
delete_option( 'flz_ibf_sync_last_result' );
delete_option( 'flz_ibf_sync_pseudonymized_log' );
delete_option( 'flz_ibf_sync_purge_log' );
delete_option( 'flz_ibf_health_lock' );

// Mail-Templates (Betreff + Text je Mailtyp).
$mail_types = array( 'eingang', 'zusage', 'warteliste', 'platz_frei', 'fixiert', 'erinnerung' );
foreach ( $mail_types as $key ) {
	delete_option( 'flz_ibf_mail_' . $key . '_subject' );
	delete_option( 'flz_ibf_mail_' . $key . '_body' );
}

// Cron-Hooks entfernen (Erinnerungs-Mail + Healthcheck der Sync-Kopplung).
if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'flz_ibf_erinnerung_cron' );
	wp_clear_scheduled_hook( 'flz_ibf_health_cron' );
}

remove_role( 'ibf_verwalter' );
$admin = get_role( 'administrator' );
if ( $admin ) {
	$admin->remove_cap( 'ibf_verwaltung' );
}
