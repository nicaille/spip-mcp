<?php

/**
 * Serveur MCP — formulaire de création d'une clé API.
 *
 * @package SPIP\MCP\Formulaires
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_auth');

/**
 * Charger le formulaire.
 *
 * @return array
 */
function formulaires_mcp_creer_cle_charger_dist() {
	include_spip('inc/autoriser');
	if (!autoriser('creer', 'mcpcle')) {
		return false;
	}

	$portees = [];
	foreach (mcp_portees_disponibles() as $code => $cle) {
		$portees[$code] = _T($cle);
	}

	return [
		'libelle' => '',
		'portee' => ['lecture'],
		'_portees' => $portees,
	];
}

/**
 * Vérifier la saisie.
 *
 * @return array
 */
function formulaires_mcp_creer_cle_verifier_dist() {
	$erreurs = [];

	$libelle = trim((string) (_request('libelle') ?? ''));
	if ($libelle === '') {
		$erreurs['libelle'] = _T('mcp:erreur_libelle_obligatoire');
	} elseif (mb_strlen($libelle) > 180) {
		$erreurs['libelle'] = _T('mcp:erreur_libelle_trop_long');
	}

	$portee = (array) (_request('portee') ?? []);
	$disponibles = array_keys(mcp_portees_disponibles());
	if (!array_intersect($disponibles, $portee)) {
		$erreurs['portee'] = _T('mcp:erreur_portee_obligatoire');
	}

	// Plafond raisonnable : au-delà, c'est qu'on a oublié de révoquer.
	$id_auteur = (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
	$actives = (int) sql_countsel(
		'spip_mcp_cles',
		'id_auteur=' . $id_auteur . " AND statut='actif'"
	);
	if ($actives >= 20) {
		$erreurs['message_erreur'] = _T('mcp:erreur_trop_de_cles');
	}

	return $erreurs;
}

/**
 * Créer la clé et l'afficher une seule fois.
 *
 * @return array
 */
function formulaires_mcp_creer_cle_traiter_dist() {
	include_spip('inc/autoriser');
	if (!autoriser('creer', 'mcpcle')) {
		return ['message_erreur' => _T('mcp:erreur_droits')];
	}

	$id_auteur = (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
	$creee = mcp_cle_creer(
		$id_auteur,
		(string) (_request('libelle') ?? ''),
		(array) (_request('portee') ?? ['lecture'])
	);
	if (!$creee) {
		return ['message_erreur' => _T('mcp:erreur_creation_cle')];
	}

	spip_log(
		'Clé API MCP ' . $creee['id_cle'] . ' créée par l’auteur ' . $id_auteur,
		'mcp' . _LOG_INFO_IMPORTANTE
	);

	// Le secret ne sera plus jamais affiché : on le montre ici, une fois.
	$message = '<p>' . _T('mcp:cle_creee_explication') . '</p>'
		. '<p class="mcp-cle-nouvelle"><code>' . entites_html($creee['cle']) . '</code></p>'
		. '<p>' . _T('mcp:cle_creee_adresse', ['adresse' => entites_html(mcp_url_endpoint())]) . '</p>';

	return [
		'message_ok' => $message,
		'editable' => true,
	];
}
