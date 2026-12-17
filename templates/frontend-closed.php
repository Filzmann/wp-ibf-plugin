<?php
/**
 * Info nach Anmeldeschluss: Formular ist automatisch geschlossen.
 *
 * @var array $fortbildung
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="flz-ibf-geschlossen">
	<h3 class="flz-ibf-titel"><?php echo esc_html( $fortbildung['title'] ); ?></h3>
	<p class="flz-ibf-notice flz-ibf-notice-info" role="status">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: Anmeldeschluss-Datum. */
				__( 'Die Anmeldung für diese Fortbildung ist geschlossen (Anmeldeschluss: %s).', 'flz-ibf-anmeldung' ),
				Flz_Ibf_Logic::anzeige_datum( (string) $fortbildung['anmeldeschluss'] )
			)
		);
		?>
	</p>
</div>
