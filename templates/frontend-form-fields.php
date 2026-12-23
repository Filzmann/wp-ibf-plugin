<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Anmeldeformular-Felder auf Basis der Shared-UI (flzlib_ui_components).
 * Wiederverwendbar in Einzelansicht und Kartenliste; Feld-IDs werden pro
 * Fortbildung eindeutig über die Post-ID geprefixt.
 *
 * @var array $fortbildung
 * @var string $action_url
 * @var string $nonce_action
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

$ui   = flzlib_ui();
$kses = flzlib_ui_components_kses_allowed_html();
$uid  = 'flz-ibf-' . (int) $fortbildung['id'];

echo wp_kses(
	$ui->form_start(
		array(
			'method'     => 'post',
			'action'     => $action_url,
			'class'      => 'flz-ibf-form',
			'nonce'      => $nonce_action,
			'nonce_name' => '_wpnonce',
			'hidden'     => array( 'fortbildung_id' => (string) $fortbildung['id'] ),
			'attrs'      => array( 'novalidate' => true ),
		)
	),
	$kses
);
?>
<p class="flz-ibf-honeypot" aria-hidden="true">
	<label><?php esc_html_e( 'Bitte dieses Feld leer lassen', 'flz-ibf-anmeldung' ); ?>
		<input type="text" name="homepage" value="" tabindex="-1" autocomplete="off" />
	</label>
</p>
<?php
echo wp_kses(
	$ui->input(
		'text',
		array(
			'name'     => 'name',
			'id'       => $uid . '-name',
			'label'    => __( 'Name', 'flz-ibf-anmeldung' ),
			'required' => true,
			'attrs'    => array( 'maxlength' => '200', 'autocomplete' => 'name' ),
		)
	),
	$kses
);
echo wp_kses(
	$ui->input(
		'email',
		array(
			'name'     => 'email',
			'id'       => $uid . '-email',
			'label'    => __( 'E-Mail', 'flz-ibf-anmeldung' ),
			'required' => true,
			'attrs'    => array( 'maxlength' => '254', 'autocomplete' => 'email' ),
		)
	),
	$kses
);

foreach ( $fortbildung['felder'] as $feld ) :
	$feld_args = array(
		'type'     => $feld['type'],
		'name'     => 'felder[' . $feld['key'] . ']',
		'id'       => $uid . '-feld-' . $feld['key'],
		'label'    => $feld['label'],
		'required' => (bool) $feld['pflicht'],
	);
	if ( 'select' === $feld['type'] ) {
		$options                = array_combine( $feld['options'], $feld['options'] );
		$feld_args['options']  = is_array( $options ) ? $options : array();
		$feld_args['placeholder'] = __( 'Bitte wählen …', 'flz-ibf-anmeldung' );
	} elseif ( 'checkbox' === $feld['type'] ) {
		$feld_args['value'] = '1';
	} else {
		$feld_args['attrs'] = array( 'maxlength' => '500' );
	}
	echo wp_kses( $ui->field( $feld_args ), $kses );
endforeach;

echo wp_kses(
	$ui->button(
		array(
			'type'     => 'submit',
			'label'    => __( 'Anmelden', 'flz-ibf-anmeldung' ),
			'variant'  => 'primary',
			'icon'     => 'check',
			'icon_alt' => __( 'Anmelden', 'flz-ibf-anmeldung' ),
			'class'    => 'flz-ibf-submit',
		)
	),
	$kses
);
?>
<p class="flz-ibf-hinweis"><?php esc_html_e( 'Hinweis: Die Zusage erfolgt erst nach dem Anmeldeschluss durch die Verwaltung.', 'flz-ibf-anmeldung' ); ?></p>
<?php
echo wp_kses( $ui->form_end(), $kses );
