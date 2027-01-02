<?php
/**
 * REST-Rückkanal NC→WP (Vertrag flzibf-wp-sync-v1, §6.2).
 *
 * Alle Routen verlangen eine gültige HMAC-Signatur (permission_callback).
 * Nonce-Alternative: Maschinen-Clients ohne Session können keine Nonce halten;
 * der Schutz erfolgt stattdessen über HMAC-SHA256 + Replay-Fenster (dokumentiert
 * im Vertrag §3).
 *
 * @package flzibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signierte REST-Endpunkte: Events von NC, Vollabzug (Pull), Healthcheck.
 */
final class Flzibf_Sync_Rest {

	const NAMESPACE = 'flzibf/v1';
	const KNOWN_EVENTS = array(
		'fortbildung.created',
		'fortbildung.updated',
		'fortbildung.deleted',
		'anmeldung.created',
		'anmeldung.updated',
		'anmeldung.deleted',
		'sync.ack',
	);

	/**
	 * Routen registrieren (rest_api_init).
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/sync/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_event_request' ),
				'permission_callback' => array( __CLASS__, 'hmac_permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/sync/full',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_full_request' ),
				'permission_callback' => array( __CLASS__, 'hmac_permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/sync/health',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_health_request' ),
				'permission_callback' => array( __CLASS__, 'hmac_permission' ),
			)
		);
	}

	/**
	 * permission_callback: HMAC-Verifikation des Requests.
	 *
	 * @param mixed $request WP_REST_Request
	 */
	public static function hmac_permission( $request ): bool {
		$headers = self::headers_from_request( $request );
		$body    = self::body_from_request( $request );
		return self::verify_headers( $headers, $body );
	}

	/**
	 * Header aus WP_REST_Request extrahieren (kleingeschriebene Namen).
	 *
	 * @param mixed $request
	 * @return array<string, string>
	 */
	public static function headers_from_request( $request ): array {
		if ( is_object( $request ) && method_exists( $request, 'get_headers' ) ) {
			// WP kanonisiert Header-Namen kleingeschrieben mit Unterstrichen.
			$raw = array();
			foreach ( (array) $request->get_headers() as $name => $value ) {
				$raw[ str_replace( '-', '_', strtolower( (string) $name ) ) ] = $value;
			}
			$out = array();
			foreach ( array( 'x_flz_sync_timestamp', 'x_flz_sync_signature' ) as $key ) {
				$out[ $key ] = is_array( $raw[ $key ] ?? null ) ? (string) reset( $raw[ $key ] ) : (string) ( $raw[ $key ] ?? '' );
			}
			return $out;
		}
		return array();
	}

	/**
	 * Body aus WP_REST_Request extrahieren.
	 *
	 * @param mixed $request
	 */
	public static function body_from_request( $request ): string {
		if ( is_object( $request ) && method_exists( $request, 'get_body' ) ) {
			return (string) $request->get_body();
		}
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) {
			$params = $request->get_json_params();
			return is_array( $params ) ? (string) wp_json_encode( $params ) : '';
		}
		return '';
	}

	/**
	 * Signatur aus Header-Array prüfen.
	 *
	 * @param array<string, string> $headers kleingeschriebene Header-Namen
	 */
	public static function verify_headers( array $headers, string $body, ?int $now = null ): bool {
		$ts  = (string) ( $headers['x_flz_sync_timestamp'] ?? '' );
		$sig = (string) ( $headers['x_flz_sync_signature'] ?? '' );
		return Flzibf_Sync_Signing::verify( Flzibf_Sync_Signing::secret(), $ts, $sig, $body, $now );
	}

	/**
	 * Signatur-Fehlercode bestimmen (für gezielte Negativtest-Antworten).
	 */
	public static function signature_error_code( array $headers, string $body, ?int $now = null ): string {
		$ts  = (string) ( $headers['x_flz_sync_timestamp'] ?? '' );
		$now = $now ?? Flzibf_Sync_Signing::timestamp();
		if ( preg_match( '/^\d{1,15}$/', $ts ) && abs( $now - (int) $ts ) > Flzibf_Sync_Signing::REPLAY_WINDOW ) {
			return 'signature_expired';
		}
		return 'invalid_signature';
	}

	/**
	 * POST /sync/event — Route-Callback (WP_REST_Request) als dünner Adapter.
	 *
	 * @param mixed $request
	 * @return array{status: int, body: array<string, mixed>}
	 */
	public static function handle_event_request( $request ): array {
		return self::handle_event( self::headers_from_request( $request ), self::body_from_request( $request ) );
	}

	/**
	 * GET /sync/full — Vollabzug für NC (Pull des initialen Vollabgleichs).
	 *
	 * @param mixed $request
	 * @return array{status: int, body: array<string, mixed>}
	 */
	public static function handle_full_request( $request ): array {
		$headers = self::headers_from_request( $request );
		$body    = self::body_from_request( $request );
		if ( ! self::verify_headers( $headers, $body ) ) {
			return array(
				'status' => 401,
				'body'   => array( 'ok' => false, 'error' => self::signature_error_code( $headers, $body ) ),
			);
		}
		return array(
			'status' => 200,
			'body'   => array(
				'ok'       => true,
				'contract' => 'flzibf-wp-sync-v1',
				'payload'  => Flzibf_Sync_Core::full_payload(),
			),
		);
	}

	/**
	 * GET /sync/health — signierter Healthcheck für NC.
	 *
	 * @param mixed $request
	 * @return array{status: int, body: array<string, mixed>}
	 */
	public static function handle_health_request( $request ): array {
		$headers = self::headers_from_request( $request );
		$body    = self::body_from_request( $request );
		if ( ! self::verify_headers( $headers, $body ) ) {
			return array(
				'status' => 401,
				'body'   => array( 'ok' => false, 'error' => self::signature_error_code( $headers, $body ) ),
			);
		}
		return array( 'status' => 200, 'body' => array( 'ok' => true ) );
	}

	/**
	 * Kernlogik Event-Verarbeitung (testbar ohne WP_REST_Request).
	 *
	 * @param array<string, string> $headers kleingeschriebene Header-Namen
	 * @return array{status: int, body: array<string, mixed>}
	 */
	public static function handle_event( array $headers, string $body, ?int $now = null ): array {
		if ( ! self::verify_headers( $headers, $body, $now ) ) {
			return array(
				'status' => 401,
				'body'   => array( 'ok' => false, 'error' => self::signature_error_code( $headers, $body, $now ) ),
			);
		}
		$envelope = json_decode( $body, true );
		if ( ! is_array( $envelope ) ) {
			return self::fail( 400, 'invalid_payload' );
		}
		if ( (string) ( $envelope['contract'] ?? '' ) !== 'flzibf-wp-sync-v1' ) {
			return self::fail( 400, 'invalid_contract' );
		}
		$event = (string) ( $envelope['event'] ?? '' );
		if ( ! in_array( $event, self::KNOWN_EVENTS, true ) ) {
			return self::fail( 400, 'unknown_event' );
		}
		if ( (string) ( $envelope['source'] ?? '' ) !== 'nc' ) {
			return self::fail( 400, 'invalid_payload' );
		}
		$event_id = (string) ( $envelope['event_id'] ?? '' );
		if ( '' !== $event_id && self::event_seen( $event_id ) ) {
			return array( 'status' => 200, 'body' => array( 'ok' => true, 'duplicate' => true ) );
		}
		$payload = is_array( $envelope['payload'] ?? null ) ? $envelope['payload'] : array();
		self::$last_created_post_id = 0;
		$result  = self::apply_event( $event, $payload );
		if ( null !== $result ) {
			return $result;
		}
		if ( '' !== $event_id ) {
			self::mark_event_seen( $event_id );
		}
		$body = array( 'ok' => true );
		if ( self::$last_created_post_id > 0 ) {
			// NC-erzeugte Fortbildung: echte WP-Post-ID zurückmelden (Vertrag §11).
			$body['wp_post_id'] = self::$last_created_post_id;
		}
		return array( 'status' => 200, 'body' => $body );
	}

	/**
	 * Wird beim Anlegen eines WP-Posts aus einem NC-Event gesetzt, damit die
	 * Antwort die echte Post-ID enthalten kann (NC-Platzhalter < 0).
	 */
	private static int $last_created_post_id = 0;

	/**
	 * Event anwenden (Rückkanal NC→WP). Liefert Fehler-Antwort oder null.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 */
	private static function apply_event( string $event, array $payload ): ?array {
		switch ( $event ) {
			case 'sync.ack':
				$id = absint( $payload['wp_anmeldung_id'] ?? 0 );
				if ( ! $id || ! Flzibf_Sync_Core::ack_anmeldung( $id ) ) {
					return self::fail( 404, 'unknown_reference' );
				}
				return null;
			case 'fortbildung.created':
			case 'fortbildung.updated':
				$raw_id = (int) ( $payload['wp_post_id'] ?? 0 );
				if ( 0 === $raw_id ) {
					return self::fail( 422, 'invalid_payload' );
				}
				if ( 'fortbildung.created' === $event && $raw_id < 0 && ! Flzibf_Store::get_fortbildung( abs( $raw_id ) ) ) {
					// NC-seitig erzeugt (reservierter negativer Platzhalter, Vertrag §11):
					// WP legt den Post mit echter ID an und meldet sie in der Antwort zurück.
					$id = self::insert_fortbildung_post( (string) ( $payload['title'] ?? '' ), (string) ( $payload['kurzbeschreibung'] ?? '' ) );
					if ( ! $id ) {
						return self::fail( 500, 'invalid_payload' );
					}
					update_post_meta( $id, '_flzibf_nc_ref', (string) $raw_id );
					self::$last_created_post_id = $id;
					self::apply_fortbildung_payload( $id, $payload, true );
					return null;
				}
				$id = absint( $raw_id );
				$fb = Flzibf_Store::get_fortbildung( $id );
				if ( ! $fb ) {
					return self::fail( 404, 'unknown_reference' );
				}
				self::apply_fortbildung_payload( $id, $payload );
				return null;
			case 'fortbildung.deleted':
				$id = absint( $payload['wp_post_id'] ?? 0 );
				if ( $id && Flzibf_Store::get_fortbildung( $id ) ) {
					Flzibf_Sync_Core::$suppress_dispatch = true;
					try {
						wp_delete_post( $id, true );
					} finally {
						Flzibf_Sync_Core::$suppress_dispatch = false;
					}
				} elseif ( $id ) {
					return self::fail( 404, 'unknown_reference' );
				}
				return null;
			case 'anmeldung.created':
			case 'anmeldung.updated':
				$id = absint( $payload['wp_anmeldung_id'] ?? 0 );
				$an = $id ? Flzibf_Store::get_anmeldung( $id ) : null;
				if ( ! $id || ! $an ) {
					return self::fail( 404, 'unknown_reference' );
				}
				$status = (string) ( $payload['status'] ?? '' );
				if ( ! Flzibf_Logic::is_valid_status( $status ) ) {
					return self::fail( 422, 'invalid_status' );
				}
				// LWW: nur anwenden, wenn das Event neuer ist als der Datensatz.
				$post = get_post( $id );
				$updated_at = (string) ( $payload['updated_at'] ?? '' );
				if ( '' !== $updated_at && strtotime( $updated_at ) <= Flzibf_Sync_Core::post_modified_utc( $post ) ) {
					return null; // älterer Stand — LWW verwirft das Feld (UTC-Vergleich via post_modified_gmt).
				}
				Flzibf_Store::set_status( $id, $status );
				if ( isset( $payload['notiz'] ) ) {
					Flzibf_Store::update_anmeldung_meta( $id, Flzibf_Store::META_NOTIZ, Flzibf_Logic::clean_text( (string) $payload['notiz'] ) );
				}
				return null;
			case 'anmeldung.deleted':
				$id = absint( $payload['wp_anmeldung_id'] ?? 0 );
				if ( $id && Flzibf_Store::get_anmeldung( $id ) ) {
					Flzibf_Store::delete_anmeldung( $id );
				} elseif ( $id ) {
					return self::fail( 404, 'unknown_reference' );
				}
				return null;
		}
		return self::fail( 400, 'unknown_event' );
	}

	/**
	 * WP-Post für eine NC-erzeugte Fortbildung anlegen (Echo-Dispatch unterdrückt).
	 */
	private static function insert_fortbildung_post( string $title, string $kurzbeschreibung ): int {
		Flzibf_Sync_Core::$suppress_dispatch = true;
		try {
			$new_id = wp_insert_post(
				array(
					'post_type'    => Flzibf_Store::CPT_FORTBILDUNG,
					'post_status'  => 'publish',
					'post_title'   => Flzibf_Logic::clean_text( $title ),
					'post_content' => function_exists( 'wp_kses_post' ) ? wp_kses_post( $kurzbeschreibung ) : $kurzbeschreibung,
				),
				true
			);
		} finally {
			Flzibf_Sync_Core::$suppress_dispatch = false;
		}
		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}
		return (int) $new_id;
	}

	/**
	 * Fortbildungs-Payload auf WP anwenden (LWW über post_modified).
	 * Kurzbeschreibung (Vertrag §11) wird auf post_content gemappt.
	 */
	private static function apply_fortbildung_payload( int $post_id, array $payload, bool $force = false ): void {
		$post = get_post( $post_id );
		$updated_at = (string) ( $payload['updated_at'] ?? '' );
		if ( ! $force && '' !== $updated_at && $post && strtotime( $updated_at ) <= Flzibf_Sync_Core::post_modified_utc( $post ) ) {
			return; // älterer Stand — LWW (UTC-Vergleich via post_modified_gmt).
		}
		$update = array( 'ID' => $post_id );
		if ( isset( $payload['title'] ) ) {
			$update['post_title'] = Flzibf_Logic::clean_text( (string) $payload['title'] );
		}
		if ( isset( $payload['kurzbeschreibung'] ) ) {
			// HTML aus dem NC-RTE nur gefiltert übernehmen (wp_kses_post-Allowlist).
			$content = (string) $payload['kurzbeschreibung'];
			$update['post_content'] = function_exists( 'wp_kses_post' ) ? wp_kses_post( $content ) : $content;
		}
		if ( count( $update ) > 1 ) {
			Flzibf_Sync_Core::$suppress_dispatch = true;
			try {
				wp_update_post( $update );
			} finally {
				Flzibf_Sync_Core::$suppress_dispatch = false;
			}
		}
		Flzibf_Store::save_fortbildung(
			$post_id,
			array(
				'datum'           => self::first_termin_datum( $payload ),
				'uhrzeit'         => '',
				'ort'             => (string) ( $payload['ort'] ?? '' ),
				'zielgruppe'      => (string) ( $payload['zielgruppe'] ?? '' ),
				'anmeldeschluss'  => (string) ( $payload['anmeldeschluss'] ?? '' ),
				'kapazitaet'      => (int) ( $payload['kapazitaet'] ?? 0 ),
				'sichtbar'        => ! empty( $payload['sichtbar'] ),
				'kategorie'       => (string) ( $payload['kategorie'] ?? '' ),
				'farbe'           => (string) ( $payload['farbe'] ?? '' ),
				'felder'          => (array) ( $payload['felder'] ?? array() ),
			)
		);
		if ( isset( $payload['termine'] ) && is_array( $payload['termine'] ) ) {
			Flzibf_Termine::save( $post_id, $payload['termine'] );
		}
	}

	/**
	 * Datum des ersten Terminblocks (Legacy-Felder bleiben konsistent).
	 */
	private static function first_termin_datum( array $payload ): string {
		$termine = isset( $payload['termine'] ) && is_array( $payload['termine'] ) ? Flzibf_Termine::sanitize( $payload['termine'] ) : array();
		return $termine ? $termine[0]['datum'] : '';
	}

	/**
	 * Fehler-Antwort.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private static function fail( int $status, string $error ): array {
		return array(
			'status' => $status,
			'body'   => array( 'ok' => false, 'error' => $error ),
		);
	}

	/**
	 * Event-Idempotenz: bereits verarbeitete event_id?
	 */
	public static function event_seen( string $event_id ): bool {
		$seen = get_option( Flzibf_Sync_Core::EVENTS_OPTION, array() );
		return is_array( $seen ) && in_array( $event_id, $seen, true );
	}

	/**
	 * event_id als verarbeitet markieren (max. 500 Einträge).
	 */
	public static function mark_event_seen( string $event_id ): void {
		$seen   = get_option( Flzibf_Sync_Core::EVENTS_OPTION, array() );
		$seen[] = $event_id;
		if ( count( $seen ) > 500 ) {
			$seen = array_slice( $seen, -500 );
		}
		update_option( Flzibf_Sync_Core::EVENTS_OPTION, $seen );
	}
}
