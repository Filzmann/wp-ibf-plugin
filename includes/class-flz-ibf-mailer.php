<?php
/**
 * Mailversand über wp_mail() mit konfigurierbarem Absender und
 * konfigurierbaren Templates (Betreff + Text mit Platzhaltern) pro Mailtyp.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Baut und versendet die Mailtypen des Plugins.
 *
 * Pro Mailtyp $key existieren zwei Optionen:
 * - flz_ibf_mail_{key}_subject (Betreff, einzeilig)
 * - flz_ibf_mail_{key}_body    (Text, mehrzeilig)
 * Leer = Default aus default_subject()/default_body(). Platzhalter in
 * {geschweiften Klammern} werden über fill() ersetzt.
 */
final class Flz_Ibf_Mailer {

	const OPTION_SENDER_NAME  = 'flz_ibf_absender_name';
	const OPTION_SENDER_EMAIL = 'flz_ibf_absender_email';
	const OPTION_ERINNERUNG_TAGE = 'flz_ibf_erinnerung_tage';

	const MAIL_EINGANG     = 'eingang';
	const MAIL_ZUSAGE      = 'zusage';
	const MAIL_WARTELISTE  = 'warteliste';
	const MAIL_PLATZ_FREI  = 'platz_frei';
	const MAIL_FIXIERT     = 'fixiert';
	const MAIL_ERINNERUNG  = 'erinnerung';

	/**
	 * Alle Mailtypen (für Einstellungen und Uninstall).
	 *
	 * @return string[]
	 */
	public static function mail_types(): array {
		return array(
			self::MAIL_EINGANG,
			self::MAIL_ZUSAGE,
			self::MAIL_WARTELISTE,
			self::MAIL_PLATZ_FREI,
			self::MAIL_FIXIERT,
			self::MAIL_ERINNERUNG,
		);
	}

	/**
	 * Option-Key für den Betreff eines Mailtyps.
	 */
	public static function option_subject( string $key ): string {
		return 'flz_ibf_mail_' . $key . '_subject';
	}

	/**
	 * Option-Key für den Text eines Mailtyps.
	 */
	public static function option_body( string $key ): string {
		return 'flz_ibf_mail_' . $key . '_body';
	}

	/**
	 * Absender-Name aus den Einstellungen (Filter für wp_mail_from_name).
	 */
	public static function filter_from_name( string $name ): string {
		$custom = trim( (string) get_option( self::OPTION_SENDER_NAME, '' ) );
		return '' !== $custom ? $custom : $name;
	}

	/**
	 * Absender-Adresse aus den Einstellungen (Filter für wp_mail_from).
	 */
	public static function filter_from_email( string $email ): string {
		$custom = trim( (string) get_option( self::OPTION_SENDER_EMAIL, '' ) );
		if ( '' !== $custom && Flz_Ibf_Logic::is_valid_email( $custom ) ) {
			return $custom;
		}
		return $email;
	}

	/**
	 * E-Mail versenden (Text, UTF-8). Steuerzeichen (CR/LF) werden aus dem
	 * Betreff entfernt, damit keine Header-Injection über Titel/Templates
	 * möglich ist.
	 */
	public static function send( string $to, string $subject, string $message ): bool {
		$subject = (string) preg_replace( '/[\r\n]+/', ' ', $subject );
		return wp_mail(
			$to,
			$subject,
			$message,
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);
	}

	/**
	 * Personalisierte Abmelde-URL für eine Anmeldung.
	 */
	public static function abmelde_link( string $token ): string {
		return add_query_arg( 'flz_ibf_abmeldung', $token, home_url( '/' ) );
	}

	/**
	 * Gemeinsame Platzhalter einer Mail.
	 */
	public static function base_vars( array $anmeldung, array $fortbildung ): array {
		return array(
			'blogname'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'name'            => $anmeldung['name'],
			'email'           => $anmeldung['email'],
			'fortbildung'     => $fortbildung['title'],
			'datum'           => Flz_Ibf_Logic::anzeige_datum( (string) $fortbildung['datum'] ),
			'uhrzeit'         => $fortbildung['uhrzeit'],
			'ort'             => $fortbildung['ort'],
			'zielgruppe'      => $fortbildung['zielgruppe'],
			'anmeldeschluss'  => Flz_Ibf_Logic::anzeige_datum( (string) $fortbildung['anmeldeschluss'] ),
			'kapazitaet'      => (string) ( $fortbildung['kapazitaet'] > 0 ? $fortbildung['kapazitaet'] : 'unbegrenzt' ),
			'abmelde_link'    => self::abmelde_link( $anmeldung['token'] ),
		);
	}

	/**
	 * Platzhalter in einem Text ersetzen ({name} → Wert).
	 */
	public static function fill( string $text, array $vars ): string {
		$replace = array();
		foreach ( $vars as $k => $v ) {
			if ( is_scalar( $v ) ) {
				$replace[ '{' . $k . '}' ] = (string) $v;
			}
		}
		return strtr( $text, $replace );
	}

	/**
	 * Default-Betreff eines Mailtyps.
	 */
	public static function default_subject( string $key, array $fortbildung ): string {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		switch ( $key ) {
			case self::MAIL_EINGANG:
				return sprintf( '[%s] Eingangsbestätigung: %s', $site, $fortbildung['title'] );
			case self::MAIL_ZUSAGE:
				return sprintf( '[%s] Zusage: %s', $site, $fortbildung['title'] );
			case self::MAIL_WARTELISTE:
				return sprintf( '[%s] Warteliste: %s', $site, $fortbildung['title'] );
			case self::MAIL_PLATZ_FREI:
				return sprintf( '[%s] Frei gewordener Platz: %s', $site, $fortbildung['title'] );
			case self::MAIL_FIXIERT:
				return sprintf( '[%s] Teilnehmerliste fixiert: %s', $site, $fortbildung['title'] );
			case self::MAIL_ERINNERUNG:
				return sprintf( '[%s] Erinnerung: %s', $site, $fortbildung['title'] );
		}
		return sprintf( '[%s] %s', $site, $fortbildung['title'] );
	}

	/**
	 * Default-Text eines Mailtyps (mit Platzhaltern).
	 */
	public static function default_body( string $key ): string {
		switch ( $key ) {
			case self::MAIL_EINGANG:
				return "Hallo {name},\n\nvielen Dank für Ihre Anmeldung zur Fortbildung „{fortbildung}“.\n\n"
					. "Ihre Anmeldung ist eingegangen. Die verbindliche Zusage erfolgt erst nach dem Anmeldeschluss ({anmeldeschluss}).\n\n"
					. "Datum: {datum}" . " um {uhrzeit} Uhr\nOrt: {ort}\n\n"
					. "Falls Sie nicht teilnehmen können, melden Sie sich bitte über diesen Link ab:\n{abmelde_link}\n";
			case self::MAIL_ZUSAGE:
				return "Hallo {name},\n\nIhre Anmeldung zur Fortbildung „{fortbildung}“ wurde bestätigt. Wir freuen uns auf Sie!\n\n"
					. "Datum: {datum} um {uhrzeit} Uhr\nOrt: {ort}\n\n"
					. "Falls Sie doch nicht teilnehmen können, melden Sie sich bitte über diesen Link ab:\n{abmelde_link}\n";
			case self::MAIL_WARTELISTE:
				return "Hallo {name},\n\nSie stehen auf der Warteliste für die Fortbildung „{fortbildung}“.\n\n"
					. "Datum: {datum} um {uhrzeit} Uhr\nOrt: {ort}\n\n"
					. "Wird ein Platz frei, rücken Sie automatisch nach und erhalten dann eine Zusage. "
					. "Falls Sie nicht teilnehmen können, melden Sie sich bitte über diesen Link ab:\n{abmelde_link}\n";
			case self::MAIL_PLATZ_FREI:
				return "Hallo {name},\n\nes ist ein Platz in der Fortbildung „{fortbildung}“ frei geworden. "
					. "Sie stehen an erster Stelle der Warteliste und werden vorbehaltlich der Prüfung durch die Verwaltung bestätigt. "
					. "Sie erhalten in Kürze eine verbindliche Zusage.\n\n"
					. "Datum: {datum} um {uhrzeit} Uhr\nOrt: {ort}\n\n"
					. "Falls Sie nicht teilnehmen können, melden Sie sich bitte über diesen Link ab:\n{abmelde_link}\n";
			case self::MAIL_FIXIERT:
				return "Hallo {name},\n\ndie Teilnehmerliste der Fortbildung „{fortbildung}“ wurde jetzt fixiert. "
					. "Ihre Teilnahme ist damit verbindlich bestätigt.\n\n"
					. "Datum: {datum} um {uhrzeit} Uhr\nOrt: {ort}\n\n"
					. "Falls Sie doch nicht teilnehmen können, melden Sie sich bitte über diesen Link ab — "
					. "dann rückt ein Teilnehmer der Warteliste nach:\n{abmelde_link}\n";
			case self::MAIL_ERINNERUNG:
				return "Hallo {name},\n\ndie Fortbildung „{fortbildung}“ findet in Kürze statt:\n\n"
					. "Datum: {datum} um {uhrzeit} Uhr\nOrt: {ort}\n\n"
					. "Können Sie doch nicht teilnehmen? Dann melden Sie sich bitte über diesen Link ab, "
					. "damit ein Teilnehmer der Warteliste nachrücken kann:\n{abmelde_link}\n";
		}
		return '';
	}

	/**
	 * Effektiven Betreff eines Mailtyps (Option oder Default, mit Platzhaltern).
	 *
	 * @param array $vars Zusätzliche Platzhalter (z. B. datum, ort aus base_vars()).
	 */
	public static function subject_for( string $key, array $fortbildung, array $vars = array() ): string {
		$vars   = array_merge(
			array(
				'blogname'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'fortbildung' => $fortbildung['title'],
			),
			$vars
		);
		$custom = trim( (string) get_option( self::option_subject( $key ), '' ) );
		if ( '' !== $custom ) {
			return self::fill( $custom, $vars );
		}
		return self::default_subject( $key, $fortbildung );
	}

	/**
	 * Effektiven Text eines Mailtyps (Option oder Default, mit Platzhaltern).
	 */
	public static function body_for( string $key, array $vars ): string {
		$custom = (string) get_option( self::option_body( $key ), '' );
		if ( '' !== trim( $custom ) ) {
			return self::fill( $custom, $vars );
		}
		return self::fill( self::default_body( $key ), $vars );
	}

	/**
	 * Mail eines Typs an eine Anmeldung senden.
	 */
	public static function send_mail( string $key, array $anmeldung, array $fortbildung ): bool {
		$vars = self::base_vars( $anmeldung, $fortbildung );
		return self::send( $anmeldung['email'], self::subject_for( $key, $fortbildung, $vars ), self::body_for( $key, $vars ) );
	}

	/**
	 * Eingangsbestätigung nach Absenden (Zusage erst nach Anmeldeschluss).
	 */
	public static function eingangsbestaetigung( array $anmeldung, array $fortbildung ): bool {
		return self::send_mail( self::MAIL_EINGANG, $anmeldung, $fortbildung );
	}

	/**
	 * Zusage nach manueller Bestätigung durch die Verwaltung.
	 */
	public static function zusage( array $anmeldung, array $fortbildung ): bool {
		return self::send_mail( self::MAIL_ZUSAGE, $anmeldung, $fortbildung );
	}

	/**
	 * Wartelisten-Info nach Zuordnung zur Warteliste.
	 */
	public static function warteliste_info( array $anmeldung, array $fortbildung ): bool {
		return self::send_mail( self::MAIL_WARTELISTE, $anmeldung, $fortbildung );
	}

	/**
	 * Info über frei gewordenen Platz an den vorgeschlagenen Nachrücker
	 * (noch keine Zusage; die Verwaltung prüft zuerst).
	 */
	public static function platz_frei_info( array $anmeldung, array $fortbildung ): bool {
		return self::send_mail( self::MAIL_PLATZ_FREI, $anmeldung, $fortbildung );
	}

	/**
	 * Mail bei Fixierung der Teilnehmerliste an bestätigte Teilnehmer.
	 */
	public static function fixiert( array $anmeldung, array $fortbildung ): bool {
		return self::send_mail( self::MAIL_FIXIERT, $anmeldung, $fortbildung );
	}

	/**
	 * Erinnerungs-Mail n Tage vor der Veranstaltung (mit Abmelde-Link).
	 */
	public static function erinnerung( array $anmeldung, array $fortbildung ): bool {
		return self::send_mail( self::MAIL_ERINNERUNG, $anmeldung, $fortbildung );
	}
}
