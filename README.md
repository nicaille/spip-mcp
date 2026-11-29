# Serveur MCP pour SPIP

Expose un site SPIP comme serveur **MCP** (Model Context Protocol), pour qu'un
assistant conversationnel — Claude, ChatGPT, ou tout client compatible — puisse
y lire et y écrire.

Trois partis pris le distinguent d'un simple connecteur :

**Aucune écriture en un seul appel.** Tout outil qui modifie le site renvoie
d'abord un aperçu lisible de ce qui changerait, et un jeton à usage unique.
Rien n'est écrit avant un second appel portant ce jeton, lié aux arguments
exacts de l'aperçu. Les actions irréversibles exigent en plus un clic humain
dans l'espace privé. Ce n'est pas une option : le répartiteur d'outils, et lui
seul, décide quand une écriture a lieu, de sorte qu'aucun outil ne peut écrire
sans être passé par là.

**Les contenus de ce site-là.** Les types d'objets éditoriaux ne sont pas
codés en dur : ils sont découverts à l'exécution depuis les déclarations du
cœur et des plugins réellement installés. Un site qui gère des événements, des
produits ou des fiches de patrimoine les voit apparaître sans qu'une ligne de
code change ici, avec leurs champs, leurs statuts, leurs parentés et leurs
champs extras.

**Les droits de SPIP, pas les siens.** Chaque opération passe par
`autoriser()` au nom de l'auteur porteur de la clé, et par les API d'édition
du cœur (`objet_inserer`, `objet_modifier`, `objet_instituer`), de sorte que
les pipelines des plugins, le versionnage, l'indexation de recherche et les
notifications se déclenchent exactement comme lors d'une saisie dans l'espace
privé. Un rédacteur reste rédacteur : ce qu'il ne peut pas faire lui-même,
l'assistant ne le peut pas davantage.

- SPIP 4.4 et 5.0, PHP 8.1 et plus
- Transport Streamable HTTP, réponses JSON directes (aucun flux maintenu
  ouvert) : conçu pour traverser un proxy inverse ou Cloudflare
- OAuth 2.1 avec PKCE obligatoire et enregistrement dynamique de client,
  plus un mode jeton porteur direct
- Licence GPL-3.0-or-later

---

## Installation

1. Déposer le dossier `mcp/` dans `plugins/` et activer le plugin dans
   « Configuration → Gestion des plugins ».
2. Ouvrir « Publication → **Clés API MCP** », créer une clé, la copier
   immédiatement : elle ne s'affiche qu'une fois.
3. Coller l'adresse du connecteur et la clé dans l'assistant.
4. En cas de problème, ouvrir **Diagnostiquer le serveur MCP** depuis cette
   même page : la page dit exactement ce qui bloque et quelle règle poser.

### Installer et mettre à jour depuis ce dépôt

Ce dépôt est à la fois le plugin et sa **source de plugins** : une fois ajouté
dans un site SPIP, les mises à jour s'y proposent comme celles de n'importe
quel plugin de la zone.

Dans l'espace privé, « Configuration → Gestion des plugins → Ajouter une
source », coller :

```
https://raw.githubusercontent.com/nicaille/spip-mcp/main/depot.xml
```

SPIP demande le mot de passe du compte pour valider l'ajout. Le plugin apparaît
ensuite dans la liste, s'installe d'un clic, et chaque nouvelle version
étiquetée ici est proposée à la mise à jour.

Les autres voies restent ouvertes :

- **dépôt git** : `git clone https://github.com/nicaille/spip-mcp.git plugins/mcp`,
  puis `git pull` pour mettre à jour ;
- **archive** : télécharger le zip d'une version depuis la page des étiquettes
  et le déposer dans `plugins/`.

Pour publier une version : monter `version` dans `paquet.xml`, compléter
`CHANGELOG.md`, pousser sur `main`. L'étiquette, la source et la release se
font ensuite toutes seules — voir
[`doc/INSTALLATION.md`](doc/INSTALLATION.md#publier-une-nouvelle-version).

Détails et cas particuliers : [`doc/INSTALLATION.md`](doc/INSTALLATION.md).
Derrière Cloudflare : [`doc/CLOUDFLARE.md`](doc/CLOUDFLARE.md).

### Adresse du connecteur

Le `htaccess.txt` livré avec SPIP route déjà `/<nom>.api/<suite>` vers
`spip.php?action=api_<nom>`. L'adresse courte ne demande donc **aucune règle de
réécriture à ajouter** :

```
https://exemple.org/mcp.api/
```

Si le site n'applique pas ce `.htaccess` (Nginx sans translation, hébergement
particulier), décocher « La réécriture des adresses *.api est active » dans la
configuration du plugin ; l'adresse devient alors :

```
https://exemple.org/spip.php?action=api_mcp
```

Cette seconde forme fonctionne toujours, sans aucune configuration serveur.

---

## Le dispositif d'aperçu

C'est le cœur du plugin. Un outil d'écriture s'appelle deux fois.

**Premier appel**, sans `confirmation`. Le serveur calcule l'état courant,
calcule l'état proposé, et renvoie :

- un tableau champ par champ avec la valeur actuelle et la valeur proposée ;
- un différentiel ligne à ligne pour les textes longs (plus longue
  sous-séquence commune) ;
- les effets de bord en clair : publication, déplacement, invalidation de
  cache, révision enregistrée, liens cassés, contenus rattachés ;
- une adresse qui montre le vis-à-vis complet et le rendu des raccourcis
  typographiques SPIP, dans une page servie par le site ;
- un jeton à usage unique, valable quinze minutes.

Rien n'est écrit. L'assistant est tenu, par les consignes que le serveur lui
transmet à l'initialisation, de présenter cet aperçu et d'attendre un accord.

**Second appel**, avec le jeton. Le serveur vérifie que :

- le jeton existe, n'a pas expiré, n'a pas déjà servi, et appartient bien à
  cet auteur et à cet outil ;
- l'empreinte canonique des arguments est **identique** à celle de l'aperçu —
  un assistant ne peut donc pas faire approuver un texte anodin puis exécuter
  autre chose ;
- l'état du site n'a pas bougé depuis l'aperçu. Si quelqu'un a modifié
  l'article entre-temps depuis l'espace privé, l'exécution est refusée plutôt
  que d'écraser un travail qui n'était pas dans l'aperçu ;
- les droits SPIP sont toujours là.

Puis il exécute, consomme le jeton et journalise.

### Le verrou humain

Un aperçu présenté dans la conversation ne garantit pas, à lui seul, qu'un
humain l'a lu : rien n'empêche techniquement un modèle d'enchaîner les deux
appels dans le même tour. Le plugin ajoute donc un second verrou, côté SPIP :
le jeton reste **inerte** jusqu'à ce qu'une personne connectée à l'espace privé
ait ouvert la page d'aperçu et cliqué sur « Valider ». Le clic exige une
session SPIP appartenant à l'auteur de la demande, ou à un webmestre.

Trois politiques, réglables dans « Configuration → Serveur MCP » :

| Politique | Effet |
|---|---|
| **Actions irréversibles** (défaut) | Clic exigé pour ce qui ne se répare pas : suppression définitive, effacement d'une FAQ, déplacement de rubrique. |
| **Toute écriture** | Clic exigé pour chaque modification, sans exception. |
| **Jamais** | L'aperçu affiché dans la conversation, plus la demande d'autorisation d'outil du client MCP, tiennent lieu de validation. |

L'aperçu lui-même est produit et renvoyé dans les trois cas : cela ne se
désactive pas.

---

## Détection des objets éditoriaux

`lister_types_objets` interroge `lister_tables_objets_sql()` et renvoie, pour
chaque type réellement déclaré sur ce site : son libellé traduit, sa table,
s'il est modifiable, ses statuts possibles, ses parentés, le nombre
d'enregistrements, et ses capacités annexes (langue, traductions, workflow,
documents, mots-clés, auteurs, géolocalisation, champs extras).

`decrire_objet` renvoie le schéma complet d'un type : chaque champ avec son
type JSON déduit de sa déclaration SQL, sa longueur maximale, ses valeurs
possibles pour une énumération, son rôle éditorial reconnu (titre, statut,
langue, parent, texte à raccourcis), les champs extras du site avec leurs
libellés de saisie, et vos droits effectifs sur ce type.

Les capacités sont déduites de ce que SPIP et les plugins déclarent vraiment,
pas de l'existence d'une table : les mots-clés n'apparaissent que si un groupe
s'applique à ce type, les documents que si le réglage du site l'autorise.

### Déclaration et base : deux sources, deux rôles

Un objet SPIP a deux descriptions, et elles ne coïncident pas toujours.

La **déclaration** (`lister_tables_objets_sql()`) porte la sémantique
éditoriale : quels champs le plugin dit éditables, quels statuts existent, quel
champ porte le titre, quelles sont les parentés. La **table réelle**
(`trouver_table()`) porte la vérité sur ce qui existe en base.

Elles divergent dans deux cas, tous deux courants :

- un champ ajouté au site avec **Champs Extras** crée la colonne dans la table
  de l'objet sans l'inscrire dans la déclaration du plugin ;
- un plugin actif dont l'installation n'est pas allée au bout déclare des
  colonnes que la base n'a pas.

Le connecteur croise donc les deux. L'inventaire des champs vient de la table
réelle ; la sémantique vient de la déclaration. `decrire_objet` expose les deux
écarts, `champs_hors_declaration` et `champs_declares_absents`, avec une note
qui en explique l'origine.

Cela vaut pour **tous** les types, du cœur comme sur mesure, et pour **tous**
les outils. Les familles spécialisées — articles, rubriques, mots-clés,
auteurs, documents, points géolocalisés — énumèrent leurs champs pour les
décrire finement, mais elles complètent leur schéma avec les colonnes propres
au site : un champ ajouté aux mots-clés apparaît dans `creer_mot` et
`modifier_mot`, un champ ajouté aux comptes dans `modifier_auteur`, et ainsi de
suite. Il est détecté, typé, décrit avec son libellé de saisie quand Champs
Extras le fournit, inscriptible à la création comme à la modification, relu et
interrogeable.

La recherche suit : les listings étendent leurs clauses à ces colonnes — un
champ créé avec Champs Extras n'est jamais dans `rechercher_champs`, alors que
c'est souvent celui qu'on veut interroger — et renvoient dans `champs_cherches`
la liste exacte des colonnes consultées.

### Le genre des objets

SPIP ne déclare pas le genre grammatical d'un objet, mais tout objet vient d'un
plugin, et ce plugin traduit des libellés qui portent le déterminant : « Créer
**une** fiche », « Ajouter **un** auteur », « Modifier **le** document »,
« Modifier **la** réponse », « Logo **du** dépôt ». Le connecteur y lit le
genre, dans la langue courante, et accorde ses messages : « Fiche patrimoine 4
créée », « Mot-clé 2 modifié », « Fiche patrimoine 2 mise à la corbeille ».

Quand aucun déterminant ne se détache — le plugin n'a traduit qu'un nom nu — le
genre reste indéterminé et la formulation passe au neutre : « Modification
enregistrée : Paquet 3 (titre). » Sur le site de test, 14 types sur 16 sont
résolus correctement.

Pour l'écriture, la règle de SPIP est plus permissive qu'il n'y paraît : quand
on passe un tableau `$set` à `objet_modifier()`, `collecter_requests()`
l'emploie tel quel — `champs_editables` n'est pas consulté — et
`objet_modifier_champs()` ne retient ensuite que les colonnes réellement
présentes. Tout champ existant est donc techniquement inscriptible. Le
connecteur applique une politique explicite, plus prudente mais sans écarter
les champs propres au site : la colonne doit exister en base, ne pas figurer
dans la liste des champs jamais exposés, ne pas être la clé primaire ni un
champ de workflow ou de parenté — ceux-là ont leurs propres outils — et être
soit déclarée éditable, soit un champ extra déclaré, soit absente de la
déclaration, ce qui est précisément la signature d'un ajout propre au site.

Les outils génériques `lister_objets`, `lire_objet`, `creer_objet`,
`modifier_objet`, `changer_statut_objet`, `lier_objets` et `supprimer_objet`
acceptent n'importe lequel de ces types. Le nombre d'outils reste donc
constant quel que soit le nombre de types installés : ce sont les schémas qui
portent la variabilité, pas le catalogue.

---

## Les outils

Les familles conditionnelles n'apparaissent dans `tools/list` que si le plugin
correspondant est actif sur le site : 43 outils sur un SPIP nu, 54 avec
Formidable et GIS, 56 avec un plugin de FAQ branché.

### Socle
`whoami` · `site_decrire` · `lister_types_objets` · `decrire_objet` ·
`rechercher` · `journal_mcp`

### Rubriques
`lister_rubriques` · `lire_rubrique` · `creer_rubrique` · `modifier_rubrique` ·
`definir_langue_rubrique`

### Articles
`lister_articles` · `lire_article` · `creer_article` · `modifier_article` ·
`changer_statut_article` · `deplacer_article` · `affecter_auteur_article` ·
`definir_langue_article` · `lier_traduction_article`

### Objets détectés
`lister_objets` · `lire_objet` · `creer_objet` · `modifier_objet` ·
`changer_statut_objet` · `lier_objets` · `supprimer_objet`

### Médiathèque
`lister_documents` · `lire_document` · `ajouter_document_url` ·
`ajouter_document_base64` · `modifier_document` · `delier_document` ·
`supprimer_document` · `telecharger_document`

### Mots-clés
`lister_groupes_mots` · `lister_mots` · `creer_mot` · `modifier_mot` ·
`attacher_mot`

### Auteurs
`lister_auteurs` · `lire_auteur` · `modifier_auteur`

### Formulaires — si Formidable est actif
`lister_formulaires` · `lire_formulaire` · `lister_reponses_formulaire` ·
`lire_reponse_formulaire` · `moderer_reponse_formulaire` ·
`exporter_reponses_formulaire`

La structure d'un formulaire se crée et se modifie par les outils génériques,
puisque Formidable déclare ses formulaires comme objets éditoriaux : appelez
`decrire_objet` avec `type=formulaire` pour obtenir le schéma exact de ce site.

### FAQ en données structurées — si un plugin de FAQ est détecté
`lire_faq` · `definir_faq`

Plusieurs plugins SPIP rendent ce service sans ranger la FAQ au même endroit.
Le stockage est donc détecté à l'exécution : une déclaration fournie par le
pipeline `mcp_declarer_faq`, une table dédiée repérée à ses colonnes
`objet`/`id_objet`, ou un champ extra nommé `faq`. À défaut, les deux outils ne
sont pas exposés et le motif est dit. Un plugin tiers se branche ainsi :

```php
function monplugin_mcp_declarer_faq($declaration) {
    return [
        'genre' => 'table',
        'table' => 'spip_mes_faq',
        'colonnes' => ['objet', 'id_objet', 'question', 'reponse', 'rang'],
        'champ_question' => 'question',
        'champ_reponse' => 'reponse',
        'champ_rang' => 'rang',
    ];
}
```

Un plugin d'exemple complet et fonctionnel est livré dans
[`doc/exemple-plugin-faq/`](doc/exemple-plugin-faq/) : c'est lui qui sert à
valider ce point d'extension.

`definir_faq` remplace la FAQ en entier et refuse une question sans réponse,
qui ne serait pas valide en JSON-LD. Effacer une FAQ est irréversible, donc
soumis au clic humain.

### Géolocalisation — si GIS est actif
`lister_points_gis` · `lire_point_gis` · `geolocaliser_objet` ·
`modifier_point_gis` · `delier_point_gis`

### Ressources et invites

Trois ressources en lecture : `spip://site`, `spip://objets`,
`spip://raccourcis` (le mémo de la syntaxe typographique de SPIP, pour que
l'assistant n'écrive pas de HTML brut dans les champs de contenu).

Trois invites : `rediger_article`, `traduire_contenu`, `inventaire_site`.

---

## Sécurité

**Aucun secret en clair.** Clés API, jetons OAuth et jetons d'aperçu ne sont
connus de la base que par une empreinte HMAC-SHA256 calculée avec le secret du
site, indexée par un préfixe public. Le serveur refuse de démarrer si le secret
du site est indisponible, plutôt que de hacher avec une clé vide.

**Portées.** Une clé porte des portées (`lecture`, `ecriture`, `medias`,
`auteurs`, `formulaires`, `configuration`) qui ne peuvent qu'affiner les droits
SPIP de son porteur, jamais les étendre. Elles filtrent `tools/list` et sont
revérifiées à chaque appel.

**Révocation immédiate.** Révoquer une clé depuis l'espace privé invalide dans
la même transaction tous les jetons OAuth qui en découlent.

**Lectures sensibles.** L'export des réponses de formulaire, le téléchargement
d'un document et la liste des auteurs avec leurs adresses courriel passent par
le même aperçu en deux temps que les écritures : ces lectures font sortir des
données personnelles du site.

**Journal d'audit.** Chaque phase est tracée dans `spip_mcp_journal` : aperçu
demandé, exécution, refus, erreur, avec l'auteur, la clé, l'outil, la cible,
l'adresse IP, le client et la durée. Le jeton de confirmation n'y figure que
par son préfixe.

**Limitation de débit** par clé et par minute, réglable par constante.

**Pas de relais réseau.** Les téléchargements par URL refusent tout ce qui
n'est pas HTTP(S) public : boucle locale, plages privées et réservées, noms de
réseau interne. Les exports CSV neutralisent l'injection de formule dans un
tableur.

**En-tête partagé facultatif.** La constante `_MCP_ENTETE_PARTAGEE` fait
refuser en 404, avant toute authentification, les requêtes dépourvues d'un
en-tête secret — qu'une règle Cloudflare peut ajouter, pour que le point
d'entrée ne soit joignable que par elle.

---

## Réglages

Dans « Configuration → Serveur MCP » : politique de validation, aperçu des
lectures sensibles, lien d'aperçu rendu, statuts autorisés à créer une clé,
exposition des objets détectés, types interdits, suppression définitive,
journalisation des lectures, réécriture des adresses.

Les constantes surchargeables depuis `config/mes_options.php` sont documentées
dans [`mcp_options.php`](mcp_options.php) : durées de vie des jetons, limites
de pagination, taille maximale des documents, débit, rétention du journal,
objets exclus, plages Cloudflare.

---

## Architecture

```
action/api_mcp.php        point d'entrée HTTP unique, aiguillage
action/mcp_revoquer_cle   action sécurisée de l'espace privé

inc/mcp_http.php          requête, réponse, empreintes, CORS, Cloudflare
inc/mcp_auth.php          clés API, jetons, incarnation d'un auteur SPIP
inc/mcp_oauth.php         serveur d'autorisation OAuth 2.1
inc/mcp_jsonrpc.php       JSON-RPC 2.0, poignée de main, ressources, invites
inc/mcp_outils.php        registre et répartiteur : le seul à décider d'écrire
inc/mcp_apercu.php        plans d'action, différentiels, jetons d'aperçu
inc/mcp_objets.php        détection des objets éditoriaux du site
inc/mcp_crud.php          opérations génériques sur n'importe quel objet
inc/mcp_pages.php         pages HTML : autorisation, aperçu, erreur
inc/mcp_diagnostic.php    auto-diagnostic, règles Cloudflare et de réécriture
inc/mcp_journal.php       journal d'audit et purge

outils/mcp_*.php          une famille d'outils par fichier
base/mcp.php              cinq tables techniques
prive/squelettes/         pages de l'espace privé
```

Un outil d'écriture n'expose jamais qu'un couple de fonctions : `preparer`,
qui calcule ce qui changerait, et `executer`, qui applique un plan déjà
approuvé. C'est cette séparation qui rend l'aperçu structurellement
incontournable.

---

## Vérifié sur

Le plugin a été installé et exercé de bout en bout sur une instance réelle,
et non seulement relu :

| | |
|---|---|
| SPIP | 4.4.32 |
| PHP | 8.3 |
| Base | SQLite 3 |
| Plugins tiers | Formidable 7.8.2, GIS 5.11.0, Saisies 6.4.2, Verifier 3.9.2, SPIP Bonux 4.4.1, YAML 3.3.0, Nospam 3.0.1, Select2 2.1.2, Facteur 5.5.0 |

Ce qui a été exercé contre le site : les 56 outils, chacun au moins jusqu'à son
aperçu ; le cycle complet aperçu → confirmation sur chaque famille ; le refus
d'un jeton dont les arguments ont changé ; le refus d'un jeton rejoué ; la
détection d'un contenu modifié entre l'aperçu et l'exécution ; le verrou de
validation humaine et son déblocage par clic ; le parcours OAuth complet
(enregistrement dynamique, code, PKCE S256, jetons, rafraîchissement,
révocation) ; les portées, qui filtrent la liste d'outils et bloquent à
l'appel ; la révocation d'une clé, qui coupe l'accès dans la même transaction ;
les refus de droits sur un compte rédacteur ; les lots JSON-RPC ; les trois
pages de l'espace privé ; la page d'aperçu HTML ; le diagnostic.

Le croisement déclaration / base a été éprouvé dans les deux sens et sur cinq
objets couvrant tous les cas de figure : deux objets du cœur traités par des
outils dédiés (`spip_articles`, `spip_auteurs`), un objet du cœur fourni par un
plugin-dist (`spip_mots`), un objet fourni par un plugin tiers (`spip_gis`), et
un **objet éditorial sur mesure** créé pour l'occasion par un plugin de test —
table propre, statuts propres, parenté, multilinguisme, champs métier et
autorisations propres.

Dans les cinq cas, une colonne ajoutée à la table et absente de la déclaration,
comme le fait Champs Extras, est détectée, typée, annoncée dans le schéma de
l'outil dédié comme de l'outil générique, écrite à la création comme à la
modification, relue et cherchable. Dans l'autre sens, une colonne déclarée puis
retirée de la base est bien exclue des champs modifiables, avec sa note.

Cet objet sur mesure a aussi servi à vérifier que la découverte ne doit rien à
une connaissance préalable : le connecteur en a tiré son libellé traduit, sa clé
primaire, ses quatre statuts, sa parenté, ses champs indexés et ses
autorisations — puis a créé, lu, modifié, publié et cherché dedans par les
seuls outils génériques.

Ce qui reste non vérifié : **SPIP 5.0**, **MySQL**, et le plugin **Champs
Extras lui-même** — `plugins.spip.net` était hors service au moment des tests.
Le mécanisme sur lequel repose Champs Extras est éprouvé ; ce qui ne l'est pas,
c'est l'appel à `champs_extras_objet()`, dont le connecteur ne tire que les
libellés de saisie. Si cette API avait changé de nom, un champ extra resterait
détecté et modifiable, mais s'afficherait sous son nom de colonne humanisé au
lieu de son libellé. Le code suit par ailleurs les règles de double
compatibilité 4.4 / 5.0 (`lire_config`, `spip_log`, `generer_objet_url`,
`test_espace_prive`, pipelines classiques) et n'écrit que par les API du cœur,
mais cela demande une passe sur une 5.0.
