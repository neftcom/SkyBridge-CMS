# Thèmes — SkyBridge CMS

## Sélectionner et développer un thème

`templates/base-minimal/` est le thème neutre, pas un module. Registre `templates/themes.json`, contrat `system/core/theme-contract.php`. Copier dans un checkout séparé sous un nouvel ID, enregistrer et conserver les fichiers, vues et composants requis de `template.json`. `files` relie chemins/vues/champs, `variants` et `variant_files` les formes ; `presentation-functions.json` est le catalogue commun. `common/chrome.php` cadre, `site/page.php` page, `site/search.php` recherche, `account/` compte, `blocks/` vues, `components/` champs/médias, `style.css` présentation. Fichiers de module dans `templates/<theme>/modules/<id>/`. Pas de SQL ou droits propres dans le thème ; modèles autorisés, HTML/URL/attributs sûrs et CSRF.

## Éditeur et application

Dans la structure choisir vue, champs, disposition, variante, ordre, pagination et modes. Copier apparence par UID/token vérifiés, sans changer données/ACL. Éditeur de thème : brouillons privés, révision/hash, comparaison et aperçu hors site actif. Conserver le bundle locales et positions stables de ids.json. Exporter review, vérifier via theme-review.php et theme-stage.py, préparer candidat et retour distincts. Pas de bascule automatique. Tester toutes vues, formulaires, profils, langues, modules activés/désactivés/absents et dimensions 800×480, 1024×600, 1280×800, 360×800. CSP/Trusted Types, éditeur visuel complet et qualification HTTPS restent à réaliser. Voir [référence anglaise](../en/templates.md).

## Composants actuels

| Composant |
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

| Collection | Détail |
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

[Commandes](commands.md) · [Presentation catalogue](../../system/core/presentation-functions.json) · [Theme manifest](../../templates/base-minimal/template.json) · [Development plan](../development-plan.md)

## Manifeste d'installation et localisation

Le fichier unique `template.json` contient la présentation et le profil d'installation au format 2. Le noyau vérifie les versions exactes des blocs thématiques, les versions minimales des modules, leur activation, l'unicité des adresses et les traductions complètes dans les six langues. Les champs localisables sont autorisés par `setup_localized_fields` du module; les paramètres techniques et identifiants restent inchangés. Les libellés de fichiers proviennent du dictionnaire du thème choisi. Toute modification d'un site existant nécessite une vérification et une confirmation explicite.
