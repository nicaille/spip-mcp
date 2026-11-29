<?php

/**
 * Serveur MCP — filtres et fonctions pour les squelettes.
 *
 * @package SPIP\MCP\Fonctions
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Libellé lisible d'une portée de clé API.
 *
 * @param string $portee Liste JSON ou liste séparée par des virgules.
 * @return string
 */
function filtre_mcp_portee_lisible($portee) {
	include_spip('inc/mcp_http');
	include_spip('inc/mcp_auth');

	$liste = json_decode((string) $portee, true);
	if (!is_array($liste)) {
		$liste = array_filter(array_map('trim', explode(',', (string) $portee)));
	}
	$libelles = mcp_portees_disponibles();
	$sortie = [];
	foreach ($liste as $code) {
		$texte = mcp_traduire((string) ($libelles[$code] ?? ''));
		$sortie[] = $texte !== '' ? $texte : (string) $code;
	}

	return implode(', ', $sortie);
}

/**
 * Libellé lisible d'une phase du journal.
 *
 * @param string $phase
 * @return string
 */
function filtre_mcp_phase_lisible($phase) {
	include_spip('inc/mcp_http');

	$phases = [
		'apercu' => 'mcp:phase_apercu',
		'execution' => 'mcp:phase_execution',
		'refus' => 'mcp:phase_refus',
		'erreur' => 'mcp:phase_erreur',
		'lecture' => 'mcp:phase_lecture',
	];
	$texte = mcp_traduire((string) ($phases[(string) $phase] ?? ''));

	return $texte !== '' ? $texte : (string) $phase;
}

/**
 * Libellé lisible du statut d'un aperçu.
 *
 * @param string $statut
 * @return string
 */
function filtre_mcp_statut_apercu($statut) {
	include_spip('inc/mcp_http');

	$statuts = [
		'attente' => 'mcp:apercu_attente',
		'valide' => 'mcp:apercu_valide',
		'consomme' => 'mcp:apercu_consomme',
		'refuse' => 'mcp:apercu_refuse',
		'expire' => 'mcp:apercu_expire',
	];
	$texte = mcp_traduire((string) ($statuts[(string) $statut] ?? ''));

	return $texte !== '' ? $texte : (string) $statut;
}

/**
 * Adresse du point d'entrée MCP, pour l'afficher dans l'espace privé.
 *
 * @param string $chemin
 * @return string
 */
function mcp_adresse_serveur($chemin = '') {
	include_spip('inc/mcp_http');

	return mcp_url_endpoint((string) $chemin);
}
