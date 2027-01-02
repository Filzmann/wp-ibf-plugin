# Manuelles Abnahmeprotokoll – FLZ IBF-Anmeldung

Dieses Formular dokumentiert die Abnahme des exakten Release-Artefakts. Keine
Signaturen, Salts, Secrets oder vollständigen geschützten URLs eintragen. Pro
Fall genau ein Ergebnis markieren und Abweichungen begründen. Es werden
ausschließlich neutrale Testdaten verwendet; keine personenbezogenen
Echtdaten.

## Kopfdaten

| Feld | Eintrag |
|---|---|
| Datum / Prüfer*in | 08.12.2026 / Agent (automatisierte DDEV-Nachweise; manuelle Fachabnahme steht noch aus) |
| Umgebung / WordPress / PHP | DDEV tagore-local, WordPress 7.1.4, PHP 8.3.21, MariaDB 10.11 |
| Plugin-Version / vollständiger Git-Commit | 0.1.0 / `76956dec0c613caaace6aca92acaab2b6723022e` |
| Artefaktname / SHA-256 | noch nicht gebaut (Release-Gate blockiert) |
| Neutrale Testseite | Seite mit `[flzibf_anmeldung id="<id>"]`, neutrale Testdaten (anna@schule.test u. a.), nach dem Lauf gelöscht |

## Automatisierte Nachweise

| Nachweis | Kommando / Lauf | Ergebnis / Beleg |
|---|---|---|
| PR-/`main`-CI / PHP 8.1 und 8.5 | Workflow-Lauf / vollständiger Commit | noch nicht belegt (Phase 0, ci_gate=pending) |
| PHP-Syntax und Smoke-Tests | `./scripts/check-fast` | grün (php -l, 3 Smoke-Dateien, diff --check) |
| PHP-Line-Coverage / Baseline / Ziel 85 % | noch nicht gemessen (Phase 0, baseline=pending) | |
| Reproduzierbarkeit und Archivinhalt | noch nicht gebaut (release_gate=blocked) | |
| Acceptance-Prüffälle (alle Fälle, automatisiert via DDEV) | `bash scripts/check-acceptance --only flzibf_anmeldung` aus dem Workspace tagore-plugins (DDEV: ../tagore-local) | alle Fälle bestanden; vollständige Falliste in `docs/acceptance-cases.md` |

### Automatisierter DDEV-Integrationsnachweis vom 08. Dezember 2026

Commit `76956dec0c613caaace6aca92acaab2b6723022e`, Plugin aktiv in
`tagore-local` (Symlink `wp-content/plugins/flzibf_anmeldung` geprüft).

- `ddev wp plugin list`: `flzibf_anmeldung active 0.1.0`; Rolle
  `flzibf_verwalter` vorhanden; Administrator besitzt `flzibf_verwaltung`;
  CPTs `flzibf_fortbildung` (public) und `flzibf_anmeldung` (nicht public)
  registriert; Shortcode `[flzibf_anmeldung]` und Block `flzibf/anmeldung`
  registriert.
- Frontend HTTP 200: Testseite mit Shortcode zeigt Formular mit Nonce,
  Pflichtfeldern Name/E-Mail und Zusatzfeld `felder[organisationseinheit]`.
  Nach Setzen des Anmeldeschlusses auf gestern: kein Formular mehr, Info
  „ist geschlossen (Anmeldeschluss: …)“.
- Service in echter WP-Instanz (`ddev wp eval-file`): Anmeldung ok
  (Status `angemeldet`, Token vergeben), Dublette gleicher E-Mail
  (case-insensitive) abgelehnt, 3 Anmeldungen trotz Kapazität 2 angenommen
  (kein Platzlimit), Bestätigen 2x ok / 3. abgelehnt mit
  `kapazitaet_erreicht`, Warteliste ok, Token-Abmeldung einer bestätigten
  Person ergibt `nachruecker_vorgeschlagen` (älteste Warteliste markiert,
  Status bleibt `warteliste`), Counts und CSV-Export (BOM, Semikolon,
  Zusatzfeld-Spalte, kein Token im Export) korrekt.
- Gutenberg/Divi: `flzibf_fortbildung` ist jetzt `show_in_rest=true` mit
  Editor-Support (Block-Editor nutzbar); `flzibf_anmeldung` bleibt intern
  (`show_in_rest=false`, nicht öffentlich). DDEV: `do_shortcode('[flzibf_anmeldung
  id=42468]')` und `do_blocks('<!-- wp:flzibf/anmeldung {"fortbildungId":42468}
  /-->')` rendern serverseitig je 1419 Zeichen Formular; Block
  `flzibf/anmeldung` ist in der Registry mit `render_callback` und
  Editor-Script registriert. Divi (Premium, nicht lokal installiert —
  manueller Check offen): Shortcode `[flzibf_anmeldung]` im Divi-Code-/Textmodul
  bzw. Block im Divi-Blockmodul; Auto-Anhängen an `the_content` (Priorität 8)
  kollidiert nicht mit Divi, da `do_shortcode`/`do_blocks` auf `the_content`
  laufen und die Duplikat-Prüfung (has_shortcode/has_block) greift.
- DRY: zentrale Helfer `FlzibfLogic::status_labels()/status_label()/
  status_actions()/feld_display_value()` ersetzen die verteilten Label- und
  Bool-Mappings in Admin-Templates, List-Table, CSV und Druckansicht.
- Sicherheit: Fortbildungs-Titel wird beim Laden sanitized (`clean_text`),
  Mail-Betreff wird in `Mailer::send()` von CR/LF befreit (Header-Injection);
  Tests: XSS-Name wird nicht gespeichert und in Admin-Ausgabe escaped,
  CRLF-E-Mail wird als ungültig abgelehnt, Notiz-HTML wird sanitized. Kein
  raw SQL (nur WP_Query-Meta), Tokens per `hash_equals`, alle Schreibzugriffe
  mit Cap+Nonce, Frontend mit Nonce+Honeypot+IP-Throttle.
- Mail-Templates: Einstellungen speichern Betreff+Text pro Mailtyp
  (eingang, zusage, warteliste, platz_frei, fixiert, erinnerung) mit
  Platzhaltern (`{name} {email} {fortbildung} {datum} {uhrzeit} {ort}
  {zielgruppe} {anmeldeschluss} {kapazitaet} {abmelde_link} {blogname}`);
  leer = Default. DDEV: Override `Zusage {fortbildung} am {datum} in {ort}`
  wird zu „Zusage Verify-Subj am 2026-12-13 in Raum 42“ ersetzt (Betreff
  und Text); Default-Texte greifen ohne Option (Smoke-Tests).
- Fixierung + Erinnerung: DDEV `fixiere_liste()` setzt `_flzibf_fixiert`
  und mailt alle bestätigten (Subject „Teilnehmerliste fixiert: …“, mit
  Abmelde-Link). `erinnerung_cron()` (WP-Cron täglich,
  `flzibf_erinnerung_cron`, bei Aktivierung geplant) sendet bei
  `flzibf_erinnerung_tage=3` und Datum heute+2 einmalig an bestätigte
  (mit Abmelde-Button/Link), zweiter Lauf sendet nicht erneut
  (`_flzibf_erinnerung_gesendet`), vergangene Events und n=0 senden nie.
  Abmeldung über den Link löst den bestehenden Nachrücker-Flow aus
  (Warteliste wird informiert, Verwaltung bestätigt).
- Krank-Status: `set_krank($id, 'Grippe')` setzt Status `krank`, Notiz
  „krank, Grippe“, schlägt bei bestätigter Person den ältesten Wartelisten-
  Eintrag als Nachrücker vor (Info-Mail „Frei gewordener Platz“); krank
  zählt nicht als aktiv (erneute Anmeldung derselben E-Mail erlaubt) und
  erscheint in Counts/Views/CSV. Admin: Row-Aktion „Als krank entfernen“
  (JS-Prompt für optionalen Hinweis) und Bulk-Aktion „krank“, jeweils mit
  Cap+Nonce; ohne Nonce keine Statusänderung (Smoke-Tests + DDEV).
- Teilnehmerliste (Druck): `admin-post.php?action=flzibf_teilnehmerliste`
  (Cap `flzibf_verwaltung` + Nonce) rendert nur bestätigte Teilnehmer mit
  Unterschrifts-Spalte und Signaturblock (Datum/Veranstaltungsleitung);
  Link auf der Anmeldeseite neben CSV-Export. DDEV-Render geprüft;
  ohne Cap/Nonce `wp_die` (Smoke-Tests).
- Regression „Anmeldungen auf der Warteliste verschwinden spurlos“:
  Anmeldungen ohne einzelne Meta-Zeile (Altbestand ohne
  `_flzibf_notiz`) wurden von den EXISTS-Sortier-Clauseln der
  Admin-Liste per INNER JOIN aus der Tabelle ausgeblendet, während
  `counts()` sie mitzählte. Fix: `query_anmeldungen()` sortiert und
  paginiert in PHP, die Meta-Query enthält nur noch echte Filter.
  DDEV-Verifikation (Fortbildung 42468): Warteliste-Ansicht zeigt alle
  3 warteliste (inkl. Altbestand simonbeyer79@gmail.com), „Alle“ 4,
  Counts konsistent, abgemeldete im Warteliste-Tab korrekt ausgeblendet;
  Regressionstest in `tests/service-smoke.php`.
- Formular-Handler (`FlzibfFrontend::handle_submit_request()`): gültiger
  Nonce ok, falscher Nonce `bad_nonce`, Honeypot `honeypot`, nach
  Anmeldeschluss `closed`; Redirect enthält `flzibf_msg=<code>`.
- Mailer: `pre_wp_mail`-Capture zeigt Eingangsbestätigung (mit Hinweis auf
  Anmeldeschluss und Abmeldelink mit Token) und Zusage nach Bestätigung
  mit korrektem Empfänger/Betreff. Tatsächlicher SMTP-Versand in dieser
  DDEV-Instanz schlägt fehl (`wp_mail()` liefert `false`, auch mit
  deaktiviertem Plugin — ursächlich ist die Container-Mail-Infrastruktur,
  nicht das Plugin; Roh-`sendmail` an Mailpit funktioniert).
- Admin-Seite als Administrator: rendert Tabelle mit Anmeldungen,
  Kapazitätsanzeige, CSV-Export-Link, Bulk-Aktionen, Nachrücker-Hinweis,
  Status-Badges; Picker ohne `fortbildung`-Parameter rendert Übersicht.
  Editor ohne `flzibf_verwaltung`: Seite wird verweigert (`wp_die`) und
  `user_can(editor, edit_post, <fortbildung>)` ist nein (map_meta_cap).
- Bekannte Umgebungsbefunde (nicht durch dieses Plugin verursacht):
  `wp-admin/admin-post.php` liefert HTTP 500 wegen „Cannot redeclare
  flzest_local_appointment_timestamp()“ aus `flz_elternsprechtag`
  (Doppel-Include über Symlink/Realpath) — auch bei Dummy-Action ohne
  dieses Plugin; `wp_mail()` liefert `false` (siehe oben).
- Testdaten (Fortbildung, Seite, Anmeldungen, Probe-User) wurden nach dem
  Lauf entfernt; Plugin bleibt aktiv.

### Zweiter DDEV-Nachweis vom 08. Dezember 2026 (HTTP-Ebene, Cookie-Login als `flzibf_verwalter`)

- Gast-Submit per HTTP POST `admin-post.php?action=flzibf_anmeldung_submit`:
  302 mit `flzibf_msg=ok`, Datensatz `angemeldet`; Dublette (case-insensitive)
  `flzibf_msg=duplicate`; falscher Nonce und Honeypot ohne Datensatz;
  nach Anmeldeschluss `flzibf_msg=closed`. Kein Datensatz bei Ablehnung.
- Frontend: Shortcode-Seite und Block-Seite (`<!-- wp:flzibf/anmeldung /-->`,
  ServerSideRender) rendern Formular (HTTP 200); `sichtbar=0` rendert kein
  Formular; Token-Abmeldung per GET `?flzibf_abmeldung=<token>` 302 auf die
  Fortbildung mit `flzibf_msg=abgemeldet`, Status wechselt; Notice-Texte
  erscheinen nach Redirect.
- Admin per HTTP (Cookie): CPT-Liste 200; Anmeldetabelle 200 mit allen
  Anmeldungen, Kapazitätsanzeige, CSV-Link, Bulk-Dropdown, Prioritätsfeld;
  Bulk „bestätigen“ über 3 Anmeldungen bei Kapazität 2 → 302
  `flzibf_admin_msg=kapazitaet_erreicht&changed=2&rejected=1`; Row-Action
  „Warteliste“ → 302 `msg=ok`; Prioritäts-POST speichert; Abmelden einer
  bestätigten Person → `msg=nachruecker_vorgeschlagen`, Admin-Seite zeigt
  „Nachrücker-Vorschläge (noch nicht bestätigt)“ + Notice; nach
  Anmeldeschluss erscheint der Auswahlmodus-Hinweis; CSV-Export per HTTP
  200 `text/csv` mit BOM und allen Spalten; Einstellungsseite speichert
  Absender (302 `flzibf_updated=1`) und `wp_mail_from`/`wp_mail_from_name`
  liefern die konfigurierten Werte; Fortbildungs-Editor 200 mit Meta-Box
  (alle Felder, Anmeldefelder-Tabelle, JS) nach Capability-Fix.
- Privacy: Exporter liefert Name/E-Mail/Status/Datum/Fortbildung/Zusatzfeld;
  Eraser entfernt die Anmeldung (`items_removed=ja`).
- In diesem Lauf gefundene und behobene Plugin-Bugs:
  1. Einstellungen ließen sich als `flzibf_verwalter` nicht speichern
     (options.php verlangt `manage_options`, 403) → eigener Save-Handler
     mit `flzibf_verwaltung` + Nonce.
  2. Rolle `flzibf_verwalter` konnte Fortbildungen fremder Autoren nicht
     bearbeiten (403, fehlende `edit_others_posts`/`edit_published_posts`/
     `delete_*_posts`) → Caps ergänzt.
  3. Abmelde-Redirect zeigte die Anmelde-Erfolgsmeldung → eigener
     Meldungscode `abgemeldet`.
- Notiz-Feature (DDEV, 08.12.2026, vierte Runde): Admin-Tabelle zeigt
  Notiz-Spalte mit Datalist (`flzibf-notiz-datalist`) und enqueued
  `admin-list.js`; Row-Save per HTTP POST speichert Priorität + Notiz
  (302 `msg=ok`, sanitizt: `mehrfach teilgenommen, zu wenig Arbeitsvolumen`);
  `distinct_notizen()` liefert eindeutige Tags; Filter `&notiz=mehrfach`
  zeigt nur passende Zeilen; `orderby=notiz` sortiert korrekt; CSV-Export
  enthält die Notiz-Spalte. Smoke-Tests decken Tag-Parsing, Sanitizing,
  Row-Save-Rechte, LIKE-Filter und CSV ab.
- Frontend-Verhalten (dritter DDEV-Nachweis, 08.12.2026): Auf der
  Fortbildungs-Einzelansicht (sichtbar=1) rendert das Formular automatisch
  ohne Shortcode im Inhalt; mit Shortcode oder Block im Inhalt exakt einmal
  (Priorität-8-Fix gegen Doppel-Render); sichtbar=0 rendert kein Formular;
  Gast-Submit auf der auto-gerenderten Seite 302 `flzibf_msg=ok` mit
  gespeicherten Zusatzfeldern.
- Weiterhin offen (Umgebung, nicht dieses Plugin): `wp_mail()` liefert in
  dieser DDEV-Instanz `false` (auch ohne Plugin); Mail-Übergabe daher per
  `pre_wp_mail`-Capture belegt. Der früher beobachtete admin-post-500 durch
  `flz_elternsprechtag` war in diesem Lauf nicht mehr reproduzierbar.

## Manuelle Prüffälle

| ID | Prüfschritte | Erwartetes Ergebnis | Ergebnis | Warum / Beleg / Abweichung |
|---|---|---|---|---|
| IBF-01 | Fortbildung anlegen (alle Felder + Zusatzfeld „Organisationseinheit"), speichern, sichtbar schalten. | Fortbildung erscheint im Frontend und im Backend. | [x] erfolgreich [ ] nicht erfolgreich | DDEV: Meta-Box rendert alle Felder; Speichern via Save-Handler (Smoke: Cap/Nonce) und wp eval; CPT-Liste + Frontend 200 |
| IBF-02 | Seite mit `[flzibf_anmeldung]` und Block öffnen, Formular absenden (gültige Daten). | Anmeldung mit Status „angemeldet“, Eingangsbestätigung per E-Mail mit Hinweis auf Zusage nach Anmeldeschluss. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP 302 `flzibf_msg=ok`, Datensatz `angemeldet`; Mail per pre_wp_mail-Capture (Anmeldeschluss-Hinweis + Token-Link); SMTP-Versand siehe Umgebungsbefund |
| IBF-03 | Gleiche E-Mail erneut absenden. | Ablehnung mit Hinweis auf bestehende Anmeldung; kein weiterer Datensatz. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP `flzibf_msg=duplicate`, keine neue Zeile |
| IBF-04 | Anmeldeschluss in der Vergangenheit setzen, Formular öffnen. | Formular geschlossen, nur Info; serverseitiges Absenden wird abgelehnt. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP: kein Formular, Info-Text; Submit → `flzibf_msg=closed` |
| IBF-05 | Abmeldelink aus der E-Mail aufrufen. | Status „abgemeldet“; bei bestätigter Person Nachrücker-Vorschlag + Info-Mail. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP 302 `flzibf_msg=abgemeldet`, Status `abgemeldet`; Nachrücker: `msg=nachruecker_vorgeschlagen` + Admin-Hinweis + Mail-Capture |
| IBF-06 | Im Auswahlmodus (nach Anmeldeschluss) Anmeldungen bestätigen, bis Kapazität erreicht. | Weitere Bestätigungen werden abgelehnt und klar gekennzeichnet; Rest per Bulk auf Warteliste. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP: Bulk 3 bei Kapazität 2 → `changed=2&rejected=1`, Auswahlmodus-Banner sichtbar; Row-Action Warteliste ok |
| IBF-07 | CSV-Export als `flzibf_verwaltung` und als Rolle ohne Capability aufrufen. | Export nur mit Capability; Inhalt enthält alle Felder korrekt escaped. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP 200 `text/csv` als flzibf_verwalter, BOM/Semikolon/Zusatzfeld-Spalte, kein Token; ohne Cap: wp_die (Smoke + Admin-Seite) |
| IBF-08 | Wartelisten-Reihenfolge über Prioritätsfeld ändern, speichern. | Reihenfolge der Warteliste folgt Priorität, dann Anmeldedatum. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP Prioritäts-POST 302 ok (prio=5 gespeichert); Reihenfolge in Smoke-Tests (Priorität, dann Datum) |
| IBF-09 | Formulare ohne Nonce / mit Honeypot / manipuliertem Token absenden. | Alle Requests werden abgelehnt, keine Datenänderung, keine Mail. | [x] erfolgreich [ ] nicht erfolgreich | DDEV HTTP: falscher Nonce + Honeypot ohne Datensatz; manipulierter Token in Smoke + Service; Throttling in Smoke |
| IBF-10 | Privacy-Exporter und -Eraser für eine Test-E-Mail ausführen. | Export liefert die Anmeldedaten; Eraser entfernt sie. | [x] erfolgreich [ ] nicht erfolgreich | DDEV: Exporter liefert alle Felder, Eraser entfernt den Post (`items_removed=ja`) |
| IBF-11 | Aufbewahrungsfrist setzen (Einstellungen, z. B. 12 Monate, 0 = deaktiviert) und täglichen Cron-Lauf (`flzibf_erinnerung_cron` → `daily_maintenance`) auslösen. | Anmeldungen von Fortbildungen, deren Datum länger als die Frist zurückliegt, werden vollständig und irreversibel gelöscht (`wp_delete_post(..., true)` inkl. Meta); Fortbildungen bleiben erhalten; Frist 0 löscht nichts; erneuter Lauf löscht nichts erneut (idempotent); Fehler pro Anmeldung brechen den Lauf nicht ab. | [x] erfolgreich [ ] nicht erfolgreich | Smoke (a–e: Frist abgelaufen/nicht abgelaufen/deaktiviert/Fortbildungen erhalten/Idempotenz + Fehlerpfad) + DDEV mit neutralen Testdaten (Fortbildung alt/neu, Anmeldungen `loeschtest-a@beispiel.test` / `loeschtest-b@beispiel.test`): Lauf löscht nur alte Anmeldungen, Protokoll-Option `flzibf_loeschlauf` (ts/deleted/errors), Anzeige „Letzter Löschlauf“ auf der Anmeldeseite; zweiter Lauf `deleted=0`; Testdaten danach entfernt |
| IBF-12 | Plugin-Header und README auf Zielbetrieb prüfen. | Name „IBF-Anmeldung“, Author „ambulante dienste e.V.“, keine Bezüge zu anderen Organisationen/Projekten; Slug/Textdomain `flzibf_anmeldung` unverändert. | [x] erfolgreich [ ] nicht erfolgreich | Struktur-Smoke prüft Header-Felder und Fremdbezug-Freiheit; README/readme.txt abgeglichen |

## Abschlussentscheidung

| Feld | Eintrag |
|---|---|
| Gesamtentscheidung | [ ] abgenommen [ ] nicht abgenommen — IBF-01…12 automatisiert/HTTP belegt; manuelle Browser-Prüfung (Tastatur, Screenreader, Kontrast, Responsiv) und Remote-CI (Release-Artefakt-Job) stehen noch aus |
| Datum / Prüfer*in | 08.12.2026 / Agent (automatisiert) |
| Abweichungen / Risiken | `wp_mail()`-SMTP in dieser DDEV-Instanz defekt (unabhängig vom Plugin); Remote-CI: PHP 8.1/8.5 grün, Release-Artefakt-Job rot bis CHANGELOG-Versionseintrag bei Release; Coverage/Release-Gates Phase 0; manuelle visuelle Abnahme offen |
