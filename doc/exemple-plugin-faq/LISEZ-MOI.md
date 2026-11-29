# Brancher son plugin de FAQ sur le serveur MCP

Ce plugin minimal, mais fonctionnel, montre comment un plugin de FAQ déclare
son rangement au serveur MCP. Il est le support du test qui valide le point
d'extension : une fois activé, les outils `lire_faq` et `definir_faq`
apparaissent dans `tools/list` et écrivent dans la table déclarée.

Le branchement tient en un pipeline, dans `faqtest_pipelines.php` :

```php
function faqtest_mcp_declarer_faq($declaration) {
    return [
        'genre' => 'table',
        'table' => 'spip_faq',
        'colonnes' => ['id_faq', 'objet', 'id_objet', 'question', 'reponse', 'rang', 'maj'],
        'champ_question' => 'question',
        'champ_reponse' => 'reponse',
        'champ_rang' => 'rang',
    ];
}
```

et sa déclaration dans `paquet.xml` :

```xml
<pipeline nom="mcp_declarer_faq" inclure="faqtest_pipelines.php" />
```

La table doit porter les colonnes `objet` et `id_objet` : c'est par elles que
le serveur retrouve la FAQ d'un article ou d'une rubrique. `champ_rang` est
facultatif ; sans lui, l'ordre d'affichage suit l'ordre alphabétique des
questions.

L'autre forme possible, pour un plugin qui range sa FAQ dans un champ extra :

```php
function monplugin_mcp_declarer_faq($declaration) {
    return ['genre' => 'champ', 'champ' => 'faq_json'];
}
```

Le serveur y écrit alors du JSON, par l'API d'édition de SPIP, et sait relire
aussi bien du JSON qu'un ancien `serialize()`.

Ce dossier est un exemple : ne l'installez pas sur un site de production, il
ne fournit aucune interface de saisie.
