<?php
/**
 * Smoke-Tests für Service-Flows: Anmeldung, Dubletten, Stichtag, Kapazität,
 * Statusübergänge, Nachrücker, Token-Abmeldung, CSV und Sicherheitsgrenzen.
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

foreach ( array( 'class-flz-ibf-logic.php', 'class-flz-ibf-store.php', 'class-flz-ibf-mailer.php', 'class-flz-ibf-service.php', 'class-flz-ibf-csv.php' ) as $f ) {
	require dirname( __DIR__ ) . '/includes/' . $f;
}

use function twp_assert as ok;

$missing = array();
foreach ( array( 'Flz_Ibf_Store', 'Flz_Ibf_Service', 'Flz_Ibf_Mailer', 'Flz_Ibf_Csv' ) as $c ) {
	if ( ! class_exists( $c ) ) { $missing[] = $c; }
}
if ( $missing ) {
	fwrite( STDERR, 'RED: fehlende Klassen: ' . implode( ', ', $missing ) . "\n" );
	exit( 1 );
}

function make_fortbildung( array $overrides = array() ): int {
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Test-Fortbildung' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array_merge( array(
		'datum'           => '2027-01-15',
		'uhrzeit'         => '14:00',
		'ort'             => 'Raum 101',
		'zielgruppe'      => 'Lehrkräfte',
		'anmeldeschluss'  => '2026-12-20',
		'kapazitaet'      => 2,
		'sichtbar'        => true,
		'felder'          => array(
			array( 'label' => 'Organisationseinheit', 'type' => 'select', 'options' => "Leitung\nSekretariat", 'pflicht' => true ),
		),
	), $overrides ) );
	return $id;
}

/* --- Anmeldung happy path + Eingangsbestätigung --- */
twp_test( 'Anmeldung legt Datensatz an und sendet Eingangsbestätigung', function () {
	twp_reset();
	$fb = make_fortbildung();
	$r  = Flz_Ibf_Service::submit( array(
		'fortbildung_id' => $fb,
		'name'           => 'Anna Beispiel',
		'email'          => 'Anna@Schule.de',
		'felder'         => array( 'organisationseinheit' => 'Leitung' ),
	) );
	ok( $r['ok'], 'submit ok: ' . json_encode( $r ) );
	ok( 'ok' === $r['code'], 'code ok' );
	$an = Flz_Ibf_Store::get_anmeldungen( $fb );
	ok( 1 === count( $an ), 'genau eine Anmeldung' );
	ok( Flz_Ibf_Logic::STATUS_ANGEMELDET === $an[0]['status'], 'Status angemeldet' );
	ok( 'anna@schule.de' === $an[0]['email'], 'E-Mail normalisiert' );
	ok( 'Leitung' === $an[0]['felder']['organisationseinheit'], 'Zusatzfeld gespeichert' );
	ok( '' !== $an[0]['token'], 'Token vergeben' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ), 'eine Mail raus' );
	$mail = $GLOBALS['twp']['mails'][0];
	ok( 'anna@schule.de' === $mail['to'], 'Mail an Anmeldende' );
	ok( false !== mb_strpos( $mail['message'], 'Anmeldeschluss' ), 'Hinweis: Zusage erst nach Anmeldeschluss' );
	ok( false !== mb_strpos( $mail['message'], $an[0]['token'] ), 'Abmeldelink mit Token in der Mail' );
} );

/* --- Dublette --- */
twp_test( 'Doppelte Anmeldung gleicher E-Mail pro Fortbildung wird abgelehnt', function () {
	twp_reset();
	$fb = make_fortbildung();
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@schule.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$r = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A2', 'email' => 'A@Schule.DE', 'felder' => array( 'organisationseinheit' => 'Sekretariat' ) ) );
	ok( ! $r['ok'] && 'duplicate' === $r['code'], 'Dublette abgelehnt (case-insensitive)' );
	ok( 1 === count( Flz_Ibf_Store::get_anmeldungen( $fb ) ), 'kein zweiter Datensatz' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ), 'keine zweite Mail' );
	// gleiche E-Mail an anderer Fortbildung ist erlaubt
	$fb2 = make_fortbildung();
	$r2  = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb2, 'name' => 'A', 'email' => 'a@schule.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	ok( $r2['ok'], 'andere Fortbildung darf gleiche E-Mail haben' );
} );

/* --- Abgemeldet erlaubt erneute Anmeldung --- */
twp_test( 'Nach Abmeldung ist dieselbe E-Mail erneut anmeldbar', function () {
	twp_reset();
	$fb = make_fortbildung();
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@schule.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$id = Flz_Ibf_Store::get_anmeldungen( $fb )[0]['id'];
	Flz_Ibf_Service::set_status( $id, Flz_Ibf_Logic::STATUS_ABGEMELDET );
	$r = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@schule.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	ok( $r['ok'], 'Re-Anmeldung nach Abmeldung erlaubt' );
} );

/* --- Stichtag serverseitig --- */
twp_test( 'Nach Anmeldeschluss wird serverseitig abgelehnt (kein Platzlimit davor)', function () {
	twp_reset();
	$GLOBALS['twp']['today'] = '2026-12-21'; // nach Schluss 2026-12-20
	$fb = make_fortbildung();
	$r  = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@schule.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	ok( ! $r['ok'] && 'closed' === $r['code'], 'nach Schluss abgelehnt' );
	ok( 0 === count( Flz_Ibf_Store::get_anmeldungen( $fb ) ), 'kein Datensatz nach Schluss' );
	$GLOBALS['twp']['today'] = '2026-12-10';
	// Kapazität 2, aber 3 Anmeldungen werden angenommen (kein Platzlimit)
	$fb2 = make_fortbildung();
	foreach ( array( 'a@x.de', 'b@x.de', 'c@x.de' ) as $mail ) {
		$rr = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb2, 'name' => 'N', 'email' => $mail, 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
		ok( $rr['ok'], "Anmeldung $mail trotz voller Kapazität ok" );
	}
	ok( 3 === count( Flz_Ibf_Store::get_anmeldungen( $fb2 ) ), 'alle 3 Anmeldungen liegen vor' );
} );

/* --- Pflichtfelder / Validierung --- */
twp_test( 'Pflichtfelder Name/E-Mail und Zusatzfeld werden serverseitig geprüft', function () {
	twp_reset();
	$fb = make_fortbildung();
	ok( ! Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => '', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) )['ok'], 'Name leer abgelehnt' );
	ok( ! Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'kaputt', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) )['ok'], 'E-Mail ungültig abgelehnt' );
	$r = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Geheim' ) ) );
	ok( ! $r['ok'] && 'invalid' === $r['code'], 'Select-Wert außerhalb der Optionen abgelehnt' );
	ok( 0 === count( $GLOBALS['twp']['mails'] ), 'bei Fehlern keine Mail' );
} );

/* --- Auswahlmodus: Kapazität bei Bestätigung --- */
twp_test( 'Bestätigen bis Kapazität, dann Ablehnung; Warteliste per Status', function () {
	twp_reset();
	$fb = make_fortbildung(); // Kapazität 2
	$ids = array();
	foreach ( array( 'a@x.de', 'b@x.de', 'c@x.de' ) as $mail ) {
		Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'N', 'email' => $mail, 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	}
	foreach ( Flz_Ibf_Store::get_anmeldungen( $fb ) as $an ) { $ids[ $an['email'] ] = $an['id']; }
	$r1 = Flz_Ibf_Service::set_status( $ids['a@x.de'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	ok( $r1['ok'], 'erste Bestätigung ok' );
	$r2 = Flz_Ibf_Service::set_status( $ids['b@x.de'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	ok( $r2['ok'], 'zweite Bestätigung ok (Kapazität 2)' );
	$r3 = Flz_Ibf_Service::set_status( $ids['c@x.de'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	ok( ! $r3['ok'] && 'kapazitaet_erreicht' === $r3['code'], 'dritte Bestätigung abgelehnt: Kapazität erreicht' );
	ok( Flz_Ibf_Logic::STATUS_ANGEMELDET === Flz_Ibf_Store::get_anmeldung( $ids['c@x.de'] )['status'], 'Status bleibt angemeldet' );
	$rw = Flz_Ibf_Service::set_status( $ids['c@x.de'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	ok( $rw['ok'], 'auf Warteliste setzbar' );
	// Zusage-Mails nur für bestätigte
	$zusagen = array_filter( $GLOBALS['twp']['mails'], static function ( $m ) { return false !== mb_strpos( $m['subject'], 'Zusage' ); } );
	ok( 2 === count( $zusagen ), 'genau zwei Zusage-Mails' );
} );

/* --- Nachrücker bei Abmeldung einer bestätigten Person --- */
twp_test( 'Abmeldung einer bestätigten Person schlägt älteste Warteliste vor + Info-Mail', function () {
	twp_reset();
	$fb = make_fortbildung(); // Kapazität 1
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'C', 'email' => 'c@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$an = Flz_Ibf_Store::get_anmeldungen( $fb );
	$ids = array();
	foreach ( $an as $a ) { $ids[ $a['email'] ] = $a['id']; }
	Flz_Ibf_Service::set_status( $ids['a@x.de'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	Flz_Ibf_Service::set_status( $ids['b@x.de'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	Flz_Ibf_Service::set_status( $ids['c@x.de'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	$GLOBALS['twp']['mails'] = array();
	$r = Flz_Ibf_Service::set_status( $ids['a@x.de'], Flz_Ibf_Logic::STATUS_ABGEMELDET );
	ok( $r['ok'], 'Abmeldung ok' );
	ok( 'nachruecker_vorgeschlagen' === $r['code'], 'Nachrücker vorgeschlagen' );
	// älteste Warteliste ist b@x.de (zuerst angelegt)
	$nach = Flz_Ibf_Store::get_anmeldung( $ids['b@x.de'] );
	ok( '' !== (string) $nach['nachrueck'], 'Nachrücker-Flag gesetzt' );
	ok( Flz_Ibf_Logic::STATUS_WARTELISTE === $nach['status'], 'Status bleibt warteliste (keine Auto-Bestätigung)' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ), 'genau eine Info-Mail' );
	ok( 'b@x.de' === $GLOBALS['twp']['mails'][0]['to'], 'Info-Mail an Nachrücker' );
	ok( false !== mb_strpos( $GLOBALS['twp']['mails'][0]['message'], 'Platz' ), 'Mail informiert über freien Platz' );
	// Verwaltung bestätigt Nachrücker manuell → Zusage
	$GLOBALS['twp']['mails'] = array();
	$rb = Flz_Ibf_Service::set_status( $ids['b@x.de'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	ok( $rb['ok'], 'Nachrücker manuell bestätigbar (Platz frei)' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ) && false !== mb_strpos( $GLOBALS['twp']['mails'][0]['subject'], 'Zusage' ), 'Zusage-Mail nach manueller Bestätigung' );
} );

/* --- Token-Abmeldung (Self-Service) --- */
twp_test( 'Token-Abmeldung setzt Status abgemeldet; ungültiger Token ändert nichts', function () {
	twp_reset();
	$fb = make_fortbildung();
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$an = Flz_Ibf_Store::get_anmeldungen( $fb )[0];
	$r = Flz_Ibf_Service::abmelden_by_token( 'falsch' . $an['token'] );
	ok( ! $r['ok'] && 'not_found' === $r['code'], 'manipulierter Token abgelehnt' );
	ok( Flz_Ibf_Logic::STATUS_ANGEMELDET === Flz_Ibf_Store::get_anmeldung( $an['id'] )['status'], 'Status unverändert' );
	$r2 = Flz_Ibf_Service::abmelden_by_token( $an['token'] );
	ok( $r2['ok'], 'gültiger Token ok' );
	ok( Flz_Ibf_Logic::STATUS_ABGEMELDET === Flz_Ibf_Store::get_anmeldung( $an['id'] )['status'], 'Status abgemeldet' );
	$r3 = Flz_Ibf_Service::abmelden_by_token( $an['token'] );
	ok( ! $r3['ok'] && 'already' === $r3['code'], 'erneute Abmeldung abgelehnt' );
} );

/* --- CSV-Export --- */
twp_test( 'CSV-Export enthält alle Anmeldungen und Zusatzfelder', function () {
	twp_reset();
	$fb = make_fortbildung();
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'Müller; Anna', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array( 'organisationseinheit' => 'Sekretariat' ) ) );
	$csv = Flz_Ibf_Service::csv_export( $fb );
	ok( 0 === strpos( $csv, "\xEF\xBB\xBF" ), 'UTF-8-BOM für Excel' );
	ok( false !== strpos( $csv, 'Organisationseinheit' ), 'Spalte für Zusatzfeld vorhanden' );
	ok( false !== strpos( $csv, '"Müller; Anna"' ), 'Name mit Semikolon gequotet' );
	ok( 3 === substr_count( $csv, "\n" ), 'Header + 2 Datenzeilen' );
	ok( false !== strpos( $csv, 'angemeldet' ), 'Status-Spalte befüllt' );
	// Token darf nicht im Export landen
	$an = Flz_Ibf_Store::get_anmeldungen( $fb )[0];
	ok( false === strpos( $csv, $an['token'] ), 'Abmeldetoken ist nicht im CSV' );
} );

/* --- Abfragen: Filter/Sortierung --- */
twp_test( 'Anmeldungsliste filtert nach Status und Zusatzfeld, sortiert nach Priorität', function () {
	twp_reset();
	$fb = make_fortbildung();
	foreach ( array( 'a@x.de' => 'Leitung', 'b@x.de' => 'Sekretariat', 'c@x.de' => 'Leitung' ) as $mail => $oe ) {
		Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'N', 'email' => $mail, 'felder' => array( 'organisationseinheit' => $oe ) ) );
	}
	$an = Flz_Ibf_Store::get_anmeldungen( $fb );
	$ids = array();
	foreach ( $an as $a ) { $ids[ $a['email'] ] = $a['id']; }
	Flz_Ibf_Store::update_anmeldung_meta( $ids['b@x.de'], Flz_Ibf_Store::META_PRIORITY, 7 );
	Flz_Ibf_Service::set_status( $ids['c@x.de'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	$res = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'status' => 'warteliste' ) );
	ok( 1 === $res['total'] && 'c@x.de' === $res['items'][0]['email'], 'Filter nach Status' );
	$res2 = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'feld' => array( 'organisationseinheit' => 'Leitung' ) ) );
	ok( 2 === $res2['total'], 'Filter nach Zusatzfeld' );
	$wl = Flz_Ibf_Store::get_warteliste( $fb );
	ok( 1 === count( $wl ), 'Warteliste enthält c@x.de' );
	$counts = Flz_Ibf_Store::counts( $fb );
	ok( 2 === $counts['angemeldet'] && 1 === $counts['warteliste'], 'Counts pro Status' );
} );

/* --- Regression: Anmeldungen ohne einzelne Meta-Zeilen dürfen nicht verschwinden --- */
twp_test( 'Anmeldung ohne Notiz-Meta (Altbestand) bleibt in Liste, Filter und Sortierung sichtbar', function () {
	twp_reset();
	$fb = make_fortbildung();
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'Alt', 'email' => 'alt@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'Neu', 'email' => 'neu@x.de', 'felder' => array( 'organisationseinheit' => 'Sekretariat' ) ) );
	$alt = null;
	foreach ( Flz_Ibf_Store::get_anmeldungen( $fb ) as $a ) {
		if ( 'alt@x.de' === $a['email'] ) { $alt = $a; }
	}
	// Altbestand aus der Zeit vor dem Notiz-Feature: Meta-Zeile fehlt komplett.
	delete_post_meta( $alt['id'], Flz_Ibf_Store::META_NOTIZ );
	Flz_Ibf_Service::set_status( $alt['id'], Flz_Ibf_Logic::STATUS_WARTELISTE );

	$res = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'status' => 'warteliste' ) );
	ok( 1 === $res['total'] && 'alt@x.de' === $res['items'][0]['email'], 'Warteliste zeigt Anmeldung ohne Notiz-Meta' );
	$all = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'per_page' => -1 ) );
	ok( 2 === $all['total'], 'Alle-Ansicht enthält beide Anmeldungen trotz fehlender Meta-Zeile' );
	$counts = Flz_Ibf_Store::counts( $fb );
	ok( $counts['warteliste'] === $res['total'] && $counts['angemeldet'] + $counts['warteliste'] === $all['total'], 'Counts und Listen konsistent' );
	$sorted = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'orderby' => 'notiz', 'order' => 'ASC', 'per_page' => -1 ) );
	ok( 2 === $sorted['total'], 'Sortierung nach Notiz schließt fehlende Meta nicht aus' );
	$sorted2 = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'orderby_feld' => 'organisationseinheit', 'per_page' => -1 ) );
	ok( 2 === $sorted2['total'], 'Sortierung nach Zusatzfeld schließt fehlende Meta nicht aus' );
	$wl = Flz_Ibf_Store::get_warteliste( $fb );
	ok( 1 === count( $wl ) && 'alt@x.de' === $wl[0]['email'], 'Warteliste (Nachrücker-Reihenfolge) enthält Alt-Anmeldung' );
} );

/* --- Konfigurierbare Mail-Templates --- */
twp_test( 'Mail-Templates: Default-Texte greifen, Optionen mit Platzhaltern überschreiben', function () {
	twp_reset();
	$fb = make_fortbildung();
	$r = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'Anna', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$mail = $GLOBALS['twp']['mails'][0];
	ok( false !== mb_strpos( $mail['subject'], 'Eingangsbestätigung' ), 'Default-Betreff Eingangsbestätigung' );
	ok( false !== mb_strpos( $mail['message'], 'Anmeldeschluss' ), 'Default-Text enthält Anmeldeschluss-Hinweis' );
	ok( false !== mb_strpos( $mail['message'], 'Anna' ), 'Default-Text personalisiert' );
	// Überschreiben per Option mit Platzhaltern
	update_option( 'flz_ibf_mail_zusage_subject', 'Zusage für {fortbildung} am {datum}!' );
	update_option( 'flz_ibf_mail_zusage_body', "Hallo {name},\nOrt: {ort}\nAbmelden: {abmelde_link}\n" );
	$GLOBALS['twp']['mails'] = array();
	$res = Flz_Ibf_Service::set_status( $r['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	ok( $res['ok'], 'Bestätigung ok' );
	$mail = $GLOBALS['twp']['mails'][0];
	ok( 'Zusage für Test-Fortbildung am 15.01.2027!' === $mail['subject'], 'Betreff-Template mit Platzhaltern (auch {datum} als tt.mm.jjjj) ersetzt' );
	ok( false !== mb_strpos( $mail['message'], 'Hallo Anna,' ), 'Text-Template: Name ersetzt' );
	ok( false !== mb_strpos( $mail['message'], 'Ort: Raum 101' ), 'Text-Template: Ort ersetzt' );
	$an = Flz_Ibf_Store::get_anmeldung( $r['id'] );
	ok( false !== mb_strpos( $mail['message'], 'flz_ibf_abmeldung=' . $an['token'] ), 'Abmelde-Link mit Token im Text-Template' );
} );

/* --- Fixierung der Teilnehmerliste --- */
twp_test( 'fixiere_liste: setzt Fixiert-Meta und mailt nur bestätigte Teilnehmer', function () {
	twp_reset();
	$fb = make_fortbildung();
	$a = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$b = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::set_status( $a['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	Flz_Ibf_Service::set_status( $b['id'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	$GLOBALS['twp']['mails'] = array();
	$res = Flz_Ibf_Service::fixiere_liste( $fb );
	ok( $res['ok'] && 'liste_fixiert' === $res['code'] && 1 === $res['sent'], 'Fixierung meldet einen Mailversand' );
	$fb_after = Flz_Ibf_Store::get_fortbildung( $fb );
	ok( '' !== $fb_after['fixiert'], 'Fixiert-Zeitstempel gesetzt' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ), 'nur eine Mail (nur bestätigte Person)' );
	ok( 'a@x.de' === $GLOBALS['twp']['mails'][0]['to'], 'Mail an bestätigte Person' );
	ok( false !== mb_strpos( $GLOBALS['twp']['mails'][0]['subject'], 'fixiert' ), 'Betreff kennzeichnet Fixierung' );
	ok( false !== mb_strpos( $GLOBALS['twp']['mails'][0]['message'], 'flz_ibf_abmeldung=' ), 'Fixierungs-Mail enthält Abmelde-Button/Link' );
	ok( ! Flz_Ibf_Service::fixiere_liste( 999999 )['ok'], 'unbekannte Fortbildung abgelehnt' );
} );

/* --- Erinnerungs-Mail per Cron --- */
twp_test( 'erinnerung_cron: sendet n Tage vor Event einmalig an bestätigte, nie doppelt/vergangen', function () {
	twp_reset();
	$GLOBALS['twp']['today'] = '2026-12-10';
	update_option( 'flz_ibf_erinnerung_tage', 2 );
	$fb = make_fortbildung( array( 'datum' => '2026-12-11', 'anmeldeschluss' => '2026-12-20' ) );
	$a = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$b = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::set_status( $a['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	Flz_Ibf_Service::set_status( $b['id'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	$GLOBALS['twp']['mails'] = array();
	$res = Flz_Ibf_Service::erinnerung_cron();
	ok( $res['ok'] && 1 === $res['sent'] && 1 === $res['fortbildungen'], 'Cron sendet einmalig an bestätigte Person' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ) && 'a@x.de' === $GLOBALS['twp']['mails'][0]['to'], 'Erinnerung nur an bestätigte' );
	ok( false !== mb_strpos( $GLOBALS['twp']['mails'][0]['message'], 'flz_ibf_abmeldung=' ), 'Erinnerung enthält Abmelde-Button/Link' );
	$fb_after = Flz_Ibf_Store::get_fortbildung( $fb );
	ok( '2026-12-10' === $fb_after['erinnerung_gesendet'], 'Versand vermerkt' );
	$GLOBALS['twp']['mails'] = array();
	$res2 = Flz_Ibf_Service::erinnerung_cron();
	ok( 0 === $res2['sent'] && 0 === count( $GLOBALS['twp']['mails'] ), 'kein Doppelversand' );
	// Veranstaltungsdatum in der Vergangenheit → nie senden
	$fb2 = make_fortbildung( array( 'datum' => '2026-12-01' ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb2, 'name' => 'C', 'email' => 'c@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$GLOBALS['twp']['mails'] = array();
	$res3 = Flz_Ibf_Service::erinnerung_cron();
	ok( 0 === $res3['fortbildungen'] && 0 === count( $GLOBALS['twp']['mails'] ), 'vergangenes Event ohne Mail' );
	// n=0 deaktiviert
	update_option( 'flz_ibf_erinnerung_tage', 0 );
	$fb3 = make_fortbildung( array( 'datum' => '2026-12-10' ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb3, 'name' => 'D', 'email' => 'd@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$GLOBALS['twp']['mails'] = array();
	$res4 = Flz_Ibf_Service::erinnerung_cron();
	ok( 0 === $res4['sent'] && 0 === count( $GLOBALS['twp']['mails'] ), 'n=0 deaktiviert die Erinnerung' );
} );

/* --- Als krank entfernen (mit Hinweis) + Nachrücker --- */
twp_test( 'set_krank: Status krank, Notiz-Hinweis, Nachrücker-Vorschlag, erneute Anmeldung erlaubt', function () {
	twp_reset();
	$fb = make_fortbildung( array( 'kapazitaet' => 1 ) );
	$a = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	$b = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::set_status( $a['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	Flz_Ibf_Service::set_status( $b['id'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	$GLOBALS['twp']['mails'] = array();
	$res = Flz_Ibf_Service::set_krank( $a['id'], 'Grippe' );
	ok( $res['ok'] && 'nachruecker_vorgeschlagen' === $res['code'], 'krank-Entfernung schlägt Nachrücker vor' );
	$an = Flz_Ibf_Store::get_anmeldung( $a['id'] );
	ok( 'krank' === $an['status'], 'Status krank gesetzt' );
	ok( false !== mb_strpos( $an['notiz'], 'krank' ) && false !== mb_strpos( $an['notiz'], 'Grippe' ), 'Hinweis in Notiz-Tags' );
	$b_after = Flz_Ibf_Store::get_anmeldung( $b['id'] );
	ok( '' !== $b_after['nachrueck'], 'älteste Warteliste als Nachrücker markiert' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ) && 'b@x.de' === $GLOBALS['twp']['mails'][0]['to'], 'Info-Mail an Nachrücker' );
	$counts = Flz_Ibf_Store::counts( $fb );
	ok( 1 === $counts['krank'] && 1 === $counts['warteliste'] && 0 === $counts['bestaetigt'], 'Counts enthalten krank' );
	ok( null === Flz_Ibf_Store::find_active_email( $fb, 'a@x.de' ), 'krank zählt nicht als aktiv (erneute Anmeldung erlaubt)' );
	$again = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	ok( $again['ok'], 'erneute Anmeldung nach krank möglich' );
	// krank aus warteliste löst keinen Nachrücker aus
	Flz_Ibf_Service::set_krank( $b['id'], '' );
	$GLOBALS['twp']['mails'] = array();
	$res2 = Flz_Ibf_Service::set_krank( $b['id'], '' );
	ok( ! $res2['ok'] && 'already' === $res2['code'], 'erneutes krank abgelehnt' );
	ok( 0 === count( $GLOBALS['twp']['mails'] ), 'kein Nachrücker bei krank aus warteliste' );
} );

/* --- Aufbewahrungsfrist: automatischer Löschlauf (DSGVO) --- */
twp_test( 'loeschlauf: löscht Anmeldungen abgelaufener Fortbildungen vollständig, idempotent, Fehler pro Anmeldung', function () {
	twp_reset();
	$GLOBALS['twp']['today'] = '2026-12-10';
	update_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE, 12 );

	// Alte Fortbildung (Datum vor 12 Monaten) mit 2 Anmeldungen (alle Status)
	$fb_alt = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Alt-FB' ) );
	Flz_Ibf_Store::save_fortbildung( $fb_alt, array( 'datum' => '2025-01-10', 'anmeldeschluss' => '', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	$a1 = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb_alt, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array() ) );
	$a2 = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb_alt, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array() ) );
	Flz_Ibf_Service::set_status( $a2['id'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	// Neue Fortbildung innerhalb der Frist mit 1 Anmeldung
	$fb_neu = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Neu-FB' ) );
	Flz_Ibf_Store::save_fortbildung( $fb_neu, array( 'datum' => '2026-06-01', 'anmeldeschluss' => '2027-01-01', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	$a3 = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb_neu, 'name' => 'C', 'email' => 'c@x.de', 'felder' => array() ) );

	// (a) Löschung nach abgelaufener Frist
	$res = Flz_Ibf_Service::loeschlauf();
	ok( $res['ok'] && 2 === $res['deleted'] && 0 === $res['errors'], '2 alte Anmeldungen gelöscht, keine Fehler' );
	ok( null === Flz_Ibf_Store::get_anmeldung( $a1['id'] ) && null === Flz_Ibf_Store::get_anmeldung( $a2['id'] ), 'alte Anmeldungen vollständig entfernt (inkl. Meta)' );
	ok( null !== Flz_Ibf_Store::get_anmeldung( $a3['id'] ), '(b) Anmeldung innerhalb der Frist bleibt' );
	// (d) Fortbildungen bleiben erhalten
	ok( null !== get_post( $fb_alt ) && 'ibf_fortbildung' === get_post_type( $fb_alt ), 'alte Fortbildung bleibt unberührt' );
	ok( null !== get_post( $fb_neu ), 'neue Fortbildung bleibt' );
	// Lauf dokumentiert (nur Anzahl/Zeit, keine Personendaten)
	$log = get_option( Flz_Ibf_Service::OPTION_LOESCHLAUF );
	ok( is_array( $log ) && 2 === $log['deleted'] && '' !== $log['ts'] && ! isset( $log['email'] ), 'Löschlauf-Protokoll ohne Personendaten' );
	// (e) erneuter Lauf löscht nichts erneut (idempotent)
	$res2 = Flz_Ibf_Service::loeschlauf();
	ok( 0 === $res2['deleted'] && 0 === $res2['errors'], 'erneuter Lauf: nichts mehr zu löschen' );

	// (c) deaktivierte Frist löscht nichts
	$fb_alt2 = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Alt-FB-2' ) );
	Flz_Ibf_Store::save_fortbildung( $fb_alt2, array( 'datum' => '2020-01-01', 'anmeldeschluss' => '', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	$a4 = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb_alt2, 'name' => 'D', 'email' => 'd@x.de', 'felder' => array() ) );
	update_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE, 0 );
	$res3 = Flz_Ibf_Service::loeschlauf();
	ok( 0 === $res3['deleted'] && null !== Flz_Ibf_Store::get_anmeldung( $a4['id'] ), 'Frist 0 = deaktiviert: nichts gelöscht' );
	update_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE, 12 );

	// Fehlerpfad: Löschen einer abgelaufenen Anmeldung schlägt fehl, Lauf bricht nicht ab
	$GLOBALS['twp']['fail_delete_ids'] = array( $a4['id'] );
	$res4 = Flz_Ibf_Service::loeschlauf();
	ok( 0 === $res4['deleted'] && 1 === $res4['errors'], 'Fehler pro Anmeldung: Lauf läuft weiter, zählt Fehler' );
	ok( null !== Flz_Ibf_Store::get_anmeldung( $a4['id'] ), 'fehlgeschlagener Datensatz bleibt erhalten' );
	$log2 = get_option( Flz_Ibf_Service::OPTION_LOESCHLAUF );
	ok( 1 === $log2['errors'], 'Fehler wird im Protokoll gezählt' );
	$GLOBALS['twp']['fail_delete_ids'] = array();
	$res5 = Flz_Ibf_Service::loeschlauf();
	ok( 1 === $res5['deleted'] && null === Flz_Ibf_Store::get_anmeldung( $a4['id'] ), 'nach Fehlerbehebung: Datensatz wird gelöscht' );
} );

twp_test( 'daily_maintenance: gemeinsamer Cron-Lauf (Erinnerung + Löschlauf)', function () {
	twp_reset();
	$GLOBALS['twp']['today'] = '2026-12-10';
	update_option( Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE, 3 );
	update_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE, 12 );
	$fb = make_fortbildung( array( 'datum' => '2026-12-11' ) ); // morgen -> Erinnerung fällig
	$a = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'organisationseinheit' => 'Leitung' ) ) );
	Flz_Ibf_Service::set_status( $a['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	$fb_alt = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Alt' ) );
	Flz_Ibf_Store::save_fortbildung( $fb_alt, array( 'datum' => '2025-01-01', 'anmeldeschluss' => '', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	$a2 = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb_alt, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array() ) );
	$GLOBALS['twp']['mails'] = array();
	$res = Flz_Ibf_Service::daily_maintenance();
	ok( $res['ok'] && 1 === $res['erinnerung']['sent'] && 1 === $res['loeschlauf']['deleted'], 'ein Lauf: Erinnerung gesendet + alte Anmeldung gelöscht' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ), 'genau eine Erinnerungs-Mail' );
} );

echo "service-smoke: OK\n";
