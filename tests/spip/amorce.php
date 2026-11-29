<?php

/**
 * Amorcer SPIP en ligne de commande, sur un site de test.
 *
 * Attend le dossier du site en premier argument. Prépare une requête
 * crédible — l'hôte doit correspondre à celui du site, sinon la protection de
 * SPIP contre les requêtes vers le réseau local refuse la source servie en
 * local — puis charge ce dont les étapes ont besoin et prend l'identité de
 * l'administratrice, car SVP vérifie les droits.
 */

$site = $GLOBALS['argv'][1] ?? '';
if (!$site || !is_dir($site)) {
	fwrite(STDERR, "premier argument attendu : le dossier d'un site de test\n");
	exit(2);
}
$site = realpath($site);

define('PORT_SITE', getenv('PORT_SITE') ?: '8088');
define('PORT_SOURCE', getenv('PORT_SOURCE') ?: '8080');
define('URL_SITE', 'http://127.0.0.1:' . PORT_SITE);

chdir($site);
$_SERVER['SCRIPT_FILENAME'] = $site . '/spip.php';
$_SERVER['SCRIPT_NAME'] = '/spip.php';
$_SERVER['REQUEST_URI'] = '/spip.php';
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . PORT_SITE;
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = PORT_SITE;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = $_POST = $_REQUEST = [];

require $site . '/vendor/autoload.php';
require $site . '/ecrire/inc_version.php';

include_spip('inc/filtres');
include_spip('inc/filtres_dates');
include_spip('inc/filtres_boites');
include_spip('inc/autoriser');
include_spip('inc/config');
include_spip('base/abstract_sql');
include_spip('inc/plugin');
include_spip('inc/svp_depoter_distant');
include_spip('inc/svp_depoter_local');
include_spip('inc/svp_actionner');
include_spip('svp_fonctions'); // denormaliser_version()

/** Agir au nom de l'administratrice du site. */
$compte = sql_fetsel('*', 'spip_auteurs', 'statut=' . sql_quote('0minirezo'));
if (!$compte) {
	fwrite(STDERR, "aucun compte d'administration sur ce site\n");
	exit(2);
}
$GLOBALS['visiteur_session'] = $GLOBALS['auteur_session'] = $compte;

const TABLES_MCP = [
	'spip_mcp_cles',
	'spip_mcp_clients',
	'spip_mcp_jetons',
	'spip_mcp_apercus',
	'spip_mcp_journal',
];
