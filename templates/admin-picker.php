<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Picker: Fortbildung wählen, um deren Anmeldungen zu sehen.
 *
 * @var array $fortbildungen
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap flz-ibf-wrap">
	<h1><?php esc_html_e( 'IBF-Anmeldungen', 'flz-ibf-anmeldung' ); ?></h1>
	<p><?php esc_html_e( 'Bitte eine Fortbildung wählen:', 'flz-ibf-anmeldung' ); ?></p>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Fortbildung', 'flz-ibf-anmeldung' ); ?></th>
				<th><?php esc_html_e( 'Anmeldeschluss', 'flz-ibf-anmeldung' ); ?></th>
				<th><?php esc_html_e( 'Kapazität', 'flz-ibf-anmeldung' ); ?></th>
				<th><?php esc_html_e( 'bestätigt', 'flz-ibf-anmeldung' ); ?></th>
				<th><?php esc_html_e( 'angemeldet', 'flz-ibf-anmeldung' ); ?></th>
				<th><?php esc_html_e( 'warteliste', 'flz-ibf-anmeldung' ); ?></th>
				<th><?php esc_html_e( 'abgemeldet', 'flz-ibf-anmeldung' ); ?></th>
				<th></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $fortbildungen as $fb ) : ?>
			<tr>
				<td><?php echo esc_html( $fb['title'] ); ?></td>
				<td><?php echo esc_html( Flzibf_Logic::anzeige_datum( (string) $fb['anmeldeschluss'] ) ); ?></td>
				<td><?php echo esc_html( $fb['kapazitaet'] > 0 ? (string) $fb['kapazitaet'] : __( 'unbegrenzt', 'flz-ibf-anmeldung' ) ); ?></td>
				<td><?php echo esc_html( (string) ( $fb['counts']['bestaetigt'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) ( $fb['counts']['angemeldet'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) ( $fb['counts']['warteliste'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) ( $fb['counts']['abgemeldet'] ?? 0 ) ); ?></td>
				<td>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => Flzibf_Admin::PAGE, 'fortbildung' => $fb['id'] ), admin_url( 'edit.php?post_type=' . Flzibf_Store::CPT_FORTBILDUNG ) ) ); ?>">
						<?php esc_html_e( 'Anmeldungen ansehen', 'flz-ibf-anmeldung' ); ?>
					</a>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
