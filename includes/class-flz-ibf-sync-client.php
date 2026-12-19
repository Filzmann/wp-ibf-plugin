<?php
/**
 * HTTP-Client für den WP→NC-Sync: signierter Versand (wp_remote_post) und
 * Healthcheck. Vertrag: ibf-wp-sync-v1 (kanonisch in flzibf/docs/, v1.4).
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signierter Versand von Sync-Events an die Nextcloud-App sowie Healthcheck.
 */
final class Flz_Ibf_Sync_Client {

	const OPTION_NC_URL        = 'flz_ibf_sync_nc_url';
	const OPTION_GEKOPPELT     = 'flz_ibf_sync_gekoppelt';
	const OPTION_HEALTH        = 'flz_ibf_sync_health';
	const OPTION_LAST_RESULT   = 'flz_ibf_sync_last_result';
	const HEALTH_SCHWELLE      = 300; // Sekunden (ca. 5 Minuten)

	/**
	 * Ist die Kopplung aktiv (gekopppelt + NC-URL + Secret konfiguriert)?
	 */
	public static function is_coupled(): bool {
		return 1 === (int) get_option( self::OPTION_GEKOPPELT, 0 )
			&& '' !== self::nc_url()
			&& '' !== Flz_Ibf_Sync_Signing::secret();
	}

	/**
	 * Konfigurierte NC-Basis-URL (ohne abschließenden Slash).
	 */
	public static function nc_url(): string {
		return rtrim( trim( (string) get_option( self::OPTION_NC_URL, '' ) ), '/' );
	}

	/**
	 * Webhook-Endpunkt der NC-App (kanonisch ab Vertrag v1.4: App flzibf).
	 */
	public static function webhook_url(): string {
		return self::nc_url() . '/index.php/apps/flzibf/api/ibf-sync/webhook';
	}

	/**
	 * Healthcheck-Endpunkt der NC-App (kanonisch ab Vertrag v1.4: App flzibf).
	 */
	public static function health_url(): string {
		return self::nc_url() . '/index.php/apps/flzibf/api/ibf-sync/health';
	}

	/**
	 * Legacy-Webhook-Endpunkt (App flzbqplanung) — nur noch für den
	 * Dual-Send-Übergang nach der App-Trennung (Vertrag v1.4 §14).
	 */
	public static function legacy_webhook_url(): string {
		return self::nc_url() . '/index.php/apps/flzbqplanung/api/ibf-sync/webhook';
	}

	/**
	 * Legacy-Healthcheck-Endpunkt (App flzbqplanung) — nur noch Übergang.
	 */
	public static function legacy_health_url(): string {
		return self::nc_url() . '/index.php/apps/flzbqplanung/api/ibf-sync/health';
	}

	/**
	 * Envelope bauen (Vertrag §2.2).
	 *
	 * @return array<string, mixed>
	 */
	public static function envelope( string $event, array $payload ): array {
		return array(
			'contract'    => 'ibf-wp-sync-v1',
			'event'       => $event,
			'event_id'    => self::uuid(),
			'occurred_at' => gmdate( 'c' ),
			'source'      => 'wp',
			'payload'     => $payload,
		);
	}

	/**
	 * UUIDv4 (ohne externe Abhängigkeiten).
	 */
	public static function uuid(): string {
		$bytes = function_exists( 'random_bytes' ) ? random_bytes( 16 ) : wp_generate_password( 16, true, true );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		$hex      = bin2hex( $bytes );
		return sprintf( '%s-%s-%s-%s-%s', substr( $hex, 0, 8 ), substr( $hex, 8, 4 ), substr( $hex, 12, 4 ), substr( $hex, 16, 4 ), substr( $hex, 20, 12 ) );
	}

	/**
	 * Signierte Header für einen Body erzeugen.
	 *
	 * @return array<string, string>
	 */
	public static function signed_headers( string $body, ?int $timestamp = null ): array {
		$timestamp = $timestamp ?? Flz_Ibf_Sync_Signing::timestamp();
		return array(
			'Content-Type'           => 'application/json',
			Flz_Ibf_Sync_Signing::HEADER_TIMESTAMP => (string) $timestamp,
			Flz_Ibf_Sync_Signing::HEADER_SIGNATURE => Flz_Ibf_Sync_Signing::sign( Flz_Ibf_Sync_Signing::secret(), $timestamp, $body ),
		);
	}

	/**
	 * Event signiert an NC senden (best effort; Fehler nur loggen).
	 *
	 * Dual-Send-Übergang (Vertrag v1.4 §14): Das Event geht an die kanonische
	 * App flzibf UND best-effort an die Legacy-App flzbqplanung, bis der
	 * Cutover abgeschlossen ist. Maßgeblich für das Ergebnis ist flzibf.
	 *
	 * @return array{ok: bool, code: string, http: int}
	 */
	public static function send_event( string $event, array $payload ): array {
		if ( ! self::is_coupled() ) {
			return array( 'ok' => false, 'code' => 'not_coupled', 'http' => 0 );
		}
		$body    = wp_json_encode( self::envelope( $event, $payload ) );
		$headers = self::signed_headers( $body );
		$args    = array(
			'method'  => 'POST',
			'headers' => $headers,
			'body'    => $body,
			'timeout' => 10,
		);
		// Legacy-Ziel zuerst (best effort, Ergebnis wird verworfen), dann kanonisch.
		wp_remote_post( self::legacy_webhook_url(), $args );
		$res     = wp_remote_post( self::webhook_url(), $args );
		$result  = self::result_from_response( $res, $event );
		self::store_last_result( $result );
		return $result;
	}

	/**
	 * Antwort auswerten (ohne sensitive Daten loggen).
	 *
	 * @param mixed $res WP_Error|array
	 * @return array{ok: bool, code: string, http: int}
	 */
	public static function result_from_response( $res, string $event = '' ): array {
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'code' => 'http_error', 'http' => 0 );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$ok   = $code >= 200 && $code < 300;
		return array( 'ok' => $ok, 'code' => $ok ? 'ok' : 'http_' . $code, 'http' => $code );
	}

	/**
	 * Healthcheck gegen NC ausführen und Ergebnis mit Zeitstempel speichern.
	 */
	public static function healthcheck(): bool {
		if ( ! self::is_coupled() ) {
			return false;
		}
		$body    = '{}';
		$headers = self::signed_headers( $body );
		$res     = wp_remote_post(
			self::health_url(),
			array(
				'method'  => 'POST',
				'headers' => $headers,
				'body'    => $body,
				'timeout' => 5,
			)
		);
		$ok      = ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) === 200;
		if ( ! $ok ) {
			// Dual-Send-Übergang: Healthcheck gegen Legacy-App als Fallback.
			$legacy  = wp_remote_post(
				self::legacy_health_url(),
				array(
					'method'  => 'POST',
					'headers' => $headers,
					'body'    => $body,
					'timeout' => 5,
				)
			);
			$ok      = ! is_wp_error( $legacy ) && (int) wp_remote_retrieve_response_code( $legacy ) === 200;
		}
		update_option(
			self::OPTION_HEALTH,
			array(
				'ok' => $ok,
				'at' => time(),
			)
		);
		return $ok;
	}

	/**
	 * Healthcheck bestanden und frisch (Schwelle ca. 5 Minuten)?
	 */
	public static function health_fresh(): bool {
		$health = get_option( self::OPTION_HEALTH, array() );
		if ( ! is_array( $health ) || empty( $health['ok'] ) ) {
			return false;
		}
		return ( time() - (int) ( $health['at'] ?? 0 ) ) <= self::HEALTH_SCHWELLE;
	}

	/**
	 * Letztes Versand-Ergebnis speichern (nur Event-Typ, Code, HTTP, Zeit —
	 * keine personenbezogenen Daten, keine Secrets).
	 *
	 * @param array{ok: bool, code: string, http: int} $result
	 */
	public static function store_last_result( array $result ): void {
		update_option(
			self::OPTION_LAST_RESULT,
			array(
				'code' => (string) $result['code'],
				'http' => (int) $result['http'],
				'at'   => gmdate( 'c' ),
			)
		);
	}
}
