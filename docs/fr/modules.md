# Modules — SkyBridge CMS

| ID | Version | Stockage | Schéma | Groupe | Utilité |
|---|---|---|---|---|---|
| `ai-chat` | `0.2.0-dev.13` | `sql` | 6 | `ai` | Chat invité/compte, citations, historique, IA/opérateur autorisé. |
| `astro-calculations` | `0.1.0-dev.49` | `sql` | 1 | `services` | Calcul et archive privée des cartes, méthodes traditionnelles et comparaison. |
| `astro-calendar` | `0.1.0-dev.6` | `none` | 1 | `services` | Calendrier lunaire typé, Panchang et mois lunaires. |
| `astro-horary` | `0.1.0-dev.12` | `none` | 1 | `services` | Carte du moment de la question, maîtres des maisons et aspects. |
| `astro-interpretation` | `0.1.0-dev.10` | `sql` | 1 | `ai` | Règles traditionnelles versionnées, évaluation approuvée et explication IA. |
| `astro-jyotish` | `0.1.0-dev.6` | `sql` | 1 | `services` | Cartes divisionnaires de naissance, périodes des dashas et forces planétaires. |
| `astro-natal` | `0.1.0-dev.10` | `sql` | 1 | `services` | Thème de naissance, matrice des aspects et calculs personnels. |
| `astro-prashna` | `0.1.0-dev.6` | `none` | 1 | `services` | Carte indienne de la question, navamsha et éléments lunaires du panchang. |
| `avatars` | `0.1.0-dev.6` | `records` | 1 | `community` | Avatars gris facultatifs, priorité au fichier propre, défaut neutre. |
| `contact-inbox` | `0.1.0-dev.7` | `records` | 1 | `services` | Demandes de formulaire et reçus de livraison, résolution explicite des cas incertains. |
| `feeds` | `0.2.0-dev.6` | `none` | 1 | `materials` | RSS et JSON Feed publics, réglages indépendants. |
| `max` | `0.2.0-dev.3` | `records` | 1 | `services` | Publication MAX et synchronisation des discussions publiques via les services communs. |
| `news-digest` | `0.1.0-dev.10` | `records` | 1 | `materials` | Collecter les sources, filtrer, préparer et valider les brouillons avant publication. |
| `payments` | `0.1.0-dev.2` | `sql` | 1 | `services` | Tarifs, prix confirmés et commandes locales non payées. |
| `site-diagnostics` | `0.2.0-dev.10` | `none` | 1 | `analytics` | Diagnostic reprenable, PageSpeed planifié, import Chromium/Lighthouse, traduction IA, alertes, rapports filtrés et historique. |
| `sitemap` | `0.2.0-dev.11` | `sql` | 1 | `indexing` | Plan HTML/XML, envoi et suivi des moteurs, observations URL et IndexNow ; pas de rapports globaux. |
| `telegram` | `0.2.0-dev.5` | `records` | 1 | `services` | Livraison Telegram et assistant via connexions et reçus communs. |
| `text-library` | `0.1.0-dev.16` | `sql` | 6 | `materials` | Œuvres, témoins manuscrits, sections imbriquées, éditions et lecture parallèle. |
| `veda` | `0.1.0-dev.49` | `none` | 1 | `services` | Point d’observation, composition des rendus et profils de terrain. |

## Installation et utilisation

Dans le catalogue propriétaire, vérifier ZIP indépendant, pin SHA-256, version, schéma et fichiers. Désactiver avant remplacement ou retrait, activer séparément ; données et droits conservés. Le noyau fonctionne sans modules facultatifs. Sitemap : choisir origine enregistrée et comptes vérifiés, contrôler carte, envoyer et observer. Acceptation ne signifie pas indexation. Site Diagnostics : démarrer/pauser/reprendre exploration, consulter observations enregistrées, exporter JSON/CSV sans nouvel appel fournisseur pour le rapport. Messagerie par connexions communes, livraison incertaine à résoudre explicitement. News Digest prépare des brouillons contrôlés ; chat IA avec tâches, emplacement et autorisations de compte explicites. Feeds suit visibilité publique.

## Développer un paquet

`modules/<id>/module.json` : JSON strict, ID=répertoire, `api=1`, `schema_version`, `version` indépendante, `storage=records/sql/none`, `requires=[]`, un seul groupe. `uses` déclare services du noyau ; `permissions` ne donne aucun droit. `api_operations`, `data_requests`, `provides_operations`, exports UI/profil/routes/diagnostic typés suivent les validateurs du noyau. Fichiers et préfixe SQL propres, thèmes dans `templates/<theme>/modules/<id>/`, jamais tables/imports PHP d’un autre module. API, plan de lecture, ACL, CAS, planificateur et reçus communs. Pas d’I/O réseau en transaction d’écriture ; PHP installé est code de déploiement de confiance. DDL complète actuelle et mises à jour publiées vérifiées selon [contrat ZIP](../module-package-layout.md). Exemple et détails dans le [manuel anglais](../en/modules.md). Capacités : search, public_addresses, media, backup, ai, presentation. Tester absence, désactivation, révocation, schéma, ZIP, restauration, navigateur et API réelle.

## Référence des modules et blocs

[Modules](../modules-reference.md) · [Blocs de présentation](../presentation-reference.md) · [Veda](../veda-integration.md) · [Localisation des bibliothèques](../vendor-localization.md)

[Commandes](commands.md) · [Module package contract](../module-package-layout.md) · [Vendor contract](../vendor-package-contract.md)
