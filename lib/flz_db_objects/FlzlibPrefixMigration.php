<?php

defined( 'ABSPATH' ) || exit;

/**
 * Einmalige, idempotente Präfix-Migration persistenter WordPress-Artefakte.
 *
 * Fachplugins und Themes, deren Slug sich geändert hat, räumen damit ihre
 * Options-, Cron-, Tabellen-, Rollen- und Theme-Mods-Namen von einem alten
 * auf ein neues Präfix um. Der Lauf ist über eine Flag-Option genau einmal
 * geschützt und durch Existenzprüfungen schadfrei wiederholbar.
 *
 * Abschnitte werden einzeln gewählt, weil nicht jede Komponente alle Arten
 * persistenter Daten besitzt (z. B. Themes ohne eigene Tabellen).
 */
final class FlzlibPrefixMigration {

	public const SECTION_OPTIONS    = 'options';
	public const SECTION_CRON       = 'cron';
	public const SECTION_TABLES     = 'tables';
	public const SECTION_ROLES      = 'roles';
	public const SECTION_THEME_MODS = 'theme_mods';

	public function __construct(
		private readonly string $old_prefix,
		private readonly string $new_prefix,
		private readonly string $flag_option,
	) {
	}

	/**
	 * Ob die Migration bereits gelaufen ist.
	 */
	public function is_done(): bool {
		return (bool) get_option( $this->flag_option, false );
	}

	/**
	 * Führt die gewählten Abschnitte aus und setzt anschließend die Flag-Option.
	 *
	 * @param array<int,string> $sections Aus FlzlibPrefixMigration::SECTION_*-Konstanten.
	 */
	public function run( array $sections = array( self::SECTION_OPTIONS, self::SECTION_CRON, self::SECTION_TABLES, self::SECTION_ROLES, self::SECTION_THEME_MODS ) ): void {
		if ( $this->is_done() ) {
			return;
		}
		if ( empty( $GLOBALS['wpdb'] ) ) {
			return; // Test-/CLI-Kontext ohne Datenbank.
		}
		foreach ( $sections as $section ) {
			match ( $section ) {
				self::SECTION_OPTIONS    => $this->migrate_options(),
				self::SECTION_CRON       => $this->migrate_cron_hooks(),
				self::SECTION_TABLES     => $this->migrate_tables(),
				self::SECTION_ROLES      => $this->migrate_roles_and_user_caps(),
				self::SECTION_THEME_MODS => $this->migrate_theme_mods(),
				default                  => throw new InvalidArgumentException( 'Unbekannter Migrationsabschnitt: ' . (string) $section ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- interne Exception-Meldung, keine UI-Ausgabe.
			};
		}
		update_option( $this->flag_option, true, false );
	}

	/**
	 * Benennt einen Namen um, falls er mit dem alten Präfix beginnt.
	 */
	public function renamed( string $name ): string {
		return str_starts_with( $name, $this->old_prefix )
			? $this->new_prefix . substr( $name, strlen( $this->old_prefix ) )
			: $name;
	}

	/**
	 * Optionen: old_prefix% -> new_prefix% (bestehende Zieloptionen gewinnen).
	 */
	public function migrate_options(): void {
		global $wpdb;
		$like = $wpdb->esc_like( $this->old_prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration: LIKE-Pattern per esc_like, Wert per prepare.
		$old_options = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM ' . $wpdb->options . ' WHERE option_name LIKE %s', $like ) );
		if ( ! is_array( $old_options ) ) {
			return;
		}
		foreach ( $old_options as $old_name ) {
			$new_name = $this->renamed( $old_name );
			if ( null !== get_option( $new_name, null ) ) {
				delete_option( $old_name );
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: Autoload-Wert auslesen.
			$autoload = $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM ' . $wpdb->options . ' WHERE option_name = %s', $old_name ) );
			update_option( $new_name, get_option( $old_name ), (string) $autoload );
			delete_option( $old_name );
		}
	}

	/**
	 * Cron-Hooks: Hook-Namen mit altem Präfix umbenennen.
	 */
	public function migrate_cron_hooks(): void {
		$crons = get_option( 'cron' );
		if ( ! is_array( $crons ) ) {
			return;
		}
		$changed = false;
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( array_keys( $hooks ) as $hook ) {
				if ( str_starts_with( $hook, $this->old_prefix ) ) {
					$crons[ $timestamp ][ $this->renamed( $hook ) ] = $hooks[ $hook ];
					unset( $crons[ $timestamp ][ $hook ] );
					$changed = true;
				}
			}
		}
		if ( $changed ) {
			update_option( 'cron', $crons );
		}
	}

	/**
	 * Tabellen: {$prefix}old_prefix% -> {$prefix}new_prefix% (RENAME TABLE).
	 *
	 * @throws RuntimeException Wenn eine Tabelle nicht umbenannt werden kann.
	 */
	public function migrate_tables(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: SHOW TABLES mit LIKE-Pattern.
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $this->old_prefix ) . '%' ) );
		if ( ! is_array( $tables ) ) {
			return;
		}
		foreach ( $tables as $old_table ) {
			$new_table = $wpdb->prefix . $this->renamed( substr( $old_table, strlen( $wpdb->prefix ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: Existenzprüfung per SHOW TABLES.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new_table ) ) );
			if ( null !== $exists ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: DDL auf validierten Tabellennamen.
			if ( false === $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old_table, $new_table ) ) ) {
				throw new RuntimeException( 'Die Legacy-Tabelle ' . $old_table . ' konnte nicht umbenannt werden.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- interne Exception-Meldung, keine UI-Ausgabe.
			}
		}
	}

	/**
	 * Rollen und User-Meta: Rollenslugs und Capability-Namen in der
	 * user_roles-Option sowie in den {prefix}capabilities-User-Meta umbenennen.
	 */
	public function migrate_roles_and_user_caps(): void {
		global $wpdb;
		$roles_option = $wpdb->prefix . 'user_roles';
		$roles        = get_option( $roles_option );
		if ( is_array( $roles ) ) {
			$changed = false;
			$renamed = array();
			foreach ( $roles as $role_slug => $role ) {
				$new_slug = $this->renamed( $role_slug );
				if ( is_array( $role ) && isset( $role['capabilities'] ) && is_array( $role['capabilities'] ) ) {
					$caps = array();
					foreach ( $role['capabilities'] as $cap => $granted ) {
						$new_cap     = $this->renamed( (string) $cap );
						$caps[ $new_cap ] = $granted;
						if ( $new_cap !== $cap ) {
							$changed = true;
						}
					}
					$role['capabilities'] = $caps;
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

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- einmalige Migration: meta_value lesen auf festem meta_key (capabilities).
		$user_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT umeta_id, meta_value FROM ' . $wpdb->usermeta . ' WHERE meta_key = %s', $wpdb->prefix . 'capabilities' ) );
		if ( ! is_array( $user_rows ) ) {
			return;
		}
		foreach ( $user_rows as $user_row ) {
			$caps = maybe_unserialize( $user_row->meta_value );
			if ( ! is_array( $caps ) ) {
				continue;
			}
			$changed  = false;
			$new_caps = array();
			foreach ( $caps as $role_slug => $granted ) {
				$new_slug          = $this->renamed( (string) $role_slug );
				$new_caps[ $new_slug ] = $granted;
				if ( $new_slug !== $role_slug ) {
					$changed = true;
				}
			}
			if ( $changed ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- einmalige Migration: Update auf umeta_id, meta_value ist der serialisierte Capabilities-Wert.
				$wpdb->update( $wpdb->usermeta, array( 'meta_value' => maybe_serialize( $new_caps ) ), array( 'umeta_id' => (int) $user_row->umeta_id ) );
			}
		}
	}

	/**
	 * Theme-Mods: Mod-Keys mit altem Präfix in theme_mods_<stylesheet> umbenennen.
	 */
	public function migrate_theme_mods(): void {
		$mods_option = 'theme_mods_' . get_stylesheet();
		$mods        = get_option( $mods_option );
		if ( ! is_array( $mods ) ) {
			return;
		}
		$changed = false;
		$renamed = array();
		foreach ( $mods as $key => $value ) {
			$new_key        = $this->renamed( (string) $key );
			$renamed[ $new_key ] = $value;
			if ( $new_key !== $key ) {
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( $mods_option, $renamed );
		}
	}
}
