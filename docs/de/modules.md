# Module — SkyBridge CMS

| ID | Version | Speicher | Schema | Gruppe | Zweck |
|---|---|---|---|---|---|
| `ai-chat` | `0.2.0-dev.13` | `sql` | 6 | `ai` | Gast-/Kontochat, Zitate, Verlauf, KI/Betreuer mit Freigabe. |
| `astro-calculations` | `0.1.0-dev.49` | `sql` | 1 | `services` | Private Kartenberechnung, Archiv, traditionelle Methoden und Vergleich. |
| `astro-calendar` | `0.1.0-dev.6` | `none` | 1 | `services` | Typisierter Mondkalender, Panchang und Mondmonate. |
| `astro-horary` | `0.1.0-dev.12` | `none` | 1 | `services` | Horoskop für den Fragezeitpunkt mit Hausherrschern und ihren Aspekten. |
| `astro-interpretation` | `0.1.0-dev.10` | `sql` | 1 | `ai` | Versionierte traditionelle Regeln, geprüfte Auswertung und KI-Erklärung. |
| `astro-jyotish` | `0.1.0-dev.6` | `sql` | 1 | `services` | Geburtsteilungskarten, Dasha-Perioden und Planetenstärken. |
| `astro-natal` | `0.1.0-dev.10` | `sql` | 1 | `services` | Geburtshoroskop, Aspektmatrix und persönliche Berechnungen. |
| `astro-prashna` | `0.1.0-dev.6` | `none` | 1 | `services` | Indisches Fragenhoroskop, Navamsa und lunare Panchanga-Elemente. |
| `avatars` | `0.1.0-dev.6` | `records` | 1 | `community` | Optionale graue Avatare, eigener Upload hat Vorrang, neutraler Ersatz. |
| `contact-inbox` | `0.1.0-dev.7` | `records` | 1 | `services` | Formularanfragen und Zustellbelege; unklare Zustellung manuell klären. |
| `feeds` | `0.2.0-dev.6` | `none` | 1 | `materials` | RSS und JSON Feed öffentlicher Platzierungen, getrennte Einstellungen. |
| `max` | `0.2.0-dev.3` | `records` | 1 | `services` | MAX-Publikation und Synchronisierung öffentlicher Diskussionen über gemeinsame Dienste. |
| `news-digest` | `0.1.0-dev.10` | `records` | 1 | `materials` | Quellen sammeln, filtern, Entwürfe prüfen und ausdrücklich veröffentlichen. |
| `payments` | `0.1.0-dev.2` | `sql` | 1 | `services` | Diensttarife, bestätigte Preisbedingungen und lokale unbezahlte Bestellungen. |
| `site-diagnostics` | `0.2.0-dev.10` | `none` | 1 | `analytics` | Fortsetzbare Diagnose, geplantes PageSpeed, Chromium/Lighthouse-Import, KI-Übersetzung, Meldungen, gefilterte Berichte und Verlauf. |
| `sitemap` | `0.2.0-dev.11` | `sql` | 1 | `indexing` | HTML/XML-Sitemap, Suchmaschinenübermittlung und -beobachtung, IndexNow; keine Gesamtberichte. |
| `telegram` | `0.2.0-dev.5` | `records` | 1 | `services` | Telegram-Zustellung und Assistent über gemeinsame Verbindungen/Belege. |
| `text-library` | `0.1.0-dev.16` | `sql` | 6 | `materials` | Werke, Handschriften, Abschnittsbäume, Editionen und Parallellektüre. |
| `veda` | `0.1.0-dev.50` | `none` | 1 | `services` | Beobachtungsort, Renderer-Komposition und Geländeprofile. |

## Installation und Bedienung

Im Modul-Katalog des Eigentümers ein geprüftes ZIP wählen, unabhängigen SHA-256-Pin, Version, Schema und Dateien prüfen. Vor Austausch/Entfernung deaktivieren, danach ausdrücklich aktivieren. Daten und Rechte bleiben erhalten. Kernfunktionen arbeiten ohne optionale Module. Sitemap: registrierte Origin und bestätigte Suchmaschinenkonten wählen, Karte prüfen, übermitteln und Beobachtungen auswerten. Annahme ist keine Indexierung. Site Diagnostics: Crawl starten/pausieren/fortsetzen, gespeicherte Beobachtungen prüfen und JSON/CSV exportieren; keine erneuten Provideraufrufe nur für Berichte. Messaging nutzt gemeinsame Verbindungen, unklare Zustellung muss geklärt werden. News Digest erstellt geprüfte Entwürfe; KI-Chat benötigt zugelassene Aufgaben/Platzierung und explizite Kontofreigaben. Feeds folgen öffentlicher Sichtbarkeit.

## Paket entwickeln

`modules/<id>/module.json`: striktes JSON, ID=Verzeichnis, `api=1`, `schema_version`, eigene `version`, `storage=records/sql/none`, `requires=[]`, genau eine Gruppe. `uses` nennt nur Kerndienste, `permissions` sind Deklarationen, keine Grants. `api_operations`, `data_requests`, `provides_operations` und typisierte UI-/Profil-/Routen-/Diagnoseexporte folgen dem Kernvalidator. Eigene Dateien und SQL-Präfix, Vorlage unter `templates/<theme>/modules/<id>/`, niemals fremde Tabellen oder PHP-Imports. Gemeinsamer API-Aufruf, Read-Plan, ACL, CAS, Scheduler und Quittungen. Kein Netzwerk in Schreibtransaktionen; PHP-Paket ist vertrauenswürdiger Deploy-Code. Vollständige aktuelle DDL und geprüfte veröffentlichte Updates nach [ZIP-Vertrag](../module-package-layout.md). Details und Manifestbeispiel im [englischen Handbuch](../en/modules.md). Fähigkeiten: search, public_addresses, media, backup, ai, presentation. Tests für deaktiviert/fehlend, Widerruf, Schema, ZIP, Wiederherstellung, Browser und echte APIs.

## Modul- und Ausgabereferenz

[Module](../modules-reference.md) · [Ausgabeblöcke](../presentation-reference.md) · [Veda](../veda-integration.md) · [Vendor-Lokalisierung](../vendor-localization.md)

[Befehle](commands.md) · [Module package contract](../module-package-layout.md) · [Vendor contract](../vendor-package-contract.md)
