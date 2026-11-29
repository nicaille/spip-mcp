<?php

/**
 * Serveur MCP — outils génériques sur les objets éditoriaux détectés.
 *
 * Ces outils acceptent n'importe quel type d'objet déclaré sur le site :
 * ceux du cœur de SPIP comme ceux qu'apportent les plugins installés ici,
 * sans qu'aucun code n'ait à les connaître. C'est ce qui permet de piloter un
 * site qui gère des événements, des produits, des fiches de patrimoine ou
 * n'importe quel type sur mesure.
 *
 * Le nombre d'outils reste constant quel que soit le nombre de types : ce sont
 * les schémas renvoyés par `decrire_objet` qui portent la variabilité.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Déclaration des outils génériques.
 *
 * @return array
 */
function mcp_outils_objets(): array {
	$parametre_type = [
		'type' => [
			'type' => 'string',
			'description' => 'Type d’objet, tel que renvoyé par `lister_types_objets` '
				. '(« evenement », « produit », « mot »…). Les articles et les rubriques ont '
				. 'leurs propres outils, plus riches.',
		],
	];

	return [

		'lister_objets' => [
			'titre' => 'Lister des objets de n’importe quel type',
			'description' => 'Liste les objets d’un type détecté sur ce site. Fonctionne pour '
				. 'tous les types, y compris ceux qu’apportent les plugins propres à ce site.',
			'portee' => 'lecture',
			'schema' => array_merge($parametre_type, mcp_crud_schema_listing([
				'parent' => [
					'type' => 'integer',
					'minimum' => 0,
					'description' => 'Restreindre aux objets rattachés à ce parent '
						. '(le champ de parenté dépend du type, voir `decrire_objet`).',
				],
			])),
			'requis' => ['type'],
			'lire' => 'mcp_outil_lister_objets',
			'idempotent' => true,
		],

		'lire_objet' => [
			'titre' => 'Lire un objet de n’importe quel type',
			'description' => 'Détaille un objet : tous ses champs, et selon ses capacités ses '
				. 'auteurs, mots-clés, documents joints et traductions.',
			'portee' => 'lecture',
			'schema' => array_merge($parametre_type, [
				'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de l’objet.'],
			]),
			'requis' => ['type', 'id'],
			'lire' => 'mcp_outil_lire_objet',
			'idempotent' => true,
		],

		'creer_objet' => [
			'titre' => 'Créer un objet de n’importe quel type',
			'description' => 'Crée un objet du type demandé. Appelez `decrire_objet` au préalable '
				. 'pour connaître les champs modifiables et les obligations de ce type sur ce site.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => array_merge($parametre_type, [
				'champs' => [
					'type' => 'object',
					'description' => 'Valeurs à poser, par nom de champ. Les champs non '
						. 'modifiables sont écartés et signalés dans l’aperçu.',
				],
				'parent' => [
					'type' => 'integer',
					'minimum' => 0,
					'description' => 'Identifiant du parent, si ce type en a un.',
				],
			]),
			'requis' => ['type', 'champs'],
			'preparer' => 'mcp_outil_creer_objet_preparer',
			'executer' => 'mcp_outil_creer_objet_executer',
		],

		'modifier_objet' => [
			'titre' => 'Modifier un objet de n’importe quel type',
			'description' => 'Modifie un objet du type demandé. Seuls les champs fournis '
				. 'et modifiables sont touchés.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => array_merge($parametre_type, [
				'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'champs' => ['type' => 'object', 'description' => 'Valeurs à poser, par nom de champ.'],
			]),
			'requis' => ['type', 'id', 'champs'],
			'preparer' => 'mcp_outil_modifier_objet_preparer',
			'executer' => 'mcp_outil_modifier_objet_executer',
		],

		'changer_statut_objet' => [
			'titre' => 'Changer le statut d’un objet',
			'description' => 'Fait avancer un objet dans son workflow. Les statuts possibles '
				. 'dépendent du type : consultez `decrire_objet`.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => array_merge($parametre_type, [
				'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'statut' => ['type' => 'string', 'description' => 'Statut cible, selon le type.'],
			]),
			'requis' => ['type', 'id', 'statut'],
			'preparer' => 'mcp_outil_statut_objet_preparer',
			'executer' => 'mcp_outil_statut_objet_executer',
		],

		'lier_objets' => [
			'titre' => 'Lier ou délier deux objets',
			'description' => 'Crée ou supprime une liaison entre deux objets, par exemple un '
				. 'mot-clé et un événement, ou un auteur et une fiche. Utilise le mécanisme '
				. 'de liens de SPIP, et ne fonctionne donc qu’entre types réellement liables.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => [
				'type_source' => ['type' => 'string', 'description' => 'Type de l’objet source (par exemple « mot »).'],
				'id_source' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de la source.'],
				'type_cible' => ['type' => 'string', 'description' => 'Type de l’objet cible (par exemple « article »).'],
				'id_cible' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de la cible.'],
				'delier' => ['type' => 'boolean', 'description' => 'Vrai pour supprimer la liaison.'],
			],
			'requis' => ['type_source', 'id_source', 'type_cible', 'id_cible'],
			'preparer' => 'mcp_outil_lier_objets_preparer',
			'executer' => 'mcp_outil_lier_objets_executer',
		],

		'supprimer_objet' => [
			'titre' => 'Mettre un objet à la corbeille',
			'description' => 'Met un objet à la corbeille s’il a un statut qui le permet. '
				. 'La suppression définitive en base n’est proposée que si l’administrateur du '
				. 'site l’a explicitement autorisée dans la configuration du connecteur.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'destructif' => true,
			'schema' => array_merge($parametre_type, [
				'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'definitif' => [
					'type' => 'boolean',
					'description' => 'Suppression définitive au lieu de la corbeille. '
						. 'Refusée si la configuration du connecteur ne l’autorise pas.',
				],
			]),
			'requis' => ['type', 'id'],
			'preparer' => 'mcp_outil_supprimer_objet_preparer',
			'executer' => 'mcp_outil_supprimer_objet_executer',
		],
	];
}

/**
 * Résoudre le type demandé, avec un message utile en cas d'échec.
 *
 * @param array $args
 * @return array{0:string,1:string}
 */
function mcp_objets_resoudre_type(array $args): array {
	$demande = (string) ($args['type'] ?? '');
	$type = mcp_objet_type_normaliser($demande);
	if (!$type) {
		$connus = array_keys(mcp_objets_detecter());

		return ['', 'Type inconnu : « ' . $demande . ' ». Types disponibles : '
			. implode(', ', $connus) . '.'];
	}

	return [$type, ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_objets(array $args, array $contexte): array {
	[$type, $erreur] = mcp_objets_resoudre_type($args);
	if (!$type) {
		return [null, $erreur];
	}

	return mcp_crud_lister($type, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_objet(array $args, array $contexte): array {
	[$type, $erreur] = mcp_objets_resoudre_type($args);
	if (!$type) {
		return [null, $erreur];
	}

	return mcp_crud_lire($type, (int) ($args['id'] ?? 0), $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_creer_objet_preparer(array $args, array $contexte): array {
	[$type, $erreur] = mcp_objets_resoudre_type($args);
	if (!$type) {
		return [null, $erreur];
	}
	$champs = (array) ($args['champs'] ?? []);
	if (!$champs) {
		return [null, 'Fournissez au moins un champ dans « champs ».'];
	}

	return mcp_crud_preparer_creation($type, $champs, (int) ($args['parent'] ?? 0), $contexte);
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_creer_objet_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_creation($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_objet_preparer(array $args, array $contexte): array {
	[$type, $erreur] = mcp_objets_resoudre_type($args);
	if (!$type) {
		return [null, $erreur];
	}
	$champs = (array) ($args['champs'] ?? []);
	if (!$champs) {
		return [null, 'Fournissez au moins un champ dans « champs ».'];
	}

	return mcp_crud_preparer_modification($type, (int) ($args['id'] ?? 0), $champs, $contexte);
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_objet_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_modification($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_statut_objet_preparer(array $args, array $contexte): array {
	[$type, $erreur] = mcp_objets_resoudre_type($args);
	if (!$type) {
		return [null, $erreur];
	}

	return mcp_crud_preparer_statut(
		$type,
		(int) ($args['id'] ?? 0),
		(string) ($args['statut'] ?? ''),
		$contexte
	);
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_statut_objet_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_statut($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lier_objets_preparer(array $args, array $contexte): array {
	$type_source = mcp_objet_type_normaliser((string) ($args['type_source'] ?? ''));
	$type_cible = mcp_objet_type_normaliser((string) ($args['type_cible'] ?? ''));
	if (!$type_source || !$type_cible) {
		return [null, 'Type source ou cible inconnu. Appelez `lister_types_objets`.'];
	}
	$id_source = (int) ($args['id_source'] ?? 0);
	$id_cible = (int) ($args['id_cible'] ?? 0);
	$delier = !empty($args['delier']);

	$titre_source = mcp_crud_titre_de($type_source, $id_source);
	$titre_cible = mcp_crud_titre_de($type_cible, $id_cible);
	if ($titre_source === null) {
		return [null, 'L’objet source ' . $type_source . ' ' . $id_source . ' n’existe pas.'];
	}
	if ($titre_cible === null) {
		return [null, 'L’objet cible ' . $type_cible . ' ' . $id_cible . ' n’existe pas.'];
	}

	// Dans le mécanisme de liens de SPIP, c'est la source qui porte la table de
	// liaison. `objet_associable()` renvoie sa clé primaire et son nom.
	include_spip('action/editer_liens');
	$liaison = objet_associable($type_source);
	if (!$liaison) {
		return [null, 'Les objets de type « ' . $type_source . ' » ne se lient pas à d’autres '
			. 'objets sur ce site : ils n’ont pas de table de liaison. '
			. 'Essayez en inversant la source et la cible.'];
	}
	[$cle_source, $table_liens] = $liaison;
	$existe = (int) sql_countsel(
		$table_liens,
		$cle_source . '=' . $id_source
		. ' AND objet=' . sql_quote($type_cible)
		. ' AND id_objet=' . $id_cible
	);
	if ($delier && !$existe) {
		return [null, 'Ces deux objets ne sont pas liés.'];
	}
	if (!$delier && $existe) {
		return [null, 'Ces deux objets sont déjà liés.'];
	}

	$plan = [
		'operation' => 'liaison',
		'objet' => $type_cible,
		'id_objet' => $id_cible,
		'titre' => ($delier ? 'Délier ' : 'Lier ')
			. $type_source . ' ' . $id_source . ' « ' . mcp_apercu_court((string) $titre_source) . ' »'
			. ($delier ? ' de ' : ' à ')
			. $type_cible . ' ' . $id_cible . ' « ' . mcp_apercu_court((string) $titre_cible) . ' »',
		'url_objet' => mcp_apercu_url_objet($type_cible, $id_cible),
		'champs' => [
			'liaison' => [
				'libelle' => 'Liaison',
				'avant' => $existe ? 'liés' : 'non liés',
				'apres' => $delier ? 'non liés' : 'liés',
			],
		],
		'effets' => [
			'Les listes et les boucles qui exploitent cette liaison en tiendront compte '
			. 'immédiatement, y compris sur le site public.',
		],
		'avertissements' => [],
		'irreversible' => false,
		'liaison' => [
			'type_source' => $type_source,
			'id_source' => $id_source,
			'type_cible' => $type_cible,
			'id_cible' => $id_cible,
			'delier' => $delier,
		],
		'autorisation' => ['faire' => 'modifier', 'type' => $type_cible, 'id' => $id_cible],
	];

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lier_objets_executer(array $plan, array $args, array $contexte): array {
	$l = (array) $plan['liaison'];
	include_spip('action/editer_liens');

	$source = [(string) $l['type_source'] => (int) $l['id_source']];
	$cible = [(string) $l['type_cible'] => (int) $l['id_cible']];

	if (!empty($l['delier'])) {
		objet_dissocier($source, $cible);
		$message = 'Liaison supprimée.';
	} else {
		objet_associer($source, $cible);
		$message = 'Liaison créée.';
	}

	return [[
		'objet' => (string) $l['type_cible'],
		'id_objet' => (int) $l['id_cible'],
		'message' => $message,
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_supprimer_objet_preparer(array $args, array $contexte): array {
	[$type, $erreur] = mcp_objets_resoudre_type($args);
	if (!$type) {
		return [null, $erreur];
	}
	$id = (int) ($args['id'] ?? 0);
	$definitif = !empty($args['definitif']);
	$objet = mcp_objet_decrire($type);

	$titre = mcp_crud_titre_de($type, $id);
	if ($titre === null) {
		return [null, $objet['libelle'] . ' ' . $id . ' introuvable.'];
	}

	if ($definitif && lire_config('mcp/suppression_definitive', 'non') !== 'oui') {
		return [null, 'La suppression définitive est désactivée dans la configuration du '
			. 'connecteur. Utilisez la corbeille, ou demandez à un administrateur d’activer '
			. 'ce réglage dans « Configuration → Serveur MCP ».'];
	}
	if (!$definitif && !isset($objet['statuts']['poubelle'])) {
		return [null, $objet['libelle'] . ' n’a pas de statut « poubelle » : il n’y a pas de '
			. 'corbeille pour ce type. Seule la suppression définitive est possible, si elle '
			. 'est autorisée.'];
	}

	// Ce qui dépend de cet objet, pour que l'aperçu soit honnête.
	$dependances = [];
	foreach (mcp_objets_detecter() as $autre_type => $autre) {
		foreach ($autre['parents'] as $parent) {
			if ($parent['type'] === $type) {
				$compte = (int) sql_countsel($autre['table_sql'], $parent['champ'] . '=' . $id);
				if ($compte) {
					$dependances[] = $compte . ' ' . mb_strtolower($autre['libelle_pluriel']);
				}
			}
		}
	}

	$plan = [
		'operation' => 'suppression',
		'objet' => $type,
		'id_objet' => $id,
		'titre' => ($definitif ? 'Supprimer définitivement ' : 'Mettre à la corbeille ')
			. mb_strtolower($objet['libelle']) . ' ' . $id . ' « ' . mcp_apercu_court((string) $titre) . ' »',
		'url_objet' => mcp_apercu_url_objet($type, $id),
		'champs' => [
			'existence' => [
				'libelle' => 'Objet',
				'avant' => $titre . ' (présent)',
				'apres' => $definitif ? 'supprimé de la base' : 'à la corbeille',
			],
		],
		'effets' => [],
		'avertissements' => [],
		'irreversible' => $definitif,
		'definitif' => $definitif,
		'autorisation' => [
			'faire' => $definitif ? 'supprimer' : 'instituer',
			'type' => $type,
			'id' => $id,
			'options' => $definitif ? [] : ['statut' => 'poubelle'],
		],
	];

	if ($definitif) {
		$plan['effets'][] = 'La ligne est effacée de la base : aucune restauration n’est possible '
			. 'depuis SPIP, seulement depuis une sauvegarde.';
		$plan['avertissements'][] = 'Suppression définitive et irréversible.';
	} else {
		$plan['effets'][] = 'L’objet quitte le site public et reste restaurable depuis la '
			. 'corbeille de l’espace privé.';
	}
	if ($dependances) {
		$plan['avertissements'][] = 'Cet objet a des contenus rattachés : '
			. implode(', ', $dependances) . '. Ils ne sont pas supprimés mais se retrouveront '
			. 'orphelins.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_supprimer_objet_executer(array $plan, array $args, array $contexte): array {
	$type = (string) $plan['objet'];
	$id = (int) $plan['id_objet'];
	$objet = mcp_objet_decrire($type);

	if (empty($plan['definitif'])) {
		include_spip('action/editer_objet');
		$erreur = objet_instituer($type, $id, ['statut' => 'poubelle']);
		if ($erreur) {
			return [null, (string) $erreur];
		}

		$genre = (string) ($objet['genre'] ?? '');

		return [[
			'objet' => $type,
			'id_objet' => $id,
			'message' => $genre !== ''
				? $objet['libelle'] . ' ' . $id . ' ' . mcp_accorder($genre, 'mis', '')
					. ' à la corbeille.'
				: $objet['libelle'] . ' ' . $id . ' : envoi à la corbeille.',
		], ''];
	}

	// Suppression définitive : on passe par l'action dédiée du cœur quand elle
	// existe (elle nettoie les liens et les fichiers), sinon par SQL.
	$supprimer = charger_fonction('supprimer_' . $type, 'action', true);
	if ($supprimer) {
		$supprimer($id);
	} else {
		include_spip('action/editer_liens');
		sql_delete($objet['table_sql'], $objet['cle_primaire'] . '=' . $id);
		foreach (['spip_mots_liens', 'spip_auteurs_liens', 'spip_documents_liens'] as $liens) {
			if (mcp_table_existe($liens)) {
				sql_delete($liens, 'objet=' . sql_quote($type) . ' AND id_objet=' . $id);
			}
		}
	}

	if (sql_countsel($objet['table_sql'], $objet['cle_primaire'] . '=' . $id)) {
		return [null, 'SPIP a refusé la suppression définitive de cet objet.'];
	}

	$genre = (string) ($objet['genre'] ?? '');

	return [[
		'objet' => $type,
		'id_objet' => $id,
		'message' => $genre !== ''
			? $objet['libelle'] . ' ' . $id . ' ' . mcp_accorder($genre, 'supprimé', '')
				. ' définitivement.'
			: $objet['libelle'] . ' ' . $id . ' : suppression définitive effectuée.',
	], ''];
}
