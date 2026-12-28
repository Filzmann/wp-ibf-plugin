<?php
/**
 * Smoke-Tests: Alle sichtbaren Datums-Ausgaben müssen deutsches Format
 * (tt.mm.jjjj, z. B. 17.12.2026) liefern — keine ISO-/Englisch-Formate in
 * Templates, Admin, Listen oder Mails. Datums-Inputs bekommen den
 * Platzhalter "tt.mm.jjjj" (Wert bleibt ISO für input[type=date]).
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

foreach ( array( 'class-flzibf-logic.php', 'class-flzibf-store.php', 'class-flzibf-capabilities.php', 'class-flzibf-sync-signing.php', 'class-flzibf-termine.php', 'class-flzibf-sync-client.php', 'class-flzibf-sync.php', 'class-flzibf-sync-rest.php', 'class-flzibf-frontend.php', 'class-flzibf-mailer.php', 'class-flzibf-list-table.php' ) as $f ) {
	require dirname( __DIR__ ) . '/includes/' . $f;
}

use function twp_assert as ok;
use function twp_assert_eq as eq;

$root = dirname( __DIR__ );

/* ---------- 1. Zentrale Helper: anzeige_datum / anzeige_datetime ---------- */
twp_test( 'Logic: anzeige_datum formatiert ISO als tt.mm.jjjj', function () {
	eq( '17.12.2026', Flzibf_Logic::anzeige_datum( '2026-12-17' ), 'ISO-Datum -> 17.12.2026' );
	eq( '01.02.2027', Flzibf_Logic::anzeige_datum( '2027-02-01' ), 'ISO-Datum -> 01.02.2027' );
	eq( '', Flzibf_Logic::anzeige_datum( '' ), 'leer bleibt leer' );
	eq( 'irgendwas', Flzibf_Logic::anzeige_datum( 'irgendwas' ), 'ungültig wird durchgereicht' );
} );

twp_test( 'Logic: anzeige_datetime formatiert ISO-Datetime als tt.mm.jjjj hh:mm', function () {
	eq( '17.12.2026 10:30', Flzibf_Logic::anzeige_datetime( '2026-12-17 10:30:00' ), 'MySQL-Datetime' );
	eq( '17.12.2026 10:30', Flzibf_Logic::anzeige_datetime( '2026-12-17T10:30:00+00:00' ), 'ISO-8601-Datetime' );
	eq( '17.12.2026', Flzibf_Logic::anzeige_datetime( '2026-12-17' ), 'reines Datum ohne Zeit' );
} );

/* ---------- 2. Templates: keine rohen ISO-Datums-Ausgaben mehr ---------- */
twp_test( 'Templates: sichtbare Datums-Ausgaben nutzen anzeige_datum/anzeige_datetime', function () use ( $root ) {
	$checks = array(
		'templates/frontend-form.php'        => array( 'datum', 'anmeldeschluss' ),
		'templates/frontend-closed.php'      => array( 'anmeldeschluss' ),
		'templates/admin-picker.php'         => array( 'anmeldeschluss' ),
		'templates/admin-registrations.php'  => array( 'fixiert' ),
		'templates/teilnehmerliste.php'      => array( 'datum' ),
	);
	foreach ( $checks as $file => $fields ) {
		$tpl = (string) file_get_contents( $root . '/' . $file );
		foreach ( $fields as $feld ) {
			ok(
				! preg_match( '/esc_html\(\s*\$[a-z_]*\[\'' . $feld . '\'\]\s*\)/i', $tpl ),
				"$file: rohe Ausgabe von '$feld' darf nicht mehr echo'd werden"
			);
		}
		ok( str_contains( $tpl, 'anzeige_datum' ) || str_contains( $tpl, 'anzeige_datetime' ), "$file: anzeige_datum/anzeige_datetime fehlt" );
	}
} );

twp_test( 'Frontend-Karte + List-Table + Mailer: Datums-Anzeige deutsch', function () use ( $root ) {
	$fe = (string) file_get_contents( $root . '/includes/class-flzibf-frontend.php' );
	ok( str_contains( $fe, "anzeige_datum( (string) \$fortbildung['datum']" ), 'frontend card_args: Datum muss anzeige_datum nutzen' );
	ok( str_contains( $fe, "anzeige_datum( (string) \$fortbildung['anmeldeschluss']" ), 'frontend card_args: Anmeldeschluss muss anzeige_datum nutzen' );
	$lt = (string) file_get_contents( $root . '/includes/class-flzibf-list-table.php' );
	ok( str_contains( $lt, "anzeige_datetime( (string) \$item['created']" ), 'list-table column_created muss anzeige_datetime nutzen' );
	$mailer = (string) file_get_contents( $root . '/includes/class-flzibf-mailer.php' );
	ok( str_contains( $mailer, "anzeige_datum( (string) \$fortbildung['datum']" ), 'mailer base_vars: {datum} muss anzeige_datum nutzen' );
	ok( str_contains( $mailer, "anzeige_datum( (string) \$fortbildung['anmeldeschluss']" ), 'mailer base_vars: {anmeldeschluss} muss anzeige_datum nutzen' );
} );

twp_test( 'Sync-Admin: Testergebnis/Erstsync-Zeitstempel werden deutsch angezeigt', function () use ( $root ) {
	$sync = implode( "\n", array_map( 'file_get_contents', array_merge( glob( $root . '/includes/class-flzibf-sync.php' ), (function () use ( $root ) { $f = array_merge( glob( $root . '/includes/trait-flzibf-sync-*.php' ), glob( $root . '/backend/trait-flzibf-sync-*.php' ), glob( $root . '/templates/admin-sync.php' ) ); usort( $f, static fn( $a, $b ) => basename( $a ) <=> basename( $b ) ); return $f; })() ) ) );
	ok( ! preg_match( '/esc_html\(\s*\(string\)\s*\$test\[\'at\'\]\s*\)/', $sync ), 'sync: roher test[at] darf nicht mehr ausgegeben werden' );
	ok( ! preg_match( '/esc_html\(\s*\(string\)\s*\$initial\[\'at\'\]\s*\)/', $sync ), 'sync: roher initial[at] darf nicht mehr ausgegeben werden' );
	ok( substr_count( $sync, 'anzeige_datetime' ) >= 2, 'sync: anzeige_datetime muss für test[at] und initial[at] genutzt werden' );
} );

/* ---------- 3. Platzhalter tt.mm.jjjj an Datums-Inputs ---------- */
twp_test( 'Datums-Inputs haben Platzhalter tt.mm.jjjj (Wert bleibt ISO)', function () use ( $root ) {
	$meta = (string) file_get_contents( $root . '/templates/admin-fortbildung-meta.php' );
	eq( 2, substr_count( $meta, 'placeholder="tt.mm.jjjj"' ), 'admin-fortbildung-meta: Datum + Anmeldeschluss brauchen placeholder="tt.mm.jjjj"' );
	$sync = implode( "\n", array_map( 'file_get_contents', array_merge( glob( $root . '/includes/class-flzibf-sync.php' ), (function () use ( $root ) { $f = array_merge( glob( $root . '/includes/trait-flzibf-sync-*.php' ), glob( $root . '/backend/trait-flzibf-sync-*.php' ), glob( $root . '/templates/admin-sync.php' ) ); usort( $f, static fn( $a, $b ) => basename( $a ) <=> basename( $b ) ); return $f; })() ) ) );
	ok( str_contains( $sync, 'placeholder="tt.mm.jjjj"' ), 'render_termin_row: Termin-Datum braucht placeholder="tt.mm.jjjj"' );
} );

/* ---------- 4. Funktionscheck: Mail-Platzhalter liefern deutsches Datum ---------- */
twp_test( 'Mailer: base_vars liefern {datum}/{anmeldeschluss} als tt.mm.jjjj', function () {
	twp_reset();
	$vars = Flzibf_Mailer::base_vars(
		array( 'name' => 'Test', 'email' => 't@example.org', 'token' => 'tok' ),
		array( 'title' => 'FB', 'datum' => '2026-12-17', 'uhrzeit' => '09:00-16:00', 'ort' => 'Raum 1', 'zielgruppe' => 'alle', 'anmeldeschluss' => '2026-12-10', 'kapazitaet' => 10 )
	);
	eq( '17.12.2026', $vars['datum'], '{datum} muss 17.12.2026 sein' );
	eq( '10.12.2026', $vars['anmeldeschluss'], '{anmeldeschluss} muss 10.12.2026 sein' );
} );
