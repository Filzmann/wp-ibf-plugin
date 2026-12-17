<?php
/**
 * Uninstall-Smoke: uninstall.php muss ALLE Sync-/Health-Optionen entfernen
 * (inkl. flz_ibf_sync_secret, health, events_seen, logs, test/initial result,
 * notice, nc_url, retention, gekoppelt) und den Health-Cron-Hook abmelden.
 *
 * Negativtest: sammelt alle Option-Namen aus dem Plugin-Code und prüft, dass
 * uninstall.php für jeden davon delete_option() aufruft.
 *
 * @package flz_ibf_anmeldung
 */

require __DIR__ . '/bootstrap-stubs.php';

use function twp_assert as ok;

$root = dirname( __DIR__ );

twp_test( 'uninstall.php entfernt ALLE flz_ibf_sync_*- und flz_ibf_health*-Optionen', function () use ( $root ) {
	// Alle Option-Namen, die im Plugin-Code (außer Tests) als Stringliterale
	// mit flz_ibf_sync_ bzw. flz_ibf_health vorkommen.
	$rii = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	$options = array();
	$non_options = array();
	foreach ( $rii as $file ) {
		$p = $file->getPathname();
		if ( '.php' !== substr( $p, -4 ) ) { continue; }
		if ( false !== strpos( $p, '/tests/' ) || false !== strpos( $p, '/vendor/' ) || false !== strpos( $p, '/.git/' ) ) { continue; }
		$code = (string) file_get_contents( $p );
		// Nonce-/Hook-/Schedule-Konstanten sind keine Optionen.
		if ( preg_match_all( "/const\\s+(?:NONCE|HOOK|SCHEDULE)_[A-Z_]+\\s*=\\s*'(flz_ibf_[a-z_]+)'/", $code, $m ) ) {
			foreach ( $m[1] as $skip ) {
				$non_options[ $skip ] = true;
			}
		}
		if ( preg_match_all( "/'(flz_ibf_sync_[a-z_]+|flz_ibf_health[a-z_]*)'/", $code, $m ) ) {
			foreach ( $m[1] as $opt ) {
				$options[ $opt ] = true;
			}
		}
	}
	foreach ( array_keys( $non_options ) as $skip ) {
		unset( $options[ $skip ] );
	}
	unset( $options['flz_ibf_health_cron'], $options['flz_ibf_health'], $options['flz_ibf_sync_'] );
	ok( count( $options ) >= 10, 'mindestens 10 Sync-/Health-Optionen im Code gefunden (' . count( $options ) . ')' );

	$uninstall = (string) file_get_contents( $root . '/uninstall.php' );
	foreach ( array_keys( $options ) as $opt ) {
		ok( false !== strpos( $uninstall, "'" . $opt . "'" ), "uninstall.php löscht Option '$opt' nicht" );
	}
} );

twp_test( 'uninstall.php meldet Health-Cron-Hook ab und behält WP_UNINSTALL_PLUGIN-Guard', function () use ( $root ) {
	$uninstall = (string) file_get_contents( $root . '/uninstall.php' );
	ok( false !== strpos( $uninstall, "WP_UNINSTALL_PLUGIN" ), 'WP_UNINSTALL_PLUGIN-Guard vorhanden' );
	ok( false !== strpos( $uninstall, "wp_clear_scheduled_hook( 'flz_ibf_health_cron' )" ), 'Health-Cron-Hook flz_ibf_health_cron wird abgemeldet' );
	ok( false !== strpos( $uninstall, "wp_clear_scheduled_hook( 'flz_ibf_erinnerung_cron' )" ), 'Erinnerungs-Cron bleibt abgemeldet' );
} );
