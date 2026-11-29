<?php

/**
 * Serveur MCP — couche HTTP.
 *
 * Lecture de la requête, écriture des réponses, secrets et empreintes,
 * et tout ce qui concerne la traversée d'un proxy inverse ou de Cloudflare.
 *
 * @package SPIP\MCP\Http
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Traduire une chaîne de langue, ou renvoyer une chaîne vide si elle manque.
 *
 * `_T()` ne signale pas une chaîne absente : il renvoie la clé avec ses
 * soulignés changés en espaces. C'est ce qu'on détecte ici, afin de pouvoir
 * retomber proprement sur une valeur par défaut.
 *
 * @param string $cle Clé au format `module:cle`.
 * @param array $args
 * @return string Chaîne vide si la traduction n'existe pas.
 */
function mcp_traduire(string $cle, array $args = []): string {
	if ($cle === '') {
		return '';
	}
	$texte = (string) _T($cle, $args);
	$position = strpos($cle, ':');
	$brut = str_replace('_', ' ', $position === false ? $cle : substr($cle, $position + 1));

	return ($texte === '' || $texte === $brut) ? '' : $texte;
}

/**
 * Secret du site, utilisé comme clé HMAC pour toutes les empreintes.
 *
 * Aucun secret applicatif n'est stocké en clair : les clés API, les jetons
 * OAuth et les jetons d'aperçu ne sont connus de la base que par leur
 * empreinte HMAC-SHA256.
 *
 * @return string
 */
function mcp_secret(): string {
	static $secret = null;
	if ($secret !== null) {
		return $secret;
	}
	$secret = '';
	if (class_exists('\Spip\Chiffrer\SpipCles') && method_exists('\Spip\Chiffrer\SpipCles', 'secret_du_site')) {
		$secret = (string) \Spip\Chiffrer\SpipCles::secret_du_site();
	}
	if (!$secret) {
		include_spip('inc/securiser_action');
		if (function_exists('secret_du_site')) {
			$secret = (string) secret_du_site();
		}
	}
	if (!$secret) {
		// Dernier recours : le sel d'installation. Le serveur refusera de
		// fonctionner si rien n'est disponible, plutôt que de hacher sans clé.
		$secret = (string) (lire_config('alea_ephemere_ancien') ?: '');
	}

	return $secret;
}

/**
 * Empreinte d'un secret, à stocker en base.
 *
 * @param string $valeur
 * @param string $usage Domaine de séparation, pour qu'une empreinte d'un type
 *                      ne puisse jamais être rejouée dans un autre.
 * @return string Hexadécimal, 64 caractères.
 */
function mcp_empreinte(string $valeur, string $usage = 'cle'): string {
	return hash_hmac('sha256', $usage . "\0" . $valeur, mcp_secret());
}

/**
 * Comparaison de deux empreintes en temps constant.
 *
 * @param string $a
 * @param string $b
 * @return bool
 */
function mcp_empreinte_egale(string $a, string $b): bool {
	return strlen($a) === strlen($b) && hash_equals($a, $b);
}

/**
 * Engendrer un secret aléatoire en base62.
 *
 * @param int $longueur
 * @return string
 */
function mcp_alea(int $longueur = 32): string {
	$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	$max = strlen($alphabet) - 1;
	$sortie = '';
	for ($i = 0; $i < $longueur; $i++) {
		$sortie .= $alphabet[random_int(0, $max)];
	}

	return $sortie;
}

/**
 * Engendrer un couple (préfixe public, secret complet).
 *
 * Le préfixe est stocké en clair et indexé : il permet de retrouver la ligne
 * sans parcourir la table, et d'afficher à l'utilisateur de quelle clé il
 * s'agit sans jamais réafficher le secret.
 *
 * @param string $etiquette Préfixe lisible (par exemple « spipmcp »).
 * @return array{prefixe:string,secret:string,complet:string}
 */
function mcp_engendrer_jeton(string $etiquette): array {
	$prefixe = mcp_alea(10);
	$secret = mcp_alea(40);

	return [
		'prefixe' => $prefixe,
		'secret' => $secret,
		'complet' => $etiquette . '_' . $prefixe . '_' . $secret,
	];
}

/**
 * Découper un jeton complet en préfixe et secret.
 *
 * @param string $complet
 * @param string $etiquette
 * @return array{prefixe:string,secret:string}|null
 */
function mcp_decouper_jeton(string $complet, string $etiquette): ?array {
	$complet = trim($complet);
	$morceaux = explode('_', $complet);
	if (count($morceaux) !== 3) {
		return null;
	}
	if (!hash_equals($etiquette, $morceaux[0])) {
		return null;
	}
	if ($morceaux[1] === '' || $morceaux[2] === '') {
		return null;
	}

	return ['prefixe' => $morceaux[1], 'secret' => $morceaux[2]];
}

/**
 * Lire un en-tête HTTP, quelle que soit la casse employée par le client.
 *
 * @param string $nom Par exemple 'Authorization' ou 'MCP-Protocol-Version'.
 * @return string Chaîne vide si l'en-tête est absent.
 */
function mcp_entete(string $nom): string {
	static $entetes = null;
	if ($entetes === null) {
		$entetes = [];
		if (function_exists('getallheaders')) {
			foreach ((array) getallheaders() as $cle => $valeur) {
				$entetes[strtolower((string) $cle)] = (string) $valeur;
			}
		}
		// Repli : certains SAPI (FastCGI mal configuré) ne fournissent pas
		// getallheaders(), et Authorization peut être filtré par Apache.
		foreach ($_SERVER as $cle => $valeur) {
			if (str_starts_with((string) $cle, 'HTTP_')) {
				$normalise = strtolower(str_replace('_', '-', substr((string) $cle, 5)));
				if (!isset($entetes[$normalise])) {
					$entetes[$normalise] = (string) $valeur;
				}
			}
		}
		if (empty($entetes['authorization'])) {
			foreach (['REDIRECT_HTTP_AUTHORIZATION', 'HTTP_X_AUTHORIZATION', 'PHP_AUTH_DIGEST'] as $repli) {
				if (!empty($_SERVER[$repli])) {
					$entetes['authorization'] = (string) $_SERVER[$repli];
					break;
				}
			}
		}
	}

	return $entetes[strtolower($nom)] ?? '';
}

/**
 * Méthode HTTP de la requête courante.
 *
 * @return string
 */
function mcp_methode(): string {
	return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

/**
 * Adresse IP du client, en tenant compte de Cloudflare.
 *
 * `CF-Connecting-IP` n'est pris en compte que si la connexion arrive bien d'un
 * réseau Cloudflare : sinon n'importe qui pourrait usurper une adresse en
 * ajoutant l'en-tête à la main.
 *
 * @return string
 */
function mcp_ip(): string {
	$distante = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
	$cf = mcp_entete('CF-Connecting-IP');
	if ($cf && mcp_ip_est_cloudflare($distante)) {
		return substr($cf, 0, 64);
	}

	return substr($distante, 0, 64);
}

/**
 * L'adresse appartient-elle à un réseau Cloudflare connu ?
 *
 * La liste est celle publiée par Cloudflare ; elle évolue rarement et peut
 * être surchargée par la constante `_MCP_CLOUDFLARE_PLAGES`.
 *
 * @param string $ip
 * @return bool
 */
function mcp_ip_est_cloudflare(string $ip): bool {
	if (!$ip) {
		return false;
	}
	$plages = defined('_MCP_CLOUDFLARE_PLAGES')
		? explode(',', (string) _MCP_CLOUDFLARE_PLAGES)
		: [
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
			'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
			'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
			'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		];
	foreach ($plages as $plage) {
		if (mcp_ip_dans_plage($ip, trim($plage))) {
			return true;
		}
	}

	return false;
}

/**
 * Tester l'appartenance d'une IP à un bloc CIDR (v4 et v6).
 *
 * @param string $ip
 * @param string $cidr
 * @return bool
 */
function mcp_ip_dans_plage(string $ip, string $cidr): bool {
	if (!str_contains($cidr, '/')) {
		return $ip === $cidr;
	}
	[$reseau, $bits] = explode('/', $cidr, 2);
	$bits = (int) $bits;
	$bin_ip = @inet_pton($ip);
	$bin_reseau = @inet_pton($reseau);
	if ($bin_ip === false || $bin_reseau === false || strlen($bin_ip) !== strlen($bin_reseau)) {
		return false;
	}
	$octets = intdiv($bits, 8);
	$reste = $bits % 8;
	if ($octets && strncmp($bin_ip, $bin_reseau, $octets) !== 0) {
		return false;
	}
	if ($reste) {
		$masque = chr(0xff << (8 - $reste) & 0xff);
		if ((($bin_ip[$octets] ?? "\0") & $masque) !== (($bin_reseau[$octets] ?? "\0") & $masque)) {
			return false;
		}
	}

	return true;
}

/**
 * Nom du client MCP, tel qu'il s'est annoncé, pour le journal.
 *
 * @return string
 */
function mcp_client_agent(): string {
	return substr(mcp_entete('User-Agent'), 0, 255);
}

/**
 * Lire le corps de la requête, avec plafond de taille.
 *
 * @return string
 */
function mcp_corps(): string {
	static $corps = null;
	if ($corps !== null) {
		return $corps;
	}
	$longueur = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
	if ($longueur > _MCP_CORPS_MAX) {
		$corps = '';

		return $corps;
	}
	$corps = (string) file_get_contents('php://input', false, null, 0, _MCP_CORPS_MAX + 1);
	if (strlen($corps) > _MCP_CORPS_MAX) {
		$corps = '';
	}

	return $corps;
}

/**
 * Décoder le corps JSON de la requête.
 *
 * @return array|null Null si le corps n'est pas du JSON valide.
 */
function mcp_corps_json(): ?array {
	$corps = mcp_corps();
	if ($corps === '') {
		return null;
	}
	$decode = json_decode($corps, true);

	return is_array($decode) ? $decode : null;
}

/**
 * Émettre une réponse et terminer le hit.
 *
 * On sort par `exit` : l'aiguilleur d'actions de SPIP n'attend rien d'autre
 * et ne doit surtout pas enchaîner sur une redirection ou un 204.
 *
 * @param string $corps
 * @param int $statut
 * @param array $entetes
 * @return never
 */
function mcp_repondre(string $corps, int $statut = 200, array $entetes = []) {
	if (!headers_sent()) {
		http_response_code($statut);
		$defaut = [
			'Content-Type' => 'application/json; charset=utf-8',
			// Rien de ce que renvoie ce serveur ne doit être mis en cache,
			// ni par le navigateur, ni par Cloudflare.
			'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
			'Pragma' => 'no-cache',
			'Vary' => 'Authorization, Origin, MCP-Protocol-Version',
			'X-Content-Type-Options' => 'nosniff',
			'X-Robots-Tag' => 'noindex, nofollow',
			'Referrer-Policy' => 'no-referrer',
		];
		foreach (array_merge($defaut, $entetes) as $nom => $valeur) {
			if ($valeur !== null && $valeur !== '') {
				header($nom . ': ' . $valeur);
			}
		}
		header_remove('X-Powered-By');
	}
	// Vider les tampons posés en amont (filet de sécurité du point d'entrée)
	// pour que rien ne vienne s'ajouter avant ou après notre corps.
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	echo $corps;
	// Dit au filet de sécurité que la réponse est partie, et empêche SPIP
	// d'ajouter quoi que ce soit après nous.
	if (!defined('_MCP_REPONSE_ENVOYEE')) {
		define('_MCP_REPONSE_ENVOYEE', true);
	}
	$GLOBALS['html'] = false;
	exit;
}

/**
 * Émettre une réponse JSON.
 *
 * @param mixed $donnees
 * @param int $statut
 * @param array $entetes
 * @return never
 */
function mcp_repondre_json($donnees, int $statut = 200, array $entetes = []) {
	$corps = json_encode(
		$donnees,
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
	);
	if ($corps === false) {
		$corps = '{"error":"encodage_impossible"}';
		$statut = 500;
	}

	mcp_repondre($corps, $statut, $entetes);
}

/**
 * Émettre une erreur OAuth (RFC 6749 §5.2).
 *
 * @param string $code
 * @param string $description
 * @param int $statut
 * @return never
 */
function mcp_repondre_erreur_oauth(string $code, string $description = '', int $statut = 400) {
	mcp_repondre_json(
		array_filter([
			'error' => $code,
			'error_description' => $description,
		]),
		$statut
	);
}

/**
 * Répondre à une requête préalable CORS.
 *
 * Les connecteurs exécutés dans un navigateur (claude.ai) émettent un
 * `OPTIONS` avant toute requête authentifiée.
 *
 * @param string $methodes
 * @return void
 */
function mcp_cors(string $methodes = 'POST, GET, OPTIONS'): void {
	$origine = mcp_entete('Origin');
	if (!$origine) {
		return;
	}
	$entetes = [
		'Access-Control-Allow-Origin' => $origine,
		'Access-Control-Allow-Credentials' => 'false',
		'Access-Control-Allow-Methods' => $methodes,
		'Access-Control-Allow-Headers' => 'Authorization, Content-Type, MCP-Protocol-Version, Mcp-Session-Id, Last-Event-ID',
		'Access-Control-Expose-Headers' => 'Mcp-Session-Id, WWW-Authenticate',
		'Access-Control-Max-Age' => '600',
	];
	if (mcp_methode() === 'OPTIONS') {
		mcp_repondre('', 204, $entetes);
	}
	if (!headers_sent()) {
		foreach ($entetes as $nom => $valeur) {
			header($nom . ': ' . $valeur);
		}
	}
}

/**
 * URL absolue de base du site, sans barre oblique finale.
 *
 * @return string
 */
function mcp_url_site(): string {
	$url = url_de_base();
	if (!$url) {
		$url = (string) (lire_config('adresse_site') ?: '');
	}

	return rtrim($url, '/');
}

/**
 * URL publique du point d'entrée MCP.
 *
 * Deux formes sont possibles. La forme courte `/mcp.api/` repose sur la règle
 * de réécriture `*.api` fournie en standard dans le `htaccess.txt` de SPIP, et
 * ne demande donc aucune configuration. La forme longue est le repli lorsque
 * la réécriture n'est pas active.
 *
 * @param string $chemin Sous-chemin éventuel (« token », « authorize »…).
 * @return string
 */
function mcp_url_endpoint(string $chemin = ''): string {
	$base = mcp_url_site();
	if (lire_config('mcp/reecriture_api', 'oui') === 'oui') {
		return $base . '/mcp.api/' . ltrim($chemin, '/');
	}
	$url = $base . '/spip.php?action=api_mcp';
	if ($chemin !== '') {
		$url .= '&arg=' . rawurlencode(ltrim($chemin, '/'));
	}

	return $url;
}

/**
 * URL du point d'entrée dans sa forme longue, qui ne dépend d'aucune règle
 * de réécriture. C'est l'adresse qu'emploie le diagnostic pour tester le
 * serveur lui-même, afin de ne pas confondre « le serveur ne répond pas » et
 * « la réécriture n'est pas active ».
 *
 * @param string $chemin
 * @return string
 */
function mcp_url_endpoint_long(string $chemin = ''): string {
	$url = mcp_url_site() . '/spip.php?action=api_mcp';
	if ($chemin !== '') {
		$url .= '&arg=' . rawurlencode(ltrim($chemin, '/'));
	}

	return $url;
}

/**
 * Vérifier l'en-tête partagé exigé devant le serveur, s'il est configuré.
 *
 * Permet de n'accepter que les requêtes passées par Cloudflare, en faisant
 * ajouter un en-tête secret par une règle de transformation.
 *
 * @return void Termine le hit en 404 si l'en-tête manque.
 */
function mcp_verifier_entete_partagee(): void {
	$attendu = (string) _MCP_ENTETE_PARTAGEE;
	if ($attendu === '' || !str_contains($attendu, ':')) {
		return;
	}
	[$nom, $valeur] = explode(':', $attendu, 2);
	$nom = trim($nom);
	$valeur = trim($valeur);
	if ($valeur === '' || !hash_equals($valeur, mcp_entete($nom))) {
		// 404 plutôt que 403 : on ne révèle pas l'existence du point d'entrée.
		mcp_repondre_json(['error' => 'not_found'], 404);
	}
}
