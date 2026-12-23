<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Einzelne Fortbildungs-Karte der öffentlichen Liste (Shared-UI-Card) mit
 * Floating-Action-Panel für das Anmeldeformular (offen bis Anmeldeschluss).
 *
 * @var array $karte Vorbereitete Kartendaten aus Flzibf_Frontend::render_list().
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

$kses = flzlib_ui_components_kses_allowed_html();
?>
<div class="flz-ibf-card" data-fortbildung="<?php echo esc_attr( (string) $karte['fortbildung']['id'] ); ?>">
	<?php echo wp_kses( flzlib_ui()->card( $karte['card_args'] ), $kses ); ?>
	<?php if ( '' !== $karte['panel_html'] ) : ?>
		<?php echo wp_kses( $karte['panel_html'], $kses ); ?>
	<?php endif; ?>
</div>
