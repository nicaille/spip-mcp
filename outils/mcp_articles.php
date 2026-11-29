<?php

/**
 * Serveur MCP — outils sur les articles.
 *
 * Le workflow éditorial de SPIP est respecté à la lettre : un article naît en
 * brouillon, passe éventuellement par la proposition, et n'est publié que par
 * un compte qui en a le droit dans sa rubrique.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Déclaration des outils sur les articles.
 *
 * @return array
 */
function mcp_outils_articles(): array {
	$champs_texte = [
		'titre' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Titre.'],
		'surtitre' => ['type' => 'string', 'description' => 'Surtitre.'],
		'soustitre' => ['type' => 'string', 'description' => 'Sous-titre.'],
		'descriptif' => ['type' => 'string', 'description' => 'Descriptif, souvent utilisé comme résumé et comme métadonnée.'],
		'chapo' => ['type' => 'string', 'description' => 'Chapeau, introduction mise en avant.'],
		'texte' => ['type' => 'string', 'description' => 'Corps de l’article. Raccourcis typographiques SPIP acceptés.'],
		'ps' => ['type' => 'string', 'description' => 'Post-scriptum.'],
		'nom_site' => ['type' => 'string', 'description' => 'Nom du site référencé, pour un article de type lien.'],
		'url_site' => ['type' => 'string', 'description' => 'Adresse du site référencé.'],
	];
	// Les champs que ce site a ajoutés aux articles, par exemple avec Champs
	// Extras, rejoignent le schéma des outils dédiés.
	$champs_texte += mcp_schema_champs_ajoutes('article', array_keys($champs_texte));
	$champs_article = array_keys($champs_texte);

	return [

		'lister_articles' => [
			'titre' => 'Lister les articles',
			'description' => 'Liste les articles, avec filtres par rubrique, statut, langue et '
				. 'recherche textuelle. Renvoie des résumés : utilisez `lire_article` pour le détail.',
			'portee' => 'lecture',
			'schema' => mcp_crud_schema_listing([
				'id_rubrique' => [
					'type' => 'integer',
					'minimum' => 0,
					'description' => 'Restreindre à une rubrique.',
				],
			]),
			'requis' => [],
			'lire' => 'mcp_outil_lister_articles',
			'idempotent' => true,
		],

		'lire_article' => [
			'titre' => 'Lire un article',
			'description' => 'Détaille un article : tous ses champs, ses auteurs, ses mots-clés, '
				. 'ses documents joints et ses traductions.',
			'portee' => 'lecture',
			'schema' => [
				'id_article' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
			],
			'requis' => ['id_article'],
			'lire' => 'mcp_outil_lire_article',
			'idempotent' => true,
		],

		'creer_article' => [
			'titre' => 'Créer un article',
			'description' => 'Crée un article en brouillon dans une rubrique. La publication est '
				. 'une opération distincte : `changer_statut_article`.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => array_merge([
				'id_rubrique' => [
					'type' => 'integer',
					'minimum' => 1,
					'description' => 'Rubrique d’accueil. Listez les rubriques si vous hésitez.',
				],
			], $champs_texte, [
				'lang' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Code de langue.'],
			]),
			'requis' => ['id_rubrique', 'titre'],
			'preparer' => 'mcp_outil_creer_article_preparer',
			'executer' => 'mcp_outil_creer_article_executer',
		],

		'modifier_article' => [
			'titre' => 'Modifier un article',
			'description' => 'Modifie un article. Seuls les champs fournis sont touchés ; '
				. 'les autres restent intacts. Ne change ni le statut ni la rubrique.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => array_merge([
				'id_article' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
			], $champs_texte),
			'requis' => ['id_article'],
			'preparer' => 'mcp_outil_modifier_article_preparer',
			'executer' => 'mcp_outil_modifier_article_executer',
		],

		'changer_statut_article' => [
			'titre' => 'Changer le statut d’un article',
			'description' => 'Fait avancer un article dans le workflow SPIP : brouillon, proposé, '
				. 'publié, refusé, à la corbeille. Publier exige le droit de publier dans la '
				. 'rubrique de l’article.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => [
				'id_article' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'statut' => [
					'type' => 'string',
					'enum' => ['prepa', 'prop', 'publie', 'refuse', 'poubelle'],
					'description' => 'prepa (brouillon), prop (proposé), publie (en ligne), '
						. 'refuse, poubelle.',
				],
			],
			'requis' => ['id_article', 'statut'],
			'preparer' => 'mcp_outil_statut_article_preparer',
			'executer' => 'mcp_outil_statut_article_executer',
		],

		'deplacer_article' => [
			'titre' => 'Déplacer un article',
			'description' => 'Déplace un article dans une autre rubrique.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => [
				'id_article' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'id_rubrique' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Rubrique de destination.'],
			],
			'requis' => ['id_article', 'id_rubrique'],
			'preparer' => 'mcp_outil_deplacer_article_preparer',
			'executer' => 'mcp_outil_deplacer_article_executer',
		],

		'affecter_auteur_article' => [
			'titre' => 'Affecter ou retirer un auteur',
			'description' => 'Ajoute un auteur à un article, ou le retire.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'schema' => [
				'id_article' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de l’article.'],
				'id_auteur' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de l’auteur.'],
				'retirer' => ['type' => 'boolean', 'description' => 'Vrai pour retirer au lieu d’ajouter.'],
			],
			'requis' => ['id_article', 'id_auteur'],
			'preparer' => 'mcp_outil_auteur_article_preparer',
			'executer' => 'mcp_outil_auteur_article_executer',
		],

		'definir_langue_article' => [
			'titre' => 'Définir la langue d’un article',
			'description' => 'Affecte explicitement une langue à un article, ou lui rend la '
				. 'langue héritée de sa rubrique.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'disponible' => 'mcp_articles_multilingue',
			'indisponible_motif' => 'les articles ne sont pas déclarés traduisibles sur ce site '
				. '(réglage « Multilinguisme » de la configuration).',
			'schema' => [
				'id_article' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'lang' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Code ISO : fr, en, pt_br…'],
				'heriter' => ['type' => 'boolean', 'description' => 'Vrai pour revenir à la langue de la rubrique.'],
			],
			'requis' => ['id_article'],
			'preparer' => 'mcp_outil_langue_article_preparer',
			'executer' => 'mcp_outil_langue_article_executer',
		],

		'lier_traduction_article' => [
			'titre' => 'Lier un article comme traduction',
			'description' => 'Rattache un article au groupe de traduction d’un autre article, '
				. 'ce qui alimente la navigation entre langues et les balises hreflang. '
				. 'Permet aussi de détacher un article de son groupe.',
			'portee' => 'ecriture',
			'ecriture' => true,
			'disponible' => 'mcp_articles_multilingue',
			'indisponible_motif' => 'les articles ne sont pas déclarés traduisibles sur ce site.',
			'schema' => [
				'id_article' => ['type' => 'integer', 'minimum' => 1, 'description' => 'L’article à rattacher.'],
				'id_traduction_de' => [
					'type' => 'integer',
					'minimum' => 1,
					'description' => 'L’article original, dont celui-ci est une traduction.',
				],
				'detacher' => ['type' => 'boolean', 'description' => 'Vrai pour sortir l’article de son groupe.'],
			],
			'requis' => ['id_article'],
			'preparer' => 'mcp_outil_traduction_article_preparer',
			'executer' => 'mcp_outil_traduction_article_executer',
		],
	];
}

/**
 * Les articles sont-ils traduisibles sur ce site ?
 *
 * @return bool
 */
function mcp_articles_multilingue(): bool {
	$langues = array_filter(array_map('trim', explode(',', (string) (lire_config('langues_multilingue') ?: ''))));
	if (count($langues) < 2) {
		return false;
	}
	$objets = array_filter(array_map('trim', explode(',', (string) (lire_config('multi_objets') ?: ''))));

	return in_array('spip_articles', $objets, true);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_articles(array $args, array $contexte): array {
	if (isset($args['id_rubrique'])) {
		$args['parent'] = (int) $args['id_rubrique'];
	}

	return mcp_crud_lister('article', $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_article(array $args, array $contexte): array {
	return mcp_crud_lire('article', (int) ($args['id_article'] ?? 0), $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_creer_article_preparer(array $args, array $contexte): array {
	$id_rubrique = (int) ($args['id_rubrique'] ?? 0);
	$champs = mcp_champs_demandes('article', $args, [
		'titre', 'surtitre', 'soustitre', 'descriptif', 'chapo', 'texte', 'ps', 'nom_site', 'url_site',
	]);

	if (mcp_crud_titre_de('rubrique', $id_rubrique) === null) {
		return [null, 'La rubrique ' . $id_rubrique . ' n’existe pas. Appelez `lister_rubriques`.'];
	}

	[$plan, $erreur] = mcp_crud_preparer_creation('article', $champs, $id_rubrique, $contexte);
	if (!$plan) {
		return [null, $erreur];
	}
	$plan['autorisation'] = ['faire' => 'creerarticledans', 'type' => 'rubrique', 'id' => $id_rubrique];
	$plan['langue_demandee'] = (string) ($args['lang'] ?? '');

	include_spip('inc/autoriser');
	if (!autoriser('publierdans', 'rubrique', $id_rubrique)) {
		$plan['effets'][] = 'Votre compte ne peut pas publier dans cette rubrique : '
			. 'l’article restera en attente de validation par un administrateur.';
	}
	if ($plan['langue_demandee'] !== '') {
		$plan['champs']['lang'] = [
			'libelle' => 'Langue',
			'avant' => '',
			'apres' => $plan['langue_demandee'],
		];
	}
	$plan['effets'][] = 'Vous serez enregistré comme auteur de l’article.';

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_creer_article_executer(array $plan, array $args, array $contexte): array {
	[$resultat, $erreur] = mcp_crud_executer_creation($plan, $args, $contexte);
	if (!$resultat) {
		return [null, (string) $erreur];
	}
	$id = (int) $resultat['id_objet'];

	// Langue explicite demandée à la création.
	$lang = (string) ($plan['langue_demandee'] ?? '');
	if ($lang !== '') {
		$instituer = charger_fonction('instituer_langue_objet', 'action', true);
		if ($instituer) {
			$instituer('article', $id, (int) $plan['id_parent'], $lang);
		}
	}

	$statut = (string) sql_getfetsel('statut', 'spip_articles', 'id_article=' . $id);
	$resultat['statut'] = $statut;
	$resultat['message'] = 'Article ' . $id . ' créé au statut « ' . $statut . ' ».';

	return [$resultat, ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_article_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_article'] ?? 0);
	$champs = mcp_champs_demandes('article', $args, [
		'titre', 'surtitre', 'soustitre', 'descriptif', 'chapo', 'texte', 'ps', 'nom_site', 'url_site',
	]);
	if (!$champs) {
		return [null, 'Indiquez au moins un champ à modifier.'];
	}

	[$plan, $erreur] = mcp_crud_preparer_modification('article', $id, $champs, $contexte);
	if (!$plan) {
		return [null, $erreur];
	}

	$statut = (string) sql_getfetsel('statut', 'spip_articles', 'id_article=' . $id);
	if ($statut === 'publie') {
		$plan['effets'][] = 'Cet article est publié : la modification est immédiatement '
			. 'visible sur le site public.';
	}
	if (mcp_table_existe('spip_versions')) {
		$plan['effets'][] = 'Une révision sera enregistrée à votre nom et restera consultable '
			. 'dans l’historique de l’article.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_article_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_modification($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_statut_article_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_article'] ?? 0);
	$statut = (string) ($args['statut'] ?? '');

	[$plan, $erreur] = mcp_crud_preparer_statut('article', $id, $statut, $contexte);
	if (!$plan) {
		return [null, $erreur];
	}

	$id_rubrique = (int) sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . $id);
	// Publier dépend du droit de publier dans la rubrique, pas d'un droit global.
	if ($statut === 'publie') {
		$plan['autorisation'] = ['faire' => 'publierdans', 'type' => 'rubrique', 'id' => $id_rubrique];
	}
	if ($statut === 'poubelle') {
		$plan['irreversible'] = false;
		$plan['effets'][] = 'L’article reste restaurable depuis la corbeille de l’espace privé.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_statut_article_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_statut($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_deplacer_article_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_article'] ?? 0);
	$cible = (int) ($args['id_rubrique'] ?? 0);

	$ligne = sql_fetsel('titre, id_rubrique, statut', 'spip_articles', 'id_article=' . $id);
	if (!$ligne) {
		return [null, 'Article ' . $id . ' introuvable.'];
	}
	$titre_cible = mcp_crud_titre_de('rubrique', $cible);
	if ($titre_cible === null) {
		return [null, 'La rubrique ' . $cible . ' n’existe pas.'];
	}
	if ((int) $ligne['id_rubrique'] === $cible) {
		return [null, 'L’article est déjà dans la rubrique ' . $cible . '.'];
	}

	$plan = [
		'operation' => 'deplacement',
		'objet' => 'article',
		'id_objet' => $id,
		'titre' => 'Déplacer l’article ' . $id . ' « ' . mcp_apercu_court((string) $ligne['titre'])
			. ' » vers « ' . mcp_apercu_court($titre_cible) . ' »',
		'url_objet' => mcp_apercu_url_objet('article', $id),
		'champs' => [
			'id_rubrique' => [
				'libelle' => 'Rubrique',
				'avant' => $ligne['id_rubrique'] . ' — '
					. (string) mcp_crud_titre_de('rubrique', (int) $ligne['id_rubrique']),
				'apres' => $cible . ' — ' . $titre_cible,
			],
		],
		'effets' => [],
		'avertissements' => [],
		'irreversible' => false,
		'id_rubrique_cible' => $cible,
		'autorisation' => ['faire' => 'publierdans', 'type' => 'rubrique', 'id' => $cible],
	];

	if ((string) $ligne['statut'] === 'publie') {
		$plan['effets'][] = 'L’article est publié : son adresse publique change si le site '
			. 'utilise des URL arborescentes, et les listes des deux rubriques sont recalculées.';
	}
	$plan['effets'][] = 'Le secteur de l’article est recalculé, ce qui peut changer sa langue '
		. 'héritée et sa composition.';

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_deplacer_article_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	include_spip('action/editer_objet');
	$erreur = objet_instituer('article', $id, ['id_parent' => (int) $plan['id_rubrique_cible']]);
	if ($erreur) {
		return [null, (string) $erreur];
	}
	$reelle = (int) sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . $id);
	if ($reelle !== (int) $plan['id_rubrique_cible']) {
		return [null, 'SPIP a refusé le déplacement : vos droits ne couvrent pas '
			. 'les deux rubriques concernées.'];
	}

	return [[
		'objet' => 'article',
		'id_objet' => $id,
		'id_rubrique' => $reelle,
		'url' => mcp_apercu_url_objet('article', $id),
		'message' => 'Article ' . $id . ' déplacé dans la rubrique ' . $reelle . '.',
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_auteur_article_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_article'] ?? 0);
	$id_auteur = (int) ($args['id_auteur'] ?? 0);
	$retirer = !empty($args['retirer']);

	$titre = mcp_crud_titre_de('article', $id);
	if ($titre === null) {
		return [null, 'Article ' . $id . ' introuvable.'];
	}
	$auteur = sql_fetsel('nom, statut', 'spip_auteurs', 'id_auteur=' . $id_auteur);
	if (!$auteur) {
		return [null, 'Auteur ' . $id_auteur . ' introuvable.'];
	}
	$deja = (int) sql_countsel(
		'spip_auteurs_liens',
		"objet='article' AND id_objet=" . $id . ' AND id_auteur=' . $id_auteur
	);

	if ($retirer && !$deja) {
		return [null, (string) $auteur['nom'] . ' n’est pas auteur de cet article.'];
	}
	if (!$retirer && $deja) {
		return [null, (string) $auteur['nom'] . ' est déjà auteur de cet article.'];
	}

	$actuels = sql_allfetsel(
		'a.nom',
		'spip_auteurs_liens AS l JOIN spip_auteurs AS a ON a.id_auteur=l.id_auteur',
		"l.objet='article' AND l.id_objet=" . $id
	);
	$noms = array_column((array) $actuels, 'nom');
	$apres = $retirer
		? array_values(array_diff($noms, [(string) $auteur['nom']]))
		: array_merge($noms, [(string) $auteur['nom']]);

	$plan = [
		'operation' => 'liaison',
		'objet' => 'article',
		'id_objet' => $id,
		'titre' => ($retirer ? 'Retirer ' : 'Ajouter ') . (string) $auteur['nom']
			. ($retirer ? ' des auteurs de l’article ' : ' aux auteurs de l’article ') . $id,
		'url_objet' => mcp_apercu_url_objet('article', $id),
		'champs' => [
			'auteurs' => [
				'libelle' => 'Auteurs',
				'avant' => $noms ? implode(', ', $noms) : '',
				'apres' => $apres ? implode(', ', $apres) : '',
			],
		],
		'effets' => [
			'Les listes d’articles par auteur et les signatures publiques sont mises à jour.',
		],
		'avertissements' => $retirer && !$apres
			? ['L’article n’aura plus aucun auteur.']
			: [],
		'irreversible' => false,
		'id_auteur' => $id_auteur,
		'retirer' => $retirer,
		// Le cœur réserve une autorisation à l'association d'auteurs, que des
		// plugins peuvent redéfinir indépendamment du droit de modifier.
		'autorisation' => ['faire' => 'associerauteurs', 'type' => 'article', 'id' => $id],
	];

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_auteur_article_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	$id_auteur = (int) $plan['id_auteur'];
	include_spip('action/editer_liens');

	if (!empty($plan['retirer'])) {
		objet_dissocier(['auteur' => $id_auteur], ['article' => $id]);
		$message = 'Auteur ' . $id_auteur . ' retiré de l’article ' . $id . '.';
	} else {
		objet_associer(['auteur' => $id_auteur], ['article' => $id]);
		$message = 'Auteur ' . $id_auteur . ' ajouté à l’article ' . $id . '.';
	}

	return [[
		'objet' => 'article',
		'id_objet' => $id,
		'id_auteur' => $id_auteur,
		'message' => $message,
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_langue_article_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_article'] ?? 0);
	$heriter = !empty($args['heriter']);
	$lang = trim((string) ($args['lang'] ?? ''));

	if (!$heriter && $lang === '') {
		return [null, 'Indiquez une langue, ou heriter=true pour revenir à la langue de la rubrique.'];
	}
	$ligne = sql_fetsel('titre, lang, langue_choisie, id_rubrique', 'spip_articles', 'id_article=' . $id);
	if (!$ligne) {
		return [null, 'Article ' . $id . ' introuvable.'];
	}
	$disponibles = array_filter(array_map('trim', explode(',', (string) (lire_config('langues_multilingue') ?: ''))));
	if (!$heriter && $disponibles && !in_array($lang, $disponibles, true)) {
		return [null, 'La langue « ' . $lang . ' » n’est pas activée sur ce site. '
			. 'Langues disponibles : ' . implode(', ', $disponibles) . '.'];
	}

	$lang_rubrique = (string) sql_getfetsel(
		'lang',
		'spip_rubriques',
		'id_rubrique=' . (int) $ligne['id_rubrique']
	);
	$cible = $heriter ? ($lang_rubrique ?: (string) (lire_config('langue_site') ?: '')) : $lang;

	$plan = [
		'operation' => 'modification',
		'objet' => 'article',
		'id_objet' => $id,
		'titre' => $heriter
			? 'Rendre à l’article ' . $id . ' la langue de sa rubrique'
			: 'Affecter la langue « ' . $lang . ' » à l’article ' . $id,
		'url_objet' => mcp_apercu_url_objet('article', $id),
		'champs' => [
			'lang' => [
				'libelle' => 'Langue',
				'avant' => (string) $ligne['lang'],
				'apres' => $cible,
			],
			'langue_choisie' => [
				'libelle' => 'Langue explicite',
				'avant' => (string) $ligne['langue_choisie'],
				'apres' => $heriter ? 'non' : 'oui',
			],
		],
		'effets' => [
			'La langue détermine la typographie, le sens de lecture et les balises '
			. 'hreflang de la page publique.',
		],
		'avertissements' => [],
		'irreversible' => false,
		'changer_lang' => $heriter ? 'herit' : $lang,
		'autorisation' => ['faire' => 'modifier', 'type' => 'article', 'id' => $id],
	];

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_langue_article_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	$instituer = charger_fonction('instituer_langue_objet', 'action', true);
	if (!$instituer) {
		return [null, 'Action instituer_langue_objet indisponible dans ce SPIP.'];
	}
	$id_rubrique = (int) sql_getfetsel('id_rubrique', 'spip_articles', 'id_article=' . $id);
	$instituer('article', $id, $id_rubrique, (string) $plan['changer_lang']);

	$lang = (string) sql_getfetsel('lang', 'spip_articles', 'id_article=' . $id);

	return [[
		'objet' => 'article',
		'id_objet' => $id,
		'lang' => $lang,
		'message' => 'Article ' . $id . ' : langue « ' . $lang . ' ».',
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_traduction_article_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_article'] ?? 0);
	$detacher = !empty($args['detacher']);
	$original = (int) ($args['id_traduction_de'] ?? 0);

	if (!$detacher && !$original) {
		return [null, 'Indiquez id_traduction_de, ou detacher=true.'];
	}
	$ligne = sql_fetsel('titre, lang, id_trad', 'spip_articles', 'id_article=' . $id);
	if (!$ligne) {
		return [null, 'Article ' . $id . ' introuvable.'];
	}
	if (!$detacher) {
		if ($original === $id) {
			return [null, 'Un article ne peut pas être sa propre traduction.'];
		}
		$cible = sql_fetsel('titre, lang, id_trad', 'spip_articles', 'id_article=' . $original);
		if (!$cible) {
			return [null, 'L’article original ' . $original . ' n’existe pas.'];
		}
		if ((string) $cible['lang'] === (string) $ligne['lang'] && (string) $ligne['lang'] !== '') {
			return [null, 'Les deux articles sont dans la même langue (' . (string) $ligne['lang']
				. '). Affectez d’abord la bonne langue avec `definir_langue_article`.'];
		}
	}

	$groupe_avant = (int) $ligne['id_trad'];
	$membres_avant = $groupe_avant
		? (int) sql_countsel('spip_articles', 'id_trad=' . $groupe_avant)
		: 1;

	$plan = [
		'operation' => 'traduction',
		'objet' => 'article',
		'id_objet' => $id,
		'titre' => $detacher
			? 'Détacher l’article ' . $id . ' de son groupe de traduction'
			: 'Déclarer l’article ' . $id . ' comme traduction de l’article ' . $original,
		'url_objet' => mcp_apercu_url_objet('article', $id),
		'champs' => [
			'id_trad' => [
				'libelle' => 'Groupe de traduction',
				'avant' => $groupe_avant ? (string) $groupe_avant . ' (' . $membres_avant . ' article(s))' : 'aucun',
				'apres' => $detacher ? 'aucun' : 'celui de l’article ' . $original,
			],
		],
		'effets' => $detacher
			? ['L’article disparaît du sélecteur de langues des autres traductions.']
			: [
				'Les deux articles se citeront mutuellement dans la navigation entre langues.',
				'Les balises hreflang des pages publiques sont mises à jour.',
			],
		'avertissements' => [],
		'irreversible' => false,
		'id_trad_cible' => $detacher ? 0 : $original,
		'autorisation' => ['faire' => 'modifier', 'type' => 'article', 'id' => $id],
	];

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_traduction_article_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	$referencer = charger_fonction('referencer_traduction', 'action', true);
	if (!$referencer) {
		return [null, 'Action referencer_traduction indisponible dans ce SPIP.'];
	}
	$fait = $referencer('article', $id, (int) $plan['id_trad_cible']);
	if ($fait === false) {
		return [null, 'SPIP a refusé le rattachement de traduction.'];
	}
	$groupe = (int) sql_getfetsel('id_trad', 'spip_articles', 'id_article=' . $id);

	return [[
		'objet' => 'article',
		'id_objet' => $id,
		'id_trad' => $groupe,
		'message' => $groupe
			? 'Article ' . $id . ' rattaché au groupe de traduction ' . $groupe . '.'
			: 'Article ' . $id . ' détaché de son groupe de traduction.',
	], ''];
}
