<?php
/**
 * Backend: Menü, Meta-Box, Anmeldetabelle, Bulk-/Row-Aktionen, CSV, Notices.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

require_once FLZIBF_ANMELDUNG_DIR . 'includes/class-flzibf-list-table.php';

/**
 * Verwaltungs-Oberfläche für flzibf_verwaltung.
 */
final class Flzibf_Admin {

	const PAGE        = 'flz_ibf_anmeldungen';
	const NONCE_ADMIN = 'flzibf_admin';
	const NONCE_CSV   = 'flzibf_csv_export';
	const NONCE_META  = 'flzibf_meta_box';
	const NONCE_LISTE = 'flzibf_teilnehmerliste';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . Flzibf_Store::CPT_FORTBILDUNG, array( __CLASS__, 'save_fortbildung' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_post_flzibf_csv_export', array( __CLASS__, 'handle_csv_export' ) );
		add_action( 'admin_post_flzibf_teilnehmerliste', array( __CLASS__, 'handle_teilnehmerliste' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'map_meta_cap', array( 'Flzibf_Capabilities', 'map_meta_cap' ), 10, 4 );
	}

	/**
	 * Untermenü „Anmeldungen".
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG,
			__( 'Anmeldungen', 'flz-ibf-anmeldung' ),
			__( 'Anmeldungen', 'flz-ibf-anmeldung' ),
			Flzibf_Capabilities::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Meta-Box auf dem Fortbildungs-Editor.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box(
			'flzibf_fortbildung_meta',
			__( 'Fortbildungsdetails', 'flz-ibf-anmeldung' ),
			array( __CLASS__, 'render_meta_box' ),
			Flzibf_Store::CPT_FORTBILDUNG,
			'normal',
			'high'
		);
	}

	/**
	 * Meta-Box rendern.
	 */
	public static function render_meta_box( $post ): void {
		$fortbildung = Flzibf_Store::get_fortbildung( (int) $post->ID );
		wp_nonce_field( self::NONCE_META, '_wpnonce_meta' );
		include FLZIBF_ANMELDUNG_DIR . 'templates/admin-fortbildung-meta.php';
	}

	/**
	 * Fortbildungs-Meta speichern (nur mit Capability + Nonce).
	 */
	public static function save_fortbildung( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce-Lesezugriff; wp_verify_nonce verifiziert in der unmittelbar folgenden Zeile.
		$nonce = isset( $_POST['_wpnonce_meta'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_meta'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_META ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array wird feldweise im Handler sanitized (Flzibf_Store::save_meta).
		$meta = isset( $_POST['flzibf_meta'] ) && is_array( $_POST['flzibf_meta'] ) ? wp_unslash( $_POST['flzibf_meta'] ) : array();
		Flzibf_Store::save_fortbildung( $post_id, $meta );
	}

	/**
	 * Admin-Seite rendern: Picker oder Tabelle.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'flz-ibf-anmeldung' ) );
		}
		$fortbildung_id = absint( $_GET['fortbildung'] ?? 0 );
		if ( ! $fortbildung_id || ! Flzibf_Store::get_fortbildung( $fortbildung_id ) ) {
			$fortbildungen = self::list_fortbildungen();
			include FLZIBF_ANMELDUNG_DIR . 'templates/admin-picker.php';
			return;
		}
		$table = new Flzibf_List_Table( $fortbildung_id );
		$table->prepare_items();
		$fortbildung = Flzibf_Store::get_fortbildung( $fortbildung_id );
		$counts      = Flzibf_Store::counts( $fortbildung_id );
		$nachruecker = Flzibf_Store::get_nachrueck_vorschlaege( $fortbildung_id );
		$notiz_tags  = Flzibf_Store::distinct_notizen();
		$auswahlmodus = ! Flzibf_Logic::is_anmeldung_offen( $fortbildung['anmeldeschluss'] );
		$csv_url      = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'flzibf_csv_export',
					'fortbildung' => $fortbildung_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE_CSV
		);
		$liste_url    = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'flzibf_teilnehmerliste',
					'fortbildung' => $fortbildung_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE_LISTE
		);
		$fixieren_url = wp_nonce_url(
			add_query_arg(
				array(
					'flzibf_aktion' => 'fixieren',
					'fortbildung'    => $fortbildung_id,
				),
				admin_url( 'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG . '&page=' . self::PAGE )
			),
			self::NONCE_ADMIN
		);
		// Protokoll des letzten Löschlaufs (nur Zeit + Anzahlen, keine Personendaten).
		$loeschlauf = get_option( Flzibf_Service::OPTION_LOESCHLAUF, array() );
		if ( ! is_array( $loeschlauf ) ) {
			$loeschlauf = array();
		}
		include FLZIBF_ANMELDUNG_DIR . 'templates/admin-registrations.php';
	}

	/**
	 * Alle Fortbildungen mit Anmeldungszahlen für den Picker.
	 *
	 * @return array[]
	 */
	private static function list_fortbildungen(): array {
		$q    = new WP_Query(
			array(
				'post_type'      => Flzibf_Store::CPT_FORTBILDUNG,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$out  = array();
		foreach ( $q->posts as $post ) {
			$fb     = Flzibf_Store::get_fortbildung( (int) $post->ID );
			if ( ! $fb ) {
				continue;
			}
			$fb['counts'] = Flzibf_Store::counts( (int) $post->ID );
			$out[] = $fb;
		}
		return $out;
	}

	/**
	 * Zentrale Aktions-Verarbeitung (Bulk, Row, Priorität) auf admin_init.
	 */
	public static function handle_actions(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '';
		$is_our_page = self::PAGE === $page;

		// POST-Aktionen auf unserer Seite nur mit gueltiger Nonce anfassen;
		// die Handler verifizieren die Nonce erneut vor jeder Schreibaktion.
		if ( $is_our_page && 'POST' === ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
			$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, self::NONCE_ADMIN ) ) {
				return;
			}
		}

		// Zeilen-Save (Priorität und/oder Notiz) auf der Listenseite.
		if ( $is_our_page && ( ! empty( $_POST['flzibf_row_save'] ) || ! empty( $_POST['flzibf_priority_save'] ) ) ) {
			$result = self::handle_row_save();
			self::redirect_back( $result['code'], $result );
			return;
		}

		// Bulk-Aktion (POST mit action/action2 und checkboxes).
		if ( $is_our_page && ! empty( $_POST['anmeldung'] ) && is_array( $_POST['anmeldung'] ) ) {
			$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
			if ( '-1' === $action || '' === $action ) {
				$action = isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '';
			}
			if ( in_array( $action, array_keys( Flzibf_Logic::status_actions() ), true ) ) {
				$result = self::handle_bulk_action();
				self::redirect_back( $result['code'], $result );
				return;
			}
		}

		// Row-Aktion (GET mit Nonce).
		if ( $is_our_page && ! empty( $_GET['flzibf_aktion'] ) ) {
			$result = self::handle_row_action();
			self::redirect_back( $result['code'], $result );
			return;
		}
	}

	/**
	 * Bulk-Aktion ausführen (testbar, ohne redirect).
	 *
	 * @return array{ok: bool, code: string, changed: int, rejected: int}
	 */
	public static function handle_bulk_action(): array {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return array( 'ok' => false, 'code' => 'forbidden', 'changed' => 0, 'rejected' => 0 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce-Lesezugriff; wp_verify_nonce verifiziert in der unmittelbar folgenden Zeile.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ADMIN ) ) {
			return array( 'ok' => false, 'code' => 'bad_nonce', 'changed' => 0, 'rejected' => 0 );
		}
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		if ( '-1' === $action || '' === $action ) {
			$action = isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '';
		}
		$map = Flzibf_Logic::status_actions();
		if ( ! isset( $map[ $action ] ) ) {
			return array( 'ok' => false, 'code' => 'invalid_action', 'changed' => 0, 'rejected' => 0 );
		}
		$ids = array_map( 'absint', (array) ( $_POST['anmeldung'] ?? array() ) );
		$changed = 0;
		$rejected = 0;
		foreach ( $ids as $id ) {
			if ( ! $id ) {
				continue;
			}
			if ( 'krank' === $action ) {
				$result = Flzibf_Service::set_krank( $id );
			} else {
				$result = Flzibf_Service::set_status( $id, $map[ $action ] );
			}
			if ( $result['ok'] ) {
				++$changed;
			} else {
				++$rejected;
			}
		}
		$code = $rejected > 0 ? ( 'kapazitaet_erreicht' ) : 'ok';
		if ( 0 === $changed && $rejected > 0 ) {
			$code = 'kapazitaet_erreicht';
		}
		return array( 'ok' => $changed > 0 || $rejected > 0, 'code' => $code, 'changed' => $changed, 'rejected' => $rejected );
	}

	/**
	 * Row-Aktion (einzeln bestätigen / warteliste / abmelden).
	 *
	 * @return array{ok: bool, code: string}
	 */
	public static function handle_row_action(): array {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return array( 'ok' => false, 'code' => 'forbidden' );
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ADMIN ) ) {
			return array( 'ok' => false, 'code' => 'bad_nonce' );
		}
		$aktion = sanitize_key( wp_unslash( $_GET['flzibf_aktion'] ?? '' ) );
		$id     = absint( $_GET['anmeldung'] ?? 0 );
		// Fixierung der Teilnehmerliste (Aktion auf der Listenseite, ohne einzelne Anmeldung).
		if ( 'fixieren' === $aktion ) {
			$fortbildung_id = absint( $_GET['fortbildung'] ?? 0 );
			return Flzibf_Service::fixiere_liste( $fortbildung_id );
		}
		if ( 'krank' === $aktion ) {
			if ( ! $id ) {
				return array( 'ok' => false, 'code' => 'invalid_action' );
			}
			$hinweis = isset( $_GET['flzibf_hinweis'] ) ? Flzibf_Logic::clean_text( sanitize_text_field( wp_unslash( $_GET['flzibf_hinweis'] ) ) ) : '';
			return Flzibf_Service::set_krank( $id, $hinweis );
		}
		$map = Flzibf_Logic::status_actions();
		if ( ! $id || ! isset( $map[ $aktion ] ) || 'krank' === $aktion ) {
			return array( 'ok' => false, 'code' => 'invalid_action' );
		}
		return Flzibf_Service::set_status( $id, $map[ $aktion ] );
	}

	/**
	 * Zeilen-Save: Priorität (Wartelisten-Reihenfolge) und/oder interne
	 * Notiz (Tags) einer Anmeldung speichern.
	 *
	 * @return array{ok: bool, code: string}
	 */
	public static function handle_row_save(): array {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return array( 'ok' => false, 'code' => 'forbidden' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce-Lesezugriff; wp_verify_nonce verifiziert in der unmittelbar folgenden Zeile.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ADMIN ) ) {
			return array( 'ok' => false, 'code' => 'bad_nonce' );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ID wird in der naechsten Zeile per absint() gecastet.
		$raw_id    = wp_unslash( $_POST['anmeldung'] ?? 0 );
		$id        = absint( is_array( $raw_id ) ? (int) reset( $raw_id ) : $raw_id );
		$anmeldung = Flzibf_Store::get_anmeldung( $id );
		if ( ! $id || ! $anmeldung ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		if ( array_key_exists( 'priority', $_POST ) ) {
			Flzibf_Store::update_anmeldung_meta( $id, Flzibf_Store::META_PRIORITY, max( 0, absint( $_POST['priority'] ) ) );
		}
		if ( array_key_exists( 'notiz', $_POST ) ) {
			$notiz = is_string( $_POST['notiz'] ) ? sanitize_text_field( wp_unslash( $_POST['notiz'] ) ) : '';
			Flzibf_Store::update_anmeldung_meta( $id, Flzibf_Store::META_NOTIZ, Flzibf_Logic::sanitize_notiz( $notiz ) );
		}
		return array( 'ok' => true, 'code' => 'ok' );
	}

	/**
	 * CSV-Export (admin-post): Capability + Nonce, streamt text/csv.
	 */
	public static function handle_csv_export(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'flz-ibf-anmeldung' ) );
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_CSV ) ) {
			wp_die( esc_html__( 'Ungültiger Nonce.', 'flz-ibf-anmeldung' ) );
		}
		$fortbildung_id = absint( $_GET['fortbildung'] ?? 0 );
		$fortbildung    = Flzibf_Store::get_fortbildung( $fortbildung_id );
		if ( ! $fortbildung ) {
			wp_die( esc_html__( 'Fortbildung nicht gefunden.', 'flz-ibf-anmeldung' ) );
		}
		$csv = Flzibf_Csv::export( $fortbildung_id );
		$filename = 'ibf-anmeldungen-' . $fortbildung_id . '-' . gmdate( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- serverseitig erzeugte CSV-Datei als Download (kein HTML-Kontext).
		exit;
	}

	/**
	 * Teilnehmerliste (Druckansicht) über admin-post: Capability + Nonce,
	 * gibt ein eigenständiges HTML-Dokument mit Unterschriftsfeld aus.
	 */
	public static function handle_teilnehmerliste(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'flz-ibf-anmeldung' ) );
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_LISTE ) ) {
			wp_die( esc_html__( 'Ungültiger Nonce.', 'flz-ibf-anmeldung' ) );
		}
		$fortbildung_id = absint( $_GET['fortbildung'] ?? 0 );
		if ( ! Flzibf_Store::get_fortbildung( $fortbildung_id ) ) {
			wp_die( esc_html__( 'Fortbildung nicht gefunden.', 'flz-ibf-anmeldung' ) );
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=utf-8' );
		}
		echo wp_kses_post( self::render_teilnehmerliste( $fortbildung_id ) );
		if ( ! defined( 'FLZIBF_TESTS' ) ) {
			exit;
		}
	}

	/**
	 * Druckansicht der Teilnehmerliste (nur bestätigte) mit Unterschriftsfeld.
	 *
	 * @return string Vollständiges HTML-Dokument.
	 */
	public static function render_teilnehmerliste( int $fortbildung_id ): string {
		$fortbildung = Flzibf_Store::get_fortbildung( $fortbildung_id );
		if ( ! $fortbildung ) {
			return '';
		}
		$res   = Flzibf_Store::query_anmeldungen(
			$fortbildung_id,
			array(
				'status'   => Flzibf_Logic::STATUS_BESTAETIGT,
				'per_page' => -1,
				'orderby'  => 'name',
				'order'    => 'ASC',
			)
		);
		$teilnehmer = $res['items'];
		ob_start();
		include FLZIBF_ANMELDUNG_DIR . 'templates/teilnehmerliste.php';
		return (string) ob_get_clean();
	}

	/**
	 * Zurück zur Liste redirecten mit Meldungs-Code.
	 */
	private static function redirect_back( string $code, array $result = array() ): void {
		$fortbildung_id = absint( $_REQUEST['fortbildung'] ?? 0 );
		$url = admin_url( 'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG . '&page=' . self::PAGE );
		if ( $fortbildung_id ) {
			$url = add_query_arg( 'fortbildung', $fortbildung_id, $url );
		}
		$args = array( 'flzibf_admin_msg' => $code );
		if ( isset( $result['changed'] ) ) {
			$args['changed'] = (int) $result['changed'];
		}
		if ( isset( $result['rejected'] ) ) {
			$args['rejected'] = (int) $result['rejected'];
		}
		wp_safe_redirect( add_query_arg( $args, $url ) );
		exit;
	}

	/**
	 * Admin-Notices: Ergebnisse der Aktionen, Kapazität, Auswahlmodus, Nachrücker.
	 */
	public static function notices(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		$code = isset( $_GET['flzibf_admin_msg'] ) ? sanitize_key( sanitize_text_field( wp_unslash( $_GET['flzibf_admin_msg'] ) ) ) : '';
		if ( '' === $code ) {
			return;
		}
		$changed  = absint( $_GET['changed'] ?? 0 );
		$rejected = absint( $_GET['rejected'] ?? 0 );
		$map = array(
			'ok'                   => array( 'updated', __( 'Aktion ausgeführt.', 'flz-ibf-anmeldung' ) ),
			'kapazitaet_erreicht'  => array( 'error', __( 'Kapazität erreicht: Weitere Bestätigungen wurden abgelehnt.', 'flz-ibf-anmeldung' ) ),
			'forbidden'            => array( 'error', __( 'Keine Berechtigung für diese Aktion.', 'flz-ibf-anmeldung' ) ),
			'bad_nonce'            => array( 'error', __( 'Sicherheitsprüfung fehlgeschlagen (Nonce).', 'flz-ibf-anmeldung' ) ),
			'invalid_action'       => array( 'error', __( 'Unbekannte Aktion.', 'flz-ibf-anmeldung' ) ),
			'not_found'            => array( 'error', __( 'Anmeldung nicht gefunden.', 'flz-ibf-anmeldung' ) ),
			'nachruecker_vorgeschlagen' => array( 'updated', __( 'Abmeldung erfasst. Ein Nachrücker wurde vorgeschlagen und per E-Mail informiert.', 'flz-ibf-anmeldung' ) ),
			'liste_fixiert'          => array( 'updated', __( 'Teilnehmerliste fixiert. Die bestätigten Teilnehmer wurden per E-Mail informiert.', 'flz-ibf-anmeldung' ) ),
		);
		list( $class, $text ) = $map[ $code ] ?? array( 'updated', __( 'Aktion ausgeführt.', 'flz-ibf-anmeldung' ) );
		if ( $changed > 0 || $rejected > 0 ) {
			$text .= ' ' . sprintf(
				/* translators: 1: Anzahl geändert, 2: Anzahl abgelehnt. */
				__( '(%1$d geändert, %2$d abgelehnt)', 'flz-ibf-anmeldung' ),
				$changed,
				$rejected
			);
		}
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $class ), esc_html( $text ) );
	}

	/**
	 * Admin-Assets nur auf eigenen Screens laden.
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return;
		}
		if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
			$screen_post_type = get_post_type( absint( $_GET['post'] ?? 0 ) );
			if ( Flzibf_Store::CPT_FORTBILDUNG !== $screen_post_type && 'post-new.php' !== $hook ) {
				return;
			}
			wp_enqueue_script(
				'flz-ibf-admin-fields',
				plugins_url( 'assets/js/admin-fields.js', FLZIBF_ANMELDUNG_FILE ),
				array(),
				FLZIBF_ANMELDUNG_VERSION,
				true
			);
			wp_enqueue_style(
				'flz-ibf-admin',
				plugins_url( 'assets/css/admin.css', FLZIBF_ANMELDUNG_FILE ),
				array(),
				FLZIBF_ANMELDUNG_VERSION
			);
			return;
		}
		if ( false !== strpos( (string) $hook, self::PAGE ) ) {
			wp_enqueue_style(
				'flz-ibf-admin',
				plugins_url( 'assets/css/admin.css', FLZIBF_ANMELDUNG_FILE ),
				array(),
				FLZIBF_ANMELDUNG_VERSION
			);
			wp_enqueue_script(
				'flz-ibf-admin-list',
				plugins_url( 'assets/js/admin-list.js', FLZIBF_ANMELDUNG_FILE ),
				array(),
				FLZIBF_ANMELDUNG_VERSION,
				true
			);
		}
	}
}
