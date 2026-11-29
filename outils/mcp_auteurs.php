<?php

/**
 * Serveur MCP — outils sur les auteurs.
 *
 * Les comptes sont des données personnelles : la liste des auteurs avec leurs
 * adresses courriel passe par l'aperçu en deux temps comme une écriture, et
 * l'adresse n'est renvoyée qu'aux comptes qui y ont droit dans SPIP.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Déclaration des outils sur les auteurs.
 *
 * @return array
 */
function mcp_outils_auteurs(): array {
	// Les champs que ce site a ajoutés aux comptes rejoignent le schéma.
	$ajoutes = mcp_schema_champs_ajoutes('auteur', ['nom', 'bio', 'nom_site', 'url_site']);

	return [

		'lister_auteurs' => [
			'titre' => 'Lister les auteurs',
			'description' => 'Liste les comptes du site : nom, statut, nombre d’articles. '
				. 'Les adresses courriel ne sont incluses que si vous avez le droit de les voir, '
				. 'et seulement si vous les demandez explicitement.',
			'portee' => 'auteurs',
			'lecture_sensible' => true,
			'schema' => [
				'statut' => [
					'type' => 'string',
					'description' => 'Filtrer sur un statut : 0minirezo (administrateur), '
						. '1comite (rédacteur), 6forum (visiteur), 5poubelle, nouveau.',
				],
				'recherche' => ['type' => 'string', 'description' => 'Fragment cherché dans le nom et l’identifiant.'],
				'avec_courriel' => [
					'type' => 'boolean',
					'description' => 'Inclure les adresses courriel. Soumis à vos droits SPIP.',
				],
				'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => _MCP_LIMITE_MAX, 'description' => 'Nombre de résultats.'],
				'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Décalage.'],
			],
			'requis' => [],
			'preparer' => 'mcp_outil_lister_auteurs_preparer',
			'executer' => 'mcp_outil_lister_auteurs_executer',
			'lire' => 'mcp_outil_lister_auteurs_lire',
			'idempotent' => true,
		],

		'lire_auteur' => [
			'titre' => 'Lire un auteur',
			'description' => 'Détaille un compte : nom, statut, biographie, site, et les '
				. 'contenus dont il est auteur. L’adresse courriel n’apparaît que si vos '
				. 'droits SPIP le permettent.',
			'portee' => 'auteurs',
			'schema' => [
				'id_auteur' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
			],
			'requis' => ['id_auteur'],
			'lire' => 'mcp_outil_lire_auteur',
			'idempotent' => true,
		],

		'modifier_auteur' => [
			'titre' => 'Modifier la fiche d’un auteur',
			'description' => 'Modifie les informations publiques d’un compte : nom, biographie, '
				. 'site web. Ne touche ni à l’identifiant de connexion, ni au mot de passe, '
				. 'ni au statut : ces opérations restent réservées à l’espace privé.',
			'portee' => 'auteurs',
			'ecriture' => true,
			'schema' => [
				'id_auteur' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'nom' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Nom affiché.'],
				'bio' => ['type' => 'string', 'description' => 'Biographie, raccourcis SPIP acceptés.'],
				'nom_site' => ['type' => 'string', 'description' => 'Nom du site personnel.'],
				'url_site' => ['type' => 'string', 'description' => 'Adresse du site personnel.'],
			] + $ajoutes,
			'requis' => ['id_auteur'],
			'preparer' => 'mcp_outil_modifier_auteur_preparer',
			'executer' => 'mcp_outil_modifier_auteur_executer',
		],
	];
}

/**
 * L'appelant peut-il voir les adresses courriel ?
 *
 * @return bool
 */
function mcp_auteurs_voir_courriels(): bool {
	include_spip('inc/autoriser');

	return autoriser('configurer') || autoriser('webmestre');
}

/**
 * Construire la requête de listing des auteurs.
 *
 * @param array $args
 * @return array{0:string,1:int,2:int}
 */
function mcp_auteurs_condition(array $args): array {
	$where = [];
	if (!empty($args['statut'])) {
		$where[] = 'statut=' . sql_quote((string) $args['statut']);
	} else {
		$where[] = "statut!='5poubelle'";
	}
	$cherches = [];
	if (!empty($args['recherche'])) {
		$motif = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $args['recherche']) . '%';
		$cherches = ['nom', 'login'];
		$ou = ['nom LIKE ' . sql_quote($motif), 'login LIKE ' . sql_quote($motif)];
		// Et les colonnes que ce site a ajoutées aux comptes.
		$ou = array_merge($ou, mcp_crud_clauses_champs_ajoutes('auteur', $motif, '', $cherches));
		$where[] = '(' . implode(' OR ', $ou) . ')';
	}
	$limite = min(max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)), (int) _MCP_LIMITE_MAX);
	$offset = max(0, (int) ($args['offset'] ?? 0));

	return [implode(' AND ', $where), $limite, $offset, $cherches];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_auteurs_preparer(array $args, array $contexte): array {
	[$condition, $limite, $offset, ] = mcp_auteurs_condition($args);
	$total = (int) sql_countsel('spip_auteurs', $condition);
	$avec_courriel = !empty($args['avec_courriel']) && mcp_auteurs_voir_courriels();

	$plan = [
		'operation' => 'lecture_sensible',
		'objet' => 'auteur',
		'id_objet' => 0,
		'titre' => 'Lire la liste de ' . min($limite, max(0, $total - $offset)) . ' compte(s) du site'
			. ($avec_courriel ? ', adresses courriel comprises' : ''),
		'champs' => [
			'perimetre' => [
				'libelle' => 'Périmètre',
				'avant' => $total . ' compte(s) correspondant au filtre',
				'apres' => 'transmission de ' . min($limite, max(0, $total - $offset))
					. ' fiche(s) à l’assistant',
			],
			'courriels' => [
				'libelle' => 'Adresses courriel',
				'avant' => 'dans la base',
				'apres' => $avec_courriel ? 'transmises' : 'non transmises',
			],
		],
		'effets' => [
			'Des données nominatives sortiront du site et entreront dans la conversation.',
		],
		'avertissements' => [],
		'irreversible' => false,
		'autorisation' => ['faire' => 'voir', 'type' => 'auteur', 'id' => 0],
	];
	if (!empty($args['avec_courriel']) && !$avec_courriel) {
		$plan['avertissements'][] = 'Vous avez demandé les adresses courriel, mais vos droits '
			. 'SPIP ne le permettent pas : elles ne seront pas transmises.';
	}
	if ($avec_courriel) {
		$plan['avertissements'][] = 'Les adresses courriel sont des données personnelles : '
			. 'leur transmission à un service d’IA peut relever du RGPD.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_auteurs_executer(array $plan, array $args, array $contexte): array {
	return mcp_outil_lister_auteurs_lire($args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_auteurs_lire(array $args, array $contexte): array {
	include_spip('inc/autoriser');
	if (!autoriser('voir', 'auteur')) {
		return [null, 'Vos droits SPIP ne vous permettent pas de consulter la liste des comptes.'];
	}
	[$condition, $limite, $offset, $champs_cherches] = mcp_auteurs_condition($args);
	$avec_courriel = !empty($args['avec_courriel']) && mcp_auteurs_voir_courriels();

	$total = (int) sql_countsel('spip_auteurs', $condition);
	$colonnes = 'id_auteur, nom, login, statut, lang, nom_site, url_site'
		. ($avec_courriel ? ', email' : '');
	$lignes = sql_allfetsel($colonnes, 'spip_auteurs', $condition, '', 'nom', $offset . ',' . $limite);

	$resultats = [];
	foreach ((array) $lignes as $ligne) {
		$id = (int) $ligne['id_auteur'];
		$fiche = [
			'id_auteur' => $id,
			'nom' => (string) $ligne['nom'],
			'statut' => (string) $ligne['statut'],
			'langue' => (string) $ligne['lang'],
			'articles' => (int) sql_countsel(
				'spip_auteurs_liens',
				"objet='article' AND id_auteur=" . $id
			),
		];
		if ($avec_courriel) {
			$fiche['email'] = (string) ($ligne['email'] ?? '');
		}
		$resultats[] = $fiche;
	}

	$retour = [
		'total' => $total,
		'offset' => $offset,
		'limite' => $limite,
		'courriels_inclus' => $avec_courriel,
		'resultats' => $resultats,
	];
	if ($champs_cherches) {
		$retour['champs_cherches'] = $champs_cherches;
	}

	return [$retour, ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_auteur(array $args, array $contexte): array {
	$id = (int) ($args['id_auteur'] ?? 0);
	include_spip('inc/autoriser');
	if (!autoriser('voir', 'auteur', $id)) {
		return [null, 'Vos droits SPIP ne vous permettent pas de consulter ce compte.'];
	}
	$ligne = sql_fetsel(
		'id_auteur, nom, login, statut, bio, lang, nom_site, url_site, en_ligne, webmestre'
		. (mcp_auteurs_voir_courriels() || $id === (int) $contexte['id_auteur'] ? ', email' : ''),
		'spip_auteurs',
		'id_auteur=' . $id
	);
	if (!$ligne) {
		return [null, 'Auteur ' . $id . ' introuvable.'];
	}

	$contenus = [];
	if (mcp_table_existe('spip_auteurs_liens')) {
		$liens = sql_allfetsel(
			'objet, COUNT(*) AS nombre',
			'spip_auteurs_liens',
			'id_auteur=' . $id,
			'objet'
		);
		foreach ((array) $liens as $lien) {
			$contenus[(string) $lien['objet']] = (int) $lien['nombre'];
		}
	}

	return [[
		'id_auteur' => $id,
		'champs' => $ligne,
		'contenus_dont_il_est_auteur' => $contenus,
		'url' => mcp_apercu_url_objet('auteur', $id),
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_auteur_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_auteur'] ?? 0);
	$champs = mcp_champs_demandes('auteur', $args, ['nom', 'bio', 'nom_site', 'url_site']);
	if (!$champs) {
		return [null, 'Indiquez au moins un champ à modifier.'];
	}

	[$plan, $erreur] = mcp_apercu_plan_modification('auteur', $id, $champs);
	if (!$plan) {
		return [null, $erreur];
	}
	$plan['donnees'] = $champs;
	$plan['autorisation'] = ['faire' => 'modifier', 'type' => 'auteur', 'id' => $id];

	if ($id === (int) $contexte['id_auteur']) {
		$plan['effets'][] = 'Vous modifiez votre propre fiche.';
	} else {
		$plan['avertissements'][] = 'Vous modifiez la fiche d’une autre personne.';
	}
	if (isset($champs['nom'])) {
		$articles = (int) sql_countsel('spip_auteurs_liens', "objet='article' AND id_auteur=" . $id);
		if ($articles) {
			$plan['effets'][] = 'La signature changera sur ' . $articles . ' article(s) publiés.';
		}
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_auteur_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_modification($plan, $args, $contexte);
}
