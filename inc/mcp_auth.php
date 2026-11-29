<?php

/**
 * Serveur MCP — authentification et incarnation.
 *
 * Deux voies d'entrée, un seul résultat : l'identification d'un auteur SPIP
 * dont le serveur endosse exactement les droits, sans jamais les élargir.
 *
 * - une clé API personnelle, présentée en `Authorization: Bearer` ;
 * - un jeton d'accès OAuth 2.1, délivré par ce même serveur après que
 *   l'utilisateur a validé sa clé sur la page d'autorisation.
 *
 * @package SPIP\MCP\Auth
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');

/**
 * Préfixes des différentes familles de secrets. Ils rendent un jeton
 * reconnaissable au premier coup d'œil, et empêchent de présenter un jeton
 * d'une famille là où une autre est attendue.
 */
if (!defined('_MCP_ETIQUETTE_CLE')) {
	/** Clés API personnelles. */
	define('_MCP_ETIQUETTE_CLE', 'spipmcp');
	/** Jetons d'accès OAuth. */
	define('_MCP_ETIQUETTE_ACCES', 'mcpat');
	/** Jetons de rafraîchissement OAuth. */
	define('_MCP_ETIQUETTE_REFRESH', 'mcprt');
	/** Codes d'autorisation OAuth. */
	define('_MCP_ETIQUETTE_CODE', 'mcpac');
	/** Jetons d'aperçu. */
	define('_MCP_ETIQUETTE_APERCU', 'mcpap');
}

/**
 * Portées disponibles.
 *
 * Elles ne peuvent qu'affiner les droits SPIP de l'auteur, jamais les étendre :
 * une clé « ecriture » détenue par un rédacteur ne publie pas davantage que
 * le rédacteur lui-même.
 *
 * @return array<string,string> code => clé de langue
 */
function mcp_portees_disponibles(): array {
	return [
		'lecture' => 'mcp:portee_lecture',
		'ecriture' => 'mcp:portee_ecriture',
		'medias' => 'mcp:portee_medias',
		'auteurs' => 'mcp:portee_auteurs',
		'formulaires' => 'mcp:portee_formulaires',
		'configuration' => 'mcp:portee_configuration',
	];
}

/**
 * Créer une clé API pour un auteur.
 *
 * Le secret complet n'est renvoyé qu'une seule fois, à cet instant : il n'est
 * stocké que sous forme d'empreinte.
 *
 * @param int $id_auteur
 * @param string $libelle
 * @param array $portee
 * @return array{id_cle:int,cle:string,prefixe:string}|null
 */
function mcp_cle_creer(int $id_auteur, string $libelle, array $portee = ['lecture']): ?array {
	if (!$id_auteur) {
		return null;
	}
	$disponibles = array_keys(mcp_portees_disponibles());
	$portee = array_values(array_intersect($disponibles, $portee));
	if (!$portee) {
		$portee = ['lecture'];
	}
	// La lecture est toujours implicite.
	if (!in_array('lecture', $portee, true)) {
		$portee[] = 'lecture';
	}

	$jeton = mcp_engendrer_jeton(_MCP_ETIQUETTE_CLE);
	$id_cle = sql_insertq('spip_mcp_cles', [
		'id_auteur' => $id_auteur,
		'libelle' => substr(trim($libelle) ?: 'MCP', 0, 255),
		'prefixe' => $jeton['prefixe'],
		'empreinte' => mcp_empreinte($jeton['secret'], 'cle'),
		'portee' => json_encode($portee),
		'date' => date('Y-m-d H:i:s'),
		'statut' => 'actif',
	]);
	if (!$id_cle) {
		return null;
	}

	return [
		'id_cle' => (int) $id_cle,
		'cle' => $jeton['complet'],
		'prefixe' => $jeton['prefixe'],
	];
}

/**
 * Révoquer une clé API, ainsi que tous les jetons OAuth qui en dépendent.
 *
 * @param int $id_cle
 * @return bool
 */
function mcp_cle_revoquer(int $id_cle): bool {
	if (!$id_cle) {
		return false;
	}
	sql_updateq('spip_mcp_cles', ['statut' => 'revoque'], 'id_cle=' . (int) $id_cle);
	sql_updateq('spip_mcp_jetons', ['statut' => 'revoque'], 'id_cle=' . (int) $id_cle);

	return true;
}

/**
 * Vérifier une clé API présentée par un client.
 *
 * @param string $complet
 * @return array|null La ligne de `spip_mcp_cles`, ou null.
 */
function mcp_cle_verifier(string $complet): ?array {
	$morceaux = mcp_decouper_jeton($complet, _MCP_ETIQUETTE_CLE);
	if (!$morceaux) {
		return null;
	}
	$ligne = sql_fetsel(
		'*',
		'spip_mcp_cles',
		'prefixe=' . sql_quote($morceaux['prefixe']) . " AND statut='actif'"
	);
	if (!$ligne) {
		return null;
	}
	if (!mcp_empreinte_egale((string) $ligne['empreinte'], mcp_empreinte($morceaux['secret'], 'cle'))) {
		return null;
	}

	return $ligne;
}

/**
 * Enregistrer l'usage d'une clé.
 *
 * @param int $id_cle
 * @return void
 */
function mcp_cle_tracer(int $id_cle): void {
	if (!$id_cle) {
		return;
	}
	sql_updateq(
		'spip_mcp_cles',
		[
			'date_derniere' => date('Y-m-d H:i:s'),
			'ip_derniere' => mcp_ip(),
			'client_derniere' => mcp_client_agent(),
		],
		'id_cle=' . (int) $id_cle
	);
	sql_update('spip_mcp_cles', ['appels' => 'appels+1'], 'id_cle=' . (int) $id_cle);
}

/**
 * Créer un jeton en base (code, accès ou rafraîchissement).
 *
 * @param string $type 'code', 'acces' ou 'refresh'
 * @param array $champs
 * @param int $duree Durée de vie en secondes.
 * @return array{jeton:string,id_jeton:int}|null
 */
function mcp_jeton_creer(string $type, array $champs, int $duree): ?array {
	$etiquettes = [
		'code' => _MCP_ETIQUETTE_CODE,
		'acces' => _MCP_ETIQUETTE_ACCES,
		'refresh' => _MCP_ETIQUETTE_REFRESH,
	];
	if (!isset($etiquettes[$type])) {
		return null;
	}
	$jeton = mcp_engendrer_jeton($etiquettes[$type]);
	$id_jeton = sql_insertq('spip_mcp_jetons', array_merge([
		'client_id' => '',
		'id_auteur' => 0,
		'id_cle' => 0,
		'portee' => '',
		'defi' => '',
		'defi_methode' => '',
		'redirection' => '',
		'ressource' => '',
	], $champs, [
		'type' => $type,
		'prefixe' => $jeton['prefixe'],
		'empreinte' => mcp_empreinte($jeton['secret'], 'jeton-' . $type),
		'date' => date('Y-m-d H:i:s'),
		'date_expiration' => date('Y-m-d H:i:s', time() + $duree),
		'statut' => 'actif',
	]));
	if (!$id_jeton) {
		return null;
	}

	return ['jeton' => $jeton['complet'], 'id_jeton' => (int) $id_jeton];
}

/**
 * Relire et valider un jeton.
 *
 * @param string $complet
 * @param string $type
 * @param bool $consommer Marquer le jeton comme utilisé (codes, rafraîchissement).
 * @return array|null
 */
function mcp_jeton_verifier(string $complet, string $type, bool $consommer = false): ?array {
	$etiquettes = [
		'code' => _MCP_ETIQUETTE_CODE,
		'acces' => _MCP_ETIQUETTE_ACCES,
		'refresh' => _MCP_ETIQUETTE_REFRESH,
	];
	if (!isset($etiquettes[$type])) {
		return null;
	}
	$morceaux = mcp_decouper_jeton($complet, $etiquettes[$type]);
	if (!$morceaux) {
		return null;
	}
	$ligne = sql_fetsel(
		'*',
		'spip_mcp_jetons',
		'prefixe=' . sql_quote($morceaux['prefixe'])
		. ' AND type=' . sql_quote($type)
		. " AND statut='actif'"
	);
	if (!$ligne) {
		return null;
	}
	if (!mcp_empreinte_egale((string) $ligne['empreinte'], mcp_empreinte($morceaux['secret'], 'jeton-' . $type))) {
		return null;
	}
	if (strtotime((string) $ligne['date_expiration']) < time()) {
		sql_updateq('spip_mcp_jetons', ['statut' => 'revoque'], 'id_jeton=' . (int) $ligne['id_jeton']);

		return null;
	}
	// La clé API sous-jacente doit toujours être active : la révoquer coupe
	// immédiatement tous les jetons OAuth qui en découlent.
	if ($ligne['id_cle']) {
		$active = sql_countsel(
			'spip_mcp_cles',
			'id_cle=' . (int) $ligne['id_cle'] . " AND statut='actif'"
		);
		if (!$active) {
			sql_updateq('spip_mcp_jetons', ['statut' => 'revoque'], 'id_jeton=' . (int) $ligne['id_jeton']);

			return null;
		}
	}
	if ($consommer) {
		sql_updateq('spip_mcp_jetons', ['statut' => 'utilise'], 'id_jeton=' . (int) $ligne['id_jeton']);
	}

	return $ligne;
}

/**
 * Identifier l'appelant à partir de l'en-tête Authorization.
 *
 * @return array{id_auteur:int,id_cle:int,portee:array,source:string,client_id:string}|null
 */
function mcp_authentifier(): ?array {
	$entete = mcp_entete('Authorization');
	if (!$entete || !preg_match('/^Bearer\s+(\S+)$/i', trim($entete), $trouve)) {
		return null;
	}
	$presente = $trouve[1];

	// Jeton d'accès OAuth.
	if (str_starts_with($presente, _MCP_ETIQUETTE_ACCES . '_')) {
		$jeton = mcp_jeton_verifier($presente, 'acces');
		if (!$jeton) {
			return null;
		}
		$portee = json_decode((string) $jeton['portee'], true);

		return [
			'id_auteur' => (int) $jeton['id_auteur'],
			'id_cle' => (int) $jeton['id_cle'],
			'portee' => is_array($portee) ? $portee : ['lecture'],
			'source' => 'oauth',
			'client_id' => (string) $jeton['client_id'],
		];
	}

	// Clé API directe.
	$cle = mcp_cle_verifier($presente);
	if (!$cle) {
		return null;
	}
	$portee = json_decode((string) $cle['portee'], true);

	return [
		'id_auteur' => (int) $cle['id_auteur'],
		'id_cle' => (int) $cle['id_cle'],
		'portee' => is_array($portee) ? $portee : ['lecture'],
		'source' => 'cle',
		'client_id' => '',
	];
}

/**
 * Endosser l'identité d'un auteur SPIP pour la durée du hit.
 *
 * On reproduit ce que fait `auth_init_droits()` sans créer ni toucher de
 * session ni de cookie : le serveur n'ouvre pas de session SPIP, il se
 * contente d'alimenter les globales que lisent `autoriser()`, les pipelines
 * d'édition et le versionnage.
 *
 * @param int $id_auteur
 * @return array|null La ligne auteur, ou null si l'accès est refusé.
 */
function mcp_incarner(int $id_auteur): ?array {
	if (!$id_auteur) {
		return null;
	}
	$auteur = sql_fetsel('*', 'spip_auteurs', 'id_auteur=' . (int) $id_auteur);
	if (!$auteur) {
		return null;
	}
	if (in_array($auteur['statut'], ['5poubelle', ''], true)) {
		return null;
	}

	include_spip('inc/autoriser');
	if (!autoriser('loger', '', 0, $auteur)) {
		return null;
	}

	$GLOBALS['connect_id_auteur'] = $auteur['id_auteur'];
	$GLOBALS['connect_login'] = $auteur['login'];
	$GLOBALS['connect_statut'] = $auteur['statut'];

	$session = $auteur;
	// On ne transporte jamais les champs sensibles dans la session.
	foreach (['pass', 'htpass', 'low_sec', 'alea_actuel', 'alea_futur', 'cookie_oubli', 'backup_cles'] as $champ) {
		unset($session[$champ]);
	}
	$GLOBALS['visiteur_session'] = $session;

	$prefs = @unserialize((string) $auteur['prefs']);
	$GLOBALS['visiteur_session']['prefs'] = is_array($prefs) ? $prefs : [];
	$GLOBALS['visiteur_session']['prefs']['couleur'] ??= 2;

	$GLOBALS['visiteur_session'] = pipeline(
		'preparer_visiteur_session',
		['args' => ['row' => $auteur], 'data' => $GLOBALS['visiteur_session']]
	);

	// Le premier appel à autoriser() initialise $visiteur_session['restreint'],
	// indispensable pour les administrateurs restreints.
	if (!autoriser('ecrire')) {
		return null;
	}
	if (in_array($GLOBALS['connect_statut'], explode(',', _STATUT_AUTEUR_RUBRIQUE), true)) {
		if (!empty($GLOBALS['visiteur_session']['restreint']) && is_array($GLOBALS['visiteur_session']['restreint'])) {
			$GLOBALS['connect_id_rubrique'] = $GLOBALS['visiteur_session']['restreint'];
		}
		if ($GLOBALS['connect_statut'] === '0minirezo') {
			$GLOBALS['connect_toutes_rubriques'] = empty($GLOBALS['connect_id_rubrique']);
		}
	}

	// Langue de travail : celle de l'auteur si elle est connue.
	if (!empty($auteur['lang'])) {
		include_spip('inc/lang');
		lang_select($auteur['lang']);
	}

	return $auteur;
}

/**
 * La portée courante autorise-t-elle ce besoin ?
 *
 * @param array $portee
 * @param string $besoin
 * @return bool
 */
function mcp_portee_autorise(array $portee, string $besoin): bool {
	if ($besoin === '' || $besoin === 'lecture') {
		return true;
	}

	return in_array($besoin, $portee, true);
}

/**
 * Limiter le débit par clé.
 *
 * @param int $id_cle
 * @return bool True si la requête peut passer.
 */
function mcp_debit_verifier(int $id_cle): bool {
	if (!_MCP_DEBIT_MINUTE || !$id_cle) {
		return true;
	}
	$depuis = date('Y-m-d H:i:s', time() - 60);
	$appels = sql_countsel(
		'spip_mcp_journal',
		'id_cle=' . (int) $id_cle . ' AND date>' . sql_quote($depuis)
	);

	return $appels < _MCP_DEBIT_MINUTE;
}

/**
 * Exiger une authentification : 401 avec indication de découverte OAuth.
 *
 * L'en-tête `WWW-Authenticate` porte l'URL des métadonnées de la ressource
 * protégée (RFC 9728), ce qui permet au client de découvrir le serveur
 * d'autorisation même lorsque les chemins `/.well-known/` ne sont pas
 * réécrits vers SPIP.
 *
 * @param string $description
 * @return never
 */
function mcp_exiger_authentification(string $description = 'Jeton absent ou invalide') {
	$metadonnees = mcp_url_endpoint('metadonnees/ressource');
	$entete = 'Bearer realm="SPIP MCP", error="invalid_token"'
		. ', error_description="' . str_replace('"', '', $description) . '"'
		. ', resource_metadata="' . $metadonnees . '"';

	mcp_repondre_json(
		[
			'error' => 'invalid_token',
			'error_description' => $description,
			'resource_metadata' => $metadonnees,
		],
		401,
		['WWW-Authenticate' => $entete]
	);
}
