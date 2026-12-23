<?php
/**
 * Anmeldeformular (offen bis Anmeldeschluss) für die Einzelansicht.
 *
 * @var array $fortbildung
 * @var string $action_url
 * @var string $nonce_action
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="flz-ibf-formular" data-fortbildung="<?php echo esc_attr( (string) $fortbildung['id'] ); ?>">
	<h3 class="flz-ibf-titel"><?php echo esc_html( $fortbildung['title'] ); ?></h3>
	<p class="flz-ibf-details">
		<?php if ( '' !== $fortbildung['datum'] ) : ?>
			<span class="flz-ibf-datum"><?php echo esc_html( Flzibf_Logic::anzeige_datum( (string) $fortbildung['datum'] ) ); ?><?php echo '' !== $fortbildung['uhrzeit'] ? ' ' . esc_html( $fortbildung['uhrzeit'] ) . ' ' . esc_html__( 'Uhr', 'flz-ibf-anmeldung' ) : ''; ?></span>
		<?php endif; ?>
		<?php if ( '' !== $fortbildung['ort'] ) : ?>
			<span class="flz-ibf-ort"><?php echo esc_html( $fortbildung['ort'] ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $fortbildung['zielgruppe'] ) : ?>
			<span class="flz-ibf-zielgruppe"><?php echo esc_html( $fortbildung['zielgruppe'] ); ?></span>
		<?php endif; ?>
	</p>
	<?php if ( '' !== $fortbildung['anmeldeschluss'] ) : ?>
		<p class="flz-ibffrist"><strong><?php esc_html_e( 'Anmeldeschluss:', 'flz-ibf-anmeldung' ); ?></strong>
			<?php echo esc_html( Flzibf_Logic::anzeige_datum( (string) $fortbildung['anmeldeschluss'] ) ); ?></p>
	<?php endif; ?>

	<?php
	// Formularfelder liegen im wiederverwendbaren Template, damit die
	// Kartenliste dieselben Felder mit eindeutigen IDs rendern kann.
	// Das Felder-Template escaped seinerseits per wp_kses; hier zusätzlich
	// absichern, damit die Ausgabe als escaped gilt.
	echo wp_kses(
		Flzibf_Frontend::render_template(
			'frontend-form-fields.php',
			array(
				'fortbildung'  => $fortbildung,
				'action_url'   => $action_url,
				'nonce_action' => $nonce_action,
			)
		),
		flzlib_ui_components_kses_allowed_html()
	);
	?>
</div>
