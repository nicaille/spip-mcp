<?php

/**
 * Serveur MCP — serveur d'autorisation OAuth 2.1.
 *
 * Implémente ce qu'exigent les clients MCP actuels : métadonnées de découverte
 * (RFC 8414 et RFC 9728), enregistrement dynamique de client (RFC 7591),
 * code d'autorisation avec PKCE obligatoire en S256, et rafraîchissement.
 *
 * L'étape d'autorisation ne demande jamais le mot de passe SPIP à un service
 * tiers : la personne colle sa clé API personnelle sur une page servie par son
 * propre site, ou, si elle est déjà connectée à l'espace privé, autorise d'un
 * clic et le serveur fabrique la clé pour elle.
 *
 * @package SPIP\MCP\OAuth
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_auth');

/**
 * Métadonnées du serveur d'autorisation (RFC 8414).
 *
 * @return array
 */
function mcp_oauth_metadonnees_serveur(): array {
	return [
		'issuer' => mcp_url_site(),
		'authorization_endpoint' => mcp_url_endpoint('autorisation'),
		'token_endpoint' => mcp_url_endpoint('jeton'),
		'registration_endpoint' => mcp_url_endpoint('enregistrement'),
		'revocation_endpoint' => mcp_url_endpoint('revocation'),
		'scopes_supported' => array_keys(mcp_portees_disponibles()),
		'response_types_supported' => ['code'],
		'response_modes_supported' => ['query'],
		'grant_types_supported' => ['authorization_code', 'refresh_token'],
		'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post'],
		'code_challenge_methods_supported' => ['S256'],
		'service_documentation' => mcp_url_site() . '/spip.php?page=mcp_aide',
		'ui_locales_supported' => ['fr', 'en'],
	];
}

/**
 * Métadonnées de la ressource protégée (RFC 9728).
 *
 * @return array
 */
function mcp_oauth_metadonnees_ressource(): array {
	return [
		'resource' => mcp_url_endpoint(),
		'authorization_servers' => [mcp_url_site()],
		'scopes_supported' => array_keys(mcp_portees_disponibles()),
		'bearer_methods_supported' => ['header'],
		'resource_name' => 'SPIP — ' . (string) (lire_config('nom_site') ?: 'serveur MCP'),
	];
}

/**
 * Enregistrement dynamique d'un client (RFC 7591).
 *
 * On n'émet que des clients publics : le secret n'apporterait rien puisque
 * PKCE est exigé, et il faudrait le stocker chez le client.
 *
 * @return never
 */
function mcp_oauth_enregistrer() {
	mcp_cors('POST, OPTIONS');
	if (mcp_methode() !== 'POST') {
		mcp_repondre_erreur_oauth('invalid_request', 'POST attendu.', 405);
	}
	$demande = mcp_corps_json();
	if (!is_array($demande)) {
		mcp_repondre_erreur_oauth('invalid_client_metadata', 'Corps JSON attendu.');
	}

	$redirections = (array) ($demande['redirect_uris'] ?? []);
	$redirections = array_values(array_filter(array_map('strval', $redirections), 'mcp_oauth_redirection_valide'));
	if (!$redirections) {
		mcp_repondre_erreur_oauth(
			'invalid_redirect_uri',
			'Au moins une redirect_uri en HTTPS, ou en http sur localhost, est nécessaire.'
		);
	}
	if (count($redirections) > 10) {
		$redirections = array_slice($redirections, 0, 10);
	}

	$client_id = 'mcpcli_' . mcp_alea(24);
	$id_client = sql_insertq('spip_mcp_clients', [
		'client_id' => $client_id,
		'empreinte_secret' => '',
		'nom' => substr((string) ($demande['client_name'] ?? 'Client MCP'), 0, 255),
		'redirections' => (string) json_encode($redirections),
		'metadonnees' => (string) json_encode(array_intersect_key($demande, array_flip([
			'client_uri', 'logo_uri', 'tos_uri', 'policy_uri', 'software_id',
			'software_version', 'scope', 'contacts', 'grant_types', 'response_types',
			'token_endpoint_auth_method', 'application_type',
		]))),
		'date' => date('Y-m-d H:i:s'),
		'statut' => 'actif',
	]);
	if (!$id_client) {
		mcp_repondre_erreur_oauth('server_error', 'Enregistrement impossible.', 500);
	}

	mcp_repondre_json([
		'client_id' => $client_id,
		'client_id_issued_at' => time(),
		'client_name' => (string) ($demande['client_name'] ?? 'Client MCP'),
		'redirect_uris' => $redirections,
		'grant_types' => ['authorization_code', 'refresh_token'],
		'response_types' => ['code'],
		'token_endpoint_auth_method' => 'none',
		'scope' => implode(' ', array_keys(mcp_portees_disponibles())),
	], 201);
}

/**
 * Une URI de redirection est-elle acceptable ?
 *
 * On exige HTTPS, sauf pour les boucles locales (Claude Code et les clients de
 * bureau ouvrent un serveur éphémère sur 127.0.0.1) et les schémas
 * d'application propres aux clients natifs.
 *
 * @param string $uri
 * @return bool
 */
function mcp_oauth_redirection_valide(string $uri): bool {
	$uri = trim($uri);
	if ($uri === '' || strlen($uri) > 2000) {
		return false;
	}
	if (str_contains($uri, '#')) {
		return false;
	}
	$morceaux = parse_url($uri);
	if (!$morceaux || empty($morceaux['scheme'])) {
		return false;
	}
	$schema = strtolower((string) $morceaux['scheme']);
	if ($schema === 'https') {
		return !empty($morceaux['host']);
	}
	if ($schema === 'http') {
		$hote = strtolower((string) ($morceaux['host'] ?? ''));

		return in_array($hote, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
	}
	// Schéma applicatif propre à un client natif (claude://…).
	return (bool) preg_match('/^[a-z][a-z0-9+.-]{1,30}$/', $schema);
}

/**
 * Relire un client enregistré.
 *
 * @param string $client_id
 * @return array|null
 */
function mcp_oauth_client(string $client_id): ?array {
	if ($client_id === '') {
		return null;
	}
	$client = sql_fetsel(
		'*',
		'spip_mcp_clients',
		'client_id=' . sql_quote($client_id) . " AND statut='actif'"
	);
	if (!$client) {
		return null;
	}
	$client['redirections_liste'] = (array) json_decode((string) $client['redirections'], true);

	return $client;
}

/**
 * Signer les paramètres d'une demande d'autorisation.
 *
 * Évite d'avoir à ouvrir une session pour transporter l'état entre
 * l'affichage du formulaire et sa soumission, et sert de jeton anti-CSRF.
 *
 * @param array $params
 * @return string
 */
function mcp_oauth_sceau(array $params): string {
	ksort($params);
	unset($params['sceau']);

	return hash_hmac('sha256', (string) json_encode($params), mcp_secret());
}

/**
 * Point d'entrée /autorisation.
 *
 * @return never
 */
function mcp_oauth_autoriser() {
	$params = [
		'client_id' => (string) (_request('client_id') ?? ''),
		'redirect_uri' => (string) (_request('redirect_uri') ?? ''),
		'response_type' => (string) (_request('response_type') ?? 'code'),
		'state' => (string) (_request('state') ?? ''),
		'scope' => (string) (_request('scope') ?? 'lecture'),
		'code_challenge' => (string) (_request('code_challenge') ?? ''),
		'code_challenge_method' => (string) (_request('code_challenge_method') ?? ''),
		'resource' => (string) (_request('resource') ?? ''),
	];

	$client = mcp_oauth_client($params['client_id']);
	if (!$client) {
		mcp_oauth_page_erreur('Client inconnu', 'Ce client n’est pas enregistré sur ce serveur. '
			. 'Supprimez le connecteur puis ajoutez-le à nouveau.');
	}
	if (!in_array($params['redirect_uri'], $client['redirections_liste'], true)) {
		// Jamais de redirection vers une URI non enregistrée, même pour signaler
		// l'erreur : ce serait un vecteur d'exfiltration de code.
		mcp_oauth_page_erreur('Redirection refusée', 'L’adresse de retour demandée '
			. 'ne figure pas parmi celles enregistrées par ce client.');
	}
	if ($params['response_type'] !== 'code') {
		mcp_oauth_rediriger_erreur($params, 'unsupported_response_type', 'Seul response_type=code est accepté.');
	}
	if ($params['code_challenge'] === '' || strtoupper($params['code_challenge_method']) !== 'S256') {
		mcp_oauth_rediriger_erreur($params, 'invalid_request', 'PKCE en S256 est obligatoire.');
	}

	$portees = mcp_oauth_portees_demandees($params['scope']);

	if (mcp_methode() === 'POST') {
		mcp_oauth_autoriser_soumission($params, $portees);
	}

	mcp_oauth_page_autorisation($params, $portees, $client, '');
}

/**
 * Normaliser les portées demandées.
 *
 * @param string $scope
 * @return array
 */
function mcp_oauth_portees_demandees(string $scope): array {
	$disponibles = array_keys(mcp_portees_disponibles());
	$demandees = array_filter(preg_split('/[\s,]+/', trim($scope)) ?: []);
	$portees = array_values(array_intersect($disponibles, $demandees));
	if (!$portees) {
		$portees = ['lecture'];
	}
	if (!in_array('lecture', $portees, true)) {
		$portees[] = 'lecture';
	}

	return $portees;
}

/**
 * Traiter la soumission du formulaire d'autorisation.
 *
 * @param array $params
 * @param array $portees
 * @return never
 */
function mcp_oauth_autoriser_soumission(array $params, array $portees) {
	$sceau = (string) (_request('sceau') ?? '');
	$horodatage = (int) (_request('horodatage') ?? 0);
	$attendu = mcp_oauth_sceau($params + ['horodatage' => $horodatage]);
	if (!hash_equals($attendu, $sceau) || abs(time() - $horodatage) > 1800) {
		mcp_oauth_page_erreur('Formulaire expiré', 'Rechargez la page d’autorisation depuis '
			. 'votre application, puis recommencez.');
	}

	$client = mcp_oauth_client($params['client_id']);
	if (!$client) {
		mcp_oauth_page_erreur('Client inconnu', 'Ce client n’est plus enregistré.');
	}

	$id_auteur = 0;
	$id_cle = 0;

	if ((string) (_request('methode') ?? '') === 'session') {
		// La personne est déjà connectée à l'espace privé : on fabrique une clé
		// à son nom, visible et révocable depuis la page « Clés API MCP ».
		$id_auteur = (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
		if (!$id_auteur || !mcp_oauth_session_eligible()) {
			mcp_oauth_page_autorisation($params, $portees, $client,
				'Votre session de l’espace privé n’est plus valide. '
				. 'Reconnectez-vous ou collez une clé API.');
		}
		$creee = mcp_cle_creer(
			$id_auteur,
			substr((string) $client['nom'], 0, 180) . ' (OAuth)',
			$portees
		);
		if (!$creee) {
			mcp_oauth_page_erreur('Création impossible', 'La clé API n’a pas pu être créée.');
		}
		$id_cle = $creee['id_cle'];
	} else {
		$cle_presentee = trim((string) (_request('cle_api') ?? ''));
		if ($cle_presentee === '') {
			mcp_oauth_page_autorisation($params, $portees, $client, 'Collez votre clé API pour continuer.');
		}
		$cle = mcp_cle_verifier($cle_presentee);
		if (!$cle) {
			mcp_oauth_page_autorisation($params, $portees, $client,
				'Cette clé est inconnue, révoquée, ou mal recopiée.');
		}
		$id_auteur = (int) $cle['id_auteur'];
		$id_cle = (int) $cle['id_cle'];
		// Le jeton ne peut pas porter plus de portées que la clé elle-même.
		$portee_cle = (array) json_decode((string) $cle['portee'], true);
		$portees = array_values(array_intersect($portees, $portee_cle ?: ['lecture']));
		if (!$portees) {
			$portees = ['lecture'];
		}
	}

	// L'auteur doit pouvoir réellement travailler dans ce site.
	if (!mcp_incarner($id_auteur)) {
		mcp_oauth_page_erreur('Accès refusé', 'Ce compte n’a pas accès à l’espace de '
			. 'rédaction de ce site.');
	}

	$code = mcp_jeton_creer('code', [
		'client_id' => $params['client_id'],
		'id_auteur' => $id_auteur,
		'id_cle' => $id_cle,
		'portee' => (string) json_encode($portees),
		'defi' => $params['code_challenge'],
		'defi_methode' => 'S256',
		'redirection' => $params['redirect_uri'],
		'ressource' => $params['resource'],
	], (int) _MCP_CODE_DUREE);
	if (!$code) {
		mcp_oauth_page_erreur('Erreur interne', 'Le code d’autorisation n’a pas pu être émis.');
	}

	$url = $params['redirect_uri']
		. (str_contains($params['redirect_uri'], '?') ? '&' : '?')
		. 'code=' . rawurlencode($code['jeton']);
	if ($params['state'] !== '') {
		$url .= '&state=' . rawurlencode($params['state']);
	}

	mcp_repondre('', 302, ['Location' => $url, 'Content-Type' => 'text/plain; charset=utf-8']);
}

/**
 * La session privée en cours peut-elle servir à autoriser ?
 *
 * @return bool
 */
function mcp_oauth_session_eligible(): bool {
	$statut = (string) ($GLOBALS['visiteur_session']['statut'] ?? '');
	$autorises = (array) lire_config('mcp/statuts_autorises', ['0minirezo', '1comite']);

	return $statut !== '' && in_array($statut, $autorises, true);
}

/**
 * Rediriger vers le client avec une erreur OAuth.
 *
 * @param array $params
 * @param string $code
 * @param string $description
 * @return never
 */
function mcp_oauth_rediriger_erreur(array $params, string $code, string $description) {
	$url = $params['redirect_uri']
		. (str_contains((string) $params['redirect_uri'], '?') ? '&' : '?')
		. 'error=' . rawurlencode($code)
		. '&error_description=' . rawurlencode($description);
	if (($params['state'] ?? '') !== '') {
		$url .= '&state=' . rawurlencode((string) $params['state']);
	}

	mcp_repondre('', 302, ['Location' => $url, 'Content-Type' => 'text/plain; charset=utf-8']);
}

/**
 * Point d'entrée /jeton.
 *
 * @return never
 */
function mcp_oauth_jeton() {
	mcp_cors('POST, OPTIONS');
	if (mcp_methode() !== 'POST') {
		mcp_repondre_erreur_oauth('invalid_request', 'POST attendu.', 405);
	}

	$type = (string) (_request('grant_type') ?? '');
	if ($type === 'authorization_code') {
		mcp_oauth_jeton_par_code();
	}
	if ($type === 'refresh_token') {
		mcp_oauth_jeton_par_refresh();
	}

	mcp_repondre_erreur_oauth('unsupported_grant_type', 'grant_type non pris en charge.');
}

/**
 * Échanger un code d'autorisation contre des jetons.
 *
 * @return never
 */
function mcp_oauth_jeton_par_code() {
	$code_presente = (string) (_request('code') ?? '');
	$verifieur = (string) (_request('code_verifier') ?? '');
	$client_id = (string) (_request('client_id') ?? '');
	$redirection = (string) (_request('redirect_uri') ?? '');

	$code = mcp_jeton_verifier($code_presente, 'code', true);
	if (!$code) {
		mcp_repondre_erreur_oauth('invalid_grant', 'Code inconnu, expiré ou déjà utilisé.');
	}
	if ($client_id !== '' && !hash_equals((string) $code['client_id'], $client_id)) {
		mcp_repondre_erreur_oauth('invalid_grant', 'Le code a été émis pour un autre client.');
	}
	if ($redirection !== '' && !hash_equals((string) $code['redirection'], $redirection)) {
		mcp_repondre_erreur_oauth('invalid_grant', 'redirect_uri différente de celle de l’autorisation.');
	}
	// Vérification PKCE : S256 de code_verifier, encodé en base64url sans
	// remplissage, doit valoir le défi enregistré.
	$calcule = rtrim(strtr(base64_encode(hash('sha256', $verifieur, true)), '+/', '-_'), '=');
	if ($verifieur === '' || !hash_equals((string) $code['defi'], $calcule)) {
		mcp_repondre_erreur_oauth('invalid_grant', 'Vérification PKCE en échec.');
	}

	mcp_oauth_emettre_jetons(
		(string) $code['client_id'],
		(int) $code['id_auteur'],
		(int) $code['id_cle'],
		(array) json_decode((string) $code['portee'], true),
		(string) $code['ressource']
	);
}

/**
 * Renouveler un jeton d'accès.
 *
 * @return never
 */
function mcp_oauth_jeton_par_refresh() {
	$presente = (string) (_request('refresh_token') ?? '');
	$refresh = mcp_jeton_verifier($presente, 'refresh', true);
	if (!$refresh) {
		mcp_repondre_erreur_oauth('invalid_grant', 'Jeton de rafraîchissement inconnu ou expiré.');
	}
	$client_id = (string) (_request('client_id') ?? '');
	if ($client_id !== '' && !hash_equals((string) $refresh['client_id'], $client_id)) {
		mcp_repondre_erreur_oauth('invalid_grant', 'Jeton émis pour un autre client.');
	}

	mcp_oauth_emettre_jetons(
		(string) $refresh['client_id'],
		(int) $refresh['id_auteur'],
		(int) $refresh['id_cle'],
		(array) json_decode((string) $refresh['portee'], true),
		(string) $refresh['ressource']
	);
}

/**
 * Émettre un couple accès / rafraîchissement.
 *
 * @param string $client_id
 * @param int $id_auteur
 * @param int $id_cle
 * @param array $portees
 * @param string $ressource
 * @return never
 */
function mcp_oauth_emettre_jetons(string $client_id, int $id_auteur, int $id_cle, array $portees, string $ressource) {
	$portees = $portees ?: ['lecture'];
	$commun = [
		'client_id' => $client_id,
		'id_auteur' => $id_auteur,
		'id_cle' => $id_cle,
		'portee' => (string) json_encode($portees),
		'ressource' => $ressource,
	];

	$acces = mcp_jeton_creer('acces', $commun, (int) _MCP_ACCES_DUREE);
	$refresh = mcp_jeton_creer('refresh', $commun, (int) _MCP_REFRESH_DUREE);
	if (!$acces || !$refresh) {
		mcp_repondre_erreur_oauth('server_error', 'Émission des jetons impossible.', 500);
	}

	mcp_repondre_json([
		'access_token' => $acces['jeton'],
		'token_type' => 'Bearer',
		'expires_in' => (int) _MCP_ACCES_DUREE,
		'refresh_token' => $refresh['jeton'],
		'scope' => implode(' ', $portees),
	]);
}

/**
 * Point d'entrée /revocation (RFC 7009).
 *
 * @return never
 */
function mcp_oauth_revoquer() {
	mcp_cors('POST, OPTIONS');
	$presente = trim((string) (_request('token') ?? ''));
	if ($presente !== '') {
		foreach (['acces', 'refresh', 'code'] as $type) {
			$jeton = mcp_jeton_verifier($presente, $type);
			if ($jeton) {
				// Révoquer un jeton révoque toute la grappe issue de la même clé
				// pour ce client : c'est le comportement attendu d'un « déconnecter ».
				sql_updateq(
					'spip_mcp_jetons',
					['statut' => 'revoque'],
					'id_cle=' . (int) $jeton['id_cle']
					. ' AND client_id=' . sql_quote((string) $jeton['client_id'])
				);
				break;
			}
		}
	}
	// La RFC impose 200 même pour un jeton inconnu.
	mcp_repondre('', 200, ['Content-Type' => 'application/json; charset=utf-8']);
}
