<?php
/**
 * Orchestrierung des bidirektionalen IBF-WP-Syncs (Vertrag ibf-wp-sync-v1).
 *
 * - Event-Erzeugung + signierter Versand an NC bei save_post/delete_post von
 *   Fortbildungen und Anmeldungen inkl. Statusänderungen.
 * - Koppelungsmodus: öffentliches Formular schließt/öffnet sich automatisch
 *   anhand des NC-Healthchecks (Schwelle ca. 5 Minuten).
 * - Pseudonymisierung/Löschung der personenbezogenen Daten nach ACK sowie
 *   Pufferfrist (Default 30 Tage) bei NC-Ausfall.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Koordinator des Syncs (Hooks, Koppelungsmodus, Pseudonymisierung).
 */
final class Flzibf_Sync {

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
	 * Hooks registrieren (läuft nach Flzibf_Plugin::boot).
	 */
	public static function register(): void {
		// Event-Versand WP→NC.
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 1 );
		add_action( 'delete_post', array( __CLASS__, 'on_delete_post' ), 20, 1 );

		// Rückkanal NC→WP (signierte REST-Endpunkte).
		add_action( 'rest_api_init', array( 'Flzibf_Sync_Rest', 'register_routes' ) );

		// Koppelungsmodus: Formular schließen/öffnen.
		add_action( 'admin_post_' . Flzibf_Frontend::ACTION_SUBMIT, array( __CLASS__, 'guard_submit' ), 1 );
		add_action( 'admin_post_nopriv_' . Flzibf_Frontend::ACTION_SUBMIT, array( __CLASS__, 'guard_submit' ), 1 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'filter_shortcode_output' ), 10, 4 );
		add_filter( 'render_block_flz-ibf/anmeldung', array( __CLASS__, 'filter_block_output' ), 10, 1 );

		// Healthcheck-Cron: eigenes 5-Minuten-Schedule + Event (Handler prüft
		// selbst, ob gekoppelt ist; geplant wird bei Aktivierung und per
		// admin_init-Fallback, falls das Event fehlt).
		add_filter( 'cron_schedules', array( __CLASS__, 'filter_cron_schedules' ) );
		add_action( self::HOOK_HEALTH, array( __CLASS__, 'cron_healthcheck' ) );

		// Tägliche Wartung: Healthcheck + Pufferfrist (additiv zum bestehenden Cron-Hook).
		add_action( 'flzibf_erinnerung_cron', array( __CLASS__, 'daily_maintenance' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'handle_admin_requests' ) );
			add_action( 'admin_notices', array( __CLASS__, 'render_admin_notices' ) );
			add_action( 'admin_post_flzibf_termine_csv', array( __CLASS__, 'handle_termine_csv' ) );
			add_action( 'admin_post_flzibf_termine_undo', array( __CLASS__, 'handle_termine_undo' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_termine_meta_box' ) );
			add_action( 'save_post_' . Flzibf_Store::CPT_FORTBILDUNG, array( __CLASS__, 'save_termine_meta_box' ), 30, 1 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_termine_admin_assets' ) );
			add_action( 'admin_init', array( __CLASS__, 'ensure_health_cron' ) );
		}
	}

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
		return self::maybe_closed( $output );
	}

	/**
	 * Block-Ausgabe ersetzen, wenn das Formular wegen NC-Ausfall geschlossen ist.
	 *
	 * @param mixed $block_content
	 * @return mixed
	 */
	public static function filter_block_output( $block_content ) {
		return self::maybe_closed( $block_content );
	}

	/**
	 * @param mixed $output
	 * @return mixed
	 */
	private static function maybe_closed( $output ) {
		if ( self::formular_offen() ) {
			return $output;
		}
		return '<p class="flz-ibf-notice flz-ibf-notice-closed">'
			. esc_html__( 'Anmeldung vorübergehend geschlossen: Die zentrale Verarbeitung (Nextcloud) ist derzeit nicht erreichbar.', 'flz-ibf-anmeldung' )
			. '</p>';
	}

	/**
	 * Meta-Box für Terminblöcke (Admin-Eingabe + Anzeige), additiv zum
	 * bestehenden Meta-Box-Handling.
	 */
	public static function add_termine_meta_box(): void {
		add_meta_box(
			'flzibf_termine',
			__( 'Terminblöcke (mehrtägig)', 'flz-ibf-anmeldung' ),
			array( __CLASS__, 'render_termine_meta_box' ),
			Flzibf_Store::CPT_FORTBILDUNG,
			'normal',
			'default'
		);
	}

	/**
	 * Terminblöcke bearbeiten: strukturierte, wiederholbare Zeilen mit je
	 * Datum (date), Beginn und Ende (time), Hinzufügen-/Entfernen-Buttons.
	 * Kanonisches Speicherformat bleibt `_flzibf_termine` (sanitiziertes JSON).
	 *
	 * @param mixed $post
	 */
	public static function render_termine_meta_box( $post ): void {
		$post_id = (int) ( is_object( $post ) ? $post->ID : $post );
		wp_nonce_field( self::NONCE_TERMINE_META, '_wpnonce_termine' );
		$termine = Flzibf_Termine::get( $post_id );
		// Sichtbarer Tastatur-Fokus (WCAG 2.4.7) für alle Bedienelemente der Box.
		echo '<style>.flz-ibf-termin-row input:focus-visible,.flz-ibf-termin-row button:focus-visible,#flz-ibf-termin-add:focus-visible{outline:3px solid #2271b1;outline-offset:2px;}</style>';
		echo '<div id="flz-ibf-termine-box" role="group" aria-label="' . esc_attr__( 'Terminblöcke der Fortbildung', 'flz-ibf-anmeldung' ) . '">';
		echo '<div id="flz-ibf-termin-list">';
		foreach ( $termine as $i => $t ) {
			self::render_termin_row( (int) $i, $t, false );
		}
		echo '</div>';
		// Vorlage für per JS hinzugefügte Zeilen (Platzhalter __INDEX__).
		echo '<template id="flz-ibf-termin-template">';
		self::render_termin_row( '__INDEX__', array( 'datum' => '', 'beginn' => '', 'ende' => '' ), true );
		echo '</template>';
		echo '<p><button type="button" id="flz-ibf-termin-add" class="button">' . esc_html__( 'Terminblock hinzufügen', 'flz-ibf-anmeldung' ) . '</button></p>';
		echo '</div>';
		$prev = (string) get_post_meta( $post_id, Flzibf_Termine::META_TERMINE_PREV, true );
		if ( '' !== $prev ) {
			echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flzibf_termine_undo&post_id=' . $post_id ), self::NONCE_TERMINE_UNDO ) ) . '">' . esc_html__( 'Änderung rückgängig machen', 'flz-ibf-anmeldung' ) . '</a></p>';
		}
		echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flzibf_termine_csv&post_id=' . $post_id ), self::NONCE_TERMINE_CSV ) ) . '">' . esc_html__( 'Terminblöcke als CSV exportieren', 'flz-ibf-anmeldung' ) . '</a></p>';
	}

	/**
	 * Eine Terminblock-Zeile rendern (Datum/ Beginn/ Ende + Entfernen-Button).
	 *
	 * @param int|string $index     Zeilenindex oder __INDEX__ in der Vorlage.
	 * @param array      $t         Terminblock (datum/beginn/ende).
	 * @param bool       $in_template true innerhalb des <template>.
	 */
	private static function render_termin_row( $index, array $t, bool $in_template ): void {
		$base  = 'flzibf_termine_rows[' . $index . ']';
		$label = sprintf(
			/* translators: %s = Nummer des Terminblocks, 1-basiert. */
			esc_html__( 'Terminblock %s', 'flz-ibf-anmeldung' ),
			is_int( $index ) ? (string) ( $index + 1 ) : '#'
		);
		echo '<fieldset class="flz-ibf-termin-row" aria-label="' . esc_attr( $label ) . '"' . ( $in_template ? ' data-template="1"' : '' ) . ' style="display:flex;gap:.5em;align-items:flex-end;flex-wrap:wrap;margin:0 0 .5em;">';
		echo '<span><label>' . esc_html__( 'Datum', 'flz-ibf-anmeldung' ) . '<br><input type="date" name="' . esc_attr( $base . '[datum]' ) . '" placeholder="tt.mm.jjjj" value="' . esc_attr( $t['datum'] ) . '" required></label></span>';
		echo '<span><label>' . esc_html__( 'Beginn', 'flz-ibf-anmeldung' ) . '<br><input type="time" name="' . esc_attr( $base . '[beginn]' ) . '" value="' . esc_attr( $t['beginn'] ) . '" required></label></span>';
		echo '<span><label>' . esc_html__( 'Ende', 'flz-ibf-anmeldung' ) . '<br><input type="time" name="' . esc_attr( $base . '[ende]' ) . '" value="' . esc_attr( $t['ende'] ) . '" required></label></span>';
		// translators: %s: fortlaufende Nummer des Terminblocks (1-basiert) bzw. # für die Vorlage.
		echo '<span><button type="button" class="button flz-ibf-termin-remove" aria-label="' . esc_attr( sprintf( esc_html__( 'Terminblock %s entfernen', 'flz-ibf-anmeldung' ), is_int( $index ) ? (string) ( $index + 1 ) : '#' ) ) . '">' . esc_html__( 'Entfernen', 'flz-ibf-anmeldung' ) . '</button></span>';
		echo '</fieldset>';
	}

	/**
	 * Terminblöcke aus der Meta-Box speichern (Capability + Nonce, serverseitig
	 * validiert und sanitized; Undo-Puffer). Strukturierte Zeilen
	 * (flzibf_termine_rows) haben Vorrang vor dem Legacy-Textarea-Format.
	 */
	public static function save_termine_meta_box( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce_termine'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_termine'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_TERMINE_META ) ) {
			return;
		}
		if ( isset( $_POST['flzibf_termine_rows'] ) && is_array( $_POST['flzibf_termine_rows'] ) ) {
			// Strukturierte UI: validieren (Beginn < Ende) + sanitizen + Undo-Puffer.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Zeilen-Array wird von Flzibf_Termine::parse_rows strukturvalidiert.
			Flzibf_Termine::save_with_undo( $post_id, Flzibf_Termine::parse_rows( wp_unslash( $_POST['flzibf_termine_rows'] ) ) );
			return;
		}
		// Legacy-Fallback: Textarea "JJJJ-MM-TT HH:MM-HH:MM" zeilenweise.
		$raw     = isset( $_POST['flzibf_termine_input'] ) ? sanitize_text_field( wp_unslash( $_POST['flzibf_termine_input'] ) ) : '';
		$termine = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2})\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $line, $m ) ) {
				$termine[] = array(
					'datum'  => $m[1],
					'beginn' => $m[2],
					'ende'   => $m[3],
				);
			}
		}
		Flzibf_Termine::save_with_undo( $post_id, $termine );
	}

	/**
	 * Undo der Terminblöcke (admin-post, Nonce + Capability): stellt den
	 * zuletzt gespeicherten Vorzustand aus `_flzibf_termine_prev` wieder her.
	 */
	public static function handle_termine_undo(): void {
		$post_id = absint( wp_unslash( $_GET['post_id'] ?? 0 ) );
		check_admin_referer( self::NONCE_TERMINE_UNDO );
		if ( $post_id > 0 && current_user_can( Flzibf_Capabilities::CAP ) && Flzibf_Store::CPT_FORTBILDUNG === get_post_type( $post_id ) ) {
			Flzibf_Termine::undo( $post_id );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . $post_id . '&action=edit' ) );
		if ( defined( 'FLZIBF_TESTS' ) ) {
			return; // Test-Stub: kein exit.
		}
		exit;
	}

	/**
	 * Admin-JS für die strukturierte Terminblock-Eingabe nur auf den
	 * Bearbeitungsseiten der Fortbildungen laden.
	 *
	 * @param string $hook Aktueller Admin-Screen-Hook.
	 */
	public static function enqueue_termine_admin_assets( string $hook ): void {
		$relevant = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		if ( $relevant && 'post.php' === $hook ) {
			$post_id = absint( wp_unslash( $_GET['post'] ?? 0 ) );
			$relevant = $post_id > 0 && Flzibf_Store::CPT_FORTBILDUNG === get_post_type( $post_id );
		}
		if ( ! $relevant ) {
			return;
		}
		wp_enqueue_script( 'flz-ibf-termine-admin', plugins_url( '/assets/js/termine-admin.js', FLZIBF_ANMELDUNG_FILE ), array(), FLZIBF_ANMELDUNG_VERSION, true );
	}

	/**
	 * Admin-Menü: Sync-Seite unter dem Fortbildungs-Menü.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG,
			__( 'WP↔NC Sync', 'flz-ibf-anmeldung' ),
			__( 'WP↔NC Sync', 'flz-ibf-anmeldung' ),
			Flzibf_Capabilities::CAP,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Admin-Requests verarbeiten (Settings speichern, Vollabgleich auslösen).
	 */
	public static function handle_admin_requests(): void {
		// POST-Aktionen nur mit gueltiger Nonce anfassen; die Handler
		// verifizieren die Nonce erneut vor jeder Schreibaktion.
		if ( 'POST' === ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
			$nonce = isset( $_POST['_wpnonce_sync'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_sync'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, self::NONCE_SYNC ) ) {
				return;
			}
		}
		if ( ! empty( $_POST['flzibf_sync_save'] ) ) {
			self::handle_save_request();
		}
		if ( ! empty( $_POST['flzibf_sync_initial'] ) ) {
			self::handle_initial_request();
		}
		if ( ! empty( $_POST['flzibf_sync_test'] ) ) {
			self::handle_test_request();
		}
	}

	/**
	 * Admin-Notice setzen (wird von render_admin_notices einmalig ausgegeben).
	 *
	 * @param array{type: string, text: string} $notice
	 */
	public static function set_notice( array $notice ): void {
		update_option( self::OPTION_NOTICE, $notice );
	}

	/**
	 * admin_notices: gespeicherte Sync-Notice einmalig ausgeben und entfernen.
	 */
	public static function render_admin_notices(): void {
		$notice = get_option( self::OPTION_NOTICE, array() );
		if ( ! is_array( $notice ) || empty( $notice['type'] ) || empty( $notice['text'] ) ) {
			return;
		}
		delete_option( self::OPTION_NOTICE );
		$map   = array( 'success' => 'notice-success', 'error' => 'notice-error' );
		$class = $map[ $notice['type'] ] ?? 'notice-info';
		printf(
			'<div class="notice %s is-dismissible"><p>%s</p></div>',
			esc_attr( $class ),
			esc_html( (string) $notice['text'] )
		);
	}

	/**
	 * Sync-Einstellungen speichern (Capability flzibf_verwaltung + Nonce).
	 */
	public static function handle_save_request(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce_sync'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_sync'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SYNC ) ) {
			return;
		}
		update_option( Flzibf_Sync_Client::OPTION_GEKOPPELT, ! empty( $_POST['flzibf_sync_gekoppelt'] ) ? 1 : 0 );
		$url       = isset( $_POST['flzibf_sync_nc_url'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_POST['flzibf_sync_nc_url'] ) ) ) : '';
		$url_error = '' !== $url && 'https' !== (string) wp_parse_url( $url, PHP_URL_SCHEME );
		if ( $url_error ) {
			self::set_notice(
				array(
					'type' => 'error',
					'text' => __( 'Die Nextcloud-Basis-URL muss mit https:// beginnen — nicht gespeichert.', 'flz-ibf-anmeldung' ),
				)
			);
		} else {
			update_option( Flzibf_Sync_Client::OPTION_NC_URL, $url );
		}
		// Secret schreibend; leer = unverändert. Nie loggen.
		if ( ! empty( $_POST['flzibf_sync_secret'] ) ) {
			update_option( 'flzibf_sync_secret', sanitize_text_field( sanitize_text_field( wp_unslash( $_POST['flzibf_sync_secret'] ) ) ) );
		}
		$tage = isset( $_POST[ self::OPTION_RETENTION_TAGE ] ) ? absint( wp_unslash( $_POST[ self::OPTION_RETENTION_TAGE ] ) ) : self::DEFAULT_RETENTION;
		update_option( self::OPTION_RETENTION_TAGE, max( 1, min( 90, $tage ) ) );
		// Nach Aktivierung Healthcheck sofort ausführen.
		if ( Flzibf_Sync_Client::is_coupled() ) {
			Flzibf_Sync_Client::healthcheck();
		}
		if ( ! $url_error ) {
			self::set_notice(
				array(
					'type' => 'success',
					'text' => __( 'Sync-Einstellungen gespeichert.', 'flz-ibf-anmeldung' ),
				)
			);
		}
	}

	/**
	 * Initialen Vollabgleich auslösen (Capability + Nonce). Ergebnis wird
	 * sichtbar in OPTION_INITIAL_RESULT gespeichert und als Notice gemeldet.
	 */
	public static function handle_initial_request(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce_initial'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_initial'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_INITIAL ) ) {
			return;
		}
		$result = self::push_initial();
		update_option(
			self::OPTION_INITIAL_RESULT,
			array(
				'ok'             => (bool) $result['ok'],
				'code'           => (string) $result['code'],
				'http'           => (int) $result['http'],
				'fortbildungen'  => (int) ( $result['fortbildungen'] ?? 0 ),
				'anmeldungen'    => (int) ( $result['anmeldungen'] ?? 0 ),
				'at'             => gmdate( 'c' ),
			)
		);
		if ( $result['ok'] ) {
			self::set_notice(
				array(
					'type' => 'success',
					'text' => sprintf(
						/* translators: 1: Anzahl Fortbildungen, 2: Anzahl Anmeldungen. */
						__( 'Initialer Vollabgleich an Nextcloud gesendet: %1$d Fortbildungen, %2$d Anmeldungen (HTTP %3$d).', 'flz-ibf-anmeldung' ),
						(int) ( $result['fortbildungen'] ?? 0 ),
						(int) ( $result['anmeldungen'] ?? 0 ),
						(int) $result['http']
					),
				)
			);
		} else {
			self::set_notice(
				array(
					'type' => 'error',
					'text' => sprintf(
						/* translators: 1: Fehlercode, 2: HTTP-Status. */
						__( 'Initialer Vollabgleich fehlgeschlagen (%1$s, HTTP %2$d). Nextcloud erreichbar und Kopplung aktiv?', 'flz-ibf-anmeldung' ),
						(string) $result['code'],
						(int) $result['http']
					),
				)
			);
		}
	}

	/**
	 * "Verbindung testen": signierter Health-Ping an NC (Capability + Nonce).
	 * Ergebnis wird in OPTION_TEST_RESULT gespeichert und als Notice gemeldet.
	 */
	public static function handle_test_request(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce_test'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_test'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_TEST ) ) {
			return;
		}
		$ok = Flzibf_Sync_Client::healthcheck();
		update_option(
			self::OPTION_TEST_RESULT,
			array(
				'ok' => $ok,
				'at' => gmdate( 'c' ),
			)
		);
		self::set_notice(
			array(
				'type' => $ok ? 'success' : 'error',
				'text' => $ok
					? __( 'Verbindung zu Nextcloud bestanden (signierter Healthcheck erfolgreich).', 'flz-ibf-anmeldung' )
					: __( 'Verbindung zu Nextcloud fehlgeschlagen — Healthcheck nicht bestanden.', 'flz-ibf-anmeldung' ),
			)
		);
	}

	/**
	 * CSV-Export der Terminblöcke einer Fortbildung (Capability + Nonce).
	 */
	public static function handle_termine_csv(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			wp_die( esc_html__( 'Fehlende Berechtigung.', 'flz-ibf-anmeldung' ) );
		}
		check_admin_referer( self::NONCE_TERMINE_CSV );
		$post_id = absint( $_GET['post_id'] ?? 0 );
		if ( ! $post_id || ! Flzibf_Store::get_fortbildung( $post_id ) ) {
			wp_die( esc_html__( 'Unbekannte Fortbildung.', 'flz-ibf-anmeldung' ) );
		}
		$rows = Flzibf_Termine::to_csv_rows( Flzibf_Termine::get( $post_id ) );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="termine-' . $post_id . '.csv"' );
		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV-Download (Content-Type: text/csv), keine HTML-Ausgabe; Werte sind sanitizierte DB-Daten.
			echo $row . "\n";
		}
		exit;
	}

	/**
	 * Admin-Seite rendern.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		$gekoppelt = (int) get_option( Flzibf_Sync_Client::OPTION_GEKOPPELT, 0 );
		$nc_url    = esc_attr( (string) get_option( Flzibf_Sync_Client::OPTION_NC_URL, '' ) );
		$health    = get_option( Flzibf_Sync_Client::OPTION_HEALTH, array() );
		$last      = get_option( Flzibf_Sync_Client::OPTION_LAST_RESULT, array() );
		$initial   = get_option( self::OPTION_INITIAL_RESULT, array() );
		$test      = get_option( self::OPTION_TEST_RESULT, array() );
		$retention = self::retention_tage();
		$health_at = ! empty( $health['at'] ) ? gmdate( 'd.m.Y H:i:s', (int) $health['at'] ) . ' UTC' : '—';
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'WP↔NC Sync (ibf-wp-sync-v1)', 'flz-ibf-anmeldung' ); ?></h1>
			<p><?php echo esc_html__( 'Bidirektionaler Sync mit der Nextcloud-App flzibf. Vertrag (kanonisch): br-nextcloud-apps/flzibf/docs/ibf-wp-sync-v1.md (v1.5)', 'flz-ibf-anmeldung' ); ?></p>

			<h2><?php echo esc_html__( 'Nextcloud-Verbindung', 'flz-ibf-anmeldung' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( self::NONCE_SYNC, '_wpnonce_sync' ); ?>
				<input type="hidden" name="flzibf_sync_save" value="1">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Kopplung aktiv', 'flz-ibf-anmeldung' ); ?></th>
						<td><label><input type="checkbox" name="flzibf_sync_gekoppelt" value="1" <?php checked( $gekoppelt, 1 ); ?>> <?php echo esc_html__( 'Personenbezogene Anmeldedaten nach ACK zu Nextcloud migrieren und Formular bei NC-Ausfall schließen', 'flz-ibf-anmeldung' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="flzibf_sync_nc_url"><?php echo esc_html__( 'Nextcloud-Basis-URL', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="url" id="flzibf_sync_nc_url" name="flzibf_sync_nc_url" value="<?php echo esc_attr( $nc_url ); ?>" class="regular-text" placeholder="https://nextcloud-dev.ddev.site"> <span class="description"><?php echo esc_html__( 'muss mit https:// beginnen', 'flz-ibf-anmeldung' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="flzibf_sync_secret"><?php echo esc_html__( 'Shared Secret', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="password" id="flzibf_sync_secret" name="flzibf_sync_secret" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr__( 'leer = unverändert; empfohlen: Konstante FLZIBF_SYNC_SECRET in wp-config.php', 'flz-ibf-anmeldung' ); ?>"> <span class="description"><?php echo esc_html__( 'leer lassen = unverändert; wird nie im Klartext angezeigt', 'flz-ibf-anmeldung' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="flzibf_sync_retention_tage"><?php echo esc_html__( 'Pufferfrist PB-Daten in WP (Tage)', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="number" min="1" max="90" id="flzibf_sync_retention_tage" name="<?php echo esc_attr( self::OPTION_RETENTION_TAGE ); ?>" value="<?php echo esc_attr( (string) $retention ); ?>"> <?php echo esc_html__( 'Bei NC-Ausfall; danach Löschung mit Log. Maximal 90 Tage.', 'flz-ibf-anmeldung' ); ?></td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php echo esc_html__( 'Sync-Einstellungen speichern', 'flz-ibf-anmeldung' ); ?></button>
				</p>
			</form>
			<p>
				<strong><?php echo esc_html__( 'Health-Status:', 'flz-ibf-anmeldung' ); ?></strong>
				<?php if ( ! empty( $health['ok'] ) ) : ?>
					<span class="flz-ibf-health-ok"><?php echo esc_html__( 'bestanden', 'flz-ibf-anmeldung' ); ?></span>
				<?php else : ?>
					<span class="flz-ibf-health-fail"><?php echo esc_html__( 'nicht bestanden', 'flz-ibf-anmeldung' ); ?></span>
				<?php endif; ?>
				(<?php echo esc_html__( 'letzter Check:', 'flz-ibf-anmeldung' ); ?> <?php echo esc_html( $health_at ); ?>)
			</p>
			<form method="post" action="">
				<?php wp_nonce_field( self::NONCE_TEST, '_wpnonce_test' ); ?>
				<input type="hidden" name="flzibf_sync_test" value="1">
				<p class="submit"><button type="submit" class="button"><?php echo esc_html__( 'Verbindung testen', 'flz-ibf-anmeldung' ); ?></button>
				<?php if ( ! empty( $test['at'] ) ) : ?>
					<span class="description"><?php echo esc_html__( 'letztes Testergebnis:', 'flz-ibf-anmeldung' ); ?> <?php echo ! empty( $test['ok'] ) ? esc_html__( 'bestanden', 'flz-ibf-anmeldung' ) : esc_html__( 'fehlgeschlagen', 'flz-ibf-anmeldung' ); ?> (<?php echo esc_html( Flzibf_Logic::anzeige_datetime( (string) $test['at'] ) ); ?>)</span>
				<?php endif; ?></p>
			</form>

			<h2><?php echo esc_html__( 'Initialer Vollabgleich (Erstsync)', 'flz-ibf-anmeldung' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( self::NONCE_INITIAL, '_wpnonce_initial' ); ?>
				<input type="hidden" name="flzibf_sync_initial" value="1">
				<p class="submit"><button type="submit" class="button"><?php echo esc_html__( 'Initialen Vollabgleich an Nextcloud senden (sync.initial)', 'flz-ibf-anmeldung' ); ?></button></p>
			</form>
			<?php if ( ! empty( $initial['at'] ) ) : ?>
				<p>
					<strong><?php echo esc_html__( 'Letzter Erstsync:', 'flz-ibf-anmeldung' ); ?></strong>
					<?php echo esc_html( Flzibf_Logic::anzeige_datetime( (string) $initial['at'] ) ); ?> —
					<?php if ( ! empty( $initial['ok'] ) ) : ?>
						<?php echo esc_html__( 'erfolgreich', 'flz-ibf-anmeldung' ); ?>:
						<?php
						// translators: %1$d: Anzahl Fortbildungen, %2$d: Anzahl Anmeldungen, %3$d: HTTP-Statuscode des Erstsyncs.
						echo esc_html( sprintf( __( '%1$d Fortbildungen, %2$d Anmeldungen (HTTP %3$d)', 'flz-ibf-anmeldung' ), (int) $initial['fortbildungen'], (int) $initial['anmeldungen'], (int) $initial['http'] ) ); ?>
					<?php else : ?>
						<?php echo esc_html__( 'fehlgeschlagen', 'flz-ibf-anmeldung' ); ?>:
						<?php echo esc_html( (string) ( $initial['code'] ?? '' ) ); ?> (HTTP <?php echo esc_html( (string) ( $initial['http'] ?? 0 ) ); ?>)
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<h2><?php echo esc_html__( 'Status', 'flz-ibf-anmeldung' ); ?></h2>
			<ul>
				<li><?php echo esc_html__( 'Healthcheck:', 'flz-ibf-anmeldung' ); ?> <?php echo ! empty( $health['ok'] ) ? esc_html__( 'bestanden', 'flz-ibf-anmeldung' ) : esc_html__( 'nicht bestanden', 'flz-ibf-anmeldung' ); ?> (<?php echo esc_html( $health_at ); ?>)</li>
				<li><?php echo esc_html__( 'Letzter Versand:', 'flz-ibf-anmeldung' ); ?> <?php echo esc_html( (string) ( $last['code'] ?? '—' ) ); ?> (HTTP <?php echo esc_html( (string) ( $last['http'] ?? 0 ) ); ?>)</li>
				<li><?php echo esc_html__( 'Formular:', 'flz-ibf-anmeldung' ); ?> <?php echo self::formular_offen() ? esc_html__( 'offen', 'flz-ibf-anmeldung' ) : esc_html__( 'geschlossen (NC nicht erreichbar)', 'flz-ibf-anmeldung' ); ?></li>
			</ul>
		</div>
		<?php
	}
}
