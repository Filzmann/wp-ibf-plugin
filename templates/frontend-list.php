<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Öffentliche Übersicht aller sichtbaren Fortbildungen (Kartenliste auf
 * Basis der Shared-UI-Komponenten).
 *
 * @var array[] $karten Vorbereitete Karten aus Flzibf_Frontend::render_list().
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="flz-ibf-liste">
	<h2 class="flz-ibf-listen-titel"><?php esc_html_e( 'Fortbildungen', 'flz-ibf-anmeldung' ); ?></h2>
	<?php if ( empty( $karten ) ) : ?>
		<p class="flz-ibf-leer"><?php esc_html_e( 'Derzeit sind keine Fortbildungen zur Anmeldung veröffentlicht.', 'flz-ibf-anmeldung' ); ?></p>
	<?php else : ?>
		<div class="flz-ibf-grid">
			<?php foreach ( $karten as $karte ) : ?>
				<?php include __DIR__ . '/frontend-card.php'; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
