<?php

/**
 * Serveur MCP pour SPIP — constantes et réglages précoces.
 *
 * Chargé très tôt, avant que la base de données ne soit disponible :
 * on ne fait ici que définir des constantes surchargeables depuis
 * `config/mes_options.php`.
 *
 * @package SPIP\MCP\Options
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/** Version du plugin, utilisée dans la réponse `initialize` du protocole. */
if (!defined('_MCP_VERSION')) {
	define('_MCP_VERSION', '1.0.0');
}

/**
 * Révisions du protocole MCP acceptées, de la plus récente à la plus ancienne.
 * La première est celle que le serveur annonce par défaut.
 */
if (!defined('_MCP_PROTOCOLES')) {
	define('_MCP_PROTOCOLES', '2025-06-18,2025-03-26,2024-11-05');
}

/** Durée de validité d'un jeton d'aperçu, en secondes. */
if (!defined('_MCP_APERCU_DUREE')) {
	define('_MCP_APERCU_DUREE', 900);
}

/** Durée de validité d'un jeton d'accès OAuth, en secondes. */
if (!defined('_MCP_ACCES_DUREE')) {
	define('_MCP_ACCES_DUREE', 3600);
}

/** Durée de validité d'un jeton de rafraîchissement OAuth, en secondes. */
if (!defined('_MCP_REFRESH_DUREE')) {
	define('_MCP_REFRESH_DUREE', 2592000);
}

/** Durée de validité d'un code d'autorisation OAuth, en secondes. */
if (!defined('_MCP_CODE_DUREE')) {
	define('_MCP_CODE_DUREE', 120);
}

/** Nombre maximum d'objets renvoyés par un outil de listing. */
if (!defined('_MCP_LIMITE_MAX')) {
	define('_MCP_LIMITE_MAX', 200);
}

/** Limite par défaut d'un outil de listing. */
if (!defined('_MCP_LIMITE_DEFAUT')) {
	define('_MCP_LIMITE_DEFAUT', 25);
}

/** Taille maximale, en octets, du corps d'une requête JSON-RPC. */
if (!defined('_MCP_CORPS_MAX')) {
	define('_MCP_CORPS_MAX', 2097152);
}

/** Taille maximale, en octets, d'un document importé par URL. */
if (!defined('_MCP_DOCUMENT_MAX')) {
	define('_MCP_DOCUMENT_MAX', 33554432);
}

/** Taille maximale, en octets, d'un document importé en base64. */
if (!defined('_MCP_DOCUMENT_BASE64_MAX')) {
	define('_MCP_DOCUMENT_BASE64_MAX', 262144);
}

/**
 * Nombre d'appels autorisés par clé et par minute.
 * 0 désactive la limitation.
 */
if (!defined('_MCP_DEBIT_MINUTE')) {
	define('_MCP_DEBIT_MINUTE', 120);
}

/**
 * En-tête HTTP partagé exigé devant le serveur.
 * Si défini (par exemple via une règle Cloudflare qui l'ajoute), toute requête
 * dépourvue de cet en-tête est refusée avant toute authentification.
 * Format : 'Nom-De-L-Entete: valeur-secrete'
 */
if (!defined('_MCP_ENTETE_PARTAGEE')) {
	define('_MCP_ENTETE_PARTAGEE', '');
}

/** Journalise le corps des requêtes dans spip_mcp_journal. */
if (!defined('_MCP_JOURNAL_ARGUMENTS')) {
	define('_MCP_JOURNAL_ARGUMENTS', true);
}

/** Durée de conservation du journal, en jours. */
if (!defined('_MCP_JOURNAL_JOURS')) {
	define('_MCP_JOURNAL_JOURS', 90);
}

/**
 * Tables jamais exposées par la détection automatique des objets éditoriaux,
 * même si elles sont déclarées comme objets. Séparées par des virgules.
 */
if (!defined('_MCP_OBJETS_EXCLUS')) {
	define(
		'_MCP_OBJETS_EXCLUS',
		'spip_jobs,spip_meta,spip_resultats,spip_referers,spip_referers_articles,'
		. 'spip_visites,spip_visites_articles,spip_versions,spip_versions_fragments,'
		. 'spip_mcp_cles,spip_mcp_clients,spip_mcp_jetons,spip_mcp_apercus,spip_mcp_journal'
	);
}
