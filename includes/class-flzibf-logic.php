<?php
/**
 * Reine Fachlogik ohne WordPress-Abhängigkeiten (unit-testbar).
 *
 * @package flzibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Statische Domänenlogik: Stichtag, Kapazität, Statusmodell, Feldvalidierung,
 * Dubletten, Nachrücker-Auswahl und CSV-Aufbereitung.
 */
final class Flzibf_Logic {

	const STATUS_ANGEMELDET = 'angemeldet';
	const STATUS_BESTAETIGT = 'bestaetigt';
	const STATUS_WARTELISTE = 'warteliste';
	const STATUS_KRANK      = 'krank';
	const STATUS_ABGEMELDET = 'abgemeldet';

	const FELD_TYP_TEXT = 'text';
	const FELD_TYP_SELECT = 'select';
	const FELD_TYP_CHECKBOX = 'checkbox';

	/**
	 * Alle Status-Slugs des Modells.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		return array(
			self::STATUS_ANGEMELDET,
			self::STATUS_BESTAETIGT,
			self::STATUS_WARTELISTE,
			self::STATUS_KRANK,
			self::STATUS_ABGEMELDET,
		);
	}

	/**
	 * Ist ein Status ein gültiger Wert des Modells?
	 */
	public static function is_valid_status( string $status ): bool {
		return in_array( $status, self::statuses(), true );
	}

	/**
	 * Ist ein Status "aktiv" (nimmt an Dubletten-Prüfung teil)?
	 * Abgemeldet und krank gelten als inaktiv (erneute Anmeldung erlaubt).
	 */
	public static function is_active_status( string $status ): bool {
		return self::STATUS_ABGEMELDET !== $status && self::STATUS_KRANK !== $status;
	}

	/**
	 * Ist die Aufbewahrungsfrist für eine Fortbildung abgelaufen?
	 * Maßgeblich ist das Veranstaltungsdatum (nicht das Anmeldedatum):
	 * abgelaufen, wenn datum strikt älter als heute minus $monate Monate.
	 * $monate <= 0 oder leeres Datum = nie abgelaufen (deaktiviert/kein Datum).
	 */
	public static function aufbewahrung_abgelaufen( string $datum, int $monate, ?string $heute = null ): bool {
		$datum = self::normalize_date( $datum );
		if ( '' === $datum || $monate <= 0 ) {
			return false;
		}
		if ( null === $heute ) {
			$heute = self::today();
		}
		$heute = self::normalize_date( $heute );
		if ( '' === $heute ) {
			return false;
		}
		$cutoff = strtotime( $heute . ' -' . $monate . ' months' );
		if ( false === $cutoff ) {
			return false;
		}
		return strtotime( $datum ) < $cutoff;
	}

	/**
	 * Ist die Erinnerungs-Mail fällig? Genau dann, wenn das Veranstaltungsdatum
	 * heute oder in 1..n Tagen liegt (n <= 0 oder leeres Datum = nie fällig).
	 */
	public static function erinnerung_faellig( string $datum, int $tage, ?string $heute = null ): bool {
		$datum = self::normalize_date( $datum );
		if ( '' === $datum || $tage <= 0 ) {
			return false;
		}
		if ( null === $heute ) {
			$heute = self::today();
		}
		$heute = self::normalize_date( $heute );
		if ( '' === $heute ) {
			return false;
		}
		$diff = (int) floor( ( strtotime( $datum ) - strtotime( $heute ) ) / 86400 );
		return $diff >= 0 && $diff <= $tage;
	}

	/**
	 * Anmeldeschluss-Prüfung: Das Formular ist bis einschließlich des
	 * Anmeldeschluss-Tages (lokal, Y-m-d) geöffnet. Leer = kein Schluss.
	 *
	 * @param string      $anmeldeschluss Datum Y-m-d oder leer.
	 * @param string|null $heute          Heutiges Datum Y-m-d (Default: aktuelles Datum).
	 */
	public static function is_anmeldung_offen( string $anmeldeschluss, ?string $heute = null ): bool {
		$anmeldeschluss = self::normalize_date( $anmeldeschluss );
		if ( '' === $anmeldeschluss ) {
			return true;
		}
		if ( null === $heute ) {
			$heute = self::today();
		}
		$heute = self::normalize_date( $heute );
		if ( '' === $heute ) {
			return true;
		}
		return strcmp( $heute, $anmeldeschluss ) <= 0;
	}

	/**
	 * Ist die Kapazität erreicht? Kapazität <= 0 bedeutet unbegrenzt.
	 */
	public static function is_kapazitaet_erreicht( int $kapazitaet, int $bestaetigte ): bool {
		if ( $kapazitaet <= 0 ) {
			return false;
		}
		return $bestaetigte >= $kapazitaet;
	}

	/**
	 * Darf diese Anmeldung jetzt bestätigt werden?
	 */
	public static function can_bestaetigen( int $kapazitaet, int $bestaetigte ): bool {
		return ! self::is_kapazitaet_erreicht( $kapazitaet, $bestaetigte );
	}

	/**
	 * Normalisiert ein Datum auf Y-m-d oder '' bei ungültig/leer.
	 */
	public static function normalize_date( string $date ): string {
		$date = trim( $date );
		if ( '' === $date ) {
			return '';
		}
		$ts = strtotime( $date );
		if ( false === $ts ) {
			return '';
		}
		return gmdate( 'Y-m-d', $ts );
	}

	/**
	 * Deutsches Anzeigeformat tt.mm.jjjj (z. B. 17.12.2026) für ein ISO-Datum
	 * (Y-m-d). Über wp_date() mit Ziffern-Format — locale-unabhängig, da keine
	 * Monats-/Wochentagsnamen im Format vorkommen. Ungültig wird durchgereicht.
	 */
	public static function anzeige_datum( string $iso ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', trim( $iso ), $m ) ) {
			return $iso;
		}
		// Mittags fixieren, damit DST-Wechsel das Datum nicht verschieben.
		$ts = strtotime( $m[1] . '-' . $m[2] . '-' . $m[3] . ' 12:00:00' );
		return false === $ts ? $iso : wp_date( 'd.m.Y', $ts );
	}

	/**
	 * Deutsches Anzeigeformat tt.mm.jjjj hh:mm für ISO-Datum/-Datetime
	 * (Y-m-d H:i:s bzw. Y-m-d\TH:i:s+00:00). Reines Datum ohne Zeit -> anzeige_datum.
	 */
	public static function anzeige_datetime( string $iso ): string {
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/', trim( $iso ), $m ) ) {
			$ts = strtotime( $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4] . ':' . $m[5] . ':00' );
			if ( false !== $ts ) {
				return wp_date( 'd.m.Y H:i', $ts );
			}
		}
		return self::anzeige_datum( $iso );
	}

	/**
	 * Heutiges Datum (lokal) als Y-m-d.
	 */
	public static function today(): string {
		if ( function_exists( 'current_time' ) ) {
			return current_time( 'Y-m-d' );
		}
		return gmdate( 'Y-m-d' );
	}

	/**
	 * E-Mail normalisieren (trim + lowercase) für Dubletten-Prüfung.
	 */
	public static function normalize_email( string $email ): string {
		$email = trim( $email );
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $email, 'UTF-8' );
		}
		return strtolower( $email );
	}

	/**
	 * Einfache E-Mail-Validierung.
	 */
	public static function is_valid_email( string $email ): bool {
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
	}

	/**
	 * Felddefinitionen aus rohen Admin-Eingaben bereinigen.
	 *
	 * Struktur je Feld: key, label, type, options (string[]), pflicht (bool).
	 *
	 * @param array $raw Roheingabe.
	 * @return array Bereinigte Definitionen.
	 */
	public static function sanitize_feld_defs( array $raw ): array {
		$defs   = array();
		$used   = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = isset( $row['label'] ) ? self::clean_text( (string) $row['label'] ) : '';
			if ( '' === $label ) {
				continue;
			}
			$type = isset( $row['type'] ) ? (string) $row['type'] : self::FELD_TYP_TEXT;
			if ( ! in_array( $type, self::feld_typen(), true ) ) {
				$type = self::FELD_TYP_TEXT;
			}
			$options = array();
			if ( self::FELD_TYP_SELECT === $type ) {
				$raw_options = $row['options'] ?? '';
				$lines       = is_array( $raw_options ) ? $raw_options : preg_split( '/\r\n|\r|\n/', (string) $raw_options );
				foreach ( $lines as $option ) {
					$option = self::clean_text( (string) $option );
					if ( '' !== $option && ! in_array( $option, $options, true ) ) {
						$options[] = $option;
					}
				}
			}
			$key = isset( $row['key'] ) && '' !== trim( (string) $row['key'] )
				? self::make_field_key( (string) $row['key'] )
				: self::make_field_key( $label );
			$base = $key;
			$i    = 2;
			while ( isset( $used[ $key ] ) ) {
				$key = $base . '-' . $i;
				++$i;
			}
			$used[ $key ] = true;
			$defs[] = array(
				'key'      => $key,
				'label'    => $label,
				'type'     => $type,
				'options'  => $options,
				'pflicht'  => ! empty( $row['pflicht'] ),
			);
		}
		return $defs;
	}

	/**
	 * Erlaubte Feldtypen.
	 *
	 * @return string[]
	 */
	public static function feld_typen(): array {
		return array( self::FELD_TYP_TEXT, self::FELD_TYP_SELECT, self::FELD_TYP_CHECKBOX );
	}

	/**
	 * Feld-Key aus einem Label ableiten (ASCII, eindeutig innerhalb der Liste).
	 */
	public static function make_field_key( string $label ): string {
		$key = function_exists( 'remove_accents' ) ? remove_accents( $label ) : $label;
		$key = strtolower( $key );
		$key = preg_replace( '/[^a-z0-9]+/', '_', $key );
		$key = trim( (string) $key, '_' );
		if ( '' === $key ) {
			$key = 'feld';
		}
		if ( strlen( $key ) > 60 ) {
			$key = substr( $key, 0, 60 );
		}
		return $key;
	}

	/**
	 * Zusatzfelder eines Formulars gegen die Definitionen validieren/sanitizen.
	 *
	 * @param array $feld_defs Definitionen aus sanitize_feld_defs().
	 * @param array $input     Roheingaben (key => wert).
	 * @return array{0: string[], 1: array} [0] Fehlermeldungen, [1] bereinigte Werte.
	 */
	public static function validate_feld_values( array $feld_defs, array $input ): array {
		$errors = array();
		$values = array();
		foreach ( $feld_defs as $def ) {
			$key   = $def['key'];
			$raw   = isset( $input[ $key ] ) ? $input[ $key ] : null;
			$value = null;
			switch ( $def['type'] ) {
				case self::FELD_TYP_SELECT:
					$raw = is_string( $raw ) ? self::clean_text( $raw ) : '';
					if ( '' === $raw ) {
						if ( $def['pflicht'] ) {
							$errors[] = $def['label'];
						}
						$value = '';
					} elseif ( ! in_array( $raw, $def['options'], true ) ) {
						$errors[] = $def['label'];
						$value    = '';
					} else {
						$value = $raw;
					}
					break;
				case self::FELD_TYP_CHECKBOX:
					$value = ! empty( $raw );
					break;
				case self::FELD_TYP_TEXT:
				default:
					$raw = is_string( $raw ) ? self::clean_text( $raw ) : '';
					if ( '' === $raw && $def['pflicht'] ) {
						$errors[] = $def['label'];
					}
					$value = $raw;
					break;
			}
			$values[ $key ] = $value;
		}
		return array( $errors, $values );
	}

	/**
	 * Text sanitizen (ohne WordPress: trim, Steuerzeichen und Tags entfernen).
	 */
	public static function clean_text( string $text ): string {
		$text = wp_strip_all_tags( $text );
		$text = preg_replace( '/[\r\n\t]+/', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Kategorie sanitizen (Vertrag flzibf-wp-sync-v1 §12 v1.2): ohne HTML, max. 128 Zeichen.
	 */
	public static function sanitize_kategorie( string $value ): string {
		// script/style-Blöcke samt Inhalt entfernen, dann Tags strippen.
		$value = (string) preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', $value );
		$clean = self::clean_text( $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $clean, 0, 128 );
		}
		return substr( $clean, 0, 128 );
	}

	/**
	 * Farbe sanitizen (Vertrag flzibf-wp-sync-v1 §12 v1.2): nur #RRGGBB (Großbuchstaben) oder ''.
	 */
	public static function sanitize_farbe( string $value ): string {
		$value = trim( $value );
		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) === 1 ) {
			return strtoupper( $value );
		}
		return '';
	}

	/**
	 * Wählt den Nachrücker aus einer Warteliste: geringste Priorität zuerst,
	 * bei Gleichstand älteste Anmeldung (created aufsteigend).
	 *
	 * @param array $warteliste Zeilen mit 'id', 'priority', 'created'.
	 * @return array|null Älteste/priorisierte Zeile oder null.
	 */
	public static function pick_nachruecker( array $warteliste ): ?array {
		if ( array() === $warteliste ) {
			return null;
		}
		usort(
			$warteliste,
			static function ( $a, $b ) {
				$pa = isset( $a['priority'] ) ? (int) $a['priority'] : 0;
				$pb = isset( $b['priority'] ) ? (int) $b['priority'] : 0;
				if ( $pa !== $pb ) {
					return $pa <=> $pb;
				}
				$ca = isset( $a['created'] ) ? (string) $a['created'] : '';
				$cb = isset( $b['created'] ) ? (string) $b['created'] : '';
				return strcmp( $ca, $cb );
			}
		);
		return $warteliste[0];
	}

	/**
	 * CSV aufbauen (RFC 4180, Semikolon als Trenner für DE-Excel).
	 *
	 * @param string[] $headers Spaltenüberschriften.
	 * @param array    $rows    Zeilen (string[] je Zeile, gleiche Reihenfolge).
	 * @return string CSV-Inhalt.
	 */
	public static function build_csv( array $headers, array $rows ): string {
		$line = static function ( array $fields ): string {
			$cells = array_map(
				static function ( $field ): string {
					$field = (string) $field;
					if ( strpbrk( $field, ';' . chr( 34 ) . chr( 13 ) . chr( 10 ) ) !== false ) {
						return '"' . str_replace( '"', '""', $field ) . '"';
					}
					return $field;
				},
				$fields
			);
			return implode( ';', $cells );
		};
		$lines = array( $line( $headers ) );
		foreach ( $rows as $row ) {
			$lines[] = $line( array_values( $row ) );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Status-Slug in Anzeige-Label-Schlüssel umwandeln (für i18n).
	 */
	public static function status_label_key( string $status ): string {
		return 'status_' . $status;
	}

	/**
	 * Zentrale Anzeige-Labels je Status (DRY-Quelle für Admin-Templates und
	 * List-Table; ohne WP-Umgebung Fallback auf den Slug).
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			self::STATUS_ANGEMELDET => __( 'angemeldet', 'flz-ibf-anmeldung' ),
			self::STATUS_BESTAETIGT => __( 'bestätigt', 'flz-ibf-anmeldung' ),
			self::STATUS_WARTELISTE => __( 'warteliste', 'flz-ibf-anmeldung' ),
			self::STATUS_KRANK      => __( 'krank', 'flz-ibf-anmeldung' ),
			self::STATUS_ABGEMELDET => __( 'abgemeldet', 'flz-ibf-anmeldung' ),
		);
	}

	/**
	 * Anzeige-Label zu einem Status-Slug (Fallback: Slug).
	 */
	public static function status_label( string $status ): string {
		$labels = self::status_labels();
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Zentrale Map Admin-Aktion => Status (DRY-Quelle für Bulk- und Row-Aktionen).
	 *
	 * @return array<string, string>
	 */
	public static function status_actions(): array {
		return array(
			'bestaetigen' => self::STATUS_BESTAETIGT,
			'warteliste'  => self::STATUS_WARTELISTE,
			'abmelden'    => self::STATUS_ABGEMELDET,
			'krank'       => self::STATUS_KRANK,
		);
	}

	/**
	 * Zusatzfeld-Wert für Anzeige/CSV normalisieren (Checkbox bool → ja/nein).
	 */
	public static function feld_display_value( $value ): string {
		if ( is_bool( $value ) ) {
			$ja   = function_exists( '__' ) ? __( 'ja', 'flz-ibf-anmeldung' ) : 'ja';
			$nein = function_exists( '__' ) ? __( 'nein', 'flz-ibf-anmeldung' ) : 'nein';
			return $value ? $ja : $nein;
		}
		return (string) $value;
	}

	/**
	 * Notiz-Text in eindeutige, getrimmte Tags zerlegen (Kommata als Trenner).
	 *
	 * @return string[]
	 */
	public static function notiz_tags( string $raw ): array {
		$tags = array();
		foreach ( explode( ',', $raw ) as $tag ) {
			$tag = self::clean_text( $tag );
			if ( '' !== $tag && ! in_array( $tag, $tags, true ) ) {
				$tags[] = $tag;
			}
		}
		return $tags;
	}

	/**
	 * Interne Notiz sanitizen: Text bereinigen, kommagetrennt normalisieren,
	 * auf 500 Zeichen begrenzen.
	 */
	public static function sanitize_notiz( string $raw ): string {
		$raw = mb_substr( $raw, 0, 1000 );
		$tags = self::notiz_tags( $raw );
		return mb_substr( implode( ', ', $tags ), 0, 500 );
	}
}
