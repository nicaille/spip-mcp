# Journal des versions

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et les
versions respectent [SemVer](https://semver.org/lang/fr/).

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
