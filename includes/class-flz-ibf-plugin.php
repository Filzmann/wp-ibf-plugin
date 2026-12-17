<?php
/**
 * Bootstrap-Koordinator: verdrahtet alle Komponenten.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registriert Hooks der Komponenten schlank.
 */
final class Flz_Ibf_Plugin {

	/**
	 * Wird bei plugins_loaded ausgeführt.
	 */
	public static function boot(): void {
		if ( ! flz_ibf_dependencies_available() ) {
			add_action( 'admin_notices', 'flz_ibf_dependency_notice' );
			return;
		}
		load_plugin_textdomain( 'flz-ibf-anmeldung', false, dirname( plugin_basename( FLZ_IBF_ANMELDUNG_FILE ) ) . '/languages' );

		add_action( 'init', array( 'Flz_Ibf_Post_Types', 'register' ) );

		Flz_Ibf_Frontend::register();
		Flz_Ibf_Privacy::register();
		Flz_Ibf_Cron::register();

		// Absender für alle wp_mail()-Aufrufe des Plugins.
		add_filter( 'wp_mail_from', array( 'Flz_Ibf_Mailer', 'filter_from_email' ) );
		add_filter( 'wp_mail_from_name', array( 'Flz_Ibf_Mailer', 'filter_from_name' ) );

		// Bearbeiten/Löschen der IBF-Posts an ibf_verwaltung binden.
		add_filter( 'map_meta_cap', array( 'Flz_Ibf_Capabilities', 'map_meta_cap' ), 10, 4 );

		if ( is_admin() ) {
			Flz_Ibf_Admin::register();
			Flz_Ibf_Settings::register();
		}
	}
}
