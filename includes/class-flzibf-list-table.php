<?php
/**
 * WP_List_Table der Anmeldungen je Fortbildung.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Sortier-/filterbare Anmeldetabelle mit Bulk-Aktionen.
 */
class Flzibf_List_Table extends WP_List_Table {

	private int $fortbildung_id;
	private array $fortbildung;

	public function __construct( int $fortbildung_id ) {
		$this->fortbildung_id = $fortbildung_id;
		$this->fortbildung    = Flzibf_Store::get_fortbildung( $fortbildung_id ) ?: array( 'felder' => array() );
		parent::__construct(
			array(
				'singular' => 'anmeldung',
				'plural'   => 'anmeldungen',
				'ajax'     => false,
			)
		);
	}

	public function get_columns(): array {
		$columns = array(
			'cb'       => '<input type="checkbox" />',
			'name'     => __( 'Name', 'flz-ibf-anmeldung' ),
			'email'    => __( 'E-Mail', 'flz-ibf-anmeldung' ),
		);
		foreach ( $this->fortbildung['felder'] as $feld ) {
			$columns[ 'feld_' . $feld['key'] ] = $feld['label'];
		}
		$columns['status']   = __( 'Status', 'flz-ibf-anmeldung' );
		$columns['priority'] = __( 'Priorität', 'flz-ibf-anmeldung' );
		$columns['notiz']    = __( 'Notiz (Tags)', 'flz-ibf-anmeldung' );
		$columns['created']  = __( 'Angemeldet am', 'flz-ibf-anmeldung' );
		return $columns;
	}

	public function get_sortable_columns(): array {
		$sortable = array(
			'name'     => array( 'name', false ),
			'email'    => array( 'email', false ),
			'status'   => array( 'status', false ),
			'priority' => array( 'priority', false ),
			'notiz'    => array( 'notiz', false ),
			'created'  => array( 'created', true ),
		);
		foreach ( $this->fortbildung['felder'] as $feld ) {
			$sortable[ 'feld_' . $feld['key'] ] = array( 'feld_' . $feld['key'], false );
		}
		return $sortable;
	}

	public function get_bulk_actions(): array {
		return array(
			'bestaetigen' => __( 'Bestätigen', 'flz-ibf-anmeldung' ),
			'warteliste'  => __( 'Auf Warteliste setzen', 'flz-ibf-anmeldung' ),
			'abmelden'    => __( 'Abmelden', 'flz-ibf-anmeldung' ),
			'krank'       => __( 'Als krank entfernen', 'flz-ibf-anmeldung' ),
		);
	}

	public function prepare_items(): void {
		$per_page = 20;
		$current  = $this->get_pagenum();
		$status   = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$search   = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$orderby  = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'created';
		$order    = isset( $_REQUEST['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) : 'ASC';
		$notiz    = isset( $_REQUEST['notiz'] ) ? Flzibf_Logic::clean_text( sanitize_text_field( wp_unslash( $_REQUEST['notiz'] ) ) ) : '';

		$feld_filter = array();
		foreach ( $this->fortbildung['felder'] as $feld ) {
			$param = 'feld_' . $feld['key'];
			if ( isset( $_REQUEST[ $param ] ) && '' !== sanitize_text_field( wp_unslash( $_REQUEST[ $param ] ) ) ) {
				$feld_filter[ $feld['key'] ] = Flzibf_Logic::clean_text( sanitize_text_field( wp_unslash( $_REQUEST[ $param ] ) ) );
			}
		}

		$orderby_feld = null;
		if ( 0 === strpos( $orderby, 'feld_' ) ) {
			$orderby_feld = substr( $orderby, 5 );
			$orderby      = 'date';
		}

		$res = Flzibf_Store::query_anmeldungen(
			$this->fortbildung_id,
			array(
				'status'       => $status,
				'search'       => $search,
				'feld'         => $feld_filter,
				'notiz'        => $notiz,
				'orderby'      => $orderby,
				'orderby_feld' => $orderby_feld,
				'order'        => $order,
				'per_page'     => $per_page,
				'paged'        => $current,
			)
		);
		$this->items = $res['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $res['total'],
				'per_page'    => $per_page,
				'total_pages' => max( 1, (int) ceil( $res['total'] / $per_page ) ),
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );
	}

	public function column_cb( $item ): string {
		return sprintf( '<input type="checkbox" name="anmeldung[]" value="%d" />', (int) $item['id'] );
	}

	public function column_name( $item ): string {
		$actions = array();
		$base    = admin_url( 'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG . '&page=' . Flzibf_Admin::PAGE . '&fortbildung=' . $this->fortbildung_id );
		foreach ( array_keys( Flzibf_Logic::status_actions() ) as $aktion ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'flzibf_aktion' => $aktion,
						'anmeldung'      => (int) $item['id'],
					),
					$base
				),
				Flzibf_Admin::NONCE_ADMIN
			);
			$label = array(
				'bestaetigen' => __( 'Bestätigen', 'flz-ibf-anmeldung' ),
				'warteliste'  => __( 'Warteliste', 'flz-ibf-anmeldung' ),
				'abmelden'    => __( 'Abmelden', 'flz-ibf-anmeldung' ),
				'krank'       => __( 'Als krank entfernen', 'flz-ibf-anmeldung' ),
			) [ $aktion ];
			$extra = 'krank' === $aktion ? ' class="flz-ibf-aktion-krank"' : '';
			$actions[ $aktion ] = sprintf( '<a href="%s"%s>%s</a>', esc_url( $url ), $extra, esc_html( $label ) );
		}
		$nachrueck = '' !== (string) $item['nachrueck']
			? ' <span class="flz-ibf-badge">' . esc_html__( 'Nachrücker vorgeschlagen', 'flz-ibf-anmeldung' ) . '</span>'
			: '';
		return sprintf(
			'<strong>%s</strong>%s<div class="row-actions">%s</div>',
			esc_html( $item['name'] ),
			$nachrueck,
			implode( ' | ', $actions )
		);
	}

	public function column_email( $item ): string {
		return esc_html( $item['email'] );
	}

	public function column_status( $item ): string {
		return sprintf(
			'<span class="flz-ibf-status flz-ibf-status-%s">%s</span>',
			esc_attr( $item['status'] ),
			esc_html( Flzibf_Logic::status_label( (string) $item['status'] ) )
		);
	}

	public function column_priority( $item ): string {
		// Inputs hängen per form-Attribut am externen Row-Save-Formular
		// (keine verschachtelten Formulare im Tabellen-Markup).
		return sprintf(
			'<input type="hidden" name="anmeldung" value="%d" form="flz-ibf-row-form" />'
			. '<label class="screen-reader-text" for="flz-ibf-prio-%1$d">%s</label>'
			. '<input type="number" id="flz-ibf-prio-%1$d" name="priority" value="%d" min="0" step="1" class="small-text" form="flz-ibf-row-form" />'
			. ' <button class="button button-small" type="submit" form="flz-ibf-row-form">%s</button>',
			(int) $item['id'],
			esc_html__( 'Priorität', 'flz-ibf-anmeldung' ),
			(int) $item['priority'],
			esc_html__( 'Speichern', 'flz-ibf-anmeldung' )
		);
	}

	public function column_notiz( $item ): string {
		return sprintf(
			'<label class="screen-reader-text" for="flz-ibf-notiz-%1$d">%s</label>'
			. '<input type="text" id="flz-ibf-notiz-%1$d" name="notiz" value="%s" maxlength="500" '
			. 'class="flz-ibf-notiz-input" list="flz-ibf-notiz-datalist" form="flz-ibf-row-form" '
			. 'placeholder="%s" autocomplete="off" />',
			(int) $item['id'],
			esc_html__( 'Interne Notiz (Tags, kommagetrennt)', 'flz-ibf-anmeldung' ),
			esc_attr( (string) $item['notiz'] ),
			esc_attr__( 'z. B. mehrfach teilgenommen', 'flz-ibf-anmeldung' )
		);
	}

	public function column_created( $item ): string {
		return esc_html( Flzibf_Logic::anzeige_datetime( (string) $item['created'] ) );
	}

	public function column_default( $item, $column_name ): string {
		if ( 0 === strpos( $column_name, 'feld_' ) ) {
			$key = substr( $column_name, 5 );
			return esc_html( Flzibf_Logic::feld_display_value( $item['felder'][ $key ] ?? '' ) );
		}
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '';
	}

	public function views(): void {
		$counts = Flzibf_Store::counts( $this->fortbildung_id );
		$base   = admin_url( 'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG . '&page=' . Flzibf_Admin::PAGE . '&fortbildung=' . $this->fortbildung_id );
		$current = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$views   = array();
		$views[''] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
			esc_url( $base ),
			'' === $current ? ' class="current"' : '',
			esc_html__( 'Alle', 'flz-ibf-anmeldung' ),
			array_sum( $counts )
		);
		foreach ( $counts as $status => $count ) {
			$views[ $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', $status, $base ) ),
				$current === $status ? ' class="current"' : '',
				esc_html( Flzibf_Logic::status_label( (string) $status ) ),
				$count
			);
		}
		echo wp_kses_post( '<ul class="subsubsub">' . implode( ' | ', $views ) . '</ul>' );
	}

	public function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$base = admin_url( 'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG . '&page=' . Flzibf_Admin::PAGE . '&fortbildung=' . $this->fortbildung_id );
		echo '<div class="alignleft actions">';
		// Notiz-Tag-Filter
		$notiz_current = isset( $_REQUEST['notiz'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['notiz'] ) ) : '';
		$tags          = Flzibf_Store::distinct_notizen();
		if ( array() !== $tags ) {
			echo '<label class="screen-reader-text" for="flz-ibf-filter-notiz">' . esc_html__( 'Nach Notiz-Tag filtern', 'flz-ibf-anmeldung' ) . '</label>';
			echo '<select name="notiz" id="flz-ibf-filter-notiz">';
			echo '<option value="">' . esc_html__( 'Alle Notizen', 'flz-ibf-anmeldung' ) . '</option>';
			foreach ( $tags as $tag ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $tag ), selected( $notiz_current, $tag, false ), esc_html( $tag ) );
			}
			echo '</select>';
		}
		foreach ( $this->fortbildung['felder'] as $feld ) {
			if ( Flzibf_Logic::FELD_TYP_SELECT !== $feld['type'] || array() === $feld['options'] ) {
				continue;
			}
			$current = isset( $_REQUEST[ 'feld_' . $feld['key'] ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ 'feld_' . $feld['key'] ] ) ) : '';
			printf( '<label class="screen-reader-text" for="flz-ibf-filter-%s">%s</label>', esc_attr( $feld['key'] ), esc_html( $feld['label'] ) );
			echo '<select name="feld_' . esc_attr( $feld['key'] ) . '" id="flz-ibf-filter-' . esc_attr( $feld['key'] ) . '">';
			echo '<option value="">' . esc_html( $feld['label'] ) . '</option>';
			foreach ( $feld['options'] as $option ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $option ), selected( $current, $option, false ), esc_html( $option ) );
			}
			echo '</select>';
		}
		echo '</div>';
	}
}
