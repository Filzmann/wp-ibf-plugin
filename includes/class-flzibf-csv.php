<?php
/**
 * CSV-Export der Anmeldeliste (nur serverseitig nach Capability-Prüfung).
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Baut das CSV für eine Fortbildung.
 */
final class Flzibf_Csv {

	/**
	 * Export aller Anmeldungen einer Fortbildung inkl. Zusatzfelder.
	 * Liefert UTF-8-BOM + Semikolon-CSV (DE-Excel-kompatibel).
	 */
	public static function export( int $fortbildung_id ): string {
		$fortbildung = Flzibf_Store::get_fortbildung( $fortbildung_id );
		if ( ! $fortbildung ) {
			return '';
		}
		$headers = array( 'ID', 'Name', 'E-Mail', 'Status', 'Priorität', 'Notiz', 'Angemeldet am' );
		foreach ( $fortbildung['felder'] as $feld ) {
			$headers[] = $feld['label'];
		}
		$rows = array();
		foreach ( Flzibf_Store::get_anmeldungen( $fortbildung_id ) as $an ) {
			$row = array(
				$an['id'],
				$an['name'],
				$an['email'],
				$an['status'],
				$an['priority'],
				$an['notiz'],
				$an['created'],
			);
			foreach ( $fortbildung['felder'] as $feld ) {
				$row[] = Flzibf_Logic::feld_display_value( $an['felder'][ $feld['key'] ] ?? '' );
			}
			$rows[] = $row;
		}
		return "\xEF\xBB\xBF" . Flzibf_Logic::build_csv( $headers, $rows );
	}
}
