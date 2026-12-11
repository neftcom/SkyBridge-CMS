# Vorlagen — SkyBridge CMS

## Vorlage auswählen und entwickeln

`templates/base-minimal/` ist das neutrale Theme, kein Modul. Registrierung: `templates/themes.json`, Vertrag: `system/core/theme-contract.php`. In separatem Checkout unter neuer ID kopieren, registrieren und erforderliche Dateien, Ansichten und Komponenten aus `template.json` behalten. `files` bindet Pfad, Ansichten/Felder, `variants` und `variant_files` die Formen; `presentation-functions.json` ist der gemeinsame Katalog. `common/chrome.php` Rahmen, `site/page.php` Seite, `site/search.php` Suche, `account/` Konto, `blocks/` Ausgaben, `components/` Eingaben/Medien, `style.css` Darstellung. Module liefern eigene Dateien in `templates/<theme>/modules/<id>/`. Keine eigenen SQL-Abfragen oder Rechte im Theme; autorisierte Modelle, sichere HTML-/URL-/Attributausgabe und CSRF erhalten.

## Editor und Anwendung

Im Struktur-Editor Ansicht, Felder, Layout, Variante, Sortierung, Seiten und Funktionsmodi wählen. Layoutübernahme mit geprüfter UID/Token, keine Daten-/ACL-Kopie. Theme-Editor speichert private Entwürfe mit Revision/Hash, Vergleich und Vorschau getrennt von Live-Site. Vollständiges locales-Bündel mit stabilen ids.json-Positionen erhalten. Review exportieren, mit theme-review.php und theme-stage.py prüfen und getrennten Kandidaten/Rückweg vorbereiten. Kein automatischer Live-Wechsel. Alle Ansichten, Formulare, Profile, Modulzustände, Sprachen und vier Bildschirmgrößen 800×480, 1024×600, 1280×800, 360×800 testen. CSP/Trusted Types, vollständiger visueller Editor und HTTPS-Qualifikation bleiben geplant. Details im [englischen Handbuch](../en/templates.md).

## Aktuelle Komponenten

| Komponente |
|---|
| components/astrology-aspect-picker.php |
| components/birth-chart-form.php |
| components/birth-chart-history.php |
| components/field-control.php |
| components/file-upload.php |
| components/media-picker.php |
| components/photo-dialog.php |
| components/typed-form-fields.php |
| components/wysiwyg.php |
| components/icons/avatar-neutral.svg |
| components/icons/channels.svg |
| components/icons/play.svg |
| components/icons/site.svg |

| Sammlung | Detailansicht |
|---|---|
| `list` | `article-detail` |
| `cards` | `catalog-detail` |
| `table` | `record-detail` |
| `feed` | `article-detail` |
| `forum` | `forum-topic` |
| `gallery` | `gallery-photo` |
| `blog` | `article-detail` |
| `directory` | `catalog-detail` |
| `documents` | `record-detail` |
| `catalog` | `catalog-detail` |
| `agenda` | `event-detail` |

[Befehle](commands.md) · [Presentation catalogue](../../system/core/presentation-functions.json) · [Theme manifest](../../templates/base-minimal/template.json) · [Development plan](../development-plan.md)

## Installationsmanifest und Lokalisierung

Die einheitliche `template.json` enthält die Darstellung und das Installationsprofil im Format 2. Der Kern prüft die exakten Versionen thematischer Blöcke, Mindestversionen der Module, Aktivierung, eindeutige Adressen und vollständige Übersetzungen in sechs Sprachen. Lokalisierbare Platzierungsfelder werden durch `setup_localized_fields` des Moduls zugelassen; technische Einstellungen und Ressourcenkennungen bleiben unverändert. Dateibeschriftungen verwenden das Wörterbuch der gewählten Vorlage. Änderungen an einer bestehenden Website erfordern Prüfung und ausdrückliche Bestätigung.
