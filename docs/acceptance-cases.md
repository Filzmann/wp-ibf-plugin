# Automatisierte Prüffälle – flz_ibf_anmeldung

Generiert aus `tests/acceptance/cases.php` (alleinige Quelle der Wahrheit).
Nicht manuell editieren; regenerieren mit `php scripts/acceptance/generate-docs.php`
aus dem Workspace `tagore-plugins`.

Automatisierte Ausführung in der lokalen DDEV-Instanz `tagore-local`:

```bash
cd ../tagore-local && bash ../tagore-plugins/scripts/check-acceptance --only flz_ibf_anmeldung
```

Alle Fälle verwenden ausschließlich synthetische Daten und räumen ihre
Artefakte nach dem Lauf wieder auf.


## Lebenszyklus

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-01 | Plugin aktivieren, erneut aktivieren, Post-Typen prüfen. | Beide Aktivierungen laufen fehlerfrei; die CPTs flzibf_fortbildung und flzibf_anmeldung sind registriert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| IBF-02 | Fortbildung anlegen, deaktivieren/reaktivieren, Bestand und uninstall.php prüfen. | Fortbildung bleibt erhalten; uninstall.php trägt den WP_UNINSTALL_PLUGIN-Guard. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Admin-Seiten

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-03 | Anmeldungs-, Einstellungs- und Sync-Seite als Admin rendern; Capability-Prüfung als Subscriber testen. | Alle Seiten rendern nicht-leer; der Subscriber wird per wp_die abgewiesen. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Admin-Aktionen

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-04 | admin_post flzibf_csv_export ohne Nonce als Admin und als Subscriber aufrufen. | Beide Aufrufe werden abgewiesen (wp_die); keine CSV-Ausgabe. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Frontend

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-05 | Shortcode ohne POST-Kontext aufrufen. | Nicht-leere Ausgabe ohne Exception. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Frontend-Anmeldung

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-06 | Sichtbare Fortbildung anlegen; admin_post flzibf_anmeldung_submit mit gültigem Nonce und Daten aufrufen. | handle_submit_request liefert ok=true; eine Anmeldung (CPT) existiert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| IBF-07 | Drei POST-Varianten gegen handle_submit_request prüfen. | bad_nonce, honeypot bzw. not_found; jeweils keine Anmeldung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## REST/Sync

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-08 | rest_api_init auslösen; Routen zählen; hmac_permission ohne Signatur prüfen. | Drei flz/v1-Routen registriert; hmac_permission ohne gültige Signatur liefert false bzw. WP_Error. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
| IBF-09 | Flzibf_Sync_Core::guard_submit gegen formular_offen() prüfen. | Guard blockiert (wp_die) genau dann, wenn das Formular geschlossen ist; sonst No-Op. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Datenschutz

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-10 | Anmeldung mit synthetischer E-Mail speichern; Exporter und Eraser ausführen. | Exporter liefert Daten; Eraser löscht die Anmeldung und meldet done. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |

## Cron/Aufbewahrung

| ID | Prüfschritte | Erwartetes Ergebnis | Manuelles Ergebnis |
|---|---|---|---|
| IBF-11 | Flzibf_Service::daily_maintenance zweimal ausführen. | Beide Läufe liefern ok=true; keine Exception. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft |
