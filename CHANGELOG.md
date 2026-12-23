# Changelog

Alle wesentlichen Änderungen an `flz_ibf_anmeldung` werden in dieser Datei
dokumentiert. Ein Datum wird erst bei einer tatsächlichen Veröffentlichung
ergänzt.

## Unreleased

- Migration: `Flzibf_Plugin::migrate_legacy_prefix()` benennt einmalig/idempotent Optionen, Cron-Hooks `flz_ibf_*` -> `flzibf_*`, Post-Types `ibf_*` -> `flzibf_*`, Meta-Keys `_flz_ibf_*` -> `_flzibf_*` und den Shortcode `[ibf_anmeldung]` im Beitrags-Content um (Flag `flzibf_legacy_prefix_migrated`).

- Präfix-Rename (wordpress.org-Regel, Präfix >= 4 Zeichen): `flz_ibf_*` -> `flzibf_*`, `Flz_Ibf_*` -> `Flzibf_*`, `FLZ_IBF_*` -> `FLZIBF_*`, Shortcode/CPT `ibf_anmeldung`/`ibf_fortbildung` -> `flzibf_*`.

## 0.1.0 (unreleased)

- Feature: Aufbewahrungsfrist mit automatischem DSGVO-Löschlauf —
  Einstellung „Aufbewahrungsfrist in Monaten“ (Ganzzahl 0–120, Default 12,
  0 = deaktiviert; zählt ab dem Datum der Fortbildung). Täglicher Lauf über
  den bestehenden gemeinsamen Cron-Hook (`flz_ibf_erinnerung_cron` →
  `Flz_Ibf_Service::daily_maintenance()`), idempotent, bei Deaktivierung
  entfernt. Löscht alle Anmeldungen (alle Status) abgelaufener Fortbildungen
  vollständig via `wp_delete_post(..., true)` inkl. Meta; Fortbildungen
  bleiben erhalten; Fehler pro Anmeldung brechen den Lauf nicht ab und werden
  datensparsam protokolliert. Protokoll (Zeit + Anzahlen, keine
  Personendaten) als Option `flz_ibf_loeschlauf` und Anzeige auf der
  Anmeldeseite. Smoke-Tests (a–e) + DDEV verifiziert.
- Chore: Plugin-Header auf Zielbetrieb angepasst — Name „IBF-Anmeldung“,
  Author „ambulante dienste e.V.“, Plugin-URI entfernt (keine Fremdbezüge);
  README.md und readme.txt abgeglichen; Slug/Textdomain unverändert.
- Fix: `ibf_fortbildung` jetzt mit `show_in_rest=true` + Editor-Support —
  Fortbildungen sind im Block-Editor (Gutenberg) bearbeitbar. Shortcode
  `[ibf_anmeldung]` und dynamischer Block `flz-ibf/anmeldung`
  (render_callback, Editor-Script) rendern serverseitig über
  `do_shortcode`/`do_blocks` und damit auch in Divi (Code-/Blockmodul).
  `ibf_anmeldung` bleibt intern (kein REST, nicht öffentlich).
- Refactor (DRY): zentrale Helfer `Flz_Ibf_Logic::status_labels()`,
  `status_label()`, `status_actions()` und `feld_display_value()` —
  ersetzen die bisherigen verteilten Label-/Aktions-/Bool-Mappings in
  Admin-Templates, List-Table, CSV-Export und Druckansicht.
- Fix (Security): Fortbildungs-Titel wird beim Laden sanitized; Mail-Betreff
  wird vor dem Versand von CR/LF befreit (Header-Injection). XSS-/CRLF-
  Negativtests in den Smoke-Tests.
- Feature: konfigurierbare Mail-Templates für alle Mailtypen (eingang,
  zusage, warteliste, platz_frei, fixiert, erinnerung) — Betreff und Text
  je Typ auf der Einstellungsseite (ibf_verwaltung + Nonce), leer = Default;
  Platzhalter `{blogname} {name} {email} {fortbildung} {datum} {uhrzeit}
  {ort} {zielgruppe} {anmeldeschluss} {kapazitaet} {abmelde_link}` werden
  in Betreff und Text ersetzt.
- Feature: Teilnehmerliste fixieren — Aktion auf der Anmeldeseite setzt
  `_flz_ibf_fixiert` und mailt allen bestätigten Teilnehmern die
  Fixierungs-Mail (mit Abmelde-Link).
- Feature: Erinnerungs-Mail n Tage vor der Veranstaltung
  (Option `flz_ibf_erinnerung_tage`, 0 = aus, max. 30) über WP-Cron
  (`flz_ibf_erinnerung_cron`, täglich, bei Aktivierung geplant): einmalig
  pro Fortbildung an alle bestätigten, mit Abmelde-Button/Link; eine
  Selbst-Abmeldung darüber löst den bestehenden Nachrücker-Flow aus
  (Warteliste wird informiert, Verwaltung bestätigt manuell).
- Feature: Status `krank` — Row-/Bulk-Aktion „Als krank entfernen“
  (optionaler Hinweis als Notiz-Tag, JS-Prompt), löst bei bestätigten
  Personen den Nachrücker aus, zählt nicht als aktiv (erneute Anmeldung
  derselben E-Mail möglich), erscheint in Counts/Views/CSV.
- Feature: druckbare Teilnehmerliste (nur bestätigte) mit
  Unterschriftsfeld je Zeile und Signaturblock — admin-post
  `flz_ibf_teilnehmerliste` mit Capability + Nonce, Link auf der
  Anmeldeseite.
- Fix: Anmeldungsliste (`Flz_Ibf_Store::query_anmeldungen()`) blendete
  Anmeldungen ohne einzelne Meta-Zeilen (z. B. Altbestand ohne
  `_flz_ibf_notiz`) über EXISTS-Sortier-Clauseln per INNER JOIN aus der
  Admin-Tabelle aus, während die Status-Counts sie mitzählten
  („Warteliste verschwinden spurlos“). Sortierung und Pagination laufen
  jetzt in PHP; die Meta-Query enthält nur noch echte Filter (Status,
  Notiz-LIKE, Zusatzfeld). Regressionstest in `tests/service-smoke.php`,
  in DDEV gegen Fortbildung 42468 verifiziert.
- Feature: interne Notiz pro Anmeldung (`_flz_ibf_notiz`, Tag-fähig,
  kommagetrennt, max. 500 Zeichen) — Eingabe in der Admin-Tabelle mit
  Tag-Badges beim Fokus (Datalist bestehender Tags + Standard-Vorschläge
  via admin-list.js), Row-Save zusammen mit der Priorität (ibf_verwaltung
  + Nonce), sortier- und LIKE-filterbar, im CSV-Export und Privacy-Export
  enthalten
- Fix: Formular erscheint jetzt automatisch auf der Fortbildungs-
  Einzelansicht (sichtbar aktiv), auch ohne Shortcode/Block im Inhalt;
  `the_content` läuft mit Priorität 8, damit vorhandene Shortcodes/Blocks
  nicht doppelt gerendert werden. Shortcode/Block ohne ID funktionieren auf
  der Fortbildungsseite; sonst Hinweis für die Verwaltung, für Gäste leer.
- Fix: Einstellungen (Mail-Absender) speichern jetzt über eigenen Handler
  mit `ibf_verwaltung` + Nonce — `options.php` verlangte `manage_options`
  und war für die Rolle `ibf_verwalter` mit 403 blockiert.
- Fix: Rolle `ibf_verwalter` um `edit_others_posts`, `edit_published_posts`,
  `publish_posts`, `delete_posts`, `delete_others_posts`,
  `delete_published_posts` ergänzt — sonst 403 am Fortbildungs-Editor.
- Fix: Abmelde-Redirect zeigt jetzt die Abmelde- statt der Anmelde-Notice.
- Tests: Settings-Save (Cap/Nonce/Sanitizing) und MetaBox-Save ergänzt.
- Erstimplementierung: Custom Post Types `ibf_fortbildung` und `ibf_anmeldung`,
  Rolle/Capability `ibf_verwaltung`, öffentliches Anmeldeformular (Shortcode
  `[ibf_anmeldung]` und Block `flz-ibf/anmeldung`) mit Dubletten-Schutz und
  automatischem Anmeldeschluss, Statusmodell
  (angemeldet/bestaetigt/warteliste/abgemeldet), Verwaltungs-Tabelle mit
  Bulk-Aktionen, Auswahlmodus und CSV-Export, Wartelisten-Nachrücken mit
  Vorschlags- und Info-Mail, konfigurierbarer Mail-Absender, Privacy-Exporter
  und -Eraser. Keine Composer-Abhängigkeiten, keine externen Dienste.
- wordpress.org Plugin Check (Clean Install, WP_DEBUG=true): 8 Errors behoben —
  zwei `translators:`-Kommentare ergänzt, `esc_attr` am NC-URL-Output,
  CSV-Download mit begründeten `phpcs:ignore`, Frontend-Template zusätzlich per
  `wp_kses` abgesichert. Danach 0 Errors.
- Plugin Check Bereinigung: Nonce im Admin-/Sync-Dispatcher vor POST-Lesezugriffen
  verifiziert, Sanitizer an den Read-Sites, Core-Polyfills (is_wp_error/WP_Error)
  entfernt, readme-Name an Plugin-Header angeglichen, manuelles load_plugin_textdomain
  und Domain Path entfernt (WP >= 4.6 laedt Uebersetzungen automatisch). Danach 0 Errors.
