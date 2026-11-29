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

/**
 * Déclarer la tâche périodique de purge.
 *
 * Passer par ce pipeline plutôt que par `<genie>` dans le `paquet.xml` : SPIP
 * résout le `<genie>` au moment où il compile le cache des plugins, c'est-à-dire
 * à l'activation, alors que le registre des chemins du plugin n'est pas encore
 * en place. La tâche était alors écartée en silence — « Fonction
 * genie_mcp_purger introuvable » dans le journal — et ne revenait qu'à la
 * reconstruction suivante du cache. Le pipeline, lui, est lu à l'exécution.
 *
 * @param array $taches Tâches déjà déclarées, nom => période en secondes.
 * @return array
 */
function mcp_taches_generales_cron($taches) {
	$taches['mcp_purger'] = 3600;

	return $taches;
}
