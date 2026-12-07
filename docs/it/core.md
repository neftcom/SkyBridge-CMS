# Nucleo — SkyBridge CMS

SkyBridge CMS è una piattaforma indipendente dal dominio. Veda è una delle possibili realizzazioni tematiche; ogni sito seleziona blocchi tecnici, moduli, modelli e parametri compatibili.

Il costruttore definisce strutture dei dati, relazioni, selezioni e posizionamenti. L’editor crea modelli e contenuti. Il visualizzatore è un sottosistema autonomo del nucleo per dati statici e dinamici autorizzati del database, del nucleo, dei blocchi tecnici, dei moduli e dei file. Può essere usato direttamente o integrato in modelli e posizionamenti. I formati generici e la loro elaborazione appartengono al nucleo, non alla biblioteca. Il visualizzatore universale e i gestori di formati aggiuntivi sono obiettivi di sviluppo e collaudo.

[Architettura](../architecture.md).

## Installazione e amministrazione

Verificare [l’ambiente](../runtime-dependencies.md) e preparare una radice separata e pulita con HTTPS valido e directory private protette. Usare il pacchetto verificato e `/install/` oppure `init-site.php`: lingua, nome, proprietario, origine e password via stdin. Creare solo le strutture vuote selezionate. Nuovo database: schema 69; non convertire né sovrascrivere database di sviluppo incompatibili. Il tema scelto definisce il profilo nella sezione setup di `template.json`; vengono installati solo i componenti e le strutture selezionati, senza contenuti dimostrativi. Accesso proprietario tramite `/vid/` o percorso configurato, sessione e fattore separati. La panoramica mostra versione, build, schema, strutture e manutenzione. Configurare lingua, domini, homepage, registrazione, password, file, moduli e connessioni.


Connessioni di rete (Impostazioni → Servizi): profili in uscita riutilizzabili per Telegram, MAX e fornitori IA integrati. Sono disponibili ambiente, diretto, HTTP CONNECT, HTTPS CONNECT e SOCKS5; il test senza token non conferma i webhook in ingresso. Vedi il [piano API mobile e calcoli sul server](../mobile-api.md).

## Strutture e contenuti

Nel costruttore scegliere notizie, forum, galleria o blog; riutilizzare o creare tipo e catalogo. Un contenuto può avere più posizionamenti senza duplicare il testo. UID di pagina e ID del blocco indipendenti. Campi e diritti comuni al tipo; selezione, layout e ACL locali al posizionamento. Pubblicare esplicitamente le bozze. La matrice applica politica del sito e modalità locali (`auto` eredita). Disabilitare non elimina valori o contenuti condivisi. Filtri pubblici su campi tipizzati visibili, ordinamento e paginazione nella stessa lettura autorizzata. Risposte rispettano gli antenati. Documento, traduzioni, cronologia e riferimenti ai media usano il writer comune con revisione; ripristino come nuova revisione e anteprima senza pubblicazione.

## Account, file e servizi

Gestire registrazione, conferma email, password e profilo nel conto comune. Diritti proprietario, sito, progetto, chat e posizionamento distinti. Blog/galleria personali mostrano materiali propri in un posizionamento autorizzato. Cartelle indipendenti dai progetti, permessi per gruppi, gestore comune con upload, media, versioni, cestino e ripristino. Copia crea un nuovo ID; hash condiviso non concede accesso. ACL verificate a ogni richiesta. Lo scheduler comune mantiene lease, pausa, annullamento, ricorrenza e ricevute; consegna incerta richiede risoluzione esplicita, non reinvio automatico. Verificare backup e checkpoint DB, ripristinare separatamente senza sovrascrivere il sito attivo. Il nucleo fornisce osservazioni; Site Diagnostics produce rapporti. IA facoltativa con permessi attuali. Editor comune e validazione HTML sul server; locali ru/en/de/fr/it/be con posizioni stabili, traduzioni dati nel DB.

## Profili di inserimento predefiniti

| Profilo | Titolo | Sommario | Testo |
|---|---|---|---|
| `news` | Obbligatorio | Obbligatorio | Obbligatorio |
| `forum` | Obbligatorio | Nascosto | Obbligatorio |
| `gallery` | Obbligatorio | Facoltativo | Facoltativo |
| `blog` | Obbligatorio | Facoltativo | Obbligatorio |


[Comandi](commands.md) · [Moduli](modules.md) · [Temi](templates.md) · [Architecture](../architecture.md) · [Development plan](../development-plan.md)

Applicazioni connesse: un account ordinario conferma il codice della propria applicazione, verifica i permessi di lettura e può revocare l’autorizzazione. Usare il sito HTTPS principale. Vedi [API mobile](../mobile-api.md).

Geometry 0.1.3: `polygon_topology` convalida i contorni e i fori dei poligoni piani e classifica i punti; `polygon_clip_slab` ritaglia i poligoni tra due limiti verticali preservando le componenti separate. Sono operazioni tipizzate interne, non API HTTP pubbliche. Vedere il [catalogo canonico](../en/core.md) e il [contratto](../core-service-blocks.md).
