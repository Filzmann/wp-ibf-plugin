<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.
/**
 * Öffentliche Übersicht aller sichtbaren Fortbildungen (Kartenliste auf
 * Basis der Shared-UI-Komponenten).
 *
 * @var array[] $karten Vorbereitete Karten aus Flzibf_Frontend::render_list().
 *
 * @package flzibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="flzibf-liste">
	<h2 class="flzibf-listen-titel"><?php esc_html_e( 'Fortbildungen', 'flz-ibf-anmeldung' ); ?></h2>
	<?php if ( empty( $karten ) ) : ?>
		<p class="flzibf-leer"><?php esc_html_e( 'Derzeit sind keine Fortbildungen zur Anmeldung veröffentlicht.', 'flz-ibf-anmeldung' ); ?></p>
	<?php else : ?>
		<div class="flzibf-grid">
			<?php foreach ( $karten as $karte ) : ?>
				<?php include __DIR__ . '/frontend-card.php'; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
