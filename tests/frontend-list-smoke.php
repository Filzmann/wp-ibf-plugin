<?php
/**
 * Listen-Smoke: Block/Shortcode ohne Fortbildungs-ID rendert auf einer
 * normalen Seite die Übersicht aller sichtbaren Fortbildungen (AG-ähnliche
 * Karten mit einklappbarem Anmeldeformular). Einzelansicht bleibt erhalten.
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

use function twp_assert as ok;

$root = dirname( __DIR__ );
foreach ( array( 'class-flz-ibf-logic.php', 'class-flz-ibf-store.php', 'class-flz-ibf-mailer.php', 'class-flz-ibf-service.php', 'class-flz-ibf-csv.php', 'class-flz-ibf-capabilities.php', 'class-flz-ibf-post-types.php', 'class-flz-ibf-settings.php', 'class-flz-ibf-frontend.php', 'class-flz-ibf-admin.php', 'class-flz-ibf-privacy.php', 'class-flz-ibf-cron.php', 'class-flz-ibf-plugin.php' ) as $f ) {
	require_once $root . '/includes/' . $f;
}

/**
 * Legt eine Fortbildung an und setzt die Meta-Felder.
 */
function flz_list_test_fortbildung( array $args ): int {
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => $args['title'] ?? 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array(
		'datum' => $args['datum'] ?? '2027-01-15',
		'uhrzeit' => $args['uhrzeit'] ?? '14:00',
		'ort' => $args['ort'] ?? 'Raum 1',
		'zielgruppe' => $args['zielgruppe'] ?? 'alle',
		'anmeldeschluss' => $args['anmeldeschluss'] ?? '',
		'kapazitaet' => $args['kapazitaet'] ?? 10,
		'sichtbar' => $args['sichtbar'] ?? true,
		'felder' => $args['felder'] ?? array(),
	) );
	return $id;
}

twp_test( 'Store: visible_fortbildungen() liefert nur veröffentlichte, sichtbare Fortbildungen', function () {
	twp_reset();
	ok( method_exists( 'Flz_Ibf_Store', 'visible_fortbildungen' ), 'Methode visible_fortbildungen() existiert' );
	$a = flz_list_test_fortbildung( array( 'title' => 'Sichtbar A', 'sichtbar' => true ) );
	$b = flz_list_test_fortbildung( array( 'title' => 'Versteckt B', 'sichtbar' => false ) );
	$draft = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'draft', 'post_title' => 'Entwurf C' ) );
	$ids = array_map( static function ( $f ) { return (int) $f['id']; }, Flz_Ibf_Store::visible_fortbildungen() );
	ok( in_array( $a, $ids, true ), 'sichtbare Fortbildung in Liste' );
	ok( ! in_array( $b, $ids, true ), 'versteckte Fortbildung nicht in Liste' );
	ok( ! in_array( $draft, $ids, true ), 'Entwurf nicht in Liste' );
} );

twp_test( 'Store: count_active_anmeldungen() zählt nur aktive Status', function () {
	twp_reset();
	ok( method_exists( 'Flz_Ibf_Store', 'count_active_anmeldungen' ), 'Methode count_active_anmeldungen() existiert' );
	$id = flz_list_test_fortbildung( array( 'title' => 'FB' ) );
	Flz_Ibf_Store::create_anmeldung( $id, 'A', 'a@x.de', array() );
	$an2 = Flz_Ibf_Store::create_anmeldung( $id, 'B', 'b@x.de', array() );
	$an3 = Flz_Ibf_Store::create_anmeldung( $id, 'C', 'c@x.de', array() );
	Flz_Ibf_Store::set_status( $an2, Flz_Ibf_Logic::STATUS_ABGEMELDET );
	ok( 2 === Flz_Ibf_Store::count_active_anmeldungen( $id ), 'abgemeldet zählt nicht als aktiv' );
	Flz_Ibf_Store::set_status( $an3, Flz_Ibf_Logic::STATUS_WARTELISTE );
	ok( 2 === Flz_Ibf_Store::count_active_anmeldungen( $id ), 'warteliste zählt als aktiv' );
} );

twp_test( 'Block ohne ID auf normaler Seite rendert Fortbildungs-Liste mit Karten und Formular', function () {
	twp_reset();
	$GLOBALS['twp']['singular'] = null;
	$GLOBALS['twp']['queried']  = 0;
	$GLOBALS['twp']['today']    = '2026-12-10';
	$a = flz_list_test_fortbildung( array( 'title' => 'Offen Alpha', 'sichtbar' => true, 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 5 ) );
	$b = flz_list_test_fortbildung( array( 'title' => 'Geschlossen Beta', 'sichtbar' => true, 'anmeldeschluss' => '2026-12-01' ) );
	$c = flz_list_test_fortbildung( array( 'title' => 'Versteckt Gamma', 'sichtbar' => false ) );

	$html = Flz_Ibf_Frontend::render_block( array( 'fortbildungId' => 0 ) );
	ok( false !== strpos( $html, 'flz-ibf-liste' ), 'Listen-Wrapper wird gerendert' );
	ok( false !== strpos( $html, 'Offen Alpha' ), 'sichtbare offene Fortbildung erscheint' );
	ok( false !== strpos( $html, 'Geschlossen Beta' ), 'sichtbare geschlossene Fortbildung erscheint' );
	ok( false === strpos( $html, 'Versteckt Gamma' ), 'versteckte Fortbildung erscheint nicht' );
	// Pro Karte genau ein Formular mit eigener ID, Nonce und hidden fortbildung_id.
	ok( 1 === substr_count( $html, 'value="' . $a . '"' ), 'offenes Formular enthält hidden fortbildung_id' );
	ok( false !== strpos( $html, '_wpnonce' ), 'Nonce im Karten-Formular' );
	ok( 1 === substr_count( $html, '<form' ), 'geschlossenes Karte rendert kein Formular' );
	ok( false !== strpos( $html, 'geschlossen' ), 'Hinweis auf geschlossene Anmeldung' );
	ok( false !== strpos( $html, 'Plätze' ), 'Kapazitätsanzeige in der Karte' );
	// eindeutige Feld-IDs je Formular
	ok( 1 === substr_count( $html, 'id="flz-ibf-' . $a . '-name"' ), 'eindeutige Feld-ID je Karte' );
	// Shortcode ohne ID verhält sich identisch
	$html_sc = Flz_Ibf_Frontend::render_shortcode( array() );
	ok( false !== strpos( $html_sc, 'flz-ibf-liste' ), 'Shortcode ohne ID rendert ebenfalls die Liste' );
} );

twp_test( 'Block mit ID oder auf Fortbildungs-Einzelansicht rendert weiter das Einzelformular', function () {
	twp_reset();
	$GLOBALS['twp']['today']    = '2026-12-10';
	$GLOBALS['twp']['singular'] = null;
	$GLOBALS['twp']['queried']  = 0;
	$a = flz_list_test_fortbildung( array( 'title' => 'Einzeln Delta', 'anmeldeschluss' => '2026-12-20' ) );

	$html = Flz_Ibf_Frontend::render_block( array( 'fortbildungId' => $a ) );
	ok( false === strpos( $html, 'flz-ibf-liste' ), 'mit ID keine Liste' );
	ok( false !== strpos( $html, '<form' ) && false !== strpos( $html, 'Einzeln Delta' ), 'mit ID Einzelformular' );

	$GLOBALS['twp']['singular'] = 'ibf_fortbildung';
	$GLOBALS['twp']['queried']  = $a;
	$html2 = Flz_Ibf_Frontend::render_block( array( 'fortbildungId' => 0 ) );
	ok( false === strpos( $html2, 'flz-ibf-liste' ), 'auf Einzelansicht keine Liste' );
	ok( false !== strpos( $html2, '<form' ), 'auf Einzelansicht Einzelformular' );
} );

twp_test( 'Liste ohne sichtbare Fortbildungen zeigt leeren Hinweis statt leerer Liste', function () {
	twp_reset();
	$GLOBALS['twp']['singular'] = null;
	flz_list_test_fortbildung( array( 'title' => 'Versteckt', 'sichtbar' => false ) );
	$html = Flz_Ibf_Frontend::render_block( array( 'fortbildungId' => 0 ) );
	ok( false !== strpos( $html, 'flz-ibf-liste' ), 'Wrapper wird gerendert' );
	ok( false !== strpos( $html, 'flz-ibf-leer' ), 'Hinweis bei leerer Liste' );
	ok( false === strpos( $html, '<form' ), 'kein Formular bei leerer Liste' );
} );
