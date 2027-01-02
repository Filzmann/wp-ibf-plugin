<?php
/**
 * Frontend: Shortcode, Gutenberg-Block, Anmelde-Handler und Token-Abmeldung.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Öffentliche Anmeldeseite ohne Login-Pflicht.
 */
final class Flzibf_Frontend {

	const NONCE_SUBMIT = 'flzibf_anmeldung_submit';
	const ACTION_SUBMIT = 'flzibf_anmeldung_submit';
	const MSG_PARAM    = 'flzibf_msg';
	const TOKEN_PARAM  = 'flzibf_abmeldung';
	const THROTTLE_MAX = 5;
	const THROTTLE_SECONDS = 600;

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_shortcode( 'flzibf_anmeldung', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ), 20 );
		add_action( 'admin_post_' . self::ACTION_SUBMIT, array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_SUBMIT, array( __CLASS__, 'handle_submit' ) );
		add_action( 'init', array( __CLASS__, 'handle_abmeldung' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		// Priorität 8: vor do_blocks (9) und do_shortcode (11), damit die
		// Roh-Marker im Inhalt erkannt werden und nichts doppelt rendert.
		add_filter( 'the_content', array( __CLASS__, 'append_form_on_single' ), 8 );
	}

	/**
	 * Auf der Fortbildungs-Einzelansicht das Formular automatisch anhängen,
	 * sofern der Inhalt nicht bereits Shortcode oder Block enthält.
	 */
	public static function append_form_on_single( string $content ): string {
		if ( ! is_singular( Flzibf_Store::CPT_FORTBILDUNG ) ) {
			return $content;
		}
		if ( has_shortcode( $content, 'flzibf_anmeldung' ) || has_block( 'flz-ibf/anmeldung', $content ) ) {
			return $content;
		}
		$form = self::render_form( get_queried_object_id() );
		if ( '' === $form ) {
			return $content;
		}
		return $content . $form;
	}

	/**
	 * Gutenberg-Block registrieren (dynamisch, serverseitiges Rendering).
	 */
	public static function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'flz-ibf-anmeldung-block',
			plugins_url( 'assets/js/block.js', FLZIBF_ANMELDUNG_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-server-side-render' ),
			FLZIBF_ANMELDUNG_VERSION,
			true
		);
		register_block_type(
			'flz-ibf/anmeldung',
			array(
				'editor_script'   => 'flz-ibf-anmeldung-block',
				'attributes'      => array(
					'fortbildungId' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Block-Rendering: Attribut fortbildungId, sonst aktuelle Seite,
	 * sonst Übersicht aller sichtbaren Fortbildungen.
	 */
	public static function render_block( $attributes ): string {
		$id = absint( $attributes['fortbildungId'] ?? 0 );
		if ( ! $id && is_singular( Flzibf_Store::CPT_FORTBILDUNG ) ) {
			$id = get_queried_object_id();
		}
		if ( ! $id ) {
			return self::render_list();
		}
		return self::render_form( $id );
	}

	/**
	 * Shortcode [flzibf_anmeldung id="123"]; ohne id aktuelle Fortbildung,
	 * sonst Übersicht aller sichtbaren Fortbildungen.
	 */
	public static function render_shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, 'flzibf_anmeldung' );
		$id   = absint( $atts['id'] );
		if ( ! $id && is_singular( Flzibf_Store::CPT_FORTBILDUNG ) ) {
			$id = get_queried_object_id();
		}
		if ( ! $id ) {
			return self::render_list();
		}
		return self::render_form( $id );
	}

	/**
	 * Öffentliche Übersicht aller sichtbaren Fortbildungen als Karten
	 * (Shared-UI), jeweils mit Anmelde-Panel (offen bis Anmeldeschluss).
	 */
	public static function render_list(): string {
		self::enqueue_frontend_style();
		$karten = array();
		foreach ( Flzibf_Store::visible_fortbildungen() as $fortbildung ) {
			$offen    = Flzibf_Logic::is_anmeldung_offen( $fortbildung['anmeldeschluss'] );
			$karten[] = array(
				'fortbildung' => $fortbildung,
				'card_args'   => self::card_args( $fortbildung, $offen ),
				'panel_html'  => $offen ? self::registration_panel( $fortbildung ) : '',
			);
		}
		return self::notice_html() . self::render_template(
			'frontend-list.php',
			array( 'karten' => $karten )
		);
	}

	/**
	 * Karten-Argumente (flzlib_ui card) für eine Fortbildung.
	 *
	 * @param array $fortbildung Normalisierte Fortbildung.
	 * @param bool  $offen       Anmeldung offen?
	 */
	public static function card_args( array $fortbildung, bool $offen ): array {
		$meta = array();
		if ( '' !== $fortbildung['datum'] ) {
			$meta[ __( 'Datum', 'flz-ibf-anmeldung' ) ] = Flzibf_Logic::anzeige_datum( (string) $fortbildung['datum'] )
				. ( '' !== $fortbildung['uhrzeit'] ? ' ' . $fortbildung['uhrzeit'] . ' ' . __( 'Uhr', 'flz-ibf-anmeldung' ) : '' );
		}
		if ( '' !== $fortbildung['ort'] ) {
			$meta[ __( 'Ort', 'flz-ibf-anmeldung' ) ] = $fortbildung['ort'];
		}
		if ( '' !== $fortbildung['zielgruppe'] ) {
			$meta[ __( 'Zielgruppe', 'flz-ibf-anmeldung' ) ] = $fortbildung['zielgruppe'];
		}
		if ( '' !== $fortbildung['anmeldeschluss'] ) {
			$meta[ __( 'Anmeldeschluss', 'flz-ibf-anmeldung' ) ] = Flzibf_Logic::anzeige_datum( (string) $fortbildung['anmeldeschluss'] );
		}
		$meta[ __( 'Plätze', 'flz-ibf-anmeldung' ) ] = self::plaetze_text( $fortbildung );

		$actions   = array();
		$permalink = (string) get_permalink( $fortbildung['id'] );
		if ( '' !== $permalink ) {
			$details_label = __( 'Details', 'flz-ibf-anmeldung' );
			$actions[]     = array(
				'href'     => $permalink,
				'label'    => $details_label,
				'variant'  => 'secondary',
				'icon'     => 'view',
				'icon_alt' => $details_label,
			);
		}
		return array(
			'class'   => 'flz-ibf-card-inner',
			'title'   => $fortbildung['title'],
			'meta'    => $meta,
			'badge'   => $offen ? '' : __( 'Anmeldung geschlossen', 'flz-ibf-anmeldung' ),
			'actions' => $actions,
		);
	}

	/**
	 * Anmelde-Panel (flzlib_ui floating_action_panel) mit Formular für eine
	 * Fortbildung mit offener Anmeldung.
	 */
	public static function registration_panel( array $fortbildung ): string {
		$form_html = self::render_template(
			'frontend-form-fields.php',
			array(
				'fortbildung'  => $fortbildung,
				'action_url'   => admin_url( 'admin-post.php?action=' . self::ACTION_SUBMIT ),
				'nonce_action' => self::NONCE_SUBMIT,
			)
		);
		return flzlib_ui()->floating_action_panel(
			array(
				'id'             => 'flz-ibf-anmeldung-' . (int) $fortbildung['id'],
				'title'          => sprintf(
					/* translators: %s: Titel der Fortbildung. */
					__( 'Anmeldung: %s', 'flz-ibf-anmeldung' ),
					$fortbildung['title']
				),
				'button_label'   => __( 'Anmelden', 'flz-ibf-anmeldung' ),
				'button_icon'    => 'forms',
				'button_variant' => 'primary',
				'content'        => $form_html,
				'class'          => 'flz-ibf-anmelde-panel',
			)
		);
	}

	/**
	 * Frontend-Assets (eigenes CSS + Shared-UI CSS/JS für Karten und Panel)
	 * enqueuen.
	 */
	private static function enqueue_frontend_style(): void {
		wp_enqueue_style(
			'flz-ibf-anmeldung-frontend',
			plugins_url( 'assets/css/frontend.css', FLZIBF_ANMELDUNG_FILE ),
			array( 'flz-ui-components' ),
			FLZIBF_ANMELDUNG_VERSION
		);
		wp_enqueue_script( 'flz-ui-components' );
	}

	/**
	 * Platzanzeige für eine Fortbildung: aktive Anmeldungen gegen Kapazität.
	 */
	public static function plaetze_text( array $fortbildung ): string {
		$kap = (int) $fortbildung['kapazitaet'];
		if ( $kap <= 0 ) {
			return __( 'keine Begrenzung hinterlegt', 'flz-ibf-anmeldung' );
		}
		$aktiv = Flzibf_Store::count_active_anmeldungen( (int) $fortbildung['id'] );
		$frei  = max( 0, $kap - $aktiv );
		return sprintf(
			/* translators: 1: freie Plätze, 2: Kapazität gesamt. */
			__( '%1$d frei von %2$d Plätzen', 'flz-ibf-anmeldung' ),
			$frei,
			$kap
		);
	}

	/**
	 * Formular (offen) oder Info (geschlossen) rendern.
	 */
	public static function render_form( int $fortbildung_id ): string {
		$fortbildung = Flzibf_Store::get_fortbildung( $fortbildung_id );
		if ( ! $fortbildung ) {
			// Hinweis nur für die Verwaltung; Gäste sehen nichts.
			if ( $fortbildung_id && current_user_can( Flzibf_Capabilities::CAP ) ) {
				return '<p class="flz-ibf-notice flz-ibf-notice-info">'
					. esc_html__( 'IBF-Anmeldung: Diese ID ist keine Fortbildung. Bitte im Block/Shortcode eine gültige Fortbildung-ID setzen oder das Formular auf der Fortbildungsseite platzieren.', 'flz-ibf-anmeldung' )
					. '</p>';
			}
			return '';
		}
		if ( ! $fortbildung['sichtbar'] ) {
			return '';
		}
		self::enqueue_frontend_style();
		$notice = self::notice_html();
		if ( ! Flzibf_Logic::is_anmeldung_offen( $fortbildung['anmeldeschluss'] ) ) {
			return $notice . self::render_template(
				'frontend-closed.php',
				array( 'fortbildung' => $fortbildung )
			);
		}
		return $notice . self::render_template(
			'frontend-form.php',
			array(
				'fortbildung'  => $fortbildung,
				'action_url'   => admin_url( 'admin-post.php?action=' . self::ACTION_SUBMIT ),
				'nonce_action' => self::NONCE_SUBMIT,
			)
		);
	}

	/**
	 * Frontend-CSS nur laden, wenn die Seite das Formular enthält.
	 */
	public static function enqueue_assets(): void {
		if ( is_singular( Flzibf_Store::CPT_FORTBILDUNG ) ) {
			self::enqueue_frontend_style();
			return;
		}
		$post = get_post( get_queried_object_id() );
		if ( $post && ( has_shortcode( $post->post_content, 'flzibf_anmeldung' ) || has_block( 'flz-ibf/anmeldung', $post->post_content ) ) ) {
			self::enqueue_frontend_style();
		}
	}

	/**
	 * POST-Handler für das Anmeldeformular (admin-post, auch nopriv).
	 */
	public static function handle_submit(): void {
		$result = self::handle_submit_request();
		wp_safe_redirect( $result['redirect'] );
		exit;
	}

	/**
	 * Request-Prüfung und Ausführung (testbar, ohne redirect/exit).
	 *
	 * @return array{ok: bool, code: string, redirect: string}
	 */
	public static function handle_submit_request(): array {
		$base = array( 'ok' => false, 'code' => 'error', 'redirect' => home_url( '/' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce-Lesezugriff; wp_verify_nonce verifiziert in der unmittelbar folgenden Zeile.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SUBMIT ) ) {
			return array( 'ok' => false, 'code' => 'bad_nonce', 'redirect' => home_url( '/' ) );
		}

		// Honeypot: Feld "homepage" ist für Menschen unsichtbar.
		if ( ! empty( $_POST['homepage'] ) ) {
			return array( 'ok' => false, 'code' => 'honeypot', 'redirect' => home_url( '/' ) );
		}

		if ( self::is_throttled() ) {
			return array( 'ok' => false, 'code' => 'throttled', 'redirect' => home_url( '/' ) );
		}
		self::register_attempt();

		$fortbildung_id = absint( $_POST['fortbildung_id'] ?? 0 );
		$result = Flzibf_Service::submit(
			array(
				'fortbildung_id' => $fortbildung_id,
				'name'           => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'email'          => isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '',
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Felder-Array wird serverseitig feldweise validiert/sanitized.
				'felder'         => isset( $_POST['felder'] ) && is_array( $_POST['felder'] ) ? wp_unslash( $_POST['felder'] ) : array(),
			)
		);
		$redirect = home_url( '/' );
		if ( $fortbildung_id ) {
			$permalink = get_permalink( $fortbildung_id );
			if ( $permalink ) {
				$redirect = $permalink;
			}
		}
		$redirect = add_query_arg( self::MSG_PARAM, $result['code'], $redirect );
		$result['redirect'] = $redirect;
		return $result;
	}

	/**
	 * Throttling: max. THROTTLE_MAX Versuche pro IP und Zeitfenster.
	 */
	private static function throttle_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'flzibf_thr_' . hash( 'sha256', $ip );
	}

	private static function is_throttled(): bool {
		return (int) get_transient( self::throttle_key() ) >= self::THROTTLE_MAX;
	}

	private static function register_attempt(): void {
		$key  = self::throttle_key();
		$curr = (int) get_transient( $key );
		set_transient( $key, $curr + 1, self::THROTTLE_SECONDS );
	}

	/**
	 * Token-Abmeldung über GET-Link (Self-Service, ohne Login).
	 */
	public static function handle_abmeldung(): void {
		$result = self::handle_abmeldung_request();
		if ( null === $result ) {
			return;
		}
		wp_safe_redirect( $result['redirect'] );
		exit;
	}

	/**
	 * Token-Abmeldung ausführen (testbar, ohne redirect/exit).
	 *
	 * @return array|null Null wenn kein Token im Request.
	 */
	public static function handle_abmeldung_request(): ?array {
		if ( empty( $_GET[ self::TOKEN_PARAM ] ) ) {
			return null;
		}
		$token = sanitize_text_field( wp_unslash( $_GET[ self::TOKEN_PARAM ] ) );
		$id    = Flzibf_Store::find_by_token( $token );
		$redirect = home_url( '/' );
		if ( $id ) {
			$anmeldung = Flzibf_Store::get_anmeldung( $id );
			if ( $anmeldung && $anmeldung['fortbildung_id'] ) {
				$permalink = get_permalink( $anmeldung['fortbildung_id'] );
				if ( $permalink ) {
					$redirect = $permalink;
				}
			}
		}
		$result = Flzibf_Service::abmelden_by_token( $token );
		// Erfolgsmeldung für die Abmeldung statt generischer Anmelde-Notice.
		$msg_code = $result['ok'] ? 'abgemeldet' : $result['code'];
		$result['redirect'] = add_query_arg( self::MSG_PARAM, $msg_code, $redirect );
		return $result;
	}

	/**
	 * Hinweis-HTML aus dem MSG-Query-Parameter (serverseitig auf Codes gemappt).
	 */
	public static function notice_html(): string {
		if ( empty( $_GET[ self::MSG_PARAM ] ) ) {
			return '';
		}
		$code = sanitize_key( wp_unslash( $_GET[ self::MSG_PARAM ] ) );
		$map  = array(
			'ok'                     => __( 'Vielen Dank für Ihre Anmeldung. Sie erhalten in Kürze eine Eingangsbestätigung per E-Mail. Die Zusage erfolgt erst nach dem Anmeldeschluss.', 'flz-ibf-anmeldung' ),
			'duplicate'              => __( 'Für diese E-Mail-Adresse liegt bereits eine aktive Anmeldung vor.', 'flz-ibf-anmeldung' ),
			'closed'                 => __( 'Der Anmeldeschluss ist vorbei; Anmeldungen sind nicht mehr möglich.', 'flz-ibf-anmeldung' ),
			'not_visible'            => __( 'Diese Fortbildung ist derzeit nicht sichtbar.', 'flz-ibf-anmeldung' ),
			'invalid'                => __( 'Bitte prüfen Sie Ihre Angaben (Pflichtfelder und Zusatzfelder).', 'flz-ibf-anmeldung' ),
			'not_found'              => __( 'Die Fortbildung wurde nicht gefunden.', 'flz-ibf-anmeldung' ),
			'throttled'              => __( 'Zu viele Versuche. Bitte versuchen Sie es später erneut.', 'flz-ibf-anmeldung' ),
			'abgemeldet'             => __( 'Ihre Anmeldung wurde abgemeldet.', 'flz-ibf-anmeldung' ),
			'ok_abmeldung'           => __( 'Ihre Anmeldung wurde abgemeldet.', 'flz-ibf-anmeldung' ),
			'not_found_abmeldung'    => __( 'Der Abmeldelink ist ungültig oder bereits verwendet.', 'flz-ibf-anmeldung' ),
			'already'                => __( 'Diese Anmeldung ist bereits abgemeldet.', 'flz-ibf-anmeldung' ),
			'nachruecker_vorgeschlagen' => __( 'Ihre Anmeldung wurde abgemeldet.', 'flz-ibf-anmeldung' ),
		);
		$text = $map[ $code ] ?? __( 'Ihre Anmeldung wurde verarbeitet.', 'flz-ibf-anmeldung' );
		if ( in_array( $code, array( 'ok', 'abgemeldet', 'ok_abmeldung', 'nachruecker_vorgeschlagen' ), true ) ) {
			return '<p class="flz-ibf-notice flz-ibf-notice-ok" role="status">' . esc_html( $text ) . '</p>';
		}
		return '<p class="flz-ibf-notice flz-ibf-notice-error" role="alert">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Template rendern.
	 */
	public static function render_template( string $template, array $vars ): string {
		$file = FLZIBF_ANMELDUNG_DIR . 'templates/' . $template;
		if ( ! is_readable( $file ) ) {
			return '';
		}
		extract( $vars, EXTR_SKIP );
		ob_start();
		include $file;
		return (string) ob_get_clean();
	}
}
