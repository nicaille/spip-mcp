<?php

/**
 * Serveur MCP — protocole JSON-RPC 2.0 et poignée de main MCP.
 *
 * Transport « Streamable HTTP » en mode réponse JSON : chaque requête POST
 * reçoit immédiatement sa réponse, sans flux SSE maintenu ouvert. C'est le
 * mode explicitement prévu par la spécification, et le seul qui traverse
 * sereinement un proxy inverse ou Cloudflare, qui tamponnent et coupent les
 * connexions longues.
 *
 * @package SPIP\MCP\Protocole
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_outils');

/**
 * Révisions du protocole acceptées.
 *
 * @return array
 */
function mcp_protocoles(): array {
	return array_values(array_filter(array_map('trim', explode(',', (string) _MCP_PROTOCOLES))));
}

/**
 * Négocier la révision du protocole.
 *
 * Si le client demande une révision connue, on la lui confirme. S'il demande
 * une révision plus récente que celles que nous connaissons, on répond avec
 * la nôtre : c'est au client de décider s'il poursuit.
 *
 * @param string $demandee
 * @return string
 */
function mcp_protocole_negocier(string $demandee): string {
	$connues = mcp_protocoles();
	if ($demandee !== '' && in_array($demandee, $connues, true)) {
		return $demandee;
	}

	return (string) reset($connues);
}

/**
 * Fabriquer une réponse JSON-RPC de succès.
 *
 * @param mixed $id
 * @param mixed $resultat
 * @return array
 */
function mcp_rpc_resultat($id, $resultat): array {
	return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultat];
}

/**
 * Fabriquer une réponse JSON-RPC d'erreur.
 *
 * @param mixed $id
 * @param int $code
 * @param string $message
 * @param mixed $donnees
 * @return array
 */
function mcp_rpc_erreur($id, int $code, string $message, $donnees = null): array {
	$erreur = ['code' => $code, 'message' => $message];
	if ($donnees !== null) {
		$erreur['data'] = $donnees;
	}

	return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $erreur];
}

/**
 * Consignes générales renvoyées au client lors de l'initialisation.
 *
 * Ce texte compte : c'est lui qui apprend à l'assistant comment se comporter
 * avec ce serveur, et notamment qu'il ne doit jamais enchaîner un aperçu et
 * son exécution sans l'accord de la personne.
 *
 * @return string
 */
function mcp_instructions(): string {
	$nom_site = (string) (lire_config('nom_site') ?: 'ce site SPIP');

	return <<<TEXTE
		Vous êtes connecté à l’espace de publication de « {$nom_site} », un site SPIP.

		Règles de ce serveur, à respecter sans exception :

		1. Toute action qui modifie le site se fait en deux temps. Le premier appel d’un
		   outil d’écriture ne modifie rien : il renvoie un aperçu de ce qui serait fait.
		   Montrez cet aperçu à la personne, intégralement, et attendez son accord explicite
		   avant de rappeler l’outil avec le jeton de confirmation. N’enchaînez jamais les
		   deux appels de votre propre initiative, même si la demande initiale semblait claire.
		2. Vous agissez avec les droits SPIP de la personne qui a créé la clé API, jamais
		   plus. Un refus pour droits insuffisants est une réponse normale, à rapporter
		   telle quelle, pas un obstacle à contourner.
		3. Les objets éditoriaux de ce site ne sont pas connus d’avance. Appelez
		   `lister_types_objets` puis `decrire_objet` avant d’écrire dans un type que vous
		   n’avez pas encore manipulé : les champs, les statuts et les obligations varient
		   d’un site à l’autre selon les plugins installés.
		4. Les textes acceptent les raccourcis typographiques de SPIP ({{gras}}, {italique},
		   [texte->url], intertitres {{{…}}}). N’écrivez pas de HTML brut dans les champs de
		   contenu.
		5. En cas de doute sur une cible, listez et lisez avant d’écrire. Les identifiants
		   sont stables, les titres ne le sont pas.
		TEXTE;
}

/**
 * Traiter une requête JSON-RPC unique.
 *
 * @param array $requete
 * @param array $contexte
 * @return array|null Null pour une notification (pas de réponse attendue).
 */
function mcp_rpc_traiter_une(array $requete, array $contexte): ?array {
	$id = $requete['id'] ?? null;
	$methode = (string) ($requete['method'] ?? '');
	$params = (array) ($requete['params'] ?? []);
	$est_notification = !array_key_exists('id', $requete);

	if (($requete['jsonrpc'] ?? '') !== '2.0') {
		return $est_notification ? null : mcp_rpc_erreur($id, -32600, 'Champ jsonrpc attendu à "2.0".');
	}
	if ($methode === '') {
		return $est_notification ? null : mcp_rpc_erreur($id, -32600, 'Méthode absente.');
	}

	switch ($methode) {

		case 'initialize':
			$protocole = mcp_protocole_negocier((string) ($params['protocolVersion'] ?? ''));

			return mcp_rpc_resultat($id, [
				'protocolVersion' => $protocole,
				'capabilities' => [
					'tools' => ['listChanged' => false],
					'resources' => ['subscribe' => false, 'listChanged' => false],
					'prompts' => ['listChanged' => false],
					'logging' => new stdClass(),
				],
				'serverInfo' => [
					'name' => 'spip-mcp',
					'title' => 'SPIP — ' . (string) (lire_config('nom_site') ?: 'serveur MCP'),
					'version' => _MCP_VERSION,
				],
				'instructions' => mcp_instructions(),
			]);

		case 'notifications/initialized':
		case 'notifications/cancelled':
		case 'notifications/roots/list_changed':
			return null;

		case 'ping':
			return mcp_rpc_resultat($id, new stdClass());

		case 'logging/setLevel':
			return mcp_rpc_resultat($id, new stdClass());

		case 'tools/list':
			return mcp_rpc_resultat($id, ['tools' => mcp_outils_lister($contexte)]);

		case 'tools/call':
			$nom = (string) ($params['name'] ?? '');
			if ($nom === '') {
				return mcp_rpc_erreur($id, -32602, 'Nom d’outil absent.');
			}
			$arguments = (array) ($params['arguments'] ?? []);
			if (!mcp_debit_verifier((int) ($contexte['id_cle'] ?? 0))) {
				return mcp_rpc_resultat($id, mcp_outil_erreur(
					'Trop d’appels pour cette clé (limite : ' . _MCP_DEBIT_MINUTE . ' par minute). '
					. 'Patientez une minute.'
				));
			}

			return mcp_rpc_resultat($id, mcp_outils_appeler($nom, $arguments, $contexte));

		case 'resources/list':
			return mcp_rpc_resultat($id, ['resources' => mcp_ressources_lister()]);

		case 'resources/templates/list':
			return mcp_rpc_resultat($id, ['resourceTemplates' => []]);

		case 'resources/read':
			$uri = (string) ($params['uri'] ?? '');
			$contenu = mcp_ressource_lire($uri, $contexte);
			if ($contenu === null) {
				return mcp_rpc_erreur($id, -32602, 'Ressource inconnue : ' . $uri);
			}

			return mcp_rpc_resultat($id, ['contents' => [$contenu]]);

		case 'prompts/list':
			return mcp_rpc_resultat($id, ['prompts' => mcp_invites_lister()]);

		case 'prompts/get':
			$invite = mcp_invite_obtenir(
				(string) ($params['name'] ?? ''),
				(array) ($params['arguments'] ?? [])
			);
			if ($invite === null) {
				return mcp_rpc_erreur($id, -32602, 'Invite inconnue.');
			}

			return mcp_rpc_resultat($id, $invite);

		case 'completion/complete':
			return mcp_rpc_resultat($id, ['completion' => ['values' => [], 'hasMore' => false]]);

		default:
			return $est_notification
				? null
				: mcp_rpc_erreur($id, -32601, 'Méthode non prise en charge : ' . $methode);
	}
}

/**
 * Ressources exposées en lecture.
 *
 * @return array
 */
function mcp_ressources_lister(): array {
	return [
		[
			'uri' => 'spip://site',
			'name' => 'Description du site',
			'title' => 'Site SPIP : version, langues, plugins',
			'description' => 'Version de SPIP, langues activées, plugins actifs et réglages '
				. 'utiles pour comprendre ce que ce site sait faire.',
			'mimeType' => 'application/json',
		],
		[
			'uri' => 'spip://objets',
			'name' => 'Objets éditoriaux',
			'title' => 'Inventaire des types de contenus détectés',
			'description' => 'Tous les types de contenus réellement déclarés sur ce site, '
				. 'avec leurs statuts, leurs parentés et le nombre d’enregistrements.',
			'mimeType' => 'application/json',
		],
		[
			'uri' => 'spip://raccourcis',
			'name' => 'Raccourcis typographiques SPIP',
			'title' => 'Mémo de la syntaxe des textes SPIP',
			'description' => 'La syntaxe à employer dans les champs de contenu.',
			'mimeType' => 'text/markdown',
		],
	];
}

/**
 * Lire une ressource.
 *
 * @param string $uri
 * @param array $contexte
 * @return array|null
 */
function mcp_ressource_lire(string $uri, array $contexte): ?array {
	include_spip('outils/mcp_socle');

	switch ($uri) {
		case 'spip://site':
			[$donnees] = mcp_outil_site_decrire([], $contexte);

			return [
				'uri' => $uri,
				'mimeType' => 'application/json',
				'text' => (string) json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
			];

		case 'spip://objets':
			return [
				'uri' => $uri,
				'mimeType' => 'application/json',
				'text' => (string) json_encode(
					mcp_objets_inventaire(),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
				),
			];

		case 'spip://raccourcis':
			return [
				'uri' => $uri,
				'mimeType' => 'text/markdown',
				'text' => mcp_memo_raccourcis(),
			];
	}

	return null;
}

/**
 * Mémo de la syntaxe SPIP, à destination de l'assistant.
 *
 * @return string
 */
function mcp_memo_raccourcis(): string {
	return <<<TEXTE
		# Raccourcis typographiques SPIP

		À employer dans les champs de contenu (`texte`, `chapo`, `descriptif`, `ps`).
		N’écrivez pas de HTML brut : SPIP le neutralise ou le laisse tel quel selon la
		configuration du site.

		| Effet | Écriture |
		| --- | --- |
		| Gras | `{{texte}}` |
		| Italique | `{texte}` |
		| Intertitre | `{{{Mon intertitre}}}` |
		| Lien | `[libellé->https://exemple.org]` |
		| Lien interne | `[libellé->art42]`, `[->rub7]`, `[->doc12]` |
		| Note de bas de page | `[[Ma note]]` |
		| Paragraphe | une ligne vide |
		| Liste à puces | `-* premier` puis `-* second` |
		| Liste numérotée | `-# premier` |
		| Citation | `<quote>…</quote>` |
		| Code | `<code>…</code>`, bloc : `<cadre>…</cadre>` |
		| Tableau | `| cellule | cellule |`, en-tête avec `|{{titre}}|` |
		| Document joint | `<doc12>`, image : `<img13>`, vignette : `<emb14>` |
		| Horizontale | `----` |

		Les documents ne s’insèrent qu’avec l’identifiant renvoyé par les outils de la
		médiathèque, jamais avec une URL de fichier.
		TEXTE;
}

/**
 * Invites proposées au client.
 *
 * @return array
 */
function mcp_invites_lister(): array {
	return [
		[
			'name' => 'rediger_article',
			'title' => 'Rédiger un article',
			'description' => 'Rédiger un brouillon d’article dans une rubrique, '
				. 'avec les raccourcis SPIP et sans jamais publier sans accord.',
			'arguments' => [
				['name' => 'sujet', 'description' => 'Le sujet de l’article', 'required' => true],
				['name' => 'rubrique', 'description' => 'Nom ou identifiant de la rubrique', 'required' => false],
			],
		],
		[
			'name' => 'traduire_contenu',
			'title' => 'Traduire un contenu',
			'description' => 'Traduire un article dans une autre langue et le lier '
				. 'au groupe de traduction de l’original.',
			'arguments' => [
				['name' => 'reference', 'description' => 'Identifiant ou titre de l’article', 'required' => true],
				['name' => 'langue', 'description' => 'Code de langue cible (en, es, pt_br…)', 'required' => true],
			],
		],
		[
			'name' => 'inventaire_site',
			'title' => 'Faire l’inventaire du site',
			'description' => 'Dresser l’état des lieux : types de contenus, volumes, '
				. 'brouillons en attente, médiathèque.',
			'arguments' => [],
		],
	];
}

/**
 * Obtenir le contenu d'une invite.
 *
 * @param string $nom
 * @param array $arguments
 * @return array|null
 */
function mcp_invite_obtenir(string $nom, array $arguments): ?array {
	$sujet = (string) ($arguments['sujet'] ?? '');
	$rubrique = (string) ($arguments['rubrique'] ?? '');
	$reference = (string) ($arguments['reference'] ?? '');
	$langue = (string) ($arguments['langue'] ?? '');

	$textes = [
		'rediger_article' => "Rédige un article sur : {$sujet}\n\n"
			. ($rubrique !== '' ? "Rubrique visée : {$rubrique}.\n" : "Commence par lister les rubriques pour choisir où le placer.\n")
			. "Procède ainsi : propose-moi d’abord le plan et le titre, puis prépare l’article "
			. "en brouillon avec les raccourcis typographiques SPIP. Montre-moi l’aperçu avant "
			. "toute écriture, et ne publie rien sans que je te le demande.",
		'traduire_contenu' => "Traduis le contenu « {$reference} » en « {$langue} ».\n\n"
			. "Lis d’abord l’original, propose-moi la traduction du titre et du texte, puis, "
			. "après mon accord, crée l’article traduit, affecte-lui la langue et rattache-le "
			. "au groupe de traduction de l’original. Laisse-le en brouillon.",
		'inventaire_site' => "Dresse l’inventaire de ce site SPIP.\n\n"
			. "Appelle `lister_types_objets`, puis pour chaque type notable donne-moi les "
			. "volumes, les contenus en attente de validation, et ce qui mériterait attention "
			. "(brouillons anciens, articles sans rubrique, documents orphelins). "
			. "Ne modifie rien.",
	];

	if (!isset($textes[$nom])) {
		return null;
	}

	return [
		'description' => (string) (mcp_invites_index()[$nom]['description'] ?? ''),
		'messages' => [
			[
				'role' => 'user',
				'content' => ['type' => 'text', 'text' => $textes[$nom]],
			],
		],
	];
}

/**
 * Index des invites par nom.
 *
 * @return array
 */
function mcp_invites_index(): array {
	$index = [];
	foreach (mcp_invites_lister() as $invite) {
		$index[$invite['name']] = $invite;
	}

	return $index;
}

/**
 * Traiter le corps d'une requête, simple ou en lot.
 *
 * @param array $corps
 * @param array $contexte
 * @return array|null Réponse à sérialiser, ou null si rien n'est attendu.
 */
function mcp_rpc_traiter($corps, array $contexte) {
	// Lot JSON-RPC.
	if (is_array($corps) && array_is_list($corps)) {
		if (!$corps) {
			return mcp_rpc_erreur(null, -32600, 'Lot vide.');
		}
		$reponses = [];
		foreach ($corps as $requete) {
			if (!is_array($requete)) {
				$reponses[] = mcp_rpc_erreur(null, -32600, 'Requête invalide dans le lot.');
				continue;
			}
			$reponse = mcp_rpc_traiter_une($requete, $contexte);
			if ($reponse !== null) {
				$reponses[] = $reponse;
			}
		}

		return $reponses ?: null;
	}

	if (!is_array($corps)) {
		return mcp_rpc_erreur(null, -32600, 'Requête invalide.');
	}

	return mcp_rpc_traiter_une($corps, $contexte);
}
