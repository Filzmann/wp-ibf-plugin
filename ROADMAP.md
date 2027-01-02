# Roadmap – flz_ibf_anmeldung

## Aktueller Stand (Übernahmephase 5, release_gate=ready)

- Fachlicher Stand: alle Spezifikationspunkte umgesetzt, inkl.
  Aufbewahrungsfrist mit automatischem DSGVO-Löschlauf (täglich über den
  gemeinsamen Cron-Hook `flz_ibf_erinnerung_cron` →
  `Flz_Ibf_Service::daily_maintenance()`; Protokoll ohne Personendaten auf
  der Anmeldeseite). Plugin-Header auf Zielbetrieb angepasst (Name
  „IBF-Anmeldung“, Author „ambulante dienste e.V.“, keine Fremdbezüge).
- Quality-Rollout abgeschlossen: `adoption_phase=5`, `commit_gate`,
  `ci_gate`, `php_gate`, `js_gate` = `enforced`; PHP-Baseline 8,62 %,
  JS-Baseline 94,82 % (c8). Remote-Nachweise: PR #1 und `main`-Run
  `53296065607` (Merge-Commit `71241a4`) grün.
- Acceptance: `check-acceptance --only flz_ibf_anmeldung` 11/11 OK in DDEV
  (IBF-01…IBF-11); `acceptance=accepted`.
- Release-Artefakt: bytegleicher Bau + SHA-256 (`cdf3e883…`) via
  `scripts/build-release`/`verify-component-release`; Installation,
  Upgrade (force), Deaktivierung und Uninstall/Rückbau aus dem exakten ZIP
  in sauberer DDEV-WP-Testkopie bestanden; `release_archive=enforced`.
- `release_gate=ready`. Tag/Push/Publizieren/Deploy bleiben separate
  Freigaben.

## Nächste Schritte

1. Produktive Auslieferung erst nach eigener Freigabe (Tag, wordpress.org,
   Staging/Production bleiben getrennte Gates).
2. PHP-Line-Coverage von 8,62 % Richtung Ziel 85 % mit echten
   Integrationstests ausbauen; JS-Baseline 94,82 % halten.
