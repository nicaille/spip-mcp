<?php

/**
 * Serveur MCP — outils sur les rubriques.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Déclaration des outils sur les rubriques.
 *
 * @return array
 */
function mcp_outils_rubriques(): array {
	$ajoutes = mcp_schema_champs_ajoutes('rubrique', ['titre', 'descriptif', 'texte', 'id_parent', 'lang']);

	return [

		'lister_rubriques' => [
			'titre' => 'Lister les rubriques',
			'description' => 'Liste les rubriques du site. Sans paramètre, renvoie toute '
				. 'l’arborescence à plat ; avec « parent », seulement les filles directes '
				. '(parent=0 pour les rubriques racines).',
			'portee' => 'lecture',
			'schema' => mcp_crud_schema_listing([
				'parent' => [
					'type' => 'integer',
					'minimum' => 0,
					'description' => 'Identifiant de la rubrique parente. 0 pour les racines.',
				],
			]),
			'requis' => [],
			'lire' => 'mcp_outil_lister_rubriques',
			'idempotent' => true,
		],

		'lire_rubrique' => [
			'titre' => 'Lire une rubrique',
			'description' => 'Détaille une rubrique : titre, descriptif, texte, statut, langue, '
				. 'rubrique parente, contenus qu’elle abrite.',
			'portee' => 'lecture',
			'schema' => [
				'id_rubrique' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
			],
			'requis' => ['id_rubrique'],
			'lire' => 'mcp_outil_lire_rubrique',
			'idempotent' => true,
		],

		'creer_rubrique' => [
			'titre' => 'Créer une rubrique',
			'description' => 'Crée une rubrique, éventuellement dans une rubrique parente.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => [
				'titre' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Titre de la rubrique.'],
				'id_parent' => [
					'type' => 'integer',
					'minimum' => 0,
					'description' => 'Rubrique parente. 0 ou absent pour une rubrique racine.',
				],
				'descriptif' => ['type' => 'string', 'description' => 'Descriptif court.'],
				'texte' => ['type' => 'string', 'description' => 'Texte de présentation, raccourcis SPIP acceptés.'],
				'lang' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Code de langue.'],
			] + $ajoutes,
			'requis' => ['titre'],
			'preparer' => 'mcp_outil_creer_rubrique_preparer',
			'executer' => 'mcp_outil_creer_rubrique_executer',
		],

		'modifier_rubrique' => [
			'titre' => 'Modifier une rubrique',
			'description' => 'Modifie une rubrique. Seuls les champs fournis sont touchés.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => [
				'id_rubrique' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'titre' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Nouveau titre.'],
				'descriptif' => ['type' => 'string', 'description' => 'Nouveau descriptif.'],
				'texte' => ['type' => 'string', 'description' => 'Nouveau texte.'],
				'id_parent' => [
					'type' => 'integer',
					'minimum' => 0,
					'description' => 'Déplacer la rubrique sous une autre rubrique. '
						. 'Attention : déplace aussi tout son contenu.',
				],
			] + $ajoutes,
			'requis' => ['id_rubrique'],
			'preparer' => 'mcp_outil_modifier_rubrique_preparer',
			'executer' => 'mcp_outil_modifier_rubrique_executer',
		],

		'definir_langue_rubrique' => [
			'titre' => 'Définir la langue d’une rubrique',
			'description' => 'Affecte explicitement une langue à une rubrique, ou lui rend '
				. 'la langue héritée de sa rubrique parente.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'disponible' => 'mcp_rubriques_multilingue',
			'indisponible_motif' => 'le multilinguisme n’est pas activé sur ce site.',
			'schema' => [
				'id_rubrique' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'lang' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Code ISO : fr, en, pt_br…'],
				'heriter' => [
					'type' => 'boolean',
					'description' => 'Si vrai, la rubrique retrouve la langue héritée de son parent.',
				],
			],
			'requis' => ['id_rubrique'],
			'preparer' => 'mcp_outil_langue_rubrique_preparer',
			'executer' => 'mcp_outil_langue_rubrique_executer',
		],
	];
}

/**
 * Le multilinguisme est-il actif sur ce site ?
 *
 * @return bool
 */
function mcp_rubriques_multilingue(): bool {
	$langues = array_filter(array_map('trim', explode(',', (string) (lire_config('langues_multilingue') ?: ''))));

	return count($langues) > 1;
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_rubriques(array $args, array $contexte): array {
	return mcp_crud_lister('rubrique', $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_rubrique(array $args, array $contexte): array {
	$id = (int) ($args['id_rubrique'] ?? 0);
	[$donnees, $erreur] = mcp_crud_lire('rubrique', $id, $contexte);
	if (!$donnees) {
		return [null, $erreur];
	}

	// Contenu de la rubrique, utile pour se repérer.
	$donnees['contenu'] = [
		'sous_rubriques' => (int) sql_countsel('spip_rubriques', 'id_parent=' . $id),
		'articles' => (int) sql_countsel('spip_articles', 'id_rubrique=' . $id),
	];
	if (mcp_table_existe('spip_breves')) {
		$donnees['contenu']['breves'] = (int) sql_countsel('spip_breves', 'id_rubrique=' . $id);
	}
	$donnees['langue_choisie'] = ($donnees['champs']['langue_choisie'] ?? 'non') === 'oui'
		? 'explicite'
		: 'héritée de la rubrique parente';

	return [$donnees, ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_creer_rubrique_preparer(array $args, array $contexte): array {
	$champs = mcp_champs_demandes('rubrique', $args, ['titre', 'descriptif', 'texte', 'lang']);
	$id_parent = (int) ($args['id_parent'] ?? 0);

	[$plan, $erreur] = mcp_crud_preparer_creation('rubrique', $champs, $id_parent, $contexte);
	if (!$plan) {
		return [null, $erreur];
	}
	// SPIP crée les rubriques directement publiées : il faut le dire.
	$plan['effets'][] = 'Une rubrique est immédiatement visible publiquement dès qu’elle '
		. 'contient un contenu publié.';
	if ($id_parent) {
		$plan['champs']['id_parent'] = [
			'libelle' => 'Rubrique parente',
			'avant' => '',
			'apres' => (string) $id_parent . ' — ' . (string) mcp_crud_titre_de('rubrique', $id_parent),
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
function mcp_outil_creer_rubrique_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_creation($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_rubrique_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_rubrique'] ?? 0);
	$champs = mcp_champs_demandes('rubrique', $args, ['titre', 'descriptif', 'texte']);
	$deplacement = isset($args['id_parent']) ? (int) $args['id_parent'] : null;

	if (!$champs && $deplacement === null) {
		return [null, 'Indiquez au moins un champ à modifier.'];
	}
	if ($deplacement !== null) {
		$champs['id_parent'] = $deplacement;
	}

	[$plan, $erreur] = mcp_apercu_plan_modification('rubrique', $id, $champs);
	if (!$plan) {
		return [null, $erreur];
	}
	$plan['donnees'] = $champs;
	$plan['autorisation'] = ['faire' => 'modifier', 'type' => 'rubrique', 'id' => $id];

	if ($deplacement !== null && isset($plan['champs']['id_parent'])) {
		if ($deplacement === $id) {
			return [null, 'Une rubrique ne peut pas être sa propre parente.'];
		}
		if ($deplacement > 0 && mcp_crud_titre_de('rubrique', $deplacement) === null) {
			return [null, 'La rubrique parente ' . $deplacement . ' n’existe pas.'];
		}
		// Interdire de déplacer une rubrique dans sa propre descendance.
		if ($deplacement > 0) {
			include_spip('base/objets');
			$ascendants = objet_lister_parents('rubrique', $deplacement);
			if (is_array($ascendants) && in_array($id, array_map('intval', (array) ($ascendants['rubrique'] ?? [])), true)) {
				return [null, 'Déplacement impossible : la rubrique ' . $deplacement
					. ' est une descendante de la rubrique ' . $id . '.'];
			}
		}
		$plan['champs']['id_parent']['libelle'] = 'Rubrique parente';
		$plan['champs']['id_parent']['apres'] = $deplacement === 0
			? '0 — racine du site'
			: $deplacement . ' — ' . (string) mcp_crud_titre_de('rubrique', $deplacement);
		$sous_rubriques = (int) sql_countsel('spip_rubriques', 'id_parent=' . $id);
		$articles = (int) sql_countsel('spip_articles', 'id_rubrique=' . $id);
		$plan['effets'][] = 'Déplacement de toute la branche : ' . $sous_rubriques
			. ' sous-rubrique(s) et ' . $articles . ' article(s) changent de secteur.';
		$plan['effets'][] = 'Les adresses publiques des contenus déplacés changent si le site '
			. 'utilise des URL arborescentes ; les anciennes adresses peuvent cesser de fonctionner.';
		$plan['avertissements'][] = 'Un déplacement de rubrique affecte la navigation de tout le site.';
		$plan['irreversible'] = true;
		// SPIP exige une confirmation explicite pour déplacer un secteur
		// qui contient des brèves : l'aperçu tient lieu de confirmation.
		$plan['donnees']['confirme_deplace'] = 'oui';
		if (mcp_table_existe('spip_breves')) {
			$breves = (int) sql_countsel('spip_breves', 'id_rubrique=' . $id);
			if ($breves) {
				$plan['effets'][] = $breves . ' brève(s) suivront la rubrique dans son nouveau secteur.';
			}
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
function mcp_outil_modifier_rubrique_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_modification($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_langue_rubrique_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_rubrique'] ?? 0);
	$heriter = !empty($args['heriter']);
	$lang = trim((string) ($args['lang'] ?? ''));

	if (!$heriter && $lang === '') {
		return [null, 'Indiquez une langue, ou heriter=true pour revenir à l’héritage.'];
	}
	$ligne = sql_fetsel('titre, lang, langue_choisie, id_parent', 'spip_rubriques', 'id_rubrique=' . $id);
	if (!$ligne) {
		return [null, 'Rubrique ' . $id . ' introuvable.'];
	}
	if (!$heriter) {
		$disponibles = array_filter(array_map('trim', explode(',', (string) (lire_config('langues_multilingue') ?: ''))));
		if ($disponibles && !in_array($lang, $disponibles, true)) {
			return [null, 'La langue « ' . $lang . ' » n’est pas activée sur ce site. '
				. 'Langues disponibles : ' . implode(', ', $disponibles) . '.'];
		}
	}

	$lang_heritee = '';
	if ($heriter) {
		$lang_heritee = (string) sql_getfetsel(
			'lang',
			'spip_rubriques',
			'id_rubrique=' . (int) $ligne['id_parent']
		);
		if (!$lang_heritee) {
			$lang_heritee = (string) (lire_config('langue_site') ?: '');
		}
	}

	$plan = [
		'operation' => 'modification',
		'objet' => 'rubrique',
		'id_objet' => $id,
		'titre' => $heriter
			? 'Rendre à la rubrique ' . $id . ' la langue héritée de sa parente'
			: 'Affecter la langue « ' . $lang . ' » à la rubrique ' . $id,
		'url_objet' => mcp_apercu_url_objet('rubrique', $id),
		'champs' => [
			'lang' => [
				'libelle' => 'Langue',
				'avant' => (string) $ligne['lang'],
				'apres' => $heriter ? $lang_heritee : $lang,
			],
			'langue_choisie' => [
				'libelle' => 'Langue explicite',
				'avant' => (string) $ligne['langue_choisie'],
				'apres' => $heriter ? 'non' : 'oui',
			],
		],
		'effets' => [
			$heriter
				? 'La rubrique suivra désormais la langue de sa rubrique parente.'
				: 'Les contenus créés dans cette rubrique hériteront de cette langue.',
		],
		'avertissements' => [],
		'irreversible' => false,
		'donnees' => [
			'lang' => $heriter ? $lang_heritee : $lang,
			'langue_choisie' => $heriter ? 'non' : 'oui',
		],
		'changer_lang' => $heriter ? 'herit' : $lang,
		'autorisation' => ['faire' => 'modifier', 'type' => 'rubrique', 'id' => $id],
	];

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_langue_rubrique_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	// La langue ne figure pas dans les champs éditables : SPIP la pose par une
	// action dédiée, qui recalcule aussi les langues des rubriques filles et la
	// liste des langues utilisées sur le site.
	$instituer = charger_fonction('instituer_langue_objet', 'action', true);
	if (!$instituer) {
		return [null, 'Action instituer_langue_objet indisponible dans ce SPIP.'];
	}
	$id_parent = (int) sql_getfetsel('id_parent', 'spip_rubriques', 'id_rubrique=' . $id);
	$instituer('rubrique', $id, $id_parent, (string) $plan['changer_lang']);

	return [[
		'objet' => 'rubrique',
		'id_objet' => $id,
		'lang' => (string) $plan['donnees']['lang'],
		'message' => 'Rubrique ' . $id . ' : langue « ' . (string) $plan['donnees']['lang'] . ' ».',
	], ''];
}
