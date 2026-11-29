<?php

/**
 * Installation, mise à jour et désinstallation du plugin Serveur MCP.
 *
 * @package SPIP\MCP\Installation
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Création et mise à jour des tables.
 *
 * @param string $nom_meta_base_version
 * @param string $version_cible
 * @return void
 */
function mcp_upgrade($nom_meta_base_version, $version_cible) {
	$tables = [
		'spip_mcp_cles',
		'spip_mcp_clients',
		'spip_mcp_jetons',
		'spip_mcp_apercus',
		'spip_mcp_journal',
	];

	$maj = [];
	$maj['create'] = [
		['maj_tables', $tables],
		['mcp_installer_configuration_defaut'],
	];

	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

/**
 * Réglages par défaut posés à l'installation.
 *
 * Volontairement restrictifs : aucune écriture n'est possible sans qu'une clé
 * API ait été créée, et l'aperçu avant exécution est actif pour toutes les
 * écritures sans possibilité de le désactiver globalement.
 *
 * @return void
 */
function mcp_installer_configuration_defaut() {
	include_spip('inc/config');
	$config = lire_config('mcp', []);
	if (!is_array($config)) {
		$config = [];
	}
	$defaut = [
		// Statuts d'auteur autorisés à créer une clé API.
		'statuts_autorises' => ['0minirezo', '1comite'],
		// Exiger un aperçu confirmé pour les lectures sensibles
		// (export de réponses de formulaire, téléchargement de document,
		// listing des auteurs avec adresses courriel).
		'apercu_lectures_sensibles' => 'oui',
		// Joindre à chaque aperçu un lien vers le rendu HTML dans SPIP.
		'apercu_lien_html' => 'oui',
		// Exposer les objets éditoriaux détectés automatiquement.
		'objets_dynamiques' => 'oui',
		// Types d'objets explicitement interdits, en plus de _MCP_OBJETS_EXCLUS.
		'objets_refuses' => [],
		// Autoriser la suppression définitive (sinon : corbeille uniquement).
		'suppression_definitive' => 'non',
		// Journaliser les appels en lecture.
		'journal_lectures' => 'oui',
	];
	foreach ($defaut as $cle => $valeur) {
		if (!isset($config[$cle])) {
			$config[$cle] = $valeur;
		}
	}
	ecrire_config('mcp', $config);
}

/**
 * Suppression des tables à la désinstallation.
 *
 * @param string $nom_meta_base_version
 * @return void
 */
function mcp_vider_tables($nom_meta_base_version) {
	sql_drop_table('spip_mcp_cles', true);
	sql_drop_table('spip_mcp_clients', true);
	sql_drop_table('spip_mcp_jetons', true);
	sql_drop_table('spip_mcp_apercus', true);
	sql_drop_table('spip_mcp_journal', true);

	include_spip('inc/config');
	effacer_config('mcp');
	effacer_meta($nom_meta_base_version);
}
