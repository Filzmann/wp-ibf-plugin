=== IBF-Anmeldung ===
Contributors: ambulante-dienste-ev
Tags: training, registration, waitlist, internal, events
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Interne betriebliche Fortbildungen verwalten mit öffentlicher Anmeldung, Warteliste und Auswahlmodus — ohne externe Dienste, ohne Composer.

== Beschreibung ==

IBF-Anmeldung verwaltet interne Fortbildungen (Custom Post Type `ibf_fortbildung`) mit frei konfigurierbaren Anmeldefeldern, Datum/Uhrzeit, Ort, Zielgruppe, Anmeldefrist und Kapazität.

Teilnehmende melden sich ohne Login über den Shortcode `[ibf_anmeldung]` oder den Gutenberg-Block `flz-ibf/anmeldung` an; in der Einzelansicht der Fortbildung erscheint das Formular automatisch, sobald der Kurs sichtbar ist. Während der Anmeldung wird kein Sitzplatzlimit durchgesetzt; das Formular schließt automatisch an der Anmeldefrist. Doppelte Anmeldungen mit derselben E-Mail-Adresse werden pro Kurs verhindert, eine Bestätigungs-E-Mail geht automatisch raus, die Abmeldung erfolgt über einen token-gesicherten Link.

Die Verwaltung (Capability `ibf_verwaltung`) sieht eine sortier- und filterbare Tabelle aller Anmeldungen pro Kurs mit Massenaktionen, Kapazitätsanzeige und CSV-Export. Jede Anmeldung kann eine interne Notiz mit Tags tragen (z. B. „mehrfach teilgenommen“); bei Fokus auf das Feld stehen die Tags als Badges zur Verfügung, und die Tabelle lässt sich nach Notiz-Tags filtern und sortieren. Nach der Anmeldefrist (Auswahlmodus) können Anmeldungen bis zur Kapazitätsgrenze bestätigt werden; weitere Bestätigungen werden abgelehnt und die übrigen Anmeldungen wandern auf die Warteliste. Meldet sich eine bestätigte Person ab, wird die älteste Wartelisten-Anmeldung vorgeschlagen und benachrichtigt.

Alle Daten bleiben auf dem eigenen Server; E-Mails werden über die WordPress-eigene Mailfunktion mit konfigurierbarem Absender verschickt.

== Installation ==

1. Plugin installieren und aktivieren (legt die Rolle `ibf_verwalter` mit der Capability `ibf_verwaltung` an).
2. Unter „Fortbildungen“ Kurse anlegen und die Anmeldefelder konfigurieren.
3. Shortcode `[ibf_anmeldung]` oder Block `flz-ibf/anmeldung` auf einer Seite einfügen.
4. Den E-Mail-Absender unter „IBF-Einstellungen“ konfigurieren.

== Screenshots ==

1. Fortbildungen im Backoffice (screenshot-1.png)
2. Anmeldungen im Backoffice (screenshot-2.png)
3. Einstellungen (screenshot-3.png)
4. Öffentliches Anmeldeformular (screenshot-4.png)
