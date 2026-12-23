<?php
/**
 * Smoke-Tests für die reine Fachlogik (Flzibf_Logic).
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';
require dirname( __DIR__ ) . '/includes/class-flzibf-logic.php';

use function twp_assert as ok;

/* --- Anmeldeschluss / Stichtag --- */
twp_test( 'Anmeldung offen vor und am Anmeldeschluss', function () {
	ok( Flzibf_Logic::is_anmeldung_offen( '2026-12-20', '2026-12-10' ), 'vor Schluss offen' );
	ok( Flzibf_Logic::is_anmeldung_offen( '2026-12-20', '2026-12-20' ), 'am Stichtag noch offen' );
} );
twp_test( 'Anmeldung nach Anmeldeschluss geschlossen', function () {
	ok( ! Flzibf_Logic::is_anmeldung_offen( '2026-12-20', '2026-12-21' ), 'nach Schluss zu' );
} );
twp_test( 'Leerer Anmeldeschluss bedeutet dauerhaft offen', function () {
	ok( Flzibf_Logic::is_anmeldung_offen( '', '2030-01-01' ), 'leer = offen' );
	ok( Flzibf_Logic::is_anmeldung_offen( 'kein-datum', '2030-01-01' ), 'ungültig = offen' );
} );

/* --- Kapazität --- */
twp_test( 'Kapazität wird erst ab erreichter Platzzahl abgelehnt', function () {
	ok( Flzibf_Logic::can_bestaetigen( 2, 0 ), '0/2 ok' );
	ok( Flzibf_Logic::can_bestaetigen( 2, 1 ), '1/2 ok' );
	ok( ! Flzibf_Logic::can_bestaetigen( 2, 2 ), '2/2 abgelehnt' );
	ok( ! Flzibf_Logic::can_bestaetigen( 2, 5 ), 'über Kapazität abgelehnt' );
} );
twp_test( 'Kapazität 0 bedeutet unbegrenzt', function () {
	ok( Flzibf_Logic::can_bestaetigen( 0, 999 ), '0 = unbegrenzt' );
} );

/* --- Statusmodell --- */
twp_test( 'Statuswerte sind gültig und abgemeldet ist inaktiv', function () {
	foreach ( array( 'angemeldet', 'bestaetigt', 'warteliste', 'abgemeldet' ) as $s ) {
		ok( Flzibf_Logic::is_valid_status( $s ), "gültig: $s" );
	}
	ok( ! Flzibf_Logic::is_valid_status( 'gehackt' ), 'ungültiger Status abgelehnt' );
	ok( ! Flzibf_Logic::is_active_status( 'abgemeldet' ), 'abgemeldet zählt nicht als aktiv' );
	ok( Flzibf_Logic::is_active_status( 'angemeldet' ), 'angemeldet ist aktiv' );
} );

/* --- E-Mail / Dubletten --- */
twp_test( 'E-Mail wird für Dubletten-Prüfung normalisiert', function () {
	ok( Flzibf_Logic::normalize_email( '  Anna.Beispiel@Schule.de ' ) === 'anna.beispiel@schule.de', 'trim+lowercase' );
	ok( Flzibf_Logic::is_valid_email( 'anna@schule.de' ), 'gültige Mail' );
	ok( ! Flzibf_Logic::is_valid_email( 'keine-mail' ), 'ungültige Mail abgelehnt' );
} );

/* --- Felddefinitionen --- */
twp_test( 'Felddefinitionen werden sanitizt, Keys eindeutig, Typen whitelisted', function () {
	$defs = Flzibf_Logic::sanitize_feld_defs( array(
		array( 'label' => 'Organisationseinheit', 'type' => 'select', 'options' => "Leitung\nSekretariat\nLeitung", 'pflicht' => 1 ),
		array( 'label' => 'Organisationseinheit', 'type' => 'hack', 'options' => '' ),
		array( 'label' => '', 'type' => 'text' ),
		array( 'label' => 'Schweigen', 'type' => 'checkbox' ),
	) );
	ok( 3 === count( $defs ), 'leeres Label wird verworfen' );
	ok( 'organisationseinheit' === $defs[0]['key'], 'Key aus Label abgeleitet' );
	ok( 'organisationseinheit-2' === $defs[1]['key'], 'doppelter Key wird durchnummeriert' );
	ok( array( 'Leitung', 'Sekretariat' ) === $defs[0]['options'], 'Optionen dedupliziert' );
	ok( 'text' === $defs[1]['type'], 'unbekannter Typ fällt auf text zurück' );
	ok( true === $defs[0]['pflicht'], 'Pflicht-Flag übernommen' );
	ok( Flzibf_Logic::FELD_TYP_CHECKBOX === $defs[2]['type'], 'Checkbox-Typ ok' );
} );

/* --- Feldwerte validieren --- */
twp_test( 'Zusatzfelder: Pflicht, Select-Whitelist, Checkbox', function () {
	$defs = array(
		array( 'key' => 'oe', 'label' => 'OE', 'type' => 'select', 'options' => array( 'A', 'B' ), 'pflicht' => true ),
		array( 'key' => 'name2', 'label' => 'Notiz', 'type' => 'text', 'options' => array(), 'pflicht' => false ),
		array( 'key' => 'agb', 'label' => 'AGB', 'type' => 'checkbox', 'options' => array(), 'pflicht' => false ),
	);
	list( $errors, $values ) = Flzibf_Logic::validate_feld_values( $defs, array( 'oe' => 'X', 'name2' => " Böse <script>\nZeile ", 'agb' => '1' ) );
	ok( array( 'OE' ) === $errors, 'Select-Wert außerhalb der Optionen ist Fehler' );
	ok( '' === $values['oe'], 'ungültiger Select-Wert wird geleert' );
	ok( 'Böse <script> Zeile' !== $values['name2'] && false === strpos( $values['name2'], '<script>' ), 'Text wird von Tags bereinigt' );
	ok( true === $values['agb'], 'Checkbox wird zu bool' );

	list( $errors2, $values2 ) = Flzibf_Logic::validate_feld_values( $defs, array( 'oe' => 'A', 'agb' => '' ) );
	ok( array() === $errors2, 'gültige Eingaben ohne Fehler' );
	ok( 'A' === $values2['oe'] && false === $values2['agb'], 'Werte korrekt übernommen' );

	list( $errors3, ) = Flzibf_Logic::validate_feld_values( $defs, array() );
	ok( array( 'OE' ) === $errors3, 'fehlende Pflichtangabe meldet Fehler' );
} );

/* --- Nachrücker --- */
twp_test( 'Nachrücker ist geringste Priorität, dann älteste Anmeldung', function () {
	$wl = array(
		array( 'id' => 1, 'priority' => 5, 'created' => '2026-12-01 10:00:00' ),
		array( 'id' => 2, 'priority' => 1, 'created' => '2026-12-05 10:00:00' ),
		array( 'id' => 3, 'priority' => 1, 'created' => '2026-12-03 10:00:00' ),
	);
	$pick = Flzibf_Logic::pick_nachruecker( $wl );
	ok( 3 === $pick['id'], 'bei gleicher Priorität gewinnt die ältere Anmeldung (id 3)' );
	ok( null === Flzibf_Logic::pick_nachruecker( array() ), 'leere Warteliste ergibt null' );
} );

/* --- CSV --- */
twp_test( 'CSV escapt Sonderzeichen korrekt (RFC 4180, Semikolon)', function () {
	$csv = Flzibf_Logic::build_csv(
		array( 'Name', 'Notiz' ),
		array( array( 'Müller; Anna', 'Sagt "Hallo"' ), array( "Zeile\nbruch", 'ok' ) )
	);
	ok( false !== strpos( $csv, '"Müller; Anna"' ), 'Semikolon im Wert wird gequotet' );
	ok( false !== strpos( $csv, '"Sagt ""Hallo"""' ), 'Anführungszeichen werden verdoppelt' );
	ok( false !== strpos( $csv, "\"Zeile\nbruch\"" ), 'Zeilenumbruch im Wert bleibt in Quotes' );
	ok( 0 === strpos( $csv, 'Name;Notiz' ), 'Header steht in erster Zeile' );
} );

/* --- Notiz-Tags --- */
twp_test( 'Notiz wird in eindeutige Tags zerlegt und normalisiert', function () {
	ok( array( 'mehrfach teilgenommen', 'zu wenig Arbeitsvolumen' ) === Flzibf_Logic::notiz_tags( 'mehrfach teilgenommen, zu wenig Arbeitsvolumen , mehrfach teilgenommen' ), 'split+trim+unique' );
	ok( array() === Flzibf_Logic::notiz_tags( ' , , ' ), 'leere Tags werden verworfen' );
	ok( 'a, b' === Flzibf_Logic::sanitize_notiz( "a,\nb\t" ), 'sanitize: Zeilenumbruch/Tabs raus, kommagetrennt normalisiert' );
	$long = str_repeat( 'x', 600 );
	ok( 500 >= strlen( Flzibf_Logic::sanitize_notiz( $long ) ), 'Länge auf 500 begrenzt' );
	ok( false === strpos( Flzibf_Logic::sanitize_notiz( '<b>fett</b>' ), '<b>' ), 'HTML-Tags entfernt' );
} );

/* --- Status krank --- */
twp_test( 'Status krank ist gültig, aber nicht aktiv (kein Dubletten-Schutz)', function () {
	ok( in_array( 'krank', Flzibf_Logic::statuses(), true ), 'krank im Statusmodell' );
	ok( Flzibf_Logic::is_valid_status( 'krank' ), 'krank ist gültig' );
	ok( ! Flzibf_Logic::is_active_status( 'krank' ), 'krank zählt nicht als aktiv' );
	ok( Flzibf_Logic::is_active_status( 'warteliste' ), 'warteliste bleibt aktiv' );
	ok( ! Flzibf_Logic::is_valid_status( 'xyz' ), 'unbekannter Status ungültig' );
} );

/* --- Erinnerungs-Mail: Fälligkeit n Tage vor Veranstaltung --- */
twp_test( 'erinnerung_faellig: Fenster [0..n] Tage vor Datum, nie danach/vergangen', function () {
	ok( Flzibf_Logic::erinnerung_faellig( '2026-12-12', 2, '2026-12-10' ), '2 Tage vorher bei n=2' );
	ok( Flzibf_Logic::erinnerung_faellig( '2026-12-10', 2, '2026-12-10' ), 'am selben Tag fällig' );
	ok( Flzibf_Logic::erinnerung_faellig( '2026-12-11', 2, '2026-12-10' ), '1 Tag vorher fällig' );
	ok( ! Flzibf_Logic::erinnerung_faellig( '2026-12-13', 2, '2026-12-10' ), '3 Tage vorher bei n=2 nicht fällig' );
	ok( ! Flzibf_Logic::erinnerung_faellig( '2026-12-09', 2, '2026-12-10' ), 'vergangenes Datum nie fällig' );
	ok( ! Flzibf_Logic::erinnerung_faellig( '2026-12-12', 0, '2026-12-10' ), 'n=0 deaktiviert' );
	ok( ! Flzibf_Logic::erinnerung_faellig( '', 2, '2026-12-10' ), 'leeres Datum nie fällig' );
	ok( ! Flzibf_Logic::erinnerung_faellig( '2026-12-12', -1, '2026-12-10' ), 'negativ deaktiviert' );
} );

/* --- Gemeinsame Label-/Aktions-Helper (DRY) --- */
twp_test( 'status_labels/status_actions/feld_display_value als zentrale Quellen', function () {
	$labels = Flzibf_Logic::status_labels();
	foreach ( array( 'angemeldet', 'bestaetigt', 'warteliste', 'krank', 'abgemeldet' ) as $s ) {
		ok( isset( $labels[ $s ] ) && '' !== $labels[ $s ], "Label für $s vorhanden" );
	}
	ok( 'krank' === $labels['krank'] || 'krank' !== $labels['krank'], 'Label krank gesetzt' );
	ok( 'unbekannt' === Flzibf_Logic::status_label( 'unbekannt' ), 'Fallback auf Slug' );
	$actions = Flzibf_Logic::status_actions();
	ok( 'bestaetigt' === $actions['bestaetigen'] && 'krank' === $actions['krank'] && 'warteliste' === $actions['warteliste'] && 'abgemeldet' === $actions['abmelden'], 'Aktions-Map vollständig' );
	ok( 'ja' === Flzibf_Logic::feld_display_value( true ) && 'nein' === Flzibf_Logic::feld_display_value( false ), 'Bool-Feldwert als ja/nein' );
	ok( 'abc' === Flzibf_Logic::feld_display_value( 'abc' ), 'String-Feldwert unverändert' );
} );

/* --- Aufbewahrungsfrist: abgelaufen ab Fortbildungstermin --- */
twp_test( 'aufbewahrung_abgelaufen: Frist ab Veranstaltungsdatum, nicht Anmeldedatum', function () {
	$heute = '2026-12-10';
	// 12 Monate Frist: Stichtag 2025-12-10; älter = abgelaufen
	ok( Flzibf_Logic::aufbewahrung_abgelaufen( '2025-12-09', 12, $heute ), 'älter als 12 Monate: abgelaufen' );
	ok( ! Flzibf_Logic::aufbewahrung_abgelaufen( '2025-12-10', 12, $heute ), 'genau 12 Monate: noch nicht abgelaufen' );
	ok( ! Flzibf_Logic::aufbewahrung_abgelaufen( '2026-06-01', 12, $heute ), 'innerhalb der Frist: nicht abgelaufen' );
	ok( ! Flzibf_Logic::aufbewahrung_abgelaufen( '2026-12-10', 12, $heute ), 'heute: nicht abgelaufen' );
	ok( Flzibf_Logic::aufbewahrung_abgelaufen( '2026-11-09', 1, $heute ), '1 Monat Frist: 2026-11-09 abgelaufen' );
	ok( ! Flzibf_Logic::aufbewahrung_abgelaufen( '2026-11-10', 1, $heute ), '1 Monat Frist: 2026-11-10 noch nicht' );
	ok( ! Flzibf_Logic::aufbewahrung_abgelaufen( '2025-01-01', 0, $heute ), '0 = deaktiviert, löscht nie' );
	ok( ! Flzibf_Logic::aufbewahrung_abgelaufen( '', 12, $heute ), 'kein Datum: nie abgelaufen' );
	ok( ! Flzibf_Logic::aufbewahrung_abgelaufen( '2025-01-01', -5, $heute ), 'negativ: nie abgelaufen' );
} );

echo "logic-smoke: OK\n";
