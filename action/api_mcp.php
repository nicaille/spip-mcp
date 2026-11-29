<?php

/**
 * Serveur MCP — point d'entrée HTTP unique.
 *
 * Accessible sans aucune règle de réécriture à ajouter : le `htaccess.txt`
 * livré avec SPIP route déjà `/<nom>.api/<suite>` vers
 * `spip.php?action=api_<nom>&arg=<suite>`. L'adresse du serveur est donc
 * `https://exemple.org/mcp.api/`, et `https://exemple.org/spip.php?action=api_mcp`
 * reste le repli quand la réécriture est absente.
 *
 * Sous-chemins servis :
 *
 *   (racine)                          JSON-RPC 2.0, transport Streamable HTTP
 *   autorisation                      page d'autorisation OAuth
 *   jeton                             délivrance des jetons OAuth
 *   enregistrement                    enregistrement dynamique de client
 *   revocation                        révocation d'un jeton
 *   metadonnees/serveur               métadonnées du serveur d'autorisation
 *   metadonnees/ressource             métadonnées de la ressource protégée
 *   apercu/<jeton>                    page d'aperçu et validation humaine
 *   diagnostic                        auto-diagnostic, réservé aux webmestres
 *
 * @package SPIP\MCP\Action
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Aiguillage du point d'entrée MCP.
 *
 * @return never
 */
function action_api_mcp_dist() {
	include_spip('inc/mcp_http');

	// Garde-fou optionnel : un en-tête secret ajouté par Cloudflare en amont.
	mcp_verifier_entete_partagee();

	// Un client MCP ne sait pas lire une page d'erreur HTML. Or plusieurs
	// fonctions du cœur terminent le hit en affichant une telle page — ainsi
	// charger_fonction() sur un fichier absent. On installe donc un filet :
	// quoi qu'il arrive, ce point d'entrée répond en JSON.
	mcp_installer_filet();

	$chemin = mcp_chemin_demande();

	switch ($chemin) {

		case 'metadonnees/serveur':
		case '.well-known/oauth-authorization-server':
		case '.well-known/openid-configuration':
			include_spip('inc/mcp_oauth');
			mcp_cors('GET, OPTIONS');
			mcp_repondre_json(mcp_oauth_metadonnees_serveur());
			// no break

		case 'metadonnees/ressource':
		case '.well-known/oauth-protected-resource':
			include_spip('inc/mcp_oauth');
			mcp_cors('GET, OPTIONS');
			mcp_repondre_json(mcp_oauth_metadonnees_ressource());
			// no break

		case 'enregistrement':
		case 'register':
			include_spip('inc/mcp_oauth');
			mcp_oauth_enregistrer();
			// no break

		case 'autorisation':
		case 'authorize':
			include_spip('inc/mcp_oauth');
			include_spip('inc/mcp_pages');
			mcp_charger_session_privee();
			mcp_oauth_autoriser();
			// no break

		case 'jeton':
		case 'token':
			include_spip('inc/mcp_oauth');
			mcp_oauth_jeton();
			// no break

		case 'revocation':
		case 'revoke':
			include_spip('inc/mcp_oauth');
			mcp_oauth_revoquer();
			// no break

		case 'diagnostic':
			include_spip('inc/mcp_diagnostic');
			mcp_charger_session_privee();
			mcp_diagnostic_servir();
			// no break
	}

	// Page d'aperçu.
	if (str_starts_with($chemin, 'apercu/')) {
		include_spip('inc/mcp_auth');
		include_spip('inc/mcp_oauth');
		include_spip('inc/mcp_pages');
		mcp_charger_session_privee();
		mcp_page_apercu(substr($chemin, 7));
	}

	if ($chemin !== '' && $chemin !== 'mcp') {
		mcp_repondre_json([
			'error' => 'not_found',
			'error_description' => 'Sous-chemin inconnu : ' . $chemin,
		], 404);
	}

	mcp_servir_jsonrpc();
}

/**
 * Installer le filet de sécurité qui garantit une réponse JSON.
 *
 * Trois cas sont couverts : une exception non rattrapée, une erreur fatale, et
 * une sortie prématurée par `exit` après qu'une fonction du cœur a affiché une
 * page d'erreur. Dans ce dernier cas on ne peut plus changer le code de statut
 * si les en-têtes sont déjà partis, mais on remplace au moins le corps par du
 * JSON intelligible, et on journalise de quoi diagnostiquer.
 *
 * @return void
 */
function mcp_installer_filet(): void {
	if (defined('_MCP_FILET_POSE')) {
		return;
	}
	define('_MCP_FILET_POSE', true);

	// On tamponne la sortie : si le cœur imprime une page HTML avant de sortir,
	// on la remplace plutôt que de la laisser partir au client.
	ob_start();

	set_exception_handler(static function (\Throwable $e): void {
		mcp_repondre_exception(get_class($e) . ' : ' . $e->getMessage(), $e->getFile(), $e->getLine());
	});

	register_shutdown_function(static function (): void {
		$erreur = error_get_last();
		$fatale = $erreur && in_array(
			$erreur['type'],
			[E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR],
			true
		);
		$sortie = '';
		while (ob_get_level() > 0) {
			$sortie = ob_get_clean() . $sortie;
		}
		// Réponse déjà émise par mcp_repondre() : il n'y a rien à faire.
		if (defined('_MCP_REPONSE_ENVOYEE')) {
			echo $sortie;

			return;
		}
		if ($fatale) {
			mcp_repondre_exception(
				(string) $erreur['message'],
				(string) $erreur['file'],
				(int) $erreur['line'],
				false
			);

			return;
		}
		// Sortie prématurée : du HTML a probablement été imprimé par le cœur.
		if (trim($sortie) !== '' && !str_starts_with(ltrim($sortie), '{') && !str_starts_with(ltrim($sortie), '[')) {
			mcp_repondre_exception(mcp_extraire_message_html($sortie), '', 0, false);

			return;
		}
		echo $sortie;
	});
}

/**
 * Émettre une erreur de protocole en JSON, et la journaliser.
 *
 * @param string $message
 * @param string $fichier
 * @param int $ligne
 * @param bool $rendre_la_main Faut-il sortir tout de suite ?
 * @return void
 */
function mcp_repondre_exception(string $message, string $fichier = '', int $ligne = 0, bool $rendre_la_main = true): void {
	$ou = $fichier !== '' ? ' (' . $fichier . ':' . $ligne . ')' : '';
	spip_log('MCP : interruption inattendue — ' . $message . $ou, 'mcp' . _LOG_ERREUR);

	$corps = (string) json_encode([
		'jsonrpc' => '2.0',
		'id' => null,
		'error' => [
			'code' => -32603,
			'message' => 'Erreur interne du serveur MCP.',
			// Le détail aide au diagnostic sans exposer l'arborescence du site.
			'data' => ['detail' => mcp_court($message, 300)],
		],
	], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	if (!headers_sent()) {
		http_response_code(500);
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
	}
	echo $corps;
	if ($rendre_la_main) {
		define('_MCP_REPONSE_ENVOYEE', true);
		exit;
	}
}

/**
 * Extraire un message lisible d'une page d'erreur HTML du cœur.
 *
 * @param string $html
 * @return string
 */
function mcp_extraire_message_html(string $html): string {
	$texte = preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
	$texte = strip_tags($texte);
	$texte = trim(preg_replace('/\s+/u', ' ', html_entity_decode($texte, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

	return $texte !== '' ? $texte : 'Le cœur de SPIP a interrompu la requête sans message.';
}

/**
 * Tronquer une chaîne.
 *
 * @param string $valeur
 * @param int $longueur
 * @return string
 */
function mcp_court(string $valeur, int $longueur): string {
	return mb_strlen($valeur) > $longueur ? mb_substr($valeur, 0, $longueur) . '…' : $valeur;
}

/**
 * Sous-chemin demandé, normalisé.
 *
 * @return string
 */
function mcp_chemin_demande(): string {
	$arg = (string) (_request('arg') ?? '');
	// Certaines règles de réécriture transmettent le chemin complet.
	$arg = preg_replace('#^/?(mcp\.api|mcp)/#', '', $arg) ?? $arg;
	$arg = trim($arg, '/ ');
	// On ne garde que ce qui peut constituer un chemin : pas de traversée.
	$arg = preg_replace('#[^A-Za-z0-9._/\-]#', '', $arg) ?? '';
	$arg = str_replace('..', '', $arg);

	return strtolower(substr($arg, 0, 7)) === 'apercu/'
		? 'apercu/' . substr($arg, 7)
		: strtolower($arg);
}

/**
 * Charger la session de l'espace privé, si un cookie en présente une.
 *
 * Utile uniquement pour les pages HTML : la voie JSON-RPC n'utilise aucun
 * cookie et construit son identité à partir du jeton porteur.
 *
 * @return void
 */
function mcp_charger_session_privee(): void {
	if (!empty($GLOBALS['visiteur_session']['id_auteur'])) {
		return;
	}
	if (function_exists('verifier_visiteur')) {
		@verifier_visiteur();
	}
}

/**
 * Servir le transport JSON-RPC.
 *
 * @return never
 */
function mcp_servir_jsonrpc() {
	include_spip('inc/mcp_auth');
	include_spip('inc/mcp_jsonrpc');

	mcp_cors('POST, GET, DELETE, OPTIONS');
	$methode = mcp_methode();

	// Le serveur n'ouvre pas de canal SSE : il répond directement en JSON,
	// ce qui lui évite toute connexion longue — et donc tout démêlé avec les
	// tampons d'un proxy inverse ou de Cloudflare.
	if ($methode === 'GET') {
		mcp_repondre_json([
			'error' => 'method_not_allowed',
			'error_description' => 'Ce serveur répond en JSON direct : utilisez POST. '
				. 'Aucun flux SSE n’est ouvert.',
		], 405, ['Allow' => 'POST, DELETE, OPTIONS']);
	}
	if ($methode === 'DELETE') {
		// Fin de session : le serveur est sans état, il n'y a rien à fermer.
		mcp_repondre('', 204);
	}
	if ($methode !== 'POST') {
		mcp_repondre_json([
			'error' => 'method_not_allowed',
		], 405, ['Allow' => 'POST, DELETE, OPTIONS']);
	}

	// Le secret du site est indispensable : sans lui, aucune empreinte n'est
	// fiable. Mieux vaut refuser que de hacher avec une clé vide.
	if (mcp_secret() === '') {
		mcp_repondre_json([
			'jsonrpc' => '2.0',
			'id' => null,
			'error' => [
				'code' => -32603,
				'message' => 'Le secret du site SPIP est indisponible : le serveur MCP refuse de démarrer.',
			],
		], 503);
	}

	$identite = mcp_authentifier();
	if (!$identite) {
		mcp_exiger_authentification();
	}

	$auteur = mcp_incarner((int) $identite['id_auteur']);
	if (!$auteur) {
		mcp_exiger_authentification(
			'Le compte associé à cette clé n’a pas accès à l’espace de rédaction de ce site.'
		);
	}
	mcp_cle_tracer((int) $identite['id_cle']);

	$corps = mcp_corps_json();
	if ($corps === null) {
		mcp_repondre_json(
			mcp_rpc_erreur(null, -32700, 'Corps JSON absent, illisible ou trop volumineux.'),
			400
		);
	}

	$contexte = [
		'id_auteur' => (int) $identite['id_auteur'],
		'id_cle' => (int) $identite['id_cle'],
		'portee' => (array) $identite['portee'],
		'source' => (string) $identite['source'],
		'client_id' => (string) $identite['client_id'],
		'auteur' => $auteur,
		'protocole' => mcp_protocole_negocier(mcp_entete('MCP-Protocol-Version')),
	];

	$reponse = mcp_rpc_traiter($corps, $contexte);

	// Une notification seule n'attend aucune réponse.
	if ($reponse === null) {
		mcp_repondre('', 202);
	}

	mcp_repondre_json($reponse, 200, [
		'MCP-Protocol-Version' => $contexte['protocole'],
	]);
}
