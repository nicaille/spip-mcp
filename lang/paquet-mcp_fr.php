<?php

/**
 * Serveur MCP — chaînes du paquet (nom, slogan, description).
 *
 * @package SPIP\MCP\Langue
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

$GLOBALS[$GLOBALS['idx_lang']] = [
	'mcp_description' => 'Expose ce site SPIP comme serveur MCP (Model Context Protocol), afin qu’un assistant conversationnel puisse y lire et y écrire avec les droits SPIP de chaque personne.

Trois partis pris :

- **Aucune écriture en un seul appel.** Tout outil qui modifie le site renvoie d’abord un aperçu lisible de ce qui changerait, et un jeton à usage unique. Rien n’est écrit avant un second appel portant ce jeton, et les actions irréversibles exigent en plus un clic humain dans l’espace privé.
- **Les contenus de ce site-là.** Les types d’objets éditoriaux sont découverts à l’exécution à partir des déclarations du cœur et des plugins installés : un site qui gère des événements, des produits ou des fiches de patrimoine les voit apparaître sans qu’une ligne de code change.
- **Les droits de SPIP, pas les siens.** Chaque opération passe par `autoriser()` au nom de l’auteur porteur de la clé, et par les API d’édition du cœur, de sorte que pipelines, versionnage et notifications se déclenchent comme lors d’une saisie manuelle.

Fonctionne derrière un proxy inverse ou Cloudflare : réponses JSON directes sans flux maintenu ouvert, et page de diagnostic qui dit quelle règle poser.',
	'mcp_nom' => 'Serveur MCP',
	'mcp_slogan' => 'Pilotez votre site SPIP depuis un assistant IA, avec aperçu obligatoire avant chaque écriture',
];
