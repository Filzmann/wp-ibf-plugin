<?php

defined( 'ABSPATH' ) || exit;

final class Flzibf_Sync_Admin
{
	public static function maybe_closed( $output ) {
		if ( Flzibf_Sync_Core::formular_offen() ) {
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
		wp_nonce_field( Flzibf_Sync_Core::NONCE_TERMINE_META, '_wpnonce_termine' );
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
			echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flzibf_termine_undo&post_id=' . $post_id ), Flzibf_Sync_Core::NONCE_TERMINE_UNDO ) ) . '">' . esc_html__( 'Änderung rückgängig machen', 'flz-ibf-anmeldung' ) . '</a></p>';
		}
		echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flzibf_termine_csv&post_id=' . $post_id ), Flzibf_Sync_Core::NONCE_TERMINE_CSV ) ) . '">' . esc_html__( 'Terminblöcke als CSV exportieren', 'flz-ibf-anmeldung' ) . '</a></p>';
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
		if ( ! wp_verify_nonce( $nonce, Flzibf_Sync_Core::NONCE_TERMINE_META ) ) {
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
		check_admin_referer( Flzibf_Sync_Core::NONCE_TERMINE_UNDO );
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
			Flzibf_Sync_Core::PAGE_SLUG,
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
			if ( ! wp_verify_nonce( $nonce, Flzibf_Sync_Core::NONCE_SYNC ) ) {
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
		update_option( Flzibf_Sync_Core::OPTION_NOTICE, $notice );
	}

	/**
	 * admin_notices: gespeicherte Sync-Notice einmalig ausgeben und entfernen.
	 */
	public static function render_admin_notices(): void {
		$notice = get_option( Flzibf_Sync_Core::OPTION_NOTICE, array() );
		if ( ! is_array( $notice ) || empty( $notice['type'] ) || empty( $notice['text'] ) ) {
			return;
		}
		delete_option( Flzibf_Sync_Core::OPTION_NOTICE );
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
		if ( ! wp_verify_nonce( $nonce, Flzibf_Sync_Core::NONCE_SYNC ) ) {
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
		$tage = isset( $_POST[ Flzibf_Sync_Core::OPTION_RETENTION_TAGE ] ) ? absint( wp_unslash( $_POST[ Flzibf_Sync_Core::OPTION_RETENTION_TAGE ] ) ) : Flzibf_Sync_Core::DEFAULT_RETENTION;
		update_option( Flzibf_Sync_Core::OPTION_RETENTION_TAGE, max( 1, min( 90, $tage ) ) );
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
		if ( ! wp_verify_nonce( $nonce, Flzibf_Sync_Core::NONCE_INITIAL ) ) {
			return;
		}
		$result = Flzibf_Sync_Core::push_initial();
		update_option(
			Flzibf_Sync_Core::OPTION_INITIAL_RESULT,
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
		if ( ! wp_verify_nonce( $nonce, Flzibf_Sync_Core::NONCE_TEST ) ) {
			return;
		}
		$ok = Flzibf_Sync_Client::healthcheck();
		update_option(
			Flzibf_Sync_Core::OPTION_TEST_RESULT,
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
		check_admin_referer( Flzibf_Sync_Core::NONCE_TERMINE_CSV );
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
		$initial   = get_option( Flzibf_Sync_Core::OPTION_INITIAL_RESULT, array() );
		$test      = get_option( Flzibf_Sync_Core::OPTION_TEST_RESULT, array() );
		$retention = Flzibf_Sync_Core::retention_tage();
		$health_at = ! empty( $health['at'] ) ? gmdate( 'd.m.Y H:i:s', (int) $health['at'] ) . ' UTC' : '—';
		include FLZIBF_ANMELDUNG_DIR . 'templates/admin-sync.php';
	}
}
