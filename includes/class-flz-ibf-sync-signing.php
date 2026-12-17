<?php
/**
 * HMAC-Signatur für den IBF-WP-Sync (Vertrag ibf-wp-sync-v1, §3).
 *
 * Kanonische Quelle des Vertrags:
 * br-nextcloud-apps/flzbqplanung/docs/ibf-wp-sync-v1.md
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reine Signatur-/Verifikationslogik (HMAC-SHA256 über "{timestamp}.{body}").
 */
final class Flz_Ibf_Sync_Signing {

	const HEADER_TIMESTAMP = 'X-FLZ-Sync-Timestamp';
	const HEADER_SIGNATURE = 'X-FLZ-Sync-Signature';
	const REPLAY_WINDOW    = 300; // Sekunden (5 Minuten)
	const PREFIX           = 'sha256=';

	/**
	 * Shared Secret: Konstante FLZ_IBF_SYNC_SECRET (wp-config.php) oder Option.
	 * Niemals im Repo, niemals in Logs.
	 */
	public static function secret(): string {
		if ( defined( 'FLZ_IBF_SYNC_SECRET' ) && is_string( FLZ_IBF_SYNC_SECRET ) && '' !== FLZ_IBF_SYNC_SECRET ) {
			return FLZ_IBF_SYNC_SECRET;
		}
		return (string) get_option( 'flz_ibf_sync_secret', '' );
	}

	/**
	 * Aktueller Unix-Zeitstempel (UTC).
	 */
	public static function timestamp(): int {
		return time();
	}

	/**
	 * Kanonische signierte Zeichenkette.
	 */
	public static function canonical( int $timestamp, string $body ): string {
		return $timestamp . '.' . $body;
	}

	/**
	 * Signatur berechnen.
	 */
	public static function sign( string $secret, int $timestamp, string $body ): string {
		return self::PREFIX . hash_hmac( 'sha256', self::canonical( $timestamp, $body ), $secret );
	}

	/**
	 * Signatur prüfen inkl. Replay-Fenster und konstantzeitigem Vergleich.
	 *
	 * @param string   $secret           Shared Secret.
	 * @param string   $timestamp_header X-FLZ-Sync-Timestamp (Unix-Sekunden).
	 * @param string   $signature_header X-FLZ-Sync-Signature.
	 * @param string   $body             exakter Request-Body.
	 * @param int|null $now              Optionaler Test-Zeitstempel.
	 */
	public static function verify( string $secret, string $timestamp_header, string $signature_header, string $body, ?int $now = null ): bool {
		if ( '' === $secret ) {
			return false;
		}
		if ( ! preg_match( '/^\d{1,15}$/', $timestamp_header ) ) {
			return false;
		}
		$timestamp = (int) $timestamp_header;
		$now       = $now ?? self::timestamp();
		if ( abs( $now - $timestamp ) > self::REPLAY_WINDOW ) {
			return false; // Replay-Fenster abgelaufen.
		}
		if ( ! str_starts_with( $signature_header, self::PREFIX ) ) {
			return false;
		}
		$expected = self::sign( $secret, $timestamp, $body );
		return hash_equals( $expected, $signature_header );
	}
}
