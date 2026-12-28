<?php
/**
 * Smoke-Tests für die strukturierte Terminblock-Eingabe (Admin-Meta-Box):
 * wiederholbare Zeilen (Datum/ Beginn/ Ende), serverseitige Validierung und
 * Sanitization, Undo (vorheriger Stand), Accessibility (deutsche Labels mit
 * Umlauts, Tastaturbedienung, sichtbarer Fokus) und bedingtes Enqueue des
 * Admin-JS. Kanonisches Speicherformat bleibt die Meta `_flzibf_termine`.
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

foreach ( array( 'class-flzibf-logic.php', 'class-flzibf-store.php', 'class-flzibf-capabilities.php', 'class-flzibf-sync-signing.php', 'class-flzibf-termine.php', 'class-flzibf-sync-client.php', 'class-flzibf-sync.php', 'class-flzibf-sync-rest.php' ) as $f ) {
	require dirname( __DIR__ ) . '/includes/' . $f;
}

use function twp_assert as ok;
use function twp_assert_eq as eq;

function termine_ui_fortbildung(): int {
	$id = wp_insert_post( array( 'post_type' => 'flzibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Termin-UI-Fortbildung' ) );
	Flzibf_Store::save_fortbildung(
		$id,
		array(
			'datum'          => '2027-02-10',
			'uhrzeit'        => '09:00-16:30',
			'ort'            => 'Raum 4',
			'zielgruppe'     => 'Pflegefachkräfte',
			'anmeldeschluss' => '2027-02-01',
			'kapazitaet'     => 12,
			'sichtbar'       => 1,
			'felder'         => array(),
		)
	);
	return $id;
}

function termine_ui_rows_post( array $rows ): void {
	$_POST['_wpnonce_termine']        = wp_create_nonce( 'flzibf_termine_meta' );
	$_POST['flzibf_termine_rows']    = $rows;
}

/* ---------- 1. Strukturierte Zeilen: Validierung + Sanitization ---------- */
twp_test( 'Terminblock-Zeilen (strukturiert): gültige Blöcke gespeichert, ungültige verworfen', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	termine_ui_rows_post(
		array(
			array( 'datum' => '2027-02-11', 'beginn' => '9:00', 'ende' => '12:30' ),
			array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ),
			array( 'datum' => '2027-02-12', 'beginn' => '14:00', 'ende' => '12:00' ), // Ende vor Beginn -> ungültig
			array( 'datum' => 'kaputt', 'beginn' => '', 'ende' => '' ),                // kein Datum -> ungültig
			array( 'datum' => '2027-02-13', 'beginn' => '25:00', 'ende' => '26:00' ),  // ungültige Zeit -> ungültig
		)
	);
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	$termine = Flzibf_Termine::get( $id );
	eq( 2, count( $termine ), 'nur zwei gültige Blöcke gespeichert' );
	eq( '2027-02-10', $termine[0]['datum'], 'Sortierung nach Datum' );
	eq( '09:00', $termine[0]['beginn'], 'Beginn normalisiert' );
	eq( '16:30', $termine[0]['ende'], 'Ende des ersten Blocks' );
	eq( '12:30', $termine[1]['ende'], 'Ende des zweiten Blocks' );
	// Kanonisches Speicherformat bleibt sanitiziertes JSON in _flzibf_termine.
	$raw = (string) get_post_meta( $id, '_flzibf_termine', true );
	ok( '' !== $raw && is_array( json_decode( $raw, true ) ), '_flzibf_termine enthält JSON-Array' );
	unset( $_POST['_wpnonce_termine'], $_POST['flzibf_termine_rows'] );
} );

/* ---------- 2. Sicherheit: Nonce + Capability ---------- */
twp_test( 'Terminblock-Zeilen: ohne Nonce bzw. ohne Capability kein Speichern', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	$baseline = count( Flzibf_Termine::get( $id ) ); // Legacy-Migration: 1 Block.
	// Ohne Nonce.
	$_POST['flzibf_termine_rows'] = array( array( 'datum' => '2027-03-01', 'beginn' => '08:00', 'ende' => '10:00' ) );
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	eq( $baseline, count( Flzibf_Termine::get( $id ) ), 'ohne Nonce wird nichts gespeichert' );
	// Mit Nonce, aber ohne Capability.
	$GLOBALS['twp']['caps']['administrator'] = array();
	termine_ui_rows_post( array( array( 'datum' => '2027-03-01', 'beginn' => '08:00', 'ende' => '10:00' ) ) );
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	eq( $baseline, count( Flzibf_Termine::get( $id ) ), 'ohne flzibf_verwaltung wird nichts gespeichert' );
	unset( $_POST['_wpnonce_termine'], $_POST['flzibf_termine_rows'] );
} );

/* ---------- 3. Undo: vorheriger Stand wiederherstellbar ---------- */
twp_test( 'Terminblock-Undo: letzter Stand vor dem Speichern wird wiederhergestellt', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	$stand_a = array( array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ) );
	$stand_b = array(
		array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ),
		array( 'datum' => '2027-02-11', 'beginn' => '09:00', 'ende' => '12:30' ),
	);
	termine_ui_rows_post( $stand_a );
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	eq( 1, count( Flzibf_Termine::get( $id ) ), 'Stand A gespeichert' );
	termine_ui_rows_post( $stand_b );
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	eq( 2, count( Flzibf_Termine::get( $id ) ), 'Stand B gespeichert' );
	// Undo über admin-post-Action mit Nonce.
	$_GET['post_id']              = (string) $id;
	$_REQUEST['_wpnonce']         = wp_create_nonce( 'flzibf_termine_undo' );
	Flzibf_Sync_Admin::handle_termine_undo();
	eq( 1, count( Flzibf_Termine::get( $id ) ), 'Undo stellt Stand A wieder her' );
	eq( '2027-02-10', Flzibf_Termine::get( $id )[0]['datum'], 'Undo: Datum aus Stand A' );
	// Erneutes Undo ohne gespeicherten Vorzustand bleibt wirkungslos.
	Flzibf_Sync_Admin::handle_termine_undo();
	eq( 1, count( Flzibf_Termine::get( $id ) ), 'zweites Undo ohne Vorzustand ist No-Op' );
	// Undo ohne Nonce darf nichts ändern (check_admin_referer wirft WpDieException).
	termine_ui_rows_post( $stand_b );
	Flzibf_Sync_Admin::save_termine_meta_box( $id );
	unset( $_REQUEST['_wpnonce'] );
	$thrown = false;
	try {
		Flzibf_Sync_Admin::handle_termine_undo();
	} catch ( WpDieException $e ) {
		$thrown = true;
	}
	ok( $thrown, 'Undo ohne gültige Nonce wird abgebrochen (wp_die)' );
	eq( 2, count( Flzibf_Termine::get( $id ) ), 'Undo ohne gültige Nonce ändert nichts' );
	unset( $_GET['post_id'], $_POST['_wpnonce_termine'], $_POST['flzibf_termine_rows'] );
} );

/* ---------- 4. Rendering: strukturierte, barrierearme Meta-Box ---------- */
twp_test( 'Meta-Box rendert strukturierte Zeilen: date/time-Inputs, Umlauts, Fokus-Stil, Template, Undo-Link', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	Flzibf_Termine::save(
		$id,
		array(
			array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ),
			array( 'datum' => '2027-02-11', 'beginn' => '09:00', 'ende' => '12:30' ),
		)
	);
	// Vorzustand für Undo-Link simulieren.
	update_post_meta( $id, '_flzibf_termine_prev', wp_json_encode( array( array( 'datum' => '2027-01-05', 'beginn' => '08:00', 'ende' => '10:00' ) ) ) );
	ob_start();
	Flzibf_Sync_Admin::render_termine_meta_box( $id );
	$html = (string) ob_get_clean();
	ok( false !== strpos( $html, 'type="date"' ), 'date-Input für Datum vorhanden' );
	ok( false !== strpos( $html, 'type="time"' ), 'time-Inputs für Beginn/Ende vorhanden' );
	ok( false !== strpos( $html, 'name="flzibf_termine_rows[0][datum]"' ), ' strukturierte Zeilennamen rows[i][datum]' );
	ok( false !== strpos( $html, 'name="flzibf_termine_rows[1][ende]"' ), ' zweite Zeile mit Index 1' );
	ok( false !== strpos( $html, 'value="2027-02-10"' ), ' gespeicherter Wert vorbefüllt' );
	ok( false !== strpos( $html, 'Terminblock hinzufügen' ), ' Hinzufügen-Button mit Umlaut' );
	ok( false !== strpos( $html, 'Entfernen' ), ' Entfernen-Button vorhanden' );
	ok( false !== strpos( $html, '<template' ), ' Template für neue Zeilen vorhanden' );
	ok( false !== strpos( $html, ':focus-visible' ), ' sichtbarer Tastatur-Fokus per CSS definiert' );
	ok( false !== strpos( $html, 'aria-label' ), ' aria-Labels für Screenreader vorhanden' );
	ok( false !== strpos( $html, 'name="_wpnonce_termine"' ), ' Nonce-Feld vorhanden' );
	ok( false !== strpos( $html, 'flzibf_termine_undo' ), ' Undo-Link nur bei vorhandenem Vorzustand' );
	ok( false !== strpos( $html, 'Terminblöcke als CSV exportieren' ), ' CSV-Export-Link bleibt erhalten' );
	ok( false === strpos( $html, '<textarea' ), ' keine Textarea mehr in der Terminblock-Meta-Box' );
	delete_post_meta( $id, '_flzibf_termine_prev' );
	ob_start();
	Flzibf_Sync_Admin::render_termine_meta_box( $id );
	$html2 = (string) ob_get_clean();
	ok( false === strpos( $html2, 'flzibf_termine_undo' ), ' ohne Vorzustand kein Undo-Link' );
} );

/* ---------- 5. Admin-JS nur auf den richtigen Screens ---------- */
twp_test( 'Admin-Assets: termine-admin.js nur auf Fortbildungs-Bearbeitungsseiten enqueued', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	$_GET['post'] = (string) $id;
	Flzibf_Sync_Admin::enqueue_termine_admin_assets( 'post.php' );
	ok( in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'Script auf post.php der Fortbildung enqueued' );
	$GLOBALS['twp']['enqueued'] = array();
	Flzibf_Sync_Admin::enqueue_termine_admin_assets( 'edit.php' );
	ok( ! in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'kein Enqueue auf Listenansicht' );
	$GLOBALS['twp']['enqueued'] = array();
	$_GET['post'] = (string) wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Artikel' ) );
	Flzibf_Sync_Admin::enqueue_termine_admin_assets( 'post.php' );
	ok( ! in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'kein Enqueue für andere Post-Types' );
	unset( $_GET['post'] );
	$GLOBALS['twp']['enqueued'] = array();
	Flzibf_Sync_Admin::enqueue_termine_admin_assets( 'post-new.php' );
	ok( in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'Enqueue auf post-new.php (neue Fortbildung)' );
} );

/* ---------- 6. ID-Vertrag Meta-Box <-> termine-admin.js (Regression-Guard) ---------- */
twp_test( 'Terminblock-UI: Meta-Box-IDs matchen termine-admin.js (Liste/Add/Template/Row)', function () {
	twp_reset();
	$id   = termine_ui_fortbildung();
	$post = get_post( $id );
	ob_start();
	Flzibf_Sync_Admin::render_termine_meta_box( $post );
	$html = (string) ob_get_clean();
	$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/termine-admin.js' );
	foreach ( array( 'flz-ibf-termin-list', 'flz-ibf-termin-add', 'flz-ibf-termin-template' ) as $needle ) {
		ok( str_contains( $html, 'id="' . $needle . '"' ), "Meta-Box enthält id=$needle" );
		ok( str_contains( $js, $needle ), "termine-admin.js referenziert $needle" );
	}
	ok( str_contains( $html, '__INDEX__' ), 'Template nutzt __INDEX__-Platzhalter' );
	ok( str_contains( $html, 'flz-ibf-termin-row' ), 'Template enthält .flz-ibf-termin-row' );
	ok( str_contains( $js, 'flz-ibf-termin-row' ), 'JS kennt .flz-ibf-termin-row' );
	ok( str_contains( $js, 'DOMContentLoaded' ), 'JS bindet Listener nach DOMContentLoaded' );
	ok( str_contains( $js, "addEventListener( 'click'" ), 'JS hat Klick-Handler für Add/Remove' );
	ok( preg_match( '/id="flz-ibf-termin-add"[^>]*type="button"|type="button"[^>]*id="flz-ibf-termin-add"/', $html ) === 1, 'Add-Button ist type=button (kein Form-Submit)' );
	ok( str_contains( $html, 'type="date"' ) && str_contains( $html, 'type="time"' ), 'Zeilen enthalten date/time-Inputs' );
} );

/* ---------- 7. Rückkanal: kurzbeschreibung mit XSS wird via wp_kses_post gefiltert ---------- */
const TERM_UI2_SECRET = 'test-secret-termine-ui';

function term_ui2_headers( string $body ): array {
	$ts = time();
	return array(
		'x_flz_sync_timestamp' => (string) $ts,
		'x_flz_sync_signature' => Flzibf_Sync_Signing::sign( TERM_UI2_SECRET, $ts, $body ),
	);
}

function term_ui2_body( string $event, array $payload, string $event_id ): string {
	return (string) wp_json_encode(
		array(
			'contract'    => 'ibf-wp-sync-v1',
			'event'       => $event,
			'event_id'    => $event_id,
			'occurred_at' => gmdate( 'c' ),
			'source'      => 'nc',
			'payload'     => $payload,
		)
	);
}

twp_test( 'Rückkanal: fortbildung.updated mit script/onerror in kurzbeschreibung -> post_content gefiltert', function () {
	twp_reset();
	update_option( 'flzibf_sync_gekoppelt', 1 );
	update_option( 'flzibf_sync_nc_url', 'https://nextcloud-dev.ddev.site' );
	update_option( 'flzibf_sync_secret', TERM_UI2_SECRET );
	$id = termine_ui_fortbildung();
	$dirty = '<p onclick="evil()">Text <b>fett</b></p><script>alert(1)</script><img src=x onerror="evil()"><a href="javascript:evil()">bad</a>';
	$payload = array(
		'wp_post_id'      => $id,
		'title'           => 'XSS-FB',
		'kurzbeschreibung' => $dirty,
		'updated_at'      => gmdate( 'c', time() + 10 ),
	);
	$body = term_ui2_body( 'fortbildung.updated', $payload, 'evt-term-ui-1' );
	$res  = Flzibf_Sync_Rest::handle_event( term_ui2_headers( $body ), $body );
	eq( 200, $res['status'], 'fortbildung.updated -> 200' );
	$post = get_post( $id );
	$content = (string) ( $post->post_content ?? '' );
	ok( ! str_contains( $content, '<script' ), 'script-Tag nicht in post_content' );
	ok( ! str_contains( $content, 'alert(1)' ), 'script-Inhalt nicht in post_content' );
	ok( ! str_contains( $content, 'onclick' ), 'onclick-Attribut entfernt' );
	ok( ! str_contains( $content, 'onerror' ), 'onerror-Attribut entfernt' );
	ok( ! str_contains( $content, 'javascript:' ), 'javascript:-URL entfernt' );
	ok( str_contains( $content, '<b>fett</b>' ), 'erlaubtes HTML bleibt erhalten' );
	ok( str_contains( $content, 'Text' ), 'Text bleibt erhalten' );
} );

twp_test( 'Rückkanal: fortbildung.created mit XSS-Kurzbeschreibung -> wp_insert_post mit gefiltertem post_content', function () {
	twp_reset();
	update_option( 'flzibf_sync_gekoppelt', 1 );
	update_option( 'flzibf_sync_nc_url', 'https://nextcloud-dev.ddev.site' );
	update_option( 'flzibf_sync_secret', TERM_UI2_SECRET );
	$payload = array(
		'wp_post_id'      => -42,
		'title'           => 'Neue FB aus NC',
		'kurzbeschreibung' => '<p>ok</p><script>alert(2)</script>',
		'kapazitaet'      => 6,
		'termine'         => array( array( 'datum' => '2027-05-01', 'beginn' => '09:00', 'ende' => '11:00' ) ),
		'updated_at'      => gmdate( 'c', time() + 10 ),
	);
	$body = term_ui2_body( 'fortbildung.created', $payload, 'evt-term-ui-2' );
	$res  = Flzibf_Sync_Rest::handle_event( term_ui2_headers( $body ), $body );
	eq( 200, $res['status'], 'fortbildung.created -> 200' );
	$new_id = (int) ( $res['body']['wp_post_id'] ?? 0 );
	ok( $new_id > 0, 'Antwort enthält echte WP-Post-ID' );
	$post = get_post( $new_id );
	$content = (string) ( $post->post_content ?? '' );
	ok( ! str_contains( $content, '<script' ), 'post_content des neuen Posts ist gefiltert' );
	ok( str_contains( $content, '<p>ok</p>' ), 'erlaubtes HTML bleibt erhalten' );
} );

echo "termine-ui-smoke: OK\n";
