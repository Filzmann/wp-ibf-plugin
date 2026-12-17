<?php
/**
 * Terminblöcke mehrtägiger Fortbildungen (Vertrag ibf-wp-sync-v1, §4.1).
 *
 * Diskrete Blöcke (Datum + Beginn + Ende, pro Block eigene Länge) als
 * sanitiziertes JSON-Array in der Post-Meta `_flz_ibf_termine`. Bestehende
 * Einzeltermine (_flz_ibf_datum + _flz_ibf_uhrzeit) werden additiv/idempotent
 * in einen Terminblock migriert.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Terminblock-Verwaltung für Fortbildungen.
 */
final class Flz_Ibf_Termine {

	const META_TERMINE     = '_flz_ibf_termine';
	const META_TERMINE_PREV = '_flz_ibf_termine_prev';

	/**
	 * Roh-Terminblöcke sanitizen: nur gültige Datums-/Zeitwerte, sortiert,
	 * dedupliziert.
	 *
	 * @return array<int, array{datum: string, beginn: string, ende: string}>
	 */
	public static function sanitize( array $termine ): array {
		$out = array();
		foreach ( $termine as $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}
			$datum  = Flz_Ibf_Logic::normalize_date( (string) ( $t['datum'] ?? '' ) );
			$beginn = self::sanitize_time( (string) ( $t['beginn'] ?? '' ) );
			$ende   = self::sanitize_time( (string) ( $t['ende'] ?? '' ) );
			if ( '' === $datum || '' === $beginn || '' === $ende ) {
				continue;
			}
			$out[] = array( 'datum' => $datum, 'beginn' => $beginn, 'ende' => $ende );
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return strcmp( $a['datum'] . $a['beginn'], $b['datum'] . $b['beginn'] );
			}
		);
		// Deduplizieren (exakt gleiche Blöcke verwerfen).
		$seen = array();
		$uniq = array();
		foreach ( $out as $t ) {
			$key = $t['datum'] . '|' . $t['beginn'] . '|' . $t['ende'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$uniq[]       = $t;
		}
		return $uniq;
	}

	/**
	 * Einzelne Uhrzeit auf HH:MM (24h) normalisieren; ungültig = ''.
	 */
	public static function sanitize_time( string $value ): string {
		$value = trim( $value );
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $value, $m ) ) {
			$h = (int) $m[1];
			$i = (int) $m[2];
			if ( $h < 24 && $i < 60 ) {
				return sprintf( '%02d:%02d', $h, $i );
			}
		}
		return '';
	}

	/**
	 * Terminblöcke speichern (sanitiziertes JSON-Array).
	 */
	public static function save( int $post_id, array $termine ): void {
		update_post_meta( $post_id, self::META_TERMINE, wp_json_encode( self::sanitize( $termine ) ) );
	}

	/**
	 * Fachliche Validierung eines Blocks: Datum/Zeiten formal gültig und
	 * Beginn vor Ende (sonst ist der Block fachlich unsinnig).
	 */
	public static function is_valid_block( array $t ): bool {
		$datum  = Flz_Ibf_Logic::normalize_date( (string) ( $t['datum'] ?? '' ) );
		$beginn = self::sanitize_time( (string) ( $t['beginn'] ?? '' ) );
		$ende   = self::sanitize_time( (string) ( $t['ende'] ?? '' ) );
		if ( '' === $datum || '' === $beginn || '' === $ende ) {
			return false;
		}
		return strcmp( $beginn, $ende ) < 0;
	}

	/**
	 * Strukturierte Zeilen aus der Admin-UI (Array aus datum/beginn/ende)
	 * parsen: formal sanitizen + fachlich validieren (Beginn < Ende).
	 *
	 * @return array<int, array{datum: string, beginn: string, ende: string}>
	 */
	public static function parse_rows( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$block = array(
				'datum'  => (string) ( $row['datum'] ?? '' ),
				'beginn' => (string) ( $row['beginn'] ?? '' ),
				'ende'   => (string) ( $row['ende'] ?? '' ),
			);
			if ( ! self::is_valid_block( $block ) ) {
				continue;
			}
			$out[] = $block;
		}
		return self::sanitize( $out );
	}

	/**
	 * Speichern mit Undo-Puffer: der bisherige Stand landet einmalig in
	 * `_flz_ibf_termine_prev` und kann per undo() wiederhergestellt werden.
	 */
	public static function save_with_undo( int $post_id, array $termine ): void {
		$current = (string) get_post_meta( $post_id, self::META_TERMINE, true );
		$new     = wp_json_encode( self::sanitize( $termine ) );
		if ( '' !== $current && $current !== $new ) {
			update_post_meta( $post_id, self::META_TERMINE_PREV, $current );
		} elseif ( '' !== $current && $current === $new ) {
			delete_post_meta( $post_id, self::META_TERMINE_PREV );
		}
		update_post_meta( $post_id, self::META_TERMINE, $new );
	}

	/**
	 * Letzten gespeicherten Stand wiederherstellen (Undo); ohne Vorzustand No-Op.
	 *
	 * @return bool true, wenn ein Vorzustand wiederhergestellt wurde.
	 */
	public static function undo( int $post_id ): bool {
		$prev = (string) get_post_meta( $post_id, self::META_TERMINE_PREV, true );
		if ( '' === $prev ) {
			return false;
		}
		update_post_meta( $post_id, self::META_TERMINE, $prev );
		delete_post_meta( $post_id, self::META_TERMINE_PREV );
		return true;
	}

	/**
	 * Terminblöcke laden; migriert additiv/idempotent aus dem Alt-Einzeltermin,
	 * falls noch keine Blöcke gespeichert sind.
	 *
	 * @return array<int, array{datum: string, beginn: string, ende: string}>
	 */
	public static function get( int $post_id ): array {
		$raw = (string) get_post_meta( $post_id, self::META_TERMINE, true );
		if ( '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				return self::sanitize( $decoded );
			}
		}
		// Migration: Altbestand (Einzeltermin) -> ein Terminblock.
		$datum = Flz_Ibf_Logic::normalize_date( (string) get_post_meta( $post_id, Flz_Ibf_Store::FMETA_DATUM, true ) );
		if ( '' === $datum ) {
			return array();
		}
		list( $beginn, $ende ) = self::from_legacy_uhrzeit( (string) get_post_meta( $post_id, Flz_Ibf_Store::FMETA_UHRZEIT, true ) );
		$block                 = array(
			'datum'  => $datum,
			'beginn' => $beginn,
			'ende'   => $ende,
		);
		$termine               = self::sanitize( array( $block ) );
		if ( array() !== $termine ) {
			self::save( $post_id, $termine );
		}
		return $termine;
	}

	/**
	 * Alt-Uhrzeit ("HH:MM-HH:MM", "HH:MM bis HH:MM", "HH:MM") in Beginn/Ende.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function from_legacy_uhrzeit( string $uhrzeit ): array {
		$uhrzeit = trim( $uhrzeit );
		if ( preg_match( '/^(\d{1,2}:\d{2})\s*(?:-|bis)\s*(\d{1,2}:\d{2})$/i', $uhrzeit, $m ) ) {
			return array( self::sanitize_time( $m[1] ), self::sanitize_time( $m[2] ) );
		}
		$beginn = self::sanitize_time( $uhrzeit );
		return array( $beginn, $beginn );
	}

	/**
	 * Migration aller Fortbildungen (Altbestand -> Terminblöcke); idempotent.
	 *
	 * @return int Anzahl migrierter Fortbildungen.
	 */
	public static function migrate_all(): int {
		$count = 0;
		foreach ( Flz_Ibf_Store::all_fortbildungen() as $fb ) {
			$post_id = (int) $fb['id'];
			$raw     = (string) get_post_meta( $post_id, self::META_TERMINE, true );
			if ( '' !== $raw ) {
				continue; // bereits migriert.
			}
			self::get( $post_id ); // löst die Migration aus.
			if ( '' !== (string) get_post_meta( $post_id, self::META_TERMINE, true ) ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * CSV-Zeilen (Semikolon-getrennt, RFC-4180 via fputcsv-kompatiblem Format)
	 * für einen Satz Terminblöcke.
	 *
	 * @return string[]
	 */
	public static function to_csv_rows( array $termine ): array {
		$rows = array( array( 'Datum', 'Beginn', 'Ende' ) );
		foreach ( self::sanitize( $termine ) as $t ) {
			$rows[] = array( $t['datum'], $t['beginn'], $t['ende'] );
		}
		$out = array();
		foreach ( $rows as $row ) {
			$line = '';
			foreach ( $row as $i => $cell ) {
				if ( $i > 0 ) {
					$line .= ';';
				}
				$cell  = (string) $cell;
				$needs = strpbrk( $cell, ";\"\n\r" ) !== false;
				$line .= $needs ? '"' . str_replace( '"', '""', $cell ) . '"' : $cell;
			}
			$out[] = $line;
		}
		return $out;
	}
}
