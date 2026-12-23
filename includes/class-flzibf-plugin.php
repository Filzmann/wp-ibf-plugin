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
final class Flzibf_Plugin {

	/**
	 * Wird bei plugins_loaded ausgeführt.
	 */

	/**
	 * Benennt einmalig und idempotent alle persistenten Legacy-Identifier
	 * (flz_ibf_* / ibf_* / _flz_ibf_*) auf das neue Präfix flzibf_* um:
	 * Optionen, Cron-Hooks, Post-Types, Meta-Keys und den Shortcode im
	 * Beitrags-Content. Über ein Flag genau ein Lauf; durch Existenzprüfungen
	 * ist ein abgebrochener Lauf schadfrei wiederholbar.
	 */
	public static function migrate_legacy_prefix(): void {
		if ( (bool) get_option( 'flzibf_legacy_prefix_migrated', false ) ) {
			return;
		}
		global $wpdb;
		if ( empty( $GLOBALS['wpdb'] ) ) {
			return; // Test-/CLI-Kontext ohne Datenbank.
		}

		// Optionen: flz_ibf_% -> flzibf_%
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: LIKE auf option_name.
		$old_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM " . $wpdb->options . " WHERE option_name LIKE %s", $wpdb->esc_like( 'flz_ibf_' ) . '%' ) );
		if ( is_array( $old_options ) ) {
			foreach ( $old_options as $old_name ) {
				$new_name = 'flzibf_' . substr( $old_name, strlen( 'flz_ibf_' ) );
				if ( null !== get_option( $new_name, null ) ) {
					delete_option( $old_name );
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: Autoload-Wert auslesen.
				$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM " . $wpdb->options . " WHERE option_name = %s", $old_name ) );
				update_option( $new_name, get_option( $old_name ), (string) $autoload );
				delete_option( $old_name );
			}
		}

		// Cron-Hooks: flz_ibf_* -> flzibf_*
		$crons = get_option( 'cron' );
		if ( is_array( $crons ) ) {
			$changed = false;
			foreach ( $crons as $timestamp => $hooks ) {
				if ( ! is_array( $hooks ) ) {
					continue;
				}
				foreach ( array_keys( $hooks ) as $hook ) {
					if ( str_starts_with( $hook, 'flz_ibf_' ) ) {
						$crons[ $timestamp ][ 'flzibf_' . substr( $hook, strlen( 'flz_ibf_' ) ) ] = $hooks[ $hook ];
						unset( $crons[ $timestamp ][ $hook ] );
						$changed = true;
					}
				}
			}
			if ( $changed ) {
				update_option( 'cron', $crons );
			}
		}

		// Post-Types: ibf_fortbildung/ibf_anmeldung -> flzibf_* (wp_posts.post_type)
		foreach ( array( 'ibf_fortbildung' => 'flzibf_fortbildung', 'ibf_anmeldung' => 'flzibf_anmeldung' ) as $old_cpt => $new_cpt ) {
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

		// Shortcode im Beitrags-Content: [ibf_anmeldung] -> [flzibf_anmeldung]
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: REPLACE auf post_content mit vorbereiteten Konstanten.
		$wpdb->query( $wpdb->prepare(
			"UPDATE " . $wpdb->posts . " SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
			'[ibf_anmeldung]', '[flzibf_anmeldung]', '%[ibf_anmeldung]%'
		) );

		// Rolle und Capability: ibf_verwalter/ibf_verwaltung -> flzibf_*
		$roles_option = $wpdb->prefix . 'user_roles';
		$roles = get_option( $roles_option );
		if ( is_array( $roles ) ) {
			$changed = false;
			$renamed = array();
			foreach ( $roles as $role_slug => $role ) {
				$new_slug = 'ibf_verwalter' === $role_slug ? 'flzibf_verwalter' : $role_slug;
				if ( is_array( $role ) && isset( $role['capabilities'] ) && is_array( $role['capabilities'] )
					&& array_key_exists( 'ibf_verwaltung', $role['capabilities'] ) ) {
					$role['capabilities']['flzibf_verwaltung'] = $role['capabilities']['ibf_verwaltung'];
					unset( $role['capabilities']['ibf_verwaltung'] );
				}
				if ( $new_slug !== $role_slug ) {
					$changed = true;
				}
				$renamed[ $new_slug ] = $role;
			}
			if ( $changed ) {
				update_option( $roles_option, $renamed );
			}
		}

		// User-Meta: Rolle ibf_verwalter in {prefix}capabilities umbenennen.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: meta_key ist ein validierter konstanter Name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, meta_value FROM " . $wpdb->usermeta . " WHERE meta_key = %s", $wpdb->prefix . 'capabilities' ) );
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$caps = maybe_unserialize( $row->meta_value );
				if ( ! is_array( $caps ) || ! array_key_exists( 'ibf_verwalter', $caps ) ) {
					continue;
				}
				$caps['flzibf_verwalter'] = $caps['ibf_verwalter'];
				unset( $caps['ibf_verwalter'] );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- einmalige Migration: Update auf umeta_id, meta_value ist der serialisierte Capabilities-Wert.
				$wpdb->update( $wpdb->usermeta, array( 'meta_value' => maybe_serialize( $caps ) ), array( 'umeta_id' => (int) $row->umeta_id ) );
			}
		}

		update_option( 'flzibf_legacy_prefix_migrated', true, false );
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
