<?php
/**
 * Smoke-Tests für die strukturierte Terminblock-Eingabe (Admin-Meta-Box):
 * wiederholbare Zeilen (Datum/ Beginn/ Ende), serverseitige Validierung und
 * Sanitization, Undo (vorheriger Stand), Accessibility (deutsche Labels mit
 * Umlauts, Tastaturbedienung, sichtbarer Fokus) und bedingtes Enqueue des
 * Admin-JS. Kanonisches Speicherformat bleibt die Meta `_flz_ibf_termine`.
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

foreach ( array( 'class-flz-ibf-logic.php', 'class-flz-ibf-store.php', 'class-flz-ibf-capabilities.php', 'class-flz-ibf-sync-signing.php', 'class-flz-ibf-termine.php', 'class-flz-ibf-sync-client.php', 'class-flz-ibf-sync.php', 'class-flz-ibf-sync-rest.php' ) as $f ) {
	require dirname( __DIR__ ) . '/includes/' . $f;
}

use function twp_assert as ok;
use function twp_assert_eq as eq;

function termine_ui_fortbildung(): int {
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Termin-UI-Fortbildung' ) );
	Flz_Ibf_Store::save_fortbildung(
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
	$_POST['_wpnonce_termine']        = wp_create_nonce( 'flz_ibf_termine_meta' );
	$_POST['flz_ibf_termine_rows']    = $rows;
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
	Flz_Ibf_Sync::save_termine_meta_box( $id );
	$termine = Flz_Ibf_Termine::get( $id );
	eq( 2, count( $termine ), 'nur zwei gültige Blöcke gespeichert' );
	eq( '2027-02-10', $termine[0]['datum'], 'Sortierung nach Datum' );
	eq( '09:00', $termine[0]['beginn'], 'Beginn normalisiert' );
	eq( '16:30', $termine[0]['ende'], 'Ende des ersten Blocks' );
	eq( '12:30', $termine[1]['ende'], 'Ende des zweiten Blocks' );
	// Kanonisches Speicherformat bleibt sanitiziertes JSON in _flz_ibf_termine.
	$raw = (string) get_post_meta( $id, '_flz_ibf_termine', true );
	ok( '' !== $raw && is_array( json_decode( $raw, true ) ), '_flz_ibf_termine enthält JSON-Array' );
	unset( $_POST['_wpnonce_termine'], $_POST['flz_ibf_termine_rows'] );
} );

/* ---------- 2. Sicherheit: Nonce + Capability ---------- */
twp_test( 'Terminblock-Zeilen: ohne Nonce bzw. ohne Capability kein Speichern', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	$baseline = count( Flz_Ibf_Termine::get( $id ) ); // Legacy-Migration: 1 Block.
	// Ohne Nonce.
	$_POST['flz_ibf_termine_rows'] = array( array( 'datum' => '2027-03-01', 'beginn' => '08:00', 'ende' => '10:00' ) );
	Flz_Ibf_Sync::save_termine_meta_box( $id );
	eq( $baseline, count( Flz_Ibf_Termine::get( $id ) ), 'ohne Nonce wird nichts gespeichert' );
	// Mit Nonce, aber ohne Capability.
	$GLOBALS['twp']['caps']['administrator'] = array();
	termine_ui_rows_post( array( array( 'datum' => '2027-03-01', 'beginn' => '08:00', 'ende' => '10:00' ) ) );
	Flz_Ibf_Sync::save_termine_meta_box( $id );
	eq( $baseline, count( Flz_Ibf_Termine::get( $id ) ), 'ohne ibf_verwaltung wird nichts gespeichert' );
	unset( $_POST['_wpnonce_termine'], $_POST['flz_ibf_termine_rows'] );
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
	Flz_Ibf_Sync::save_termine_meta_box( $id );
	eq( 1, count( Flz_Ibf_Termine::get( $id ) ), 'Stand A gespeichert' );
	termine_ui_rows_post( $stand_b );
	Flz_Ibf_Sync::save_termine_meta_box( $id );
	eq( 2, count( Flz_Ibf_Termine::get( $id ) ), 'Stand B gespeichert' );
	// Undo über admin-post-Action mit Nonce.
	$_GET['post_id']              = (string) $id;
	$_REQUEST['_wpnonce']         = wp_create_nonce( 'flz_ibf_termine_undo' );
	Flz_Ibf_Sync::handle_termine_undo();
	eq( 1, count( Flz_Ibf_Termine::get( $id ) ), 'Undo stellt Stand A wieder her' );
	eq( '2027-02-10', Flz_Ibf_Termine::get( $id )[0]['datum'], 'Undo: Datum aus Stand A' );
	// Erneutes Undo ohne gespeicherten Vorzustand bleibt wirkungslos.
	Flz_Ibf_Sync::handle_termine_undo();
	eq( 1, count( Flz_Ibf_Termine::get( $id ) ), 'zweites Undo ohne Vorzustand ist No-Op' );
	// Undo ohne Nonce darf nichts ändern (check_admin_referer wirft WpDieException).
	termine_ui_rows_post( $stand_b );
	Flz_Ibf_Sync::save_termine_meta_box( $id );
	unset( $_REQUEST['_wpnonce'] );
	$thrown = false;
	try {
		Flz_Ibf_Sync::handle_termine_undo();
	} catch ( WpDieException $e ) {
		$thrown = true;
	}
	ok( $thrown, 'Undo ohne gültige Nonce wird abgebrochen (wp_die)' );
	eq( 2, count( Flz_Ibf_Termine::get( $id ) ), 'Undo ohne gültige Nonce ändert nichts' );
	unset( $_GET['post_id'], $_POST['_wpnonce_termine'], $_POST['flz_ibf_termine_rows'] );
} );

/* ---------- 4. Rendering: strukturierte, barrierearme Meta-Box ---------- */
twp_test( 'Meta-Box rendert strukturierte Zeilen: date/time-Inputs, Umlauts, Fokus-Stil, Template, Undo-Link', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	Flz_Ibf_Termine::save(
		$id,
		array(
			array( 'datum' => '2027-02-10', 'beginn' => '09:00', 'ende' => '16:30' ),
			array( 'datum' => '2027-02-11', 'beginn' => '09:00', 'ende' => '12:30' ),
		)
	);
	// Vorzustand für Undo-Link simulieren.
	update_post_meta( $id, '_flz_ibf_termine_prev', wp_json_encode( array( array( 'datum' => '2027-01-05', 'beginn' => '08:00', 'ende' => '10:00' ) ) ) );
	ob_start();
	Flz_Ibf_Sync::render_termine_meta_box( $id );
	$html = (string) ob_get_clean();
	ok( false !== strpos( $html, 'type="date"' ), 'date-Input für Datum vorhanden' );
	ok( false !== strpos( $html, 'type="time"' ), 'time-Inputs für Beginn/Ende vorhanden' );
	ok( false !== strpos( $html, 'name="flz_ibf_termine_rows[0][datum]"' ), ' strukturierte Zeilennamen rows[i][datum]' );
	ok( false !== strpos( $html, 'name="flz_ibf_termine_rows[1][ende]"' ), ' zweite Zeile mit Index 1' );
	ok( false !== strpos( $html, 'value="2027-02-10"' ), ' gespeicherter Wert vorbefüllt' );
	ok( false !== strpos( $html, 'Terminblock hinzufügen' ), ' Hinzufügen-Button mit Umlaut' );
	ok( false !== strpos( $html, 'Entfernen' ), ' Entfernen-Button vorhanden' );
	ok( false !== strpos( $html, '<template' ), ' Template für neue Zeilen vorhanden' );
	ok( false !== strpos( $html, ':focus-visible' ), ' sichtbarer Tastatur-Fokus per CSS definiert' );
	ok( false !== strpos( $html, 'aria-label' ), ' aria-Labels für Screenreader vorhanden' );
	ok( false !== strpos( $html, 'name="_wpnonce_termine"' ), ' Nonce-Feld vorhanden' );
	ok( false !== strpos( $html, 'flz_ibf_termine_undo' ), ' Undo-Link nur bei vorhandenem Vorzustand' );
	ok( false !== strpos( $html, 'Terminblöcke als CSV exportieren' ), ' CSV-Export-Link bleibt erhalten' );
	ok( false === strpos( $html, '<textarea' ), ' keine Textarea mehr in der Terminblock-Meta-Box' );
	delete_post_meta( $id, '_flz_ibf_termine_prev' );
	ob_start();
	Flz_Ibf_Sync::render_termine_meta_box( $id );
	$html2 = (string) ob_get_clean();
	ok( false === strpos( $html2, 'flz_ibf_termine_undo' ), ' ohne Vorzustand kein Undo-Link' );
} );

/* ---------- 5. Admin-JS nur auf den richtigen Screens ---------- */
twp_test( 'Admin-Assets: termine-admin.js nur auf Fortbildungs-Bearbeitungsseiten enqueued', function () {
	twp_reset();
	$id = termine_ui_fortbildung();
	$_GET['post'] = (string) $id;
	Flz_Ibf_Sync::enqueue_termine_admin_assets( 'post.php' );
	ok( in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'Script auf post.php der Fortbildung enqueued' );
	$GLOBALS['twp']['enqueued'] = array();
	Flz_Ibf_Sync::enqueue_termine_admin_assets( 'edit.php' );
	ok( ! in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'kein Enqueue auf Listenansicht' );
	$GLOBALS['twp']['enqueued'] = array();
	$_GET['post'] = (string) wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Artikel' ) );
	Flz_Ibf_Sync::enqueue_termine_admin_assets( 'post.php' );
	ok( ! in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'kein Enqueue für andere Post-Types' );
	unset( $_GET['post'] );
	$GLOBALS['twp']['enqueued'] = array();
	Flz_Ibf_Sync::enqueue_termine_admin_assets( 'post-new.php' );
	ok( in_array( 'flz-ibf-termine-admin', $GLOBALS['twp']['enqueued'], true ), 'Enqueue auf post-new.php (neue Fortbildung)' );
} );
