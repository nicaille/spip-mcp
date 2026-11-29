<?php

/**
 * Serveur MCP — outils de socle.
 *
 * Identité, description du site, découverte des objets éditoriaux et
 * recherche transversale. C'est par ces outils qu'un assistant apprend ce
 * que ce site-là sait faire, avant d'écrire quoi que ce soit.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_objets');
include_spip('inc/mcp_crud');

/**
 * Déclaration des outils de socle.
 *
 * @return array
 */
function mcp_outils_socle(): array {
	return [

		'whoami' => [
			'titre' => 'Qui suis-je ?',
			'description' => 'Renvoie le compte SPIP au nom duquel ce connecteur agit, '
				. 'son statut, ses droits effectifs et la portée de la clé utilisée. '
				. 'À appeler en début de session pour savoir ce qui est permis.',
			'portee' => 'lecture',
			'schema' => [],
			'requis' => [],
			'lire' => 'mcp_outil_whoami',
			'idempotent' => true,
		],

		'site_decrire' => [
			'titre' => 'Décrire le site',
			'description' => 'Version de SPIP, nom et adresse du site, langues activées, '
				. 'réglages de multilinguisme, plugins actifs. Permet de savoir quelles '
				. 'fonctionnalités sont réellement disponibles ici.',
			'portee' => 'lecture',
			'schema' => [],
			'requis' => [],
			'lire' => 'mcp_outil_site_decrire',
			'idempotent' => true,
		],

		'lister_types_objets' => [
			'titre' => 'Lister les types de contenus',
			'description' => 'Inventaire des objets éditoriaux réellement déclarés sur ce site, '
				. 'cœur de SPIP et plugins confondus : articles, rubriques, mais aussi tout type '
				. 'propre à ce site (événements, produits, fiches…). Donne pour chacun ses statuts, '
				. 'ses parentés, ses capacités et le nombre d’enregistrements. '
				. 'À appeler avant de manipuler un type que vous ne connaissez pas.',
			'portee' => 'lecture',
			'schema' => [],
			'requis' => [],
			'lire' => 'mcp_outil_lister_types_objets',
			'idempotent' => true,
		],

		'decrire_objet' => [
			'titre' => 'Décrire un type de contenu',
			'description' => 'Schéma complet d’un type d’objet : tous ses champs avec leur type, '
				. 'lesquels sont modifiables, les statuts possibles, les relations, les champs '
				. 'extras ajoutés par le site. Indispensable avant toute écriture dans un type '
				. 'non standard.',
			'portee' => 'lecture',
			'schema' => [
				'type' => [
					'type' => 'string',
					'description' => 'Type d’objet, tel que renvoyé par `lister_types_objets` '
						. '(« article », « rubrique », « evenement »…).',
				],
			],
			'requis' => ['type'],
			'lire' => 'mcp_outil_decrire_objet',
			'idempotent' => true,
		],

		'rechercher' => [
			'titre' => 'Rechercher dans le site',
			'description' => 'Recherche transversale, confiée au moteur de recherche de SPIP, '
				. 'sur tous les types de contenus ou sur une sélection. Renvoie les objets '
				. 'trouvés avec leur score de pertinence.',
			'portee' => 'lecture',
			'schema' => [
				'termes' => [
					'type' => 'string',
					'description' => 'Ce que l’on cherche.',
				],
				'types' => [
					'type' => 'string',
					'description' => 'Restreindre à certains types, séparés par des virgules. '
						. 'Par défaut : tous les types indexables.',
				],
				'limite' => [
					'type' => 'integer',
					'minimum' => 1,
					'maximum' => _MCP_LIMITE_MAX,
					'description' => 'Nombre de résultats par type.',
				],
			],
			'requis' => ['termes'],
			'lire' => 'mcp_outil_rechercher',
			'idempotent' => true,
		],

		'journal_mcp' => [
			'titre' => 'Consulter le journal du connecteur',
			'description' => 'Dernières opérations passées par ce connecteur : aperçus demandés, '
				. 'exécutions, refus. Chacun ne voit que ses propres entrées, sauf les '
				. 'administrateurs qui voient tout.',
			'portee' => 'lecture',
			'schema' => [
				'limite' => [
					'type' => 'integer',
					'minimum' => 1,
					'maximum' => 100,
					'description' => 'Nombre d’entrées.',
				],
				'phase' => [
					'type' => 'string',
					'enum' => ['apercu', 'execution', 'refus', 'erreur', 'lecture'],
					'description' => 'Filtrer sur une phase.',
				],
			],
			'requis' => [],
			'lire' => 'mcp_outil_journal',
			'idempotent' => true,
		],
	];
}

/**
 * Outil `whoami`.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_whoami(array $args, array $contexte): array {
	$auteur = (array) $contexte['auteur'];
	include_spip('inc/autoriser');

	$statuts_lisibles = [
		'0minirezo' => 'administrateur',
		'1comite' => 'rédacteur',
		'5poubelle' => 'supprimé',
		'6forum' => 'visiteur',
		'nouveau' => 'inscription en attente',
	];
	$statut = (string) ($auteur['statut'] ?? '');

	$cle = [];
	if (!empty($contexte['id_cle'])) {
		$ligne = sql_fetsel(
			'libelle, date, date_derniere, appels',
			'spip_mcp_cles',
			'id_cle=' . (int) $contexte['id_cle']
		);
		if ($ligne) {
			$cle = [
				'libelle' => (string) $ligne['libelle'],
				'creee_le' => (string) $ligne['date'],
				'derniere_utilisation' => (string) $ligne['date_derniere'],
				'appels' => (int) $ligne['appels'],
			];
		}
	}

	$restreint = $GLOBALS['visiteur_session']['restreint'] ?? null;

	return [[
		'id_auteur' => (int) ($auteur['id_auteur'] ?? 0),
		'nom' => (string) ($auteur['nom'] ?? ''),
		'login' => (string) ($auteur['login'] ?? ''),
		'statut' => $statut,
		'statut_lisible' => $statuts_lisibles[$statut] ?? $statut,
		'webmestre' => ($auteur['webmestre'] ?? 'non') === 'oui',
		'langue' => (string) ($auteur['lang'] ?? ''),
		'droits_effectifs' => [
			'creer_un_article' => autoriser('creer', 'article'),
			// Le droit de publier s'évalue rubrique par rubrique : on interroge donc
			// « publierdans » et non « instituer » sur un article inexistant.
			'publier' => autoriser('publierdans', 'rubrique', 0),
			'creer_une_rubrique' => autoriser('creer', 'rubrique'),
			'televerser_des_documents' => autoriser('televerser', 'document'),
			'administrer_le_site' => autoriser('configurer'),
		],
		'rubriques_restreintes' => is_array($restreint) && $restreint ? array_values($restreint) : null,
		'portee_de_la_cle' => (array) $contexte['portee'],
		'authentification' => (string) $contexte['source'],
		'cle' => $cle ?: null,
		'rappel' => 'Toute écriture passera par un aperçu à présenter à la personne avant exécution.',
	], ''];
}

/**
 * Outil `site_decrire`.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_site_decrire(array $args, array $contexte): array {
	$version_spip = defined('_SPIP_VERSION_ID') ? (string) _SPIP_VERSION_ID : '';
	$branche = (string) ($GLOBALS['spip_version_branche'] ?? '');

	$langues = array_filter(array_map('trim', explode(',', (string) (lire_config('langues_multilingue') ?: ''))));
	$objets_multi = array_filter(array_map('trim', explode(',', (string) (lire_config('multi_objets') ?: ''))));

	return [[
		'nom_site' => (string) (lire_config('nom_site') ?: ''),
		'slogan' => (string) (lire_config('slogan_site') ?: ''),
		'descriptif' => (string) (lire_config('descriptif_site') ?: ''),
		'adresse' => mcp_url_site(),
		'spip' => [
			'branche' => $branche,
			'version_id' => $version_spip,
			'php' => PHP_VERSION,
		],
		'langues' => [
			'langue_du_site' => (string) (lire_config('langue_site') ?: ''),
			'langues_activees' => $langues,
			'multilinguisme_actif' => count($langues) > 1,
			'objets_traduisibles' => $objets_multi,
		],
		'reglages_editoriaux' => [
			'articles_post_dates' => (string) (lire_config('post_dates') ?: ''),
			'documents_dans_les_articles' => (string) (lire_config('documents_article') ?: ''),
			'mots_cles_actifs' => (string) (lire_config('articles_mots') ?: ''),
		],
		'plugins_actifs' => mcp_plugins_actifs(),
		'serveur_mcp' => [
			'version' => _MCP_VERSION,
			'protocoles' => mcp_protocoles(),
			'validation' => (string) lire_config('mcp/validation', 'irreversible'),
			'apercu_obligatoire' => true,
		],
	], ''];
}

/**
 * Outil `lister_types_objets`.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_types_objets(array $args, array $contexte): array {
	$inventaire = mcp_objets_inventaire();

	return [[
		'nombre_de_types' => count($inventaire),
		'types' => $inventaire,
		'note' => 'Ces types sont détectés sur ce site précis. Appelez `decrire_objet` '
			. 'pour obtenir le schéma d’un type avant d’y écrire. Les types marqués '
			. '« modifiable: false » ne sont accessibles qu’en lecture.',
	], ''];
}

/**
 * Outil `decrire_objet`.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_decrire_objet(array $args, array $contexte): array {
	$demande = (string) ($args['type'] ?? '');
	$type = mcp_objet_type_normaliser($demande);
	if (!$type) {
		$connus = array_keys(mcp_objets_detecter());

		return [null, 'Type inconnu : « ' . $demande . ' ». Types disponibles sur ce site : '
			. implode(', ', $connus) . '.'];
	}
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [null, 'Type inconnu : ' . $demande . '.'];
	}

	$extras = [];
	foreach (mcp_champs_extras($type) as $nom => $saisie) {
		$extras[$nom] = [
			'libelle' => (string) ($saisie['options']['label'] ?? $nom),
			'saisie' => (string) ($saisie['saisie'] ?? ''),
			'explication' => (string) ($saisie['options']['explication'] ?? ''),
			'obligatoire' => !empty($saisie['options']['obligatoire']),
		];
	}

	include_spip('inc/autoriser');
	$description = $objet;
	$description['champs_extras'] = $extras;
	$description['mes_droits'] = [
		'creer' => autoriser('creer', $type),
		'modifier' => autoriser('modifier', $type),
		'publier' => $objet['champ_statut']
			? autoriser('instituer', $type, 0, null, ['statut' => 'publie'])
			: null,
		'supprimer' => autoriser('supprimer', $type),
	];
	$notes = [];
	if (!$objet['modifiable']) {
		$notes[] = 'Ce type n’est pas modifiable par le connecteur : le plugin qui le '
			. 'déclare n’expose aucun champ éditable et la base n’ajoute rien. Lecture seule.';
	}
	if (!empty($objet['champs_hors_declaration'])) {
		$notes[] = 'Champs présents en base mais absents de la déclaration du plugin : '
			. implode(', ', $objet['champs_hors_declaration'])
			. '. C’est la signature de champs ajoutés à ce site, le plus souvent avec '
			. 'Champs Extras. Ils sont lisibles et modifiables comme les autres.';
	}
	if (!empty($objet['champs_declares_absents'])) {
		$notes[] = 'Champs déclarés par le plugin mais absents de la base : '
			. implode(', ', $objet['champs_declares_absents'])
			. '. Son installation n’est probablement pas terminée ; écrire dans ces '
			. 'champs échouerait, le connecteur ne les propose donc pas.';
	}
	if (!$objet['table_installee']) {
		$notes[] = 'La table ' . $objet['table_sql'] . ' n’existe pas encore en base : '
			. 'les champs décrits ici viennent de la seule déclaration du plugin.';
	}
	if ($notes) {
		$description['notes'] = $notes;
	}

	return [$description, ''];
}

/**
 * Outil `rechercher`.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_rechercher(array $args, array $contexte): array {
	$termes = trim((string) ($args['termes'] ?? ''));
	if (mb_strlen($termes) < 2) {
		return [null, 'Donnez au moins deux caractères à chercher.'];
	}
	$limite = min(max(1, (int) ($args['limite'] ?? 10)), (int) _MCP_LIMITE_MAX);

	include_spip('inc/rechercher');

	// Attention à la forme attendue par `recherche_en_base()` : un tableau y est
	// pris pour une carte « type => champs indexés », pas pour une liste de
	// noms. La forme chaîne, elle, est résolue par SPIP contre
	// `liste_des_champs()`, qui est indexée par type d'objet — et non par nom
	// de table SQL. On passe donc une chaîne de types.
	$indexables = array_keys((array) liste_des_champs());
	$tables = null;
	if (!empty($args['types'])) {
		$demandes = array_filter(array_map('trim', explode(',', (string) $args['types'])));
		$types = [];
		$hors_index = [];
		$inconnus = [];
		foreach ($demandes as $demande) {
			$type = mcp_objet_type_normaliser($demande);
			if (!$type) {
				$inconnus[] = $demande;
				continue;
			}
			if (in_array($type, $indexables, true)) {
				$types[] = $type;
			} else {
				$hors_index[] = $type;
			}
		}
		if (!$types) {
			$motifs = [];
			if ($inconnus) {
				$motifs[] = 'types inconnus sur ce site : ' . implode(', ', $inconnus);
			}
			if ($hors_index) {
				$motifs[] = 'types sans champ indexé pour la recherche : '
					. implode(', ', $hors_index);
			}

			return [null, 'Recherche impossible — ' . implode(' ; ', $motifs)
				. '. Appelez `lister_types_objets` pour les types disponibles, ou '
				. '`lister_objets` avec son paramètre « recherche », qui cherche '
				. 'directement en base et couvre tous les types.'];
		}
		$tables = implode(',', $types);
	}

	$brut = recherche_en_base($termes, $tables, ['score' => true, 'champs' => true]);

	$resultats = [];
	foreach ((array) $brut as $cle => $trouves) {
		// Les clés renvoyées sont des types d'objet, pas des noms de table.
		$type = mcp_objet_type_normaliser((string) $cle);
		$objet = $type ? mcp_objet_decrire($type) : null;
		if (!$objet) {
			continue;
		}
		$lignes = [];
		$compte = 0;
		foreach ((array) $trouves as $id => $info) {
			if ($compte >= $limite) {
				break;
			}
			$titre = mcp_crud_titre_de((string) $type, (int) $id);
			$lignes[] = [
				$objet['cle_primaire'] => (int) $id,
				'titre' => $titre,
				'score' => (int) ($info['score'] ?? 0),
				'champs_concernes' => array_keys((array) ($info['champs'] ?? [])),
				'url' => mcp_apercu_url_objet((string) $type, (int) $id),
			];
			$compte++;
		}
		if ($lignes) {
			$resultats[(string) $type] = [
				'libelle' => $objet['libelle_pluriel'],
				'total' => count((array) $trouves),
				'resultats' => $lignes,
			];
		}
	}

	$retour = [
		'termes' => $termes,
		'types_trouves' => array_keys($resultats),
		'par_type' => $resultats,
	];
	if (!$resultats) {
		$retour['note'] = 'Aucun résultat. Seuls les types qui déclarent des champs '
			. 'indexés sont couverts par cette recherche : '
			. implode(', ', $indexables) . '. Pour les autres, ou pour chercher dans un '
			. 'champ ajouté au site, employez `lister_objets` avec son paramètre « recherche ».';
	}

	return [$retour, ''];
}

/**
 * Outil `journal_mcp`.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_journal(array $args, array $contexte): array {
	include_spip('inc/autoriser');
	$limite = min(max(1, (int) ($args['limite'] ?? 20)), 100);

	$where = [];
	if (!autoriser('webmestre') && !autoriser('configurer')) {
		$where[] = 'id_auteur=' . (int) $contexte['id_auteur'];
	}
	if (!empty($args['phase'])) {
		$where[] = 'phase=' . sql_quote((string) $args['phase']);
	}

	$lignes = sql_allfetsel(
		'date, outil, phase, objet, id_objet, resultat, succes, duree, id_auteur',
		'spip_mcp_journal',
		$where ? implode(' AND ', $where) : '',
		'',
		'date DESC',
		'0,' . $limite
	);

	return [[
		'entrees' => $lignes,
		'portee' => $where && str_contains(implode(' ', $where), 'id_auteur')
			? 'vos propres opérations'
			: 'toutes les opérations du site',
	], ''];
}
