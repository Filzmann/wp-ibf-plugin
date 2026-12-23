<?php
/**
 * Einstellungsseite: Absender für E-Mails.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings-API-Seite unter dem Fortbildungs-Menü.
 */
final class Flzibf_Settings {

	const PAGE_SLUG  = 'flzibf_einstellungen';
	const NONCE_SAVE = 'flzibf_settings_save';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
	}

	/**
	 * Speichern der Einstellungen mit flzibf_verwaltung + Nonce.
	 * (options.php würde manage_options verlangen; die Rolle flzibf_verwalter
	 * soll den Absender ebenfalls konfigurieren dürfen.)
	 */
	public static function handle_save(): void {
		$result = self::handle_save_request();
		if ( null === $result ) {
			return;
		}
		wp_safe_redirect( $result['redirect'] );
		exit;
	}

	/**
	 * Save-Request prüfen und ausführen (testbar, ohne redirect/exit).
	 *
	 * @return array|null Null wenn kein Save-Request vorliegt.
	 */
	public static function handle_save_request(): ?array {
		if ( empty( $_POST['flzibf_settings_save'] ) ) {
			return null;
		}
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			return array( 'ok' => false, 'code' => 'forbidden', 'redirect' => '' );
		}
		$nonce = isset( $_POST['_wpnonce_save'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_save'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SAVE ) ) {
			return array( 'ok' => false, 'code' => 'bad_nonce', 'redirect' => '' );
		}
		$name  = isset( $_POST[ Flzibf_Mailer::OPTION_SENDER_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ Flzibf_Mailer::OPTION_SENDER_NAME ] ) ) : '';
		$email = isset( $_POST[ Flzibf_Mailer::OPTION_SENDER_EMAIL ] ) ? sanitize_email( wp_unslash( $_POST[ Flzibf_Mailer::OPTION_SENDER_EMAIL ] ) ) : '';
		update_option( Flzibf_Mailer::OPTION_SENDER_NAME, self::sanitize_name( $name ) );
		update_option( Flzibf_Mailer::OPTION_SENDER_EMAIL, self::sanitize_email( $email ) );

		// Erinnerungs-Mail: n Tage vor Veranstaltung (0 = aus, max. 30).
		$tage_raw = isset( $_POST[ Flzibf_Mailer::OPTION_ERINNERUNG_TAGE ] ) ? sanitize_text_field( wp_unslash( $_POST[ Flzibf_Mailer::OPTION_ERINNERUNG_TAGE ] ) ) : '';
		$tage     = max( 0, min( 30, (int) $tage_raw ) );
		update_option( Flzibf_Mailer::OPTION_ERINNERUNG_TAGE, $tage );

		// Aufbewahrungsfrist in Monaten (0 = deaktiviert, max. 120, Default 12).
		$monate_raw = isset( $_POST[ Flzibf_Service::OPTION_AUFBEWAHRUNG_MONATE ] ) ? sanitize_text_field( wp_unslash( $_POST[ Flzibf_Service::OPTION_AUFBEWAHRUNG_MONATE ] ) ) : '';
		update_option( Flzibf_Service::OPTION_AUFBEWAHRUNG_MONATE, self::sanitize_monate( $monate_raw ) );

		// Mail-Templates (Betreff + Text je Mailtyp; leer = Default).
		foreach ( Flzibf_Mailer::mail_types() as $key ) {
			$subj = isset( $_POST[ Flzibf_Mailer::option_subject( $key ) ] ) ? sanitize_text_field( wp_unslash( $_POST[ Flzibf_Mailer::option_subject( $key ) ] ) ) : '';
			$body = isset( $_POST[ Flzibf_Mailer::option_body( $key ) ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ Flzibf_Mailer::option_body( $key ) ] ) ) : '';
			update_option( Flzibf_Mailer::option_subject( $key ), Flzibf_Logic::clean_text( $subj ) );
			update_option( Flzibf_Mailer::option_body( $key ), self::sanitize_template_body( $body ) );
		}
		$url = add_query_arg(
			array(
				'post_type'        => Flzibf_Store::CPT_FORTBILDUNG,
				'page'             => self::PAGE_SLUG,
				'flzibf_updated'  => '1',
			),
			admin_url( 'edit.php' )
		);
		return array( 'ok' => true, 'code' => 'ok', 'redirect' => $url );
	}

	/**
	 * Optionen registrieren und sanitizen.
	 */
	public static function register_settings(): void {
		register_setting(
			'flzibf_settings',
			Flzibf_Mailer::OPTION_SENDER_NAME,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_name' ),
				'default'           => '',
			)
		);
		register_setting(
			'flzibf_settings',
			Flzibf_Mailer::OPTION_SENDER_EMAIL,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_email' ),
				'default'           => '',
			)
		);
		register_setting(
			'flzibf_settings',
			Flzibf_Mailer::OPTION_ERINNERUNG_TAGE,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_tage' ),
				'default'           => 3,
			)
		);
		register_setting(
			'flzibf_settings',
			Flzibf_Service::OPTION_AUFBEWAHRUNG_MONATE,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_monate' ),
				'default'           => 12,
			)
		);
		foreach ( Flzibf_Mailer::mail_types() as $key ) {
			register_setting(
				'flzibf_settings',
				Flzibf_Mailer::option_subject( $key ),
				array(
					'type'              => 'string',
					'sanitize_callback' => array( __CLASS__, 'sanitize_name' ),
					'default'           => '',
				)
			);
			register_setting(
				'flzibf_settings',
				Flzibf_Mailer::option_body( $key ),
				array(
					'type'              => 'string',
					'sanitize_callback' => array( __CLASS__, 'sanitize_template_body' ),
					'default'           => '',
				)
			);
		}
	}

	public static function sanitize_tage( $value ): int {
		return max( 0, min( 30, (int) $value ) );
	}

	/**
	 * Aufbewahrungsfrist in Monaten: Ganzzahl 0..120 (0 = deaktiviert).
	 */
	public static function sanitize_monate( $value ): int {
		return max( 0, min( 120, (int) $value ) );
	}

	/**
	 * Template-Text: Tags entfernen, Zeilenumbrüche erhalten, Länge begrenzen.
	 */
	public static function sanitize_template_body( $value ): string {
		$value = sanitize_textarea_field( (string) $value );
		return mb_substr( $value, 0, 5000 );
	}

	public static function sanitize_name( $value ): string {
		return Flzibf_Logic::clean_text( (string) $value );
	}

	/**
	 * Anzeige-Label eines Mailtyps auf der Einstellungsseite.
	 */
	public static function mail_type_label( string $key ): string {
		$labels = array(
			Flzibf_Mailer::MAIL_EINGANG    => __( 'Eingangsbestätigung (nach Anmeldung)', 'flz-ibf-anmeldung' ),
			Flzibf_Mailer::MAIL_ZUSAGE     => __( 'Zusage (nach Bestätigung)', 'flz-ibf-anmeldung' ),
			Flzibf_Mailer::MAIL_WARTELISTE => __( 'Wartelisten-Info', 'flz-ibf-anmeldung' ),
			Flzibf_Mailer::MAIL_PLATZ_FREI => __( 'Info: Platz frei (Nachrücker)', 'flz-ibf-anmeldung' ),
			Flzibf_Mailer::MAIL_FIXIERT    => __( 'Teilnehmerliste fixiert', 'flz-ibf-anmeldung' ),
			Flzibf_Mailer::MAIL_ERINNERUNG => __( 'Erinnerung n Tage vor Veranstaltung', 'flz-ibf-anmeldung' ),
		);
		return $labels[ $key ] ?? $key;
	}

	public static function sanitize_email( $value ): string {
		$value = Flzibf_Logic::normalize_email( (string) $value );
		return Flzibf_Logic::is_valid_email( $value ) ? $value : '';
	}

	/**
	 * Untermenü anlegen.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG,
			__( 'IBF-Einstellungen', 'flz-ibf-anmeldung' ),
			__( 'IBF-Einstellungen', 'flz-ibf-anmeldung' ),
			Flzibf_Capabilities::CAP,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Einstellungsseite rendern.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( Flzibf_Capabilities::CAP ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'flz-ibf-anmeldung' ) );
		}
		if ( ! empty( $_GET['flzibf_updated'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Einstellungen gespeichert.', 'flz-ibf-anmeldung' ) . '</p></div>';
		}
		$templates = array();
		foreach ( Flzibf_Mailer::mail_types() as $key ) {
			$templates[ $key ] = array(
				'label'   => self::mail_type_label( $key ),
				'subject' => (string) get_option( Flzibf_Mailer::option_subject( $key ), '' ),
				'body'    => (string) get_option( Flzibf_Mailer::option_body( $key ), '' ),
				'default' => Flzibf_Mailer::default_body( $key ),
			);
		}
		$sender_name      = (string) get_option( Flzibf_Mailer::OPTION_SENDER_NAME, '' );
		$sender_email     = (string) get_option( Flzibf_Mailer::OPTION_SENDER_EMAIL, '' );
		$erinnerung_tage  = (int) get_option( Flzibf_Mailer::OPTION_ERINNERUNG_TAGE, 3 );
		$aufbewahrung_monate = (int) get_option( Flzibf_Service::OPTION_AUFBEWAHRUNG_MONATE, 12 );
		$form_action      = add_query_arg(
			array(
				'post_type' => Flzibf_Store::CPT_FORTBILDUNG,
				'page'      => self::PAGE_SLUG,
			),
			admin_url( 'edit.php' )
		);
		include FLZIBF_ANMELDUNG_DIR . 'templates/admin-settings.php';
	}
}
