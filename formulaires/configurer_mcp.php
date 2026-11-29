<?php

/**
 * Serveur MCP — formulaire de configuration.
 *
 * @package SPIP\MCP\Formulaires
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_auth');
include_spip('inc/mcp_objets');

/**
 * Charger les réglages.
 *
 * @return array
 */
function formulaires_configurer_mcp_charger_dist() {
	include_spip('inc/autoriser');
	if (!autoriser('mcp_configurer')) {
		return false;
	}
	include_spip('inc/config');
	$config = (array) lire_config('mcp', []);

	$types = [];
	foreach (mcp_objets_detecter() as $type => $objet) {
		$types[$type] = $objet['libelle_pluriel'] . ' (' . $type . ')';
	}

	return [
		'validation' => (string) ($config['validation'] ?? 'irreversible'),
		'apercu_lectures_sensibles' => (string) ($config['apercu_lectures_sensibles'] ?? 'oui'),
		'apercu_lien_html' => (string) ($config['apercu_lien_html'] ?? 'oui'),
		'objets_dynamiques' => (string) ($config['objets_dynamiques'] ?? 'oui'),
		'suppression_definitive' => (string) ($config['suppression_definitive'] ?? 'non'),
		'journal_lectures' => (string) ($config['journal_lectures'] ?? 'oui'),
		'statuts_autorises' => (array) ($config['statuts_autorises'] ?? ['0minirezo', '1comite']),
		'objets_refuses' => (array) ($config['objets_refuses'] ?? []),
		'reecriture_api' => (string) ($config['reecriture_api'] ?? 'oui'),
		'_types' => $types,
		'_adresse' => mcp_url_endpoint(),
	];
}

/**
 * Vérifier les réglages.
 *
 * @return array
 */
function formulaires_configurer_mcp_verifier_dist() {
	$erreurs = [];

	$validation = (string) (_request('validation') ?? '');
	if (!in_array($validation, ['toujours', 'irreversible', 'jamais'], true)) {
		$erreurs['validation'] = _T('mcp:erreur_valeur_invalide');
	}
	$statuts = (array) (_request('statuts_autorises') ?? []);
	$statuts = array_intersect(['0minirezo', '1comite', '6forum'], $statuts);
	if (!$statuts) {
		$erreurs['statuts_autorises'] = _T('mcp:erreur_statuts_obligatoires');
	}

	return $erreurs;
}

/**
 * Enregistrer les réglages.
 *
 * @return array
 */
function formulaires_configurer_mcp_traiter_dist() {
	include_spip('inc/autoriser');
	if (!autoriser('mcp_configurer')) {
		return ['message_erreur' => _T('mcp:erreur_droits')];
	}
	include_spip('inc/config');

	$config = (array) lire_config('mcp', []);
	$config['validation'] = (string) (_request('validation') ?? 'irreversible');
	foreach ([
		'apercu_lectures_sensibles',
		'apercu_lien_html',
		'objets_dynamiques',
		'suppression_definitive',
		'journal_lectures',
		'reecriture_api',
	] as $drapeau) {
		$config[$drapeau] = _request($drapeau) ? 'oui' : 'non';
	}
	$config['statuts_autorises'] = array_values(array_intersect(
		['0minirezo', '1comite', '6forum'],
		(array) (_request('statuts_autorises') ?? [])
	));
	$config['objets_refuses'] = array_values(array_filter(
		array_map('strval', (array) (_request('objets_refuses') ?? []))
	));

	ecrire_config('mcp', $config);

	spip_log(
		'Configuration du serveur MCP modifiée par l’auteur '
		. (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0)
		. ' : validation=' . $config['validation']
		. ', suppression_definitive=' . $config['suppression_definitive'],
		'mcp' . _LOG_INFO_IMPORTANTE
	);

	return ['message_ok' => _T('mcp:config_enregistree')];
}
