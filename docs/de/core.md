# Kern — SkyBridge CMS

SkyBridge CMS ist eine themenunabhängige Plattform. Veda ist eine von vielen möglichen Implementierungen; andere Sites wählen eigene kompatible technische Blöcke, Module, Vorlagen und Einstellungen.

Der Konstruktor definiert Datenstrukturen, Beziehungen, Auswahl und Platzierung. Der Editor erstellt Vorlagen und redaktionelle Inhalte. Der Visualisierer ist ein eigenständiges Kernsystem für autorisierte statische und dynamische Daten aus Datenbank, Kern, technischen Blöcken, Modulen und Dateien. Er ist unabhängig nutzbar oder in Vorlagen und Platzierungen integrierbar. Allgemeine Dateiformate und deren Verarbeitung gehören zum Kern, nicht zur Bibliothek. Der universelle Visualisierer und zusätzliche Formathandler sind Entwicklungs- und Abnahmeziele.

[Architektur](../architecture.md).

## Installation und Verwaltung

Prüfen Sie die [Laufzeit](../runtime-dependencies.md). Verwenden Sie einen sauberen getrennten Site-Stamm mit gültigem HTTPS, geschützten Datenverzeichnissen und geprüftem Installer. Im Assistenten `/install/` oder per `init-site.php` Sprache, Name, Betreiber, Origin und Passwort (stdin) festlegen; nur gewählte leere Strukturen anlegen. Neue Datenbank: Schema 69. Inkompatible Entwicklungsdaten weder überschreiben noch konvertieren. Die gewählte Vorlage enthält im Abschnitt setup ihrer `template.json` das Installationsprofil; nur ausgewählte Komponenten und Strukturen werden ohne Demo-Inhalte eingerichtet. Eigentümer-Anmeldung standardmäßig `/vid/` oder konfigurierter Pfad mit separater Sitzung/Faktor. Übersicht zeigt Version, Build, Schema, Strukturen und Wartung. Einstellungen für Sprache, Domains, Startseite, Registrierung, Passwort, Dateien, Module und Verbindungen verwenden.


Netzwerkverbindungen (Einstellungen → Dienste): wiederverwendbare ausgehende Profile für Telegram, MAX und integrierte KI-Anbieter. Umgebung, Direktverbindung, HTTP CONNECT, HTTPS CONNECT und SOCKS5 werden unterstützt; der tokenfreie Test bestätigt keine eingehenden Webhooks. Siehe [Plan für mobile API und Serverberechnungen](../mobile-api.md).

## Strukturen und Inhalte

Im Konstruktor Nachrichten, Forum, Galerie oder Blog wählen und Typ/Katalog neu erstellen oder wiederverwenden. Eine Material-ID kann mehrere Platzierungen haben; Seiten-UID und Block-ID bleiben unabhängig. Gemeinsame Felder und Rechte am Typ, Auswahl, Layout und lokale Rechte an der Platzierung. Entwurf erst ausdrücklich veröffentlichen. Die Funktionsmatrix verknüpft Site-Regeln und lokale Einstellungen (`auto` erbt). Sperren oder Abschalten löscht keine Werte oder gemeinsam genutzten Inhalte. Typisierte öffentliche Filter prüfen aktuelle Sichtbarkeit; Seitenzählung und Sortierung erfolgen im selben autorisierten Zugriff. Antworten respektieren Vorfahren. Revision, Dokument, Übersetzung, Verlauf und Medienreferenzen nutzen gemeinsame Writer; Wiederherstellung erzeugt eine neue Revision, Vorschau veröffentlicht nichts.

## Konten, Dateien und Dienste

Registrierung, E-Mail-Bestätigung, Passwort und Profil über das gemeinsame Konto verwalten. Betreiber-, Site-, Projekt-, Chat- und Platzierungsrechte bleiben getrennt. Persönlicher Blog/Galerie zeigt eigene Materialien in erlaubter Platzierung. Gruppen erhalten gezielte Rechte; persönliche Ordner benötigen kein Projekt. Gemeinsamer Dateimanager für Uploads, Medien, Versionen, Papierkorb und Wiederherstellung. Kopie erhält neue ID; gemeinsamer Hash ist keine Berechtigung. Rechte bei jedem Zugriff neu prüfen. Aufgaben, Lease, Pause, Abbruch, Wiederholung und Quittungen nutzen den gemeinsamen Scheduler; unklare externe Zustellung nicht automatisch wiederholen. Sicherungen und DB-Checkpoints prüfen und getrennt wiederherstellen, nicht über die laufende Site schreiben. Kern liefert Diagnosedaten; Site Diagnostics erstellt Berichte. KI bleibt optional, mit aktuellen Berechtigungen. Der gemeinsame Editor validiert HTML serverseitig. Lokalisierung ru/en/de/fr/it/be mit stabilen Wörterbuchpositionen, Inhaltsübersetzungen in der DB.

## Standard-Eingabeprofile

| Profil | Titel | Zusammenfassung | Text |
|---|---|---|---|
| `news` | Pflicht | Pflicht | Pflicht |
| `forum` | Pflicht | Ausgeblendet | Pflicht |
| `gallery` | Pflicht | Optional | Optional |
| `blog` | Pflicht | Optional | Pflicht |


[Befehle](commands.md) · [Module](modules.md) · [Vorlagen](templates.md) · [Architecture](../architecture.md) · [Development plan](../development-plan.md)

Verbundene Anwendungen: Ein normales Konto bestätigt den Code der eigenen Anwendung, prüft die Leserechte und kann die Freigabe widerrufen. Nur die primäre HTTPS-Website verwenden. Siehe [mobile API](../mobile-api.md).

Geometry 0.1.3: `polygon_topology` prüft Außen- und Innenringe ebener Polygone und klassifiziert Punkte; `polygon_clip_slab` schneidet Polygone zwischen zwei vertikalen Grenzen unter Erhalt getrennter Komponenten. Dies sind interne typisierte Operationen, keine öffentliche HTTP-API. Siehe [kanonischen Katalog](../en/core.md) und [Vertrag](../core-service-blocks.md).
