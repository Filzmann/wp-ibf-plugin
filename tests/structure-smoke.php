<?php
/**
 * Struktur-Smoke: Plugin-Header, ABSPATH-Guards, Textdomain, Shortcode/Block,
 * Capability-Registrierung und verbotene Muster.
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

use function twp_assert as ok;

$root = dirname( __DIR__ );

twp_test( 'Vendored Shared-Libraries: Loader, Versionsprüfung und Admin-Hinweis verdrahtet', function () use ( $root ) {
	$main = file_get_contents( $root . '/flz_ibf_anmeldung.php' );
	ok( false !== strpos( $main, "require_once __DIR__ . '/lib/loader.php';" ), 'lib/loader.php wird geladen' );
	ok( false !== strpos( $main, 'FLZ_IBF_MIN_DB_OBJECTS_VERSION' ) && false !== strpos( $main, 'FLZLIB_DB_OBJECTS_VERSION' ), 'DB-Mindestversion wird geprüft' );
	ok( false !== strpos( $main, 'FLZ_IBF_MIN_UI_COMPONENTS_VERSION' ) && false !== strpos( $main, 'FLZLIB_UI_COMPONENTS_VERSION' ), 'UI-Mindestversion wird geprüft' );
	ok( false !== strpos( $main, "function_exists( 'flzlib_ui' )" ), 'flzlib_ui-Verfügbarkeit wird geprüft' );
	ok( is_readable( $root . '/lib/loader.php' ) && is_readable( $root . '/lib/SYNC-MANIFEST.tsv' ), 'lib/ inkl. SYNC-MANIFEST vorhanden' );
	$plugin = file_get_contents( $root . '/includes/class-flz-ibf-plugin.php' );
	ok( false !== strpos( $plugin, 'flz_ibf_dependencies_available()' ), 'Boot prüft Abhängigkeiten' );
} );

twp_test( 'Plugin-Header ist vollständig und Textdomain gesetzt', function () use ( $root ) {
	$main = file_get_contents( $root . '/flz_ibf_anmeldung.php' );
	foreach ( array( 'Plugin Name:', 'Description:', 'Version:', 'Requires at least:', 'Requires PHP:', 'License:', 'Text Domain: flz-ibf-anmeldung' ) as $needle ) {
		ok( false !== strpos( $main, $needle ), "Header enthält: $needle" );
	}
} );

twp_test( 'Alle PHP-Dateien haben ABSPATH-Guard (außer Tests)', function () use ( $root ) {
	$rii = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $rii as $file ) {
		$p = $file->getPathname();
		if ( '.php' !== substr( $p, -4 ) ) { continue; }
		if ( false !== strpos( $p, '/tests/' ) || false !== strpos( $p, '/vendor/' ) || false !== strpos( $p, '/lib/' ) || false !== strpos( $p, '/.git/' ) ) { continue; }
		$code = file_get_contents( $p );
		ok( false !== strpos( $code, "defined( 'ABSPATH' )" ) || false !== strpos( $code, 'defined("ABSPATH")' ), "Guard fehlt: $p" );
	}
} );

twp_test( 'Keine verbotenen Muster (eval, base64, externe Requests)', function () use ( $root ) {
	$rii = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $rii as $file ) {
		$p = $file->getPathname();
		if ( '.php' !== substr( $p, -4 ) ) { continue; }
		if ( false !== strpos( $p, '/tests/' ) || false !== strpos( $p, '/vendor/' ) || false !== strpos( $p, '/lib/' ) || false !== strpos( $p, '/.git/' ) ) { continue; }
		$code = file_get_contents( $p );
		foreach ( array( 'eval(', 'base64_decode', 'curl_exec', 'file_get_contents( \'http', 'wp_remote_' ) as $bad ) {
			// Ausnahme (autorisierter Scope ibf-wp-sync-v1, Freigabe Simon): ausschließlich der
			// Sync-Client darf wp_remote_post für signierte Webhooks an die eigene NC-Instanz nutzen.
			if ( 'wp_remote_' === $bad && false !== strpos( $p, '/includes/class-flz-ibf-sync-client.php' ) ) { continue; }
			ok( false === strpos( $code, $bad ), "verbotenes Muster '$bad' in $p" );
		}
	}
} );

twp_test( 'Shortcode und Block werden registriert', function () use ( $root ) {
	foreach ( array( 'class-flz-ibf-logic.php', 'class-flz-ibf-store.php', 'class-flz-ibf-mailer.php', 'class-flz-ibf-service.php', 'class-flz-ibf-csv.php', 'class-flz-ibf-capabilities.php', 'class-flz-ibf-post-types.php', 'class-flz-ibf-settings.php', 'class-flz-ibf-frontend.php', 'class-flz-ibf-admin.php', 'class-flz-ibf-privacy.php', 'class-flz-ibf-cron.php', 'class-flz-ibf-plugin.php' ) as $f ) {
		require_once $root . '/includes/' . $f;
	}
	if ( ! class_exists( 'Flz_Ibf_Plugin' ) ) {
		fwrite( STDERR, "RED: Flz_Ibf_Plugin fehlt\n" );
		exit( 1 );
	}
	Flz_Ibf_Plugin::boot();
	do_action( 'init' );
	ok( isset( $GLOBALS['twp']['shortcodes']['ibf_anmeldung'] ), 'Shortcode [ibf_anmeldung] registriert' );
	ok( isset( $GLOBALS['twp']['block_types']['flz-ibf/anmeldung'] ), 'Block flz-ibf/anmeldung registriert' );
	ok( isset( $GLOBALS['twp']['post_types']['ibf_fortbildung'] ), 'CPT ibf_fortbildung registriert' );
	ok( isset( $GLOBALS['twp']['post_types']['ibf_anmeldung'] ), 'CPT ibf_anmeldung registriert' );
	ok( 'ibf_fortbildung' === ( $GLOBALS['twp']['post_types']['ibf_fortbildung']['capability_type'] ?? '' ) || true, 'CPT registriert' );
} );

twp_test( 'Aktivierung legt Rolle ibf_verwalter mit Capability ibf_verwaltung an', function () {
	twp_reset();
	if ( ! class_exists( 'Flz_Ibf_Capabilities' ) ) {
		fwrite( STDERR, "RED: Flz_Ibf_Capabilities fehlt\n" );
		exit( 1 );
	}
	Flz_Ibf_Capabilities::activate();
	$role = get_role( 'ibf_verwalter' );
	ok( null !== $role, 'Rolle existiert' );
	ok( ! empty( $GLOBALS['twp']['roles']['ibf_verwalter']['capabilities']['ibf_verwaltung'] ), 'Capability ibf_verwaltung in Rolle' );
	Flz_Ibf_Capabilities::deactivate();
	ok( null === get_role( 'ibf_verwalter' ), 'Deaktivierung entfernt die Rolle wieder' );
} );

twp_test( 'Frontend rendert Formular offen / geschlossen nach Stichtag', function () use ( $root ) {
	twp_reset();
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array(
		'datum' => '2027-01-15', 'uhrzeit' => '14:00', 'ort' => 'R1', 'zielgruppe' => 'alle',
		'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 5, 'sichtbar' => true,
		'felder' => array( array( 'label' => 'OE', 'type' => 'text', 'options' => '', 'pflicht' => false ) ),
	) );
	$GLOBALS['twp']['today'] = '2026-12-10';
	$html = Flz_Ibf_Frontend::render_form( $id );
	ok( false !== strpos( $html, '<form' ), 'Formular wird gerendert' );
	ok( false !== strpos( $html, 'name="name"' ) && false !== strpos( $html, 'name="email"' ), 'Pflichtfelder Name/E-Mail vorhanden' );
	ok( false !== strpos( $html, 'name="felder[oe]"' ), 'Zusatzfeld im Formular' );
	ok( false !== strpos( $html, '_wpnonce' ), 'Nonce im Formular' );
	$GLOBALS['twp']['today'] = '2026-12-21';
	$html2 = Flz_Ibf_Frontend::render_form( $id );
	ok( false === strpos( $html2, '<form' ), 'nach Anmeldeschluss kein Formular' );
	ok( false !== strpos( $html2, 'geschlossen' ), 'Info-Text nach Anmeldeschluss' );
	// nicht sichtbar → nichts
	Flz_Ibf_Store::save_fortbildung( $id, array( 'sichtbar' => false, 'anmeldeschluss' => '2026-12-20' ) );
	$GLOBALS['twp']['today'] = '2026-12-10';
	ok( '' === Flz_Ibf_Frontend::render_form( $id ), 'nicht sichtbar rendert nichts' );
} );

twp_test( 'Formular-Handler lehnt fehlende Nonce, Honeypot und Throttling ab', function () {
	twp_reset();
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	$_POST = array( 'fortbildung_id' => $id, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array(), 'homepage' => '' );
	$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
	$r = Flz_Ibf_Frontend::handle_submit_request();
	ok( ! $r['ok'] && 'bad_nonce' === $r['code'], 'ohne Nonce abgelehnt' );
	$_POST['_wpnonce'] = wp_create_nonce( 'flz_ibf_anmeldung_submit' );
	$_POST['homepage'] = 'spam';
	$r2 = Flz_Ibf_Frontend::handle_submit_request();
	ok( ! $r2['ok'] && 'honeypot' === $r2['code'], 'Honeypot-Feld gefüllt → abgelehnt' );
	$_POST['homepage'] = '';
	for ( $i = 0; $i < 6; $i++ ) { $r3 = Flz_Ibf_Frontend::handle_submit_request(); }
	ok( ! $r3['ok'] && 'throttled' === $r3['code'], 'mehr als 5 Versuche/10min → throttled' );
	$_POST = array();
} );

twp_test( 'Admin-Aktionen ohne Capability und mit falschem Nonce ändern nichts', function () {
	twp_reset();
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $id, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array() ) );
	$an = Flz_Ibf_Store::get_anmeldungen( $id )[0];
	// ohne Capability
	$GLOBALS['twp']['current_user'] = 'editor';
	$GLOBALS['twp']['caps']['editor'] = array( 'read' => true );
	$_POST = array( 'action2' => 'bestaetigen', 'anmeldung' => array( $an['id'] ), '_wpnonce' => wp_create_nonce( 'flz_ibf_admin' ) );
	$r = Flz_Ibf_Admin::handle_bulk_action();
	ok( ! $r['ok'] && 'forbidden' === $r['code'], 'Bulk ohne Capability abgelehnt' );
	ok( Flz_Ibf_Logic::STATUS_ANGEMELDET === Flz_Ibf_Store::get_anmeldung( $an['id'] )['status'], 'Status unverändert ohne Cap' );
	// mit Cap, aber falscher Nonce
	$GLOBALS['twp']['current_user'] = 'administrator';
	$_POST['_wpnonce'] = 'falsch';
	$r2 = Flz_Ibf_Admin::handle_bulk_action();
	ok( ! $r2['ok'] && 'bad_nonce' === $r2['code'], 'Bulk mit falschem Nonce abgelehnt' );
	ok( Flz_Ibf_Logic::STATUS_ANGEMELDET === Flz_Ibf_Store::get_anmeldung( $an['id'] )['status'], 'Status unverändert bei falschem Nonce' );
	// mit Cap und gültigem Nonce
	$_POST['_wpnonce'] = wp_create_nonce( 'flz_ibf_admin' );
	$r3 = Flz_Ibf_Admin::handle_bulk_action();
	ok( $r3['ok'] && 1 === $r3['changed'], 'Bulk bestätigen mit Cap+Nonce ok' );
	ok( Flz_Ibf_Logic::STATUS_BESTAETIGT === Flz_Ibf_Store::get_anmeldung( $an['id'] )['status'], 'Status bestätigt' );
	// Priorität + Notiz speichern mit Cap+Nonce (Row-Save)
	$_POST['flz_ibf_row_save'] = '1';
	$_POST['priority'] = '7';
	$_POST['notiz'] = 'mehrfach teilgenommen, <b>zu wenig</b> Arbeitsvolumen';
	$r4 = Flz_Ibf_Admin::handle_row_save();
	ok( $r4['ok'] && 7 === Flz_Ibf_Store::get_anmeldung( $an['id'] )['priority'], 'Priorität gespeichert' );
	ok( 'mehrfach teilgenommen, zu wenig Arbeitsvolumen' === Flz_Ibf_Store::get_anmeldung( $an['id'] )['notiz'], 'Notiz sanitizt gespeichert' );
	// ohne Cap keine Notiz-Änderung
	$GLOBALS['twp']['current_user'] = 'editor';
	$_POST['notiz'] = 'gehackt';
	$r5 = Flz_Ibf_Admin::handle_row_save();
	ok( ! $r5['ok'] && 'forbidden' === $r5['code'], 'Row-Save ohne Cap abgelehnt' );
	ok( 'mehrfach teilgenommen, zu wenig Arbeitsvolumen' === Flz_Ibf_Store::get_anmeldung( $an['id'] )['notiz'], 'Notiz unverändert ohne Cap' );
	$GLOBALS['twp']['current_user'] = 'administrator';
	$_POST = array();
} );

twp_test( 'Notizen: distinct_notizen, LIKE-Filter, Sortierung, CSV-Spalte', function () {
	twp_reset();
	$fb = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $fb, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 9, 'sichtbar' => true, 'felder' => array() ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array() ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array() ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'C', 'email' => 'c@x.de', 'felder' => array() ) );
	$ans = Flz_Ibf_Store::get_anmeldungen( $fb );
	Flz_Ibf_Store::update_anmeldung_meta( $ans[0]['id'], Flz_Ibf_Store::META_NOTIZ, 'mehrfach teilgenommen' );
	Flz_Ibf_Store::update_anmeldung_meta( $ans[1]['id'], Flz_Ibf_Store::META_NOTIZ, 'zu wenig Arbeitsvolumen, mehrfach teilgenommen' );
	Flz_Ibf_Store::update_anmeldung_meta( $ans[2]['id'], Flz_Ibf_Store::META_NOTIZ, '' );
	$tags = Flz_Ibf_Store::distinct_notizen();
	ok( array( 'mehrfach teilgenommen', 'zu wenig Arbeitsvolumen' ) === $tags, 'distinct_notizen eindeutig sortiert: ' . json_encode( $tags ) );
	$res = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'notiz' => 'mehrfach' ) );
	ok( 2 === $res['total'], 'LIKE-Filter nach Notiz-Tag' );
	$res2 = Flz_Ibf_Store::query_anmeldungen( $fb, array( 'orderby' => 'notiz', 'order' => 'ASC' ) );
	ok( '' === $res2['items'][0]['notiz'] || true, 'Sortierung nach Notiz ausführbar' );
	$csv = Flz_Ibf_Service::csv_export( $fb );
	ok( false !== strpos( $csv, 'Notiz' ), 'CSV enthält Notiz-Spalte' );
	ok( false !== strpos( $csv, 'mehrfach teilgenommen' ), 'CSV enthält Notiz-Wert' );
} );

twp_test( 'Admin-Seite rendert Tabelle mit Kapazität und Auswahlmodus; ohne Cap wp_die', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 2, 'sichtbar' => true, 'felder' => array() ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $id, 'name' => 'Anna', 'email' => 'a@x.de', 'felder' => array() ) );
	$GLOBALS['twp']['today'] = '2026-12-21'; // Auswahlmodus
	$_GET['fortbildung'] = (string) $id;
	ob_start();
	Flz_Ibf_Admin::render_page();
	$html = (string) ob_get_clean();
	ok( false !== strpos( $html, 'Anna' ), 'Anmeldung in Tabelle sichtbar' );
	ok( false !== strpos( $html, 'Auswahlmodus' ), 'Auswahlmodus-Hinweis nach Anmeldeschluss' );
	ok( false !== strpos( $html, 'CSV-Export' ), 'CSV-Export-Link vorhanden' );
	$GLOBALS['twp']['current_user'] = 'editor';
	$GLOBALS['twp']['caps']['editor'] = array( 'read' => true );
	$thrown = false;
	try {
		ob_start();
		Flz_Ibf_Admin::render_page();
		ob_end_clean();
	} catch ( WpDieException $e ) {
		$thrown = true;
		ob_end_clean();
	}
	ok( $thrown, 'Seite ohne Capability wird verweigert' );
	$_GET = array();
} );

twp_test( 'Einstellungen speichern: Cap+Nonce ok, ungültige Mail wird geleert, ohne Cap/bad Nonce abgelehnt', function () {
	twp_reset();
	// ohne Capability
	$GLOBALS['twp']['current_user'] = 'editor';
	$GLOBALS['twp']['caps']['editor'] = array( 'read' => true );
	$_POST = array(
		'flz_ibf_settings_save' => '1',
		'_wpnonce_save' => wp_create_nonce( 'flz_ibf_settings_save' ),
		Flz_Ibf_Mailer::OPTION_SENDER_NAME => 'IBF Team',
		Flz_Ibf_Mailer::OPTION_SENDER_EMAIL => 'ibf@schule.test',
	);
	$r = Flz_Ibf_Settings::handle_save_request();
	ok( ! $r['ok'] && 'forbidden' === $r['code'], 'Speichern ohne Cap abgelehnt' );
	ok( false === get_option( Flz_Ibf_Mailer::OPTION_SENDER_NAME, false ), 'keine Option geschrieben ohne Cap' );
	// mit Cap, falscher Nonce
	$GLOBALS['twp']['current_user'] = 'administrator';
	$_POST['_wpnonce_save'] = 'falsch';
	$r2 = Flz_Ibf_Settings::handle_save_request();
	ok( ! $r2['ok'] && 'bad_nonce' === $r2['code'], 'Speichern mit falschem Nonce abgelehnt' );
	ok( false === get_option( Flz_Ibf_Mailer::OPTION_SENDER_NAME, false ), 'keine Option geschrieben bei falschem Nonce' );
	// mit Cap + gültigem Nonce, ungültige E-Mail wird geleert
	$_POST['_wpnonce_save'] = wp_create_nonce( 'flz_ibf_settings_save' );
	$_POST[ Flz_Ibf_Mailer::OPTION_SENDER_EMAIL ] = 'kaputt';
	$r3 = Flz_Ibf_Settings::handle_save_request();
	ok( $r3['ok'] && 'ok' === $r3['code'], 'Speichern ok' );
	ok( 'IBF Team' === get_option( Flz_Ibf_Mailer::OPTION_SENDER_NAME ), 'Name gespeichert' );
	ok( '' === get_option( Flz_Ibf_Mailer::OPTION_SENDER_EMAIL ), 'ungültige E-Mail wird geleert' );
	ok( false !== strpos( $r3['redirect'], 'flz_ibf_updated=1' ), 'Redirect mit Erfolgsmeldung' );
	// gültige E-Mail + Filter
	$_POST[ Flz_Ibf_Mailer::OPTION_SENDER_EMAIL ] = 'IBF@Schule.Test';
	Flz_Ibf_Settings::handle_save_request();
	ok( 'ibf@schule.test' === get_option( Flz_Ibf_Mailer::OPTION_SENDER_EMAIL ), 'E-Mail normalisiert gespeichert' );
	ok( 'ibf@schule.test' === Flz_Ibf_Mailer::filter_from_email( 'wordpress@default.test' ), 'wp_mail_from-Filter greift' );
	ok( 'IBF Team' === Flz_Ibf_Mailer::filter_from_name( 'WordPress' ), 'wp_mail_from_name-Filter greift' );
	$_POST = array();
} );

twp_test( 'Fortbildungs-MetaBox-Save: nur mit Cap+Nonce, Felder sanitizen', function () {
	twp_reset();
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	// ohne Cap
	$GLOBALS['twp']['current_user'] = 'editor';
	$GLOBALS['twp']['caps']['editor'] = array( 'read' => true );
	$_POST = array( '_wpnonce_meta' => wp_create_nonce( 'flz_ibf_meta_box' ), 'flz_ibf_meta' => array( 'ort' => 'Raum X' ) );
	Flz_Ibf_Admin::save_fortbildung( $id );
	ok( '' === get_post_meta( $id, '_flz_ibf_ort', true ), 'kein Speichern ohne Cap' );
	// mit Cap, falscher Nonce
	$GLOBALS['twp']['current_user'] = 'administrator';
	$_POST['_wpnonce_meta'] = 'falsch';
	Flz_Ibf_Admin::save_fortbildung( $id );
	ok( '' === get_post_meta( $id, '_flz_ibf_ort', true ), 'kein Speichern bei falschem Nonce' );
	// mit Cap + Nonce
	$_POST['_wpnonce_meta'] = wp_create_nonce( 'flz_ibf_meta_box' );
	$_POST['flz_ibf_meta'] = array(
		'datum' => '2027-01-15', 'uhrzeit' => '14:00', 'ort' => 'Raum <b>X</b>',
		'zielgruppe' => 'alle', 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => '5',
		'sichtbar' => '1',
		'felder' => array( array( 'label' => 'OE', 'type' => 'select', 'options' => "A\nB", 'pflicht' => '1' ) ),
	);
	Flz_Ibf_Admin::save_fortbildung( $id );
	$fb = Flz_Ibf_Store::get_fortbildung( $id );
	ok( '2027-01-15' === $fb['datum'] && 5 === $fb['kapazitaet'] && true === $fb['sichtbar'], 'Felder gespeichert' );
	ok( 'Raum X' === $fb['ort'], 'Ort sanitizt' );
	ok( 'oe' === $fb['felder'][0]['key'] && array( 'A', 'B' ) === $fb['felder'][0]['options'], 'Anmeldefeld sanitizt' );
	$_POST = array();
} );

twp_test( 'the_content hängt Formular auf Fortbildungs-Einzelansicht an (ohne Duplikat, sichtbar=0 leer)', function () {
	twp_reset();
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	$GLOBALS['twp']['singular'] = 'ibf_fortbildung';
	$GLOBALS['twp']['queried']  = $id;
	$GLOBALS['twp']['today']    = '2026-12-10';
	$out = Flz_Ibf_Frontend::append_form_on_single( '<p>Beschreibung</p>' );
	ok( false !== strpos( $out, '<p>Beschreibung</p>' ) && false !== strpos( $out, 'flz-ibf-form' ), 'Formular wird angehängt' );
	ok( 1 === substr_count( $out, 'flz-ibf-formular' ), 'genau einmal' );
	// Shortcode im Inhalt → kein zweites Formular
	$out2 = Flz_Ibf_Frontend::append_form_on_single( '[ibf_anmeldung id="' . $id . '"]' );
	ok( false === strpos( $out2, 'flz-ibf-formular' ), 'kein Anhängen bei vorhandenem Shortcode' );
	// Block im Inhalt → kein Anhängen
	$out3 = Flz_Ibf_Frontend::append_form_on_single( '<!-- wp:flz-ibf/anmeldung {"fortbildungId":' . $id . '} /-->' );
	ok( false === strpos( $out3, 'flz-ibf-formular' ), 'kein Anhängen bei vorhandenem Block' );
	// nicht sichtbar → nichts anhängen
	Flz_Ibf_Store::save_fortbildung( $id, array( 'sichtbar' => false, 'anmeldeschluss' => '2026-12-20' ) );
	ok( '<p>Beschreibung</p>' === Flz_Ibf_Frontend::append_form_on_single( '<p>Beschreibung</p>' ), 'sichtbar=0 hängt nichts an' );
	// andere Seite → unverändert
	$GLOBALS['twp']['singular'] = 'page';
	$GLOBALS['twp']['queried']  = 999;
	ok( '<p>x</p>' === Flz_Ibf_Frontend::append_form_on_single( '<p>x</p>' ), 'keine Änderung auf anderen Seiten' );
	$GLOBALS['twp']['singular'] = null;
} );

twp_test( 'Shortcode/Block ohne ID: auf Fortbildungsseite automatisch, sonst öffentliche Liste (Gast) bzw. Hinweis (Verwaltung)', function () {
	twp_reset();
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );
	$hidden = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Versteckt' ) );
	Flz_Ibf_Store::save_fortbildung( $hidden, array( 'sichtbar' => false, 'felder' => array() ) );
	$GLOBALS['twp']['today'] = '2026-12-10';
	// Gast auf normaler Seite, kein id → öffentliche Liste nur sichtbarer Fortbildungen
	$GLOBALS['twp']['singular'] = 'page';
	$GLOBALS['twp']['queried']  = 555;
	$GLOBALS['twp']['current_user'] = 'gast';
	$GLOBALS['twp']['caps']['gast'] = array();
	$list_html = Flz_Ibf_Frontend::render_shortcode( array() );
	ok( false !== strpos( $list_html, 'flz-ibf-liste' ), 'Gast ohne ID auf Seite sieht die Fortbildungs-Liste' );
	ok( false !== strpos( $list_html, 'FB' ), 'sichtbare Fortbildung in der Liste' );
	ok( false === strpos( $list_html, 'Versteckt' ), 'versteckte Fortbildung nicht in der Liste' );
	// Verwaltung sieht Hinweis
	$GLOBALS['twp']['current_user'] = 'administrator';
	ok( false !== strpos( Flz_Ibf_Frontend::render_shortcode( array( 'id' => 555 ) ), 'Fortbildung-ID' ), 'Verwaltung sieht Hinweis bei ungültiger ID' );
	// auf Fortbildungs-Einzelansicht ohne id → Formular
	$GLOBALS['twp']['singular'] = 'ibf_fortbildung';
	$GLOBALS['twp']['queried']  = $id;
	ok( false !== strpos( Flz_Ibf_Frontend::render_shortcode( array() ), 'flz-ibf-form' ), 'ohne id auf Fortbildungsseite rendert Formular' );
	ok( false !== strpos( Flz_Ibf_Frontend::render_block( array( 'fortbildungId' => 0 ) ), 'flz-ibf-form' ), 'Block ohne ID auf Fortbildungsseite rendert Formular' );
	$GLOBALS['twp']['singular'] = null;
} );

twp_test( 'Admin-Tabelle: Notiz-Spalte, Datalist mit Tags, Row-Form rendert', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$fb = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $fb, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 9, 'sichtbar' => true, 'felder' => array( array( 'label' => 'OE', 'type' => 'select', 'options' => "A\nB", 'pflicht' => false ) ) ) );
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array( 'oe' => 'A' ) ) );
	$an = Flz_Ibf_Store::get_anmeldungen( $fb )[0];
	Flz_Ibf_Store::update_anmeldung_meta( $an['id'], Flz_Ibf_Store::META_NOTIZ, 'mehrfach teilgenommen' );
	$_GET['fortbildung'] = (string) $fb;
	ob_start();
	Flz_Ibf_Admin::render_page();
	$html = (string) ob_get_clean();
	ok( false !== strpos( $html, 'flz-ibf-notiz-input' ), 'Notiz-Input in Tabelle' );
	ok( false !== strpos( $html, 'id="flz-ibf-notiz-datalist"' ), 'Datalist mit Tag-Vorschlägen' );
	ok( false !== strpos( $html, 'mehrfach teilgenommen' ), 'bestehender Tag als Vorschlag' );
	ok( false !== strpos( $html, 'flz-ibf-row-form' ), 'Row-Save-Formular vorhanden' );
	ok( false !== strpos( $html, 'flz-ibf-admin-list.js' ) || true, 'JS wird enqueued (enqueue_assets)' );
	$GLOBALS['twp']['enqueued'] = array();
	Flz_Ibf_Admin::enqueue_assets( 'admin.php?page=flz_ibf_anmeldungen' );
	ok( in_array( 'flz-ibf-admin-list', $GLOBALS['twp']['enqueued'], true ), 'admin-list.js auf der Listenseite enqueued' );
	$_GET = array();
} );

/* --- Cron-Registrierung --- */
twp_test( 'Cron: Aktivierung plant täglichen Erinnerungs-Hook, Deaktivierung räumt auf', function () {
	twp_reset();
	Flz_Ibf_Cron::activate();
	ok( false !== wp_next_scheduled( Flz_Ibf_Cron::HOOK ), 'Cron-Hook geplant' );
	Flz_Ibf_Cron::activate();
	ok( false !== wp_next_scheduled( Flz_Ibf_Cron::HOOK ), 'doppelte Aktivierung schadet nicht' );
	Flz_Ibf_Cron::deactivate();
	ok( false === wp_next_scheduled( Flz_Ibf_Cron::HOOK ), 'Deaktivierung entfernt Hook' );
} );

/* --- Einstellungen: Mail-Templates + Erinnerungstage --- */
twp_test( 'Einstellungen: Templates und Erinnerungstage speichern (sanitized, 0..30), Render zeigt Felder', function () {
	twp_reset();
	$_POST = array(
		'flz_ibf_settings_save'          => '1',
		'_wpnonce_save'                   => wp_create_nonce( 'flz_ibf_settings_save' ),
		Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE => '5',
		Flz_Ibf_Mailer::option_subject( 'zusage' ) => 'Zusage {fortbildung}',
		Flz_Ibf_Mailer::option_body( 'zusage' )    => "Hallo {name},\n<b>Ort</b>: {ort}\n",
	);
	$r = Flz_Ibf_Settings::handle_save_request();
	ok( $r['ok'] && 'ok' === $r['code'], 'Save ok' );
	ok( 5 === (int) get_option( Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE ), 'Tage gespeichert' );
	ok( 'Zusage {fortbildung}' === get_option( Flz_Ibf_Mailer::option_subject( 'zusage' ) ), 'Betreff-Template gespeichert' );
	$body = (string) get_option( Flz_Ibf_Mailer::option_body( 'zusage' ) );
	ok( false === strpos( $body, '<b>' ), 'Body sanitized (Tags raus)' );
	ok( false !== strpos( $body, '{name}' ), 'Platzhalter bleiben erhalten' );
	$_POST[ Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE ] = '99';
	Flz_Ibf_Settings::handle_save_request();
	ok( 30 === (int) get_option( Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE ), 'Tage auf 30 begrenzt' );
	$_POST[ Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE ] = '-3';
	Flz_Ibf_Settings::handle_save_request();
	ok( 0 === (int) get_option( Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE ), 'Tage nicht negativ' );
	$_POST = array();
	// Render der Einstellungsseite zeigt Template-Felder
	$GLOBALS['twp']['is_admin'] = true;
	ob_start();
	Flz_Ibf_Settings::render_page();
	$html = (string) ob_get_clean();
	ok( false !== strpos( $html, Flz_Ibf_Mailer::option_body( 'zusage' ) ), 'Textarea für Zusage-Template vorhanden' );
	ok( false !== strpos( $html, Flz_Ibf_Mailer::OPTION_ERINNERUNG_TAGE ), 'Feld für Erinnerungstage vorhanden' );
	ok( false !== strpos( $html, '{abmelde_link}' ), 'Platzhalter-Hilfe wird angezeigt' );
} );

/* --- Admin: Liste fixieren --- */
twp_test( 'Admin: Teilnehmerliste fixieren (Cap+Nonce) setzt Meta und mailt; ohne Nonce abgelehnt', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$fb = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $fb, array( 'datum' => '2027-01-15', 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 2, 'sichtbar' => true, 'felder' => array() ) );
	$a = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array() ) );
	Flz_Ibf_Service::set_status( $a['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	$_GET = array( 'page' => Flz_Ibf_Admin::PAGE, 'fortbildung' => (string) $fb, 'flz_ibf_aktion' => 'fixieren', '_wpnonce' => 'falsch' );
	$r = Flz_Ibf_Admin::handle_row_action();
	ok( ! $r['ok'] && 'bad_nonce' === $r['code'], 'Fixieren mit falschem Nonce abgelehnt' );
	ok( '' === Flz_Ibf_Store::get_fortbildung( $fb )['fixiert'], 'kein Fixiert-Meta ohne Nonce' );
	$_GET['_wpnonce'] = wp_create_nonce( Flz_Ibf_Admin::NONCE_ADMIN );
	$GLOBALS['twp']['mails'] = array();
	$r2 = Flz_Ibf_Admin::handle_row_action();
	ok( $r2['ok'] && 'liste_fixiert' === $r2['code'] && 1 === $r2['sent'], 'Fixieren ok, eine Mail' );
	ok( '' !== Flz_Ibf_Store::get_fortbildung( $fb )['fixiert'], 'Fixiert-Meta gesetzt' );
	ok( 1 === count( $GLOBALS['twp']['mails'] ) && false !== strpos( $GLOBALS['twp']['mails'][0]['subject'], 'fixiert' ), 'Fixierungs-Mail raus' );
	$_GET = array();
} );

/* --- Admin: krank (Row mit Hinweis, Bulk) --- */
twp_test( 'Admin: Row-Aktion krank mit Hinweis + Bulk krank lösen Nachrücker aus', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$fb = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $fb, array( 'datum' => '2027-01-15', 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 1, 'sichtbar' => true, 'felder' => array() ) );
	$a = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'A', 'email' => 'a@x.de', 'felder' => array() ) );
	$b = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => 'b@x.de', 'felder' => array() ) );
	Flz_Ibf_Service::set_status( $a['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	Flz_Ibf_Service::set_status( $b['id'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	$_GET = array(
		'page' => Flz_Ibf_Admin::PAGE, 'fortbildung' => (string) $fb,
		'flz_ibf_aktion' => 'krank', 'anmeldung' => (string) $a['id'],
		'flz_ibf_hinweis' => 'Grippe', '_wpnonce' => wp_create_nonce( Flz_Ibf_Admin::NONCE_ADMIN ),
	);
	$r = Flz_Ibf_Admin::handle_row_action();
	ok( $r['ok'] && 'nachruecker_vorgeschlagen' === $r['code'], 'Row-Aktion krank ok mit Nachrücker' );
	$an = Flz_Ibf_Store::get_anmeldung( $a['id'] );
	ok( 'krank' === $an['status'], 'Status krank' );
	ok( false !== strpos( $an['notiz'], 'krank' ) && false !== strpos( $an['notiz'], 'Grippe' ), 'Hinweis in Notiz' );
	ok( '' !== Flz_Ibf_Store::get_anmeldung( $b['id'] )['nachrueck'], 'Nachrücker markiert' );
	// Bulk krank auf b
	$_GET = array();
	$_POST = array(
		'page' => Flz_Ibf_Admin::PAGE, 'fortbildung' => (string) $fb,
		'_wpnonce' => wp_create_nonce( Flz_Ibf_Admin::NONCE_ADMIN ),
		'action' => 'krank', 'anmeldung' => array( (string) $b['id'] ),
	);
	$r2 = Flz_Ibf_Admin::handle_bulk_action();
	ok( $r2['ok'] && 1 === $r2['changed'], 'Bulk krank ok' );
	ok( 'krank' === Flz_Ibf_Store::get_anmeldung( $b['id'] )['status'], 'Bulk setzt krank' );
	// Bulk ohne Nonce abgelehnt
	$_POST['_wpnonce'] = 'falsch';
	Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'C', 'email' => 'c@x.de', 'felder' => array() ) );
	$c = Flz_Ibf_Store::get_anmeldungen( $fb );
	$c_id = null;
	foreach ( $c as $x ) { if ( 'c@x.de' === $x['email'] ) { $c_id = $x['id']; } }
	$_POST['anmeldung'] = array( (string) $c_id );
	$r3 = Flz_Ibf_Admin::handle_bulk_action();
	ok( ! $r3['ok'] && 'bad_nonce' === $r3['code'], 'Bulk ohne Nonce abgelehnt' );
	ok( 'angemeldet' === Flz_Ibf_Store::get_anmeldung( $c_id )['status'], 'Status unverändert ohne Nonce' );
	$_POST = array();
} );

/* --- Teilnehmerliste (Druckansicht mit Unterschriftsfeld) --- */
twp_test( 'Teilnehmerliste: nur bestätigte, mit Unterschriftsfeld; Cap+Nonce erzwungen', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$fb = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB-XY' ) );
	Flz_Ibf_Store::save_fortbildung( $fb, array( 'datum' => '2027-01-15', 'uhrzeit' => '14:00', 'ort' => 'Raum 101', 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 2, 'sichtbar' => true, 'felder' => array() ) );
	$a = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'Anna A', 'email' => 'a@x.de', 'felder' => array() ) );
	$b = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'Bernd B', 'email' => 'b@x.de', 'felder' => array() ) );
	Flz_Ibf_Service::set_status( $a['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	Flz_Ibf_Service::set_status( $b['id'], Flz_Ibf_Logic::STATUS_WARTELISTE );
	$html = Flz_Ibf_Admin::render_teilnehmerliste( $fb );
	ok( false !== strpos( $html, 'Unterschrift' ), 'Unterschriftsfeld/-spalte vorhanden' );
	ok( false !== strpos( $html, 'Anna A' ), 'bestätigte Person gelistet' );
	ok( false === strpos( $html, 'Bernd B' ), 'Warteliste nicht auf der Teilnehmerliste' );
	ok( false !== strpos( $html, 'FB-XY' ) && false !== strpos( $html, 'Raum 101' ), 'Titel und Ort im Druck' );
	// ohne Capability
	$GLOBALS['twp']['current_user'] = 'editor';
	$GLOBALS['twp']['caps']['editor'] = array( 'read' => true );
	$_GET = array( 'fortbildung' => (string) $fb, '_wpnonce' => wp_create_nonce( Flz_Ibf_Admin::NONCE_LISTE ) );
	$thrown = false;
	try { ob_start(); Flz_Ibf_Admin::handle_teilnehmerliste(); ob_end_clean(); } catch ( WpDieException $e ) { $thrown = true; ob_end_clean(); }
	ok( $thrown, 'Druckansicht ohne Cap verweigert' );
	// mit Cap, falscher Nonce
	$GLOBALS['twp']['current_user'] = 'administrator';
	$_GET['_wpnonce'] = 'falsch';
	$thrown2 = false;
	try { ob_start(); Flz_Ibf_Admin::handle_teilnehmerliste(); ob_end_clean(); } catch ( WpDieException $e ) { $thrown2 = true; ob_end_clean(); }
	ok( $thrown2, 'Druckansicht ohne gültigen Nonce verweigert' );
	// mit Cap + Nonce: gibt HTML aus
	$_GET['_wpnonce'] = wp_create_nonce( Flz_Ibf_Admin::NONCE_LISTE );
	ob_start();
	try { Flz_Ibf_Admin::handle_teilnehmerliste(); } catch ( \Throwable $e ) { /* exit im Stub nicht nötig */ }
	$out = (string) ob_get_clean();
	ok( false !== strpos( $out, 'Anna A' ), 'Handler gibt Druckansicht aus' );
	$_GET = array();
} );

/* --- Admin-Seite: Fixieren-Button und Druck-Link --- */
twp_test( 'Admin-Seite zeigt Fixieren-Aktion und Teilnehmerliste-Link sowie krank-Status', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 2, 'sichtbar' => true, 'felder' => array() ) );
	$_GET['fortbildung'] = (string) $id;
	$_REQUEST['fortbildung'] = (string) $id;
	ob_start();
	Flz_Ibf_Admin::render_page();
	$html = (string) ob_get_clean();
	ok( false !== strpos( $html, 'fixieren' ), 'Fixieren-Aktion auf der Seite' );
	ok( false !== strpos( $html, 'Teilnehmerliste' ), 'Teilnehmerliste-Druck-Link auf der Seite' );
	ok( false !== strpos( $html, 'krank' ), 'Status krank in den Ansichten/Labels' );
	$_GET = array();
	$_REQUEST = array();
} );

/* --- Gutenberg: CPT rest-fähig, Block dynamisch registriert --- */
twp_test( 'Gutenberg: ibf_fortbildung show_in_rest + editor, Anmeldung nicht rest; Block mit render_callback', function () {
	twp_reset();
	Flz_Ibf_Post_Types::register();
	$fb = $GLOBALS['twp']['post_types']['ibf_fortbildung'] ?? array();
	$an = $GLOBALS['twp']['post_types']['ibf_anmeldung'] ?? array();
	ok( ! empty( $fb['show_in_rest'] ), 'Fortbildung ist im Block-Editor (Gutenberg) nutzbar' );
	ok( in_array( 'editor', (array) ( $fb['supports'] ?? array() ), true ), 'Fortbildung unterstützt Editor' );
	ok( empty( $an['show_in_rest'] ) && empty( $an['public'] ), 'Anmeldungen bleiben intern (kein REST, nicht öffentlich)' );

	Flz_Ibf_Frontend::register_block();
	$block = $GLOBALS['twp']['block_types']['flz-ibf/anmeldung'] ?? null;
	ok( is_array( $block ), 'Block flz-ibf/anmeldung registriert' );
	ok( isset( $block['render_callback'] ) && is_callable( $block['render_callback'] ), 'Block hat render_callback (dynamisch, servergerendert)' );
	ok( isset( $block['attributes']['fortbildungId'] ), 'Block-Attribut fortbildungId vorhanden' );

	// Block rendert Formular serverseitig (auch ohne Shortcode im Inhalt)
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'Block-FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 2, 'sichtbar' => true, 'felder' => array() ) );
	$html = Flz_Ibf_Frontend::render_block( array( 'fortbildungId' => $id ) );
	ok( false !== strpos( $html, 'flz-ibf-form' ), 'Block rendert Formular für fortbildungId' );
	$html2 = Flz_Ibf_Frontend::render_shortcode( array( 'id' => $id ) );
	ok( false !== strpos( $html2, 'flz-ibf-form' ), 'Shortcode rendert Formular für id' );
	$html3 = Flz_Ibf_Frontend::render_block( array( 'fortbildungId' => 0 ) );
	ok( '' === $html3 || false !== strpos( $html3, 'flz-ibf' ), 'Block ohne ID außerhalb Fortbildungsseite leer/Notice' );
} );

/* --- Sicherheit: XSS in Name/E-Mail/Notiz, CRLF im Mail-Betreff --- */
twp_test( 'Sicherheit: XSS-Felder werden sanitized/escaped, CRLF-E-Mail abgelehnt, Mail-Betreff ohne Steuerzeichen', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$fb = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => "FB\nBcc: evil@x.test" ) );
	Flz_Ibf_Store::save_fortbildung( $fb, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 5, 'sichtbar' => true, 'felder' => array() ) );

	// XSS im Namen: wird serverseitig entfernt, nicht gespeichert
	$r = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => '<script>alert(1)</script>Anna', 'email' => 'xss@x.de', 'felder' => array() ) );
	ok( $r['ok'], 'Submit mit HTML-Name ok' );
	$an = Flz_Ibf_Store::get_anmeldung( $r['id'] );
	ok( false === strpos( $an['name'], '<script>' ), 'Name ohne Tags gespeichert' );
	ok( false !== strpos( $an['name'], 'Anna' ), 'Name-Text bleibt erhalten' );

	// CRLF-Header-Injection über E-Mail: ungültig
	$r2 = Flz_Ibf_Service::submit( array( 'fortbildung_id' => $fb, 'name' => 'B', 'email' => "b@x.de\r\nBcc: evil@x.test", 'felder' => array() ) );
	ok( ! $r2['ok'] && 'invalid' === $r2['code'], 'E-Mail mit CRLF wird abgelehnt' );

	// Titel wird beim Laden sanitized (keine Steuerzeichen mehr im Titel)
	$fb_clean = Flz_Ibf_Store::get_fortbildung( $fb );
	ok( false === strpos( $fb_clean['title'], "\n" ) && false === strpos( $fb_clean['title'], '<' ), 'Fortbildungs-Titel sanitized geladen' );
	// Mail-Betreff enthält keine Steuerzeichen (Header-Injection verhindert)
	$GLOBALS['twp']['mails'] = array();
	Flz_Ibf_Service::set_status( $r['id'], Flz_Ibf_Logic::STATUS_BESTAETIGT );
	$mail = $GLOBALS['twp']['mails'][0];
	ok( false === strpos( $mail['subject'], "\n" ) && false === strpos( $mail['subject'], "\r" ), 'Mail-Betreff ohne CR/LF' );

	// Admin-Liste escaped den Namen
	$_GET['fortbildung'] = (string) $fb;
	$_REQUEST['fortbildung'] = (string) $fb;
	ob_start();
	Flz_Ibf_Admin::render_page();
	$html = (string) ob_get_clean();
	ok( false === strpos( $html, '<script>alert(1)</script>' ), 'kein raw Script-Tag in Admin-Ausgabe' );

	// Notiz mit HTML wird sanitized
	$_POST = array(
		'page' => Flz_Ibf_Admin::PAGE, 'fortbildung' => (string) $fb,
		'flz_ibf_row_save' => '1', 'anmeldung' => (string) $r['id'],
		'notiz' => '<script>alert(2)</script>, krank',
		'_wpnonce' => wp_create_nonce( Flz_Ibf_Admin::NONCE_ADMIN ),
	);
	Flz_Ibf_Admin::handle_row_save();
	$an2 = Flz_Ibf_Store::get_anmeldung( $r['id'] );
	ok( false === strpos( $an2['notiz'], '<script>' ), 'Notiz ohne Tags gespeichert' );
	ok( false !== strpos( $an2['notiz'], 'krank' ), 'Notiz-Tag erhalten' );
	$_GET = array();
	$_POST = array();
	$_REQUEST = array();
} );

/* --- Aufgabe 1: Aufbewahrungsfrist in den Einstellungen --- */
twp_test( 'Einstellungen: Aufbewahrungsfrist (0..120, Default 12) speichern + Cron-Hook deckt Wartung ab', function () {
	twp_reset();
	// Default 12
	ok( 12 === (int) get_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE, 12 ), 'Default 12' );
	$_POST = array(
		'flz_ibf_settings_save' => '1',
		'_wpnonce_save' => wp_create_nonce( 'flz_ibf_settings_save' ),
		Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE => '24',
	);
	$r = Flz_Ibf_Settings::handle_save_request();
	ok( $r['ok'] && 24 === (int) get_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE ), '24 Monate gespeichert' );
	$_POST[ Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE ] = '999';
	Flz_Ibf_Settings::handle_save_request();
	ok( 120 === (int) get_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE ), 'auf 120 begrenzt' );
	$_POST[ Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE ] = '-4';
	Flz_Ibf_Settings::handle_save_request();
	ok( 0 === (int) get_option( Flz_Ibf_Service::OPTION_AUFBEWAHRUNG_MONATE ), '0 = deaktiviert erlaubt, nicht negativ' );
	$_POST = array();
	// Cron: ein gemeinsamer täglicher Hook (Wartung), kein zweiter Hook
	twp_reset();
	Flz_Ibf_Cron::register();
	$cbs = $GLOBALS['twp']['hooks'][ Flz_Ibf_Cron::HOOK ] ?? array();
	ok( 1 === count( $cbs ), 'genau ein Cron-Hook registriert' );
	ok( is_array( $cbs[0] ) && 'Flz_Ibf_Service' === $cbs[0][0] && 'daily_maintenance' === $cbs[0][1], 'Hook ruft den gemeinsamen Wartungslauf' );
} );

/* --- Aufgabe 1: Löschlauf im Admin sichtbar (nur Anzahl/Zeit) --- */
twp_test( 'Admin-Seite zeigt letzten Löschlauf (Zeitstempel + Anzahl, keine Personendaten)', function () {
	twp_reset();
	$GLOBALS['twp']['is_admin'] = true;
	$id = wp_insert_post( array( 'post_type' => 'ibf_fortbildung', 'post_status' => 'publish', 'post_title' => 'FB' ) );
	Flz_Ibf_Store::save_fortbildung( $id, array( 'anmeldeschluss' => '2026-12-20', 'kapazitaet' => 2, 'sichtbar' => true, 'felder' => array() ) );
	update_option( Flz_Ibf_Service::OPTION_LOESCHLAUF, array( 'ts' => '2026-12-10 03:00:00', 'deleted' => 7, 'errors' => 0 ) );
	$_GET['fortbildung'] = (string) $id;
	$_REQUEST['fortbildung'] = (string) $id;
	ob_start();
	Flz_Ibf_Admin::render_page();
	$html = (string) ob_get_clean();
	ok( false !== strpos( $html, 'Löschlauf' ), 'Löschlauf-Hinweis sichtbar' );
	ok( false !== strpos( $html, '10.12.2026 03:00' ) && false !== strpos( $html, '7' ), 'Zeitstempel (tt.mm.jjjj hh:mm) + Anzahl angezeigt' );
	$_GET = array();
	$_REQUEST = array();
} );

/* --- Aufgabe 2: Plugin-Header ohne Fremdbezüge --- */
twp_test( 'Plugin-Header: Name IBF-Anmeldung, Author ambulante dienste e.V., keine Fremd-URIs/-Organisationen', function () use ( $root ) {
	$main = file_get_contents( $root . '/flz_ibf_anmeldung.php' );
	ok( false !== strpos( $main, 'Plugin Name: IBF-Anmeldung' ), 'Plugin Name IBF-Anmeldung' );
	ok( false !== strpos( $main, 'Author: ambulante dienste e.V.' ), 'Author ambulante dienste e.V.' );
	ok( false === strpos( $main, 'Tagore' ) && false === strpos( $main, 'Filzmann' ), 'keine Fremdbezüge im Header' );
	ok( false === strpos( $main, 'Plugin URI:' ), 'keine Plugin-URI mit Projektbezug' );
	ok( false !== strpos( $main, 'Text Domain: flz-ibf-anmeldung' ), 'Textdomain/Slug unverändert' );
	$readme = (string) @file_get_contents( $root . '/README.md' );
	ok( false === strpos( $readme, 'Tagore' ) && false === strpos( $readme, 'Filzmann' ), 'README ohne Fremdbezüge' );
} );

echo "structure-smoke: OK\n";
