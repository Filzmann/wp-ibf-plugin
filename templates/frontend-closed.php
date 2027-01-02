<?php
/**
 * Info nach Anmeldeschluss: Formular ist automatisch geschlossen.
 *
 * @var array $fortbildung
 *
 * @package flzibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="flzibf-geschlossen">
	<h3 class="flzibf-titel"><?php echo esc_html( $fortbildung['title'] ); ?></h3>
	<p class="flzibf-notice flzibf-notice-info" role="status">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: Anmeldeschluss-Datum. */
				__( 'Die Anmeldung für diese Fortbildung ist geschlossen (Anmeldeschluss: %s).', 'flz-ibf-anmeldung' ),
				Flzibf_Logic::anzeige_datum( (string) $fortbildung['anmeldeschluss'] )
			)
		);
		?>
	</p>
</div>
