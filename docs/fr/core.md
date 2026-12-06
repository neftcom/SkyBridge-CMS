# Noyau — SkyBridge CMS

## Installation et administration

Vérifier [l’environnement](../runtime-dependencies.md), préparer une racine de site séparée et propre avec HTTPS valide et répertoires privés protégés. Utiliser le paquet vérifié et `/install/` ou `init-site.php` : langue, nom, propriétaire, origine et mot de passe via stdin. Ne créer que les structures vides choisies. Nouvelle base : schéma 65 ; ne pas convertir ni écraser une base de développement incompatible. Le thème choisi définit son profil dans la section setup de `template.json` ; seuls les composants et structures sélectionnés sont installés, sans contenu de démonstration. Connexion propriétaire par `/vid/` ou route configurée, avec session et facteur distincts. Le tableau de bord affiche version, build, schéma, structures et maintenance. Régler langue, domaines, accueil, inscription, mots de passe, fichiers, modules et connexions.


Connexions réseau (Paramètres → Services) : profils sortants réutilisables pour Telegram, MAX et les fournisseurs IA intégrés. Environnement, direct, HTTP CONNECT, HTTPS CONNECT et SOCKS5 sont pris en charge ; le test sans jeton ne confirme pas les webhooks entrants. Voir le [plan d’API mobile et de calculs serveur](../mobile-api.md).

## Structures et contenus

Choisir actualités, forum, galerie ou blog dans le constructeur ; réutiliser ou créer type et catalogue. Un même contenu peut avoir plusieurs emplacements sans duplication du texte. UID de page et ID de bloc indépendants du contenu. Champs et droits communs au type ; sélection, présentation et ACL locales à l’emplacement. Publier explicitement un brouillon. La matrice applique la politique du site et les modes locaux (`auto` hérite). Désactiver ne supprime ni valeurs ni contenus communs. Filtres publics sur champs typés visibles, tri et pagination dans la même lecture autorisée. Réponses selon visibilité des parents. Document, traductions, historique et références de médias utilisent le même mécanisme de révision ; restaurer comme nouvelle révision, prévisualiser sans publier.

## Comptes, fichiers et services

Gérer inscription, confirmation d’adresse, mot de passe et profil via le compte commun. Droits propriétaire/site/projet/chat/emplacement distincts. Blog et galerie personnels sélectionnent les contenus propres dans un emplacement autorisé. Dossiers privés indépendants des projets, droits par groupe, gestionnaire commun : téléversement, médias, versions, corbeille et restauration. Copier crée un nouvel ID ; hash partagé ne donne pas de droit. Vérifier ACL à chaque accès. Le planificateur commun gère bail, pause, annulation, récurrence et reçus ; résultat de livraison incertain à résoudre explicitement. Vérifier sauvegarde et point de contrôle DB, restaurer à part sans écraser le site actif. Le noyau fournit les observations, Site Diagnostics les rapports. IA facultative, soumise aux permissions actuelles. Éditeur commun avec validation HTML serveur. Locales ru/en/de/fr/it/be à positions stables et traductions des données en DB.

## Profils de saisie par défaut

| Profil | Titre | Résumé | Texte |
|---|---|---|---|
| `news` | Obligatoire | Obligatoire | Obligatoire |
| `forum` | Obligatoire | Masqué | Obligatoire |
| `gallery` | Obligatoire | Facultatif | Facultatif |
| `blog` | Obligatoire | Facultatif | Obligatoire |


[Commandes](commands.md) · [Modules](modules.md) · [Thèmes](templates.md) · [Architecture](../architecture.md) · [Development plan](../development-plan.md)

Applications connectées : un compte ordinaire confirme le code de sa propre application, vérifie les droits de lecture et peut révoquer l’autorisation. Utilisez le site HTTPS principal. Voir [API mobile](../mobile-api.md).
