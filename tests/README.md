# Banc d'essai

Ce dossier installe le plugin sur un SPIP neuf, depuis sa propre source de
plugins, et vérifie que ce qui en sort est utilisable. Il tourne à chaque
poussée, et la publication d'une version en dépend : si un parcours échoue,
l'étiquette n'est pas posée.

Il existe parce que `php -l` ne suffit pas. Les trois défauts corrigés en 1.0.1
et 1.0.2 passaient la syntaxe sans broncher : des tables jamais créées en
silence, une tâche périodique écartée, une mise à jour qui s'arrêtait sur une
redéclaration de fonction. Aucun ne se voyait ailleurs qu'en installant
vraiment.

## Lancer

```bash
tests/verifier.sh            # SPIP 4.4.32 par défaut
tests/verifier.sh 4.4.30     # une autre version
DOSSIER_ESSAIS=/tmp/essais tests/verifier.sh   # garder les sites de test
```

Il faut `php` avec `pdo_sqlite`, `zip`, `simplexml` et `mbstring`, plus `curl`,
`unzip` et `git`. Rien d'autre : pas de base de données à servir, pas de
navigateur, pas de dépendance à installer.

## Les quatre parcours

**A. Installation neuve.** La version en préparation est installée depuis la
source. On vérifie que les cinq tables existent, que le plugin est actif à la
bonne version, que la tâche périodique est déclarée *et* résoluble, et qu'elle
s'exécute.

**B. Mise à jour.** La version précédente est installée, on y dépose une ligne
de journal et un réglage, puis on se met à jour. On vérifie que les tables sont
là, que la version a bien changé, qu'aucune mise à jour ne reste en attente, et
que la ligne et le réglage ont survécu.

**C. Le connecteur répond.** Les deux points de métadonnées en 200, JSON-RPC
sans jeton en 401 avec un `WWW-Authenticate` complet, et pas une erreur dans le
journal de SPIP.

**D. Une clé, un aperçu, une écriture confirmée.** Le parcours qui compte : on
crée une clé API, on tient un aperçu, on vérifie que rien n'a été écrit, puis
on exécute avec le jeton et on vérifie que l'écriture a bien eu lieu — bon
titre, bonne rubrique, statut brouillon. Tout passe par le réseau, sur le point
d'entrée public, comme un assistant le ferait.

Mais l'essentiel est dans les refus, parce que c'est là que vit la garantie du
plugin. Un aperçu qui écrirait quand même, un jeton rejouable, ou un jeton qui
accepterait d'autres arguments que ceux montrés, et « rien ne part sans avoir
été montré » ne veut plus rien dire. Sont donc vérifiés : la clé absente,
inconnue puis révoquée, chacune refusée ; une clé en lecture seule qui ne voit
même pas les outils d'écriture et se fait refuser l'écriture ; un jeton
falsifié ; un jeton présenté avec d'autres arguments que ceux de l'aperçu ; le
même jeton rejoué après usage. Après chacun de ces refus, on recompte les
articles : aucun ne doit être apparu.

Enfin le verrou humain, sur une suppression définitive : l'aperçu annonce
qu'une validation est exigée, l'exécution est refusée et renvoie à l'espace
privé, puis on pose la validation comme le fait la page privée et l'exécution
aboutit. Et le journal d'audit porte bien les lignes d'aperçu, d'exécution et
de refus, attribuées à la clé.

## Les pièces

| Fichier | Rôle |
| --- | --- |
| `verifier.sh` | l'enchaînement et les vérifications |
| `preparer-site.sh` | installe un SPIP neuf en SQLite, par son propre installeur piloté en HTTP |
| `fabriquer-source.sh` | fabrique la source de plugins et les archives, servies en local |
| `spip/amorce.php` | amorce SPIP en ligne de commande, partagée |
| `spip/etape.php` | une étape du parcours d'installation, dans son propre processus |
| `spip/connecteur.php` | le parcours D : clé, aperçu, écriture confirmée, refus |

Deux partis pris valent d'être explicités.

**L'installation de SPIP passe par l'installeur de SPIP**, pilotée en HTTP,
plutôt que par un `connect.php` écrit à la main : c'est le seul chemin qui pose
vraiment toutes les métas et toutes les tables, et qui se mettrait à échouer si
SPIP changeait sa procédure — ce qu'on veut savoir.

**Chaque étape est un processus distinct**, et ce n'est pas un détail. Sur un
site, chaque action de SVP est une requête à part, et plusieurs mécanismes de
SPIP se comportent autrement si on enchaîne tout dans la même requête : cache
des pipelines, cache des métas, mémoïsation de `sous_repertoire()`. Tester
d'une seule traite donne des résultats que personne ne rencontre — dans un
sens comme dans l'autre.

La source est fabriquée par `tools/generer-depot.php`, celui qui produit la
vraie, et les archives par le même `git archive` que GitHub emploie. C'est donc
le format réel qui est mis à l'épreuve, pas une imitation écrite pour
l'occasion. Seule l'adresse des archives est réécrite vers le serveur local.
