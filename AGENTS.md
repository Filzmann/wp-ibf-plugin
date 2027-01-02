# Regeln für flzibf_anmeldung

Dieses Repository enthält ausschließlich das Plugin `flzibf_anmeldung`
(IBF-Anmeldung: Verwaltung innerbetrieblicher Fortbildungen mit öffentlicher
Anmeldung, Warteliste und Auswahlmodus). Quellcode wird hier bearbeitet und in
WordPress nur per Symlink bereitgestellt. Core, fremde Erweiterungen, Uploads,
Secrets und produktive Konfiguration bleiben außerhalb des Scopes.

Das Plugin ist bewusst ohne Composer-Abhängigkeiten und ohne externe Dienste
gebaut. Die Shared-Libraries `flz_db_objects` und `flz_ui_components` werden
als vendored Kopien unter `lib/` mitgeführt (kanonische Quellen:
`repositories/flz_db_objects` und `repositories/flz_ui_components`; Sync über
`scripts/sync-vendored-libs`, Drift-Check über `--check`). `lib/loader.php` lädt
sie nur, wenn nicht bereits eine andere Kopie aktiv ist; beim Boot wird die
Mindestversion geprüft und bei Fehlen ein Admin-Hinweis gezeigt. Ein
`Requires Plugins`-Header wird bewusst nicht gesetzt. Darüber hinaus gelten
ausschließlich WordPress-Kern-APIs (Custom Post Types, Post-Meta, Options,
Settings API, wp_mail, WP_List_Table, Shortcodes und Block API).
Alle Daten bleiben auf dem eigenen Server. Anmeldungen sind personenbezogene
Daten (Name, E-Mail, Zusatzangaben); sie werden minimiert, zweckgebunden und
über die WordPress-Privacy-APIs (Exporter/Eraser) mit Löschpfad verarbeitet.

Schreibende Requests brauchen Capability-Prüfung (`flzibf_verwaltung`) und Nonce;
das öffentliche Anmeldeformular arbeitet mit Nonce, Honeypot, Throttling und
serverseitiger Validierung. Ausgaben werden kontextbezogen escaped, SQL läuft
über `$wpdb->prepare()` beziehungsweise WP_Query-Meta-Abfragen. Secrets
(Abmeldetoken) dürfen nicht in Logs oder Mails gelangen.

Jede Verhaltensänderung braucht zuerst einen fokussierten Smoke-Test unter
`tests/` (plain PHP, ohne Composer), der über `./scripts/check-fast` läuft.
Mindestens `./scripts/check-fast` ausführen und fehlende WordPress-Integration
(DDEV) benennen. Keine Commits, Pushes oder Deployments ohne ausdrückliche
Freigabe; nie `git add .` verwenden.

## Commit-, Coverage- und Release-Gates

- Der aktuelle Übernahmestand ist Phase 5: CI-, PHP- und JavaScript-Coverage
  sind remote geprüft und `enforced` (PHP-Baseline 8,62 Prozent, JS-Baseline
  94,82 Prozent); die manuelle Abnahme ist `accepted` und das Release-Gate
  `ready` (`config/quality-gates.tsv` im Parent-Workspace). Tag, Push,
  Publizieren und Deploy bleiben separate Freigaben.
- Vor jedem normalen Commit sind Status, Diff-Statistik und vollständige
  Dateiliste zu zeigen; fokussierte Tests und `./scripts/check-fast` müssen grün
  sein. Dateien werden einzeln gestaged; `git add .` bleibt verboten.
- PHP-Line-Coverage-Ziel für neuen Code: 85 Prozent; die PHP-Baseline ist
  gemessen (8,62 Prozent) und als No-Regression-Ratsche `enforced`, ebenso die
  JS-Baseline (94,82 Prozent). Sicherheitsinvarianten (Capability, Nonce,
  Token, Dubletten, Kapazität) müssen unabhängig von der Quote vollständig
  abgedeckt sein.
- `docs/manual-acceptance.md` ist das verbindliche Abnahmeprotokoll; ein
  Release braucht además ein reproduzierbares Ein-Wurzel-Archiv über
  `scripts/build-release` (kanonischer Workspace-Builder).
- Bauen, Signieren, Taggen, Pushen, Publizieren und Deployen bleiben getrennte,
  ausdrücklich zu autorisierende Aktionen.

<!-- COMPONENT-AGENTS-GOVERNANCE:START -->
## Parent-Governance-Vertrag: 1

- Die für dieses Komponenten-Repository anwendbaren Regeln des
  Parent-Workspaces sind verbindlich. Dazu gehören insbesondere gemeinsame
  Architektur-, Sicherheits-, Plugin- und Theme-Verträge,
  Repositorygrenzen sowie Workspace-, Quality-, Delivery- und Release-Gates.
- Diese lokale `AGENTS.md` und die lokalen Skills bleiben die vollständige,
  ohne Parent-Checkout arbeitsfähige Repository-Steuerung. Die anwendbaren
  Parent-Regeln werden dafür hier oder in den lokalen Skills mitgeführt.
- Vor Arbeit an der Komponente ist der lokale Skill
  `work-in-wordpress-extension` zu verwenden. Für beobachtbare Änderungen
  gilt zusätzlich der lokale Skill `test-driven-wordpress-change`.
- Repository-lokale Regeln dürfen Parent-Verträge konkretisieren und
  verschärfen, aber nicht abschwächen oder umgehen.
- Bei einem Widerspruch gilt bis zur Klärung die strengere Regel. Die Arbeit
  stoppt, bis die kanonische Quelle bestimmt, die Regelprojektionen
  synchronisiert und eine erforderliche Entscheidung dokumentiert ist.
- Ist der Parent-Workspace nicht verfügbar, bleibt die lokale Steuerung
  wirksam. Vor Cross-Component-, Release- oder Delivery-Arbeit muss ein
  vermuteter neuerer Parent-Stand oder eine Regelungslücke zuerst gegen den
  Parent geprüft werden.
<!-- COMPONENT-AGENTS-GOVERNANCE:END -->
