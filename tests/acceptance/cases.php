<?php
/**
 * Acceptance-Prüffälle für flzibf_anmeldung.
 *
 * Alleinige Quelle der Wahrheit für:
 *  - die automatisierte DDEV-Prüfung (scripts/check-acceptance, Workspace tagore-plugins)
 *  - die generierte Doku docs/acceptance-cases.md (scripts/acceptance/generate-docs.php)
 *
 * Die 'pruefung'-Closures laufen innerhalb von WordPress (lokale DDEV-Instanz)
 * und werfen bei Fehlschlag eine Exception. Sie verwenden ausschließlich
 * synthetische Daten und registrieren ihren Aufräumbedarf über acc_cleanup().
 */

defined('ABSPATH') || exit;

/**
 * Legt eine synthetische sichtbare Fortbildung an und registriert den Rückbau.
 */
function flzibf_acc_make_fortbildung(): int
{
	$post_id = wp_insert_post(array(
		'post_type' => Flzibf_Store::CPT_FORTBILDUNG,
		'post_status' => 'publish',
		'post_title' => 'Synth-Fortbildung-' . substr(wp_generate_password(8, false, false), 0, 8),
	));
	acc_assert($post_id > 0, 'Fortbildung konnte nicht angelegt werden.');
	update_post_meta($post_id, Flzibf_Store::FMETA_SICHTBAR, 1);
	acc_cleanup(static function () use ($post_id): void {
		foreach (get_posts(array('post_type' => Flzibf_Store::CPT_ANMELDUNG, 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => Flzibf_Store::META_FORTBILDUNG_ID, 'meta_value' => $post_id)) as $anmeldung) {
			wp_delete_post($anmeldung->ID, true);
		}
		wp_delete_post($post_id, true);
	});
	return $post_id;
}

/**
 * Setzt das Anmelde-Throttle zurück, damit Fälle unabhängig voneinander laufen.
 */
function flzibf_acc_reset_throttle(): void
{
	global $wpdb;
	$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_flzibf_thr_%' OR option_name LIKE '_transient_timeout_flzibf_thr_%'");
}

return array(

	// ---------------------------------------------------------------- Lebenszyklus

	array(
		'id' => 'IBF-01',
		'bereich' => 'Lebenszyklus',
		'titel' => 'Aktivierung ist idempotent; Post-Typen sind registriert',
		'schritte' => 'Plugin aktivieren, erneut aktivieren, Post-Typen prüfen.',
		'erwartung' => 'Beide Aktivierungen laufen fehlerfrei; die CPTs flzibf_fortbildung und flzibf_anmeldung sind registriert.',
		'pruefung' => static function (): void {
			activate_plugin('flzibf_anmeldung/flz_ibf_anmeldung.php');
			activate_plugin('flzibf_anmeldung/flz_ibf_anmeldung.php');
			acc_assert(post_type_exists(Flzibf_Store::CPT_FORTBILDUNG), 'CPT Fortbildung fehlt.');
			acc_assert(post_type_exists(Flzibf_Store::CPT_ANMELDUNG), 'CPT Anmeldung fehlt.');
		},
	),
	array(
		'id' => 'IBF-02',
		'bereich' => 'Lebenszyklus',
		'titel' => 'Deaktivierung/Reaktivierung erhält Daten; Uninstall ist geschützter Sonderpfad',
		'schritte' => 'Fortbildung anlegen, deaktivieren/reaktivieren, Bestand und uninstall.php prüfen.',
		'erwartung' => 'Fortbildung bleibt erhalten; uninstall.php trägt den WP_UNINSTALL_PLUGIN-Guard.',
		'pruefung' => static function (): void {
			$post_id = flzibf_acc_make_fortbildung();
			deactivate_plugins('flzibf_anmeldung/flz_ibf_anmeldung.php');
			activate_plugin('flzibf_anmeldung/flz_ibf_anmeldung.php');
			acc_assert(get_post($post_id) instanceof WP_Post, 'Fortbildung ging verloren.');
			$uninstall = dirname(__DIR__, 2) . '/uninstall.php';
			acc_assert(is_file($uninstall), 'uninstall.php fehlt.');
			acc_assert(str_contains((string) file_get_contents($uninstall), 'WP_UNINSTALL_PLUGIN'), 'WP_UNINSTALL_PLUGIN-Guard fehlt.');
		},
	),

	// ---------------------------------------------------------------- Admin

	array(
		'id' => 'IBF-03',
		'bereich' => 'Admin-Seiten',
		'titel' => 'Admin-Seiten rendern für Berechtigte und verweigern Subscriber',
		'schritte' => 'Anmeldungs-, Einstellungs- und Sync-Seite als Admin rendern; Capability-Prüfung als Subscriber testen.',
		'erwartung' => 'Alle Seiten rendern nicht-leer; der Subscriber wird per wp_die abgewiesen.',
		'pruefung' => static function (): void {
			require_once ABSPATH . 'wp-admin/includes/template.php';
			foreach (array(array('Flzibf_Admin', 'render_page'), array('Flzibf_Settings', 'render_page'), array('Flzibf_Sync_Admin', 'render_admin_page')) as $callable) {
				ob_start();
				try {
					call_user_func($callable);
					$out = (string) ob_get_clean();
				} catch (Throwable $e) {
					while (ob_get_level() > 0) { ob_end_clean(); }
					throw $e;
				}
				acc_assert(trim($out) !== '', 'Admin-Seite ' . implode('::', $callable) . ' lieferte leere Ausgabe.');
			}
			acc_set_user(acc_subscriber_user_id());
			acc_assert(!current_user_can(Flzibf_Capabilities::CAP), 'Subscriber besitzt unerwartet die Admin-Capability.');
			$caught = null;
			try {
				ob_start();
				Flzibf_Admin::render_page();
				ob_end_clean();
			} catch (AccWpDie $e) {
				$caught = $e;
				while (ob_get_level() > 0) { ob_end_clean(); }
			} catch (Throwable $e) {
				while (ob_get_level() > 0) { ob_end_clean(); }
			}
			acc_assert($caught instanceof AccWpDie, 'Subscriber-Aufruf der Admin-Seite wurde nicht per wp_die abgewiesen.');
		},
	),
	array(
		'id' => 'IBF-04',
		'bereich' => 'Admin-Aktionen',
		'titel' => 'CSV-Export verweigert fehlenden Nonce undCapability',
		'schritte' => 'admin_post flzibf_csv_export ohne Nonce als Admin und als Subscriber aufrufen.',
		'erwartung' => 'Beide Aufrufe werden abgewiesen (wp_die); keine CSV-Ausgabe.',
		'pruefung' => static function (): void {
			$_POST = array();
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$caught = null;
			try {
				ob_start();
				Flzibf_Admin::handle_csv_export();
				ob_end_clean();
			} catch (AccWpDie $e) {
				$caught = $e;
				while (ob_get_level() > 0) { ob_end_clean(); }
			}
			acc_assert($caught instanceof AccWpDie, 'Export ohne Nonce wurde nicht abgewiesen.');

			acc_set_user(acc_subscriber_user_id());
			$_POST = array('_wpnonce' => acc_nonce('flzibf_csv_export'));
			$_REQUEST = $_POST;
			$caught2 = null;
			try {
				ob_start();
				Flzibf_Admin::handle_csv_export();
				ob_end_clean();
			} catch (AccWpDie $e) {
				$caught2 = $e;
				while (ob_get_level() > 0) { ob_end_clean(); }
			}
			acc_assert($caught2 instanceof AccWpDie, 'Export als Subscriber wurde nicht abgewiesen.');
		},
	),

	// ---------------------------------------------------------------- Frontend

	array(
		'id' => 'IBF-05',
		'bereich' => 'Frontend',
		'titel' => 'Shortcode [flzibf_anmeldung] rendert Liste/Formular',
		'schritte' => 'Shortcode ohne POST-Kontext aufrufen.',
		'erwartung' => 'Nicht-leere Ausgabe ohne Exception.',
		'pruefung' => static function (): void {
			$html = do_shortcode('[flzibf_anmeldung]');
			acc_assert(is_string($html) && trim($html) !== '', 'Shortcode lieferte leere Ausgabe.');
		},
	),
	array(
		'id' => 'IBF-06',
		'bereich' => 'Frontend-Anmeldung',
		'titel' => 'Anmeldung (allow): gültige POST-Daten speichern Anmeldung',
		'schritte' => 'Sichtbare Fortbildung anlegen; admin_post flzibf_anmeldung_submit mit gültigem Nonce und Daten aufrufen.',
		'erwartung' => 'handle_submit_request liefert ok=true; eine Anmeldung (CPT) existiert.',
		'pruefung' => static function (): void {
			$fortbildung_id = flzibf_acc_make_fortbildung();
			flzibf_acc_reset_throttle();
			$_POST = array(
				'_wpnonce' => acc_nonce(Flzibf_Frontend::NONCE_SUBMIT),
				'fortbildung_id' => (string) $fortbildung_id,
				'name' => 'Synth Teilnehmer',
				'email' => 'synth-flzibf-' . substr(wp_generate_password(8, false, false), 0, 8) . '@example.test',
				'felder' => array(),
			);
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$result = Flzibf_Frontend::handle_submit_request();
			acc_assert($result['ok'] === true, 'Anmeldung wurde abgelehnt: ' . $result['code']);
			$anmeldungen = get_posts(array('post_type' => Flzibf_Store::CPT_ANMELDUNG, 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => Flzibf_Store::META_FORTBILDUNG_ID, 'meta_value' => $fortbildung_id));
			acc_assert(count($anmeldungen) >= 1, 'Keine Anmeldung gespeichert.');
		},
	),
	array(
		'id' => 'IBF-07',
		'bereich' => 'Frontend-Anmeldung',
		'titel' => 'Anmeldung (deny): schlechter Nonce, Honeypot, unbekannte Fortbildung',
		'schritte' => 'Drei POST-Varianten gegen handle_submit_request prüfen.',
		'erwartung' => 'bad_nonce, honeypot bzw. not_found; jeweils keine Anmeldung.',
		'pruefung' => static function (): void {
			$fortbildung_id = flzibf_acc_make_fortbildung();
			flzibf_acc_reset_throttle();
			$base = array('fortbildung_id' => (string) $fortbildung_id, 'name' => 'Synth', 'email' => 'synth@example.test', 'felder' => array());

			$_POST = $base + array('_wpnonce' => 'manipuliert');
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			acc_assert(Flzibf_Frontend::handle_submit_request()['code'] === 'bad_nonce', 'bad_nonce fehlt.');

			$_POST = $base + array('_wpnonce' => acc_nonce(Flzibf_Frontend::NONCE_SUBMIT), 'homepage' => 'bot');
			$_REQUEST = $_POST;
			acc_assert(Flzibf_Frontend::handle_submit_request()['code'] === 'honeypot', 'honeypot fehlt.');

			$_POST = array('_wpnonce' => acc_nonce(Flzibf_Frontend::NONCE_SUBMIT), 'fortbildung_id' => '999999', 'name' => 'Synth', 'email' => 'synth@example.test');
			$_REQUEST = $_POST;
			acc_assert(Flzibf_Frontend::handle_submit_request()['code'] === 'not_found', 'not_found fehlt.');
		},
	),

	// ---------------------------------------------------------------- REST / Sync

	array(
		'id' => 'IBF-08',
		'bereich' => 'REST/Sync',
		'titel' => 'Sync-REST-Routen sind registriert und verlangen HMAC-Permission',
		'schritte' => 'rest_api_init auslösen; Routen zählen; hmac_permission ohne Signatur prüfen.',
		'erwartung' => 'Drei flz/v1-Routen registriert; hmac_permission ohne gültige Signatur liefert false bzw. WP_Error.',
		'pruefung' => static function (): void {
			do_action('rest_api_init');
			$count = 0;
			foreach (rest_get_server()->get_routes() as $path => $handlers) {
				if (str_starts_with($path, '/flz/v1/')) { $count++; }
			}
			acc_assert($count >= 3, 'Zu wenige flz/v1-Routen registriert: ' . $count);
			$request = new WP_REST_Request('POST', '/flz/v1/flzibf/sync');
			$allowed = Flzibf_Sync_Rest::hmac_permission($request);
			acc_assert($allowed === false || is_wp_error($allowed), 'HMAC-Permission ohne Signatur wurde nicht verweigert.');
		},
	),
	array(
		'id' => 'IBF-09',
		'bereich' => 'REST/Sync',
		'titel' => 'Sync-Guard blockiert nur bei geschlossenem Formular',
		'schritte' => 'Flzibf_Sync_Core::guard_submit gegen formular_offen() prüfen.',
		'erwartung' => 'Guard blockiert (wp_die) genau dann, wenn das Formular geschlossen ist; sonst No-Op.',
		'pruefung' => static function (): void {
			// Der Guard darf genau dann blockieren, wenn das Formular geschlossen ist.
			$offen = Flzibf_Sync_Core::formular_offen();
			Flzibf_Sync_Core::$suppress_dispatch = true;
			$caught = null;
			try {
				Flzibf_Sync_Core::guard_submit();
			} catch (AccWpDie $e) {
				$caught = $e;
			} catch (Throwable $e) {
				Flzibf_Sync_Core::$suppress_dispatch = false;
				throw $e;
			}
			Flzibf_Sync_Core::$suppress_dispatch = false;
			if ($offen) {
				acc_assert($caught === null, 'Guard hat bei offenem Formular blockiert.');
			} else {
				acc_assert($caught instanceof AccWpDie, 'Guard hat bei geschlossenem Formular nicht blockiert.');
			}
		},
	),

	// ---------------------------------------------------------------- Datenschutz / Cron

	array(
		'id' => 'IBF-10',
		'bereich' => 'Datenschutz',
		'titel' => 'Privacy-Export und -Löschung nach Teilnehmer-E-Mail',
		'schritte' => 'Anmeldung mit synthetischer E-Mail speichern; Exporter und Eraser ausführen.',
		'erwartung' => 'Exporter liefert Daten; Eraser löscht die Anmeldung und meldet done.',
		'pruefung' => static function (): void {
			$fortbildung_id = flzibf_acc_make_fortbildung();
			$email = 'synth-flzibf-privacy-' . substr(wp_generate_password(8, false, false), 0, 8) . '@example.test';
			flzibf_acc_reset_throttle();
			$_POST = array(
				'_wpnonce' => acc_nonce(Flzibf_Frontend::NONCE_SUBMIT),
				'fortbildung_id' => (string) $fortbildung_id,
				'name' => 'Synth Privacy', 'email' => $email, 'felder' => array(),
			);
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$result = Flzibf_Frontend::handle_submit_request();
			acc_assert($result['ok'] === true, 'Anmeldung für Privacy-Test fehlgeschlagen: ' . $result['code']);

			$export = Flzibf_Privacy::export($email);
			acc_assert(!empty($export['data']), 'Privacy-Export lieferte keine Daten.');

			$erased = Flzibf_Privacy::erase($email);
			acc_assert(!empty($erased['done']) || !empty($erased['items_removed']), 'Privacy-Eraser meldet keine Löschung.');
		},
	),
	array(
		'id' => 'IBF-11',
		'bereich' => 'Cron/Aufbewahrung',
		'titel' => 'Tägliche Maintenance (Erinnerung + Löschlauf) ist idempotent',
		'schritte' => 'Flzibf_Service::daily_maintenance zweimal ausführen.',
		'erwartung' => 'Beide Läufe liefern ok=true; keine Exception.',
		'pruefung' => static function (): void {
			$first = Flzibf_Service::daily_maintenance();
			$second = Flzibf_Service::daily_maintenance();
			acc_assert($first['ok'] === true, 'Erster Maintenance-Lauf meldet Fehler.');
			acc_assert($second['ok'] === true, 'Zweiter Maintenance-Lauf meldet Fehler (nicht idempotent).');
		},
	),
);
