<?php
/**
 * Smoke-Tests für Healthcheck-Cron (5-Minuten-Schedule) + Lazy-Fallback im
 * Koppelungsmodus: Das Formular darf nicht fälschlich "geschlossen" anzeigen,
 * nur weil der gespeicherte Health-Status älter als 5 Minuten ist, obwohl NC
 * erreichbar ist.
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

foreach ( array( 'class-flzibf-logic.php', 'class-flzibf-store.php', 'class-flzibf-capabilities.php', 'class-flzibf-frontend.php', 'class-flzibf-sync-signing.php', 'class-flzibf-termine.php', 'class-flzibf-sync-client.php', 'class-flzibf-sync.php', 'class-flzibf-sync-rest.php' ) as $f ) {
	require dirname( __DIR__ ) . '/includes/' . $f;
}

use function twp_assert as ok;
use function twp_assert_eq as eq;

const HEALTH_SYNC_SECRET = 'test-secret-health-cron';

function health_couple(): void {
	update_option( 'flzibf_sync_gekoppelt', 1 );
	update_option( 'flzibf_sync_nc_url', 'https://nextcloud-dev.ddev.site' );
	update_option( 'flzibf_sync_secret', HEALTH_SYNC_SECRET );
}

function http_resp( int $code ): array {
	return array( 'response' => array( 'code' => $code, 'message' => '' ), 'body' => $code === 200 ? '{"ok":true}' : '' );
}

function http_count(): int {
	return count( $GLOBALS['twp']['http_requests'] ?? array() );
}

/* ---------- 1. Eigenes 5-Minuten-Cron-Schedule ---------- */
twp_test( 'cron_schedules: flzibf_health mit 300s wird registriert', function () {
	twp_reset();
	Flzibf_Sync::register();
	$schedules = apply_filters( 'cron_schedules', array() );
	ok( isset( $schedules['flzibf_health'] ), 'Schedule "flzibf_health" fehlt im cron_schedules-Filter' );
	eq( 300, $schedules['flzibf_health']['interval'] ?? 0, 'Intervall muss 300 Sekunden sein' );
	ok( ! empty( $schedules['flzibf_health']['display'] ), 'display-Name fehlt' );
} );

/* ---------- 2. Aktivierung/Deaktivierung plant und räumt das Event ---------- */
twp_test( 'Health-Cron-Event: Aktivierung plant idempotent, Deaktivierung räumt auf', function () {
	twp_reset();
	Flzibf_Sync_Core::activate();
	ok( false !== wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH ), 'Aktivierung muss das Event planen' );
	eq( 'flzibf_health', $GLOBALS['twp']['cron'][ Flzibf_Sync_Core::HOOK_HEALTH ]['recurrence'] ?? '', 'Recurrence muss flzibf_health sein' );
	$ts = wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH );
	Flzibf_Sync_Core::activate();
	eq( $ts, wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH ), 'erneute Aktivierung darf nicht neu planen (idempotent)' );
	Flzibf_Sync_Core::deactivate();
	ok( false === wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH ), 'Deaktivierung muss das Event entfernen' );
} );

/* ---------- 3. Cron-Handler: Healthcheck nur bei aktiver Kopplung ---------- */
twp_test( 'Health-Cron-Handler führt healthcheck() nur bei Kopplung aus', function () {
	twp_reset();
	Flzibf_Sync::register();
	do_action( Flzibf_Sync_Core::HOOK_HEALTH );
	eq( 0, http_count(), 'ohne Kopplung darf kein HTTP-Request fired werden' );
	health_couple();
	$GLOBALS['twp']['http_queue'] = array( http_resp( 200 ) );
	do_action( Flzibf_Sync_Core::HOOK_HEALTH );
	eq( 1, http_count(), 'bei aktiver Kopplung genau ein Healthcheck-Request' );
	ok( Flzibf_Sync_Client::health_fresh(), 'nach Cron-Healthcheck ist der Status frisch' );
	$health = get_option( 'flzibf_sync_health', array() );
	ok( ! empty( $health['ok'] ) && abs( time() - (int) $health['at'] ) <= 5, 'Health-Option enthält ok + frischen Zeitstempel' );
} );

/* ---------- 4. admin_init-Fallback: Event nachträglich planen ---------- */
twp_test( 'admin_init-Fallback plant das Event bei Kopplung, wenn es fehlt', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	Flzibf_Sync::register();
	do_action( 'admin_init' );
	ok( false === wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH ), 'ohne Kopplung darf nichts geplant werden' );
	health_couple();
	do_action( 'admin_init' );
	ok( false !== wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH ), 'bei Kopplung muss das fehlende Event nachgeplant werden' );
	$ts = wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH );
	do_action( 'admin_init' );
	eq( $ts, wp_next_scheduled( Flzibf_Sync_Core::HOOK_HEALTH ), 'bereits geplantes Event bleibt unverändert' );
} );

/* ---------- 5. Lazy-Fallback: stale Health + NC erreichbar -> Formular offen ---------- */
twp_test( 'Lazy-Fallback: stale Health-Status + NC erreichbar -> offen und Health frisch', function () {
	twp_reset();
	health_couple();
	update_option( 'flzibf_sync_health', array( 'ok' => true, 'at' => time() - 3600 ) );
	ok( ! Flzibf_Sync_Client::health_fresh(), 'Ausgangslage: Health-Status ist stale' );
	$GLOBALS['twp']['http_queue'] = array( http_resp( 200 ) );
	ok( Flzibf_Sync_Core::formular_offen(), 'stale + NC erreichbar -> Formular muss OFFEN sein (Lazy-Healthcheck)' );
	eq( 1, http_count(), 'genau ein Lazy-Healthcheck-Request' );
	ok( Flzibf_Sync_Client::health_fresh(), 'danach ist die Health-Option frisch' );
	ok( Flzibf_Sync_Core::formular_offen(), 'erneuter Aufruf bleibt offen' );
	eq( 1, http_count(), 'bei frischem Status kein weiterer Request' );
} );

/* ---------- 6. Lazy-Fallback: stale Health + NC down -> geschlossen ---------- */
twp_test( 'Lazy-Fallback: stale Health-Status + NC nicht erreichbar -> geschlossen', function () {
	twp_reset();
	health_couple();
	update_option( 'flzibf_sync_health', array( 'ok' => true, 'at' => time() - 3600 ) );
	$GLOBALS['twp']['http_queue'] = array( http_resp( 500 ) );
	ok( ! Flzibf_Sync_Core::formular_offen(), 'stale + NC down -> Formular geschlossen' );
	$health = get_option( 'flzibf_sync_health', array() );
	ok( empty( $health['ok'] ), 'fehlgeschlagener Lazy-Check wird als ok=false gespeichert' );
	ok( ! Flzibf_Sync_Client::health_fresh(), 'danach nicht frisch' );
} );

/* ---------- 7. Lock verhindert Doppel-Requests ---------- */
twp_test( 'Health-Lock: paralleler Request wertet nur den gespeicherten Status aus', function () {
	twp_reset();
	health_couple();
	update_option( 'flzibf_sync_health', array( 'ok' => true, 'at' => time() - 3600 ) );
	set_transient( Flzibf_Sync_Core::LOCK_HEALTH, 1, 10 );
	$GLOBALS['twp']['http_queue'] = array( http_resp( 200 ) );
	ok( ! Flzibf_Sync_Core::formular_offen(), 'mit gesetztem Lock kein eigener Check -> stale bleibt geschlossen' );
	eq( 0, http_count(), 'bei gesetztem Lock darf kein HTTP-Request fired werden' );
} );

/* ---------- 8. Ohne Kopplung: offen ohne HTTP ---------- */
twp_test( 'Ohne Kopplung ist das Formular offen und es gibt keinen Healthcheck', function () {
	twp_reset();
	ok( Flzibf_Sync_Core::formular_offen(), 'ohne Kopplung offen' );
	eq( 0, http_count(), 'ohne Kopplung kein HTTP-Request' );
} );
