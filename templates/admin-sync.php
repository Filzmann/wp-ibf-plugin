<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per include() im Methoden-Scope des Aufrufs, nie im globalen Scope.
/**
 * Sync-Adminseite: Nextcloud-Verbindung, Health-Status, Erstsync und Versandstatus.
 * Wird aus Flzibf_Sync_Admin::render_admin_page() inkludiert; self:: bezieht sich auf Flzibf_Sync_Admin.
 *
 * @var int    $gekoppelt
 * @var string $nc_url
 * @var array  $health
 * @var array  $last
 * @var array  $initial
 * @var array  $test
 * @var int    $retention
 * @var string $health_at
 */

defined( 'ABSPATH' ) || exit;
?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'WP↔NC Sync (flzibf-wp-sync-v1)', 'flz-ibf-anmeldung' ); ?></h1>
			<p><?php echo esc_html__( 'Bidirektionaler Sync mit der Nextcloud-App flzibf. Vertrag (kanonisch): br-nextcloud-apps/flzibf/docs/flzibf-wp-sync-v1.md (v1.5)', 'flz-ibf-anmeldung' ); ?></p>

			<h2><?php echo esc_html__( 'Nextcloud-Verbindung', 'flz-ibf-anmeldung' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( Flzibf_Sync_Core::NONCE_SYNC, '_wpnonce_sync' ); ?>
				<input type="hidden" name="flzibf_sync_save" value="1">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Kopplung aktiv', 'flz-ibf-anmeldung' ); ?></th>
						<td><label><input type="checkbox" name="flzibf_sync_gekoppelt" value="1" <?php checked( $gekoppelt, 1 ); ?>> <?php echo esc_html__( 'Personenbezogene Anmeldedaten nach ACK zu Nextcloud migrieren und Formular bei NC-Ausfall schließen', 'flz-ibf-anmeldung' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="flzibf_sync_nc_url"><?php echo esc_html__( 'Nextcloud-Basis-URL', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="url" id="flzibf_sync_nc_url" name="flzibf_sync_nc_url" value="<?php echo esc_attr( $nc_url ); ?>" class="regular-text" placeholder="https://nextcloud-dev.ddev.site"> <span class="description"><?php echo esc_html__( 'muss mit https:// beginnen', 'flz-ibf-anmeldung' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="flzibf_sync_secret"><?php echo esc_html__( 'Shared Secret', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="password" id="flzibf_sync_secret" name="flzibf_sync_secret" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr__( 'leer = unverändert; empfohlen: Konstante FLZIBF_SYNC_SECRET in wp-config.php', 'flz-ibf-anmeldung' ); ?>"> <span class="description"><?php echo esc_html__( 'leer lassen = unverändert; wird nie im Klartext angezeigt', 'flz-ibf-anmeldung' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="flzibf_sync_retention_tage"><?php echo esc_html__( 'Pufferfrist PB-Daten in WP (Tage)', 'flz-ibf-anmeldung' ); ?></label></th>
						<td><input type="number" min="1" max="90" id="flzibf_sync_retention_tage" name="<?php echo esc_attr( Flzibf_Sync_Core::OPTION_RETENTION_TAGE ); ?>" value="<?php echo esc_attr( (string) $retention ); ?>"> <?php echo esc_html__( 'Bei NC-Ausfall; danach Löschung mit Log. Maximal 90 Tage.', 'flz-ibf-anmeldung' ); ?></td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php echo esc_html__( 'Sync-Einstellungen speichern', 'flz-ibf-anmeldung' ); ?></button>
				</p>
			</form>
			<p>
				<strong><?php echo esc_html__( 'Health-Status:', 'flz-ibf-anmeldung' ); ?></strong>
				<?php if ( ! empty( $health['ok'] ) ) : ?>
					<span class="flzibf-health-ok"><?php echo esc_html__( 'bestanden', 'flz-ibf-anmeldung' ); ?></span>
				<?php else : ?>
					<span class="flzibf-health-fail"><?php echo esc_html__( 'nicht bestanden', 'flz-ibf-anmeldung' ); ?></span>
				<?php endif; ?>
				(<?php echo esc_html__( 'letzter Check:', 'flz-ibf-anmeldung' ); ?> <?php echo esc_html( $health_at ); ?>)
			</p>
			<form method="post" action="">
				<?php wp_nonce_field( Flzibf_Sync_Core::NONCE_TEST, '_wpnonce_test' ); ?>
				<input type="hidden" name="flzibf_sync_test" value="1">
				<p class="submit"><button type="submit" class="button"><?php echo esc_html__( 'Verbindung testen', 'flz-ibf-anmeldung' ); ?></button>
				<?php if ( ! empty( $test['at'] ) ) : ?>
					<span class="description"><?php echo esc_html__( 'letztes Testergebnis:', 'flz-ibf-anmeldung' ); ?> <?php echo ! empty( $test['ok'] ) ? esc_html__( 'bestanden', 'flz-ibf-anmeldung' ) : esc_html__( 'fehlgeschlagen', 'flz-ibf-anmeldung' ); ?> (<?php echo esc_html( Flzibf_Logic::anzeige_datetime( (string) $test['at'] ) ); ?>)</span>
				<?php endif; ?></p>
			</form>

			<h2><?php echo esc_html__( 'Initialer Vollabgleich (Erstsync)', 'flz-ibf-anmeldung' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( Flzibf_Sync_Core::NONCE_INITIAL, '_wpnonce_initial' ); ?>
				<input type="hidden" name="flzibf_sync_initial" value="1">
				<p class="submit"><button type="submit" class="button"><?php echo esc_html__( 'Initialen Vollabgleich an Nextcloud senden (sync.initial)', 'flz-ibf-anmeldung' ); ?></button></p>
			</form>
			<?php if ( ! empty( $initial['at'] ) ) : ?>
				<p>
					<strong><?php echo esc_html__( 'Letzter Erstsync:', 'flz-ibf-anmeldung' ); ?></strong>
					<?php echo esc_html( Flzibf_Logic::anzeige_datetime( (string) $initial['at'] ) ); ?> —
					<?php if ( ! empty( $initial['ok'] ) ) : ?>
						<?php echo esc_html__( 'erfolgreich', 'flz-ibf-anmeldung' ); ?>:
						<?php
						// translators: %1$d: Anzahl Fortbildungen, %2$d: Anzahl Anmeldungen, %3$d: HTTP-Statuscode des Erstsyncs.
						echo esc_html( sprintf( __( '%1$d Fortbildungen, %2$d Anmeldungen (HTTP %3$d)', 'flz-ibf-anmeldung' ), (int) $initial['fortbildungen'], (int) $initial['anmeldungen'], (int) $initial['http'] ) ); ?>
					<?php else : ?>
						<?php echo esc_html__( 'fehlgeschlagen', 'flz-ibf-anmeldung' ); ?>:
						<?php echo esc_html( (string) ( $initial['code'] ?? '' ) ); ?> (HTTP <?php echo esc_html( (string) ( $initial['http'] ?? 0 ) ); ?>)
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<h2><?php echo esc_html__( 'Status', 'flz-ibf-anmeldung' ); ?></h2>
			<ul>
				<li><?php echo esc_html__( 'Healthcheck:', 'flz-ibf-anmeldung' ); ?> <?php echo ! empty( $health['ok'] ) ? esc_html__( 'bestanden', 'flz-ibf-anmeldung' ) : esc_html__( 'nicht bestanden', 'flz-ibf-anmeldung' ); ?> (<?php echo esc_html( $health_at ); ?>)</li>
				<li><?php echo esc_html__( 'Letzter Versand:', 'flz-ibf-anmeldung' ); ?> <?php echo esc_html( (string) ( $last['code'] ?? '—' ) ); ?> (HTTP <?php echo esc_html( (string) ( $last['http'] ?? 0 ) ); ?>)</li>
				<li><?php echo esc_html__( 'Formular:', 'flz-ibf-anmeldung' ); ?> <?php echo Flzibf_Sync_Core::formular_offen() ? esc_html__( 'offen', 'flz-ibf-anmeldung' ) : esc_html__( 'geschlossen (NC nicht erreichbar)', 'flz-ibf-anmeldung' ); ?></li>
			</ul>
		</div>
