<?php

/**
 * Une étape du parcours d'installation, dans son propre processus.
 *
 *   php tests/spip/etape.php <dossier du site> <étape> [argument]
 *
 * Un processus par étape, et ce n'est pas un détail : sur un site, chaque
 * action de SVP est une requête distincte, et plusieurs mécanismes de SPIP —
 * cache des pipelines, cache des métas, mémoïsation de `sous_repertoire()` —
 * se comportent autrement si on enchaîne tout dans la même requête. Tester
 * d'une seule traite donnerait des résultats que personne ne rencontre.
 *
 * Étapes : source, installer [version|premiere|derniere], tables, maj, etat,
 * cron, purger.
 */

$site = $argv[1] ?? '';
$etape = $argv[2] ?? '';
$argument = $argv[3] ?? '';
$port = getenv('PORT_SITE') ?: '8088';
$port_source = getenv('PORT_SOURCE') ?: '8080';

if (!$site || !is_dir($site) || !$etape) {
	fwrite(STDERR, "usage : php tests/spip/etape.php <site> <etape> [argument]\n");
	exit(2);
}

// Amorcer SPIP comme une requête du site lui-même : l'hôte doit correspondre,
// sinon la protection contre les requêtes vers le réseau local refuse la
// source servie en local.
chdir($site);
$_SERVER['SCRIPT_FILENAME'] = $site . '/spip.php';
$_SERVER['SCRIPT_NAME'] = '/spip.php';
$_SERVER['REQUEST_URI'] = '/spip.php';
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $port;
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = $port;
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

/** Agir au nom de l'administratrice du site : SVP vérifie les droits. */
$compte = sql_fetsel('*', 'spip_auteurs', 'statut=' . sql_quote('0minirezo'));
$GLOBALS['visiteur_session'] = $GLOBALS['auteur_session'] = $compte;

const TABLES = [
	'spip_mcp_cles',
	'spip_mcp_clients',
	'spip_mcp_jetons',
	'spip_mcp_apercus',
	'spip_mcp_journal',
];

function source(): string {
	return 'http://127.0.0.1:' . (getenv('PORT_SOURCE') ?: '8080') . '/depot.xml';
}

function paquet_local(): ?array {
	svp_actualiser_paquets_locaux(true);
	$ligne = sql_fetsel(
		'p.id_paquet, p.version, p.actif, p.src_archive, p.maj_version',
		'spip_paquets AS p JOIN spip_plugins AS pl ON pl.id_plugin = p.id_plugin',
		'p.id_depot = 0 AND ' . sql_in('pl.prefixe', ['MCP', 'mcp'])
	);

	return $ligne ?: null;
}

function actionner(array $todo): bool {
	$actionneur = new Actionneur();
	$actionneur->ajouter_actions($todo);
	$actionneur->sauver_actions();
	$tours = 0;
	$tout_va_bien = true;
	while ($actionneur->one_action() && ++$tours < 30) {
		$actionneur->sauver_actions();
	}
	foreach ($actionneur->done as $faite) {
		printf(
			"  %s sur %s %s : %s%s\n",
			$faite['todo'],
			$faite['p'],
			$faite['v'],
			$faite['done'] ? 'ok' : 'ECHEC',
			isset($faite['dossier']) ? ' → ' . $faite['dossier'] : ''
		);
		$tout_va_bien = $tout_va_bien && $faite['done'];
	}
	foreach ((array) $actionneur->err as $erreur) {
		echo '  ERREUR : ' . (is_array($erreur) ? json_encode($erreur, JSON_UNESCAPED_UNICODE) : $erreur) . "\n";
		$tout_va_bien = false;
	}

	return $tout_va_bien;
}

switch ($etape) {
	case 'source':
		$erreur = '';
		if (!svp_ajouter_depot(source(), $erreur)) {
			echo "ECHEC source refusee : $erreur\n";
			exit(1);
		}
		$versions = sql_allfetsel('p.version', 'spip_paquets AS p', 'p.id_depot > 0', '', 'p.version');
		if (!$versions) {
			echo "ECHEC la source n'annonce aucun paquet\n";
			exit(1);
		}
		echo 'source lue — versions annoncees : '
			. implode(', ', array_map('denormaliser_version', array_column($versions, 'version'))) . "\n";
		break;

	case 'installer':
		$ou = 'p.id_depot > 0';
		$tri = 'p.version DESC';
		$limite = '';
		if ($argument === 'precedente') {
			// L'avant-dernière : c'est de celle-là qu'un site se met à jour.
			$limite = '1,1';
		} elseif ($argument === 'premiere') {
			$tri = 'p.version';
		} elseif ($argument !== '' && $argument !== 'derniere') {
			$ou .= ' AND p.version = ' . sql_quote($argument);
		}
		$paquet = sql_fetsel('p.id_paquet, p.version', 'spip_paquets AS p', $ou, '', $tri, $limite);
		if (!$paquet) {
			echo "ECHEC version « $argument » absente de la source\n";
			exit(1);
		}
		echo 'installation de ' . denormaliser_version($paquet['version']) . "\n";
		exit(actionner([$paquet['id_paquet'] => 'geton']) ? 0 : 1);

	case 'tables':
		// SPIP installe les plugins en affichant son compte rendu : on le
		// relaie tel quel, c'est ce qu'une personne verrait.
		@unlink(_DIR_TMP . 'meta_cache.php');
		ob_start();
		plugin_installes_meta();
		$rendu = ob_get_clean();
		$rendu = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($rendu), ENT_QUOTES, 'UTF-8')));
		echo 'compte rendu : ' . ($rendu !== '' ? $rendu : '(rien de nouveau a installer)') . "\n";
		break;

	case 'maj':
		$local = paquet_local();
		if (!$local) {
			echo "ECHEC aucun paquet local\n";
			exit(1);
		}
		if (!$local['maj_version']) {
			echo "aucune mise a jour annoncee\n";
			exit(1);
		}
		echo 'mise a jour annoncee : ' . denormaliser_version($local['maj_version']) . "\n";
		exit(actionner([$local['id_paquet'] => 'up']) ? 0 : 1);

	case 'etat':
		$local = paquet_local();
		$creees = 0;
		foreach (TABLES as $table) {
			if (sql_showtable($table, true)) {
				$creees++;
			}
		}
		// Les versions sont stockées normalisées (001.000.002) : on les rend
		// lisibles ici plutôt que de les démêler en shell.
		printf(
			"version=%s dossier=%s actif=%s maj=%s tables=%d/%d schema=%s\n",
			isset($local['version']) ? denormaliser_version($local['version']) : '-',
			$local['src_archive'] ?? '-',
			$local['actif'] ?? '-',
			!empty($local['maj_version']) ? denormaliser_version($local['maj_version']) : '-',
			$creees,
			count(TABLES),
			sql_getfetsel('valeur', 'spip_meta', 'nom=' . sql_quote('mcp_base_version')) ?: '-'
		);
		break;

	case 'cron':
		$taches = pipeline('taches_generales_cron', []);
		$fonction = charger_fonction('mcp_purger', 'genie', true);
		printf(
			"tache=%s fonction=%s\n",
			$taches['mcp_purger'] ?? '-',
			$fonction ?: '-'
		);
		break;

	case 'purger':
		$fonction = charger_fonction('mcp_purger', 'genie', true);
		if (!$fonction) {
			echo "ECHEC tache de purge introuvable\n";
			exit(1);
		}
		echo 'purge : ' . var_export($fonction(time() - 7200), true) . "\n";
		break;

	case 'temoin':
		// Déposer une ligne et modifier un réglage, pour vérifier après la mise
		// à jour que rien n'a été emporté.
		sql_insertq('spip_mcp_journal', [
			'outil' => 'temoin_avant_maj',
			'phase' => 'lecture',
			'date' => date('Y-m-d H:i:s'),
		]);
		ecrire_config('mcp/journal_lectures', 'non');
		echo "temoin pose\n";
		break;

	case 'temoin-verifier':
		printf(
			"temoin=%d reglage=%s\n",
			sql_countsel('spip_mcp_journal', 'outil=' . sql_quote('temoin_avant_maj')),
			lire_config('mcp/journal_lectures') ?: '-'
		);
		break;

	default:
		fwrite(STDERR, "etape inconnue : $etape\n");
		exit(2);
}
