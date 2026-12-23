<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Druckansicht: Teilnehmerliste einer Fortbildung (nur bestätigte)
 * mit Unterschriftsfeld je Zeile und Signaturblock am Ende.
 *
 * @var array $fortbildung
 * @var array $teilnehmer  bestätigte Anmeldungen (name, email, felder, ...)
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

$datum_anzeige = Flzibf_Logic::anzeige_datum( (string) $fortbildung['datum'] ) . ( '' !== $fortbildung['uhrzeit'] ? ', ' . $fortbildung['uhrzeit'] . ' Uhr' : '' );
?>
<!DOCTYPE html>
<html lang="de">
<head>
	<meta charset="utf-8" />
	<title><?php echo esc_html( sprintf( /* translators: %s: Titel der Fortbildung. */ __( 'Teilnehmerliste: %s', 'flz-ibf-anmeldung' ), $fortbildung['title'] ) ); ?></title>
	<style>
		body { font-family: sans-serif; color: #000; margin: 2rem; font-size: 12pt; }
		h1 { font-size: 16pt; margin: 0 0 .25rem; }
		.meta { margin: 0 0 1.5rem; }
		table { border-collapse: collapse; width: 100%; }
		th, td { border: 1px solid #000; padding: .4rem .6rem; text-align: left; vertical-align: bottom; }
		th { background: #eee; }
		.sig { height: 2.2rem; }
		.signatur-block { margin-top: 2.5rem; display: flex; gap: 4rem; }
		.signatur-block .feld { border-top: 1px solid #000; padding-top: .25rem; width: 16rem; }
		.toolbar { margin-bottom: 1rem; }
		@media print { .toolbar { display: none; } }
	</style>
</head>
<body>
	<div class="toolbar">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Drucken', 'flz-ibf-anmeldung' ); ?></button>
	</div>
	<h1><?php echo esc_html( $fortbildung['title'] ); ?></h1>
	<p class="meta">
		<strong><?php esc_html_e( 'Datum:', 'flz-ibf-anmeldung' ); ?></strong> <?php echo esc_html( $datum_anzeige ); ?>
		&middot; <strong><?php esc_html_e( 'Ort:', 'flz-ibf-anmeldung' ); ?></strong> <?php echo esc_html( $fortbildung['ort'] ); ?>
		&middot; <strong><?php esc_html_e( 'Teilnehmer:', 'flz-ibf-anmeldung' ); ?></strong> <?php echo esc_html( (string) count( $teilnehmer ) ); ?>
	</p>
	<table>
		<thead>
			<tr>
				<th scope="col">#</th>
				<th scope="col"><?php esc_html_e( 'Name', 'flz-ibf-anmeldung' ); ?></th>
				<?php foreach ( $fortbildung['felder'] as $feld ) : ?>
					<th scope="col"><?php echo esc_html( $feld['label'] ); ?></th>
				<?php endforeach; ?>
				<th scope="col"><?php esc_html_e( 'Unterschrift', 'flz-ibf-anmeldung' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $teilnehmer as $i => $an ) : ?>
				<tr>
					<td><?php echo esc_html( (string) ( $i + 1 ) ); ?></td>
					<td><?php echo esc_html( $an['name'] ); ?></td>
					<?php foreach ( $fortbildung['felder'] as $feld ) : ?>
						<td><?php echo esc_html( Flzibf_Logic::feld_display_value( $an['felder'][ $feld['key'] ] ?? '' ) ); ?></td>
					<?php endforeach; ?>
					<td class="sig" aria-label="<?php esc_attr_e( 'Unterschrift', 'flz-ibf-anmeldung' ); ?>"></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( array() === $teilnehmer ) : ?>
				<tr><td colspan="<?php echo esc_attr( (string) ( 3 + count( $fortbildung['felder'] ) ) ); ?>"><?php esc_html_e( 'Noch keine bestätigten Teilnehmer.', 'flz-ibf-anmeldung' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>
	<div class="signatur-block">
		<div class="feld"><?php esc_html_e( 'Datum', 'flz-ibf-anmeldung' ); ?></div>
		<div class="feld"><?php esc_html_e( 'Unterschrift Veranstaltungsleitung', 'flz-ibf-anmeldung' ); ?></div>
	</div>
</body>
</html>
