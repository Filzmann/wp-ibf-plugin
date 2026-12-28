<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Meta-Box: Fortbildungsfelder inkl. konfigurierbarer Anmeldefelder.
 *
 * @var array $fortbildung
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

$felder = $fortbildung['felder'] ?? array();
if ( array() === $felder ) {
	$felder = array( array( 'key' => '', 'label' => '', 'type' => 'text', 'options' => array(), 'pflicht' => false ) );
}
?>
<div class="flz-ibf-meta">
	<p>
		<label for="flz-ibf-datum"><?php esc_html_e( 'Datum', 'flz-ibf-anmeldung' ); ?></label>
		<input type="date" id="flz-ibf-datum" name="flzibf_meta[datum]" placeholder="tt.mm.jjjj" value="<?php echo esc_attr( $fortbildung['datum'] ?? '' ); ?>" />
		<label for="flz-ibf-uhrzeit"><?php esc_html_e( 'Uhrzeit', 'flz-ibf-anmeldung' ); ?></label>
		<input type="time" id="flz-ibf-uhrzeit" name="flzibf_meta[uhrzeit]" value="<?php echo esc_attr( $fortbildung['uhrzeit'] ?? '' ); ?>" />
	</p>
	<p>
		<label for="flz-ibf-ort"><?php esc_html_e( 'Ort', 'flz-ibf-anmeldung' ); ?></label>
		<input type="text" id="flz-ibf-ort" name="flzibf_meta[ort]" value="<?php echo esc_attr( $fortbildung['ort'] ?? '' ); ?>" class="widefat" />
	</p>
	<p>
		<label for="flz-ibf-zielgruppe"><?php esc_html_e( 'Zielgruppe', 'flz-ibf-anmeldung' ); ?></label>
		<input type="text" id="flz-ibf-zielgruppe" name="flzibf_meta[zielgruppe]" value="<?php echo esc_attr( $fortbildung['zielgruppe'] ?? '' ); ?>" class="widefat" />
	</p>
	<p>
		<label for="flz-ibf-kategorie"><?php esc_html_e( 'Kategorie', 'flz-ibf-anmeldung' ); ?></label>
		<input type="text" id="flz-ibf-kategorie" name="flzibf_meta[kategorie]" maxlength="128" value="<?php echo esc_attr( $fortbildung['kategorie'] ?? '' ); ?>" class="widefat" />
		<span class="description"><?php esc_html_e( 'Freier Text, z. B. „Pflege“ oder „Recht“ (max. 128 Zeichen, wird mit Nextcloud synchronisiert).', 'flz-ibf-anmeldung' ); ?></span>
	</p>
	<p>
		<label for="flz-ibf-farbe"><?php esc_html_e( 'Farbe', 'flz-ibf-anmeldung' ); ?></label>
		<input type="color" id="flz-ibf-farbe" name="flzibf_meta[farbe]" value="<?php echo esc_attr( ! empty( $fortbildung['farbe'] ) ? $fortbildung['farbe'] : '#cccccc' ); ?>" />
		<span class="description"><?php esc_html_e( 'Kennfarbe für die Fortbildung (wird mit Nextcloud synchronisiert).', 'flz-ibf-anmeldung' ); ?></span>
	</p>
	<p>
		<label for="flz-ibf-anmeldeschluss"><?php esc_html_e( 'Anmeldeschluss', 'flz-ibf-anmeldung' ); ?></label>
		<input type="date" id="flz-ibf-anmeldeschluss" name="flzibf_meta[anmeldeschluss]" placeholder="tt.mm.jjjj" value="<?php echo esc_attr( $fortbildung['anmeldeschluss'] ?? '' ); ?>" />
		<span class="description"><?php esc_html_e( 'Das Formular schließt automatisch nach diesem Tag. Leer = kein Anmeldeschluss.', 'flz-ibf-anmeldung' ); ?></span>
	</p>
	<p>
		<label for="flz-ibf-kapazitaet"><?php esc_html_e( 'Kapazität (Plätze)', 'flz-ibf-anmeldung' ); ?></label>
		<input type="number" id="flz-ibf-kapazitaet" name="flzibf_meta[kapazitaet]" min="0" step="1" value="<?php echo esc_attr( (string) ( $fortbildung['kapazitaet'] ?? 0 ) ); ?>" />
		<span class="description"><?php esc_html_e( '0 = unbegrenzt. Beim Anmelden wird kein Platzlimit durchgesetzt; die Kapazität begrenzt nur Bestätigungen im Auswahlmodus.', 'flz-ibf-anmeldung' ); ?></span>
	</p>
	<p>
		<label for="flz-ibf-sichtbar">
			<input type="checkbox" id="flz-ibf-sichtbar" name="flzibf_meta[sichtbar]" value="1" <?php checked( ! empty( $fortbildung['sichtbar'] ) ); ?> />
			<?php esc_html_e( 'Sichtbar (Anmeldeformular öffentlich anzeigen)', 'flz-ibf-anmeldung' ); ?>
		</label>
	</p>

	<fieldset class="flz-ibf-felder">
		<legend><?php esc_html_e( 'Anmeldefelder (frei konfigurierbar)', 'flz-ibf-anmeldung' ); ?></legend>
		<table class="widefat flz-ibf-felder-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Bezeichnung', 'flz-ibf-anmeldung' ); ?></th>
					<th><?php esc_html_e( 'Typ', 'flz-ibf-anmeldung' ); ?></th>
					<th><?php esc_html_e( 'Optionen (je Zeile, nur Auswahl)', 'flz-ibf-anmeldung' ); ?></th>
					<th><?php esc_html_e( 'Pflicht', 'flz-ibf-anmeldung' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody id="flz-ibf-felder-rows">
				<?php foreach ( $felder as $i => $feld ) : ?>
					<tr class="flz-ibf-feld-row">
						<td>
							<label class="screen-reader-text" for="flz-ibf-label-<?php echo esc_attr( (string) $i ); ?>"><?php esc_html_e( 'Bezeichnung', 'flz-ibf-anmeldung' ); ?></label>
							<input type="text" id="flz-ibf-label-<?php echo esc_attr( (string) $i ); ?>" name="flzibf_meta[felder][<?php echo esc_attr( (string) $i ); ?>][label]" value="<?php echo esc_attr( $feld['label'] ); ?>" />
							<input type="hidden" name="flzibf_meta[felder][<?php echo esc_attr( (string) $i ); ?>][key]" value="<?php echo esc_attr( $feld['key'] ); ?>" />
						</td>
						<td>
							<label class="screen-reader-text" for="flz-ibf-type-<?php echo esc_attr( (string) $i ); ?>"><?php esc_html_e( 'Typ', 'flz-ibf-anmeldung' ); ?></label>
							<select id="flz-ibf-type-<?php echo esc_attr( (string) $i ); ?>" name="flzibf_meta[felder][<?php echo esc_attr( (string) $i ); ?>][type]" class="flz-ibf-feld-type">
								<?php foreach ( array( 'text' => __( 'Text', 'flz-ibf-anmeldung' ), 'select' => __( 'Auswahl', 'flz-ibf-anmeldung' ), 'checkbox' => __( 'Checkbox', 'flz-ibf-anmeldung' ) ) as $type => $type_label ) : ?>
									<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $feld['type'], $type ); ?>><?php echo esc_html( $type_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
						<td>
							<label class="screen-reader-text" for="flz-ibf-options-<?php echo esc_attr( (string) $i ); ?>"><?php esc_html_e( 'Optionen', 'flz-ibf-anmeldung' ); ?></label>
							<textarea id="flz-ibf-options-<?php echo esc_attr( (string) $i ); ?>" name="flzibf_meta[felder][<?php echo esc_attr( (string) $i ); ?>][options]" rows="2" class="flz-ibf-feld-options" <?php echo 'select' === $feld['type'] ? '' : 'style="display:none"'; ?>><?php echo esc_textarea( implode( "\n", $feld['options'] ) ); ?></textarea>
						</td>
						<td>
							<label class="screen-reader-text" for="flz-ibf-pflicht-<?php echo esc_attr( (string) $i ); ?>"><?php esc_html_e( 'Pflichtfeld', 'flz-ibf-anmeldung' ); ?></label>
							<input type="checkbox" id="flz-ibf-pflicht-<?php echo esc_attr( (string) $i ); ?>" name="flzibf_meta[felder][<?php echo esc_attr( (string) $i ); ?>][pflicht]" value="1" <?php checked( ! empty( $feld['pflicht'] ) ); ?> />
						</td>
						<td>
							<button type="button" class="button flz-ibf-feld-remove"><?php esc_html_e( 'Entfernen', 'flz-ibf-anmeldung' ); ?></button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="button" class="button" id="flz-ibf-feld-add"><?php esc_html_e( 'Anmeldefeld hinzufügen', 'flz-ibf-anmeldung' ); ?></button></p>
	</fieldset>
</div>
