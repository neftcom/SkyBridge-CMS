# Temi — SkyBridge CMS

## Selezionare e sviluppare un tema

`templates/base-minimal/` è il tema neutro, non un modulo. Registro `templates/themes.json`, contratto `system/core/theme-contract.php`. Copiare in checkout separato con nuovo ID, registrare e mantenere file, viste e componenti obbligatori di `template.json`. `files` associa percorsi/viste/campi, `variants` e `variant_files` le forme; `presentation-functions.json` è il catalogo comune. `common/chrome.php` cornice, `site/page.php` pagina, `site/search.php` ricerca, `account/` account, `blocks/` viste, `components/` input/media, `style.css` presentazione. File dei moduli in `templates/<theme>/modules/<id>/`. Niente SQL o autorizzazioni proprie nel tema; mantenere modelli autorizzati, HTML/URL/attributi sicuri e CSRF.

## Editor e applicazione

Nella struttura scegliere vista, campi, layout, variante, ordine, paginazione e modalità. Copiare l’aspetto con UID/token verificati, senza modificare dati o ACL. Editor tema: bozze private, revisione/hash, confronto e anteprima separata dal sito attivo. Conservare bundle locali e posizioni stabili di ids.json. Esportare review, verificare con theme-review.php e theme-stage.py, preparare candidato e ritorno separati. Nessun cambio live automatico. Testare tutte viste, form, profili, lingue, moduli attivi/disattivi/assenti e dimensioni 800×480, 1024×600, 1280×800, 360×800. CSP/Trusted Types, editor visuale completo e qualifica HTTPS previsti. Vedere [manuale inglese](../en/templates.md).

## Componenti attuali

| Componente |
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

| Raccolta | Dettaglio |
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

[Comandi](commands.md) · [Presentation catalogue](../../system/core/presentation-functions.json) · [Theme manifest](../../templates/base-minimal/template.json) · [Development plan](../development-plan.md)

## Manifesto di installazione e localizzazione

Il file unico `template.json` contiene la presentazione e il profilo di installazione nel formato 2. Il nucleo verifica le versioni esatte dei blocchi tematici, le versioni minime dei moduli, l'attivazione, gli indirizzi univoci e le traduzioni complete nelle sei lingue. I campi localizzabili sono autorizzati da `setup_localized_fields` del modulo; impostazioni tecniche e identificatori restano invariati. Le etichette dei file usano il dizionario del tema scelto. Le modifiche a un sito esistente richiedono verifica e conferma esplicita.
