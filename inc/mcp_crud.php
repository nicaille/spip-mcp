<?php

/**
 * Serveur MCP — opérations génériques sur les objets éditoriaux.
 *
 * Tout ce qui est commun à « lister », « lire », « créer », « modifier » et
 * « changer de statut », quel que soit le type d'objet. Les familles d'outils
 * spécialisées (articles, rubriques…) s'appuient dessus et n'ajoutent que ce
 * qui leur est propre.
 *
 * Les écritures passent toujours par les API d'édition de SPIP
 * (`objet_inserer`, `objet_modifier`, `objet_instituer`), jamais par du SQL
 * direct : c'est ce qui garantit que les pipelines des plugins, le
 * versionnage, l'indexation de recherche et les notifications se déclenchent
 * exactement comme lors d'une saisie dans l'espace privé.
 *
 * @package SPIP\MCP\Crud
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_objets');
include_spip('inc/mcp_apercu');

/**
 * Lister des objets d'un type donné.
 *
 * @param string $type
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_crud_lister(string $type, array $args, array $contexte): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [null, 'Type d’objet inconnu : ' . $type . '. Appelez `lister_types_objets`.'];
	}
	$table = $objet['table_sql'];
	if (!mcp_table_existe($table)) {
		return [null, 'La table ' . $table . ' n’existe pas sur ce site.'];
	}

	$where = [];

	// Filtre de parenté.
	$parent = (int) ($args['parent'] ?? 0);
	if (isset($args['parent']) && $objet['parents']) {
		$champ_parent = $objet['parents'][0]['champ'];
		$where[] = $champ_parent . '=' . $parent;
	}

	// Filtre de statut.
	if (!empty($args['statut']) && $objet['champ_statut']) {
		$statuts = array_filter(array_map('trim', explode(',', (string) $args['statut'])));
		$valides = array_keys($objet['statuts']);
		$statuts = $valides ? array_intersect($statuts, $valides) : $statuts;
		if (!$statuts) {
			return [null, 'Statut inconnu pour ' . $type . '. Valeurs possibles : '
				. implode(', ', $valides) . '.'];
		}
		$where[] = sql_in($objet['champ_statut'], $statuts);
	}

	// Filtre de langue.
	if (!empty($args['lang']) && $objet['multilingue']) {
		$where[] = 'lang=' . sql_quote((string) $args['lang']);
	}

	// Recherche plein texte. On couvre les champs que le plugin déclare
	// indexables, et aussi les colonnes ajoutées au site hors déclaration :
	// un champ créé avec Champs Extras n'est jamais dans `rechercher_champs`,
	// alors que c'est souvent celui qu'on veut interroger.
	$champs_cherches = [];
	if (!empty($args['recherche'])) {
		// On échappe les jokers SQL afin qu'un « % » saisi par l'assistant soit
		// cherché littéralement.
		$motif = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $args['recherche']) . '%';
		$champs = array_merge(
			(array) $objet['champs_recherche'],
			mcp_crud_champs_cherchables($objet),
			array_filter([$objet['champ_titre']])
		);
		$ou = [];
		foreach (array_unique($champs) as $champ) {
			if (in_array($champ, $objet['champs_sql'], true)) {
				$champs_cherches[] = $champ;
				$ou[] = $champ . ' LIKE ' . sql_quote($motif);
			}
		}
		if ($ou) {
			$where[] = '(' . implode(' OR ', $ou) . ')';
		}
	}

	$limite = min(
		max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)),
		(int) _MCP_LIMITE_MAX
	);
	$offset = max(0, (int) ($args['offset'] ?? 0));

	// Tri : par date décroissante si l'objet en a une, sinon par identifiant.
	$tri = (string) ($args['tri'] ?? '');
	$ordre = '';
	if ($tri !== '' && in_array(ltrim($tri, '-'), $objet['champs_sql'], true)) {
		$ordre = ltrim($tri, '-') . (str_starts_with($tri, '-') ? ' DESC' : ' ASC');
	} elseif ($objet['champ_date'] && in_array($objet['champ_date'], $objet['champs_sql'], true)) {
		$ordre = $objet['champ_date'] . ' DESC';
	} else {
		$ordre = $objet['cle_primaire'] . ' DESC';
	}

	$condition = $where ? implode(' AND ', $where) : '';
	$total = (int) sql_countsel($table, $condition);

	$selection = mcp_crud_champs_resume($objet);
	$lignes = sql_allfetsel($selection, $table, $condition, '', $ordre, $offset . ',' . $limite);

	include_spip('inc/autoriser');
	$resultats = [];
	$masques = 0;
	foreach ((array) $lignes as $ligne) {
		$id = (int) $ligne[$objet['cle_primaire']];
		if (!autoriser('voir', $type, $id)) {
			$masques++;
			continue;
		}
		$resultats[] = mcp_crud_resumer($ligne, $objet, $type);
	}

	$retour = [
		'type' => $type,
		'libelle' => $objet['libelle_pluriel'],
		'total' => $total,
		'offset' => $offset,
		'limite' => $limite,
		'resultats' => $resultats,
	];
	if ($champs_cherches) {
		$retour['champs_cherches'] = $champs_cherches;
	}
	if ($masques) {
		$retour['masques_par_les_droits'] = $masques;
	}
	if ($total > $offset + $limite) {
		$retour['suite'] = 'Rappelez l’outil avec offset=' . ($offset + $limite) . '.';
	}

	return [$retour, ''];
}

/**
 * Clauses LIKE sur les colonnes ajoutées au site, pour une famille d'outils
 * qui construit sa propre requête.
 *
 * @param string $type
 * @param string $motif Motif LIKE déjà échappé.
 * @param string $alias Alias de table à préfixer, par exemple 'm.'.
 * @param array $cherches Rempli avec les noms des colonnes retenues.
 * @return array Clauses SQL.
 */
function mcp_crud_clauses_champs_ajoutes(string $type, string $motif, string $alias, array &$cherches): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [];
	}
	$clauses = [];
	foreach (mcp_crud_champs_cherchables($objet) as $champ) {
		$cherches[] = $champ;
		$clauses[] = $alias . $champ . ' LIKE ' . sql_quote($motif);
	}

	return $clauses;
}

/**
 * Colonnes ajoutées au site dans lesquelles il est raisonnable de chercher.
 *
 * Les champs hors déclaration sont ceux qu'un site s'est ajoutés, typiquement
 * avec Champs Extras. On écarte ce qui n'a pas de sens à interroger en texte :
 * clés étrangères, dates, et la clé primaire.
 *
 * @param array $objet
 * @return array
 */
function mcp_crud_champs_cherchables(array $objet): array {
	$retenus = [];
	foreach ((array) ($objet['champs_hors_declaration'] ?? []) as $champ) {
		if (str_starts_with($champ, 'id_') || $champ === $objet['cle_primaire']) {
			continue;
		}
		$format = (string) ($objet['champs'][$champ]['format'] ?? '');
		if ($format === 'date' || $format === 'date-time') {
			continue;
		}
		$retenus[] = $champ;
	}

	return $retenus;
}

/**
 * Colonnes à récupérer pour un résumé de listing.
 *
 * @param array $objet
 * @return string
 */
function mcp_crud_champs_resume(array $objet): string {
	$champs = [$objet['cle_primaire']];
	foreach ([$objet['champ_titre'], $objet['champ_statut'], $objet['champ_date'], 'lang', 'id_trad'] as $champ) {
		if ($champ && in_array($champ, $objet['champs_sql'], true)) {
			$champs[] = $champ;
		}
	}
	foreach ($objet['parents'] as $parent) {
		if (in_array($parent['champ'], $objet['champs_sql'], true)) {
			$champs[] = $parent['champ'];
		}
	}

	return implode(', ', array_unique($champs));
}

/**
 * Résumer une ligne pour un listing.
 *
 * @param array $ligne
 * @param array $objet
 * @param string $type
 * @return array
 */
function mcp_crud_resumer(array $ligne, array $objet, string $type): array {
	$resume = [$objet['cle_primaire'] => (int) $ligne[$objet['cle_primaire']]];
	if ($objet['champ_titre'] && isset($ligne[$objet['champ_titre']])) {
		$resume['titre'] = mcp_crud_titre_lisible((string) $ligne[$objet['champ_titre']]);
	}
	if ($objet['champ_statut'] && isset($ligne[$objet['champ_statut']])) {
		$resume['statut'] = (string) $ligne[$objet['champ_statut']];
	}
	if ($objet['champ_date'] && isset($ligne[$objet['champ_date']])) {
		$resume['date'] = (string) $ligne[$objet['champ_date']];
	}
	if (isset($ligne['lang']) && $ligne['lang'] !== '') {
		$resume['lang'] = (string) $ligne['lang'];
	}
	if (!empty($ligne['id_trad'])) {
		$resume['id_trad'] = (int) $ligne['id_trad'];
	}
	foreach ($objet['parents'] as $parent) {
		if (isset($ligne[$parent['champ']])) {
			$resume[$parent['champ']] = (int) $ligne[$parent['champ']];
		}
	}

	return $resume;
}

/**
 * Nettoyer un titre pour l'affichage : SPIP y stocke les raccourcis bruts.
 *
 * @param string $titre
 * @return string
 */
function mcp_crud_titre_lisible(string $titre): string {
	$titre = (string) preg_replace('/\{{2,3}(.*?)\}{2,3}/s', '$1', $titre);

	return trim((string) preg_replace('/\s+/u', ' ', $titre));
}

/**
 * Lire un objet complet.
 *
 * @param string $type
 * @param int $id
 * @param array $contexte
 * @param array $options
 * @return array{0:?array,1:string}
 */
function mcp_crud_lire(string $type, int $id, array $contexte, array $options = []): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [null, 'Type d’objet inconnu : ' . $type . '.'];
	}
	if (!$id) {
		return [null, 'Identifiant manquant.'];
	}
	$ligne = sql_fetsel('*', $objet['table_sql'], $objet['cle_primaire'] . '=' . $id);
	if (!$ligne) {
		return [null, $objet['libelle'] . ' ' . $id . ' introuvable.'];
	}

	include_spip('inc/autoriser');
	if (!autoriser('voir', $type, $id)) {
		return [null, 'Vos droits SPIP ne vous permettent pas de voir ' . $objet['libelle'] . ' ' . $id . '.'];
	}

	// On retire les champs qui n'ont pas à circuler.
	foreach (mcp_champs_interdits() as $interdit) {
		unset($ligne[$interdit]);
	}

	$donnees = [
		'type' => $type,
		'libelle' => $objet['libelle'],
		'champs' => $ligne,
		'url' => mcp_apercu_url_objet($type, $id),
	];

	// Auteurs liés.
	if (in_array('auteurs', $objet['capacites'], true) && empty($options['sans_liens'])) {
		$auteurs = sql_allfetsel(
			'a.id_auteur, a.nom',
			'spip_auteurs_liens AS l JOIN spip_auteurs AS a ON a.id_auteur=l.id_auteur',
			'l.objet=' . sql_quote($type) . ' AND l.id_objet=' . $id
		);
		if ($auteurs) {
			$donnees['auteurs'] = $auteurs;
		}
	}

	// Mots-clés liés.
	if (in_array('mots', $objet['capacites'], true) && empty($options['sans_liens'])) {
		$mots = sql_allfetsel(
			'm.id_mot, m.titre, m.type AS groupe',
			'spip_mots_liens AS l JOIN spip_mots AS m ON m.id_mot=l.id_mot',
			'l.objet=' . sql_quote($type) . ' AND l.id_objet=' . $id
		);
		if ($mots) {
			$donnees['mots'] = $mots;
		}
	}

	// Documents joints.
	if (in_array('documents', $objet['capacites'], true) && empty($options['sans_liens'])) {
		$documents = sql_allfetsel(
			'd.id_document, d.titre, d.extension, d.media, l.vu AS mode',
			'spip_documents_liens AS l JOIN spip_documents AS d ON d.id_document=l.id_document',
			'l.objet=' . sql_quote($type) . ' AND l.id_objet=' . $id
		);
		if ($documents) {
			$donnees['documents'] = $documents;
		}
	}

	// Traductions du même groupe.
	if ($objet['traductions'] && !empty($ligne['id_trad'])) {
		$traductions = sql_allfetsel(
			$objet['cle_primaire'] . ', lang, ' . ($objet['champ_titre'] ?: "'' AS titre"),
			$objet['table_sql'],
			'id_trad=' . (int) $ligne['id_trad'] . ' AND ' . $objet['cle_primaire'] . '!=' . $id
		);
		if ($traductions) {
			$donnees['traductions'] = $traductions;
		}
	}

	return [$donnees, ''];
}

/**
 * Filtrer les champs proposés en écriture : ne garder que le modifiable.
 *
 * @param string $type
 * @param array $champs
 * @return array{0:array,1:array} Champs retenus, champs écartés.
 */
function mcp_crud_filtrer_champs(string $type, array $champs): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [[], array_keys($champs)];
	}
	// La politique est calculée une seule fois, dans mcp_objet_champs_modifiables() :
	// elle croise la déclaration du plugin, les champs extras du site et les
	// colonnes réellement présentes en base. On ne la redéfinit pas ici.
	$autorises = (array) $objet['champs_modifiables'];
	$retenus = [];
	$ecartes = [];
	foreach ($champs as $nom => $valeur) {
		if (in_array($nom, $autorises, true)) {
			$retenus[$nom] = $valeur;
		} else {
			$ecartes[] = $nom;
		}
	}

	return [$retenus, $ecartes];
}

/**
 * Préparer la création d'un objet.
 *
 * @param string $type
 * @param array $champs
 * @param int $id_parent
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_crud_preparer_creation(string $type, array $champs, int $id_parent, array $contexte): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [null, 'Type d’objet inconnu : ' . $type . '.'];
	}
	if (!$objet['modifiable']) {
		return [null, $objet['libelle'] . ' n’est pas un objet modifiable sur ce site : '
			. 'aucun champ n’est déclaré éditable par le plugin qui le fournit.'];
	}

	[$retenus, $ecartes] = mcp_crud_filtrer_champs($type, $champs);

	$plan = [
		'operation' => 'creation',
		'objet' => $type,
		'id_objet' => 0,
		'titre' => 'Créer ' . mb_strtolower($objet['libelle']),
		'champs' => [],
		'effets' => [],
		'avertissements' => [],
		'irreversible' => false,
		'donnees' => $retenus,
		'id_parent' => $id_parent,
		'autorisation' => ['faire' => 'creer', 'type' => $type, 'id' => $id_parent],
	];

	foreach ($retenus as $nom => $valeur) {
		$plan['champs'][$nom] = [
			'libelle' => mcp_apercu_libelle_champ($type, $nom, $objet),
			'avant' => '',
			'apres' => is_scalar($valeur) ? (string) $valeur : (string) json_encode($valeur, JSON_UNESCAPED_UNICODE),
		];
	}

	// Titre lisible du plan.
	if ($objet['champ_titre'] && !empty($retenus[$objet['champ_titre']])) {
		$plan['titre'] = 'Créer ' . mb_strtolower($objet['libelle'])
			. ' « ' . mcp_apercu_court((string) $retenus[$objet['champ_titre']]) . ' »';
	}

	// Parenté.
	if ($objet['parents']) {
		$parent = $objet['parents'][0];
		if ($id_parent) {
			$titre_parent = mcp_crud_titre_de($parent['type'], $id_parent);
			if ($titre_parent === null) {
				return [null, 'La ' . $parent['type'] . ' ' . $id_parent . ' n’existe pas.'];
			}
			$plan['effets'][] = 'Rangé dans « ' . $titre_parent . ' » (' . $parent['type']
				. ' ' . $id_parent . ').';
		} elseif ($parent['type'] === 'rubrique') {
			$plan['avertissements'][] = 'Aucune rubrique indiquée : SPIP rangera l’objet dans la '
				. 'première rubrique racine. Précisez le parent pour maîtriser l’emplacement.';
		}
	}

	// Statut initial.
	if ($objet['statuts']) {
		$initial = (string) array_key_first($objet['statuts']);
		$plan['effets'][] = 'Créé au statut « ' . $initial . ' » : rien n’est publié par cette action.';
	}

	if ($ecartes) {
		$plan['avertissements'][] = 'Champs ignorés car non modifiables pour ce type : '
			. implode(', ', $ecartes) . '. Appelez `decrire_objet` pour la liste exacte.';
	}
	if (!$retenus) {
		return [null, 'Aucun champ exploitable. Appelez `decrire_objet` avec type=' . $type
			. ' pour connaître les champs modifiables.'];
	}

	return [$plan, ''];
}

/**
 * Exécuter la création préparée.
 *
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_crud_executer_creation(array $plan, array $args, array $contexte): array {
	$type = (string) $plan['objet'];
	include_spip('action/editer_objet');

	$id = objet_inserer($type, (int) ($plan['id_parent'] ?: null) ?: null, (array) $plan['donnees']);
	if (!$id) {
		return [null, 'SPIP a refusé la création de cet objet.'];
	}
	$id = (int) $id;

	// objet_inserer() ne pose que les champs qu'il connaît : on repasse par
	// objet_modifier() pour appliquer tout le reste via les pipelines d'édition.
	$erreur = objet_modifier($type, $id, (array) $plan['donnees']);
	if ($erreur) {
		return [null, 'Objet créé (n° ' . $id . ') mais la mise à jour des champs a échoué : ' . $erreur];
	}

	$objet = mcp_objet_decrire($type);
	$libelle = $objet ? $objet['libelle'] : ucfirst($type);
	$genre = (string) ($objet['genre'] ?? '');

	return [[
		'objet' => $type,
		'id_objet' => $id,
		'url' => mcp_apercu_url_objet($type, $id),
		'message' => $genre !== ''
			? $libelle . ' ' . $id . ' ' . mcp_accorder($genre, 'créé', '') . '.'
			: 'Création enregistrée : ' . $libelle . ' ' . $id . '.',
	], ''];
}

/**
 * Préparer la modification d'un objet.
 *
 * @param string $type
 * @param int $id
 * @param array $champs
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_crud_preparer_modification(string $type, int $id, array $champs, array $contexte): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [null, 'Type d’objet inconnu : ' . $type . '.'];
	}
	if (!$objet['modifiable']) {
		return [null, $objet['libelle'] . ' n’est pas modifiable sur ce site.'];
	}

	[$retenus, $ecartes] = mcp_crud_filtrer_champs($type, $champs);
	if (!$retenus) {
		return [null, 'Aucun champ modifiable dans votre demande'
			. ($ecartes ? ' (écartés : ' . implode(', ', $ecartes) . ')' : '')
			. '. Appelez `decrire_objet` avec type=' . $type . '.'];
	}

	[$plan, $erreur] = mcp_apercu_plan_modification($type, $id, $retenus);
	if (!$plan) {
		return [null, $erreur];
	}
	$plan['donnees'] = $retenus;
	$plan['autorisation'] = ['faire' => 'modifier', 'type' => $type, 'id' => $id];
	if ($ecartes) {
		$plan['avertissements'][] = 'Champs ignorés car non modifiables : ' . implode(', ', $ecartes) . '.';
	}

	return [$plan, ''];
}

/**
 * Exécuter la modification préparée.
 *
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_crud_executer_modification(array $plan, array $args, array $contexte): array {
	$type = (string) $plan['objet'];
	$id = (int) $plan['id_objet'];
	include_spip('action/editer_objet');

	$erreur = objet_modifier($type, $id, (array) $plan['donnees']);
	if ($erreur) {
		return [null, (string) $erreur];
	}

	$objet = mcp_objet_decrire($type);
	$libelle = $objet ? $objet['libelle'] : ucfirst($type);
	$genre = (string) ($objet['genre'] ?? '');
	$liste = implode(', ', array_keys((array) $plan['donnees']));

	return [[
		'objet' => $type,
		'id_objet' => $id,
		'url' => mcp_apercu_url_objet($type, $id),
		'champs_modifies' => array_keys((array) $plan['donnees']),
		'message' => $genre !== ''
			? $libelle . ' ' . $id . ' ' . mcp_accorder($genre, 'modifié', '')
				. ' (' . $liste . ').'
			: 'Modification enregistrée : ' . $libelle . ' ' . $id . ' (' . $liste . ').',
	], ''];
}

/**
 * Préparer un changement de statut.
 *
 * @param string $type
 * @param int $id
 * @param string $statut
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_crud_preparer_statut(string $type, int $id, string $statut, array $contexte): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [null, 'Type d’objet inconnu : ' . $type . '.'];
	}
	if (!$objet['champ_statut']) {
		return [null, $objet['libelle'] . ' n’a pas de statut.'];
	}
	$possibles = array_keys($objet['statuts']);
	if ($possibles && !in_array($statut, $possibles, true)) {
		return [null, 'Statut « ' . $statut . ' » inconnu pour ' . $type
			. '. Valeurs possibles : ' . implode(', ', $possibles) . '.'];
	}

	$ligne = sql_fetsel('*', $objet['table_sql'], $objet['cle_primaire'] . '=' . $id);
	if (!$ligne) {
		return [null, $objet['libelle'] . ' ' . $id . ' introuvable.'];
	}
	$actuel = (string) ($ligne[$objet['champ_statut']] ?? '');
	$titre = $objet['champ_titre'] ? (string) ($ligne[$objet['champ_titre']] ?? '') : '';

	$libelles = [
		'prepa' => 'brouillon',
		'prop' => 'proposé à la publication',
		'publie' => 'publié en ligne',
		'refuse' => 'refusé',
		'poubelle' => 'à la corbeille',
	];

	$plan = [
		'operation' => 'statut',
		'objet' => $type,
		'id_objet' => $id,
		'titre' => 'Passer ' . mb_strtolower($objet['libelle']) . ' ' . $id
			. ($titre !== '' ? ' « ' . mcp_apercu_court($titre) . ' »' : '')
			. ' au statut « ' . $statut . ' »',
		'url_objet' => mcp_apercu_url_objet($type, $id),
		'champs' => [
			'statut' => [
				'libelle' => 'Statut',
				'avant' => $actuel . (isset($libelles[$actuel]) ? ' (' . $libelles[$actuel] . ')' : ''),
				'apres' => $statut . (isset($libelles[$statut]) ? ' (' . $libelles[$statut] . ')' : ''),
			],
		],
		'effets' => [],
		'avertissements' => [],
		'irreversible' => false,
		'statut_cible' => $statut,
		'autorisation' => ['faire' => 'instituer', 'type' => $type, 'id' => $id, 'options' => ['statut' => $statut]],
	];

	if ($actuel === $statut) {
		$plan['avertissements'][] = 'Le statut est déjà « ' . $statut . ' » : aucun effet.';
	}
	if ($statut === 'publie') {
		$plan['effets'][] = 'Le contenu devient visible publiquement et entre dans les '
			. 'listes, flux de syndication et moteurs de recherche.';
		$plan['effets'][] = 'Le cache public est invalidé.';
	}
	if ($statut === 'poubelle') {
		$plan['effets'][] = 'Le contenu quitte le site public et part à la corbeille. '
			. 'Il reste restaurable depuis l’espace privé.';
	}
	if ($actuel === 'publie' && $statut !== 'publie') {
		$plan['effets'][] = 'Le contenu disparaît du site public. '
			. 'Les liens externes existants renverront une erreur.';
		$plan['avertissements'][] = 'Dépublication d’un contenu actuellement en ligne.';
	}

	return [$plan, ''];
}

/**
 * Exécuter un changement de statut.
 *
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_crud_executer_statut(array $plan, array $args, array $contexte): array {
	$type = (string) $plan['objet'];
	$id = (int) $plan['id_objet'];
	include_spip('action/editer_objet');

	$c = ['statut' => (string) $plan['statut_cible']];
	// Certaines fonctions d'institution du cœur lisent `id_parent` sans
	// précaution : on le fournit toujours, à null, quand l'objet en a un.
	$objet = mcp_objet_decrire($type);
	if ($objet) {
		foreach ($objet['parents'] as $parent) {
			if ($parent['champ'] === 'id_parent') {
				$c['id_parent'] = null;
			}
		}
	}

	$erreur = objet_instituer($type, $id, $c);
	if ($erreur) {
		return [null, (string) $erreur];
	}

	$objet = mcp_objet_decrire($type);
	$libelle = $objet ? $objet['libelle'] : ucfirst($type);

	return [[
		'objet' => $type,
		'id_objet' => $id,
		'statut' => (string) $plan['statut_cible'],
		'url' => mcp_apercu_url_objet($type, $id),
		'message' => $libelle . ' ' . $id . ' : statut « '
			. (string) $plan['statut_cible'] . ' ».',
	], ''];
}

/**
 * Titre lisible d'un objet, ou null s'il n'existe pas.
 *
 * @param string $type
 * @param int $id
 * @return string|null
 */
function mcp_crud_titre_de(string $type, int $id): ?string {
	$objet = mcp_objet_decrire($type);
	if (!$objet || !$id) {
		return null;
	}
	$champ = $objet['champ_titre'] ?: $objet['cle_primaire'];
	$valeur = sql_getfetsel($champ, $objet['table_sql'], $objet['cle_primaire'] . '=' . $id);
	if ($valeur === null || $valeur === false) {
		return null;
	}

	return mcp_crud_titre_lisible((string) $valeur);
}

/**
 * Schéma commun des paramètres de listing.
 *
 * @param array $extra
 * @return array
 */
function mcp_crud_schema_listing(array $extra = []): array {
	return array_merge([
		'statut' => [
			'type' => 'string',
			'description' => 'Filtrer sur un ou plusieurs statuts, séparés par des virgules '
				. '(par exemple « publie » ou « prepa,prop »).',
		],
		'recherche' => [
			'type' => 'string',
			'description' => 'Filtrer sur un fragment de texte, cherché dans les champs '
				. 'indexés de l’objet.',
		],
		'lang' => [
			'type' => 'string',
			'description' => 'Filtrer sur un code de langue (fr, en, pt_br…).',
		],
		'tri' => [
			'type' => 'string',
			'description' => 'Champ de tri. Préfixer d’un tiret pour l’ordre décroissant, '
				. 'par exemple « -date ».',
		],
		'limite' => [
			'type' => 'integer',
			'minimum' => 1,
			'maximum' => _MCP_LIMITE_MAX,
			'description' => 'Nombre de résultats, ' . _MCP_LIMITE_DEFAUT . ' par défaut, '
				. _MCP_LIMITE_MAX . ' au maximum.',
		],
		'offset' => [
			'type' => 'integer',
			'minimum' => 0,
			'description' => 'Décalage, pour parcourir les résultats suivants.',
		],
	], $extra);
}
