# Installation et connexion

## 1. Poser le plugin

Déposer le dossier `mcp/` dans `plugins/`, puis l'activer dans
« Configuration → Gestion des plugins ». L'activation crée cinq tables
techniques (`spip_mcp_cles`, `spip_mcp_clients`, `spip_mcp_jetons`,
`spip_mcp_apercus`, `spip_mcp_journal`) et pose des réglages volontairement
restrictifs : aucune suppression définitive, aperçu exigé pour les lectures
sensibles, validation humaine pour les actions irréversibles.

Prérequis : SPIP 4.4 ou 5.0, PHP 8.1 ou plus, les extensions `json`,
`openssl` et `mbstring`, et un site servi en **HTTPS** — les clients MCP
n'acceptent rien d'autre.

Le plugin exige que le secret du site soit disponible (`config/connect.php`
lisible, dossier `config/` accessible en écriture lors de la première
génération). Sans lui, il refuse de répondre plutôt que de hacher les clés
avec une clé vide.

## 2. Vérifier la configuration

« Configuration → **Serveur MCP** » :

- **Quand exiger une validation humaine par clic.** Par défaut, pour les seules
  actions irréversibles. Mettez « pour toute écriture » si votre équipe veut un
  contrôle systématique. L'aperçu est produit dans tous les cas.
- **Statuts autorisés à créer une clé.** Administrateurs et rédacteurs par
  défaut.
- **Exposer les objets éditoriaux détectés.** Laissez coché pour que les
  assistants voient les contenus apportés par vos plugins.
- **Types de contenus à ne jamais exposer.** La liste est construite depuis ce
  que votre site déclare réellement.
- **Suppression définitive.** Décochée par défaut : les assistants ne peuvent
  que mettre à la corbeille.

## 3. Diagnostiquer

« Publication → Clés API MCP → **Diagnostiquer le serveur MCP** », réservé aux
webmestres. La page interroge le serveur depuis l'extérieur et vérifie onze
points : secret du site, HTTPS, extensions PHP, transmission de l'en-tête
`Authorization`, adresse courte, adresse longue, les deux documents de
découverte OAuth, le point d'entrée JSON-RPC, la présence de Cloudflare et
l'état des tables.

Chaque échec est accompagné de la cause probable et du remède. Le rapport est
aussi disponible en JSON en ajoutant `&format=json`.

## 4. Créer une clé

Chaque personne crée sa propre clé, dans « Publication → Clés API MCP » :

- un **nom** par appareil ou par application, pour pouvoir révoquer le bon
  accès en cas de perte ;
- des **portées** : `lecture` (toujours incluse), `ecriture`, `medias`,
  `auteurs`, `formulaires`, `configuration`. Une portée ne peut qu'affiner vos
  droits SPIP, jamais les étendre.

La clé s'affiche **une seule fois**. Elle vaut votre identité : gardez-la comme
un mot de passe, et révoquez-la depuis cette même page si elle est compromise.
Révoquer une clé coupe dans la même transaction tous les jetons OAuth qui en
découlent.

## 5. Connecter un assistant

L'adresse du connecteur est affichée sur la page « Clés API MCP ».

### Claude (web, application de bureau, mobile)

Réglages → Connecteurs → Ajouter un connecteur personnalisé. Collez l'adresse,
laissez les champs identifiant et secret client vides : le serveur enregistre
le client dynamiquement. La page « Autoriser l'accès » s'ouvre ; collez votre
clé API, puis autorisez. Le connecteur reste lié à votre compte Claude et
devient disponible sur mobile sans nouvelle configuration.

Si vous êtes déjà connecté à l'espace privé dans le même navigateur, la page
d'autorisation vous propose un bouton « Autoriser cette application » : une clé
est alors créée à votre nom, visible et révocable comme les autres.

### Claude Code

```
claude mcp add --transport http spip https://exemple.org/mcp.api/
```

Puis `/mcp` dans Claude Code pour lancer l'authentification. L'avertissement
« application locale » est attendu : l'accès est remis à un programme installé
sur votre ordinateur.

### ChatGPT

Réglages → Connecteurs (ou mode développeur selon l'offre) → créer un
connecteur MCP, coller l'adresse, puis votre clé sur la page d'autorisation.

### Jeton porteur direct

Pour un script ou un client qui ne fait pas d'OAuth, la clé API s'envoie
directement :

```
Authorization: Bearer spipmcp_xxxxxxxxxx_yyyyyyyy…
```

## 6. Premiers essais

Demandez à l'assistant :

- « liste les rubriques de mon site »
- « quels types de contenus gère ce site ? »
- « prépare un brouillon d'article dans Actualités à partir de ce texte »

Sur la dernière demande, l'assistant doit vous présenter un aperçu avant
d'écrire. S'il écrit sans rien montrer, c'est un bogue : signalez-le.

## Ce qui est journalisé

Tout, dans « Activité → **Journal du connecteur MCP** » : les aperçus demandés,
les exécutions, les refus et les erreurs, avec l'auteur, l'outil, la cible,
l'adresse IP, le client et la durée. Chacun voit ses propres opérations ; les
administrateurs voient tout. La page affiche aussi les actions en attente de
validation.

La rétention est de 90 jours par défaut (`_MCP_JOURNAL_JOURS`), purgée par une
tâche de fond horaire qui nettoie aussi les jetons et aperçus périmés.

## Désinstallation

Désactiver le plugin le rend inopérant immédiatement : plus aucun assistant ne
peut agir. La désinstallation complète, depuis la page des plugins, supprime
les cinq tables et les réglages. Vos contenus ne sont pas touchés : le plugin
n'a jamais rien écrit qu'un rédacteur n'aurait pu écrire à la main.

## Réglages avancés

Dans `config/mes_options.php`. Les valeurs ci-dessous sont les valeurs par
défaut ; la liste complète et commentée est dans `mcp_options.php`.

```php
// Durée de validité d'un jeton d'aperçu, en secondes.
define('_MCP_APERCU_DUREE', 900);

// Durées de vie des jetons OAuth.
define('_MCP_ACCES_DUREE', 3600);
define('_MCP_REFRESH_DUREE', 2592000);

// Pagination des listings.
define('_MCP_LIMITE_DEFAUT', 25);
define('_MCP_LIMITE_MAX', 200);

// Taille maximale d'un document importé par URL, puis en base64.
define('_MCP_DOCUMENT_MAX', 33554432);
define('_MCP_DOCUMENT_BASE64_MAX', 262144);

// Appels autorisés par clé et par minute. 0 désactive la limitation.
define('_MCP_DEBIT_MINUTE', 120);

// Rétention du journal, en jours.
define('_MCP_JOURNAL_JOURS', 90);

// Révisions du protocole MCP acceptées, la première étant annoncée.
define('_MCP_PROTOCOLES', '2025-06-18,2025-03-26,2024-11-05');

// Tables jamais exposées, en plus de celles du plugin.
define('_MCP_OBJETS_EXCLUS', 'spip_jobs,spip_meta,…');

// En-tête secret exigé devant le serveur. Voir doc/CLOUDFLARE.md.
define('_MCP_ENTETE_PARTAGEE', '');
```

---

## Mettre à jour depuis le dépôt du plugin

Le dépôt GitHub du plugin sert aussi de **source de plugins** pour SVP, le
gestionnaire de plugins de SPIP. C'est la voie la plus confortable pour un parc
de sites : une seule source à ajouter, et les mises à jour se proposent
ensuite dans l'espace privé.

### Ajouter la source

« Configuration → Gestion des plugins → Ajouter une source », puis l'adresse du
fichier de dépôt :

```
https://raw.githubusercontent.com/nicaille/spip-mcp/main/depot.xml
```

SPIP demande le mot de passe du compte, vérifie que l'adresse répond, puis lit
la source. Le plugin apparaît dans la liste des plugins disponibles avec sa
version et sa compatibilité ; il s'installe d'un clic dans `plugins/auto/`.

Chaque nouvelle version étiquetée dans le dépôt est ensuite proposée à la mise
à jour, comme pour n'importe quel plugin de la zone SPIP. La source liste toutes
les versions publiées : SPIP propose à chaque site la plus récente qu'il peut
installer, d'après la compatibilité déclarée dans le `paquet.xml` de cette
version-là.

### Ce que SPIP télécharge

L'adresse de l'archive est reconstituée par SVP en collant `url_archives` et le
nom du fichier déclaré dans la source, ce qui donne l'archive que GitHub produit
pour l'étiquette :

```
https://github.com/nicaille/spip-mcp/archive/refs/tags/v1.0.0.zip
```

Le zip contient un dossier racine `spip-mcp-1.0.0/` ; SVP le détecte et le
retire au déballage, exactement comme pour les archives de plugins.spip.net.

Ces deux hôtes doivent être joignables depuis le site : `raw.githubusercontent.com`
pour lire la source, `github.com` (et `codeload.github.com`, vers lequel il
redirige) pour télécharger les archives. Derrière un pare-feu sortant
restrictif, ce sont les deux à autoriser.

### Publier une nouvelle version

Un commit suffit. Monter `version` dans `paquet.xml` — et `schema` si les
tables changent —, compléter `CHANGELOG.md`, pousser sur `main` :

```bash
# paquet.xml :  version="1.0.1"
# CHANGELOG.md : ## 1.0.1 — 2026-12-05
git commit -am "Version 1.0.1" && git push
```

Le workflow `.github/workflows/publier.yml` prend la suite. Il vérifie la
syntaxe de tous les fichiers PHP et la lisibilité du manifeste, puis **installe
le plugin sur un SPIP neuf depuis cette source même**, le met à jour depuis la
version précédente, et le mène par le réseau avec une vraie clé API — aperçu,
écriture confirmée, et les refus qui tiennent la garantie (voir
[`tests/`](../tests/README.md)). Si un parcours échoue, rien n'est publié. Sinon il pose l'étiquette `v1.0.1`,
régénère `depot.xml` et le remet sur `main`, puis crée une release dont les
notes sont la section correspondante du journal.

Il ne fait rien si l'étiquette existe déjà, donc on peut le relancer sans
risque — à la main depuis l'onglet Actions, au besoin. Et comme il pousse avec
le jeton de l'exécution, sa propre poussée ne le redéclenche pas.

Deux conséquences pratiques :

- **`depot.xml` est un fichier généré.** Ne pas l'éditer, ne pas le régénérer
  à la main : le workflow le réécrit à chaque publication. Pour le reconstruire
  localement — vérifier une sortie, rattraper un dépôt sans Actions —
  `php tools/generer-depot.php` après avoir posé l'étiquette.
- **La version vit dans `paquet.xml`.** C'est elle qui déclenche la
  publication ; l'étiquette n'en est que la conséquence.

`tools/generer-depot.php` lit les étiquettes `v*` du dépôt et, pour chacune, le
`paquet.xml` tel qu'il était à cette étiquette. Chaque version publiée porte
donc ses propres métadonnées, et une version ancienne reste installable sur un
site qui ne peut pas prendre la dernière.

#### Si les Actions sont indisponibles

Les trois gestes que le workflow automatise, à faire soi-même :

```bash
git tag -a v1.0.1 -m "Version 1.0.1"
git push origin v1.0.1
php tools/generer-depot.php
git commit -am "Régénère la source" && git push
```

### Si un site n'a pas accès à GitHub

Deux solutions. Soit déposer l'archive à la main dans `plugins/`, soit héberger
une copie de `depot.xml` et des archives sur un serveur que les sites joignent,
en adaptant `url_archives` dans ce fichier.
