<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Anmeldetabelle je Fortbildung inkl. Kapazitätsanzeige, Auswahlmodus und CSV.
 *
 * @var Flzibf_List_Table $table
 * @var array $fortbildung
 * @var array $counts
 * @var array $nachruecker
 * @var array $notiz_tags
 * @var bool  $auswahlmodus
 * @var string $csv_url
 * @var string $liste_url
 * @var string $fixieren_url
 * @var array  $loeschlauf  Protokoll letzter Löschlauf (ts, deleted, errors)
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

$status_labels = Flzibf_Logic::status_labels();
?>
<div class="wrap flz-ibf-wrap">
	<h1><?php echo esc_html( sprintf( /* translators: %s: Titel der Fortbildung. */ __( 'Anmeldungen: %s', 'flz-ibf-anmeldung' ), $fortbildung['title'] ) ); ?></h1>

	<p class="flz-ibf-kapazitaet">
		<strong><?php esc_html_e( 'Kapazität:', 'flz-ibf-anmeldung' ); ?></strong>
		<?php echo esc_html( $fortbildung['kapazitaet'] > 0 ? (string) $fortbildung['kapazitaet'] : __( 'unbegrenzt', 'flz-ibf-anmeldung' ) ); ?>
		|
		<?php foreach ( $status_labels as $slug => $label ) : ?>
			<?php echo esc_html( $label ); ?>: <strong><?php echo esc_html( (string) ( $counts[ $slug ] ?? 0 ) ); ?></strong> |
		<?php endforeach; ?>
	</p>

	<?php if ( $auswahlmodus ) : ?>
		<div class="notice notice-info inline">
			<p><strong><?php esc_html_e( 'Auswahlmodus:', 'flz-ibf-anmeldung' ); ?></strong>
				<?php esc_html_e( 'Der Anmeldeschluss ist vorbei. Bestätigungen sind bis zur Kapazität möglich; weitere werden abgelehnt. Übrige Anmeldungen können auf die Warteliste gesetzt werden.', 'flz-ibf-anmeldung' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( array() !== $nachruecker ) : ?>
		<div class="notice notice-warning inline">
			<p><strong><?php esc_html_e( 'Nachrücker-Vorschläge (noch nicht bestätigt):', 'flz-ibf-anmeldung' ); ?></strong></p>
			<ul>
				<?php foreach ( $nachruecker as $an ) : ?>
					<li><?php echo esc_html( $an['name'] ); ?> &lt;<?php echo esc_html( $an['email'] ); ?>&gt;</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ( '' !== (string) $fortbildung['fixiert'] ) : ?>
		<div class="notice notice-success inline">
			<p><?php echo esc_html( sprintf( /* translators: %s: Fixierungsdatum. */ __( 'Teilnehmerliste fixiert am %s.', 'flz-ibf-anmeldung' ), Flzibf_Logic::anzeige_datetime( (string) $fortbildung['fixiert'] ) ) ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $loeschlauf['ts'] ) ) : ?>
		<p class="flz-ibf-loeschlauf">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: Zeitstempel, 2: Anzahl gelöschter Anmeldungen, 3: Anzahl Fehler. */
					__( 'Letzter Löschlauf (Aufbewahrungsfrist): %1$s — gelöschte Anmeldungen: %2$d, Fehler: %3$d.', 'flz-ibf-anmeldung' ),
					Flzibf_Logic::anzeige_datetime( (string) $loeschlauf['ts'] ),
					(int) ( $loeschlauf['deleted'] ?? 0 ),
					(int) ( $loeschlauf['errors'] ?? 0 )
				)
			);
			?>
		</p>
	<?php endif; ?>

	<p>
		<a class="button" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'CSV-Export', 'flz-ibf-anmeldung' ); ?></a>
		<a class="button" href="<?php echo esc_url( $liste_url ); ?>" target="_blank"><?php esc_html_e( 'Teilnehmerliste (Druck)', 'flz-ibf-anmeldung' ); ?></a>
		<a class="button button-primary" href="<?php echo esc_url( $fixieren_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Teilnehmerliste jetzt fixieren und alle bestätigten Teilnehmer per E-Mail informieren?', 'flz-ibf-anmeldung' ) ); ?>');"><?php esc_html_e( 'Teilnehmerliste fixieren & mails senden', 'flz-ibf-anmeldung' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG ) ); ?>"><?php esc_html_e( 'Zurück zur Übersicht', 'flz-ibf-anmeldung' ); ?></a>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
		<input type="hidden" name="post_type" value="<?php echo esc_attr( Flzibf_Store::CPT_FORTBILDUNG ); ?>" />
		<input type="hidden" name="page" value="<?php echo esc_attr( Flzibf_Admin::PAGE ); ?>" />
		<input type="hidden" name="fortbildung" value="<?php echo esc_attr( (string) $fortbildung['id'] ); ?>" />
		<?php
		wp_nonce_field( Flzibf_Admin::NONCE_ADMIN );
		$table->views();
		$table->search_box( __( 'Anmeldungen durchsuchen', 'flz-ibf-anmeldung' ), 'anmeldung' );
		$table->display();
		?>
	</form>
	<form id="flz-ibf-row-form" method="post" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
		<input type="hidden" name="post_type" value="<?php echo esc_attr( Flzibf_Store::CPT_FORTBILDUNG ); ?>" />
		<input type="hidden" name="page" value="<?php echo esc_attr( Flzibf_Admin::PAGE ); ?>" />
		<input type="hidden" name="fortbildung" value="<?php echo esc_attr( (string) $fortbildung['id'] ); ?>" />
		<input type="hidden" name="flzibf_row_save" value="1" />
		<?php wp_nonce_field( Flzibf_Admin::NONCE_ADMIN ); ?>
	</form>
	<datalist id="flz-ibf-notiz-datalist">
		<?php foreach ( $notiz_tags as $tag ) : ?>
			<option value="<?php echo esc_attr( $tag ); ?>"></option>
		<?php endforeach; ?>
	</datalist>
</div>
