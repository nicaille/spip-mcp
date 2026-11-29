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
	$maj = [];
	$maj['create'] = [
		['mcp_creer_tables'],
		['mcp_installer_configuration_defaut'],
	];

	// Réparation. Jusqu'en 1.0.0, l'installation pouvait enregistrer sa version
	// sans avoir créé une seule table (voir `mcp_creer_tables`). Un site dans
	// cet état ne s'en sortait pas en se mettant à jour, puisque le schéma
	// n'avait pas bougé : il faut une montée de schéma pour que SPIP repasse.
	// Sur une installation saine, repasser ne touche rien — les tables sont
	// créées « ou mises à niveau », et les réglages existants sont conservés.
	$maj['1.0.1'] = [
		['mcp_creer_tables'],
		['mcp_installer_configuration_defaut'],
	];

	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

/**
 * Créer ou mettre à niveau les tables du plugin.
 *
 * On lit la déclaration directement dans `base/mcp.php` au lieu de passer par
 * `maj_tables()`, qui la demande au pipeline `declarer_tables_principales`.
 * Juste après l'activation du plugin, le cache des pipelines peut être en
 * retard d'une requête : la déclaration n'est alors pas visible, aucune table
 * n'est créée — sans erreur — et la version est pourtant enregistrée, si bien
 * que l'installation n'est jamais reprise. Le plugin se retrouve actif et
 * inutilisable, et il faut vider la meta à la main pour s'en sortir.
 *
 * La déclaration du plugin est ici, dans le même paquet : autant la lire.
 *
 * @return void
 */
function mcp_creer_tables() {
	include_spip('base/create');
	include_spip('base/abstract_sql');

	// La description est lue par le chemin du fichier, et non par le pipeline
	// `declarer_tables_principales` : au moment où l'installation suit
	// immédiatement l'activation, le cache des pipelines est en retard d'une
	// requête et la déclaration n'est pas encore visible. Le fichier rend un
	// tableau et ne déclare rien, de sorte que la version précédente du plugin,
	// chargée dans la même requête lors d'une mise à jour, ne gêne pas.
	$tables = (array) (include __DIR__ . '/base/mcp_description.php');
	foreach ($tables as $table => $description) {
		creer_ou_upgrader_table(
			$table,
			$description,
			base_determine_autoinc($table, $description),
			true
		);
	}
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
