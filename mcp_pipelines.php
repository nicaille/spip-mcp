<?php

/**
 * Serveur MCP — branchements sur les pipelines de SPIP.
 *
 * @package SPIP\MCP\Pipelines
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Ajouter un encart « Clés API MCP » sur la fiche d'un auteur.
 *
 * Permet de voir, depuis la fiche d'une personne, quels accès par assistant
 * elle détient — et de les révoquer.
 *
 * @pipeline affiche_milieu
 * @param array $flux
 * @return array
 */
function mcp_affiche_milieu($flux) {
	$exec = (string) ($flux['args']['exec'] ?? '');
	if ($exec !== 'auteur') {
		return $flux;
	}
	$id_auteur = (int) ($flux['args']['id_auteur'] ?? 0);
	if (!$id_auteur) {
		return $flux;
	}

	include_spip('inc/autoriser');
	$moi = (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
	if ($id_auteur !== $moi && !autoriser('webmestre')) {
		return $flux;
	}

	$cles = sql_countsel(
		'spip_mcp_cles',
		'id_auteur=' . $id_auteur . " AND statut='actif'"
	);
	if (!$cles) {
		return $flux;
	}

	$texte = recuperer_fond('prive/squelettes/inclure/mcp_cles_auteur', [
		'id_auteur' => $id_auteur,
		'cles' => $cles,
	]);
	if ($texte) {
		$flux['data'] .= $texte;
	}

	return $flux;
}
