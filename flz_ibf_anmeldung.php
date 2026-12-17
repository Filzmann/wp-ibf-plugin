<?php
/**
 * Plugin Name: IBF-Anmeldung
 * Description: Verwaltung innerbetrieblicher Fortbildungen mit öffentlicher Anmeldung ohne Login, Warteliste, Auswahlmodus nach dem Anmeldeschluss, konfigurierbaren Mail-Templates, Aufbewahrungsfrist mit automatischer Löschung und CSV-Export. Keine externen Dienste, keine Composer-Abhängigkeiten.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: ambulante dienste e.V.
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: flz-ibf-anmeldung
 * Domain Path: /languages
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

// Vendored Shared-Libraries (flzlib_db_objects, flzlib_ui_components) aus lib/ laden,
// sofern nicht bereits eine andere Kopie aktiv ist. Self-contained: kein
// Requires-Plugins-Header nötig, die Slugs werden nie im Verzeichnis freigegeben.
require_once __DIR__ . '/lib/loader.php';

const FLZ_IBF_MIN_DB_OBJECTS_VERSION = '2.1.0';
const FLZ_IBF_MIN_UI_COMPONENTS_VERSION = '0.2.0';

/**
 * Sind die Shared-Libraries in ausreichender Version aktiv?
 */
function flz_ibf_dependencies_available(): bool {
	return defined( 'FLZLIB_DB_OBJECTS_VERSION' )
		&& version_compare( FLZLIB_DB_OBJECTS_VERSION, FLZ_IBF_MIN_DB_OBJECTS_VERSION, '>=' )
		&& class_exists( 'flzlib_db_objects\\FlzlibDbObject' )
		&& defined( 'FLZLIB_UI_COMPONENTS_VERSION' )
		&& version_compare( FLZLIB_UI_COMPONENTS_VERSION, FLZ_IBF_MIN_UI_COMPONENTS_VERSION, '>=' )
		&& function_exists( 'flzlib_ui' );
}

/**
 * Admin-Hinweis, wenn die Shared-Libraries fehlen oder zu alt sind.
 */
function flz_ibf_dependency_notice(): void {
	echo '<div class="notice notice-error"><p>'
		. esc_html__( 'IBF-Anmeldung benötigt aktuelle, aktive Versionen von flzlib_db_objects und flzlib_ui_components. Das Plugin wurde nicht gestartet.', 'flz-ibf-anmeldung' )
		. '</p></div>';
}

defined( 'FLZ_IBF_ANMELDUNG_VERSION' ) || define( 'FLZ_IBF_ANMELDUNG_VERSION', '0.1.0' );
defined( 'FLZ_IBF_ANMELDUNG_FILE' ) || define( 'FLZ_IBF_ANMELDUNG_FILE', __FILE__ );
defined( 'FLZ_IBF_ANMELDUNG_DIR' ) || define( 'FLZ_IBF_ANMELDUNG_DIR', plugin_dir_path( __FILE__ ) );

require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-logic.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-store.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-mailer.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-service.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-csv.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-capabilities.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-post-types.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-settings.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-frontend.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-admin.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-privacy.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-cron.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-plugin.php';

register_activation_hook( __FILE__, array( 'Flz_Ibf_Capabilities', 'activate' ) );
register_activation_hook( __FILE__, array( 'Flz_Ibf_Cron', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Flz_Ibf_Capabilities', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'Flz_Ibf_Cron', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Flz_Ibf_Plugin', 'boot' ) );

// IBF-WP-Sync (Vertrag ibf-wp-sync-v1, kanonisch in flzbqplanung/docs/ibf-wp-sync-v1.md):
// eigene, additive Erweiterung — keine bestehenden Hooks verändert.
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-sync-signing.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-termine.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-sync-client.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-sync.php';
require_once FLZ_IBF_ANMELDUNG_DIR . 'includes/class-flz-ibf-sync-rest.php';
add_action( 'plugins_loaded', array( 'Flz_Ibf_Sync', 'register' ), 20 );
register_activation_hook( __FILE__, array( 'Flz_Ibf_Sync', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Flz_Ibf_Sync', 'deactivate' ) );
