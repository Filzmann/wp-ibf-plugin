<?php
/**
 * Orchestrierung: Anmeldung, Statusübergänge, Nachrücker, CSV.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fachliche Abläufe zwischen Store, Logik und Mailer.
 */
final class Flzibf_Service {

	/**
	 * Option: Aufbewahrungsfrist in Monaten (0 = deaktiviert, Default 12).
	 * Zählt ab dem Datum der Fortbildung.
	 */
	const OPTION_AUFBEWAHRUNG_MONATE = 'flzibf_aufbewahrung_monate';

	/**
	 * Option: Protokoll des letzten Löschlaufs (nur Zeitstempel + Anzahlen,
	 * keine personenbezogenen Daten).
	 */
	const OPTION_LOESCHLAUF = 'flzibf_loeschlauf';

	/**
	 * Neue Anmeldung aus (bereits nonce-/honeypot-geprüften) Formulardaten.
	 *
	 * @param array $input fortbildung_id, name, email, felder.
	 * @return array{ok: bool, code: string, errors: string[]}
	 */
	public static function submit( array $input ): array {
		$fail = static function ( string $code, array $errors = array() ) {
			return array( 'ok' => false, 'code' => $code, 'errors' => $errors );
		};

		$fortbildung_id = absint( $input['fortbildung_id'] ?? 0 );
		$fortbildung    = $fortbildung_id ? Flzibf_Store::get_fortbildung( $fortbildung_id ) : null;
		if ( ! $fortbildung ) {
			return $fail( 'not_found' );
		}
		if ( ! $fortbildung['sichtbar'] ) {
			return $fail( 'not_visible' );
		}
		if ( ! Flzibf_Logic::is_anmeldung_offen( $fortbildung['anmeldeschluss'] ) ) {
			return $fail( 'closed' );
		}

		$name  = Flzibf_Logic::clean_text( (string) ( $input['name'] ?? '' ) );
		$email = Flzibf_Logic::normalize_email( (string) ( $input['email'] ?? '' ) );
		if ( '' === $name || strlen( $name ) > 200 ) {
			return $fail( 'invalid', array( 'name' ) );
		}
		if ( ! Flzibf_Logic::is_valid_email( $email ) ) {
			return $fail( 'invalid', array( 'email' ) );
		}

		$feld_input = isset( $input['felder'] ) && is_array( $input['felder'] ) ? $input['felder'] : array();
		list( $feld_errors, $feld_values ) = Flzibf_Logic::validate_feld_values( $fortbildung['felder'], $feld_input );
		if ( array() !== $feld_errors ) {
			return $fail( 'invalid', $feld_errors );
		}

		if ( Flzibf_Store::find_active_email( $fortbildung_id, $email ) ) {
			return $fail( 'duplicate' );
		}

		$id = Flzibf_Store::create_anmeldung( $fortbildung_id, $name, $email, $feld_values );
		if ( ! $id ) {
			return $fail( 'error' );
		}
		$anmeldung = Flzibf_Store::get_anmeldung( $id );
		Flzibf_Mailer::eingangsbestaetigung( $anmeldung, $fortbildung );
		return array( 'ok' => true, 'code' => 'ok', 'errors' => array(), 'id' => $id );
	}

	/**
	 * Status einer Anmeldung setzen inkl. Kapazitätsprüfung und Mails.
	 *
	 * @return array{ok: bool, code: string}
	 */
	public static function set_status( int $anmeldung_id, string $status ): array {
		$anmeldung = Flzibf_Store::get_anmeldung( $anmeldung_id );
		if ( ! $anmeldung ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		if ( ! Flzibf_Logic::is_valid_status( $status ) ) {
			return array( 'ok' => false, 'code' => 'invalid_status' );
		}
		$fortbildung = Flzibf_Store::get_fortbildung( $anmeldung['fortbildung_id'] );
		if ( ! $fortbildung ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		$previous = $anmeldung['status'];
		if ( $previous === $status ) {
			return array( 'ok' => true, 'code' => 'ok' );
		}
		if ( ! Flzibf_Logic::is_active_status( $previous ) ) {
			return array( 'ok' => false, 'code' => 'already' );
		}

		if ( Flzibf_Logic::STATUS_BESTAETIGT === $status ) {
			$bestaetigte = Flzibf_Store::count_status( $fortbildung['id'], Flzibf_Logic::STATUS_BESTAETIGT );
			if ( ! Flzibf_Logic::can_bestaetigen( $fortbildung['kapazitaet'], $bestaetigte ) ) {
				return array( 'ok' => false, 'code' => 'kapazitaet_erreicht' );
			}
		}

		Flzibf_Store::set_status( $anmeldung_id, $status );
		$anmeldung['status'] = $status;

		$code = 'ok';
		if ( Flzibf_Logic::STATUS_BESTAETIGT === $status ) {
			Flzibf_Store::update_anmeldung_meta( $anmeldung_id, Flzibf_Store::META_NACHRUECK, '' );
			Flzibf_Mailer::zusage( $anmeldung, $fortbildung );
		} elseif ( Flzibf_Logic::STATUS_WARTELISTE === $status ) {
			Flzibf_Mailer::warteliste_info( $anmeldung, $fortbildung );
		} elseif ( Flzibf_Logic::STATUS_ABGEMELDET === $status || Flzibf_Logic::STATUS_KRANK === $status ) {
			// Abmeldung und krank-Entfernung lösen beide den Nachrücker aus.
			$code = self::handle_nachruecker( $fortbildung, $previous );
		}
		return array( 'ok' => true, 'code' => $code );
	}

	/**
	 * Teilnehmer als krank entfernen: Status "krank", Hinweis als Notiz-Tag
	 * (zusammen mit "krank"), Nachrücker-Flow wie bei Abmeldung.
	 *
	 * @return array{ok: bool, code: string}
	 */
	public static function set_krank( int $anmeldung_id, string $hinweis = '' ): array {
		$anmeldung = Flzibf_Store::get_anmeldung( $anmeldung_id );
		if ( ! $anmeldung ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		if ( ! Flzibf_Logic::is_active_status( $anmeldung['status'] ) ) {
			return array( 'ok' => false, 'code' => 'already' );
		}
		$tags = Flzibf_Logic::notiz_tags( $anmeldung['notiz'] );
		$tags[] = 'krank';
		foreach ( Flzibf_Logic::notiz_tags( $hinweis ) as $tag ) {
			$tags[] = $tag;
		}
		$tags = array_values( array_unique( $tags ) );
		Flzibf_Store::update_anmeldung_meta( $anmeldung_id, Flzibf_Store::META_NOTIZ, implode( ', ', $tags ) );
		return self::set_status( $anmeldung_id, Flzibf_Logic::STATUS_KRANK );
	}

	/**
	 * Teilnehmerliste fixieren: Zeitstempel setzen und alle bestätigten
	 * Teilnehmer per Mail informieren (mit Abmelde-Link).
	 *
	 * @return array{ok: bool, code: string, sent: int}
	 */
	public static function fixiere_liste( int $fortbildung_id ): array {
		$fortbildung = Flzibf_Store::get_fortbildung( $fortbildung_id );
		if ( ! $fortbildung ) {
			return array( 'ok' => false, 'code' => 'not_found', 'sent' => 0 );
		}
		Flzibf_Store::update_fortbildung_meta( $fortbildung_id, Flzibf_Store::FMETA_FIXIERT, current_time( 'mysql' ) );
		$res  = Flzibf_Store::query_anmeldungen(
			$fortbildung_id,
			array( 'status' => Flzibf_Logic::STATUS_BESTAETIGT, 'per_page' => -1 )
		);
		$sent = 0;
		foreach ( $res['items'] as $an ) {
			if ( Flzibf_Mailer::fixiert( $an, $fortbildung ) ) {
				++$sent;
			}
		}
		return array( 'ok' => true, 'code' => 'liste_fixiert', 'sent' => $sent );
	}

	/**
	 * Cron-Job: Erinnerungs-Mail n Tage vor der Veranstaltung an alle
	 * bestätigten Teilnehmer (einmalig pro Fortbildung, mit Abmelde-Link,
	 * damit Warteliste nachrücken kann). n <= 0 deaktiviert.
	 *
	 * @return array{ok: bool, code: string, sent: int, fortbildungen: int}
	 */
	public static function erinnerung_cron(): array {
		$tage = (int) get_option( Flzibf_Mailer::OPTION_ERINNERUNG_TAGE, 3 );
		$out  = array( 'ok' => true, 'code' => 'ok', 'sent' => 0, 'fortbildungen' => 0 );
		if ( $tage <= 0 ) {
			return $out;
		}
		$heute = current_time( 'Y-m-d' );
		foreach ( Flzibf_Store::all_fortbildungen() as $fortbildung ) {
			if ( '' !== $fortbildung['erinnerung_gesendet'] ) {
				continue;
			}
			if ( ! Flzibf_Logic::erinnerung_faellig( $fortbildung['datum'], $tage, $heute ) ) {
				continue;
			}
			$res = Flzibf_Store::query_anmeldungen(
				$fortbildung['id'],
				array( 'status' => Flzibf_Logic::STATUS_BESTAETIGT, 'per_page' => -1 )
			);
			foreach ( $res['items'] as $an ) {
				if ( Flzibf_Mailer::erinnerung( $an, $fortbildung ) ) {
					++$out['sent'];
				}
			}
			Flzibf_Store::update_fortbildung_meta( $fortbildung['id'], Flzibf_Store::FMETA_ERINNERUNG, $heute );
			++$out['fortbildungen'];
		}
		return $out;
	}

	/**
	 * Nach Abmeldung einer bestätigten Person: älteste Warteliste vorschlagen
	 * (kein Statuswechsel, keine Zusage-Mail) und Info-Mail senden.
	 */
	private static function handle_nachruecker( array $fortbildung, string $previous_status ): string {
		if ( Flzibf_Logic::STATUS_BESTAETIGT !== $previous_status ) {
			return 'ok';
		}
		$warteliste = Flzibf_Store::get_warteliste( $fortbildung['id'] );
		if ( array() === $warteliste ) {
			return 'ok';
		}
		$pick = Flzibf_Logic::pick_nachruecker(
			array_map(
				static function ( $an ) {
					return array( 'id' => $an['id'], 'priority' => $an['priority'], 'created' => $an['created'] );
				},
				$warteliste
			)
		);
		if ( ! $pick ) {
			return 'ok';
		}
		Flzibf_Store::update_anmeldung_meta( (int) $pick['id'], Flzibf_Store::META_NACHRUECK, current_time( 'mysql' ) );
		$anmeldung = Flzibf_Store::get_anmeldung( (int) $pick['id'] );
		if ( $anmeldung ) {
			Flzibf_Mailer::platz_frei_info( $anmeldung, $fortbildung );
		}
		return 'nachruecker_vorgeschlagen';
	}

	/**
	 * Self-Service-Abmeldung über Token.
	 */
	public static function abmelden_by_token( string $token ): array {
		$id = Flzibf_Store::find_by_token( $token );
		if ( ! $id ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		$anmeldung = Flzibf_Store::get_anmeldung( $id );
		if ( ! $anmeldung || ! Flzibf_Logic::is_active_status( $anmeldung['status'] ) ) {
			return array( 'ok' => false, 'code' => 'already' );
		}
		return self::set_status( $id, Flzibf_Logic::STATUS_ABGEMELDET );
	}

	/**
	 * CSV-Export der Anmeldeliste einer Fortbildung.
	 */
	public static function csv_export( int $fortbildung_id ): string {
		return Flzibf_Csv::export( $fortbildung_id );
	}

	/**
	 * Gemeinsamer täglicher Wartungslauf (Cron): Erinnerungs-Mail +
	 * Löschlauf (Aufbewahrungsfrist).
	 *
	 * @return array{ok: bool, erinnerung: array, loeschlauf: array}
	 */
	public static function daily_maintenance(): array {
		$erinnerung = self::erinnerung_cron();
		$loeschlauf  = self::loeschlauf();
		return array(
			'ok'          => $erinnerung['ok'] && $loeschlauf['ok'],
			'erinnerung'  => $erinnerung,
			'loeschlauf'  => $loeschlauf,
		);
	}

	/**
	 * Löschlauf (DSGVO): löscht alle Anmeldungen (alle Status), deren
	 * Fortbildungstermin länger als die konfigurierte Frist zurückliegt.
	 * Fortbildungen selbst bleiben erhalten. Idempotent; Fehler pro
	 * Anmeldung brechen den Lauf nicht ab und werden protokolliert.
	 *
	 * @return array{ok: bool, code: string, monate: int, deleted: int, errors: int}
	 */
	public static function loeschlauf(): array {
		$monate = (int) get_option( self::OPTION_AUFBEWAHRUNG_MONATE, 12 );
		$out    = array( 'ok' => true, 'code' => 'ok', 'monate' => $monate, 'deleted' => 0, 'errors' => 0 );
		if ( $monate > 0 ) {
			$heute = current_time( 'Y-m-d' );
			foreach ( Flzibf_Store::all_fortbildungen() as $fortbildung ) {
				if ( ! Flzibf_Logic::aufbewahrung_abgelaufen( $fortbildung['datum'], $monate, $heute ) ) {
					continue;
				}
				$res = Flzibf_Store::query_anmeldungen( $fortbildung['id'], array( 'per_page' => -1 ) );
				foreach ( $res['items'] as $an ) {
					$id = (int) $an['id'];
					try {
						if ( Flzibf_Store::delete_anmeldung( $id ) ) {
							++$out['deleted'];
						} else {
							++$out['errors'];
							self::log_loeschlauf_error( $id, 'wp_delete_post fehlgeschlagen' );
						}
					} catch ( \Throwable $e ) {
						++$out['errors'];
						self::log_loeschlauf_error( $id, $e->getMessage() );
					}
				}
			}
		}
		self::record_loeschlauf( $out['deleted'], $out['errors'] );
		return $out;
	}

	/**
	 * Löschlauf-Protokoll speichern (nur Zeitstempel + Anzahlen —
	 * datensparsam, ohne personenbezogene Einzeldaten).
	 */
	private static function record_loeschlauf( int $deleted, int $errors ): void {
		update_option(
			self::OPTION_LOESCHLAUF,
			array(
				'ts'      => current_time( 'mysql' ),
				'deleted' => $deleted,
				'errors'  => $errors,
			)
		);
	}

	/**
	 * Fehler beim Löschen datensparsam protokollieren (nur Post-ID, keine
	 * Namen/E-Mails/Tokens).
	 */
	private static function log_loeschlauf_error( int $anmeldung_id, string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Datensparsame Fehlerdiagnose (nur Post-ID, keine personenbezogenen Daten).
		error_log( '[flz_ibf_anmeldung] Löschlauf: Anmeldung ' . $anmeldung_id . ' nicht gelöscht: ' . $message );
	}
}
