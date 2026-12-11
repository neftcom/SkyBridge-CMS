# Moduli — SkyBridge CMS

| ID | Versione | Memoria | Schema | Gruppo | Scopo |
|---|---|---|---|---|---|
| `ai-chat` | `0.2.0-dev.13` | `sql` | 6 | `ai` | Chat ospite/account, citazioni, cronologia, IA/operatore autorizzato. |
| `astro-calculations` | `0.1.0-dev.49` | `sql` | 1 | `services` | Calcolo e archivio privato delle carte, metodi tradizionali e confronto. |
| `astro-calendar` | `0.1.0-dev.6` | `none` | 1 | `services` | Calendario lunare tipizzato, Panchang e mesi lunari. |
| `astro-horary` | `0.1.0-dev.12` | `none` | 1 | `services` | Carta del momento della domanda, governatori delle case e aspetti. |
| `astro-interpretation` | `0.1.0-dev.10` | `sql` | 1 | `ai` | Regole tradizionali versionate, valutazione approvata e spiegazione IA. |
| `astro-jyotish` | `0.1.0-dev.6` | `sql` | 1 | `services` | Carte divisionali di nascita, periodi dasha e forze planetarie. |
| `astro-natal` | `0.1.0-dev.10` | `sql` | 1 | `services` | Carta di nascita, matrice degli aspetti e calcoli personali. |
| `astro-prashna` | `0.1.0-dev.6` | `none` | 1 | `services` | Carta indiana della domanda, navamsha ed elementi lunari del panchang. |
| `avatars` | `0.1.0-dev.6` | `records` | 1 | `community` | Avatar grigi facoltativi, priorità al caricamento proprio, fallback neutro. |
| `contact-inbox` | `0.1.0-dev.7` | `records` | 1 | `services` | Richieste da moduli e ricevute, risoluzione esplicita della consegna incerta. |
| `feeds` | `0.2.0-dev.6` | `none` | 1 | `materials` | RSS e JSON Feed pubblici, impostazioni indipendenti. |
| `max` | `0.2.0-dev.3` | `records` | 1 | `services` | Pubblicazione MAX e sincronizzazione delle discussioni pubbliche tramite servizi comuni. |
| `news-digest` | `0.1.0-dev.10` | `records` | 1 | `materials` | Raccogliere fonti, filtrare, preparare e verificare bozze prima di pubblicare. |
| `payments` | `0.1.0-dev.2` | `sql` | 1 | `services` | Tariffe, prezzi confermati e ordini locali non pagati. |
| `site-diagnostics` | `0.2.0-dev.10` | `none` | 1 | `analytics` | Diagnostica riprendibile, PageSpeed pianificato, import Chromium/Lighthouse, traduzione IA, avvisi, report filtrati e cronologia. |
| `sitemap` | `0.2.0-dev.11` | `sql` | 1 | `indexing` | Mappa HTML/XML, invio e monitoraggio, osservazioni URL e IndexNow; niente report aggregati. |
| `telegram` | `0.2.0-dev.5` | `records` | 1 | `services` | Consegna Telegram e assistente con connessioni e ricevute comuni. |
| `text-library` | `0.1.0-dev.16` | `sql` | 6 | `materials` | Opere, testimoni manoscritti, sezioni annidate, edizioni e lettura parallela. |
| `veda` | `0.1.0-dev.52` | `none` | 1 | `services` | Punto di osservazione, composizione dei renderer e profili del terreno. |

## Installazione e utilizzo

Dal catalogo proprietario verificare ZIP indipendente, pin SHA-256, versione, schema e file. Disabilitare prima di sostituire/rimuovere, attivare separatamente; dati e diritti restano. Il nucleo funziona senza moduli opzionali. Sitemap: scegliere origine registrata e account verificati, controllare mappa, inviare e consultare osservazioni. Accettazione non significa indicizzazione. Site Diagnostics: avviare/mettere in pausa/riprendere scansione, leggere osservazioni salvate, esportare JSON/CSV senza nuove chiamate provider per il report. Messaggistica con connessioni comuni, consegna incerta da risolvere esplicitamente. News Digest prepara bozze da verificare; chat IA con compiti, posizionamento e permessi account espliciti. Feeds segue visibilità pubblica.

## Sviluppare un pacchetto

`modules/<id>/module.json`: JSON rigoroso, ID=directory, `api=1`, `schema_version`, `version` indipendente, `storage=records/sql/none`, `requires=[]`, un gruppo. `uses` dichiara servizi del nucleo; `permissions` non concede diritti. `api_operations`, `data_requests`, `provides_operations` ed export tipizzati UI/profilo/route/diagnostica seguono i validatori del nucleo. File e prefisso SQL propri, temi in `templates/<theme>/modules/<id>/`, niente tabelle o import PHP altrui. API, piano di lettura, ACL, CAS, scheduler e ricevute comuni. Niente rete in transazioni di scrittura; PHP installato è codice di deploy fidato. DDL completa corrente e aggiornamenti pubblicati verificati secondo [contratto ZIP](../module-package-layout.md). Esempio nel [manuale inglese](../en/modules.md). Capacità: search, public_addresses, media, backup, ai, presentation. Test per assenza, disattivazione, revoca, schema, ZIP, ripristino, browser e API reali.

## Riferimento dei moduli e blocchi

[Moduli](../modules-reference.md) · [Blocchi di presentazione](../presentation-reference.md) · [Veda](../veda-integration.md) · [Localizzazione dei vendor](../vendor-localization.md)

[Comandi](commands.md) · [Module package contract](../module-package-layout.md) · [Vendor contract](../vendor-package-contract.md)
