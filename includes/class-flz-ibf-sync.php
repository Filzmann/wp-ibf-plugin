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
final class Flz_Ibf_Sync {

	const OPTION_RETENTION_TAGE = 'flz_ibf_sync_retention_tage';
	const OPTION_PSEUDO_LOG     = 'flz_ibf_sync_pseudonymized_log';
	const OPTION_PURGE_LOG      = 'flz_ibf_sync_purge_log';
	const DEFAULT_RETENTION     = 30;
	const NONCE_SYNC            = 'flz_ibf_sync_save';
	const NONCE_INITIAL         = 'flz_ibf_sync_initial';
	const NONCE_TERMINE_CSV     = 'flz_ibf_termine_csv';
	const NONCE_TERMINE_META    = 'flz_ibf_termine_meta';
	const NONCE_TERMINE_UNDO    = 'flz_ibf_termine_undo';
	const PAGE_SLUG             = 'flz_ibf_sync';
	const EVENTS_OPTION         = 'flz_ibf_sync_events_seen';

	/**
	 * Hooks registrieren (läuft nach Flz_Ibf_Plugin::boot).
	 */
	public static function register(): void {
		// Event-Versand WP→NC.
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 1 );
		add_action( 'delete_post', array( __CLASS__, 'on_delete_post' ), 20, 1 );

		// Rückkanal NC→WP (signierte REST-Endpunkte).
		add_action( 'rest_api_init', array( 'Flz_Ibf_Sync_Rest', 'register_routes' ) );

		// Koppelungsmodus: Formular schließen/öffnen.
		add_action( 'admin_post_' . Flz_Ibf_Frontend::ACTION_SUBMIT, array( __CLASS__, 'guard_submit' ), 1 );
		add_action( 'admin_post_nopriv_' . Flz_Ibf_Frontend::ACTION_SUBMIT, array( __CLASS__, 'guard_submit' ), 1 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'filter_shortcode_output' ), 10, 4 );
		add_filter( 'render_block_flz-ibf/anmeldung', array( __CLASS__, 'filter_block_output' ), 10, 1 );

		// Tägliche Wartung: Healthcheck + Pufferfrist (additiv zum bestehenden Cron-Hook).
		add_action( 'flz_ibf_erinnerung_cron', array( __CLASS__, 'daily_maintenance' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'handle_admin_requests' ) );
			add_action( 'admin_post_flz_ibf_termine_csv', array( __CLASS__, 'handle_termine_csv' ) );
			add_action( 'admin_post_flz_ibf_termine_undo', array( __CLASS__, 'handle_termine_undo' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_termine_meta_box' ) );
			add_action( 'save_post_' . Flz_Ibf_Store::CPT_FORTBILDUNG, array( __CLASS__, 'save_termine_meta_box' ), 30, 1 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_termine_admin_assets' ) );
		}
	}

	/**
	 * Ist das öffentliche Formular aktuell offen (Koppelungsmodus beachtet)?
	 */
	public static function formular_offen(): bool {
		if ( ! Flz_Ibf_Sync_Client::is_coupled() ) {
			return true;
		}
		return Flz_Ibf_Sync_Client::health_fresh();
	}

	/**
	 * save_post: Events für Fortbildungen/Anmeldungen dispatchen.
	 */
	public static function on_save_post( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$type = get_post_type( $post_id );
		if ( Flz_Ibf_Store::CPT_FORTBILDUNG === $type ) {
			$payload = self::payload_fortbildung( $post_id );
			if ( null !== $payload ) {
				self::dispatch( self::created_or_updated( 'fb', $post_id, 'fortbildung' ), $payload );
			}
			return;
		}
		if ( Flz_Ibf_Store::CPT_ANMELDUNG === $type ) {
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
		$type = get_post_type( $post_id );
		if ( Flz_Ibf_Store::CPT_FORTBILDUNG === $type ) {
			self::dispatch( 'fortbildung.deleted', array( 'wp_post_id' => $post_id ) );
			return;
		}
		if ( Flz_Ibf_Store::CPT_ANMELDUNG === $type ) {
			self::dispatch( 'anmeldung.deleted', array( 'wp_anmeldung_id' => $post_id ) );
		}
	}

	/**
	 * created vs. updated anhand eines Transient-Markers bestimmen.
	 */
	private static function created_or_updated( string $prefix, int $post_id, string $entity ): string {
		$key = 'flz_ibf_sync_' . $prefix . '_created_' . $post_id;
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
		if ( ! Flz_Ibf_Sync_Client::is_coupled() ) {
			return;
		}
		Flz_Ibf_Sync_Client::send_event( $event, $payload );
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
		$fb = Flz_Ibf_Store::get_fortbildung( $post_id );
		if ( ! $fb ) {
			return null;
		}
		$post = get_post( $post_id );
		return array(
			'wp_post_id'     => $post_id,
			'title'          => $fb['title'],
			'zielgruppe'     => $fb['zielgruppe'],
			'ort'            => $fb['ort'],
			'kapazitaet'     => $fb['kapazitaet'],
			'anmeldeschluss' => $fb['anmeldeschluss'],
			'sichtbar'       => (bool) $fb['sichtbar'],
			'felder'         => array_values( $fb['felder'] ),
			'termine'        => Flz_Ibf_Termine::get( $post_id ),
			'updated_at'     => gmdate( 'c', self::post_modified_utc( $post ) ),
		);
	}

	/**
	 * Anmeldungs-Payload (Vertrag §4.2).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function payload_anmeldung( int $anmeldung_id ): ?array {
		$an = Flz_Ibf_Store::get_anmeldung( $anmeldung_id );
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
		foreach ( Flz_Ibf_Store::all_fortbildungen() as $fb ) {
			$payload = self::payload_fortbildung( (int) $fb['id'] );
			if ( null !== $payload ) {
				$fortbildungen[] = $payload;
			}
		}
		$anmeldungen = array();
		$q           = new WP_Query(
			array(
				'post_type'      => Flz_Ibf_Store::CPT_ANMELDUNG,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $q->posts as $id ) {
			$payload = self::payload_anmeldung( (int) $id );
			if ( null !== $payload ) {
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
	 * @return array{ok: bool, code: string, http: int}
	 */
	public static function push_initial(): array {
		Flz_Ibf_Termine::migrate_all();
		return Flz_Ibf_Sync_Client::send_event( 'sync.initial', self::full_payload() );
	}

	/**
	 * ACK der NC: personenbezogene Daten der Anmeldung pseudonymisieren
	 * (WP hält nur noch die pseudonyme Referenz = WP-ID + Status).
	 */
	public static function ack_anmeldung( int $wp_anmeldung_id ): bool {
		$an = Flz_Ibf_Store::get_anmeldung( $wp_anmeldung_id );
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
		$an = Flz_Ibf_Store::get_anmeldung( $anmeldung_id );
		if ( ! $an ) {
			return false;
		}
		foreach ( array( Flz_Ibf_Store::META_NAME, Flz_Ibf_Store::META_EMAIL, Flz_Ibf_Store::META_FELDER, Flz_Ibf_Store::META_NOTIZ, Flz_Ibf_Store::META_TOKEN, Flz_Ibf_Store::META_NACHRUECK ) as $key ) {
			delete_post_meta( $anmeldung_id, $key );
		}
		foreach ( (array) $an['felder'] as $feld_key => $value ) {
			delete_post_meta( $anmeldung_id, Flz_Ibf_Store::feld_meta_key( (string) $feld_key ) );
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
		if ( ! Flz_Ibf_Sync_Client::is_coupled() ) {
			return 0;
		}
		$tage   = self::retention_tage();
		$cutoff = strtotime( '-' . $tage . ' days' );
		$count  = 0;
		$q      = new WP_Query(
			array(
				'post_type'      => Flz_Ibf_Store::CPT_ANMELDUNG,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $q->posts as $id ) {
			$id  = (int) $id;
			$an  = Flz_Ibf_Store::get_anmeldung( $id );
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
		if ( Flz_Ibf_Sync_Client::is_coupled() ) {
			Flz_Ibf_Sync_Client::healthcheck();
			self::purge_pb_older_than_retention();
		}
		Flz_Ibf_Termine::migrate_all();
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
		if ( 'ibf_anmeldung' !== $tag ) {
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
			'flz_ibf_termine',
			__( 'Terminblöcke (mehrtägig)', 'flz-ibf-anmeldung' ),
			array( __CLASS__, 'render_termine_meta_box' ),
			Flz_Ibf_Store::CPT_FORTBILDUNG,
			'normal',
			'default'
		);
	}

	/**
	 * Terminblöcke bearbeiten: strukturierte, wiederholbare Zeilen mit je
	 * Datum (date), Beginn und Ende (time), Hinzufügen-/Entfernen-Buttons.
	 * Kanonisches Speicherformat bleibt `_flz_ibf_termine` (sanitiziertes JSON).
	 *
	 * @param mixed $post
	 */
	public static function render_termine_meta_box( $post ): void {
		$post_id = (int) ( is_object( $post ) ? $post->ID : $post );
		wp_nonce_field( self::NONCE_TERMINE_META, '_wpnonce_termine' );
		$termine = Flz_Ibf_Termine::get( $post_id );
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
		$prev = (string) get_post_meta( $post_id, Flz_Ibf_Termine::META_TERMINE_PREV, true );
		if ( '' !== $prev ) {
			echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flz_ibf_termine_undo&post_id=' . $post_id ), self::NONCE_TERMINE_UNDO ) ) . '">' . esc_html__( 'Änderung rückgängig machen', 'flz-ibf-anmeldung' ) . '</a></p>';
		}
		echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flz_ibf_termine_csv&post_id=' . $post_id ), self::NONCE_TERMINE_CSV ) ) . '">' . esc_html__( 'Terminblöcke als CSV exportieren', 'flz-ibf-anmeldung' ) . '</a></p>';
	}

	/**
	 * Eine Terminblock-Zeile rendern (Datum/ Beginn/ Ende + Entfernen-Button).
	 *
	 * @param int|string $index     Zeilenindex oder __INDEX__ in der Vorlage.
	 * @param array      $t         Terminblock (datum/beginn/ende).
	 * @param bool       $in_template true innerhalb des <template>.
	 */
	private static function render_termin_row( $index, array $t, bool $in_template ): void {
		$base  = 'flz_ibf_termine_rows[' . $index . ']';
		$label = sprintf(
			/* translators: %s = Nummer des Terminblocks, 1-basiert. */
			esc_html__( 'Terminblock %s', 'flz-ibf-anmeldung' ),
			is_int( $index ) ? (string) ( $index + 1 ) : '#'
		);
		echo '<fieldset class="flz-ibf-termin-row" aria-label="' . esc_attr( $label ) . '"' . ( $in_template ? ' data-template="1"' : '' ) . ' style="display:flex;gap:.5em;align-items:flex-end;flex-wrap:wrap;margin:0 0 .5em;">';
		echo '<span><label>' . esc_html__( 'Datum', 'flz-ibf-anmeldung' ) . '<br><input type="date" name="' . esc_attr( $base . '[datum]' ) . '" value="' . esc_attr( $t['datum'] ) . '" required></label></span>';
		echo '<span><label>' . esc_html__( 'Beginn', 'flz-ibf-anmeldung' ) . '<br><input type="time" name="' . esc_attr( $base . '[beginn]' ) . '" value="' . esc_attr( $t['beginn'] ) . '" required></label></span>';
		echo '<span><label>' . esc_html__( 'Ende', 'flz-ibf-anmeldung' ) . '<br><input type="time" name="' . esc_attr( $base . '[ende]' ) . '" value="' . esc_attr( $t['ende'] ) . '" required></label></span>';
		echo '<span><button type="button" class="button flz-ibf-termin-remove" aria-label="' . esc_attr( sprintf( esc_html__( 'Terminblock %s entfernen', 'flz-ibf-anmeldung' ), is_int( $index ) ? (string) ( $index + 1 ) : '#' ) ) . '">' . esc_html__( 'Entfernen', 'flz-ibf-anmeldung' ) . '</button></span>';
		echo '</fieldset>';
	}

	/**
	 * Terminblöcke aus der Meta-Box speichern (Capability + Nonce, serverseitig
	 * validiert und sanitized; Undo-Puffer). Strukturierte Zeilen
	 * (flz_ibf_termine_rows) haben Vorrang vor dem Legacy-Textarea-Format.
	 */
	public static function save_termine_meta_box( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( Flz_Ibf_Capabilities::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce_termine'] ) ? (string) wp_unslash( $_POST['_wpnonce_termine'] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_TERMINE_META ) ) {
			return;
		}
		if ( isset( $_POST['flz_ibf_termine_rows'] ) && is_array( $_POST['flz_ibf_termine_rows'] ) ) {
			// Strukturierte UI: validieren (Beginn < Ende) + sanitizen + Undo-Puffer.
			Flz_Ibf_Termine::save_with_undo( $post_id, Flz_Ibf_Termine::parse_rows( wp_unslash( $_POST['flz_ibf_termine_rows'] ) ) );
			return;
		}
		// Legacy-Fallback: Textarea "JJJJ-MM-TT HH:MM-HH:MM" zeilenweise.
		$raw     = isset( $_POST['flz_ibf_termine_input'] ) ? (string) wp_unslash( $_POST['flz_ibf_termine_input'] ) : '';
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
		Flz_Ibf_Termine::save_with_undo( $post_id, $termine );
	}

	/**
	 * Undo der Terminblöcke (admin-post, Nonce + Capability): stellt den
	 * zuletzt gespeicherten Vorzustand aus `_flz_ibf_termine_prev` wieder her.
	 */
	public static function handle_termine_undo(): void {
		$post_id = (int) ( $_GET['post_id'] ?? 0 );
		check_admin_referer( self::NONCE_TERMINE_UNDO );
		if ( $post_id > 0 && current_user_can( Flz_Ibf_Capabilities::CAP ) && Flz_Ibf_Store::CPT_FORTBILDUNG === get_post_type( $post_id ) ) {
			Flz_Ibf_Termine::undo( $post_id );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . $post_id . '&action=edit' ) );
		if ( defined( 'FLZ_IBF_TESTS' ) ) {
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
			$post_id = (int) ( $_GET['post'] ?? 0 );
			$relevant = $post_id > 0 && Flz_Ibf_Store::CPT_FORTBILDUNG === get_post_type( $post_id );
		}
		if ( ! $relevant ) {
			return;
		}
		wp_enqueue_script( 'flz-ibf-termine-admin', plugins_url( '/assets/js/termine-admin.js', FLZ_IBF_ANMELDUNG_FILE ), array(), FLZ_IBF_ANMELDUNG_VERSION, true );
	}

	/**
	 * Admin-Menü: Sync-Seite unter dem Fortbildungs-Menü.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Flz_Ibf_Store::CPT_FORTBILDUNG,
			__( 'WP↔NC Sync', 'flz-ibf-anmeldung' ),
			__( 'WP↔NC Sync', 'flz-ibf-anmeldung' ),
			Flz_Ibf_Capabilities::CAP,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Admin-Requests verarbeiten (Settings speichern, Vollabgleich auslösen).
	 */
	public static function handle_admin_requests(): void {
		if ( ! empty( $_POST['flz_ibf_sync_save'] ) ) {
			self::handle_save_request();
		}
		if ( ! empty( $_POST['flz_ibf_sync_initial'] ) ) {
			self::handle_initial_request();
		}
	}

	/**
	 * Sync-Einstellungen speichern (Capability ibf_verwaltung + Nonce).
	 */
	public static function handle_save_request(): void {
		if ( ! current_user_can( Flz_Ibf_Capabilities::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce_sync'] ) ? (string) wp_unslash( $_POST['_wpnonce_sync'] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SYNC ) ) {
			return;
		}
		update_option( Flz_Ibf_Sync_Client::OPTION_GEKOPPELT, ! empty( $_POST['flz_ibf_sync_gekoppelt'] ) ? 1 : 0 );
		$url = isset( $_POST['flz_ibf_sync_nc_url'] ) ? esc_url_raw( (string) wp_unslash( $_POST['flz_ibf_sync_nc_url'] ) ) : '';
		update_option( Flz_Ibf_Sync_Client::OPTION_NC_URL, $url );
		// Secret schreibend; leer = unverändert. Nie loggen.
		if ( ! empty( $_POST['flz_ibf_sync_secret'] ) ) {
			update_option( 'flz_ibf_sync_secret', sanitize_text_field( (string) wp_unslash( $_POST['flz_ibf_sync_secret'] ) ) );
		}
		$tage = isset( $_POST[ self::OPTION_RETENTION_TAGE ] ) ? absint( (string) wp_unslash( $_POST[ self::OPTION_RETENTION_TAGE ] ) ) : self::DEFAULT_RETENTION;
		update_option( self::OPTION_RETENTION_TAGE, max( 1, min( 90, $tage ) ) );
		// Nach Aktivierung Healthcheck sofort ausführen.
		if ( Flz_Ibf_Sync_Client::is_coupled() ) {
			Flz_Ibf_Sync_Client::healthcheck();
		}
	}

	/**
	 * Initialen Vollabgleich auslösen (Capability + Nonce).
	 */
	public static function handle_initial_request(): void {
		if ( ! current_user_can( Flz_Ibf_Capabilities::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce_initial'] ) ? (string) wp_unslash( $_POST['_wpnonce_initial'] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_INITIAL ) ) {
			return;
		}
		self::push_initial();
	}

	/**
	 * CSV-Export der Terminblöcke einer Fortbildung (Capability + Nonce).
	 */
	public static function handle_termine_csv(): void {
		if ( ! current_user_can( Flz_Ibf_Capabilities::CAP ) ) {
			wp_die( esc_html__( 'Fehlende Berechtigung.', 'flz-ibf-anmeldung' ) );
		}
		check_admin_referer( self::NONCE_TERMINE_CSV );
		$post_id = absint( $_GET['post_id'] ?? 0 );
		if ( ! $post_id || ! Flz_Ibf_Store::get_fortbildung( $post_id ) ) {
			wp_die( esc_html__( 'Unbekannte Fortbildung.', 'flz-ibf-anmeldung' ) );
		}
		$rows = Flz_Ibf_Termine::to_csv_rows( Flz_Ibf_Termine::get( $post_id ) );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="termine-' . $post_id . '.csv"' );
		foreach ( $rows as $row ) {
			echo $row . "\n";
		}
		exit;
	}

	/**
	 * Admin-Seite rendern.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( Flz_Ibf_Capabilities::CAP ) ) {
			return;
		}
		$gekoppelt = (int) get_option( Flz_Ibf_Sync_Client::OPTION_GEKOPPELT, 0 );
		$nc_url    = esc_attr( (string) get_option( Flz_Ibf_Sync_Client::OPTION_NC_URL, '' ) );
		$health    = get_option( Flz_Ibf_Sync_Client::OPTION_HEALTH, array() );
		$last      = get_option( Flz_Ibf_Sync_Client::OPTION_LAST_RESULT, array() );
		$retention = self::retention_tage();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'WP↔NC Sync (ibf-wp-sync-v1)', 'flz-ibf-anmeldung' ); ?></h1>
			<p><?php echo esc_html__( 'Bidirektionaler Sync mit der Nextcloud-App flzbqplanung. Vertrag (kanonisch): br-nextcloud-apps/flzbqplanung/docs/ibf-wp-sync-v1.md', 'flz-ibf-anmeldung' ); ?></p>
			<form method="post" action="">
				<?php wp_nonce_field( self::NONCE_SYNC, '_wpnonce_sync' ); ?>
				<input type="hidden" name="flz_ibf_sync_save" value="1">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Kopplung aktiv', 'flz-ibf-anmeldung' ); ?></th>
						<td><label><input type="checkbox" name="flz_ibf_sync_gekoppelt" value="1" <?php checked( $gekoppelt, 1 ); ?>> <?php echo esc_html__( 'Personenbezogene Anmeldedaten nach ACK zu Nextcloud migrieren und Formular bei NC-Ausfall schließen', 'flz-ibf-anmeldung' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="flz_ibf_sync_nc_url"><?php echo esc_html__( 'Nextcloud-Basis-URL', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="url" id="flz_ibf_sync_nc_url" name="flz_ibf_sync_nc_url" value="<?php echo $nc_url; ?>" class="regular-text" placeholder="https://nextcloud-dev.ddev.site"></td>
					</tr>
					<tr>
						<th scope="row"><label for="flz_ibf_sync_secret"><?php echo esc_html__( 'Shared Secret', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="password" id="flz_ibf_sync_secret" name="flz_ibf_sync_secret" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr__( 'leer = unverändert; empfohlen: Konstante FLZ_IBF_SYNC_SECRET in wp-config.php', 'flz-ibf-anmeldung' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="flz_ibf_sync_retention_tage"><?php echo esc_html__( 'Pufferfrist PB-Daten in WP (Tage)', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="number" min="1" max="90" id="flz_ibf_sync_retention_tage" name="<?php echo esc_attr( self::OPTION_RETENTION_TAGE ); ?>" value="<?php echo esc_attr( (string) $retention ); ?>"> <?php echo esc_html__( 'Bei NC-Ausfall; danach Löschung mit Log. Maximal 90 Tage.', 'flz-ibf-anmeldung' ); ?></td>
					</tr>
				</table>
				<p class="submit"><button type="submit" class="button button-primary"><?php echo esc_html__( 'Sync-Einstellungen speichern', 'flz-ibf-anmeldung' ); ?></button></p>
			</form>
			<form method="post" action="">
				<?php wp_nonce_field( self::NONCE_INITIAL, '_wpnonce_initial' ); ?>
				<input type="hidden" name="flz_ibf_sync_initial" value="1">
				<p class="submit"><button type="submit" class="button"><?php echo esc_html__( 'Initialen Vollabgleich an Nextcloud senden (sync.initial)', 'flz-ibf-anmeldung' ); ?></button></p>
			</form>
			<h2><?php echo esc_html__( 'Status', 'flz-ibf-anmeldung' ); ?></h2>
			<ul>
				<li><?php echo esc_html__( 'Healthcheck:', 'flz-ibf-anmeldung' ); ?> <?php echo ! empty( $health['ok'] ) ? esc_html__( 'bestanden', 'flz-ibf-anmeldung' ) : esc_html__( 'nicht bestanden', 'flz-ibf-anmeldung' ); ?> (<?php echo esc_html( (string) ( $health['at'] ?? '' ) ); ?>)</li>
				<li><?php echo esc_html__( 'Letzter Versand:', 'flz-ibf-anmeldung' ); ?> <?php echo esc_html( (string) ( $last['code'] ?? '—' ) ); ?> (HTTP <?php echo esc_html( (string) ( $last['http'] ?? 0 ) ); ?>)</li>
				<li><?php echo esc_html__( 'Formular:', 'flz-ibf-anmeldung' ); ?> <?php echo self::formular_offen() ? esc_html__( 'offen', 'flz-ibf-anmeldung' ) : esc_html__( 'geschlossen (NC nicht erreichbar)', 'flz-ibf-anmeldung' ); ?></li>
			</ul>
		</div>
		<?php
	}
}
