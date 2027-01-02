<?php
/**
 * Smoke-Tests für WP-Sync-Einstellungen (Abschnitt "Nextcloud-Verbindung"),
 * "Verbindung testen"-Button, Erstsync-Button mit sichtbarem Ergebnis sowie
 * den Rückkanal für NC-erzeugte Fortbildungen (Vertrag flzibf-wp-sync-v1).
 *
 * @package flzibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

foreach ( array( 'class-flzibf-logic.php', 'class-flzibf-store.php', 'class-flzibf-capabilities.php', 'class-flzibf-sync-signing.php', 'class-flzibf-termine.php', 'class-flzibf-sync-client.php', 'class-flzibf-sync.php', 'class-flzibf-sync-rest.php' ) as $f ) {
	require dirname( __DIR__ ) . '/includes/' . $f;
}

use function twp_assert as ok;
use function twp_assert_eq as eq;

const SETTINGS_SECRET = 'test-secret-settings-flzibf-wp-sync-v1';

function settings_headers( string $body, ?int $ts = null ): array {
	$ts = $ts ?? time();
	return array(
		'x_flz_sync_timestamp' => (string) $ts,
		'x_flz_sync_signature' => Flzibf_Sync_Signing::sign( SETTINGS_SECRET, $ts, $body ),
	);
}

function settings_nc_body( string $event, array $payload, string $event_id = 'evt-settings-1' ): string {
	return (string) wp_json_encode(
		array(
			'contract'    => 'flzibf-wp-sync-v1',
			'event'       => $event,
			'event_id'    => $event_id,
			'occurred_at' => gmdate( 'c' ),
			'source'      => 'nc',
			'payload'     => $payload,
		)
	);
}

function settings_couple(): void {
	update_option( 'flzibf_sync_gekoppelt', 1 );
	update_option( 'flzibf_sync_nc_url', 'https://nextcloud-dev.ddev.site' );
	update_option( 'flzibf_sync_secret', SETTINGS_SECRET );
}

function settings_make_fortbildung(): int {
	$id = wp_insert_post( array( 'post_type' => 'flzibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Einstellungs-Fortbildung' ) );
	Flzibf_Store::save_fortbildung(
		$id,
		array(
			'datum'           => '2027-03-10',
			'uhrzeit'         => '09:00-16:30',
			'ort'             => 'Raum 4',
			'zielgruppe'      => 'Pflegefachkräfte',
			'anmeldeschluss'  => '2027-03-01',
			'kapazitaet'      => 12,
			'sichtbar'        => 1,
			'felder'          => array(),
		)
	);
	return $id;
}

function settings_save_post( array $overrides ): void {
	$_POST = array_merge(
		array(
			'flzibf_sync_save'              => '1',
			'_wpnonce_sync'                  => wp_create_nonce( Flzibf_Sync_Core::NONCE_SYNC ),
			'flzibf_sync_gekoppelt'         => '1',
			'flzibf_sync_nc_url'            => 'https://nextcloud-dev.ddev.site',
			'flzibf_sync_secret'            => '',
			Flzibf_Sync_Core::OPTION_RETENTION_TAGE => '30',
		),
		$overrides
	);
	Flzibf_Sync_Admin::handle_save_request();
}

/* ---------- 1. Nextcloud-Verbindung: URL-Validierung (https) ---------- */
twp_test( 'Einstellungen: NC-URL muss https sein (http wird abgelehnt, nicht gespeichert)', function () {
	twp_reset();
	settings_save_post( array( 'flzibf_sync_nc_url' => 'http://unsicher.example.invalid' ) );
	eq( '', (string) get_option( 'flzibf_sync_nc_url', '' ), 'http-URL darf nicht gespeichert werden' );
	$notice = get_option( 'flzibf_sync_notice', array() );
	ok( ! empty( $notice['type'] ) && 'error' === $notice['type'], 'Fehler-Notice wird gesetzt' );

	twp_reset();
	settings_save_post( array( 'flzibf_sync_nc_url' => 'https://nextcloud-dev.ddev.site' ) );
	eq( 'https://nextcloud-dev.ddev.site', (string) get_option( 'flzibf_sync_nc_url', '' ), 'https-URL wird gespeichert' );
} );

/* ---------- 2. Secret: leer = unverändert, nie im Klartext gerendert ---------- */
twp_test( 'Einstellungen: leeres Secret bleibt unverändert, neues Secret wird übernommen', function () {
	twp_reset();
	update_option( 'flzibf_sync_secret', SETTINGS_SECRET );
	settings_save_post( array( 'flzibf_sync_secret' => '' ) );
	eq( SETTINGS_SECRET, (string) get_option( 'flzibf_sync_secret', '' ), 'leeres Secret-Feld ändert das gespeicherte Secret nicht' );
	settings_save_post( array( 'flzibf_sync_secret' => 'neues-secret-123' ) );
	eq( 'neues-secret-123', (string) get_option( 'flzibf_sync_secret', '' ), 'neues Secret wird gespeichert' );
} );

/* ---------- 3. Verbindung testen ---------- */
twp_test( 'Verbindung testen: signierter Health-Ping an NC, Ergebnis sichtbar gespeichert', function () {
	twp_reset();
	settings_couple();
	$GLOBALS['twp']['http_queue'] = array( array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' ) );
	$_POST = array(
		'flzibf_sync_test' => '1',
		'_wpnonce_test'     => wp_create_nonce( Flzibf_Sync_Core::NONCE_TEST ),
	);
	Flzibf_Sync_Admin::handle_test_request();
	$urls = array_column( $GLOBALS['twp']['http_requests'] ?? array(), 'url' );
	ok( in_array( 'https://nextcloud-dev.ddev.site/index.php/apps/flzibf/api/flzibf-sync/health', $urls, true ), 'Healthcheck-Endpunkt (kanonisch flzibf) wurde signiert aufgerufen' );
	$test = get_option( 'flzibf_sync_test_result', array() );
	ok( ! empty( $test['ok'] ), 'Testergebnis ok gespeichert' );
	ok( ! empty( $test['at'] ), 'Testergebnis mit Zeitstempel' );
	$notice = get_option( 'flzibf_sync_notice', array() );
	ok( ! empty( $notice['type'] ) && 'success' === $notice['type'], 'Erfolgs-Notice gesetzt' );

	// Ohne Nonce darf nichts passieren.
	twp_reset();
	settings_couple();
	$_POST = array( 'flzibf_sync_test' => '1', '_wpnonce_test' => 'ungueltig' );
	Flzibf_Sync_Admin::handle_test_request();
	eq( 0, count( $GLOBALS['twp']['http_requests'] ?? array() ), 'ohne gültige Nonce kein HTTP-Request' );
	eq( array(), get_option( 'flzibf_sync_test_result', array() ), 'ohne gültige Nonce kein Ergebnis' );
} );

/* ---------- 4. Erstsync-Button: sichtbares Ergebnis ---------- */
twp_test( 'Erstsync: Ergebnis mit Anzahlen + Notice wird gespeichert', function () {
	twp_reset();
	settings_couple();
	$fb = settings_make_fortbildung();
	Flzibf_Store::create_anmeldung( $fb, 'Sync Person', 'sync@example.invalid', array() );
	$GLOBALS['twp']['http_queue'] = array( array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' ) );
	$_POST = array(
		'flzibf_sync_initial' => '1',
		'_wpnonce_initial'     => wp_create_nonce( Flzibf_Sync_Core::NONCE_INITIAL ),
	);
	Flzibf_Sync_Admin::handle_initial_request();
	$res = get_option( 'flzibf_sync_initial_result', array() );
	ok( ! empty( $res['ok'] ), 'Erstsync-Ergebnis ok' );
	eq( 'ok', (string) ( $res['code'] ?? '' ), 'Erstsync code ok' );
	eq( 200, (int) ( $res['http'] ?? 0 ), 'Erstsync HTTP 200' );
	eq( 1, (int) ( $res['fortbildungen'] ?? -1 ), 'Anzahl Fortbildungen im Ergebnis' );
	eq( 1, (int) ( $res['anmeldungen'] ?? -1 ), 'Anzahl Anmeldungen im Ergebnis' );
	ok( ! empty( $res['at'] ), 'Erstsync-Zeitpunkt gespeichert' );
	$notice = get_option( 'flzibf_sync_notice', array() );
	ok( ! empty( $notice['type'] ) && 'success' === $notice['type'], 'Erfolgs-Notice nach Erstsync' );
	$urls = array_column( $GLOBALS['twp']['http_requests'] ?? array(), 'url' );
	ok( in_array( 'https://nextcloud-dev.ddev.site/index.php/apps/flzibf/api/flzibf-sync/webhook', $urls, true ), 'sync.initial wurde an den kanonischen NC-Webhook (flzibf) gesendet' );
	ok( ! in_array( 'https://nextcloud-dev.ddev.site/index.php/apps/flzbqplanung/api/flzibf-sync/webhook', $urls, true ), 'kein Legacy-Versand mehr an flzbqplanung (Cutover abgeschlossen)' );

	// Nicht gekoppelt: sichtbarer Fehler statt "nichts passiert".
	twp_reset();
	$_POST = array(
		'flzibf_sync_initial' => '1',
		'_wpnonce_initial'     => wp_create_nonce( Flzibf_Sync_Core::NONCE_INITIAL ),
	);
	Flzibf_Sync_Admin::handle_initial_request();
	$res = get_option( 'flzibf_sync_initial_result', array() );
	ok( isset( $res['ok'] ) && false === $res['ok'], 'nicht gekoppelt -> ok=false sichtbar' );
	eq( 'not_coupled', (string) ( $res['code'] ?? '' ), 'Code not_coupled' );
	$notice = get_option( 'flzibf_sync_notice', array() );
	ok( ! empty( $notice['type'] ) && 'error' === $notice['type'], 'Fehler-Notice bei not_coupled' );
} );

/* ---------- 5. push_initial liefert Anzahlen ---------- */
twp_test( 'push_initial: Ergebnis enthält ok/code/http + Anzahlen', function () {
	twp_reset();
	settings_couple();
	settings_make_fortbildung();
	$GLOBALS['twp']['http_queue'] = array( array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' ) );
	$res = Flzibf_Sync_Core::push_initial();
	ok( $res['ok'], 'push_initial ok' );
	eq( 1, (int) ( $res['fortbildungen'] ?? -1 ), 'push_initial zählt Fortbildungen' );
	eq( 0, (int) ( $res['anmeldungen'] ?? -1 ), 'push_initial zählt Anmeldungen' );
} );

/* ---------- 6. Admin-Notices rendern und konsumieren ---------- */
twp_test( 'admin_notices: Notice wird einmalig ausgegeben und danach entfernt', function () {
	twp_reset();
	update_option( 'flzibf_sync_notice', array( 'type' => 'success', 'text' => 'Verbindung bestanden.' ) );
	ob_start();
	Flzibf_Sync_Admin::render_admin_notices();
	$out = (string) ob_get_clean();
	ok( str_contains( $out, 'Verbindung bestanden.' ), 'Notice-Text wird ausgegeben' );
	ok( str_contains( $out, 'notice-success' ), 'Notice trägt success-Klasse' );
	eq( array(), get_option( 'flzibf_sync_notice', array() ), 'Notice wird nach Ausgabe konsumiert' );
} );

/* ---------- 7. Admin-Seite: Abschnitt Nextcloud-Verbindung + Health-Status ---------- */
twp_test( 'Admin-Seite rendert Abschnitt Nextcloud-Verbindung, Health-Status, Test- und Erstsync-Button', function () {
	twp_reset();
	settings_couple();
	update_option( 'flzibf_sync_health', array( 'ok' => true, 'at' => time() ) );
	update_option( 'flzibf_sync_initial_result', array( 'ok' => true, 'code' => 'ok', 'http' => 200, 'fortbildungen' => 2, 'anmeldungen' => 3, 'at' => gmdate( 'c' ) ) );
	ob_start();
	Flzibf_Sync_Admin::render_admin_page();
	$out = (string) ob_get_clean();
	ok( str_contains( $out, 'Nextcloud-Verbindung' ), 'Abschnitt Nextcloud-Verbindung vorhanden' );
	ok( str_contains( $out, 'Verbindung testen' ), 'Button Verbindung testen vorhanden' );
	ok( str_contains( $out, 'flzibf_sync_test' ), 'Test-Formular mit eigenem Feld' );
	ok( str_contains( $out, 'bestanden' ), 'Health-Status sichtbar (bestanden)' );
	ok( str_contains( $out, '2' ) && str_contains( $out, '3' ), 'Erstsync-Ergebnis mit Anzahlen prominent sichtbar' );
	ok( str_contains( $out, 'type="password"' ), 'Secret wird als Passwortfeld gerendert (nie Klartext)' );
	ok( ! str_contains( $out, SETTINGS_SECRET ), 'Secret-Wert wird nicht im HTML ausgegeben' );
	ok( str_contains( $out, 'https://nextcloud-dev.ddev.site' ), 'NC-URL im Formular vorbelegt' );
} );

/* ---------- 8. Rückkanal: NC-erzeugte Fortbildung ---------- */
twp_test( 'Rückkanal: NC-erzeugte Fortbildung (wp_post_id<0) legt WP-Post an, Antwort enthält echte ID, kein Echo', function () {
	twp_reset();
	settings_couple();
	$payload = array(
		'wp_post_id'      => -7,
		'title'           => 'NC-Fortbildung',
		'kurzbeschreibung' => 'Kurztext aus NC',
		'zielgruppe'      => 'Alle',
		'ort'             => 'Raum 9',
		'kapazitaet'      => 8,
		'anmeldeschluss'  => '2027-04-01',
		'sichtbar'        => true,
		'felder'          => array(),
		'termine'         => array( array( 'datum' => '2027-04-10', 'beginn' => '09:00', 'ende' => '12:00' ) ),
		'updated_at'      => gmdate( 'c' ),
	);
	$body    = settings_nc_body( 'fortbildung.created', $payload );
	$before  = count( $GLOBALS['twp']['http_requests'] ?? array() );
	$res     = Flzibf_Sync_Rest::handle_event( settings_headers( $body ), $body );
	eq( 200, $res['status'], 'fortbildung.created von NC -> 200' );
	ok( ! empty( $res['body']['ok'] ), 'ok in Antwort' );
	$new_id = (int) ( $res['body']['wp_post_id'] ?? 0 );
	ok( $new_id > 0, 'Antwort enthält die echte WP-Post-ID (Platzhalter ersetzt)' );
	$post = get_post( $new_id );
	ok( $post && 'flzibf_fortbildung' === $post->post_type, 'WP-Post wurde angelegt' );
	eq( 'NC-Fortbildung', (string) $post->post_title, 'Titel übernommen' );
	eq( 'Kurztext aus NC', (string) ( $post->post_content ?? '' ), 'Kurzbeschreibung wird auf post_content gemappt' );
	eq( '-7', (string) get_post_meta( $new_id, '_flzibf_nc_ref', true ), 'NC-Platzhalter als Meta referenziert' );
	$fb = Flzibf_Store::get_fortbildung( $new_id );
	eq( 'Raum 9', (string) $fb['ort'], 'Ort übernommen' );
	eq( 8, (int) $fb['kapazitaet'], 'Kapazität übernommen' );
	$termine = Flzibf_Termine::get( $new_id );
	eq( 1, count( $termine ), 'Terminblock übernommen' );
	eq( '2027-04-10', $termine[0]['datum'], 'Termin-Datum übernommen' );
	eq( $before, count( $GLOBALS['twp']['http_requests'] ?? array() ), 'kein Echo-Dispatch während des_remote_apply' );
} );

/* ---------- 9. Rückkanal: fortbildung.updated inkl. Kurzbeschreibung ---------- */
twp_test( 'Rückkanal: fortbildung.updated aktualisiert Felder + post_content (Kurzbeschreibung)', function () {
	twp_reset();
	settings_couple();
	$id  = settings_make_fortbildung();
	$payload = array(
		'wp_post_id'      => $id,
		'title'           => 'Umbenannt',
		'kurzbeschreibung' => 'Neue Beschreibung',
		'ort'             => 'Raum 11',
		'kapazitaet'      => 20,
		'anmeldeschluss'  => '2027-03-05',
		'updated_at'      => gmdate( 'c', time() + 10 ),
	);
	$body = settings_nc_body( 'fortbildung.updated', $payload, 'evt-settings-2' );
	$res  = Flzibf_Sync_Rest::handle_event( settings_headers( $body ), $body );
	eq( 200, $res['status'], 'fortbildung.updated -> 200' );
	$post = get_post( $id );
	eq( 'Umbenannt', (string) $post->post_title, 'Titel aktualisiert' );
	eq( 'Neue Beschreibung', (string) ( $post->post_content ?? '' ), 'post_content aus kurzbeschreibung aktualisiert' );
	$fb = Flzibf_Store::get_fortbildung( $id );
	eq( 'Raum 11', (string) $fb['ort'], 'Ort aktualisiert' );
	eq( 20, (int) $fb['kapazitaet'], 'Kapazität aktualisiert' );
} );

/* ---------- 10. WP→NC Payload enthält kurzbeschreibung ---------- */
twp_test( 'WP→NC: Fortbildungs-Payload enthält kurzbeschreibung (post_content)', function () {
	twp_reset();
	$id = settings_make_fortbildung();
	wp_update_post( array( 'ID' => $id, 'post_content' => 'Beschreibung aus WP' ) );
	$payload = Flzibf_Sync_Core::payload_fortbildung( $id );
	eq( 'Beschreibung aus WP', (string) ( $payload['kurzbeschreibung'] ?? '' ), 'kurzbeschreibung im Payload' );
} );

/* ---------- 11. Vollabzug: Orphan-Anmeldungen (Fortbildung gelöscht) werden übersprungen ---------- */
twp_test( 'Vollabzug: Anmeldungen ohne existierende Fortbildung werden nicht mitsendet', function () {
	twp_reset();
	$fb = settings_make_fortbildung();
	Flzibf_Store::create_anmeldung( $fb, 'Gültig Person', 'gueltig@example.invalid', array() );
	$orphan = Flzibf_Store::create_anmeldung( $fb, 'Waisen Person', 'waisen@example.invalid', array() );
	wp_delete_post( $fb, true ); // Fortbildung weg -> Anmeldung wird zum Orphan
	$payload = Flzibf_Sync_Core::full_payload();
	eq( 0, count( $payload['fortbildungen'] ), 'gelöschte Fortbildung nicht im Vollabzug' );
	eq( 0, count( $payload['anmeldungen'] ), 'Orphan-Anmeldung wird übersprungen' );

	$fb2 = settings_make_fortbildung();
	Flzibf_Store::create_anmeldung( $fb2, 'Gültig Person', 'gueltig@example.invalid', array() );
	$payload = Flzibf_Sync_Core::full_payload();
	eq( 1, count( $payload['fortbildungen'] ), 'lebende Fortbildung im Vollabzug' );
	eq( 1, count( $payload['anmeldungen'] ), 'gültige Anmeldung im Vollabzug' );
} );

echo "sync-settings-smoke: alle Tests bestanden\n";
