<?php

/**
 * Serveur MCP — outils sur les mots-clés.
 *
 * Les mots-clés sont le principal moyen de structurer transversalement un site
 * SPIP. Ces outils couvrent les groupes, les mots et leurs liaisons à
 * n'importe quel objet détecté sur le site.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Le plugin Mots-clés est-il actif ?
 *
 * @return bool
 */
function mcp_mots_disponible(): bool {
	return mcp_table_existe('spip_mots') && mcp_table_existe('spip_groupes_mots');
}

/**
 * Déclaration des outils sur les mots-clés.
 *
 * @return array
 */
function mcp_outils_mots(): array {
	$indisponible = 'le plugin Mots-clés n’est pas actif sur ce site.';
	// Les champs que ce site a ajoutés aux mots-clés rejoignent le schéma.
	$ajoutes = mcp_mots_disponible()
		? mcp_schema_champs_ajoutes('mot', ['titre', 'descriptif', 'texte', 'id_groupe'])
		: [];

	return [

		'lister_groupes_mots' => [
			'titre' => 'Lister les groupes de mots-clés',
			'description' => 'Liste les groupes de mots-clés du site, avec pour chacun le nombre '
				. 'de mots, les types d’objets auxquels il s’applique et ses contraintes '
				. '(obligatoire, choix unique).',
			'portee' => 'lecture',
			'disponible' => 'mcp_mots_disponible',
			'indisponible_motif' => $indisponible,
			'schema' => [],
			'requis' => [],
			'lire' => 'mcp_outil_lister_groupes_mots',
			'idempotent' => true,
		],

		'lister_mots' => [
			'titre' => 'Lister les mots-clés',
			'description' => 'Liste les mots-clés, éventuellement d’un seul groupe, ou ceux '
				. 'attachés à un objet précis.',
			'portee' => 'lecture',
			'disponible' => 'mcp_mots_disponible',
			'indisponible_motif' => $indisponible,
			'schema' => [
				'id_groupe' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Restreindre à un groupe.'],
				'objet' => ['type' => 'string', 'description' => 'Restreindre aux mots attachés à ce type d’objet.'],
				'id_objet' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de cet objet.'],
				'recherche' => ['type' => 'string', 'description' => 'Fragment cherché dans le titre et le descriptif.'],
				'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => _MCP_LIMITE_MAX, 'description' => 'Nombre de résultats.'],
				'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Décalage.'],
			],
			'requis' => [],
			'lire' => 'mcp_outil_lister_mots',
			'idempotent' => true,
		],

		'creer_mot' => [
			'titre' => 'Créer un mot-clé',
			'description' => 'Crée un mot-clé dans un groupe existant.',
			'portee' => 'ecriture',
			'disponible' => 'mcp_mots_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => [
				'titre' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Libellé du mot-clé.'],
				'id_groupe' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Groupe d’accueil.'],
				'descriptif' => ['type' => 'string', 'description' => 'Descriptif.'],
				'texte' => ['type' => 'string', 'description' => 'Texte, raccourcis SPIP acceptés.'],
			] + $ajoutes,
			'requis' => ['titre', 'id_groupe'],
			'preparer' => 'mcp_outil_creer_mot_preparer',
			'executer' => 'mcp_outil_creer_mot_executer',
		],

		'modifier_mot' => [
			'titre' => 'Modifier un mot-clé',
			'description' => 'Modifie le libellé, le descriptif ou le texte d’un mot-clé.',
			'portee' => 'ecriture',
			'disponible' => 'mcp_mots_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => [
				'id_mot' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'titre' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Nouveau libellé.'],
				'descriptif' => ['type' => 'string', 'description' => 'Nouveau descriptif.'],
				'texte' => ['type' => 'string', 'description' => 'Nouveau texte.'],
			] + $ajoutes,
			'requis' => ['id_mot'],
			'preparer' => 'mcp_outil_modifier_mot_preparer',
			'executer' => 'mcp_outil_modifier_mot_executer',
		],

		'attacher_mot' => [
			'titre' => 'Attacher ou détacher un mot-clé',
			'description' => 'Attache un mot-clé à un objet, ou le détache. Fonctionne pour tous '
				. 'les types d’objets détectés sur le site.',
			'portee' => 'ecriture',
			'disponible' => 'mcp_mots_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => [
				'id_mot' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant du mot-clé.'],
				'objet' => ['type' => 'string', 'description' => 'Type de l’objet (« article », « rubrique »…).'],
				'id_objet' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de l’objet.'],
				'detacher' => ['type' => 'boolean', 'description' => 'Vrai pour détacher.'],
			],
			'requis' => ['id_mot', 'objet', 'id_objet'],
			'preparer' => 'mcp_outil_attacher_mot_preparer',
			'executer' => 'mcp_outil_attacher_mot_executer',
		],
	];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_groupes_mots(array $args, array $contexte): array {
	$lignes = sql_allfetsel('*', 'spip_groupes_mots', '', '', 'titre');
	$groupes = [];
	foreach ((array) $lignes as $ligne) {
		$id = (int) $ligne['id_groupe'];
		$objets = (string) ($ligne['tables_liees'] ?? '');
		$groupes[] = [
			'id_groupe' => $id,
			'titre' => mcp_crud_titre_lisible((string) $ligne['titre']),
			'descriptif' => (string) ($ligne['descriptif'] ?? ''),
			'nombre_de_mots' => (int) sql_countsel('spip_mots', 'id_groupe=' . $id),
			's_applique_a' => array_values(array_filter(array_map('trim', explode(',', $objets)))),
			'obligatoire' => (string) ($ligne['obligatoire'] ?? '') === 'oui',
			'choix_unique' => (string) ($ligne['unseul'] ?? '') === 'oui',
			'reserve_aux_administrateurs' => (string) ($ligne['minirezo'] ?? '') === 'oui',
		];
	}

	return [['total' => count($groupes), 'groupes' => $groupes], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_mots(array $args, array $contexte): array {
	$where = [];
	$depuis = 'spip_mots AS m';

	if (!empty($args['id_groupe'])) {
		$where[] = 'm.id_groupe=' . (int) $args['id_groupe'];
	}
	if (!empty($args['objet']) && !empty($args['id_objet'])) {
		$type = mcp_objet_type_normaliser((string) $args['objet']);
		if (!$type) {
			return [null, 'Type d’objet inconnu : ' . (string) $args['objet'] . '.'];
		}
		$depuis = 'spip_mots AS m JOIN spip_mots_liens AS l ON l.id_mot=m.id_mot';
		$where[] = 'l.objet=' . sql_quote($type);
		$where[] = 'l.id_objet=' . (int) $args['id_objet'];
	}
	$champs_cherches = [];
	if (!empty($args['recherche'])) {
		$motif = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $args['recherche']) . '%';
		$champs_cherches = ['titre', 'descriptif'];
		$ou = ['m.titre LIKE ' . sql_quote($motif), 'm.descriptif LIKE ' . sql_quote($motif)];
		// Et les colonnes que ce site a ajoutées aux mots-clés.
		$ou = array_merge($ou, mcp_crud_clauses_champs_ajoutes('mot', $motif, 'm.', $champs_cherches));
		$where[] = '(' . implode(' OR ', $ou) . ')';
	}

	$limite = min(max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)), (int) _MCP_LIMITE_MAX);
	$offset = max(0, (int) ($args['offset'] ?? 0));
	$condition = $where ? implode(' AND ', $where) : '';

	$total = (int) sql_countsel($depuis, $condition);
	$lignes = sql_allfetsel(
		'm.id_mot, m.titre, m.descriptif, m.id_groupe, m.type',
		$depuis,
		$condition,
		'm.id_mot',
		'm.titre',
		$offset . ',' . $limite
	);

	$resultats = [];
	foreach ((array) $lignes as $ligne) {
		$resultats[] = [
			'id_mot' => (int) $ligne['id_mot'],
			'titre' => mcp_crud_titre_lisible((string) $ligne['titre']),
			'groupe' => (string) $ligne['type'],
			'id_groupe' => (int) $ligne['id_groupe'],
			'descriptif' => (string) $ligne['descriptif'],
			'utilisations' => (int) sql_countsel('spip_mots_liens', 'id_mot=' . (int) $ligne['id_mot']),
		];
	}

	$retour = [
		'total' => $total,
		'offset' => $offset,
		'limite' => $limite,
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
function mcp_outil_creer_mot_preparer(array $args, array $contexte): array {
	$id_groupe = (int) ($args['id_groupe'] ?? 0);
	$groupe = sql_fetsel('titre, tables_liees, unseul', 'spip_groupes_mots', 'id_groupe=' . $id_groupe);
	if (!$groupe) {
		return [null, 'Le groupe de mots ' . $id_groupe . ' n’existe pas. '
			. 'Appelez `lister_groupes_mots`.'];
	}
	$titre = trim((string) ($args['titre'] ?? ''));
	$doublon = (int) sql_countsel(
		'spip_mots',
		'id_groupe=' . $id_groupe . ' AND titre=' . sql_quote($titre)
	);

	$champs = mcp_champs_demandes('mot', $args, ['titre', 'descriptif', 'texte']);
	$champs['id_groupe'] = $id_groupe;
	$champs['type'] = (string) $groupe['titre'];

	$plan = [
		'operation' => 'creation',
		'objet' => 'mot',
		'id_objet' => 0,
		'titre' => 'Créer le mot-clé « ' . mcp_apercu_court($titre) . ' » dans le groupe « '
			. mcp_apercu_court((string) $groupe['titre']) . ' »',
		'champs' => [],
		'effets' => [
			'Le mot-clé devient disponible pour les objets de type : '
			. (string) ($groupe['tables_liees'] ?: 'non précisé') . '.',
		],
		'avertissements' => $doublon
			? ['Un mot-clé portant exactement ce libellé existe déjà dans ce groupe.']
			: [],
		'irreversible' => false,
		'donnees' => $champs,
		// Le cœur attend le groupe comme « parent » du mot : c'est lui qui
		// fixe `id_groupe` et le `type` du mot à l'insertion.
		'id_parent' => $id_groupe,
		'autorisation' => ['faire' => 'creer', 'type' => 'mot', 'id' => 0],
	];
	foreach ($champs as $nom => $valeur) {
		$plan['champs'][$nom] = [
			'libelle' => mcp_apercu_libelle_champ('mot', (string) $nom),
			'avant' => '',
			'apres' => (string) $valeur,
		];
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_creer_mot_executer(array $plan, array $args, array $contexte): array {
	[$resultat, $erreur] = mcp_crud_executer_creation($plan, $args, $contexte);
	if (!$resultat) {
		return [null, (string) $erreur];
	}
	$resultat['id_mot'] = (int) $resultat['id_objet'];
	$resultat['message'] = 'Mot-clé ' . (int) $resultat['id_objet'] . ' créé dans le groupe '
		. (int) $plan['id_parent'] . '.';

	return [$resultat, ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_mot_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_mot'] ?? 0);
	$champs = mcp_champs_demandes('mot', $args, ['titre', 'descriptif', 'texte']);
	if (!$champs) {
		return [null, 'Indiquez au moins un champ à modifier.'];
	}
	[$plan, $erreur] = mcp_apercu_plan_modification('mot', $id, $champs);
	if (!$plan) {
		return [null, $erreur];
	}
	$plan['donnees'] = $champs;
	$plan['autorisation'] = ['faire' => 'modifier', 'type' => 'mot', 'id' => $id];
	$utilisations = (int) sql_countsel('spip_mots_liens', 'id_mot=' . $id);
	if (isset($champs['titre']) && $utilisations) {
		$plan['effets'][] = 'Ce mot-clé est utilisé par ' . $utilisations
			. ' objet(s) : le nouveau libellé s’affichera partout, et l’adresse publique '
			. 'du mot change si le site utilise des URL fondées sur le titre.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_mot_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_modification($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_attacher_mot_preparer(array $args, array $contexte): array {
	$id_mot = (int) ($args['id_mot'] ?? 0);
	$detacher = !empty($args['detacher']);
	$type = mcp_objet_type_normaliser((string) ($args['objet'] ?? ''));
	if (!$type) {
		return [null, 'Type d’objet inconnu : ' . (string) ($args['objet'] ?? '') . '.'];
	}
	$id_objet = (int) ($args['id_objet'] ?? 0);

	$mot = sql_fetsel('titre, type, id_groupe', 'spip_mots', 'id_mot=' . $id_mot);
	if (!$mot) {
		return [null, 'Mot-clé ' . $id_mot . ' introuvable.'];
	}
	$titre_objet = mcp_crud_titre_de($type, $id_objet);
	if ($titre_objet === null) {
		return [null, 'L’objet ' . $type . ' ' . $id_objet . ' n’existe pas.'];
	}

	// Le groupe autorise-t-il ce type d'objet ?
	$tables_liees = (string) sql_getfetsel('tables_liees', 'spip_groupes_mots', 'id_groupe=' . (int) $mot['id_groupe']);
	$autorises = array_values(array_filter(array_map('trim', explode(',', $tables_liees))));
	// Le plugin Mots stocke le nom au format table_objet() : « rubriques ».
	$noms_possibles = [table_objet($type), table_objet_sql($type), $type];
	$avertissements = [];
	if ($autorises && !array_intersect($noms_possibles, $autorises)) {
		$avertissements[] = 'Le groupe « ' . (string) $mot['type'] . ' » n’est pas déclaré pour '
			. 'les objets de type ' . $type . ' : la liaison sera créée mais n’apparaîtra '
			. 'peut-être pas dans l’interface de saisie.';
	}

	$existe = (int) sql_countsel(
		'spip_mots_liens',
		'id_mot=' . $id_mot . ' AND objet=' . sql_quote($type) . ' AND id_objet=' . $id_objet
	);
	if ($detacher && !$existe) {
		return [null, 'Ce mot-clé n’est pas attaché à cet objet.'];
	}
	if (!$detacher && $existe) {
		return [null, 'Ce mot-clé est déjà attaché à cet objet.'];
	}

	$actuels = sql_allfetsel(
		'm.titre',
		'spip_mots_liens AS l JOIN spip_mots AS m ON m.id_mot=l.id_mot',
		'l.objet=' . sql_quote($type) . ' AND l.id_objet=' . $id_objet
	);
	$noms = array_map('mcp_crud_titre_lisible', array_column((array) $actuels, 'titre'));
	$apres = $detacher
		? array_values(array_diff($noms, [mcp_crud_titre_lisible((string) $mot['titre'])]))
		: array_merge($noms, [mcp_crud_titre_lisible((string) $mot['titre'])]);

	return [[
		'operation' => 'liaison',
		'objet' => $type,
		'id_objet' => $id_objet,
		'titre' => ($detacher ? 'Détacher' : 'Attacher') . ' le mot-clé « '
			. mcp_apercu_court((string) $mot['titre']) . ' » '
			. ($detacher ? 'de ' : 'à ') . $type . ' ' . $id_objet
			. ' « ' . mcp_apercu_court((string) $titre_objet) . ' »',
		'url_objet' => mcp_apercu_url_objet($type, $id_objet),
		'champs' => [
			'mots' => [
				'libelle' => 'Mots-clés de cet objet',
				'avant' => $noms ? implode(', ', $noms) : '',
				'apres' => $apres ? implode(', ', $apres) : '',
			],
		],
		'effets' => [
			'Les listes et les pages de mot-clé du site public sont mises à jour.',
		],
		'avertissements' => $avertissements,
		'irreversible' => false,
		'liaison' => ['id_mot' => $id_mot, 'objet' => $type, 'id_objet' => $id_objet, 'detacher' => $detacher],
		// Le plugin Mots décide type par type qui peut associer des mots-clés.
		'autorisation' => ['faire' => 'associermots', 'type' => $type, 'id' => $id_objet],
	], ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_attacher_mot_executer(array $plan, array $args, array $contexte): array {
	$l = (array) $plan['liaison'];
	include_spip('action/editer_liens');

	if (!empty($l['detacher'])) {
		objet_dissocier(['mot' => (int) $l['id_mot']], [(string) $l['objet'] => (int) $l['id_objet']]);
		$message = 'Mot-clé ' . (int) $l['id_mot'] . ' détaché.';
	} else {
		objet_associer(['mot' => (int) $l['id_mot']], [(string) $l['objet'] => (int) $l['id_objet']]);
		$message = 'Mot-clé ' . (int) $l['id_mot'] . ' attaché.';
	}

	return [[
		'objet' => (string) $l['objet'],
		'id_objet' => (int) $l['id_objet'],
		'id_mot' => (int) $l['id_mot'],
		'message' => $message,
	], ''];
}
