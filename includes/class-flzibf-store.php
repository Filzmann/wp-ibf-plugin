<?php
/**
 * Datenzugriff (WordPress-CPT/Post-Meta). Alle Schreibzugriffe sanitizen,
 * Lesezugriffe laufen über WP_Query-Meta-Abfragen.
 *
 * @package flzibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Store für Fortbildungen und Anmeldungen auf Basis der Custom Post Types.
 */
final class Flzibf_Store {

	const CPT_FORTBILDUNG = 'flzibf_fortbildung';
	const CPT_ANMELDUNG   = 'flzibf_anmeldung';

	const META_FORTBILDUNG_ID = '_flzibf_fortbildung_id';
	const META_NAME           = '_flzibf_name';
	const META_EMAIL          = '_flzibf_email';
	const META_STATUS         = '_flzibf_status';
	const META_FELDER         = '_flzibf_felder';
	const META_PRIORITY       = '_flzibf_priority';
	const META_TOKEN          = '_flzibf_token';
	const META_CREATED        = '_flzibf_created';
	const META_NACHRUECK      = '_flzibf_nachrueck';
	const META_NOTIZ          = '_flzibf_notiz';

	const FELD_META_PREFIX = '_flzibf_feld_';

	const FMETA_DATUM          = '_flzibf_datum';
	const FMETA_UHRZEIT        = '_flzibf_uhrzeit';
	const FMETA_ORT            = '_flzibf_ort';
	const FMETA_ZIELGRUPPE     = '_flzibf_zielgruppe';
	const FMETA_ANMELDESCHLUSS = '_flzibf_anmeldeschluss';
	const FMETA_KAPAZITAET     = '_flzibf_kapazitaet';
	const FMETA_SICHTBAR       = '_flzibf_sichtbar';
	const FMETA_FELDER         = '_flzibf_felder';
	const FMETA_FIXIERT        = '_flzibf_fixiert';
	const FMETA_ERINNERUNG     = '_flzibf_erinnerung_gesendet';
	const FMETA_KATEGORIE      = '_flzibf_kategorie';
	const FMETA_FARBE          = '_flzibf_farbe';

	/**
	 * Fortbildung normalisiert laden.
	 */
	public static function get_fortbildung( int $post_id ): ?array {
		$post = get_post( $post_id );
		if ( ! $post || self::CPT_FORTBILDUNG !== $post->post_type ) {
			return null;
		}
		$kap = (int) get_post_meta( $post_id, self::FMETA_KAPAZITAET, true );
		return array(
			'id'              => $post_id,
			// Titel sanitizen (Tags/Steuerzeichen raus) — schützt Mail-Betreff und Admin-Ausgabe.
			'title'           => Flzibf_Logic::clean_text( (string) $post->post_title ),
			'datum'           => Flzibf_Logic::normalize_date( (string) get_post_meta( $post_id, self::FMETA_DATUM, true ) ),
			'uhrzeit'         => Flzibf_Logic::clean_text( (string) get_post_meta( $post_id, self::FMETA_UHRZEIT, true ) ),
			'ort'             => Flzibf_Logic::clean_text( (string) get_post_meta( $post_id, self::FMETA_ORT, true ) ),
			'zielgruppe'      => Flzibf_Logic::clean_text( (string) get_post_meta( $post_id, self::FMETA_ZIELGRUPPE, true ) ),
			'anmeldeschluss'  => Flzibf_Logic::normalize_date( (string) get_post_meta( $post_id, self::FMETA_ANMELDESCHLUSS, true ) ),
			'kapazitaet'      => $kap,
			'sichtbar'        => (bool) get_post_meta( $post_id, self::FMETA_SICHTBAR, true ),
			'felder'          => Flzibf_Logic::sanitize_feld_defs( (array) get_post_meta( $post_id, self::FMETA_FELDER, true ) ),
			'fixiert'         => (string) get_post_meta( $post_id, self::FMETA_FIXIERT, true ),
			'erinnerung_gesendet' => (string) get_post_meta( $post_id, self::FMETA_ERINNERUNG, true ),
			'kategorie'       => Flzibf_Logic::sanitize_kategorie( (string) get_post_meta( $post_id, self::FMETA_KATEGORIE, true ) ),
			'farbe'           => Flzibf_Logic::sanitize_farbe( (string) get_post_meta( $post_id, self::FMETA_FARBE, true ) ),
		);
	}

	/**
	 * Einzelnes Fortbildungs-Meta-Feld schreiben.
	 */
	public static function update_fortbildung_meta( int $post_id, string $key, $value ): void {
		update_post_meta( $post_id, $key, $value );
	}

	/**
	 * Alle veröffentlichten Fortbildungen (für Cron/Übersichten).
	 *
	 * @return array[]
	 */
	public static function all_fortbildungen(): array {
		$q   = new WP_Query(
			array(
				'post_type'      => self::CPT_FORTBILDUNG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$out = array();
		foreach ( $q->posts as $post ) {
			$id = (int) ( is_object( $post ) ? $post->ID : $post );
			$fb = self::get_fortbildung( $id );
			if ( $fb ) {
				$out[] = $fb;
			}
		}
		return $out;
	}

	/**
	 * Alle veröffentlichten und sichtbaren Fortbildungen (öffentliche Liste),
	 * sortiert nach Veranstaltungsdatum, dann Titel.
	 *
	 * @return array[]
	 */
	public static function visible_fortbildungen(): array {
		$q   = new WP_Query(
			array(
				'post_type'      => self::CPT_FORTBILDUNG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query auf indiziertem meta_key (kleine fachliche Tabellen).
				'meta_query'     => array(
					array( 'key' => self::FMETA_SICHTBAR, 'value' => '1' ),
				),
			)
		);
		$out = array();
		foreach ( $q->posts as $post ) {
			$id = (int) ( is_object( $post ) ? $post->ID : $post );
			$fb = self::get_fortbildung( $id );
			if ( $fb ) {
				$out[] = $fb;
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$cmp = strcmp( (string) $a['datum'], (string) $b['datum'] );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return strcasecmp( (string) $a['title'], (string) $b['title'] );
			}
		);
		return $out;
	}

	/**
	 * Anzahl aktiver Anmeldungen einer Fortbildung (alle Status außer
	 * abgemeldet/krank) für die öffentliche Platzanzeige.
	 */
	public static function count_active_anmeldungen( int $fortbildung_id ): int {
		$total = 0;
		foreach ( Flzibf_Logic::statuses() as $s ) {
			if ( Flzibf_Logic::is_active_status( $s ) ) {
				$total += self::count_status( $fortbildung_id, $s );
			}
		}
		return $total;
	}

	/**
	 * Fortbildung-Meta aus validierten Rohdaten speichern.
	 */
	public static function save_fortbildung( int $post_id, array $data ): void {
		update_post_meta( $post_id, self::FMETA_DATUM, Flzibf_Logic::normalize_date( (string) ( $data['datum'] ?? '' ) ) );
		update_post_meta( $post_id, self::FMETA_UHRZEIT, Flzibf_Logic::clean_text( (string) ( $data['uhrzeit'] ?? '' ) ) );
		update_post_meta( $post_id, self::FMETA_ORT, Flzibf_Logic::clean_text( (string) ( $data['ort'] ?? '' ) ) );
		update_post_meta( $post_id, self::FMETA_ZIELGRUPPE, Flzibf_Logic::clean_text( (string) ( $data['zielgruppe'] ?? '' ) ) );
		update_post_meta( $post_id, self::FMETA_ANMELDESCHLUSS, Flzibf_Logic::normalize_date( (string) ( $data['anmeldeschluss'] ?? '' ) ) );
		update_post_meta( $post_id, self::FMETA_KAPAZITAET, max( 0, (int) ( $data['kapazitaet'] ?? 0 ) ) );
		update_post_meta( $post_id, self::FMETA_SICHTBAR, ! empty( $data['sichtbar'] ) ? 1 : 0 );
		update_post_meta( $post_id, self::FMETA_FELDER, Flzibf_Logic::sanitize_feld_defs( (array) ( $data['felder'] ?? array() ) ) );
		// Kategorie/Farbe (Vertrag flzibf-wp-sync-v1 §12 v1.2): sanitized persistieren.
		update_post_meta( $post_id, self::FMETA_KATEGORIE, Flzibf_Logic::sanitize_kategorie( (string) ( $data['kategorie'] ?? '' ) ) );
		update_post_meta( $post_id, self::FMETA_FARBE, Flzibf_Logic::sanitize_farbe( (string) ( $data['farbe'] ?? '' ) ) );
	}

	/**
	 * Neue Anmeldung anlegen (Status immer "angemeldet").
	 */
	public static function create_anmeldung( int $fortbildung_id, string $name, string $email, array $felder ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => self::CPT_ANMELDUNG,
				'post_status' => 'publish',
				'post_title'  => $name . ' <' . $email . '>',
				'post_date'   => current_time( 'mysql' ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_post_meta( $id, self::META_FORTBILDUNG_ID, $fortbildung_id );
		update_post_meta( $id, self::META_NAME, Flzibf_Logic::clean_text( $name ) );
		update_post_meta( $id, self::META_EMAIL, Flzibf_Logic::normalize_email( $email ) );
		update_post_meta( $id, self::META_STATUS, Flzibf_Logic::STATUS_ANGEMELDET );
		update_post_meta( $id, self::META_FELDER, $felder );
		// Zusatzfeld-Werte zusätzlich als eigene Meta-Zeilen spiegeln, damit
		// WP_Query serverseitig nach Zusatzfeldern filtern und sortieren kann.
		foreach ( $felder as $key => $value ) {
			update_post_meta( $id, self::feld_meta_key( (string) $key ), is_bool( $value ) ? ( $value ? '1' : '' ) : (string) $value );
		}
		update_post_meta( $id, self::META_PRIORITY, 0 );
		update_post_meta( $id, self::META_TOKEN, wp_generate_password( 32, false ) );
		update_post_meta( $id, self::META_CREATED, current_time( 'mysql' ) );
		update_post_meta( $id, self::META_NACHRUECK, '' );
		update_post_meta( $id, self::META_NOTIZ, '' );
		return (int) $id;
	}

	/**
	 * Meta-Key eines Zusatzfeld-Werts (für serverseitige Filter/Sortierung).
	 */
	public static function feld_meta_key( string $feld_key ): string {
		return self::FELD_META_PREFIX . preg_replace( '/[^a-z0-9_\-]/', '_', strtolower( $feld_key ) );
	}

	/**
	 * Anmeldung normalisiert laden.
	 */
	public static function get_anmeldung( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || self::CPT_ANMELDUNG !== $post->post_type ) {
			return null;
		}
		return array(
			'id'             => $id,
			'fortbildung_id' => (int) get_post_meta( $id, self::META_FORTBILDUNG_ID, true ),
			'name'           => (string) get_post_meta( $id, self::META_NAME, true ),
			'email'          => (string) get_post_meta( $id, self::META_EMAIL, true ),
			'status'         => (string) get_post_meta( $id, self::META_STATUS, true ),
			'felder'         => (array) get_post_meta( $id, self::META_FELDER, true ),
			'priority'       => (int) get_post_meta( $id, self::META_PRIORITY, true ),
			'token'          => (string) get_post_meta( $id, self::META_TOKEN, true ),
			'created'        => (string) get_post_meta( $id, self::META_CREATED, true ),
			'nachrueck'      => (string) get_post_meta( $id, self::META_NACHRUECK, true ),
			'notiz'          => (string) get_post_meta( $id, self::META_NOTIZ, true ),
		);
	}

	/**
	 * Alle bisher vergebenen Notiz-Tags (eindeutig, sortiert, max. 100)
	 * als Vorschläge für die Tag-Badges im Backend.
	 *
	 * @return string[]
	 */
	public static function distinct_notizen(): array {
		$q = new WP_Query(
			array(
				'post_type'      => self::CPT_ANMELDUNG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query auf indiziertem meta_key (kleine fachliche Tabellen).
				'meta_query'     => array(
					array( 'key' => self::META_NOTIZ, 'compare' => '!=', 'value' => '' ),
				),
			)
		);
		$tags = array();
		foreach ( $q->posts as $id ) {
			foreach ( Flzibf_Logic::notiz_tags( (string) get_post_meta( (int) $id, self::META_NOTIZ, true ) ) as $tag ) {
				$tags[ mb_strtolower( $tag ) ] = $tag;
			}
		}
		$tags = array_values( $tags );
		sort( $tags, SORT_STRING | SORT_FLAG_CASE );
		return array_slice( $tags, 0, 100 );
	}

	public static function update_anmeldung_meta( int $id, string $key, $value ): void {
		update_post_meta( $id, $key, $value );
	}

	public static function set_status( int $id, string $status ): void {
		update_post_meta( $id, self::META_STATUS, $status );
	}

	/**
	 * Anmeldung vollständig und irreversibel löschen (DSGVO-Löschung inkl.
	 * Post-Meta, nicht nur Papierkorb).
	 */
	public static function delete_anmeldung( int $id ): bool {
		$result = wp_delete_post( $id, true );
		return ! is_wp_error( $result ) && false !== $result && null !== $result;
	}

	/**
	 * Alle Anmeldungen einer Fortbildung (älteste zuerst).
	 *
	 * @return array[]
	 */
	public static function get_anmeldungen( int $fortbildung_id ): array {
		$res = self::query_anmeldungen( $fortbildung_id, array( 'per_page' => -1, 'orderby' => 'date', 'order' => 'ASC' ) );
		return $res['items'];
	}

	/**
	 * Aktive Anmeldung mit derselben E-Mail finden (Dubletten-Schutz).
	 */
	public static function find_active_email( int $fortbildung_id, string $email ): ?int {
		$q = new WP_Query(
			array(
				'post_type'      => self::CPT_ANMELDUNG,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query auf indiziertem meta_key (kleine fachliche Tabellen).
				'meta_query'     => array(
					array( 'key' => self::META_FORTBILDUNG_ID, 'value' => $fortbildung_id ),
					array( 'key' => self::META_EMAIL, 'value' => Flzibf_Logic::normalize_email( $email ) ),
					array(
						'key'     => self::META_STATUS,
						'compare' => 'NOT IN',
						'value'   => array( Flzibf_Logic::STATUS_ABGEMELDET, Flzibf_Logic::STATUS_KRANK ),
					),
				),
			)
		);
		return $q->posts ? (int) $q->posts[0] : null;
	}

	/**
	 * Anmeldung über Abmeldetoken finden (konstantzeitiger Vergleich).
	 */
	public static function find_by_token( string $token ): ?int {
		if ( '' === $token || strlen( $token ) < 16 ) {
			return null;
		}
		$q = new WP_Query(
			array(
				'post_type'      => self::CPT_ANMELDUNG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query auf indiziertem meta_key (kleine fachliche Tabellen).
				'meta_query'     => array(
					array( 'key' => self::META_TOKEN, 'value' => $token ),
				),
			)
		);
		foreach ( $q->posts as $id ) {
			$stored = (string) get_post_meta( (int) $id, self::META_TOKEN, true );
			if ( hash_equals( $stored, $token ) ) {
				return (int) $id;
			}
		}
		return null;
	}

	/**
	 * Anzahl Anmeldungen einer Fortbildung mit einem Status.
	 */
	public static function count_status( int $fortbildung_id, string $status ): int {
		$q = new WP_Query(
			array(
				'post_type'      => self::CPT_ANMELDUNG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query auf indiziertem meta_key (kleine fachliche Tabellen).
				'meta_query'     => array(
					array( 'key' => self::META_FORTBILDUNG_ID, 'value' => $fortbildung_id ),
					array( 'key' => self::META_STATUS, 'value' => $status ),
				),
			)
		);
		return count( $q->posts );
	}

	/**
	 * Status-Counts einer Fortbildung.
	 */
	public static function counts( int $fortbildung_id ): array {
		$out = array();
		foreach ( Flzibf_Logic::statuses() as $s ) {
			$out[ $s ] = self::count_status( $fortbildung_id, $s );
		}
		return $out;
	}

	/**
	 * Gefilterte/sortierte Anmeldungsliste (Admin-Tabelle).
	 *
	 * @param array $args status, search, feld (key=>value), orderby, order, per_page, paged.
	 * @return array{items: array[], total: int}
	 */
	public static function query_anmeldungen( int $fortbildung_id, array $args = array() ): array {
		$meta_query = self::anmeldungen_meta_query( $fortbildung_id, $args );
		$items      = self::fetch_anmeldungen( $meta_query, isset( $args['search'] ) ? (string) $args['search'] : '' );
		$items      = self::sort_anmeldungen( $items, (string) ( $args['orderby'] ?? 'date' ), (string) ( $args['order'] ?? 'ASC' ), (string) ( $args['orderby_feld'] ?? '' ) );

		$total    = count( $items );
		$per_page = (int) ( $args['per_page'] ?? 20 );
		if ( $per_page > 0 ) {
			$paged = max( 1, (int) ( $args['paged'] ?? 1 ) );
			$items = array_slice( $items, ( $paged - 1 ) * $per_page, $per_page );
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Baut die Meta-Query für die gefilterte Anmeldungsliste.
	 *
	 * @param array $args status, notiz, feld (key=>value).
	 */
	private static function anmeldungen_meta_query( int $fortbildung_id, array $args ): array {
		$meta_query = array(
			array( 'key' => self::META_FORTBILDUNG_ID, 'value' => $fortbildung_id ),
		);
		if ( ! empty( $args['status'] ) ) {
			$meta_query[] = array( 'key' => self::META_STATUS, 'value' => (string) $args['status'] );
		}
		if ( ! empty( $args['notiz'] ) ) {
			$meta_query[] = array( 'key' => self::META_NOTIZ, 'value' => (string) $args['notiz'], 'compare' => 'LIKE' );
		}
		// Zusatzfeld-Filter serverseitig über gespiegelte Feld-Meta.
		if ( ! empty( $args['feld'] ) && is_array( $args['feld'] ) ) {
			foreach ( $args['feld'] as $key => $value ) {
				if ( '' === (string) $value ) {
					continue;
				}
				$meta_query[] = array( 'key' => self::feld_meta_key( (string) $key ), 'value' => (string) $value );
			}
		}
		return $meta_query;
	}

	/**
	 * Lädt alle zur Meta-Query passenden Anmeldungen.
	 *
	 * @return array[]
	 */
	private static function fetch_anmeldungen( array $meta_query, string $search ): array {
		// Nur echte Filter als Meta-Query: Sortier-Clauseln als EXISTS würden in
		// WP_Query INNER JOINs erzeugen und Anmeldungen ohne die jeweilige
		// Meta-Zeile (z. B. Altbestand ohne Notiz) spurlos aus der Liste werfen.
		$q_args = array(
			'post_type'      => self::CPT_ANMELDUNG,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query auf indiziertem meta_key (kleine fachliche Tabellen).
			'meta_query'     => $meta_query,
			'orderby'        => 'date',
			'order'          => 'ASC',
		);
		if ( '' !== $search ) {
			$q_args['s'] = $search;
		}
		$q     = new WP_Query( $q_args );
		$items = array();
		foreach ( $q->posts as $post ) {
			$an = self::get_anmeldung( (int) ( is_object( $post ) ? $post->ID : $post ) );
			if ( null !== $an ) {
				$items[] = $an;
			}
		}
		return $items;
	}

	/**
	 * Sortiert die Anmeldungsliste in PHP: robust gegen fehlende Meta-Zeilen, unabhängig vom SQL-Join.
	 *
	 * @param array[] $items Anmeldungen.
	 * @return array[]
	 */
	private static function sort_anmeldungen( array $items, string $orderby, string $order, string $orderby_feld ): array {
		$dir = 'DESC' === strtoupper( $order ) ? -1 : 1;
		usort(
			$items,
			static function ( $a, $b ) use ( $orderby, $dir, $orderby_feld ) {
				$cmp = self::compare_anmeldungen( $a, $b, $orderby, $orderby_feld );
				if ( 0 !== $cmp ) {
					return $cmp * $dir;
				}
				// Tiebreak: älteste zuerst, dann ID (stabile Reihenfolge).
				$cmp = strcmp( (string) $a['created'], (string) $b['created'] );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return (int) $a['id'] <=> (int) $b['id'];
			}
		);
		return $items;
	}

	/**
	 * Vergleicht zwei Anmeldungen anhand der Sortierspalte.
	 *
	 * @param array $a Erste Anmeldung.
	 * @param array $b Zweite Anmeldung.
	 */
	private static function compare_anmeldungen( array $a, array $b, string $orderby, string $orderby_feld ): int {
		if ( '' !== $orderby_feld ) {
			$va  = $a['felder'][ $orderby_feld ] ?? '';
			$vb  = $b['felder'][ $orderby_feld ] ?? '';
			return strcasecmp( self::feld_sort_value( $va ), self::feld_sort_value( $vb ) );
		}
		if ( 'name' === $orderby ) {
			return strcasecmp( (string) $a['name'], (string) $b['name'] );
		}
		if ( 'email' === $orderby ) {
			return strcasecmp( (string) $a['email'], (string) $b['email'] );
		}
		if ( 'status' === $orderby ) {
			return strcmp( (string) $a['status'], (string) $b['status'] );
		}
		if ( 'priority' === $orderby ) {
			return (int) $a['priority'] <=> (int) $b['priority'];
		}
		if ( 'notiz' === $orderby ) {
			return strcasecmp( (string) $a['notiz'], (string) $b['notiz'] );
		}
		return strcmp( (string) $a['created'], (string) $b['created'] );
	}

	/**
	 * Zusatzfeld-Wert für die Sortierung normalisieren (Checkbox bool → '1'/'').
	 */
	private static function feld_sort_value( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		return (string) $value;
	}

	/**
	 * Warteliste einer Fortbildung in Nachrücker-Reihenfolge
	 * (Priorität aufsteigend, dann älteste Anmeldung).
	 *
	 * @return array[]
	 */
	public static function get_warteliste( int $fortbildung_id ): array {
		$items = self::get_anmeldungen( $fortbildung_id );
		$wl    = array_values(
			array_filter(
				$items,
				static function ( $an ) {
					return Flzibf_Logic::STATUS_WARTELISTE === $an['status'];
				}
			)
		);
		usort(
			$wl,
			static function ( $a, $b ) {
				if ( $a['priority'] !== $b['priority'] ) {
					return $a['priority'] <=> $b['priority'];
				}
				return strcmp( $a['created'], $b['created'] );
			}
		);
		return $wl;
	}

	/**
	 * Offene Nachrücker-Vorschläge einer Fortbildung.
	 *
	 * @return array[]
	 */
	public static function get_nachrueck_vorschlaege( int $fortbildung_id ): array {
		return array_values(
			array_filter(
				self::get_anmeldungen( $fortbildung_id ),
				static function ( $an ) {
					return '' !== $an['nachrueck'] && Flzibf_Logic::STATUS_WARTELISTE === $an['status'];
				}
			)
		);
	}
}

// is_wp_error()/WP_Error existieren immer — das Plugin laeuft nur innerhalb von WordPress (Core-Polyfills per function_exists/class_exists sind im Review unzulaessig; Test-Stubs liegen in tests/bootstrap-stubs.php).
