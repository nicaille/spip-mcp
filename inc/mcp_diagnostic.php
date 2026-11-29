<?php

/**
 * Serveur MCP — auto-diagnostic.
 *
 * Interroge le serveur depuis l'extérieur, par son adresse publique, et dit ce
 * qui marche et ce qui ne marche pas. C'est le premier endroit à consulter
 * quand un client MCP refuse de se connecter, en particulier derrière
 * Cloudflare : la page distingue un blocage du pare-feu, une règle de
 * réécriture absente et une erreur de configuration de SPIP.
 *
 * @package SPIP\MCP\Diagnostic
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_auth');
// Ces pages sont servies depuis une action publique : les filtres d'affichage
// et de dates ne sont pas chargés d'office, il faut les demander.
include_spip('inc/filtres');
include_spip('inc/filtres_dates');

/**
 * Servir le diagnostic, en HTML ou en JSON.
 *
 * Réservé aux webmestres : le rapport décrit l'infrastructure du site.
 *
 * @return never
 */
function mcp_diagnostic_servir() {
	include_spip('inc/autoriser');
	if (!autoriser('webmestre')) {
		include_spip('inc/mcp_pages');
		mcp_oauth_page_erreur(
			'Accès réservé',
			'Le diagnostic est réservé aux webmestres. Connectez-vous à l’espace privé.',
			403
		);
	}

	$rapport = mcp_diagnostic_executer();

	if ((string) (_request('format') ?? '') === 'json') {
		mcp_repondre_json($rapport);
	}

	include_spip('inc/mcp_pages');
	mcp_diagnostic_page($rapport);
}

/**
 * Exécuter toutes les vérifications.
 *
 * @return array
 */
function mcp_diagnostic_executer(): array {
	$verifications = [];

	// 1. Le secret du site, sans lequel aucune empreinte n'est fiable.
	$secret = mcp_secret();
	$verifications[] = [
		'code' => 'secret',
		'intitule' => 'Secret du site disponible',
		'etat' => $secret !== '' ? 'ok' : 'erreur',
		'detail' => $secret !== ''
			? 'Les clés et jetons peuvent être hachés avec le secret du site.'
			: 'Le secret du site est introuvable : le serveur refusera toute requête. '
				. 'Vérifiez le fichier config/connect.php et les droits sur config/.',
	];

	// 2. HTTPS : les clients MCP n'acceptent rien d'autre, hors boucle locale.
	$url = mcp_url_site();
	$https = str_starts_with($url, 'https://');
	$verifications[] = [
		'code' => 'https',
		'intitule' => 'Site servi en HTTPS',
		'etat' => $https ? 'ok' : 'erreur',
		'detail' => $https
			? 'Adresse publique : ' . $url
			: 'L’adresse du site est ' . $url . '. Les connecteurs MCP exigent HTTPS. '
				. 'Corrigez l’adresse du site dans la configuration de SPIP.',
	];

	// 3. Extensions PHP nécessaires.
	$manquantes = [];
	foreach (['json', 'openssl', 'mbstring'] as $extension) {
		if (!extension_loaded($extension)) {
			$manquantes[] = $extension;
		}
	}
	$verifications[] = [
		'code' => 'php',
		'intitule' => 'Extensions PHP',
		'etat' => $manquantes ? 'erreur' : 'ok',
		'detail' => $manquantes
			? 'Extensions absentes : ' . implode(', ', $manquantes) . '.'
			: 'json, openssl et mbstring sont présentes. PHP ' . PHP_VERSION . '.',
	];

	// 4. L'en-tête Authorization parvient-il à PHP ?
	//    Sur certains hébergements Apache en CGI, il est filtré : sans lui,
	//    aucune authentification n'est possible.
	$verifications[] = mcp_diagnostic_authorization();

	// 5. Réécriture *.api, qui donne l'adresse courte du serveur.
	$verifications[] = mcp_diagnostic_requete(
		'reecriture',
		'Adresse courte /mcp.api/ accessible',
		mcp_url_site() . '/mcp.api/metadonnees/ressource',
		'Si cette vérification échoue alors que la suivante réussit, la règle '
			. 'de réécriture *.api du htaccess.txt de SPIP n’est pas active. '
			. 'Décochez alors « La réécriture des adresses *.api est active » dans '
			. '« Configuration → Serveur MCP » : le connecteur annoncera l’adresse '
			. 'longue, qui fonctionne sans réécriture.'
	);

	// 6. Adresse longue, qui ne dépend d'aucune réécriture.
	$verifications[] = mcp_diagnostic_requete(
		'adresse_longue',
		'Adresse longue ?action=api_mcp accessible',
		mcp_url_site() . '/spip.php?action=api_mcp&arg=metadonnees/ressource',
		'Si celle-ci échoue aussi, le blocage est en amont de SPIP : pare-feu, '
			. 'proxy inverse, ou règle Cloudflare.'
	);

	// 7. Découverte OAuth aux emplacements normalisés.
	foreach ([
		'.well-known/oauth-authorization-server' => 'Métadonnées du serveur d’autorisation',
		'.well-known/oauth-protected-resource' => 'Métadonnées de la ressource protégée',
	] as $chemin => $intitule) {
		$verifications[] = mcp_diagnostic_requete(
			'wellknown',
			$intitule . ' (/' . $chemin . ')',
			mcp_url_site() . '/' . $chemin,
			'Ce chemin n’est pas servi par SPIP par défaut. Ajoutez la règle de '
				. 'réécriture indiquée plus bas, ou une règle de transformation '
				. 'Cloudflare. Sans elle, les clients qui exigent la découverte '
				. 'normalisée ne se connecteront pas, mais ceux qui lisent l’en-tête '
				. 'WWW-Authenticate fonctionneront.',
			true
		);
	}

	// 8. Le point d'entrée JSON-RPC répond-il bien 401 sans jeton ?
	$verifications[] = mcp_diagnostic_jsonrpc();

	// 9. Cloudflare est-il devant ?
	$verifications[] = mcp_diagnostic_cloudflare();

	// 10. État des tables du plugin.
	$verifications[] = mcp_diagnostic_tables();

	$erreurs = 0;
	$alertes = 0;
	foreach ($verifications as $verification) {
		if ($verification['etat'] === 'erreur') {
			$erreurs++;
		} elseif ($verification['etat'] === 'alerte') {
			$alertes++;
		}
	}

	return [
		'date' => date('c'),
		'adresse_serveur' => mcp_url_endpoint(),
		'adresse_longue' => mcp_url_site() . '/spip.php?action=api_mcp',
		'erreurs' => $erreurs,
		'alertes' => $alertes,
		'verifications' => $verifications,
		'regles_cloudflare' => mcp_diagnostic_regles_cloudflare(),
		'regles_reecriture' => mcp_diagnostic_regles_reecriture(),
	];
}

/**
 * L'en-tête Authorization parvient-il jusqu'à PHP ?
 *
 * @return array
 */
function mcp_diagnostic_authorization(): array {
	$url = mcp_url_endpoint_long();
	$reponse = mcp_diagnostic_appeler($url, [
		'methode' => 'POST',
		'entetes' => ['Authorization: Bearer spipmcp_diagnostic_diagnostic', 'Content-Type: application/json'],
		'corps' => '{"jsonrpc":"2.0","id":1,"method":"ping"}',
	]);

	if ($reponse['erreur']) {
		return [
			'code' => 'authorization',
			'intitule' => 'En-tête Authorization transmis à PHP',
			'etat' => 'alerte',
			'detail' => 'Vérification impossible : ' . $reponse['erreur'],
		];
	}
	// Un jeton bidon doit produire un 401 avec invalid_token : cela prouve que
	// l'en-tête est bien arrivé et a été examiné.
	$vu = $reponse['statut'] === 401 && str_contains((string) $reponse['corps'], 'invalid_token');

	return [
		'code' => 'authorization',
		'intitule' => 'En-tête Authorization transmis à PHP',
		'etat' => $vu ? 'ok' : 'alerte',
		'detail' => $vu
			? 'L’en-tête arrive bien jusqu’au plugin, qui a répondu 401 invalid_token.'
			: 'Réponse inattendue (' . $reponse['statut'] . ') : il est possible que '
				. 'l’en-tête Authorization soit filtré par le serveur web. Sur Apache en CGI, '
				. 'ajoutez « CGIPassAuth On » ou la règle RewriteRule du htaccess qui recopie '
				. 'l’en-tête dans HTTP_AUTHORIZATION.',
	];
}

/**
 * Le point d'entrée JSON-RPC répond-il correctement sans authentification ?
 *
 * @return array
 */
function mcp_diagnostic_jsonrpc(): array {
	$reponse = mcp_diagnostic_appeler(mcp_url_endpoint_long(), [
		'methode' => 'POST',
		'entetes' => ['Content-Type: application/json'],
		'corps' => '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}',
	]);

	if ($reponse['erreur']) {
		return [
			'code' => 'jsonrpc',
			'intitule' => 'Point d’entrée JSON-RPC',
			'etat' => 'erreur',
			'detail' => 'Appel impossible : ' . $reponse['erreur'],
		];
	}
	if ($reponse['statut'] === 401) {
		$metadonnees = str_contains((string) ($reponse['entetes']['www-authenticate'] ?? ''), 'resource_metadata');

		return [
			'code' => 'jsonrpc',
			'intitule' => 'Point d’entrée JSON-RPC',
			'etat' => 'ok',
			'detail' => 'Le serveur répond 401 sans jeton, comme attendu'
				. ($metadonnees
					? ', et indique où découvrir le serveur d’autorisation.'
					: '. En revanche l’en-tête WWW-Authenticate ne porte pas resource_metadata : '
						. 'vérifiez qu’un proxy ne le supprime pas.'),
		];
	}

	return [
		'code' => 'jsonrpc',
		'intitule' => 'Point d’entrée JSON-RPC',
		'etat' => 'erreur',
		'detail' => 'Statut inattendu : ' . $reponse['statut'] . '. '
			. 'Attendu : 401. Extrait de la réponse : '
			. mcp_diagnostic_extrait((string) $reponse['corps']),
	];
}

/**
 * Cloudflare est-il devant le site, et laisse-t-il passer le connecteur ?
 *
 * @return array
 */
function mcp_diagnostic_cloudflare(): array {
	$reponse = mcp_diagnostic_appeler(mcp_url_endpoint_long('metadonnees/ressource'), []);
	$entetes = (array) ($reponse['entetes'] ?? []);
	$cloudflare = isset($entetes['cf-ray']) || str_contains(strtolower((string) ($entetes['server'] ?? '')), 'cloudflare');

	if (!$cloudflare) {
		return [
			'code' => 'cloudflare',
			'intitule' => 'Cloudflare devant le site',
			'etat' => 'ok',
			'detail' => 'Aucun indice de Cloudflare sur les réponses : rien à régler de ce côté. '
				. 'Si vous venez de l’activer, relancez ce diagnostic.',
		];
	}

	// Cloudflare est là. Le connecteur passe-t-il malgré tout ?
	$bloque = in_array($reponse['statut'], [403, 429, 503], true)
		|| str_contains((string) $reponse['corps'], 'cf-browser-verification')
		|| str_contains((string) $reponse['corps'], 'Just a moment')
		|| str_contains((string) $reponse['corps'], 'Attention Required');

	if ($bloque) {
		return [
			'code' => 'cloudflare',
			'intitule' => 'Cloudflare devant le site',
			'etat' => 'erreur',
			'detail' => 'Cloudflare intercepte les requêtes vers le connecteur (statut '
				. $reponse['statut'] . '). Les clients MCP ne savent pas résoudre un défi '
				. 'JavaScript : il faut exempter le chemin du connecteur. Les règles exactes '
				. 'sont données plus bas.',
		];
	}

	$cache = strtolower((string) ($entetes['cf-cache-status'] ?? ''));
	if ($cache !== '' && !in_array($cache, ['dynamic', 'bypass', 'miss'], true)) {
		return [
			'code' => 'cloudflare',
			'intitule' => 'Cloudflare devant le site',
			'etat' => 'alerte',
			'detail' => 'Cloudflare met en cache les réponses du connecteur (CF-Cache-Status : '
				. $cache . '). Une réponse d’API mise en cache renverra des données périmées '
				. 'ou le jeton d’une autre personne. Ajoutez une règle de cache qui contourne '
				. 'le cache sur le chemin du connecteur.',
		];
	}

	return [
		'code' => 'cloudflare',
		'intitule' => 'Cloudflare devant le site',
		'etat' => 'ok',
		'detail' => 'Cloudflare est présent et laisse passer les requêtes du connecteur '
			. 'sans les mettre en cache. Vérifiez que les règles recommandées plus bas sont '
			. 'bien en place, pour que cela reste vrai sous charge.',
	];
}

/**
 * Les tables du plugin sont-elles en place ?
 *
 * @return array
 */
function mcp_diagnostic_tables(): array {
	include_spip('inc/mcp_objets');
	$attendues = ['spip_mcp_cles', 'spip_mcp_clients', 'spip_mcp_jetons', 'spip_mcp_apercus', 'spip_mcp_journal'];
	$manquantes = [];
	foreach ($attendues as $table) {
		if (!mcp_table_existe($table)) {
			$manquantes[] = $table;
		}
	}
	if ($manquantes) {
		return [
			'code' => 'tables',
			'intitule' => 'Tables du plugin',
			'etat' => 'erreur',
			'detail' => 'Tables absentes : ' . implode(', ', $manquantes)
				. '. Désactivez puis réactivez le plugin pour relancer son installation.',
		];
	}
	$cles = (int) sql_countsel('spip_mcp_cles', "statut='actif'");

	return [
		'code' => 'tables',
		'intitule' => 'Tables du plugin',
		'etat' => $cles ? 'ok' : 'alerte',
		'detail' => $cles
			? $cles . ' clé(s) API active(s).'
			: 'Les tables sont en place, mais aucune clé API n’a encore été créée : '
				. 'personne ne peut donc se connecter. Créez-en une depuis '
				. '« Publication → Clés API MCP ».',
	];
}

/**
 * Vérifier qu'une adresse répond.
 *
 * @param string $code
 * @param string $intitule
 * @param string $url
 * @param string $conseil
 * @param bool $alerte_si_echec Un échec est-il une alerte plutôt qu'une erreur ?
 * @return array
 */
function mcp_diagnostic_requete(string $code, string $intitule, string $url, string $conseil, bool $alerte_si_echec = false): array {
	$reponse = mcp_diagnostic_appeler($url, []);

	if ($reponse['erreur']) {
		return [
			'code' => $code,
			'intitule' => $intitule,
			'etat' => $alerte_si_echec ? 'alerte' : 'erreur',
			'detail' => 'Appel impossible : ' . $reponse['erreur'] . ' ' . $conseil,
			'url' => $url,
		];
	}
	$json = json_decode((string) $reponse['corps'], true);
	$ok = $reponse['statut'] === 200 && is_array($json) && !empty($json['resource'] ?? $json['issuer'] ?? null);

	return [
		'code' => $code,
		'intitule' => $intitule,
		'etat' => $ok ? 'ok' : ($alerte_si_echec ? 'alerte' : 'erreur'),
		'detail' => $ok
			? 'Répond 200 avec des métadonnées valides.'
			: 'Statut ' . $reponse['statut'] . '. ' . $conseil,
		'url' => $url,
	];
}

/**
 * Appeler une adresse du site et décrire la réponse.
 *
 * On passe par cURL quand il est là, parce qu'il permet de lire les en-têtes
 * de réponse, ce dont le diagnostic a besoin pour reconnaître Cloudflare.
 *
 * @param string $url
 * @param array $options
 * @return array{statut:int,corps:string,entetes:array,erreur:string}
 */
function mcp_diagnostic_appeler(string $url, array $options): array {
	$vide = ['statut' => 0, 'corps' => '', 'entetes' => [], 'erreur' => ''];

	if (!function_exists('curl_init')) {
		// Repli : on se contente du corps, sans les en-têtes.
		include_spip('inc/distant');
		$corps = recuperer_url($url, [
			'methode' => (string) ($options['methode'] ?? 'GET'),
			'datas' => (string) ($options['corps'] ?? ''),
			'taille_max' => 65536,
		]);
		if (!is_array($corps) || empty($corps['page'])) {
			return array_merge($vide, ['erreur' => 'cURL absent et récupération par SPIP infructueuse.']);
		}

		return array_merge($vide, [
			'statut' => (int) ($corps['status'] ?? 0),
			'corps' => (string) $corps['page'],
		]);
	}

	$entetes_recus = [];
	$curl = curl_init();
	curl_setopt_array($curl, [
		CURLOPT_URL => $url,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_TIMEOUT => 12,
		CURLOPT_CONNECTTIMEOUT => 6,
		CURLOPT_USERAGENT => 'SPIP-MCP-diagnostic/' . _MCP_VERSION,
		CURLOPT_HEADERFUNCTION => static function ($handle, $ligne) use (&$entetes_recus) {
			$morceaux = explode(':', (string) $ligne, 2);
			if (count($morceaux) === 2) {
				$entetes_recus[strtolower(trim($morceaux[0]))] = trim($morceaux[1]);
			}

			return strlen((string) $ligne);
		},
	]);
	if ((string) ($options['methode'] ?? 'GET') === 'POST') {
		curl_setopt($curl, CURLOPT_POST, true);
		curl_setopt($curl, CURLOPT_POSTFIELDS, (string) ($options['corps'] ?? ''));
	}
	if (!empty($options['entetes'])) {
		curl_setopt($curl, CURLOPT_HTTPHEADER, (array) $options['entetes']);
	}

	$corps = curl_exec($curl);
	$erreur = curl_error($curl);
	$statut = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
	curl_close($curl);

	if ($corps === false) {
		return array_merge($vide, ['erreur' => $erreur ?: 'échec de la requête']);
	}

	return [
		'statut' => $statut,
		'corps' => substr((string) $corps, 0, 65536),
		'entetes' => $entetes_recus,
		'erreur' => '',
	];
}

/**
 * Extrait lisible d'une réponse.
 *
 * @param string $corps
 * @return string
 */
function mcp_diagnostic_extrait(string $corps): string {
	$corps = trim(preg_replace('/\s+/', ' ', strip_tags($corps)) ?? '');

	return mb_substr($corps, 0, 220) . (mb_strlen($corps) > 220 ? '…' : '');
}

/**
 * Règles Cloudflare recommandées.
 *
 * @return array
 */
function mcp_diagnostic_regles_cloudflare(): array {
	$hote = (string) parse_url(mcp_url_site(), PHP_URL_HOST);
	$expression = '(http.host eq "' . $hote . '" and (starts_with(http.request.uri.path, "/mcp.api") '
		. 'or starts_with(http.request.uri.path, "/.well-known/oauth-") '
		. 'or http.request.uri.query contains "action=api_mcp"))';

	return [
		[
			'ou' => 'Sécurité → WAF → Règles personnalisées',
			'nom' => 'MCP — ne pas challenger',
			'action' => 'Skip : Managed Rules, Rate Limiting, Bot Fight Mode, Super Bot Fight Mode',
			'expression' => $expression,
			'pourquoi' => 'Un client MCP est un programme : il ne sait pas résoudre un défi '
				. 'JavaScript ni cliquer sur une case. Toute interception le fait échouer '
				. 'avec une erreur de connexion que rien n’explique côté SPIP.',
		],
		[
			'ou' => 'Règles → Règles de cache',
			'nom' => 'MCP — contourner le cache',
			'action' => 'Cache eligibility : Bypass cache',
			'expression' => $expression,
			'pourquoi' => 'Les réponses du connecteur contiennent des données propres à '
				. 'chaque personne et des jetons. Une réponse mise en cache serait servie '
				. 'à quelqu’un d’autre.',
		],
		[
			'ou' => 'Règles → Règles de transformation → Réécrire l’URL',
			'nom' => 'MCP — découverte OAuth',
			'action' => 'Rewrite to : concat("/spip.php?action=api_mcp&arg=metadonnees/", '
				. 'substring(http.request.uri.path, 21))',
			'expression' => '(starts_with(http.request.uri.path, "/.well-known/oauth-"))',
			'pourquoi' => 'À défaut de modifier le .htaccess, cette règle fait servir par SPIP '
				. 'les deux documents de découverte OAuth que la norme situe à la racine du '
				. 'domaine. Adaptez la correspondance si votre SPIP est dans un sous-dossier.',
		],
		[
			'ou' => 'Vitesse → Optimisation → Rocket Loader et minification',
			'nom' => 'MCP — pas de réécriture de contenu',
			'action' => 'Désactiver pour ce chemin',
			'expression' => $expression,
			'pourquoi' => 'Toute réécriture du corps de la réponse casse le JSON.',
		],
	];
}

/**
 * Règles de réécriture serveur recommandées.
 *
 * @return array
 */
function mcp_diagnostic_regles_reecriture(): array {
	return [
		'apache' => <<<'CONF'
			# À ajouter dans le .htaccess à la racine du site, avant les règles de SPIP.
			<IfModule mod_rewrite.c>
			RewriteEngine On

			# Découverte OAuth, aux emplacements normalisés (RFC 8414 et RFC 9728).
			RewriteRule ^\.well-known/oauth-authorization-server/?$ spip.php?action=api_mcp&arg=metadonnees/serveur [QSA,L]
			RewriteRule ^\.well-known/oauth-protected-resource(/.*)?$ spip.php?action=api_mcp&arg=metadonnees/ressource [QSA,L]

			# Adresse courte, si la règle *.api de SPIP n'est pas active.
			RewriteRule ^mcp/?$ spip.php?action=api_mcp [QSA,L]
			RewriteRule ^mcp/(.*)$ spip.php?action=api_mcp&arg=$1 [QSA,L]

			# Sur Apache en CGI ou FastCGI, recopier l'en-tête Authorization,
			# que PHP ne voit pas autrement.
			RewriteCond %{HTTP:Authorization} ^(.+)$
			RewriteRule ^ - [E=HTTP_AUTHORIZATION:%1]
			</IfModule>
			CONF,
		'nginx' => <<<'CONF'
			# À ajouter dans le bloc server, avant la directive location / de SPIP.
			location = /.well-known/oauth-authorization-server {
			    rewrite ^ /spip.php?action=api_mcp&arg=metadonnees/serveur last;
			}
			location ^~ /.well-known/oauth-protected-resource {
			    rewrite ^ /spip.php?action=api_mcp&arg=metadonnees/ressource last;
			}
			location ^~ /mcp.api/ {
			    rewrite ^/mcp\.api/(.*)$ /spip.php?action=api_mcp&arg=$1 last;
			}
			location = /mcp {
			    rewrite ^ /spip.php?action=api_mcp last;
			}
			CONF,
	];
}

/**
 * Page HTML du diagnostic.
 *
 * @param array $rapport
 * @return never
 */
function mcp_diagnostic_page(array $rapport) {
	$corps = '<h1>Diagnostic du serveur MCP</h1>';
	$corps .= '<p class="sous-titre">Vérifications faites depuis l’extérieur, par l’adresse '
		. 'publique du site, le ' . entites_html(affdate_heure($rapport['date'])) . '.</p>';

	if ($rapport['erreurs']) {
		$corps .= '<div class="alerte"><strong>' . (int) $rapport['erreurs']
			. ' point(s) bloquant(s)</strong> : le connecteur ne fonctionnera pas tant '
			. 'qu’ils ne sont pas réglés.</div>';
	} elseif ($rapport['alertes']) {
		$corps .= '<div class="carte"><strong>' . (int) $rapport['alertes']
			. ' point(s) d’attention</strong> : le connecteur devrait fonctionner, '
			. 'mais certains clients peuvent échouer.</div>';
	} else {
		$corps .= '<div class="succes"><strong>Tout est en ordre.</strong></div>';
	}

	$corps .= '<div class="carte"><h2>Adresse à donner aux clients MCP</h2><table>';
	$corps .= '<tr><th>Recommandée</th><td><code>' . entites_html((string) $rapport['adresse_serveur']) . '</code></td></tr>';
	$corps .= '<tr><th>Repli sans réécriture</th><td><code>' . entites_html((string) $rapport['adresse_longue']) . '</code></td></tr>';
	$corps .= '</table></div>';

	$puces = ['ok' => '✅', 'alerte' => '⚠️', 'erreur' => '⛔'];
	$corps .= '<div class="carte"><h2>Vérifications</h2><table>';
	foreach ((array) $rapport['verifications'] as $verification) {
		$corps .= '<tr><th>' . ($puces[$verification['etat']] ?? '') . ' '
			. entites_html((string) $verification['intitule']) . '</th><td>'
			. entites_html((string) $verification['detail']);
		if (!empty($verification['url'])) {
			$corps .= '<br><code>' . entites_html((string) $verification['url']) . '</code>';
		}
		$corps .= '</td></tr>';
	}
	$corps .= '</table></div>';

	$corps .= '<div class="carte"><h2>Règles Cloudflare recommandées</h2>';
	foreach ((array) $rapport['regles_cloudflare'] as $regle) {
		$corps .= '<h3 style="margin:18px 0 4px">' . entites_html((string) $regle['nom']) . '</h3>';
		$corps .= '<table>';
		$corps .= '<tr><th>Où</th><td>' . entites_html((string) $regle['ou']) . '</td></tr>';
		$corps .= '<tr><th>Action</th><td>' . entites_html((string) $regle['action']) . '</td></tr>';
		$corps .= '<tr><th>Expression</th><td><code>' . entites_html((string) $regle['expression']) . '</code></td></tr>';
		$corps .= '<tr><th>Pourquoi</th><td>' . entites_html((string) $regle['pourquoi']) . '</td></tr>';
		$corps .= '</table>';
	}
	$corps .= '</div>';

	$corps .= '<div class="carte"><h2>Règles de réécriture serveur</h2>';
	foreach ((array) $rapport['regles_reecriture'] as $serveur => $conf) {
		$corps .= '<h3 style="margin:18px 0 4px">' . entites_html(ucfirst((string) $serveur)) . '</h3>';
		$corps .= '<pre>' . entites_html((string) $conf) . '</pre>';
	}
	$corps .= '</div>';

	$corps .= '<p><a class="bouton secondaire" href="'
		. entites_html(mcp_url_endpoint('diagnostic') . '?format=json')
		. '">Obtenir ce rapport en JSON</a></p>';

	mcp_page_envoyer('Diagnostic du serveur MCP', $corps);
}
