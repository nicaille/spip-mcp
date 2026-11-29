<?php

/**
 * Serveur MCP — outils de géolocalisation (plugin GIS).
 *
 * Le plugin GIS stocke les points dans `spip_gis` et les rattache à n'importe
 * quel objet par `spip_gis_liens`. Ces outils ne s'activent que si ces tables
 * existent réellement.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Le plugin GIS est-il actif ?
 *
 * @return bool
 */
function mcp_gis_disponible(): bool {
	return mcp_table_existe('spip_gis') && mcp_table_existe('spip_gis_liens');
}

/**
 * Déclaration des outils GIS.
 *
 * @return array
 */
function mcp_outils_gis(): array {
	$indisponible = 'le plugin GIS n’est pas actif sur ce site.';
	$champs_point = [
		'titre' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Libellé du point.'],
		'descriptif' => ['type' => 'string', 'description' => 'Descriptif affiché dans l’infobulle.'],
		'lat' => ['type' => 'number', 'description' => 'Latitude en degrés décimaux, entre -90 et 90.'],
		'lon' => ['type' => 'number', 'description' => 'Longitude en degrés décimaux, entre -180 et 180.'],
		'zoom' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 21, 'description' => 'Niveau de zoom par défaut.'],
		'adresse' => ['type' => 'string', 'description' => 'Adresse postale, ligne de rue.'],
		'code_postal' => ['type' => 'string', 'description' => 'Code postal.'],
		'ville' => ['type' => 'string', 'description' => 'Ville.'],
		'pays' => ['type' => 'string', 'description' => 'Pays.'],
		'region' => ['type' => 'string', 'description' => 'Région.'],
		'departement' => ['type' => 'string', 'description' => 'Département.'],
	];
	if (mcp_gis_disponible()) {
		$champs_point += mcp_schema_champs_ajoutes('gis', array_keys($champs_point));
	}

	return [

		'lister_points_gis' => [
			'titre' => 'Lister les points géolocalisés',
			'description' => 'Liste les points du plugin GIS, éventuellement ceux rattachés à '
				. 'un objet précis, ou ceux contenus dans un rectangle de coordonnées.',
			'portee' => 'lecture',
			'disponible' => 'mcp_gis_disponible',
			'indisponible_motif' => $indisponible,
			'schema' => [
				'objet' => ['type' => 'string', 'description' => 'Restreindre aux points rattachés à ce type d’objet.'],
				'id_objet' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de cet objet.'],
				'recherche' => ['type' => 'string', 'description' => 'Fragment cherché dans le titre, l’adresse et la ville.'],
				'lat_min' => ['type' => 'number', 'description' => 'Limite sud du rectangle.'],
				'lat_max' => ['type' => 'number', 'description' => 'Limite nord du rectangle.'],
				'lon_min' => ['type' => 'number', 'description' => 'Limite ouest du rectangle.'],
				'lon_max' => ['type' => 'number', 'description' => 'Limite est du rectangle.'],
				'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => _MCP_LIMITE_MAX, 'description' => 'Nombre de résultats.'],
				'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Décalage.'],
			],
			'requis' => [],
			'lire' => 'mcp_outil_lister_points_gis',
			'idempotent' => true,
		],

		'lire_point_gis' => [
			'titre' => 'Lire un point géolocalisé',
			'description' => 'Détaille un point : coordonnées, adresse et objets qu’il localise.',
			'portee' => 'lecture',
			'disponible' => 'mcp_gis_disponible',
			'indisponible_motif' => $indisponible,
			'schema' => [
				'id_gis' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant du point.'],
			],
			'requis' => ['id_gis'],
			'lire' => 'mcp_outil_lire_point_gis',
			'idempotent' => true,
		],

		'geolocaliser_objet' => [
			'titre' => 'Géolocaliser un objet',
			'description' => 'Crée un point géolocalisé et le rattache à un objet : article, '
				. 'rubrique, événement, ou tout autre type détecté sur le site.',
			'portee' => 'ecriture',
			'disponible' => 'mcp_gis_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => array_merge([
				'objet' => ['type' => 'string', 'description' => 'Type de l’objet à localiser.'],
				'id_objet' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de l’objet.'],
			], $champs_point),
			'requis' => ['objet', 'id_objet', 'lat', 'lon'],
			'preparer' => 'mcp_outil_geolocaliser_preparer',
			'executer' => 'mcp_outil_geolocaliser_executer',
		],

		'modifier_point_gis' => [
			'titre' => 'Modifier un point géolocalisé',
			'description' => 'Modifie les coordonnées ou l’adresse d’un point existant. '
				. 'Tous les objets rattachés à ce point bougent avec lui.',
			'portee' => 'ecriture',
			'disponible' => 'mcp_gis_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => array_merge([
				'id_gis' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant du point.'],
			], $champs_point),
			'requis' => ['id_gis'],
			'preparer' => 'mcp_outil_modifier_point_gis_preparer',
			'executer' => 'mcp_outil_modifier_point_gis_executer',
		],

		'delier_point_gis' => [
			'titre' => 'Délier un point d’un objet',
			'description' => 'Détache un point géolocalisé d’un objet. Le point reste en base '
				. 'et conserve ses autres rattachements.',
			'portee' => 'ecriture',
			'disponible' => 'mcp_gis_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => [
				'id_gis' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant du point.'],
				'objet' => ['type' => 'string', 'description' => 'Type de l’objet.'],
				'id_objet' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de l’objet.'],
			],
			'requis' => ['id_gis', 'objet', 'id_objet'],
			'preparer' => 'mcp_outil_delier_gis_preparer',
			'executer' => 'mcp_outil_delier_gis_executer',
		],
	];
}

/**
 * Colonnes réellement présentes dans spip_gis.
 *
 * Le schéma du plugin a varié selon les versions : on n'écrit que dans ce qui
 * existe vraiment.
 *
 * @return array
 */
function mcp_gis_colonnes(): array {
	static $colonnes = null;
	if ($colonnes !== null) {
		return $colonnes;
	}
	$trouver_table = charger_fonction('trouver_table', 'base');
	$desc = $trouver_table('spip_gis');

	return $colonnes = array_keys((array) ($desc['field'] ?? []));
}

/**
 * Valider un couple de coordonnées.
 *
 * @param mixed $lat
 * @param mixed $lon
 * @return string Message d'erreur, ou chaîne vide.
 */
function mcp_gis_valider_coordonnees($lat, $lon): string {
	if ($lat === null || $lon === null) {
		return '';
	}
	$lat = (float) $lat;
	$lon = (float) $lon;
	if ($lat < -90 || $lat > 90) {
		return 'La latitude doit être comprise entre -90 et 90 (reçu : ' . $lat . ').';
	}
	if ($lon < -180 || $lon > 180) {
		return 'La longitude doit être comprise entre -180 et 180 (reçu : ' . $lon . ').';
	}
	if ($lat === 0.0 && $lon === 0.0) {
		return 'Les coordonnées 0,0 désignent un point au large du golfe de Guinée : '
			. 'c’est presque toujours le signe d’un géocodage manqué.';
	}

	return '';
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_points_gis(array $args, array $contexte): array {
	$where = [];
	$depuis = 'spip_gis AS g';

	if (!empty($args['objet']) && !empty($args['id_objet'])) {
		$type = mcp_objet_type_normaliser((string) $args['objet']);
		if (!$type) {
			return [null, 'Type d’objet inconnu : ' . (string) $args['objet'] . '.'];
		}
		$depuis = 'spip_gis AS g JOIN spip_gis_liens AS l ON l.id_gis=g.id_gis';
		$where[] = 'l.objet=' . sql_quote($type);
		$where[] = 'l.id_objet=' . (int) $args['id_objet'];
	}
	if (!empty($args['recherche'])) {
		$motif = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $args['recherche']) . '%';
		$ou = ['g.titre LIKE ' . sql_quote($motif)];
		foreach (['adresse', 'ville'] as $champ) {
			if (in_array($champ, mcp_gis_colonnes(), true)) {
				$ou[] = 'g.' . $champ . ' LIKE ' . sql_quote($motif);
			}
		}
		$where[] = '(' . implode(' OR ', $ou) . ')';
	}
	foreach ([
		'lat_min' => 'g.lat>=',
		'lat_max' => 'g.lat<=',
		'lon_min' => 'g.lon>=',
		'lon_max' => 'g.lon<=',
	] as $arg => $operateur) {
		if (isset($args[$arg])) {
			$where[] = $operateur . (float) $args[$arg];
		}
	}

	$limite = min(max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)), (int) _MCP_LIMITE_MAX);
	$offset = max(0, (int) ($args['offset'] ?? 0));
	$condition = $where ? implode(' AND ', $where) : '';

	$total = (int) sql_countsel($depuis, $condition);
	$lignes = sql_allfetsel('g.*', $depuis, $condition, 'g.id_gis', 'g.titre', $offset . ',' . $limite);

	$resultats = [];
	foreach ((array) $lignes as $ligne) {
		$resultats[] = [
			'id_gis' => (int) $ligne['id_gis'],
			'titre' => mcp_crud_titre_lisible((string) ($ligne['titre'] ?? '')),
			'lat' => (float) ($ligne['lat'] ?? 0),
			'lon' => (float) ($ligne['lon'] ?? 0),
			'adresse' => (string) ($ligne['adresse'] ?? ''),
			'ville' => (string) ($ligne['ville'] ?? ''),
			'pays' => (string) ($ligne['pays'] ?? ''),
			'rattachements' => (int) sql_countsel('spip_gis_liens', 'id_gis=' . (int) $ligne['id_gis']),
		];
	}

	return [[
		'total' => $total,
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
function mcp_outil_lire_point_gis(array $args, array $contexte): array {
	$id = (int) ($args['id_gis'] ?? 0);
	$ligne = sql_fetsel('*', 'spip_gis', 'id_gis=' . $id);
	if (!$ligne) {
		return [null, 'Point GIS ' . $id . ' introuvable.'];
	}
	$liens = sql_allfetsel('objet, id_objet', 'spip_gis_liens', 'id_gis=' . $id);
	$rattachements = [];
	foreach ((array) $liens as $lien) {
		$rattachements[] = [
			'objet' => (string) $lien['objet'],
			'id_objet' => (int) $lien['id_objet'],
			'titre' => mcp_crud_titre_de((string) $lien['objet'], (int) $lien['id_objet']),
		];
	}

	return [[
		'id_gis' => $id,
		'champs' => $ligne,
		'rattachements' => $rattachements,
	], ''];
}

/**
 * Champs GIS retenus parmi les arguments.
 *
 * @param array $args
 * @return array
 */
function mcp_gis_champs(array $args): array {
	$possibles = ['titre', 'descriptif', 'lat', 'lon', 'zoom', 'adresse', 'code_postal', 'ville', 'pays', 'region', 'departement'];
	// Plus les colonnes que ce site a ajoutées aux points.
	$possibles = array_merge($possibles, array_keys(mcp_schema_champs_ajoutes('gis', $possibles)));
	$colonnes = mcp_gis_colonnes();
	$champs = [];
	foreach ($possibles as $nom) {
		if (isset($args[$nom]) && in_array($nom, $colonnes, true)) {
			$champs[$nom] = in_array($nom, ['lat', 'lon'], true)
				? (float) $args[$nom]
				: ($nom === 'zoom' ? (int) $args[$nom] : (string) $args[$nom]);
		}
	}

	return $champs;
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_geolocaliser_preparer(array $args, array $contexte): array {
	$type = mcp_objet_type_normaliser((string) ($args['objet'] ?? ''));
	if (!$type) {
		return [null, 'Type d’objet inconnu : ' . (string) ($args['objet'] ?? '') . '.'];
	}
	$id_objet = (int) ($args['id_objet'] ?? 0);
	$titre_objet = mcp_crud_titre_de($type, $id_objet);
	if ($titre_objet === null) {
		return [null, 'L’objet ' . $type . ' ' . $id_objet . ' n’existe pas.'];
	}
	$probleme = mcp_gis_valider_coordonnees($args['lat'] ?? null, $args['lon'] ?? null);
	if ($probleme) {
		return [null, $probleme];
	}

	$champs = mcp_gis_champs($args);
	if (empty($champs['titre'])) {
		$champs['titre'] = (string) $titre_objet;
	}

	$existants = (int) sql_countsel(
		'spip_gis_liens',
		'objet=' . sql_quote($type) . ' AND id_objet=' . $id_objet
	);

	$plan = [
		'operation' => 'creation',
		'objet' => 'gis',
		'id_objet' => 0,
		'titre' => 'Géolocaliser ' . $type . ' ' . $id_objet . ' « '
			. mcp_apercu_court((string) $titre_objet) . ' » à '
			. (float) ($args['lat'] ?? 0) . ', ' . (float) ($args['lon'] ?? 0),
		'url_objet' => mcp_apercu_url_objet($type, $id_objet),
		'champs' => [],
		'effets' => [
			'Un point est créé dans la base GIS et rattaché à cet objet.',
			'L’objet apparaîtra sur les cartes du site qui affichent ce type de contenu.',
		],
		'avertissements' => $existants
			? [$existants . ' point(s) sont déjà rattachés à cet objet : celui-ci s’ajoutera.']
			: [],
		'irreversible' => false,
		'donnees' => $champs,
		'rattachement' => ['objet' => $type, 'id_objet' => $id_objet],
		// GIS délègue : associergis vérifie qu'on peut modifier l'objet visé.
		'autorisation' => ['faire' => 'associergis', 'type' => $type, 'id' => $id_objet],
	];
	foreach ($champs as $nom => $valeur) {
		$plan['champs'][$nom] = [
			'libelle' => ucfirst(str_replace('_', ' ', (string) $nom)),
			'avant' => '',
			'apres' => (string) $valeur,
		];
	}

	// Le plugin GIS n'affiche la carte que pour les types qu'il a déclarés
	// géolocalisables : hors de cette liste, le point existerait sans se voir.
	$declares = (array) lire_config('gis/gis_objets', []);
	if (!in_array(table_objet_sql($type), $declares, true)) {
		$plan['avertissements'][] = 'Les objets de type « ' . $type . ' » ne sont pas déclarés '
			. 'géolocalisables dans la configuration du plugin GIS : le point sera créé et lié, '
			. 'mais n’apparaîtra ni dans l’interface de saisie ni sur les cartes qui s’appuient '
			. 'sur ce réglage.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_geolocaliser_executer(array $plan, array $args, array $contexte): array {
	$champs = (array) $plan['donnees'];
	$rattachement = (array) $plan['rattachement'];

	// Le plugin GIS déclare spip_gis comme objet éditorial : on passe par
	// l'API d'édition quand c'est possible, pour déclencher ses pipelines.
	include_spip('action/editer_objet');
	$id_gis = objet_inserer('gis', null, $champs);
	if (!$id_gis) {
		// Repli : insertion directe si GIS n'expose pas d'objet éditable.
		// La table n'a pas forcément de colonne `maj` : on ne la pose que si
		// elle existe réellement, sinon l'insertion échouerait en silence.
		$direct = $champs;
		if (in_array('maj', mcp_gis_colonnes(), true)) {
			$direct['maj'] = date('Y-m-d H:i:s');
		}
		$id_gis = sql_insertq('spip_gis', $direct);
	} else {
		objet_modifier('gis', (int) $id_gis, $champs);
	}
	if (!$id_gis) {
		return [null, 'Création du point GIS impossible.'];
	}
	$id_gis = (int) $id_gis;

	sql_insertq('spip_gis_liens', [
		'id_gis' => $id_gis,
		'objet' => (string) $rattachement['objet'],
		'id_objet' => (int) $rattachement['id_objet'],
	]);

	return [[
		'objet' => 'gis',
		'id_objet' => $id_gis,
		'id_gis' => $id_gis,
		'lat' => (float) ($champs['lat'] ?? 0),
		'lon' => (float) ($champs['lon'] ?? 0),
		'message' => 'Point GIS ' . $id_gis . ' créé et rattaché à '
			. (string) $rattachement['objet'] . ' ' . (int) $rattachement['id_objet'] . '.',
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_point_gis_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_gis'] ?? 0);
	$ligne = sql_fetsel('*', 'spip_gis', 'id_gis=' . $id);
	if (!$ligne) {
		return [null, 'Point GIS ' . $id . ' introuvable.'];
	}
	$probleme = mcp_gis_valider_coordonnees($args['lat'] ?? null, $args['lon'] ?? null);
	if ($probleme) {
		return [null, $probleme];
	}
	$champs = mcp_gis_champs($args);
	if (!$champs) {
		return [null, 'Indiquez au moins un champ à modifier.'];
	}

	$plan = [
		'operation' => 'modification',
		'objet' => 'gis',
		'id_objet' => $id,
		'titre' => 'Modifier le point GIS ' . $id . ' « '
			. mcp_apercu_court((string) ($ligne['titre'] ?? '')) . ' »',
		'champs' => [],
		'effets' => [],
		'avertissements' => [],
		'irreversible' => false,
		'donnees' => $champs,
		'autorisation' => ['faire' => 'modifier', 'type' => 'gis', 'id' => $id],
	];
	foreach ($champs as $nom => $valeur) {
		$avant = (string) ($ligne[$nom] ?? '');
		if ($avant === (string) $valeur) {
			continue;
		}
		$plan['champs'][$nom] = [
			'libelle' => ucfirst(str_replace('_', ' ', (string) $nom)),
			'avant' => $avant,
			'apres' => (string) $valeur,
		];
	}
	if (!$plan['champs']) {
		$plan['avertissements'][] = 'Aucune valeur ne change : l’exécution serait sans effet.';
	}

	$rattachements = (int) sql_countsel('spip_gis_liens', 'id_gis=' . $id);
	if ($rattachements > 1 && (isset($champs['lat']) || isset($champs['lon']))) {
		$plan['avertissements'][] = 'Ce point localise ' . $rattachements . ' objets : '
			. 'ils se déplaceront tous ensemble.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_point_gis_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	$champs = (array) $plan['donnees'];

	include_spip('action/editer_objet');
	$erreur = objet_modifier('gis', $id, $champs);
	if ($erreur) {
		// Repli : écriture directe si GIS n'expose pas de champs éditables.
		$direct = $champs;
		if (in_array('maj', mcp_gis_colonnes(), true)) {
			$direct['maj'] = date('Y-m-d H:i:s');
		}
		sql_updateq('spip_gis', $direct, 'id_gis=' . $id);
	}

	return [[
		'objet' => 'gis',
		'id_objet' => $id,
		'id_gis' => $id,
		'message' => 'Point GIS ' . $id . ' modifié.',
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_delier_gis_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_gis'] ?? 0);
	$type = mcp_objet_type_normaliser((string) ($args['objet'] ?? ''));
	if (!$type) {
		return [null, 'Type d’objet inconnu : ' . (string) ($args['objet'] ?? '') . '.'];
	}
	$id_objet = (int) ($args['id_objet'] ?? 0);

	$existe = (int) sql_countsel(
		'spip_gis_liens',
		'id_gis=' . $id . ' AND objet=' . sql_quote($type) . ' AND id_objet=' . $id_objet
	);
	if (!$existe) {
		return [null, 'Ce point n’est pas rattaché à ' . $type . ' ' . $id_objet . '.'];
	}
	$autres = (int) sql_countsel('spip_gis_liens', 'id_gis=' . $id) - 1;

	return [[
		'operation' => 'liaison',
		'objet' => $type,
		'id_objet' => $id_objet,
		'titre' => 'Délier le point GIS ' . $id . ' de ' . $type . ' ' . $id_objet,
		'url_objet' => mcp_apercu_url_objet($type, $id_objet),
		'champs' => [
			'rattachement' => [
				'libelle' => 'Rattachement',
				'avant' => 'localisé par le point ' . $id,
				'apres' => 'non localisé par ce point',
			],
		],
		'effets' => [
			'L’objet disparaît des cartes qui s’appuyaient sur ce point.',
			$autres > 0
				? 'Le point reste rattaché à ' . $autres . ' autre(s) objet(s).'
				: 'Le point ne localisera plus aucun objet, mais reste en base.',
		],
		'avertissements' => [],
		'irreversible' => false,
		'liaison' => ['id_gis' => $id, 'objet' => $type, 'id_objet' => $id_objet],
		// GIS a son autorisation propre, qui gère aussi le cas de l'objet disparu.
		'autorisation' => [
			'faire' => 'gis_delier',
			'type' => 'gis',
			'id' => $id,
			'options' => ['objet' => $type, 'id_objet' => $id_objet],
		],
	], ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_delier_gis_executer(array $plan, array $args, array $contexte): array {
	$l = (array) $plan['liaison'];
	sql_delete(
		'spip_gis_liens',
		'id_gis=' . (int) $l['id_gis']
		. ' AND objet=' . sql_quote((string) $l['objet'])
		. ' AND id_objet=' . (int) $l['id_objet']
	);

	return [[
		'objet' => (string) $l['objet'],
		'id_objet' => (int) $l['id_objet'],
		'id_gis' => (int) $l['id_gis'],
		'message' => 'Point GIS ' . (int) $l['id_gis'] . ' délié.',
	], ''];
}
