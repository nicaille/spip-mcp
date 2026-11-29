<?php

/**
 * Déclaration des tables du plugin Serveur MCP.
 *
 * Cinq tables, toutes techniques (aucun objet éditorial n'est créé par
 * ce plugin) :
 *
 * - `spip_mcp_cles`     : clés API personnelles, une par appareil ou application ;
 * - `spip_mcp_clients`  : clients OAuth enregistrés dynamiquement (RFC 7591) ;
 * - `spip_mcp_jetons`   : codes d'autorisation, jetons d'accès et de rafraîchissement ;
 * - `spip_mcp_apercus`  : aperçus en attente de confirmation (le cœur du dispositif) ;
 * - `spip_mcp_journal`  : journal d'audit de tous les appels.
 *
 * Aucun secret n'est stocké en clair : seules des empreintes HMAC-SHA256
 * calculées avec le secret du site sont enregistrées, indexées par un préfixe
 * public afin de rester consultables sans parcourir toute la table.
 *
 * @package SPIP\MCP\Base
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Déclarer les tables principales du plugin.
 *
 * @pipeline declarer_tables_principales
 * @param array $tables
 * @return array
 */
function mcp_declarer_tables_principales($tables) {
	return array_merge($tables, (array) (include __DIR__ . '/mcp_description.php'));
}

/**
 * Déclarer les interfaces du compilateur pour les boucles du plugin.
 *
 * Permet d'écrire `<BOUCLE_x(MCP_CLES){par date}>` dans les squelettes
 * de l'espace privé.
 *
 * @pipeline declarer_tables_interfaces
 * @param array $interfaces
 * @return array
 */
function mcp_declarer_tables_interfaces($interfaces) {
	$interfaces['table_des_tables']['mcp_cles'] = 'mcp_cles';
	$interfaces['table_des_tables']['mcp_clients'] = 'mcp_clients';
	$interfaces['table_des_tables']['mcp_jetons'] = 'mcp_jetons';
	$interfaces['table_des_tables']['mcp_apercus'] = 'mcp_apercus';
	$interfaces['table_des_tables']['mcp_journal'] = 'mcp_journal';

	return $interfaces;
}
