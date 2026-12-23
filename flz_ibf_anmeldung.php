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
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

// Vendored Shared-Libraries (flzlib_db_objects, flzlib_ui_components) aus lib/ laden,
// sofern nicht bereits eine andere Kopie aktiv ist. Self-contained: kein
// Requires-Plugins-Header nötig, die Slugs werden nie im Verzeichnis freigegeben.
require_once __DIR__ . '/lib/loader.php';

const FLZIBF_MIN_DB_OBJECTS_VERSION = '2.1.0';
const FLZIBF_MIN_UI_COMPONENTS_VERSION = '0.2.0';

/**
 * Sind die Shared-Libraries in ausreichender Version aktiv?
 */
function flzibf_dependencies_available(): bool {
	return defined( 'FLZLIB_DB_OBJECTS_VERSION' )
		&& version_compare( FLZLIB_DB_OBJECTS_VERSION, FLZIBF_MIN_DB_OBJECTS_VERSION, '>=' )
		&& class_exists( 'flzlib_db_objects\\FlzlibDbObject' )
		&& defined( 'FLZLIB_UI_COMPONENTS_VERSION' )
		&& version_compare( FLZLIB_UI_COMPONENTS_VERSION, FLZIBF_MIN_UI_COMPONENTS_VERSION, '>=' )
		&& function_exists( 'flzlib_ui' );
}

/**
 * Admin-Hinweis, wenn die Shared-Libraries fehlen oder zu alt sind.
 */
function flzibf_dependency_notice(): void {
	echo '<div class="notice notice-error"><p>'
		. esc_html__( 'IBF-Anmeldung benötigt aktuelle, aktive Versionen von flzlib_db_objects und flzlib_ui_components. Das Plugin wurde nicht gestartet.', 'flz-ibf-anmeldung' )
		. '</p></div>';
}

defined( 'FLZIBF_ANMELDUNG_VERSION' ) || define( 'FLZIBF_ANMELDUNG_VERSION', '0.1.0' );
defined( 'FLZIBF_ANMELDUNG_FILE' ) || define( 'FLZIBF_ANMELDUNG_FILE', __FILE__ );
defined( 'FLZIBF_ANMELDUNG_DIR' ) || define( 'FLZIBF_ANMELDUNG_DIR', plugin_dir_path( __FILE__ ) );

require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-logic.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-store.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-mailer.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-service.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-csv.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-capabilities.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-post-types.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-settings.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-frontend.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-admin.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-privacy.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-cron.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-plugin.php';

register_activation_hook( __FILE__, array( 'Flzibf_Capabilities', 'activate' ) );
register_activation_hook( __FILE__, array( 'Flzibf_Cron', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Flzibf_Capabilities', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'Flzibf_Cron', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Flzibf_Plugin', 'boot' ) );

// IBF-WP-Sync (Vertrag ibf-wp-sync-v1, kanonisch in flzbqplanung/docs/ibf-wp-sync-v1.md):
// eigene, additive Erweiterung — keine bestehenden Hooks verändert.
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-sync-signing.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-termine.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-sync-client.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-sync.php';
require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-sync-rest.php';
add_action( 'plugins_loaded', array( 'Flzibf_Sync', 'register' ), 20 );
register_activation_hook( __FILE__, array( 'Flzibf_Sync', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Flzibf_Sync', 'deactivate' ) );
