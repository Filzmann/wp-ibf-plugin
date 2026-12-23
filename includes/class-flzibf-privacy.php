<?php
/**
 * WordPress-Privacy: Exporter und Eraser für Anmeldedaten (personenbezogene
 * Daten: Name, E-Mail, Zusatzangaben je Anmeldung).
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registriert Exporter/Eraser für flzibf_anmeldung.
 */
final class Flzibf_Privacy {

	const EXPORTER_ID = 'flz-ibf-anmeldung';
	const ERASER_ID   = 'flz-ibf-anmeldung';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	public static function register_exporter( array $exporters ): array {
		$exporters[ self::EXPORTER_ID ] = array(
			'exporter_friendly_name' => __( 'FLZ IBF-Anmeldungen', 'flz-ibf-anmeldung' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( array $erasers ): array {
		$erasers[ self::ERASER_ID ] = array(
			'eraser_friendly_name' => __( 'FLZ IBF-Anmeldungen', 'flz-ibf-anmeldung' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Alle Anmeldungen zu einer E-Mail exportieren.
	 *
	 * @return array{data: array[], done: bool}
	 */
	public static function export( string $email_address, int $page = 1 ): array {
		$email = Flzibf_Logic::normalize_email( $email_address );
		$data  = array();
		$q     = new WP_Query(
			array(
				'post_type'      => Flzibf_Store::CPT_ANMELDUNG,
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'paged'          => max( 1, $page ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query auf indiziertem meta_key (kleine fachliche Tabellen).
				'meta_query'     => array(
					array( 'key' => Flzibf_Store::META_EMAIL, 'value' => $email ),
				),
			)
		);
		foreach ( $q->posts as $post ) {
			$an = Flzibf_Store::get_anmeldung( (int) $post->ID );
			if ( ! $an ) {
				continue;
			}
			$fb    = Flzibf_Store::get_fortbildung( $an['fortbildung_id'] );
			$props = array(
				array( 'name' => 'Name', 'value' => $an['name'] ),
				array( 'name' => 'E-Mail', 'value' => $an['email'] ),
				array( 'name' => 'Status', 'value' => $an['status'] ),
				array( 'name' => 'Interne Notiz', 'value' => $an['notiz'] ),
				array( 'name' => 'Angemeldet am', 'value' => $an['created'] ),
				array( 'name' => 'Fortbildung', 'value' => $fb ? $fb['title'] : (string) $an['fortbildung_id'] ),
			);
			foreach ( ( $fb['felder'] ?? array() ) as $feld ) {
				$value = $an['felder'][ $feld['key'] ] ?? '';
				$props[] = array(
					'name'  => $feld['label'],
					'value' => is_bool( $value ) ? ( $value ? 'ja' : 'nein' ) : (string) $value,
				);
			}
			$data[] = array(
				'group_id'    => 'flz_ibf_anmeldungen',
				'group_label' => __( 'IBF-Anmeldungen', 'flz-ibf-anmeldung' ),
				'item_id'     => 'flz-ibf-anmeldung-' . $an['id'],
				'data'        => $props,
			);
		}
		return array(
			'data' => $data,
			'done' => $page >= $q->max_num_pages,
		);
	}

	/**
	 * Anmeldedaten zu einer E-Mail löschen (Anmeldungs-Posts entfernen).
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email_address, int $page = 1 ): array {
		$email = Flzibf_Logic::normalize_email( $email_address );
		$export = self::export( $email, $page );
		$removed = false;
		foreach ( $export['data'] as $item ) {
			$id = (int) str_replace( 'flz-ibf-anmeldung-', '', $item['item_id'] );
			if ( $id && Flzibf_Store::get_anmeldung( $id ) ) {
				wp_delete_post( $id, true );
				$removed = true;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $export['done'],
		);
	}
}
