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

	// Clés API personnelles.
	$cles = [
		'id_cle' => 'bigint(21) NOT NULL',
		'id_auteur' => "bigint(21) DEFAULT '0' NOT NULL",
		'libelle' => "varchar(255) DEFAULT '' NOT NULL",
		'prefixe' => "varchar(16) DEFAULT '' NOT NULL",
		'empreinte' => "varchar(64) DEFAULT '' NOT NULL",
		'portee' => "text DEFAULT '' NOT NULL",
		'date' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'date_derniere' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'appels' => "bigint(21) DEFAULT '0' NOT NULL",
		'ip_derniere' => "varchar(64) DEFAULT '' NOT NULL",
		'client_derniere' => "varchar(255) DEFAULT '' NOT NULL",
		'statut' => "varchar(10) DEFAULT 'actif' NOT NULL",
		'maj' => 'TIMESTAMP',
	];
	$cles_key = [
		'PRIMARY KEY' => 'id_cle',
		'KEY prefixe' => 'prefixe',
		'KEY id_auteur' => 'id_auteur',
		'KEY statut' => 'statut',
	];
	$tables['spip_mcp_cles'] = ['field' => &$cles, 'key' => &$cles_key];

	// Clients OAuth (enregistrement dynamique).
	$clients = [
		'id_client' => 'bigint(21) NOT NULL',
		'client_id' => "varchar(64) DEFAULT '' NOT NULL",
		'empreinte_secret' => "varchar(64) DEFAULT '' NOT NULL",
		'nom' => "varchar(255) DEFAULT '' NOT NULL",
		'redirections' => "text DEFAULT '' NOT NULL",
		'metadonnees' => "text DEFAULT '' NOT NULL",
		'date' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'date_derniere' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'statut' => "varchar(10) DEFAULT 'actif' NOT NULL",
		'maj' => 'TIMESTAMP',
	];
	$clients_key = [
		'PRIMARY KEY' => 'id_client',
		'KEY client_id' => 'client_id',
	];
	$tables['spip_mcp_clients'] = ['field' => &$clients, 'key' => &$clients_key];

	// Jetons OAuth : codes, accès, rafraîchissement.
	$jetons = [
		'id_jeton' => 'bigint(21) NOT NULL',
		'type' => "varchar(16) DEFAULT '' NOT NULL",
		'prefixe' => "varchar(16) DEFAULT '' NOT NULL",
		'empreinte' => "varchar(64) DEFAULT '' NOT NULL",
		'client_id' => "varchar(64) DEFAULT '' NOT NULL",
		'id_auteur' => "bigint(21) DEFAULT '0' NOT NULL",
		'id_cle' => "bigint(21) DEFAULT '0' NOT NULL",
		'portee' => "text DEFAULT '' NOT NULL",
		'defi' => "varchar(128) DEFAULT '' NOT NULL",
		'defi_methode' => "varchar(10) DEFAULT '' NOT NULL",
		'redirection' => "text DEFAULT '' NOT NULL",
		'ressource' => "text DEFAULT '' NOT NULL",
		'date' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'date_expiration' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'statut' => "varchar(10) DEFAULT 'actif' NOT NULL",
		'maj' => 'TIMESTAMP',
	];
	$jetons_key = [
		'PRIMARY KEY' => 'id_jeton',
		'KEY prefixe' => 'prefixe',
		'KEY type' => 'type',
		'KEY id_auteur' => 'id_auteur',
		'KEY date_expiration' => 'date_expiration',
	];
	$tables['spip_mcp_jetons'] = ['field' => &$jetons, 'key' => &$jetons_key];

	// Aperçus en attente de confirmation.
	$apercus = [
		'id_apercu' => 'bigint(21) NOT NULL',
		'prefixe' => "varchar(16) DEFAULT '' NOT NULL",
		'empreinte' => "varchar(64) DEFAULT '' NOT NULL",
		'id_auteur' => "bigint(21) DEFAULT '0' NOT NULL",
		'id_cle' => "bigint(21) DEFAULT '0' NOT NULL",
		'outil' => "varchar(64) DEFAULT '' NOT NULL",
		'objet' => "varchar(30) DEFAULT '' NOT NULL",
		'id_objet' => "bigint(21) DEFAULT '0' NOT NULL",
		'arguments' => "longtext DEFAULT '' NOT NULL",
		'empreinte_arguments' => "varchar(64) DEFAULT '' NOT NULL",
		'apercu' => "longtext DEFAULT '' NOT NULL",
		'resume' => "text DEFAULT '' NOT NULL",
		'date' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'date_expiration' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'statut' => "varchar(16) DEFAULT 'attente' NOT NULL",
		'maj' => 'TIMESTAMP',
	];
	$apercus_key = [
		'PRIMARY KEY' => 'id_apercu',
		'KEY prefixe' => 'prefixe',
		'KEY id_auteur' => 'id_auteur',
		'KEY statut' => 'statut',
		'KEY date_expiration' => 'date_expiration',
	];
	$tables['spip_mcp_apercus'] = ['field' => &$apercus, 'key' => &$apercus_key];

	// Journal d'audit.
	$journal = [
		'id_entree' => 'bigint(21) NOT NULL',
		'date' => "datetime DEFAULT '0000-00-00 00:00:00' NOT NULL",
		'id_auteur' => "bigint(21) DEFAULT '0' NOT NULL",
		'id_cle' => "bigint(21) DEFAULT '0' NOT NULL",
		'outil' => "varchar(64) DEFAULT '' NOT NULL",
		'phase' => "varchar(16) DEFAULT '' NOT NULL",
		'objet' => "varchar(30) DEFAULT '' NOT NULL",
		'id_objet' => "bigint(21) DEFAULT '0' NOT NULL",
		'arguments' => "longtext DEFAULT '' NOT NULL",
		'resultat' => "text DEFAULT '' NOT NULL",
		'succes' => "varchar(3) DEFAULT 'oui' NOT NULL",
		'ip' => "varchar(64) DEFAULT '' NOT NULL",
		'client' => "varchar(255) DEFAULT '' NOT NULL",
		'duree' => "integer DEFAULT '0' NOT NULL",
		'maj' => 'TIMESTAMP',
	];
	$journal_key = [
		'PRIMARY KEY' => 'id_entree',
		'KEY date' => 'date',
		'KEY id_auteur' => 'id_auteur',
		'KEY outil' => 'outil',
		'KEY phase' => 'phase',
	];
	$tables['spip_mcp_journal'] = ['field' => &$journal, 'key' => &$journal_key];

	return $tables;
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
