# Faire fonctionner le serveur MCP derrière Cloudflare

Cloudflare fait trois choses qui cassent un serveur MCP, et une quatrième qui
le rend dangereux. Les quatre se règlent par des règles ciblées sur le chemin
du connecteur ; aucune ne demande de baisser la protection du reste du site.

Le plugin est conçu pour ce contexte : il répond en **JSON direct**, sans
jamais ouvrir de flux SSE maintenu ouvert. C'est le mode explicitement prévu
par la spécification du transport Streamable HTTP, et le seul qui traverse
sereinement un proxy qui tamponne et coupe les connexions longues.

**Avant toute chose** : ouvrez « Publication → Clés API MCP →
Diagnostiquer le serveur MCP ». La page interroge le serveur depuis
l'extérieur, reconnaît Cloudflare à ses en-têtes, distingue un blocage du
pare-feu d'une règle de réécriture absente, et affiche les règles exactes à
poser avec l'expression de filtre prête à copier.

---

## L'expression de filtre

Les règles ci-dessous partagent la même expression. Remplacez
`exemple.org` par votre domaine.

```
(http.host eq "exemple.org" and (
    starts_with(http.request.uri.path, "/mcp.api")
    or starts_with(http.request.uri.path, "/.well-known/oauth-")
    or http.request.uri.query contains "action=api_mcp"
))
```

Les trois branches couvrent les trois formes d'adresse possibles : l'adresse
courte, les deux documents de découverte OAuth, et l'adresse longue de repli.

---

## 1. Ne pas challenger — Sécurité → WAF → Règles personnalisées

**Action** : `Skip` — cochez *Managed Rules*, *Rate Limiting Rules*,
*Bot Fight Mode* et *Super Bot Fight Mode*.

Un client MCP est un programme. Il ne sait pas résoudre un défi JavaScript, ni
cliquer sur une case, ni suivre une page interstitielle. Toute interception se
traduit, côté assistant, par une erreur de connexion que rien n'explique du
côté de SPIP : c'est de loin la cause première d'un connecteur qui refuse de
s'ajouter.

Le diagnostic reconnaît ce cas : il cherche dans la réponse les marqueurs
`cf-browser-verification`, `Just a moment` et `Attention Required`, et le dit.

## 2. Contourner le cache — Règles → Règles de cache

**Action** : *Cache eligibility* → `Bypass cache`.

Les réponses du connecteur contiennent des données propres à chaque personne,
et parfois des jetons. Une réponse mise en cache serait servie à quelqu'un
d'autre. Le plugin envoie déjà `Cache-Control: no-store` et
`Vary: Authorization`, mais une règle de cache mal réglée sur le domaine peut
passer outre.

Le diagnostic lit `CF-Cache-Status` : toute valeur autre que `DYNAMIC`,
`BYPASS` ou `MISS` déclenche une alerte.

## 3. Ne pas réécrire le contenu — Vitesse → Optimisation

**Action** : désactiver *Rocket Loader*, la minification HTML et toute
réécriture automatique pour ce chemin.

Ces fonctions réécrivent le corps de la réponse. Sur du JSON, elles le
cassent.

## 4. Servir la découverte OAuth — Règles → Règles de transformation

Les deux documents de découverte OAuth sont normalisés à la racine du domaine
(RFC 8414 et RFC 9728), et SPIP ne sert pas `/.well-known/` par défaut. Deux
voies, au choix.

**Si vous avez accès au serveur** : la règle de réécriture Apache ou Nginx du
fichier [`htaccess-mcp.txt`](htaccess-mcp.txt) est la solution la plus simple.

**Si vous n'avez que Cloudflare** : une règle de transformation *Rewrite URL*.

| | |
|---|---|
| **Expression** | `starts_with(http.request.uri.path, "/.well-known/oauth-")` |
| **Path** | *Rewrite to… Dynamic* : `concat("/spip.php?action=api_mcp&arg=metadonnees/", substring(http.request.uri.path, 21))` |

Le `21` est la longueur de `/.well-known/oauth-`. Ce qui suit est `authorization-server`
ou `protected-resource`, et le plugin accepte les deux. Adaptez si votre SPIP
est installé dans un sous-dossier.

**Si vous ne pouvez poser aucune des deux** : le connecteur fonctionne quand
même avec Claude et Claude Code. Le plugin indique le serveur d'autorisation
dans l'en-tête `WWW-Authenticate` de sa réponse 401, avec le paramètre
`resource_metadata` prévu par la RFC 9728, et les clients qui suivent cette
RFC découvrent ainsi l'OAuth sans passer par `/.well-known/`. Seuls les clients
qui exigent strictement la découverte normalisée échoueront ; le mode jeton
porteur direct reste disponible pour eux.

---

## Verrouiller le point d'entrée sur Cloudflare

Si vous voulez que le connecteur ne soit joignable **que** par Cloudflare, et
pas en attaquant l'origine directement :

1. Règle de transformation *Modify Request Header* sur l'expression ci-dessus :
   ajoutez `X-Mcp-Passage: <une-longue-chaîne-aléatoire>`.
2. Dans `config/mes_options.php` :

```php
define('_MCP_ENTETE_PARTAGEE', 'X-Mcp-Passage: <la-même-chaîne>');
```

Toute requête dépourvue de cet en-tête reçoit alors un 404, **avant** toute
authentification : le point d'entrée devient invisible depuis l'extérieur de
Cloudflare.

---

## Adresse IP réelle

Le plugin lit `CF-Connecting-IP` pour le journal et la limitation de débit,
mais **uniquement** si la connexion arrive bien d'un réseau Cloudflare connu :
sinon n'importe qui pourrait usurper une adresse en ajoutant l'en-tête à la
main. La liste des plages est intégrée et surchargeable :

```php
define('_MCP_CLOUDFLARE_PLAGES', '173.245.48.0/20,103.21.244.0/22,…');
```

---

## Cloudflare Access et Zero Trust

Si une politique Access protège aussi le chemin du connecteur, aucun client MCP
ne pourra s'authentifier : Access attend un parcours navigateur. Deux options.

**Exempter le chemin** : une politique *Bypass* sur
`/mcp.api/*` et `/.well-known/oauth-*`. L'authentification est alors assurée
par les clés API et OAuth du plugin, ce qui est son métier.

**Jeton de service** : si vous tenez à garder Access devant le connecteur, il
faut que le client MCP envoie `CF-Access-Client-Id` et
`CF-Access-Client-Secret`. Claude et ChatGPT ne le proposent pas aujourd'hui ;
en pratique, l'exemption est la voie praticable.

---

## Dépannage

| Symptôme | Cause la plus probable |
|---|---|
| L'assistant dit ne pas pouvoir joindre le serveur | WAF ou Bot Fight Mode : règle 1 absente |
| L'ajout du connecteur échoue à l'étape d'autorisation | Découverte OAuth : règle 4 absente, ou HTTPS absent |
| Réponses incohérentes, données d'une autre personne | Cache : règle 2 absente |
| `Jeton absent ou invalide` alors que la clé est bonne | En-tête `Authorization` filtré par le serveur web : voir `htaccess-mcp.txt` |
| JSON tronqué ou illisible | Rocket Loader ou minification : règle 3 absente |
| Tout fonctionne, puis échoue sous charge | Rate Limiting non exempté dans la règle 1 |

Le diagnostic distingue ces cas et nomme la règle manquante.
