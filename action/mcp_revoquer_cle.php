<?php

/**
 * Serveur MCP — révocation d'une clé API.
 *
 * Action sécurisée de l'espace privé : le jeton CSRF de SPIP protège l'appel,
 * et l'autorisation vérifie que la clé appartient bien à qui la révoque.
 *
 * @package SPIP\MCP\Action
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Révoquer une clé API et tous les jetons OAuth qui en découlent.
 *
 * @param string|null $arg
 * @return void
 */
function action_mcp_revoquer_cle_dist($arg = null) {
	if ($arg === null) {
		$securiser_action = charger_fonction('securiser_action', 'inc');
		$arg = $securiser_action();
	}
	$id_cle = (int) $arg;
	if (!$id_cle) {
		return;
	}

	include_spip('inc/autoriser');
	if (!autoriser('supprimer', 'mcpcle', $id_cle)) {
		spip_log(
			'Révocation de la clé MCP ' . $id_cle . ' refusée à l’auteur '
			. (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0),
			'mcp' . _LOG_INFO_IMPORTANTE
		);

		return;
	}

	include_spip('inc/mcp_http');
	include_spip('inc/mcp_auth');
	mcp_cle_revoquer($id_cle);

	spip_log(
		'Clé API MCP ' . $id_cle . ' révoquée par l’auteur '
		. (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0),
		'mcp' . _LOG_INFO_IMPORTANTE
	);
}
