<?php

defined( 'ABSPATH' ) || exit;

final class Flzibf_Sync_Core
{
	const OPTION_RETENTION_TAGE = 'flzibf_sync_retention_tage';
	const OPTION_PSEUDO_LOG     = 'flzibf_sync_pseudonymized_log';
	const OPTION_PURGE_LOG      = 'flzibf_sync_purge_log';
	const DEFAULT_RETENTION     = 30;
	const NONCE_SYNC            = 'flzibf_sync_save';
	const NONCE_INITIAL         = 'flzibf_sync_initial';
	const NONCE_TEST            = 'flzibf_sync_test';
	const NONCE_TERMINE_CSV     = 'flzibf_termine_csv';
	const NONCE_TERMINE_META    = 'flzibf_termine_meta';
	const HOOK_HEALTH           = 'flzibf_health_cron';
	const SCHEDULE_HEALTH       = 'flzibf_health';
	const LOCK_HEALTH           = 'flzibf_health_lock';
	const NONCE_TERMINE_UNDO    = 'flzibf_termine_undo';
	const PAGE_SLUG             = 'flzibf_sync';
	const EVENTS_OPTION         = 'flzibf_sync_events_seen';
	const OPTION_INITIAL_RESULT = 'flzibf_sync_initial_result';
	const OPTION_TEST_RESULT    = 'flzibf_sync_test_result';
	const OPTION_NOTICE         = 'flzibf_sync_notice';


	/**
	 * Unterdrückt den Event-Versand (Echo-Schleife), während ein Event des
	 * Rückkanals (NC→WP) lokal angewendet wird.
	 */
	public static bool $suppress_dispatch = false;


	/**
	 * Eigenes Cron-Schedule für den Healthcheck (alle 5 Minuten).
	 *
	 * @param array<string, array> $schedules
	 * @return array<string, array>
	 */
	public static function filter_cron_schedules( array $schedules ): array {
		$schedules[ self::SCHEDULE_HEALTH ] = array(
			'interval' => 300,
			'display'  => __( 'IBF-Healthcheck (alle 5 Minuten)', 'flz-ibf-anmeldung' ),
		);
		return $schedules;
	}

	/**
	 * Cron-Handler: Healthcheck nur bei aktiver Kopplung ausführen.
	 */
	public static function cron_healthcheck(): void {
		if ( Flzibf_Sync_Client::is_coupled() ) {
			Flzibf_Sync_Client::healthcheck();
		}
	}

	/**
	 * Aktivierung: Health-Cron planen (idempotent).
	 */
	public static function activate(): void {
		if ( ! wp_next_scheduled( self::HOOK_HEALTH ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE_HEALTH, self::HOOK_HEALTH );
		}
	}

	/**
	 * Deaktivierung: Health-Cron entfernen.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK_HEALTH );
	}

	/**
	 * admin_init-Fallback: Event nachziehen, wenn es fehlt (z. B. nach einem
	 * Upgrade, das vor diesem Feature installiert wurde).
	 */
	public static function ensure_health_cron(): void {
		if ( Flzibf_Sync_Client::is_coupled() && ! wp_next_scheduled( self::HOOK_HEALTH ) ) {
			wp_schedule_event( time() + 60, self::SCHEDULE_HEALTH, self::HOOK_HEALTH );
		}
	}

	/**
	 * Ist das öffentliche Formular aktuell offen (Koppelungsmodus beachtet)?
	 *
	 * Bei aktiver Kopplung und stale Health-Status wird ein Lazy-Healthcheck
	 * ausgeführt, bevor das Formular fälschlich als geschlossen gilt (z. B.
	 * wenn WP-Cron nicht läuft oder lange kein Admin-Request kam).
	 */
	public static function formular_offen(): bool {
		if ( ! Flzibf_Sync_Client::is_coupled() ) {
			return true;
		}
		if ( Flzibf_Sync_Client::health_fresh() ) {
			return true;
		}
		return self::lazy_healthcheck();
	}

	/**
	 * Lazy-Healthcheck mit kurzem Timeout und Transient-Lock gegen
	 * Doppel-Requests. Liefert nach erfolgreichem Check sofort true.
	 */
	public static function lazy_healthcheck(): bool {
		if ( get_transient( self::LOCK_HEALTH ) ) {
			// Ein anderer Request prüft gerade — gespeicherten Stand werten.
			return Flzibf_Sync_Client::health_fresh();
		}
		set_transient( self::LOCK_HEALTH, 1, 10 );
		$ok = Flzibf_Sync_Client::healthcheck();
		delete_transient( self::LOCK_HEALTH );
		return $ok && Flzibf_Sync_Client::health_fresh();
	}

	/**
	 * save_post: Events für Fortbildungen/Anmeldungen dispatchen.
	 */
	public static function on_save_post( int $post_id ): void {
		if ( self::$suppress_dispatch ) {
			return; // Rückkanal wird gerade lokal angewendet — kein Echo.
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$type = get_post_type( $post_id );
		if ( Flzibf_Store::CPT_FORTBILDUNG === $type ) {
			$payload = self::payload_fortbildung( $post_id );
			if ( null !== $payload ) {
				self::dispatch( self::created_or_updated( 'fb', $post_id, 'fortbildung' ), $payload );
			}
			return;
		}
		if ( Flzibf_Store::CPT_ANMELDUNG === $type ) {
			$payload = self::payload_anmeldung( $post_id );
			if ( null !== $payload ) {
				self::dispatch( self::created_or_updated( 'an', $post_id, 'anmeldung' ), $payload );
			}
		}
	}

	/**
	 * delete_post: Lösch-Events dispatchen.
	 */
	public static function on_delete_post( int $post_id ): void {
		if ( self::$suppress_dispatch ) {
			return; // Rückkanal wird gerade lokal angewendet — kein Echo.
		}
		$type = get_post_type( $post_id );
		if ( Flzibf_Store::CPT_FORTBILDUNG === $type ) {
			self::dispatch( 'fortbildung.deleted', array( 'wp_post_id' => $post_id ) );
			return;
		}
		if ( Flzibf_Store::CPT_ANMELDUNG === $type ) {
			self::dispatch( 'anmeldung.deleted', array( 'wp_anmeldung_id' => $post_id ) );
		}
	}

	/**
	 * created vs. updated anhand eines Transient-Markers bestimmen.
	 */
	private static function created_or_updated( string $prefix, int $post_id, string $entity ): string {
		$key = 'flzibf_sync_' . $prefix . '_created_' . $post_id;
		if ( get_transient( $key ) ) {
			return $entity . '.updated';
		}
		set_transient( $key, 1, 86400 );
		return $entity . '.created';
	}

	/**
	 * Event signiert an NC senden (nur im Koppelungsmodus; best effort).
	 */
	public static function dispatch( string $event, array $payload ): void {
		if ( ! Flzibf_Sync_Client::is_coupled() ) {
			return;
		}
		Flzibf_Sync_Client::send_event( $event, $payload );
	}

	/**
	 * Änderungszeitpunkt eines Posts als UTC-Unix-Timestamp (post_modified_gmt).
	 * post_modified ist site-lokal und darf nicht direkt mit UTC-Events
	 * verglichen werden (LWW-Zeitzonen-Bug).
	 */
	public static function post_modified_utc( $post ): int {
		if ( is_object( $post ) ) {
			if ( ! empty( $post->post_modified_gmt ) ) {
				$ts = strtotime( (string) $post->post_modified_gmt . ' UTC' );
				if ( false !== $ts ) {
					return $ts;
				}
			}
			if ( ! empty( $post->post_modified ) ) {
				$ts = strtotime( (string) $post->post_modified . ' UTC' );
				if ( false !== $ts ) {
					return $ts;
				}
			}
		}
		return time();
	}

	/**
	 * Fortbildungs-Payload (Vertrag §4.1) inkl. Terminblöcke.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function payload_fortbildung( int $post_id ): ?array {
		$fb = Flzibf_Store::get_fortbildung( $post_id );
		if ( ! $fb ) {
			return null;
		}
		$post = get_post( $post_id );
		return array(
			'wp_post_id'       => $post_id,
			'title'            => $fb['title'],
			'kurzbeschreibung' => (string) ( $post->post_content ?? '' ),
			'zielgruppe'       => $fb['zielgruppe'],
			'ort'            => $fb['ort'],
			'kapazitaet'     => $fb['kapazitaet'],
			'anmeldeschluss' => $fb['anmeldeschluss'],
			'sichtbar'       => (bool) $fb['sichtbar'],
			'kategorie'      => (string) ( $fb['kategorie'] ?? '' ),
			'farbe'          => (string) ( $fb['farbe'] ?? '' ),
			'felder'         => array_values( $fb['felder'] ),
			'termine'        => Flzibf_Termine::get( $post_id ),
			'updated_at'     => gmdate( 'c', self::post_modified_utc( $post ) ),
		);
	}

	/**
	 * Anmeldungs-Payload (Vertrag §4.2).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function payload_anmeldung( int $anmeldung_id ): ?array {
		$an = Flzibf_Store::get_anmeldung( $anmeldung_id );
		if ( ! $an ) {
			return null;
		}
		$post = get_post( $anmeldung_id );
		return array(
			'wp_anmeldung_id' => $anmeldung_id,
			'wp_post_id'      => (int) $an['fortbildung_id'],
			'name'            => $an['name'],
			'email'           => $an['email'],
			'status'          => $an['status'],
			'felder'          => $an['felder'],
			'notiz'           => $an['notiz'],
			'created_at'      => gmdate( 'c', strtotime( (string) $an['created'] ) ),
			'updated_at'      => gmdate( 'c', self::post_modified_utc( $post ) ),
		);
	}

	/**
	 * Vollabzug aller Fortbildungen + Anmeldungen (sync.initial, Vertrag §4.3).
	 *
	 * @return array<string, array>
	 */
	public static function full_payload(): array {
		$fortbildungen = array();
		foreach ( Flzibf_Store::all_fortbildungen() as $fb ) {
			$payload = self::payload_fortbildung( (int) $fb['id'] );
			if ( null !== $payload ) {
				$fortbildungen[] = $payload;
			}
		}
		$anmeldungen = array();
		$q           = new WP_Query(
			array(
				'post_type'      => Flzibf_Store::CPT_ANMELDUNG,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $q->posts as $id ) {
			$payload = self::payload_anmeldung( (int) $id );
			if ( null !== $payload ) {
				// Orphan-Anmeldungen (Fortbildung gelöscht) nicht mitsenden.
				$fb_post = get_post( (int) $payload['wp_post_id'] );
				if ( ! $fb_post || Flzibf_Store::CPT_FORTBILDUNG !== $fb_post->post_type ) {
					continue;
				}
				$anmeldungen[] = $payload;
			}
		}
		return array(
			'fortbildungen' => $fortbildungen,
			'anmeldungen'   => $anmeldungen,
		);
	}

	/**
	 * Initialen Vollabgleich (sync.initial) an NC senden.
	 *
	 * @return array{ok: bool, code: string, http: int, fortbildungen: int, anmeldungen: int}
	 */
	public static function push_initial(): array {
		Flzibf_Termine::migrate_all();
		$payload = self::full_payload();
		$result  = Flzibf_Sync_Client::send_event( 'sync.initial', $payload );
		$result['fortbildungen'] = count( $payload['fortbildungen'] );
		$result['anmeldungen']   = count( $payload['anmeldungen'] );
		return $result;
	}

	/**
	 * ACK der NC: personenbezogene Daten der Anmeldung pseudonymisieren
	 * (WP hält nur noch die pseudonyme Referenz = WP-ID + Status).
	 */
	public static function ack_anmeldung( int $wp_anmeldung_id ): bool {
		$an = Flzibf_Store::get_anmeldung( $wp_anmeldung_id );
		if ( ! $an ) {
			return false;
		}
		return self::pseudonymize_anmeldung( $wp_anmeldung_id, 'ack' );
	}

	/**
	 * Personenbezogene Felder einer Anmeldung entfernen (Pseudonymisierung).
	 * Log enthält nur WP-ID + Zeitstempel, keine PB-Daten.
	 */
	public static function pseudonymize_anmeldung( int $anmeldung_id, string $grund ): bool {
		$an = Flzibf_Store::get_anmeldung( $anmeldung_id );
		if ( ! $an ) {
			return false;
		}
		foreach ( array( Flzibf_Store::META_NAME, Flzibf_Store::META_EMAIL, Flzibf_Store::META_FELDER, Flzibf_Store::META_NOTIZ, Flzibf_Store::META_TOKEN, Flzibf_Store::META_NACHRUECK ) as $key ) {
			delete_post_meta( $anmeldung_id, $key );
		}
		foreach ( (array) $an['felder'] as $feld_key => $value ) {
			delete_post_meta( $anmeldung_id, Flzibf_Store::feld_meta_key( (string) $feld_key ) );
		}
		self::append_log( self::OPTION_PSEUDO_LOG, array( 'id' => $anmeldung_id, 'grund' => $grund, 'at' => gmdate( 'c' ) ) );
		return true;
	}

	/**
	 * Pufferfrist: personenbezogene Daten in WP löschen, die älter als die
	 * konfigurierte Frist (Default 30 Tage) sind. Unbegrenzte Aufbewahrung
	 * ist unzulässig. Liefert Anzahl gelöschter Datensätze.
	 */
	public static function purge_pb_older_than_retention(): int {
		if ( ! Flzibf_Sync_Client::is_coupled() ) {
			return 0;
		}
		$tage   = self::retention_tage();
		$cutoff = strtotime( '-' . $tage . ' days' );
		$count  = 0;
		$q      = new WP_Query(
			array(
				'post_type'      => Flzibf_Store::CPT_ANMELDUNG,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $q->posts as $id ) {
			$id  = (int) $id;
			$an  = Flzibf_Store::get_anmeldung( $id );
			if ( ! $an || '' === (string) $an['email'] ) {
				continue; // bereits pseudonymisiert.
			}
			if ( strtotime( (string) $an['created'] ) < $cutoff ) {
				if ( self::pseudonymize_anmeldung( $id, 'pufferfrist' ) ) {
					$count++;
				}
			}
		}
		if ( $count > 0 ) {
			self::append_log( self::OPTION_PURGE_LOG, array( 'anzahl' => $count, 'frist_tage' => $tage, 'at' => gmdate( 'c' ) ) );
		}
		return $count;
	}

	/**
	 * Konfigurierte Pufferfrist in Tagen (1..90, Default 30).
	 */
	public static function retention_tage(): int {
		$tage = (int) get_option( self::OPTION_RETENTION_TAGE, self::DEFAULT_RETENTION );
		if ( $tage < 1 ) {
			$tage = 1;
		}
		if ( $tage > 90 ) {
			$tage = 90;
		}
		return $tage;
	}

	/**
	 * Log anhängen (max. 500 Einträge, keine PB-Daten).
	 */
	private static function append_log( string $option, array $entry ): void {
		$log   = get_option( $option, array() );
		$log[] = $entry;
		if ( count( $log ) > 500 ) {
			$log = array_slice( $log, -500 );
		}
		update_option( $option, $log );
	}

	/**
	 * Tägliche Wartung: Healthcheck + Pufferfrist + Terminblock-Migration.
	 */
	public static function daily_maintenance(): void {
		if ( Flzibf_Sync_Client::is_coupled() ) {
			Flzibf_Sync_Client::healthcheck();
			self::purge_pb_older_than_retention();
		}
		Flzibf_Termine::migrate_all();
	}

	/**
	 * Formular-Guard: bei aktiver Kopplung und nicht bestandenem Healthcheck
	 * wird die Anmeldung abgelehnt (Formular ist geschlossen).
	 */
	public static function guard_submit(): void {
		if ( ! self::formular_offen() ) {
			wp_die( esc_html__( 'Die Anmeldung ist derzeit nicht möglich, da die zentrale Verarbeitung (Nextcloud) vorübergehend nicht erreichbar ist. Bitte versuchen Sie es später erneut.', 'flz-ibf-anmeldung' ) );
		}
	}

	/**
	 * Shortcode-Ausgabe ersetzen, wenn das Formular wegen NC-Ausfall geschlossen ist.
	 *
	 * @param mixed $output
	 * @param mixed $tag
	 * @param mixed $attr
	 * @param mixed $m
	 * @return mixed
	 */
	public static function filter_shortcode_output( $output, $tag, $attr, $m ) {
		if ( 'flzibf_anmeldung' !== $tag ) {
			return $output;
		}
		return Flzibf_Sync_Admin::maybe_closed( $output );
	}

	/**
	 * Block-Ausgabe ersetzen, wenn das Formular wegen NC-Ausfall geschlossen ist.
	 *
	 * @param mixed $block_content
	 * @return mixed
	 */
	public static function filter_block_output( $block_content ) {
		return Flzibf_Sync_Admin::maybe_closed( $block_content );
	}

	/**
	 * @param mixed $output
	 * @return mixed
	 */
}
