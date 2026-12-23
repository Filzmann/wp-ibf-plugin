<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Einstellungsseite: Absender, Erinnerungstage und Mail-Templates.
 *
 * @var string $sender_name
 * @var string $sender_email
 * @var int    $erinnerung_tage
 * @var int    $aufbewahrung_monate
 * @var array  $templates  key => array(label, subject, body, default)
 * @var string $form_action
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'IBF-Einstellungen', 'flz-ibf-anmeldung' ); ?></h1>
	<form method="post" action="<?php echo esc_url( $form_action ); ?>">
		<input type="hidden" name="flzibf_settings_save" value="1" />
		<?php wp_nonce_field( Flzibf_Settings::NONCE_SAVE, '_wpnonce_save' ); ?>
		<h2><?php esc_html_e( 'Absender', 'flz-ibf-anmeldung' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="flzibf_absender_name"><?php esc_html_e( 'Absender-Name für E-Mails', 'flz-ibf-anmeldung' ); ?></label></th>
				<td><input type="text" id="flzibf_absender_name" name="<?php echo esc_attr( Flzibf_Mailer::OPTION_SENDER_NAME ); ?>" value="<?php echo esc_attr( $sender_name ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="flzibf_absender_email"><?php esc_html_e( 'Absender-E-Mail für E-Mails', 'flz-ibf-anmeldung' ); ?></label></th>
				<td><input type="email" id="flzibf_absender_email" name="<?php echo esc_attr( Flzibf_Mailer::OPTION_SENDER_EMAIL ); ?>" value="<?php echo esc_attr( $sender_email ); ?>" class="regular-text" /></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Erinnerungs-Mail', 'flz-ibf-anmeldung' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="flzibf_erinnerung_tage"><?php esc_html_e( 'Erinnerung n Tage vor der Veranstaltung senden', 'flz-ibf-anmeldung' ); ?></label></th>
				<td>
					<input type="number" id="flzibf_erinnerung_tage" name="<?php echo esc_attr( Flzibf_Mailer::OPTION_ERINNERUNG_TAGE ); ?>" value="<?php echo esc_attr( (string) $erinnerung_tage ); ?>" min="0" max="30" step="1" />
					<p class="description"><?php esc_html_e( '0 = deaktiviert. Die Mail geht einmalig an alle bestätigten Teilnehmer und enthält einen Link zum Selbst-Abmelden (damit die Warteliste nachrücken kann). Versand über WP-Cron (täglich).', 'flz-ibf-anmeldung' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="flzibf_aufbewahrung_monate"><?php esc_html_e( 'Aufbewahrungsfrist in Monaten', 'flz-ibf-anmeldung' ); ?></label></th>
				<td>
					<input type="number" id="flzibf_aufbewahrung_monate" name="<?php echo esc_attr( Flzibf_Service::OPTION_AUFBEWAHRUNG_MONATE ); ?>" value="<?php echo esc_attr( (string) $aufbewahrung_monate ); ?>" min="0" max="120" step="1" />
					<p class="description"><?php esc_html_e( '0 = deaktiviert. Anmeldungen werden automatisch und irreversibel gelöscht, sobald das Datum der Fortbildung länger als die Frist zurückliegt (DSGVO-Löschung, kein Archiv). Fortbildungen bleiben erhalten. Lauf über WP-Cron (täglich); das Protokoll (Zeit + Anzahl) ist auf der Anmeldeseite sichtbar.', 'flz-ibf-anmeldung' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'E-Mail-Templates', 'flz-ibf-anmeldung' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Leer lassen = Standardtext. Verfügbare Platzhalter:', 'flz-ibf-anmeldung' ); ?>
			<code>{blogname} {name} {email} {fortbildung} {datum} {uhrzeit} {ort} {zielgruppe} {anmeldeschluss} {kapazitaet} {abmelde_link}</code>
		</p>
		<?php foreach ( $templates as $key => $tpl ) : ?>
			<h3><?php echo esc_html( $tpl['label'] ); ?></h3>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( Flzibf_Mailer::option_subject( $key ) ); ?>"><?php esc_html_e( 'Betreff', 'flz-ibf-anmeldung' ); ?></label></th>
					<td><input type="text" id="<?php echo esc_attr( Flzibf_Mailer::option_subject( $key ) ); ?>" name="<?php echo esc_attr( Flzibf_Mailer::option_subject( $key ) ); ?>" value="<?php echo esc_attr( $tpl['subject'] ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( Flzibf_Mailer::option_body( $key ) ); ?>"><?php esc_html_e( 'Text', 'flz-ibf-anmeldung' ); ?></label></th>
					<td>
						<textarea id="<?php echo esc_attr( Flzibf_Mailer::option_body( $key ) ); ?>" name="<?php echo esc_attr( Flzibf_Mailer::option_body( $key ) ); ?>" rows="8" class="large-text code" placeholder="<?php echo esc_attr( $tpl['default'] ); ?>"><?php echo esc_textarea( $tpl['body'] ); ?></textarea>
					</td>
				</tr>
			</table>
		<?php endforeach; ?>
		<?php submit_button( __( 'Einstellungen speichern', 'flz-ibf-anmeldung' ) ); ?>
	</form>
</div>
