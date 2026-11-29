<?php

/**
 * Serveur MCP — outils sur les formulaires Formidable.
 *
 * Lecture de la structure des formulaires, dépouillement et modération des
 * réponses, export CSV. Les réponses à un formulaire contiennent presque
 * toujours des données personnelles : toutes ces lectures passent par
 * l'aperçu en deux temps.
 *
 * La création et la modification d'un formulaire ne sont pas exposées ici :
 * Formidable déclare ses formulaires comme objets éditoriaux, et les outils
 * génériques `creer_objet` et `modifier_objet` les couvrent, avec le schéma
 * exact que renvoie `decrire_objet` pour ce site.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Le plugin Formidable est-il actif ?
 *
 * @return bool
 */
function mcp_formidable_disponible(): bool {
	return mcp_table_existe('spip_formulaires')
		&& mcp_table_existe('spip_formulaires_reponses');
}

/**
 * La table des champs de réponse existe-t-elle ?
 *
 * @return bool
 */
function mcp_formidable_champs_disponible(): bool {
	return mcp_table_existe('spip_formulaires_reponses_champs');
}

/**
 * Nom réel de la clé primaire des réponses.
 *
 * Formidable nomme sa clé `id_formulaires_reponse`, et non `id_reponse` comme
 * on pourrait le croire d'après le nom de la table. On le demande à SPIP plutôt
 * que de le supposer : si une version du plugin la renommait, le connecteur
 * suivrait sans correctif.
 *
 * @return string
 */
function mcp_formidable_cle_reponse(): string {
	static $cle = null;
	if ($cle !== null) {
		return $cle;
	}
	include_spip('base/objets');
	$cle = (string) id_table_objet('formulaires_reponse');
	// Garde-fou : si l'objet n'est pas déclaré, on lit la description de la table.
	$trouver_table = charger_fonction('trouver_table', 'base');
	$desc = $trouver_table('spip_formulaires_reponses');
	$colonnes = array_keys((array) ($desc['field'] ?? []));
	if (!$cle || !in_array($cle, $colonnes, true)) {
		$cle = '';
		foreach ($colonnes as $colonne) {
			if (str_starts_with($colonne, 'id_') && str_contains($colonne, 'reponse')) {
				$cle = $colonne;
				break;
			}
		}
		$cle = $cle ?: 'id_formulaires_reponse';
	}

	return $cle;
}

/**
 * Déclaration des outils Formidable.
 *
 * @return array
 */
function mcp_outils_formidable(): array {
	$indisponible = 'le plugin Formidable n’est pas actif sur ce site.';

	return [

		'lister_formulaires' => [
			'titre' => 'Lister les formulaires',
			'description' => 'Liste les formulaires Formidable du site, avec leur identifiant '
				. 'textuel, leur statut et leur nombre de réponses.',
			'portee' => 'formulaires',
			'disponible' => 'mcp_formidable_disponible',
			'indisponible_motif' => $indisponible,
			'schema' => [
				'statut' => ['type' => 'string', 'description' => 'Filtrer sur un statut (publie, prop, poubelle).'],
				'recherche' => ['type' => 'string', 'description' => 'Fragment cherché dans le titre et l’identifiant.'],
				'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => _MCP_LIMITE_MAX, 'description' => 'Nombre de résultats.'],
			],
			'requis' => [],
			'lire' => 'mcp_outil_lister_formulaires',
			'idempotent' => true,
		],

		'lire_formulaire' => [
			'titre' => 'Lire un formulaire',
			'description' => 'Détaille un formulaire : ses champs de saisie avec leur type et '
				. 'leurs options, ses traitements, son message de retour. Désignable par son '
				. 'identifiant numérique ou par son identifiant textuel.',
			'portee' => 'formulaires',
			'disponible' => 'mcp_formidable_disponible',
			'indisponible_motif' => $indisponible,
			'schema' => [
				'id_formulaire' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant numérique.'],
				'identifiant' => ['type' => 'string', 'description' => 'Identifiant textuel du formulaire.'],
			],
			'requis' => [],
			'lire' => 'mcp_outil_lire_formulaire',
			'idempotent' => true,
		],

		'lister_reponses_formulaire' => [
			'titre' => 'Lister les réponses d’un formulaire',
			'description' => 'Liste les réponses reçues : date, auteur, statut. Le détail des '
				. 'champs saisis n’est pas inclus, utilisez `lire_reponse_formulaire`.',
			'portee' => 'formulaires',
			'disponible' => 'mcp_formidable_disponible',
			'indisponible_motif' => $indisponible,
			'lecture_sensible' => true,
			'schema' => [
				'id_formulaire' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant du formulaire.'],
				'statut' => [
					'type' => 'string',
					'enum' => ['publie', 'prop', 'refuse', 'poubelle'],
					'description' => 'Filtrer sur un statut de réponse.',
				],
				'date_debut' => ['type' => 'string', 'description' => 'Date minimale, au format AAAA-MM-JJ.'],
				'date_fin' => ['type' => 'string', 'description' => 'Date maximale, au format AAAA-MM-JJ.'],
				'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => _MCP_LIMITE_MAX, 'description' => 'Nombre de résultats.'],
				'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Décalage.'],
			],
			'requis' => ['id_formulaire'],
			'preparer' => 'mcp_outil_lister_reponses_preparer',
			'executer' => 'mcp_outil_lister_reponses_executer',
			'lire' => 'mcp_outil_lister_reponses_lire',
		],

		'lire_reponse_formulaire' => [
			'titre' => 'Lire une réponse de formulaire',
			'description' => 'Détaille une réponse : métadonnées et valeur de chaque champ, '
				. 'avec les libellés résolus depuis la structure du formulaire.',
			'portee' => 'formulaires',
			'disponible' => 'mcp_formidable_disponible',
			'indisponible_motif' => $indisponible,
			'lecture_sensible' => true,
			'schema' => [
				'id_reponse' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de la réponse.'],
			],
			'requis' => ['id_reponse'],
			'preparer' => 'mcp_outil_lire_reponse_preparer',
			'executer' => 'mcp_outil_lire_reponse_executer',
			'lire' => 'mcp_outil_lire_reponse_lire',
		],

		'moderer_reponse_formulaire' => [
			'titre' => 'Modérer une réponse',
			'description' => 'Change le statut d’une réponse : publiée, proposée, refusée, '
				. 'ou à la corbeille. Remettre une réponse de la corbeille vers « publie » '
				. 'la restaure.',
			'portee' => 'formulaires',
			'disponible' => 'mcp_formidable_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => [
				'id_reponse' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de la réponse.'],
				'statut' => [
					'type' => 'string',
					'enum' => ['publie', 'prop', 'refuse', 'poubelle'],
					'description' => 'Statut cible.',
				],
			],
			'requis' => ['id_reponse', 'statut'],
			'preparer' => 'mcp_outil_moderer_reponse_preparer',
			'executer' => 'mcp_outil_moderer_reponse_executer',
		],

		'exporter_reponses_formulaire' => [
			'titre' => 'Exporter les réponses en CSV',
			'description' => 'Produit un export CSV des réponses d’un formulaire, une ligne par '
				. 'réponse et une colonne par champ. Opération volumineuse et portant sur des '
				. 'données personnelles : elle passe par l’aperçu.',
			'portee' => 'formulaires',
			'disponible' => 'mcp_formidable_disponible',
			'indisponible_motif' => $indisponible,
			'lecture_sensible' => true,
			'schema' => [
				'id_formulaire' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant du formulaire.'],
				'statut' => [
					'type' => 'string',
					'enum' => ['publie', 'prop', 'refuse', 'poubelle'],
					'description' => 'Ne retenir que les réponses de ce statut.',
				],
				'date_debut' => ['type' => 'string', 'description' => 'Date minimale, au format AAAA-MM-JJ.'],
				'date_fin' => ['type' => 'string', 'description' => 'Date maximale, au format AAAA-MM-JJ.'],
				'separateur' => [
					'type' => 'string',
					'enum' => [';', ',', 'tabulation'],
					'description' => 'Séparateur de colonnes. Point-virgule par défaut, '
						. 'ce qu’attend un tableur configuré en français.',
				],
			],
			'requis' => ['id_formulaire'],
			'preparer' => 'mcp_outil_exporter_reponses_preparer',
			'executer' => 'mcp_outil_exporter_reponses_executer',
			'lire' => 'mcp_outil_exporter_reponses_lire',
		],
	];
}

/**
 * Décoder la structure des saisies d'un formulaire.
 *
 * Formidable stocke les saisies sérialisées. Selon les versions et les
 * réglages, ce peut être du `serialize()` ou du JSON : on accepte les deux.
 *
 * @param string $brut
 * @return array
 */
function mcp_formidable_decoder(string $brut): array {
	if (trim($brut) === '') {
		return [];
	}
	$decode = json_decode($brut, true);
	if (is_array($decode)) {
		return $decode;
	}
	$decode = @unserialize($brut);

	return is_array($decode) ? $decode : [];
}

/**
 * Aplatir l'arborescence des saisies en liste de champs.
 *
 * Formidable autorise des conteneurs (fieldsets) qui contiennent d'autres
 * saisies : on descend récursivement pour obtenir les champs réels.
 *
 * @param array $saisies
 * @param array $plat
 * @return array nom du champ => description
 */
function mcp_formidable_aplatir(array $saisies, array $plat = []): array {
	foreach ($saisies as $saisie) {
		if (!is_array($saisie)) {
			continue;
		}
		$nom = (string) ($saisie['options']['nom'] ?? '');
		$type = (string) ($saisie['saisie'] ?? '');
		if ($nom !== '' && !in_array($type, ['fieldset', 'explication'], true)) {
			$plat[$nom] = [
				'nom' => $nom,
				'saisie' => $type,
				'label' => (string) ($saisie['options']['label'] ?? $nom),
				'obligatoire' => !empty($saisie['options']['obligatoire']),
				'explication' => (string) ($saisie['options']['explication'] ?? ''),
				'valeurs' => $saisie['options']['datas'] ?? null,
			];
		}
		if (!empty($saisie['saisies']) && is_array($saisie['saisies'])) {
			$plat = mcp_formidable_aplatir($saisie['saisies'], $plat);
		}
	}

	return $plat;
}

/**
 * Rendre lisible la valeur d'un champ.
 *
 * Un champ à choix stocke la clé (« info ») et non le libellé (« Demande
 * d'information »). Pour un export ou une lecture, le libellé est ce qu'on
 * attend ; on garde la clé à côté quand les deux diffèrent.
 *
 * @param mixed $valeur
 * @param array $champ Description issue de mcp_formidable_aplatir().
 * @return array{0:string,1:bool} Valeur affichable, et si une traduction a eu lieu.
 */
function mcp_formidable_valeur_lisible($valeur, array $champ): array {
	$choix = $champ['valeurs'] ?? null;
	$liste = is_array($valeur) ? $valeur : [$valeur];
	$sortie = [];
	$traduit = false;
	foreach ($liste as $brut) {
		$brut = (string) $brut;
		if (is_array($choix) && array_key_exists($brut, $choix) && !is_array($choix[$brut])) {
			$sortie[] = (string) $choix[$brut];
			$traduit = true;
		} else {
			$sortie[] = $brut;
		}
	}

	return [implode(' | ', $sortie), $traduit];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_formulaires(array $args, array $contexte): array {
	$where = [];
	if (!empty($args['statut'])) {
		$where[] = 'statut=' . sql_quote((string) $args['statut']);
	}
	if (!empty($args['recherche'])) {
		$motif = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $args['recherche']) . '%';
		$where[] = '(titre LIKE ' . sql_quote($motif) . ' OR identifiant LIKE ' . sql_quote($motif) . ')';
	}
	$limite = min(max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)), (int) _MCP_LIMITE_MAX);
	$condition = $where ? implode(' AND ', $where) : '';

	$lignes = sql_allfetsel(
		'id_formulaire, identifiant, titre, descriptif, statut, maj',
		'spip_formulaires',
		$condition,
		'',
		'titre',
		'0,' . $limite
	);

	$resultats = [];
	foreach ((array) $lignes as $ligne) {
		$id = (int) $ligne['id_formulaire'];
		$resultats[] = [
			'id_formulaire' => $id,
			'identifiant' => (string) $ligne['identifiant'],
			'titre' => mcp_crud_titre_lisible((string) $ligne['titre']),
			'statut' => (string) $ligne['statut'],
			'reponses' => (int) sql_countsel(
				'spip_formulaires_reponses',
				'id_formulaire=' . $id . " AND statut!='poubelle'"
			),
			'reponses_a_moderer' => (int) sql_countsel(
				'spip_formulaires_reponses',
				'id_formulaire=' . $id . " AND statut='prop'"
			),
		];
	}

	return [[
		'total' => (int) sql_countsel('spip_formulaires', $condition),
		'resultats' => $resultats,
	], ''];
}

/**
 * Retrouver un formulaire par identifiant numérique ou textuel.
 *
 * @param array $args
 * @return array|null
 */
function mcp_formidable_trouver(array $args): ?array {
	if (!empty($args['id_formulaire'])) {
		$ligne = sql_fetsel('*', 'spip_formulaires', 'id_formulaire=' . (int) $args['id_formulaire']);
	} elseif (!empty($args['identifiant'])) {
		$ligne = sql_fetsel('*', 'spip_formulaires', 'identifiant=' . sql_quote((string) $args['identifiant']));
	} else {
		return null;
	}

	return $ligne ?: null;
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_formulaire(array $args, array $contexte): array {
	if (empty($args['id_formulaire']) && empty($args['identifiant'])) {
		return [null, 'Indiquez id_formulaire ou identifiant.'];
	}
	$ligne = mcp_formidable_trouver($args);
	if (!$ligne) {
		return [null, 'Formulaire introuvable.'];
	}
	$id = (int) $ligne['id_formulaire'];

	$saisies = mcp_formidable_decoder((string) ($ligne['saisies'] ?? ''));
	$champs = mcp_formidable_aplatir($saisies);

	return [[
		'id_formulaire' => $id,
		'identifiant' => (string) $ligne['identifiant'],
		'titre' => mcp_crud_titre_lisible((string) $ligne['titre']),
		'descriptif' => (string) ($ligne['descriptif'] ?? ''),
		'statut' => (string) $ligne['statut'],
		'message_retour' => (string) ($ligne['message_retour'] ?? ''),
		'apres' => (string) ($ligne['apres'] ?? ''),
		'url_redirect' => (string) ($ligne['url_redirect'] ?? ''),
		'traitements' => mcp_formidable_decoder((string) ($ligne['traitements'] ?? '')),
		'champs' => array_values($champs),
		'nombre_de_champs' => count($champs),
		'reponses' => (int) sql_countsel(
			'spip_formulaires_reponses',
			'id_formulaire=' . $id . " AND statut!='poubelle'"
		),
		'note' => 'Pour modifier la structure, utilisez `modifier_objet` avec '
			. 'type=formulaire : le champ « saisies » est un remplacement total, '
			. 'relisez-le d’abord et renvoyez la liste complète.',
	], ''];
}

/**
 * Condition SQL commune au listing et à l'export de réponses.
 *
 * @param array $args
 * @return string
 */
function mcp_formidable_condition_reponses(array $args): string {
	$where = ['id_formulaire=' . (int) ($args['id_formulaire'] ?? 0)];
	if (!empty($args['statut'])) {
		$where[] = 'statut=' . sql_quote((string) $args['statut']);
	}
	if (!empty($args['date_debut'])) {
		$where[] = 'date>=' . sql_quote((string) $args['date_debut'] . ' 00:00:00');
	}
	if (!empty($args['date_fin'])) {
		$where[] = 'date<=' . sql_quote((string) $args['date_fin'] . ' 23:59:59');
	}

	return implode(' AND ', $where);
}

/**
 * Vérifier le droit de dépouiller un formulaire.
 *
 * @param int $id_formulaire
 * @return string Message d'erreur, ou chaîne vide.
 */
function mcp_formidable_droit_reponses(int $id_formulaire): string {
	include_spip('inc/autoriser');
	if (
		autoriser('voirreponses', 'formulaire', $id_formulaire)
		|| autoriser('configurer')
		|| autoriser('webmestre')
	) {
		return '';
	}

	return 'Vos droits SPIP ne vous permettent pas de dépouiller les réponses de ce formulaire.';
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_reponses_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_formulaire'] ?? 0);
	$formulaire = sql_fetsel('titre', 'spip_formulaires', 'id_formulaire=' . $id);
	if (!$formulaire) {
		return [null, 'Formulaire ' . $id . ' introuvable.'];
	}
	$erreur = mcp_formidable_droit_reponses($id);
	if ($erreur) {
		return [null, $erreur];
	}
	$total = (int) sql_countsel('spip_formulaires_reponses', mcp_formidable_condition_reponses($args));
	$limite = min(max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)), (int) _MCP_LIMITE_MAX);

	return [[
		'operation' => 'lecture_sensible',
		'objet' => 'formulaire',
		'id_objet' => $id,
		'titre' => 'Lire les métadonnées de ' . min($limite, $total) . ' réponse(s) au formulaire « '
			. mcp_apercu_court((string) $formulaire['titre']) . ' »',
		'champs' => [
			'perimetre' => [
				'libelle' => 'Périmètre',
				'avant' => $total . ' réponse(s) correspondant au filtre',
				'apres' => min($limite, $total) . ' transmise(s) à l’assistant',
			],
		],
		'effets' => ['Seules les métadonnées sortent : date, auteur, statut. '
			. 'Pas le contenu des champs.'],
		'avertissements' => ['Les réponses de formulaire relèvent presque toujours '
			. 'des données personnelles.'],
		'irreversible' => false,
		'autorisation' => ['faire' => 'voir', 'type' => 'formulaire', 'id' => $id],
	], ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_reponses_executer(array $plan, array $args, array $contexte): array {
	return mcp_outil_lister_reponses_lire($args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_reponses_lire(array $args, array $contexte): array {
	$id = (int) ($args['id_formulaire'] ?? 0);
	$erreur = mcp_formidable_droit_reponses($id);
	if ($erreur) {
		return [null, $erreur];
	}
	$condition = mcp_formidable_condition_reponses($args);
	$limite = min(max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)), (int) _MCP_LIMITE_MAX);
	$offset = max(0, (int) ($args['offset'] ?? 0));

	$cle = mcp_formidable_cle_reponse();
	$lignes = sql_allfetsel(
		$cle . ' AS id_reponse, id_formulaire, id_auteur, date, statut',
		'spip_formulaires_reponses',
		$condition,
		'',
		'date DESC',
		$offset . ',' . $limite
	);

	$resultats = [];
	foreach ((array) $lignes as $ligne) {
		$resultats[] = [
			'id_reponse' => (int) $ligne['id_reponse'],
			'date' => (string) $ligne['date'],
			'statut' => (string) $ligne['statut'],
			'id_auteur' => (int) $ligne['id_auteur'],
			'auteur' => $ligne['id_auteur']
				? (string) sql_getfetsel('nom', 'spip_auteurs', 'id_auteur=' . (int) $ligne['id_auteur'])
				: 'anonyme',
		];
	}

	return [[
		'id_formulaire' => $id,
		'total' => (int) sql_countsel('spip_formulaires_reponses', $condition),
		'offset' => $offset,
		'limite' => $limite,
		'resultats' => $resultats,
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_reponse_preparer(array $args, array $contexte): array {
	$id_reponse = (int) ($args['id_reponse'] ?? 0);
	$reponse = sql_fetsel(
		'*',
		'spip_formulaires_reponses',
		mcp_formidable_cle_reponse() . '=' . $id_reponse
	);
	if (!$reponse) {
		return [null, 'Réponse ' . $id_reponse . ' introuvable.'];
	}
	$erreur = mcp_formidable_droit_reponses((int) $reponse['id_formulaire']);
	if ($erreur) {
		return [null, $erreur];
	}
	$titre = (string) sql_getfetsel('titre', 'spip_formulaires', 'id_formulaire=' . (int) $reponse['id_formulaire']);

	return [[
		'operation' => 'lecture_sensible',
		'objet' => 'formulaire',
		'id_objet' => (int) $reponse['id_formulaire'],
		'titre' => 'Lire le contenu de la réponse ' . $id_reponse . ' au formulaire « '
			. mcp_apercu_court($titre) . ' »',
		'champs' => [
			'reponse' => [
				'libelle' => 'Réponse',
				'avant' => 'déposée le ' . (string) $reponse['date'],
				'apres' => 'contenu intégral transmis à l’assistant',
			],
		],
		'effets' => ['Toutes les valeurs saisies par la personne sortiront du site.'],
		'avertissements' => ['Données personnelles : vérifiez que cette transmission est justifiée.'],
		'irreversible' => false,
		'autorisation' => ['faire' => 'voir', 'type' => 'formulaire', 'id' => (int) $reponse['id_formulaire']],
	], ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_reponse_executer(array $plan, array $args, array $contexte): array {
	return mcp_outil_lire_reponse_lire($args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_reponse_lire(array $args, array $contexte): array {
	$id_reponse = (int) ($args['id_reponse'] ?? 0);
	$reponse = sql_fetsel(
		'*',
		'spip_formulaires_reponses',
		mcp_formidable_cle_reponse() . '=' . $id_reponse
	);
	if (!$reponse) {
		return [null, 'Réponse ' . $id_reponse . ' introuvable.'];
	}
	$erreur = mcp_formidable_droit_reponses((int) $reponse['id_formulaire']);
	if ($erreur) {
		return [null, $erreur];
	}
	if (!mcp_formidable_champs_disponible()) {
		return [null, 'La table des champs de réponse n’existe pas : cette version de '
			. 'Formidable stocke les réponses autrement.'];
	}

	$structure = mcp_formidable_aplatir(
		mcp_formidable_decoder(
			(string) sql_getfetsel('saisies', 'spip_formulaires', 'id_formulaire=' . (int) $reponse['id_formulaire'])
		)
	);

	$lignes = sql_allfetsel(
		'nom, valeur',
		'spip_formulaires_reponses_champs',
		mcp_formidable_cle_reponse() . '=' . $id_reponse
	);
	$champs = [];
	foreach ((array) $lignes as $ligne) {
		$nom = (string) $ligne['nom'];
		$valeur = (string) $ligne['valeur'];
		// Les champs à choix multiple sont stockés sérialisés.
		$decode = @unserialize($valeur);
		$brute = is_array($decode) ? $decode : $valeur;
		$entree = [
			'nom' => $nom,
			'label' => (string) ($structure[$nom]['label'] ?? $nom),
			'saisie' => (string) ($structure[$nom]['saisie'] ?? ''),
			'valeur' => $brute,
		];
		[$lisible, $traduit] = mcp_formidable_valeur_lisible($brute, (array) ($structure[$nom] ?? []));
		if ($traduit) {
			$entree['valeur_affichee'] = $lisible;
		}
		$champs[] = $entree;
	}

	return [[
		'id_reponse' => $id_reponse,
		'id_formulaire' => (int) $reponse['id_formulaire'],
		'date' => (string) $reponse['date'],
		'statut' => (string) $reponse['statut'],
		'id_auteur' => (int) $reponse['id_auteur'],
		'champs' => $champs,
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_moderer_reponse_preparer(array $args, array $contexte): array {
	$id_reponse = (int) ($args['id_reponse'] ?? 0);
	$statut = (string) ($args['statut'] ?? '');
	$reponse = sql_fetsel(
		'*',
		'spip_formulaires_reponses',
		mcp_formidable_cle_reponse() . '=' . $id_reponse
	);
	if (!$reponse) {
		return [null, 'Réponse ' . $id_reponse . ' introuvable.'];
	}
	$erreur = mcp_formidable_droit_reponses((int) $reponse['id_formulaire']);
	if ($erreur) {
		return [null, $erreur];
	}
	$actuel = (string) $reponse['statut'];
	if ($actuel === 'attente') {
		return [null, 'Cette réponse est en attente de validation par courriel : '
			. 'ce statut est géré par Formidable et ne se change pas ici.'];
	}

	$libelles = [
		'publie' => 'validée',
		'prop' => 'en attente de modération',
		'refuse' => 'refusée',
		'poubelle' => 'à la corbeille',
	];

	$plan = [
		'operation' => 'statut',
		'objet' => 'formulaire',
		'id_objet' => (int) $reponse['id_formulaire'],
		'titre' => 'Passer la réponse ' . $id_reponse . ' au statut « ' . $statut . ' »',
		'champs' => [
			'statut' => [
				'libelle' => 'Statut de la réponse',
				'avant' => $actuel . ' (' . ($libelles[$actuel] ?? $actuel) . ')',
				'apres' => $statut . ' (' . ($libelles[$statut] ?? $statut) . ')',
			],
		],
		'effets' => [],
		'avertissements' => [],
		'irreversible' => false,
		'id_reponse' => $id_reponse,
		'statut_cible' => $statut,
		'autorisation' => ['faire' => 'voir', 'type' => 'formulaire', 'id' => (int) $reponse['id_formulaire']],
	];
	if ($statut === 'publie' && $actuel === 'poubelle') {
		$plan['effets'][] = 'La réponse est restaurée depuis la corbeille.';
	}
	if ($statut === 'publie') {
		$plan['effets'][] = 'La réponse sera comptée dans les dépouillements et, si le '
			. 'formulaire affiche ses réponses, visible publiquement.';
	}
	if ($statut === 'poubelle') {
		$plan['effets'][] = 'La réponse quitte les dépouillements mais reste en base.';
	}
	if ($actuel === $statut) {
		$plan['avertissements'][] = 'La réponse est déjà dans cet état.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_moderer_reponse_executer(array $plan, array $args, array $contexte): array {
	$id_reponse = (int) $plan['id_reponse'];
	$statut = (string) $plan['statut_cible'];

	// Formidable déclare ses réponses comme objet éditorial dans les versions
	// récentes : on tente l'API d'édition, et on retombe sur une mise à jour
	// directe si l'objet n'est pas déclaré.
	include_spip('action/editer_objet');
	$fait = false;
	if (mcp_objet_decrire('formulaires_reponse') || mcp_objet_decrire('reponse')) {
		$type = mcp_objet_decrire('formulaires_reponse') ? 'formulaires_reponse' : 'reponse';
		$erreur = objet_instituer($type, $id_reponse, ['statut' => $statut]);
		$fait = !$erreur;
	}
	if (!$fait) {
		sql_updateq(
			'spip_formulaires_reponses',
			['statut' => $statut],
			mcp_formidable_cle_reponse() . '=' . $id_reponse
		);
	}
	$reel = (string) sql_getfetsel(
		'statut',
		'spip_formulaires_reponses',
		mcp_formidable_cle_reponse() . '=' . $id_reponse
	);
	if ($reel !== $statut) {
		return [null, 'Le changement de statut n’a pas été appliqué.'];
	}

	return [[
		'objet' => 'formulaire',
		'id_reponse' => $id_reponse,
		'statut' => $reel,
		'message' => 'Réponse ' . $id_reponse . ' : statut « ' . $reel . ' ».',
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_exporter_reponses_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_formulaire'] ?? 0);
	$formulaire = sql_fetsel('titre', 'spip_formulaires', 'id_formulaire=' . $id);
	if (!$formulaire) {
		return [null, 'Formulaire ' . $id . ' introuvable.'];
	}
	$erreur = mcp_formidable_droit_reponses($id);
	if ($erreur) {
		return [null, $erreur];
	}
	$total = (int) sql_countsel('spip_formulaires_reponses', mcp_formidable_condition_reponses($args));
	if (!$total) {
		return [null, 'Aucune réponse ne correspond à ces critères.'];
	}

	return [[
		'operation' => 'lecture_sensible',
		'objet' => 'formulaire',
		'id_objet' => $id,
		'titre' => 'Exporter ' . $total . ' réponse(s) du formulaire « '
			. mcp_apercu_court((string) $formulaire['titre']) . ' » en CSV',
		'champs' => [
			'export' => [
				'libelle' => 'Export',
				'avant' => $total . ' réponse(s) en base',
				'apres' => 'tableau CSV complet transmis dans la conversation',
			],
		],
		'effets' => [
			'L’intégralité des valeurs saisies sortira du site, y compris les '
			. 'coordonnées des personnes si le formulaire en demande.',
		],
		'avertissements' => [
			'Export massif de données personnelles. Assurez-vous d’en avoir le droit '
			. 'et que la finalité est légitime.',
		],
		'irreversible' => false,
		'autorisation' => ['faire' => 'voir', 'type' => 'formulaire', 'id' => $id],
	], ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_exporter_reponses_executer(array $plan, array $args, array $contexte): array {
	return mcp_outil_exporter_reponses_lire($args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_exporter_reponses_lire(array $args, array $contexte): array {
	$id = (int) ($args['id_formulaire'] ?? 0);
	$erreur = mcp_formidable_droit_reponses($id);
	if ($erreur) {
		return [null, $erreur];
	}
	if (!mcp_formidable_champs_disponible()) {
		return [null, 'La table des champs de réponse n’existe pas sur ce site.'];
	}

	$separateurs = [';' => ';', ',' => ',', 'tabulation' => "\t"];
	$separateur = $separateurs[(string) ($args['separateur'] ?? ';')] ?? ';';

	$structure = mcp_formidable_aplatir(
		mcp_formidable_decoder(
			(string) sql_getfetsel('saisies', 'spip_formulaires', 'id_formulaire=' . $id)
		)
	);
	$colonnes = array_keys($structure);

	$cle = mcp_formidable_cle_reponse();
	$reponses = sql_allfetsel(
		$cle . ' AS id_reponse, date, statut, id_auteur',
		'spip_formulaires_reponses',
		mcp_formidable_condition_reponses($args),
		'',
		'date'
	);
	if (!$reponses) {
		return [null, 'Aucune réponse ne correspond à ces critères.'];
	}

	// Une seule requête pour tous les champs, plutôt qu'une par réponse.
	$ids = array_map('intval', array_column((array) $reponses, 'id_reponse'));
	$valeurs = [];
	$lignes = sql_allfetsel(
		$cle . ' AS id_reponse, nom, valeur',
		'spip_formulaires_reponses_champs',
		sql_in($cle, $ids)
	);
	foreach ((array) $lignes as $ligne) {
		$nom = (string) $ligne['nom'];
		$decode = @unserialize((string) $ligne['valeur']);
		$brute = is_array($decode) ? $decode : (string) $ligne['valeur'];
		[$lisible] = mcp_formidable_valeur_lisible($brute, (array) ($structure[$nom] ?? []));
		$valeurs[(int) $ligne['id_reponse']][$nom] = $lisible;
	}

	$entete = array_merge(
		['id_reponse', 'date', 'statut', 'auteur'],
		array_map(static fn($nom) => (string) ($structure[$nom]['label'] ?? $nom), $colonnes)
	);
	$csv = [mcp_formidable_ligne_csv($entete, $separateur)];

	foreach ((array) $reponses as $reponse) {
		$id_reponse = (int) $reponse['id_reponse'];
		$cellules = [
			(string) $id_reponse,
			(string) $reponse['date'],
			(string) $reponse['statut'],
			$reponse['id_auteur']
				? (string) sql_getfetsel('nom', 'spip_auteurs', 'id_auteur=' . (int) $reponse['id_auteur'])
				: 'anonyme',
		];
		foreach ($colonnes as $nom) {
			$cellules[] = (string) ($valeurs[$id_reponse][$nom] ?? '');
		}
		$csv[] = mcp_formidable_ligne_csv($cellules, $separateur);
	}

	$contenu = implode("\r\n", $csv);

	return [[
		'id_formulaire' => $id,
		'lignes' => count($reponses),
		'colonnes' => count($entete),
		'separateur' => $separateur === "\t" ? 'tabulation' : $separateur,
		'contenu_csv' => $contenu,
		'message' => count($reponses) . ' réponse(s) exportée(s).',
	], ''];
}

/**
 * Composer une ligne CSV.
 *
 * On échappe systématiquement les cellules, et on neutralise les valeurs que
 * les tableurs interpréteraient comme des formules.
 *
 * @param array $cellules
 * @param string $separateur
 * @return string
 */
function mcp_formidable_ligne_csv(array $cellules, string $separateur): string {
	$sortie = [];
	foreach ($cellules as $cellule) {
		$valeur = str_replace(["\r\n", "\r"], "\n", (string) $cellule);
		// Protection contre l'injection de formule dans un tableur.
		if ($valeur !== '' && in_array($valeur[0], ['=', '+', '-', '@', "\t"], true)) {
			$valeur = "'" . $valeur;
		}
		$sortie[] = '"' . str_replace('"', '""', $valeur) . '"';
	}

	return implode($separateur, $sortie);
}
