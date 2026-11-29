# Journal des versions

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et les
versions respectent [SemVer](https://semver.org/lang/fr/).

## 1.0.2 — 2026-11-29

Répare les installations abîmées par la 1.0.0 et corrige la mise à jour.
Montée de schéma : 1.0.1.

### Corrigé

- **Une installation faite avec la 1.0.0 reste réparable.** La 1.0.0 pouvait
  enregistrer sa version sans avoir créé une seule table ; la 1.0.1 corrigeait
  l'installation neuve, mais pas ces sites-là, puisque le schéma n'avait pas
  bougé et que SPIP ne repassait donc pas. Le schéma monte en 1.0.1 et les
  tables sont recréées ou mises à niveau. Une installation saine n'est pas
  touchée : les lignes et les réglages existants sont conservés.
- **La mise à jour ne provoque plus d'erreur fatale.** La description des
  tables était lue dans `base/mcp.php` par son chemin de fichier ; lors d'une
  mise à jour, le même fichier de la version précédente est déjà chargé dans la
  requête, et déclarer deux fois les mêmes fonctions arrêtait tout net. La
  description part dans `base/mcp_description.php`, qui rend le tableau sans
  déclarer quoi que ce soit.

## 1.0.1 — 2026-11-29

Deux défauts d'installation, trouvés en installant le plugin depuis la source
de plugins sur un SPIP neuf.

### Corrigé

- **Les tables pouvaient ne pas être créées, en silence.** La création passait
  par `maj_tables()`, qui demande la déclaration au pipeline
  `declarer_tables_principales`. Quand l'installation suit immédiatement
  l'activation, le cache des pipelines est en retard d'une requête : la
  déclaration n'est pas visible, aucune table n'est créée, aucune erreur n'est
  levée — et la version est pourtant enregistrée, si bien que l'installation
  n'est jamais reprise. Le plugin se retrouvait actif et inutilisable, et il
  fallait vider la meta à la main. La déclaration est maintenant lue
  directement dans `base/mcp.php`, par son chemin de fichier.
- **La tâche périodique de purge pouvait être écartée.** Déclarée par
  `<genie>` dans le `paquet.xml`, elle était résolue à la compilation du cache
  des plugins, avant que le registre des chemins du plugin soit en place :
  « Fonction genie_mcp_purger introuvable » dans le journal, et la tâche
  absente jusqu'à la reconstruction suivante du cache. Elle passe désormais
  par le pipeline `taches_generales_cron`, lu à l'exécution.
- `mcp_purger()` appelait `sql_delete()` sans s'assurer que la couche SQL était
  chargée.

### Ajouté

- Publication automatisée : monter `version` dans `paquet.xml` et pousser sur
  `main` suffit à poser l'étiquette, régénérer la source de plugins et créer la
  release. La syntaxe de tous les fichiers PHP est vérifiée au passage.

## 1.0.0 — 2026-11-29

Première version publiée.

### Ajouté

- Serveur MCP complet exposé par un point d'entrée unique
  (`https://exemple.org/mcp.api/`), en transport Streamable HTTP avec réponses
  JSON directes, sans flux maintenu ouvert.
- Aperçu obligatoire avant toute écriture : jeton à usage unique lié à
  l'empreinte des arguments, détection des conflits si le contenu a changé
  entre l'aperçu et l'exécution, et verrou de validation humaine réglable.
- Détection à l'exécution des objets éditoriaux du site, du cœur comme des
  plugins, avec croisement de la déclaration et du schéma réel de la base :
  les champs ajoutés avec Champs Extras sont détectés, décrits et modifiables.
- Accord grammatical des messages, déduit des chaînes de langue du plugin qui
  fournit l'objet.
- OAuth 2.1 avec PKCE obligatoire et enregistrement dynamique de client, plus
  un mode jeton porteur direct.
- Clés API personnelles, portées, journal d'audit, limitation de débit.
- Familles d'outils : socle, rubriques, articles, objets détectés,
  médiathèque, mots-clés, auteurs, et — si les plugins sont actifs —
  Formidable, FAQ en données structurées, géolocalisation GIS.
- Pages d'espace privé : clés API, journal du connecteur, configuration.
- Page de diagnostic qui interroge le serveur depuis l'extérieur et donne les
  règles Cloudflare et de réécriture à poser.
