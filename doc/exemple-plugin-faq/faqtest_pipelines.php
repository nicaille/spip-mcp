<?php
if (!defined('_ECRIRE_INC_VERSION')) { return; }

/**
 * Déclarer au serveur MCP où ce site range ses FAQ.
 *
 * C'est exactement le branchement que la documentation du plugin MCP propose
 * aux plugins de FAQ existants.
 */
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
