<?php
/**
 * Bootstrap-Koordinator: verdrahtet alle Komponenten.
 *
 * @package flzibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registriert Hooks der Komponenten schlank.
 */
final class Flzibf_Plugin {

	/**
	 * Wird bei plugins_loaded ausgeführt.
	 */

	/**
	 * Benennt einmalig und idempotent alle persistenten Legacy-Identifier
	 * (flzibf_* / flzibf_* / _flzibf_*) auf das neue Präfix flzibf_* um:
	 * Optionen, Cron-Hooks, Post-Types, Meta-Keys und den Shortcode im
	 * Beitrags-Content. Über ein Flag genau ein Lauf; durch Existenzprüfungen
	 * ist ein abgebrochener Lauf schadfrei wiederholbar.
	 */
	public static function migrate_legacy_prefix(): void {
		if ( empty( $GLOBALS['wpdb'] ) ) {
			return; // Test-/CLI-Kontext ohne Datenbank.
		}
		global $wpdb;

		// Optionen, Cron-Hooks, Rollen/Capabilities: flz_ibf_* und ibf_* -> flzibf_*
		// (zentral in flz_db_objects). Ohne aktives Shared-Plugin bleiben die Flags
			// aus und der Lauf wiederholt sich schadfrei beim naechsten Laden.
		if ( class_exists( 'FlzlibPrefixMigration' ) ) {
			foreach ( array(
				array( 'flz_ibf_', 'flzibf_legacy_flz_ibf_migrated' ),
				array( 'ibf_', 'flzibf_legacy_ibf_migrated' ),
			) as $pair ) {
				( new FlzlibPrefixMigration( $pair[0], 'flzibf_', $pair[1] ) )
					->run( array( FlzlibPrefixMigration::SECTION_OPTIONS, FlzlibPrefixMigration::SECTION_CRON, FlzlibPrefixMigration::SECTION_ROLES ) );
			}
		}

		if ( (bool) get_option( 'flzibf_legacy_data_migrated', false ) ) {
			return;
		}

		// Post-Types: flz_ibf_fortbildung/flz_ibf_anmeldung -> flzibf_* (wp_posts.post_type)
		foreach ( array( 'flz_ibf_fortbildung' => 'flzibf_fortbildung', 'flz_ibf_anmeldung' => 'flzibf_anmeldung' ) as $old_cpt => $new_cpt ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: post_type-Werte sind interne Konstanten.
			$wpdb->update( $wpdb->posts, array( 'post_type' => $new_cpt ), array( 'post_type' => $old_cpt ) );
		}
		// Nach dem Post-Type-Rename einmalig Rewrite-Regeln neu aufbauen.
		flush_rewrite_rules();

		// Meta-Keys: _flz_ibf_* -> _flzibf_* (wp_postmeta.meta_key)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: LIKE auf meta_key.
		$old_meta = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM " . $wpdb->postmeta . " WHERE meta_key LIKE %s", $wpdb->esc_like( '_flz_ibf_' ) . '%' ) );
		if ( is_array( $old_meta ) ) {
			foreach ( $old_meta as $old_key ) {
				$new_key = '_flzibf_' . substr( $old_key, strlen( '_flz_ibf_' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- einmalige Migration auf indiziertem meta_key; Werte sind interne Konstanten.
				$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new_key ), array( 'meta_key' => $old_key ) );
			}
		}

		// Shortcode im Beitrags-Content: [flz_ibf_anmeldung] -> [flzibf_anmeldung]
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: REPLACE auf post_content mit vorbereiteten Konstanten.
		$wpdb->query( $wpdb->prepare(
			"UPDATE " . $wpdb->posts . " SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
			'[flz_ibf_anmeldung]', '[flzibf_anmeldung]', '%[flz_ibf_anmeldung]%'
		) );

		update_option( 'flzibf_legacy_data_migrated', true, false );
	}

	public static function boot(): void {
		self::migrate_legacy_prefix();
		if ( ! flzibf_dependencies_available() ) {
			add_action( 'admin_notices', 'flzibf_dependency_notice' );
			return;
		}
		// Uebersetzungen laedt WordPress >= 4.6 automatisch aus wp-content/languages/plugins/ (wordpress.org-Hosting).

		add_action( 'init', array( 'Flzibf_Post_Types', 'register' ) );

		Flzibf_Frontend::register();
		Flzibf_Privacy::register();
		Flzibf_Cron::register();

		// Absender für alle wp_mail()-Aufrufe des Plugins.
		add_filter( 'wp_mail_from', array( 'Flzibf_Mailer', 'filter_from_email' ) );
		add_filter( 'wp_mail_from_name', array( 'Flzibf_Mailer', 'filter_from_name' ) );

		// Bearbeiten/Löschen der IBF-Posts an flzibf_verwaltung binden.
		add_filter( 'map_meta_cap', array( 'Flzibf_Capabilities', 'map_meta_cap' ), 10, 4 );

		if ( is_admin() ) {
			Flzibf_Admin::register();
			Flzibf_Settings::register();
		}
	}
}
