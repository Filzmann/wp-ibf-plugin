# IBF-Anmeldung

WordPress-Plugin zur Verwaltung innerbetrieblicher Fortbildungen (IBF) mit
öffentlicher Anmeldung ohne Login-Pflicht, Warteliste, Auswahlmodus nach dem
Anmeldeschluss und CSV-Export. Keine externen Dienste, keine
Composer-Abhängigkeiten; alle Daten bleiben auf dem eigenen Server.

## Funktionsumfang

- Custom Post Type `flzibf_fortbildung` mit Datum/Uhrzeit, Ort, Zielgruppe,
  Anmeldeschluss, Kapazität, Sichtbarkeit und frei konfigurierbaren
  Anmeldefeldern (Text, Auswahl, Checkbox).
- Öffentliches Anmeldeformular als Shortcode `[flzibf_anmeldung]` und
  Gutenberg-Block `flzibf/anmeldung` (jeweils mit optionaler `id` /
  `fortbildungId`). Auf der Fortbildungs-Einzelansicht wird das Formular
  zusätzlich automatisch angehängt, sofern der Inhalt nicht bereits
  Shortcode oder Block enthält. Kein Platzlimit beim Anmelden; das
  Formular schließt automatisch am Anmeldeschluss.
- Dubletten-Schutz pro Fortbildung über die E-Mail-Adresse; automatische
  Eingangsbestätigung per E-Mail mit Hinweis, dass die Zusage erst nach dem
  Anmeldeschluss erfolgt; Abmeldung über einen token-gesicherten Link.
- Statusmodell je Anmeldung: `angemeldet`, `bestaetigt`, `warteliste`,
  `abgemeldet`; Verwaltungs-Rolle/Capability `flzibf_verwaltung`.
- Admin-Tabelle je Fortbildung mit Sortierung, Filtern (auch nach
  Zusatzfeldern), Bulk-Aktionen (bestätigen, Warteliste, abmelden),
  Kapazitätsanzeige, Auswahlmodus nach dem Anmeldeschluss (weitere
  Bestätigungen werden ab Kapazität abgelehnt) und CSV-Export.
- Interne Notiz pro Anmeldung (Tag-fähig, kommagetrennt, z. B. „mehrfach
  teilgenommen“): Eingabe in der Tabelle mit Tag-Badges beim Fokus
  (bestehende Tags + Standard-Vorschläge), sortier- und filterbar,
  im CSV-Export und im Privacy-Export enthalten.
- Nachrücken: Beim Abmelden einer bestätigten Person wird die älteste
  Wartelisten-Anmeldung vorgeschlagen und per E-Mail über den freien Platz
  informiert; die Zusage erfolgt erst nach Prüfung durch die Verwaltung.
- E-Mails über `wp_mail()` mit konfigurierbarem Absender; Privacy-Exporter
  und -Eraser für Anmeldedaten.

## Verifikation

- Schnellcheck lokal: `./scripts/check-fast` (PHP-Syntax, Smoke-Tests unter
  `tests/`, Diff-Hygiene).
- Das manuelle Abnahmeprotokoll liegt in
  [docs/manual-acceptance.md](docs/manual-acceptance.md); WordPress-Integration
  (DDEV, Symlink, WP-CLI, sichtbare Oberfläche) wird dort separat belegt.
