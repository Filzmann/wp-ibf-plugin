<?php
/**
 * Smoke-Tests für den IBF-WP-Sync (Vertrag flzibf-wp-sync-v1):
 * Signatur (inkl. Negativfälle), Terminblöcke, Koppelungsmodus/Healthcheck,
 * REST-Rückkanal (manipuliert/abgelaufen/doppelt), Pseudonymisierung nach ACK.
 *
 * @package flzibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

foreach ( array( 'class-flzibf-logic.php', 'class-flzibf-store.php', 'class-flzibf-capabilities.php', 'class-flzibf-sync-signing.php', 'class-flzibf-termine.php', 'class-flzibf-sync-client.php', 'class-flzibf-sync.php', 'class-flzibf-sync-rest.php' ) as $f ) {
	require dirname( __DIR__ ) . '/includes/' . $f;
}

use function twp_assert as ok;
use function twp_assert_eq as eq;

const SYNC_SECRET = 'test-secret-flzibf-wp-sync-v1';

function sync_headers( string $body, ?int $ts = null, ?string $secret = SYNC_SECRET ): array {
	$ts = $ts ?? time();
	return array(
		'x_flz_sync_timestamp' => (string) $ts,
		'x_flz_sync_signature' => Flzibf_Sync_Signing::sign( $secret ?? SYNC_SECRET, $ts, $body ),
	);
}

function nc_envelope_body( string $event, array $payload, string $event_id = 'evt-1' ): string {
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

function couple(): void {
	update_option( 'flzibf_sync_gekoppelt', 1 );
	update_option( 'flzibf_sync_nc_url', 'https://nextcloud-dev.ddev.site' );
	update_option( 'flzibf_sync_secret', SYNC_SECRET );
}

function make_fortbildung_sync( array $overrides = array() ): int {
	$id = wp_insert_post( array( 'post_type' => 'flzibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Sync-Fortbildung' ) );
	Flzibf_Store::save_fortbildung(
		$id,
		array_merge(
			array(
				'datum'           => '2027-02-10',
				'uhrzeit'         => '09:00-16:30',
				'ort'             => 'Raum 4',
				'zielgruppe'      => 'Pflegefachkräfte',
				'anmeldeschluss'  => '2027-02-01',
				'kapazitaet'      => 12,
				'sichtbar'        => 1,
				'felder'          => array(),
			),
			$overrides
		)
	);
	return $id;
}

/* ---------- 1. Signatur ---------- */
twp_test( 'Signatur: Roundtrip ok, manipuliert/falsch/abgelaufen abgelehnt', function () {
	$body = '{"a":1}';
	$ts   = time();
	$sig  = Flzibf_Sync_Signing::sign( SYNC_SECRET, $ts, $body );
	ok( Flzibf_Sync_Signing::verify( SYNC_SECRET, (string) $ts, $sig, $body, $ts ), 'gültige Signatur muss akzeptiert werden' );
	ok( ! Flzibf_Sync_Signing::verify( SYNC_SECRET, (string) $ts, $sig, '{"a":2}', $ts ), 'manipulierter Body muss abgelehnt werden' );
	ok( ! Flzibf_Sync_Signing::verify( 'anderes-secret', (string) $ts, $sig, $body, $ts ), 'falsches Secret muss abgelehnt werden' );
	$falsified = Flzibf_Sync_Signing::PREFIX . str_repeat( '0', 64 );
	ok( ! Flzibf_Sync_Signing::verify( SYNC_SECRET, (string) $ts, $falsified, $body, $ts ), 'gefälschte Signatur muss abgelehnt werden' );
	$alt = $ts - 301;
	ok( ! Flzibf_Sync_Signing::verify( SYNC_SECRET, (string) $alt, Flzibf_Sync_Signing::sign( SYNC_SECRET, $alt, $body ), $body, $ts ), 'abgelaufener Timestamp (Replay) muss abgelehnt werden' );
	ok( ! Flzibf_Sync_Signing::verify( SYNC_SECRET, 'kein-timestamp', $sig, $body, $ts ), 'nicht-numerischer Timestamp muss abgelehnt werden' );
	ok( ! Flzibf_Sync_Signing::verify( '', (string) $ts, $sig, $body, $ts ), 'leeres Secret darf nie akzeptieren' );
	$rand = $ts + 299;
	ok( Flzibf_Sync_Signing::verify( SYNC_SECRET, (string) $rand, Flzibf_Sync_Signing::sign( SYNC_SECRET, $rand, $body ), $body, $ts ), 'Timestamp innerhalb des Replay-Fensters muss akzeptiert werden' );
} );

/* ---------- 2. Terminblöcke ---------- */
twp_test( 'Terminblöcke: Sanitize, Legacy-Migration idempotent, CSV', function () {
	$san = Flzibf_Termine::sanitize(
		array(
			array( 'datum' => '2027-02-11', 'beginn' => '9:00', 'ende' => '12:30' ),
			array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ),
			array( 'datum' => 'kein-datum', 'beginn' => '09:00', 'ende' => '10:00' ),
			array( 'datum' => '2027-02-10', 'beginn' => '25:00', 'ende' => '26:00' ),
			array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ), // Duplikat
		)
	);
	eq( 2, count( $san ), 'nur gültige, deduplizierte Blöcke' );
	eq( '2027-02-10', $san[0]['datum'], 'Sortierung nach Datum' );
	eq( '09:00', $san[0]['beginn'], 'Zeit normalisiert auf HH:MM' );

	twp_reset();
	$id = make_fortbildung_sync();
	$termine = Flzibf_Termine::get( $id ); // löst Legacy-Migration aus
	eq( 1, count( $termine ), 'Legacy-Einzeltermin wird zu einem Block migriert' );
	eq( '2027-02-10', $termine[0]['datum'], 'Migration: Datum übernommen' );
	eq( '09:00', $termine[0]['beginn'], 'Migration: Beginn aus "09:00-16:30"' );
	eq( '16:30', $termine[0]['ende'], 'Migration: Ende aus "09:00-16:30"' );
	$again = Flzibf_Termine::get( $id );
	eq( $termine, $again, 'Migration ist idempotent' );
	$csv = Flzibf_Termine::to_csv_rows( $termine );
	eq( 'Datum;Beginn;Ende', $csv[0], 'CSV-Kopfzeile' );
	eq( '2027-02-10;09:00;16:30', $csv[1], 'CSV-Zeile' );
} );

twp_test( 'Terminblöcke: Admin-Eingabe (Meta-Box) parst Zeilen sanitized', function () {
	twp_reset();
	$id  = make_fortbildung_sync();
	$_POST['_wpnonce_termine']       = wp_create_nonce( 'flzibf_termine_meta' );
	$_POST['flzibf_termine_input']  = "2027-02-10 09:00-16:30\n2027-02-11 9:00-12:30\nkaputte-zeile\n";
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	$termine = Flzibf_Termine::get( $id );
	eq( 2, count( $termine ), 'zwei gültige Blöcke gespeichert, kaputte Zeile verworfen' );
	eq( '12:30', $termine[1]['ende'], 'Ende des zweiten Blocks' );
	unset( $_POST['_wpnonce_termine'], $_POST['flzibf_termine_input'] );
	// Ohne Nonce wird nichts gespeichert.
	$_POST['flzibf_termine_input'] = "2027-03-01 08:00-10:00\n";
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	eq( 2, count( Flzibf_Termine::get( $id ) ), 'ohne gültige Nonce kein Speichern' );
	unset( $_POST['flzibf_termine_input'] );
} );

/* ---------- 3. Koppelungsmodus + Healthcheck ---------- */
twp_test( 'Koppelungsmodus: Formular schließt bei NC-Ausfall, öffnet bei Healthcheck', function () {
	twp_reset();
	ok( Flzibf_Sync_Core::formular_offen(), 'ohne Kopplung ist das Formular offen' );
	couple();
	// NC nicht erreichbar: Lazy-Healthcheck schlägt fehl -> geschlossen (deterministisch via HTTP-500-Queue).
	$GLOBALS['twp']['http_queue'] = array_fill( 0, 8, array( 'response' => array( 'code' => 500, 'message' => '' ), 'body' => '' ) );
	ok( ! Flzibf_Sync_Core::formular_offen(), 'gekoppelt ohne Health-Status und NC down = geschlossen' );
	update_option( 'flzibf_sync_health', array( 'ok' => true, 'at' => time() ) );
	ok( Flzibf_Sync_Core::formular_offen(), 'frischer Healthcheck öffnet das Formular (kein Lazy-Request nötig)' );
	update_option( 'flzibf_sync_health', array( 'ok' => true, 'at' => time() - 301 ) );
	ok( ! Flzibf_Sync_Core::formular_offen(), 'stale + NC down = geschlossen (Lazy-Check fehlgeschlagen)' );
	update_option( 'flzibf_sync_health', array( 'ok' => false, 'at' => time() ) );
	ok( ! Flzibf_Sync_Core::formular_offen(), 'fehlgeschlagener Healthcheck + NC down = geschlossen' );
	// Ausgabe-Filter: Shortcode/Block werden ersetzt.
	$out = Flzibf_Sync_Core::filter_shortcode_output( '<form>original</form>', 'flzibf_anmeldung', array(), array() );
	ok( str_contains( $out, 'geschlossen' ), 'Shortcode-Ausgabe wird bei NC-Ausfall ersetzt' );
	$out2 = Flzibf_Sync_Core::filter_shortcode_output( '<form>x</form>', 'anderer_shortcode', array(), array() );
	eq( '<form>x</form>', $out2, 'fremde Shortcodes bleiben unverändert' );
	// Healthcheck-Client speichert Ergebnis.
	$GLOBALS['twp']['http_queue'] = array( array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' ) );
	ok( Flzibf_Sync_Client::healthcheck(), 'Healthcheck gegen NC liefert ok' );
	ok( Flzibf_Sync_Client::health_fresh(), 'danach ist der Healthcheck frisch' );
	$GLOBALS['twp']['http_queue'] = array( array( 'response' => array( 'code' => 500 ), 'body' => '' ) );
	ok( ! Flzibf_Sync_Client::healthcheck(), 'HTTP 500 = Healthcheck nicht bestanden' );
	ok( ! Flzibf_Sync_Client::health_fresh(), 'danach nicht frisch' );
} );

/* ---------- 4. Event-Versand WP→NC ---------- */
twp_test( 'Event-Versand: signierter POST an NC-Webhook, nur im Koppelungsmodus', function () {
	twp_reset();
	$id = make_fortbildung_sync();
	Flzibf_Sync_Core::dispatch( 'fortbildung.created', Flzibf_Sync_Core::payload_fortbildung( $id ) );
	eq( 0, count( $GLOBALS['twp']['http_requests'] ?? array() ), 'ohne Kopplung kein Versand' );
	couple();
	$GLOBALS['twp']['http_requests'] = array();
	Flzibf_Sync_Core::on_save_post( $id );
	$reqs = $GLOBALS['twp']['http_requests'];
	eq( 1, count( $reqs ), 'nur kanonischer Versand an flzibf (Cutover v1.5 abgeschlossen)' );
	$r = $reqs[0] ?? null;
	ok( null !== $r, 'gekoppelt wird ein Request versendet' );
	eq( 'https://nextcloud-dev.ddev.site/index.php/apps/flzibf/api/flzibf-sync/webhook', $r['url'], 'Webhook-URL (kanonisch flzibf)' );
	$headers = $r['args']['headers'];
	ok( isset( $headers['X-FLZ-Sync-Timestamp'], $headers['X-FLZ-Sync-Signature'] ), 'Signatur-Header gesetzt' );
	$envelope = json_decode( (string) $r['args']['body'], true );
	eq( 'flzibf-wp-sync-v1', $envelope['contract'], 'Envelope-Vertrag' );
	eq( 'fortbildung.created', $envelope['event'], 'Event-Typ created beim ersten Speichern' );
	eq( 'wp', $envelope['source'], 'Envelope-Source wp' );
	eq( 1, count( $envelope['payload']['termine'] ), 'Terminblöcke im Payload' );
	// Signatur des versendeten Requests ist verifizierbar.
	ok( Flzibf_Sync_Signing::verify( SYNC_SECRET, $headers['X-FLZ-Sync-Timestamp'], $headers['X-FLZ-Sync-Signature'], (string) $r['args']['body'] ), 'versendete Signatur verifiziert' );
	// Zweites Speichern = updated.
	$GLOBALS['twp']['http_requests'] = array();
	Flzibf_Sync_Core::on_save_post( $id );
	eq( 'fortbildung.updated', json_decode( (string) $GLOBALS['twp']['http_requests'][0]['args']['body'], true )['event'], 'erneutes Speichern = updated' );
} );

/* ---------- 5. REST-Rückkanal NC→WP ---------- */
twp_test( 'REST: ACK pseudonymisiert PB-Daten, Duplikat idempotent, Negativfälle', function () {
	twp_reset();
	couple();
	$fb = make_fortbildung_sync();
	$an = Flzibf_Store::create_anmeldung( $fb, 'Erika Mustermann', 'erika@example.invalid', array( 'rollstuhl' => true ) );
	ok( '' !== (string) get_post_meta( $an, Flzibf_Store::META_EMAIL, true ), 'vor ACK liegt die E-Mail in WP' );

	// Ungültige Signatur.
	$body = nc_envelope_body( 'sync.ack', array( 'wp_anmeldung_id' => $an ) );
	$res  = Flzibf_Sync_Rest::handle_event( array( 'x_flz_sync_timestamp' => (string) time(), 'x_flz_sync_signature' => 'sha256=falsch' ), $body );
	eq( 401, $res['status'], 'manipulierte Signatur -> 401' );
	eq( 'invalid_signature', $res['body']['error'], 'Fehlercode invalid_signature' );

	// Abgelaufener Timestamp.
	$ts   = time() - 600;
	$res  = Flzibf_Sync_Rest::handle_event( sync_headers( $body, $ts ), $body );
	eq( 401, $res['status'], 'abgelaufen -> 401' );
	eq( 'signature_expired', $res['body']['error'], 'Fehlercode signature_expired' );

	// Falscher Vertrag / unbekanntes Event / falsche Quelle.
	$bad_contract = (string) wp_json_encode( array( 'contract' => 'flzibf-wp-sync-v9', 'event' => 'sync.ack', 'event_id' => 'e1', 'source' => 'nc', 'payload' => array() ) );
	eq( 400, Flzibf_Sync_Rest::handle_event( sync_headers( $bad_contract ), $bad_contract )['status'], 'falscher Vertrag -> 400' );
	$unknown = nc_envelope_body( 'sync.unknown', array(), 'e2' );
	eq( 'unknown_event', Flzibf_Sync_Rest::handle_event( sync_headers( $unknown ), $unknown )['body']['error'], 'unbekanntes Event -> unknown_event' );
	$wrong_source = str_replace( '"source":"nc"', '"source":"wp"', nc_envelope_body( 'sync.ack', array( 'wp_anmeldung_id' => $an ), 'e3' ) );
	eq( 400, Flzibf_Sync_Rest::handle_event( sync_headers( $wrong_source ), $wrong_source )['status'], 'Quelle wp wird abgelehnt (Echo-Schutz)' );

	// Gültiger ACK.
	$res = Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 200, $res['status'], 'gültiger ACK -> 200' );
	ok( '' === (string) get_post_meta( $an, Flzibf_Store::META_EMAIL, true ), 'nach ACK ist die E-Mail in WP gelöscht' );
	ok( '' === (string) get_post_meta( $an, Flzibf_Store::META_NAME, true ), 'nach ACK ist der Name in WP gelöscht' );
	ok( '' === (string) get_post_meta( $an, Flzibf_Store::feld_meta_key( 'rollstuhl' ), true ), 'nach ACK sind Zusatzfelder in WP gelöscht' );
	$log = get_option( 'flzibf_sync_pseudonymized_log', array() );
	eq( $an, $log[0]['id'] ?? 0, 'Pseudonymisierung wird geloggt (nur ID + Grund)' );
	eq( 'ack', $log[0]['grund'] ?? '', 'Log-Grund ack' );

	// Doppeltes Event = idempotent.
	$res2 = Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 200, $res2['status'], 'Duplikat -> 200' );
	ok( ! empty( $res2['body']['duplicate'] ), 'Duplikat wird als duplicate markiert' );
} );

twp_test( 'REST: Status-Update aus NC (LWW), ungültiger Status, unbekannte Referenz', function () {
	twp_reset();
	couple();
	$fb = make_fortbildung_sync();
	$an = Flzibf_Store::create_anmeldung( $fb, 'Max Muster', 'max@example.invalid', array() );

	// Unbekannte Referenz.
	$body = nc_envelope_body( 'anmeldung.updated', array( 'wp_anmeldung_id' => 9999, 'status' => 'bestaetigt', 'updated_at' => gmdate( 'c', time() + 10 ) ), 'r1' );
	eq( 404, Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body )['status'], 'unbekannte Anmeldung -> 404' );

	// Ungültiger Status.
	$body = nc_envelope_body( 'anmeldung.updated', array( 'wp_anmeldung_id' => $an, 'status' => 'gehackt', 'updated_at' => gmdate( 'c', time() + 10 ) ), 'r2' );
	$res  = Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 422, $res['status'], 'ungültiger Status -> 422' );
	eq( 'invalid_status', $res['body']['error'], 'Fehlercode invalid_status' );
	eq( 'angemeldet', Flzibf_Store::get_anmeldung( $an )['status'], 'Status bleibt nach ungültigem Event unverändert' );

	// Gültiges neueres Event wird angewendet.
	$body = nc_envelope_body( 'anmeldung.updated', array( 'wp_anmeldung_id' => $an, 'status' => 'bestaetigt', 'notiz' => 'intern', 'updated_at' => gmdate( 'c', time() + 3600 ) ), 'r3' );
	$res  = Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 200, $res['status'], 'gültiges Update -> 200' );
	eq( 'bestaetigt', Flzibf_Store::get_anmeldung( $an )['status'], 'Status aus NC übernommen' );
	eq( 'intern', Flzibf_Store::get_anmeldung( $an )['notiz'], 'Notiz aus NC übernommen' );

	// Älteres Event verliert (LWW).
	$body = nc_envelope_body( 'anmeldung.updated', array( 'wp_anmeldung_id' => $an, 'status' => 'warteliste', 'updated_at' => '2020-01-01T00:00:00+00:00' ), 'r4' );
	Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 'bestaetigt', Flzibf_Store::get_anmeldung( $an )['status'], 'älteres Event wird per LWW verworfen' );

	// Löschung aus NC.
	$body = nc_envelope_body( 'anmeldung.deleted', array( 'wp_anmeldung_id' => $an ), 'r5' );
	eq( 200, Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body )['status'], 'Löschung -> 200' );
	ok( null === Flzibf_Store::get_anmeldung( $an ), 'Anmeldung ist in WP gelöscht' );
} );

twp_test( 'REST: LWW vergleicht UTC korrekt (post_modified_gmt statt site-lokalem post_modified)', function () {
	twp_reset();
	couple();
	$fb = make_fortbildung_sync();
	$an = Flzibf_Store::create_anmeldung( $fb, 'Utc Test', 'utc@example.invalid', array() );
	// Regression Live-Smoke: post_modified ist site-lokal (UTC+1), post_modified_gmt UTC.
	// Ein NC-Event "jetzt" (UTC) darf nicht gegen die lokale Wandzeit verlieren.
	$GLOBALS['twp']['posts'][ $an ]['post_modified']     = gmdate( 'Y-m-d H:i:s', time() + 3600 ); // lokal = UTC+1 -> eine Stunde "in der Zukunft" als UTC gelesen
	$GLOBALS['twp']['posts'][ $an ]['post_modified_gmt'] = gmdate( 'Y-m-d H:i:s', time() - 60 );  // gmt: vor einer Minute
	$body = nc_envelope_body( 'anmeldung.updated', array( 'wp_anmeldung_id' => $an, 'status' => 'bestaetigt', 'updated_at' => gmdate( 'c' ) ), 'utc-1' );
	$res  = Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 200, $res['status'], 'Event mit aktueller UTC-Zeit -> 200' );
	eq( 'bestaetigt', Flzibf_Store::get_anmeldung( $an )['status'], 'neueres UTC-Event wird trotz lokaler post_modified-Zeit angewendet' );
	// Älteres UTC-Event verliert weiterhin.
	$body = nc_envelope_body( 'anmeldung.updated', array( 'wp_anmeldung_id' => $an, 'status' => 'warteliste', 'updated_at' => '2020-01-01T00:00:00+00:00' ), 'utc-2' );
	Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 'bestaetigt', Flzibf_Store::get_anmeldung( $an )['status'], 'älteres UTC-Event wird verworfen' );
} );

twp_test( 'REST: Vollabzug und Health sind signiert geschützt', function () {
	twp_reset();
	couple();
	$fb = make_fortbildung_sync();
	// Ungültig signiert.
	$res = Flzibf_Sync_Rest::handle_full_request( (object) array() );
	eq( 401, $res['status'], 'Vollabzug ohne Signatur -> 401' );
	// Signiert (GET: leerer Body).
	$headers = sync_headers( '' );
	$req     = new class( $headers ) {
		public function __construct( private array $h ) {}
		public function get_headers() {
			return array(
				'x_flz_sync_timestamp' => array( $this->h['x_flz_sync_timestamp'] ),
				'x_flz_sync_signature' => array( $this->h['x_flz_sync_signature'] ),
			);
		}
		public function get_body() { return ''; }
	};
	$res = Flzibf_Sync_Rest::handle_full_request( $req );
	eq( 200, $res['status'], 'signierter Vollabzug -> 200' );
	eq( 'flzibf-wp-sync-v1', $res['body']['contract'], 'Vollabzug trägt den Vertrag' );
	eq( 1, count( $res['body']['payload']['fortbildungen'] ), 'Vollabzug enthält die Fortbildung' );
	eq( 1, count( $res['body']['payload']['fortbildungen'][0]['termine'] ), 'Vollabzug enthält Terminblöcke' );
} );

/* ---------- 6. Pufferfrist ---------- */
twp_test( 'Pufferfrist: PB-Daten älter als Retention werden gelöscht (mit Log)', function () {
	twp_reset();
	couple();
	update_option( 'flzibf_sync_retention_tage', 30 );
	$fb = make_fortbildung_sync();
	$alt = Flzibf_Store::create_anmeldung( $fb, 'Alt Person', 'alt@example.invalid', array() );
	update_post_meta( $alt, Flzibf_Store::META_CREATED, gmdate( 'Y-m-d H:i:s', strtotime( '-40 days' ) ) );
	$neu = Flzibf_Store::create_anmeldung( $fb, 'Neu Person', 'neu@example.invalid', array() );
	$n   = Flzibf_Sync_Core::purge_pb_older_than_retention();
	eq( 1, $n, 'nur die alte Anmeldung wird pseudonymisiert' );
	ok( '' === (string) get_post_meta( $alt, Flzibf_Store::META_EMAIL, true ), 'alte E-Mail gelöscht' );
	ok( '' !== (string) get_post_meta( $neu, Flzibf_Store::META_EMAIL, true ), 'neue E-Mail bleibt innerhalb der Frist erhalten' );
	$log = get_option( 'flzibf_sync_purge_log', array() );
	eq( 1, $log[0]['anzahl'] ?? 0, 'Löschung wird mit Anzahl geloggt' );
} );

/* ---------- 7. Kategorie/Farbe (Vertrag flzibf-wp-sync-v1 §12 v1.2) ---------- */
twp_test( 'Kategorie/Farbe: Payload + Persistenz sanitized, apply_event (NC→WP) sanitized', function () {
	twp_reset();
	couple();
	$fb = make_fortbildung_sync( array( 'kategorie' => '<b>Pflege</b> & Co', 'farbe' => '#a1b2c3' ) );
	$p  = Flzibf_Sync_Core::payload_fortbildung( $fb );
	eq( 'Pflege & Co', $p['kategorie'] ?? null, 'Kategorie im WP→NC-Payload (sanitized)' );
	eq( '#A1B2C3', $p['farbe'] ?? null, 'Farbe im WP→NC-Payload (normalisiert)' );
	$stored = Flzibf_Store::get_fortbildung( $fb );
	eq( 'Pflege & Co', $stored['kategorie'], 'Kategorie als Post-Meta _flzibf_kategorie persistiert' );
	eq( '#A1B2C3', $stored['farbe'], 'Farbe als Post-Meta _flzibf_farbe persistiert' );

	// NC→WP: signiertes fortbildung.updated übernimmt kategorie/farbe sanitized.
	$body = nc_envelope_body(
		'fortbildung.updated',
		array(
			'wp_post_id'      => $fb,
			'title'           => 'Sync-Fortbildung',
			'kategorie'       => 'Recht<script>alert(1)</script>',
			'farbe'           => 'javascript:alert(1)',
			'updated_at'      => gmdate( 'c', time() + 10 ),
			'termine'         => array( array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ) ),
		)
	);
	$res = Flzibf_Sync_Rest::handle_event( sync_headers( $body ), $body );
	eq( 200, $res['status'], 'signiertes fortbildung.updated -> 200' );
	$fb2 = Flzibf_Store::get_fortbildung( $fb );
	eq( 'Recht', $fb2['kategorie'], 'apply_event: Kategorie sanitized übernommen' );
	eq( '', $fb2['farbe'], 'apply_event: ungültige Farbe wird zu leer sanitized' );
	eq( '_flzibf_kategorie', Flzibf_Store::FMETA_KATEGORIE, 'Meta-Schlüssel Kategorie kanonisch' );
	eq( '_flzibf_farbe', Flzibf_Store::FMETA_FARBE, 'Meta-Schlüssel Farbe kanonisch' );
} );

echo "sync-smoke: alle Tests bestanden\n";
