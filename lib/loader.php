<?php
/**
 * Vendored Shared-Libraries dieses Fachplugins (flz_ibf_anmeldung).
 *
 * Lädt flz_db_objects und flz_ui_components aus lib/, sofern nicht bereits eine
 * andere Kopie aktiv ist (Standalone-Plugin oder anderes Fachplugin). Die
 * Bibliotheken sind dual-use und deklarieren nur beim ersten Laden Klassen,
 * Funktionen und Hooks. Kanonische Quellen: repositories/flz_db_objects und
 * repositories/flz_ui_components. Dieser Inhalt wird ausschließlich durch
 * scripts/sync-vendored-libs regeneriert — nicht manuell editieren.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'FLZLIB_DB_OBJECTS_VERSION' ) ) {
	define( 'FLZLIB_DB_OBJECTS_EMBEDDED', true );
	require_once __DIR__ . '/flz_db_objects/flz_db_objects.php';
}

if ( ! defined( 'FLZLIB_UI_COMPONENTS_VERSION' ) ) {
	define( 'FLZLIB_UI_COMPONENTS_EMBEDDED', true );
	// Asset-URL vorab definieren: plugins_url() mit dem Plugin-Hauptfile als
	// Anker (WP_PLUGIN_DIR/<Consumer-Verzeichnis>/<Hauptfile>), nicht mit __FILE__
	// des Loaders — so bleibt die URL korrekt bei Symlink-Installationen (DDEV-Dev,
	// __DIR__ zeigt auf den Realpath) und bei der Installation aus dem
	// wordpress.org-ZIP, wo das Plugin unter dem Hyphen-Slug liegt.
	if ( ! defined( 'FLZLIB_UI_COMPONENTS_URL' ) ) {
		define( 'FLZLIB_UI_COMPONENTS_URL', plugins_url( 'lib/flz_ui_components/', ( defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : dirname( __DIR__, 2 ) ) . '/' . basename( dirname( __DIR__ ) ) . '/flz_ibf_anmeldung.php' ) );
	}
	require_once __DIR__ . '/flz_ui_components/flz_ui_components.php';
}
