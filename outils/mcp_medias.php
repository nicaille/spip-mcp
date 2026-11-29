<?php

/**
 * Serveur MCP — outils sur la médiathèque.
 *
 * Tous les ajouts passent par l'action `ajouter_un_document` du plugin Médias,
 * qui applique les contrôles de type, la sanitization des fichiers, le calcul
 * des dimensions et la création des vignettes exactement comme un téléversement
 * fait à la main dans l'espace privé.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Déclaration des outils sur les documents.
 *
 * @return array
 */
function mcp_outils_medias(): array {
	$rattachement = [
		'objet' => [
			'type' => 'string',
			'description' => 'Type d’objet auquel rattacher le document (« article », '
				. '« rubrique », ou tout autre type détecté).',
		],
		'id_objet' => [
			'type' => 'integer',
			'minimum' => 1,
			'description' => 'Identifiant de cet objet.',
		],
	];

	return [

		'lister_documents' => [
			'titre' => 'Lister la médiathèque',
			'description' => 'Liste les documents et images, avec filtres par objet rattaché, '
				. 'type de média, extension et recherche textuelle.',
			'portee' => 'medias',
			'schema' => array_merge($rattachement, [
				'media' => [
					'type' => 'string',
					'enum' => ['image', 'video', 'audio', 'file'],
					'description' => 'Famille de média.',
				],
				'extension' => ['type' => 'string', 'description' => 'Extension exacte, par exemple « pdf ».'],
				'mode' => [
					'type' => 'string',
					'enum' => ['document', 'image', 'vignette'],
					'description' => 'Mode d’attachement dans SPIP.',
				],
				'recherche' => ['type' => 'string', 'description' => 'Fragment cherché dans le titre, le descriptif et le nom de fichier.'],
				'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => _MCP_LIMITE_MAX, 'description' => 'Nombre de résultats.'],
				'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Décalage.'],
			]),
			'requis' => [],
			'lire' => 'mcp_outil_lister_documents',
			'idempotent' => true,
		],

		'lire_document' => [
			'titre' => 'Lire un document',
			'description' => 'Détaille un document : titre, descriptif, crédits, dimensions, '
				. 'taille, adresse publique du fichier et objets auxquels il est rattaché.',
			'portee' => 'medias',
			'schema' => [
				'id_document' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
			],
			'requis' => ['id_document'],
			'lire' => 'mcp_outil_lire_document',
			'idempotent' => true,
		],

		'ajouter_document_url' => [
			'titre' => 'Ajouter un document depuis une adresse web',
			'description' => 'Télécharge un fichier depuis une adresse HTTP(S) publique, l’ajoute '
				. 'à la médiathèque et le rattache à un objet. Convient pour une image produite '
				. 'par un générateur d’images ou tout fichier accessible en ligne.',
			'portee' => 'medias',
			'ecriture' => true,
			'monde_ouvert' => true,
			'schema' => array_merge([
				'url' => ['type' => 'string', 'description' => 'Adresse HTTP(S) publique du fichier.'],
			], $rattachement, [
				'titre' => ['type' => 'string', 'description' => 'Titre du document.'],
				'descriptif' => ['type' => 'string', 'description' => 'Descriptif, utilisé comme texte alternatif.'],
				'credits' => ['type' => 'string', 'description' => 'Crédits ou mention de source.'],
				'mode' => [
					'type' => 'string',
					'enum' => ['document', 'image', 'vignette', 'auto'],
					'description' => 'Mode d’attachement. « image » insère l’image dans le texte, '
						. '« document » la joint en pièce, « vignette » en fait la vignette de l’objet.',
				],
			], mcp_schema_champs_ajoutes('document', ['titre', 'descriptif', 'credits', 'mode', 'url', 'objet', 'id_objet'])),
			'requis' => ['url'],
			'preparer' => 'mcp_outil_ajouter_document_url_preparer',
			'executer' => 'mcp_outil_ajouter_document_url_executer',
		],

		'ajouter_document_base64' => [
			'titre' => 'Ajouter un document depuis des données',
			'description' => 'Ajoute un fichier transmis directement, encodé en base64. '
				. 'Réservé aux petits fichiers : la limite est de '
				. round(_MCP_DOCUMENT_BASE64_MAX / 1024) . ' Ko. Au-delà, publiez le fichier '
				. 'quelque part et utilisez `ajouter_document_url`.',
			'portee' => 'medias',
			'ecriture' => true,
			'schema' => array_merge([
				'nom_fichier' => ['type' => 'string', 'description' => 'Nom du fichier, extension comprise.'],
				'contenu_base64' => ['type' => 'string', 'description' => 'Contenu du fichier encodé en base64.'],
			], $rattachement, [
				'titre' => ['type' => 'string', 'description' => 'Titre du document.'],
				'descriptif' => ['type' => 'string', 'description' => 'Descriptif.'],
				'credits' => ['type' => 'string', 'description' => 'Crédits.'],
				'mode' => [
					'type' => 'string',
					'enum' => ['document', 'image', 'vignette', 'auto'],
					'description' => 'Mode d’attachement.',
				],
			], mcp_schema_champs_ajoutes('document', ['titre', 'descriptif', 'credits', 'mode', 'nom_fichier', 'contenu_base64', 'objet', 'id_objet'])),
			'requis' => ['nom_fichier', 'contenu_base64'],
			'preparer' => 'mcp_outil_ajouter_document_base64_preparer',
			'executer' => 'mcp_outil_ajouter_document_base64_executer',
		],

		'modifier_document' => [
			'titre' => 'Modifier la fiche d’un document',
			'description' => 'Modifie le titre, le descriptif ou les crédits d’un document. '
				. 'Ne remplace pas le fichier.',
			'portee' => 'medias',
			'ecriture' => true,
			'schema' => [
				'id_document' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
				'titre' => ['type' => 'string', 'description' => 'Nouveau titre.'],
				'descriptif' => ['type' => 'string', 'description' => 'Nouveau descriptif.'],
				'credits' => ['type' => 'string', 'description' => 'Nouveaux crédits.'],
			] + mcp_schema_champs_ajoutes('document', ['titre', 'descriptif', 'credits']),
			'requis' => ['id_document'],
			'preparer' => 'mcp_outil_modifier_document_preparer',
			'executer' => 'mcp_outil_modifier_document_executer',
		],

		'delier_document' => [
			'titre' => 'Délier un document d’un objet',
			'description' => 'Détache un document d’un article ou d’une rubrique sans le '
				. 'supprimer : le fichier et sa fiche restent dans la médiathèque, et ses '
				. 'autres rattachements sont conservés.',
			'portee' => 'medias',
			'ecriture' => true,
			'schema' => array_merge([
				'id_document' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant du document.'],
			], $rattachement),
			'requis' => ['id_document', 'objet', 'id_objet'],
			'preparer' => 'mcp_outil_delier_document_preparer',
			'executer' => 'mcp_outil_delier_document_executer',
		],

		'supprimer_document' => [
			'titre' => 'Supprimer un document',
			'description' => 'Supprime un document de la médiathèque, ainsi que le fichier '
				. 'correspondant. Opération irréversible.',
			'portee' => 'medias',
			'ecriture' => true,
			'destructif' => true,
			'schema' => [
				'id_document' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
			],
			'requis' => ['id_document'],
			'preparer' => 'mcp_outil_supprimer_document_preparer',
			'executer' => 'mcp_outil_supprimer_document_executer',
		],

		'telecharger_document' => [
			'titre' => 'Télécharger un document',
			'description' => 'Renvoie le contenu binaire d’un document local, encodé en base64. '
				. 'Limité aux fichiers de moins de ' . round(_MCP_DOCUMENT_BASE64_MAX / 1024) . ' Ko.',
			'portee' => 'medias',
			'lecture_sensible' => true,
			'schema' => [
				'id_document' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant.'],
			],
			'requis' => ['id_document'],
			'preparer' => 'mcp_outil_telecharger_document_preparer',
			'executer' => 'mcp_outil_telecharger_document_executer',
			'lire' => 'mcp_outil_telecharger_document_lire',
		],
	];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lister_documents(array $args, array $contexte): array {
	if (!mcp_table_existe('spip_documents')) {
		return [null, 'Le plugin Médias n’est pas actif sur ce site.'];
	}
	$where = [];
	$depuis = 'spip_documents AS d';

	if (!empty($args['objet']) && !empty($args['id_objet'])) {
		$type = mcp_objet_type_normaliser((string) $args['objet']);
		if (!$type) {
			return [null, 'Type d’objet inconnu : ' . (string) $args['objet'] . '.'];
		}
		$depuis = 'spip_documents AS d JOIN spip_documents_liens AS l ON l.id_document=d.id_document';
		$where[] = 'l.objet=' . sql_quote($type);
		$where[] = 'l.id_objet=' . (int) $args['id_objet'];
	}
	foreach (['media' => 'd.media', 'extension' => 'd.extension', 'mode' => 'd.mode'] as $arg => $colonne) {
		if (!empty($args[$arg])) {
			$where[] = $colonne . '=' . sql_quote((string) $args[$arg]);
		}
	}
	$champs_cherches = [];
	if (!empty($args['recherche'])) {
		$motif = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $args['recherche']) . '%';
		$champs_cherches = ['titre', 'descriptif', 'fichier'];
		$ou = [
			'd.titre LIKE ' . sql_quote($motif),
			'd.descriptif LIKE ' . sql_quote($motif),
			'd.fichier LIKE ' . sql_quote($motif),
		];
		// Et les colonnes que ce site a ajoutées aux documents.
		$ou = array_merge($ou, mcp_crud_clauses_champs_ajoutes('document', $motif, 'd.', $champs_cherches));
		$where[] = '(' . implode(' OR ', $ou) . ')';
	}

	$limite = min(max(1, (int) ($args['limite'] ?? _MCP_LIMITE_DEFAUT)), (int) _MCP_LIMITE_MAX);
	$offset = max(0, (int) ($args['offset'] ?? 0));
	$condition = $where ? implode(' AND ', $where) : '';

	$total = (int) sql_countsel($depuis, $condition);
	$lignes = sql_allfetsel(
		'd.id_document, d.titre, d.extension, d.media, d.mode, d.taille, d.largeur, d.hauteur, d.date, d.fichier, d.distant',
		$depuis,
		$condition,
		'd.id_document',
		'd.date DESC',
		$offset . ',' . $limite
	);

	include_spip('inc/documents');
	$resultats = [];
	foreach ((array) $lignes as $ligne) {
		$resultats[] = [
			'id_document' => (int) $ligne['id_document'],
			'titre' => mcp_crud_titre_lisible((string) $ligne['titre']),
			'extension' => (string) $ligne['extension'],
			'media' => (string) $ligne['media'],
			'mode' => (string) $ligne['mode'],
			'taille_octets' => (int) $ligne['taille'],
			'dimensions' => $ligne['largeur'] ? ((int) $ligne['largeur'] . '×' . (int) $ligne['hauteur']) : null,
			'date' => (string) $ligne['date'],
			'distant' => (string) $ligne['distant'] === 'oui',
			'url_fichier' => mcp_document_url((array) $ligne),
			'raccourci' => '<' . ((string) $ligne['media'] === 'image' ? 'img' : 'doc')
				. (int) $ligne['id_document'] . '>',
		];
	}

	$retour = [
		'total' => $total,
		'offset' => $offset,
		'limite' => $limite,
		'resultats' => $resultats,
		'note' => 'Pour insérer un document dans un texte, utilisez le raccourci indiqué, '
			. 'jamais l’adresse du fichier.',
	];
	if ($champs_cherches) {
		$retour['champs_cherches'] = $champs_cherches;
	}

	return [$retour, ''];
}

/**
 * Adresse publique d'un document.
 *
 * @param array $ligne
 * @return string
 */
function mcp_document_url(array $ligne): string {
	if ((string) ($ligne['distant'] ?? '') === 'oui') {
		return (string) ($ligne['fichier'] ?? '');
	}
	// get_spip_doc() vit dans inc/documents, que le chemin public ne charge pas
	// de lui-même : on le demande ici plutôt que dans chaque appelant.
	include_spip('inc/documents');
	if (function_exists('get_spip_doc')) {
		$chemin = get_spip_doc((string) ($ligne['fichier'] ?? ''));
		if ($chemin) {
			return mcp_url_site() . '/' . ltrim(str_replace(_DIR_RACINE, '', $chemin), '/');
		}
	}

	return '';
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_document(array $args, array $contexte): array {
	$id = (int) ($args['id_document'] ?? 0);
	$ligne = sql_fetsel('*', 'spip_documents', 'id_document=' . $id);
	if (!$ligne) {
		return [null, 'Document ' . $id . ' introuvable.'];
	}
	include_spip('inc/autoriser');
	if (!autoriser('voir', 'document', $id)) {
		return [null, 'Vos droits ne vous permettent pas de voir ce document.'];
	}

	$liens = sql_allfetsel(
		'objet, id_objet, vu',
		'spip_documents_liens',
		'id_document=' . $id
	);
	$rattachements = [];
	foreach ((array) $liens as $lien) {
		$rattachements[] = [
			'objet' => (string) $lien['objet'],
			'id_objet' => (int) $lien['id_objet'],
			'titre' => mcp_crud_titre_de((string) $lien['objet'], (int) $lien['id_objet']),
		];
	}

	return [[
		'id_document' => $id,
		'champs' => $ligne,
		'url_fichier' => mcp_document_url($ligne),
		'raccourci' => '<' . ((string) $ligne['media'] === 'image' ? 'img' : 'doc') . $id . '>',
		'rattachements' => $rattachements,
	], ''];
}

/**
 * Une adresse est-elle acceptable pour un téléchargement côté serveur ?
 *
 * On refuse tout ce qui n'est pas HTTP(S) public, afin que le serveur ne
 * serve pas de relais vers le réseau interne de l'hébergeur.
 *
 * @param string $url
 * @return string Message d'erreur, ou chaîne vide si l'adresse est acceptable.
 */
function mcp_url_telechargeable(string $url): string {
	$morceaux = parse_url($url);
	if (!$morceaux || empty($morceaux['scheme']) || empty($morceaux['host'])) {
		return 'Adresse illisible.';
	}
	if (!in_array(strtolower((string) $morceaux['scheme']), ['http', 'https'], true)) {
		return 'Seules les adresses HTTP et HTTPS sont acceptées.';
	}
	$hote = strtolower((string) $morceaux['host']);
	if (in_array($hote, ['localhost', '127.0.0.1', '::1', '[::1]', '0.0.0.0'], true)) {
		return 'Les adresses locales sont refusées.';
	}
	if (str_ends_with($hote, '.localhost') || str_ends_with($hote, '.internal') || str_ends_with($hote, '.local')) {
		return 'Les adresses de réseau interne sont refusées.';
	}
	// Adresse IP littérale : on écarte les plages privées et de bouclage.
	if (filter_var($hote, FILTER_VALIDATE_IP)) {
		if (!filter_var($hote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
			return 'Cette adresse IP appartient à un réseau privé ou réservé.';
		}
	}

	return '';
}

/**
 * Résoudre et vérifier un rattachement d'objet.
 *
 * @param array $args
 * @return array{0:string,1:int,2:string}
 */
function mcp_medias_rattachement(array $args): array {
	if (empty($args['objet']) || empty($args['id_objet'])) {
		return ['', 0, ''];
	}
	$type = mcp_objet_type_normaliser((string) $args['objet']);
	if (!$type) {
		return ['', 0, 'Type d’objet inconnu : ' . (string) $args['objet'] . '.'];
	}
	$id = (int) $args['id_objet'];
	if (mcp_crud_titre_de($type, $id) === null) {
		return ['', 0, 'L’objet ' . $type . ' ' . $id . ' n’existe pas.'];
	}

	return [$type, $id, ''];
}

/**
 * Plan commun aux deux outils d'ajout de document.
 *
 * @param array $args
 * @param array $source
 * @return array{0:?array,1:string}
 */
function mcp_medias_plan_ajout(array $args, array $source): array {
	if (!mcp_table_existe('spip_documents')) {
		return [null, 'Le plugin Médias n’est pas actif sur ce site.'];
	}
	[$type, $id_objet, $erreur] = mcp_medias_rattachement($args);
	if ($erreur) {
		return [null, $erreur];
	}

	include_spip('inc/autoriser');
	$mode = (string) ($args['mode'] ?? 'auto');

	$plan = [
		'operation' => 'creation',
		'objet' => 'document',
		'id_objet' => 0,
		'titre' => 'Ajouter le document « ' . mcp_apercu_court((string) $source['nom']) . ' » à la médiathèque',
		'champs' => [
			'fichier' => ['libelle' => 'Fichier', 'avant' => '', 'apres' => (string) $source['nom']],
			'provenance' => ['libelle' => 'Provenance', 'avant' => '', 'apres' => (string) $source['provenance']],
			'taille' => [
				'libelle' => 'Taille',
				'avant' => '',
				'apres' => $source['taille'] ? mcp_medias_taille_lisible((int) $source['taille']) : 'inconnue avant téléchargement',
			],
			'mode' => ['libelle' => 'Mode d’attachement', 'avant' => '', 'apres' => $mode],
		],
		'effets' => [],
		'avertissements' => [],
		'irreversible' => false,
		'source' => $source,
		'rattachement' => ['objet' => $type, 'id_objet' => $id_objet],
		'mode' => $mode,
		'fiche' => mcp_champs_demandes('document', $args, ['titre', 'descriptif', 'credits']),
		'autorisation' => $type
			? ['faire' => 'modifier', 'type' => $type, 'id' => $id_objet]
			: ['faire' => 'televerser', 'type' => 'document', 'id' => 0],
	];

	foreach (['titre', 'descriptif', 'credits'] as $champ) {
		if (!empty($args[$champ])) {
			$plan['champs'][$champ] = [
				'libelle' => mcp_apercu_libelle_champ('document', $champ),
				'avant' => '',
				'apres' => (string) $args[$champ],
			];
		}
	}

	if ($type) {
		$plan['effets'][] = 'Rattaché à ' . $type . ' ' . $id_objet
			. ' « ' . mcp_apercu_court((string) mcp_crud_titre_de($type, $id_objet)) . ' ».';
		$plan['url_objet'] = mcp_apercu_url_objet($type, $id_objet);
	} else {
		$plan['avertissements'][] = 'Aucun objet indiqué : le document sera déposé dans la '
			. 'médiathèque sans rattachement.';
	}
	$plan['effets'][] = 'Le fichier est contrôlé puis rangé dans le dossier IMG du site, et '
		. 'les vignettes sont calculées par SPIP.';
	if ($mode === 'vignette') {
		$plan['avertissements'][] = 'En mode « vignette », ce document remplacera la vignette '
			. 'actuelle de l’objet.';
	}

	return [$plan, ''];
}

/**
 * Taille lisible.
 *
 * @param int $octets
 * @return string
 */
function mcp_medias_taille_lisible(int $octets): string {
	if ($octets < 1024) {
		return $octets . ' o';
	}
	if ($octets < 1048576) {
		return round($octets / 1024, 1) . ' Ko';
	}

	return round($octets / 1048576, 2) . ' Mo';
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_ajouter_document_url_preparer(array $args, array $contexte): array {
	$url = trim((string) ($args['url'] ?? ''));
	$probleme = mcp_url_telechargeable($url);
	if ($probleme) {
		return [null, $probleme];
	}
	$nom = basename((string) parse_url($url, PHP_URL_PATH));
	if ($nom === '' || !str_contains($nom, '.')) {
		$nom = 'document-' . date('YmdHis');
	}

	return mcp_medias_plan_ajout($args, [
		'genre' => 'url',
		'url' => $url,
		'nom' => $nom,
		'provenance' => $url,
		'taille' => 0,
	]);
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_ajouter_document_url_executer(array $plan, array $args, array $contexte): array {
	$source = (array) $plan['source'];
	include_spip('inc/distant');

	// On télécharge nous-mêmes, pour que le document soit bien local et que la
	// taille soit plafonnée, plutôt que de laisser une simple référence distante.
	$copie = copie_locale((string) $source['url'], 'modif', null, (int) _MCP_DOCUMENT_MAX);
	if (!$copie) {
		return [null, 'Téléchargement impossible depuis ' . (string) $source['url']
			. ' (adresse injoignable, fichier refusé, ou taille supérieure à '
			. mcp_medias_taille_lisible((int) _MCP_DOCUMENT_MAX) . ').'];
	}
	$chemin = _DIR_RACINE . $copie;

	return mcp_medias_enregistrer($chemin, (string) $source['nom'], $plan);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_ajouter_document_base64_preparer(array $args, array $contexte): array {
	$nom = basename(trim((string) ($args['nom_fichier'] ?? '')));
	if ($nom === '' || !str_contains($nom, '.')) {
		return [null, 'Donnez un nom de fichier avec son extension.'];
	}
	$brut = (string) ($args['contenu_base64'] ?? '');
	$decode = base64_decode(preg_replace('/\s+/', '', $brut) ?? '', true);
	if ($decode === false) {
		return [null, 'Le contenu n’est pas du base64 valide.'];
	}
	if (strlen($decode) > (int) _MCP_DOCUMENT_BASE64_MAX) {
		return [null, 'Fichier trop volumineux pour cette voie ('
			. mcp_medias_taille_lisible(strlen($decode)) . ', limite '
			. mcp_medias_taille_lisible((int) _MCP_DOCUMENT_BASE64_MAX)
			. '). Publiez-le en ligne et utilisez `ajouter_document_url`.'];
	}

	return mcp_medias_plan_ajout($args, [
		'genre' => 'base64',
		'nom' => $nom,
		'provenance' => 'données transmises par l’assistant',
		'taille' => strlen($decode),
	]);
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_ajouter_document_base64_executer(array $plan, array $args, array $contexte): array {
	$source = (array) $plan['source'];
	$decode = base64_decode(preg_replace('/\s+/', '', (string) ($args['contenu_base64'] ?? '')) ?? '', true);
	if ($decode === false) {
		return [null, 'Contenu base64 invalide.'];
	}

	$dossier = defined('_DIR_TRANSFERT') && is_dir(_DIR_TRANSFERT) ? _DIR_TRANSFERT : _DIR_TMP;
	$extension = pathinfo((string) $source['nom'], PATHINFO_EXTENSION);
	$chemin = $dossier . 'mcp-' . mcp_alea(12) . ($extension ? '.' . $extension : '');
	if (file_put_contents($chemin, $decode) === false) {
		return [null, 'Écriture du fichier temporaire impossible dans ' . $dossier . '.'];
	}

	$resultat = mcp_medias_enregistrer($chemin, (string) $source['nom'], $plan);
	if (file_exists($chemin)) {
		@unlink($chemin);
	}

	return $resultat;
}

/**
 * Confier un fichier local au plugin Médias, puis compléter sa fiche.
 *
 * @param string $chemin
 * @param string $nom
 * @param array $plan
 * @return array{0:?array,1:string}
 */
function mcp_medias_enregistrer(string $chemin, string $nom, array $plan): array {
	if (!file_exists($chemin)) {
		return [null, 'Fichier temporaire introuvable : ' . $chemin];
	}
	// Attention : le plugin Médias définit `action_ajouter_un_document_dist()`
	// à l'intérieur de `action/ajouter_documents.php`, au pluriel. Sans cette
	// inclusion, charger_fonction() ne trouve aucun fichier à ce nom.
	// Et cette action s'appuie sur des fonctions que le chemin public ne
	// charge pas d'office : on les demande explicitement.
	include_spip('inc/charsets');
	include_spip('inc/documents');
	include_spip('inc/getdocument');
	include_spip('action/ajouter_documents');
	$ajouter = charger_fonction('ajouter_un_document', 'action', true);
	if (!$ajouter) {
		return [null, 'Le plugin Médias ne fournit pas l’action d’ajout de document.'];
	}

	$rattachement = (array) $plan['rattachement'];
	$mode = (string) $plan['mode'];
	$fichier = [
		'tmp_name' => $chemin,
		'name' => $nom,
		'titrer' => empty($plan['fiche']['titre']),
		'mode' => $mode === 'auto' ? '' : $mode,
	];

	$retour = $ajouter(
		'new',
		$fichier,
		(string) ($rattachement['objet'] ?? ''),
		(int) ($rattachement['id_objet'] ?? 0),
		$mode === 'auto' ? 'choix' : $mode
	);

	// L'action renvoie soit un identifiant, soit un message d'erreur.
	if (is_array($retour)) {
		$retour = reset($retour);
	}
	if (!is_numeric($retour)) {
		return [null, 'Le plugin Médias a refusé ce fichier : ' . (string) $retour];
	}
	$id_document = (int) $retour;
	if (!$id_document) {
		return [null, 'Le document n’a pas été enregistré.'];
	}

	// Titre, descriptif et crédits, par l'API d'édition.
	$fiche = array_filter((array) ($plan['fiche'] ?? []), static fn($v) => $v !== '' && $v !== null);
	if ($fiche) {
		include_spip('action/editer_objet');
		objet_modifier('document', $id_document, $fiche);
	}

	$ligne = sql_fetsel('*', 'spip_documents', 'id_document=' . $id_document);

	return [[
		'objet' => 'document',
		'id_document' => $id_document,
		'id_objet' => $id_document,
		'extension' => (string) ($ligne['extension'] ?? ''),
		'media' => (string) ($ligne['media'] ?? ''),
		'taille_octets' => (int) ($ligne['taille'] ?? 0),
		'url_fichier' => mcp_document_url((array) $ligne),
		'raccourci' => '<' . ((string) ($ligne['media'] ?? '') === 'image' ? 'img' : 'doc') . $id_document . '>',
		'message' => 'Document ' . $id_document . ' ajouté. Insérez-le dans un texte avec le '
			. 'raccourci <' . ((string) ($ligne['media'] ?? '') === 'image' ? 'img' : 'doc') . $id_document . '>.',
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_document_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_document'] ?? 0);
	$champs = mcp_champs_demandes('document', $args, ['titre', 'descriptif', 'credits']);
	if (!$champs) {
		return [null, 'Indiquez au moins un champ à modifier.'];
	}

	[$plan, $erreur] = mcp_apercu_plan_modification('document', $id, $champs);
	if (!$plan) {
		return [null, $erreur];
	}
	$plan['donnees'] = $champs;
	$plan['autorisation'] = ['faire' => 'modifier', 'type' => 'document', 'id' => $id];
	if (isset($champs['descriptif'])) {
		$plan['effets'][] = 'Le descriptif d’une image sert de texte alternatif : il compte '
			. 'pour l’accessibilité et pour le référencement.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_modifier_document_executer(array $plan, array $args, array $contexte): array {
	return mcp_crud_executer_modification($plan, $args, $contexte);
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_delier_document_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_document'] ?? 0);
	[$type, $id_objet, $erreur] = mcp_medias_rattachement($args);
	if ($erreur) {
		return [null, $erreur];
	}
	if (!$type) {
		return [null, 'Indiquez l’objet dont il faut délier le document.'];
	}

	$titre = mcp_crud_titre_de('document', $id);
	if ($titre === null) {
		return [null, 'Document ' . $id . ' introuvable.'];
	}
	$existe = (int) sql_countsel(
		'spip_documents_liens',
		'id_document=' . $id . ' AND objet=' . sql_quote($type) . ' AND id_objet=' . $id_objet
	);
	if (!$existe) {
		return [null, 'Ce document n’est pas rattaché à ' . $type . ' ' . $id_objet . '.'];
	}
	$autres = (int) sql_countsel('spip_documents_liens', 'id_document=' . $id) - 1;

	$plan = [
		'operation' => 'liaison',
		'objet' => 'document',
		'id_objet' => $id,
		'titre' => 'Délier le document ' . $id . ' de ' . $type . ' ' . $id_objet,
		'url_objet' => mcp_apercu_url_objet($type, $id_objet),
		'champs' => [
			'rattachement' => [
				'libelle' => 'Rattachement',
				'avant' => 'lié à ' . $type . ' ' . $id_objet,
				'apres' => 'non lié',
			],
		],
		'effets' => [
			'Le fichier et sa fiche restent dans la médiathèque.',
			$autres > 0
				? 'Le document reste rattaché à ' . $autres . ' autre(s) objet(s).'
				: 'Le document ne sera plus rattaché à aucun objet.',
		],
		'avertissements' => [
			'Si le document était inséré dans le texte par un raccourci, ce raccourci '
			. 'cessera d’afficher quoi que ce soit.',
		],
		'irreversible' => false,
		'rattachement' => ['objet' => $type, 'id_objet' => $id_objet],
		'autorisation' => ['faire' => 'modifier', 'type' => $type, 'id' => $id_objet],
	];

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_delier_document_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	$rattachement = (array) $plan['rattachement'];
	include_spip('action/editer_liens');
	objet_dissocier(
		['document' => $id],
		[(string) $rattachement['objet'] => (int) $rattachement['id_objet']]
	);

	return [[
		'objet' => 'document',
		'id_objet' => $id,
		'message' => 'Document ' . $id . ' délié de ' . (string) $rattachement['objet']
			. ' ' . (int) $rattachement['id_objet'] . '.',
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_supprimer_document_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_document'] ?? 0);
	$ligne = sql_fetsel('titre, fichier, extension, taille, media', 'spip_documents', 'id_document=' . $id);
	if (!$ligne) {
		return [null, 'Document ' . $id . ' introuvable.'];
	}
	$liens = sql_allfetsel('objet, id_objet', 'spip_documents_liens', 'id_document=' . $id);

	$plan = [
		'operation' => 'suppression',
		'objet' => 'document',
		'id_objet' => $id,
		'titre' => 'Supprimer le document ' . $id . ' « '
			. mcp_apercu_court((string) $ligne['titre'] ?: (string) $ligne['fichier']) . ' »',
		'champs' => [
			'fichier' => [
				'libelle' => 'Fichier',
				'avant' => (string) $ligne['fichier'] . ' (' . mcp_medias_taille_lisible((int) $ligne['taille']) . ')',
				'apres' => 'supprimé',
			],
		],
		'effets' => [
			'Le fichier est effacé du serveur, ainsi que ses vignettes.',
		],
		'avertissements' => ['Suppression irréversible : seule une sauvegarde permettrait de revenir.'],
		'irreversible' => true,
		'autorisation' => ['faire' => 'supprimer', 'type' => 'document', 'id' => $id],
	];

	if ($liens) {
		$ou = [];
		foreach ((array) $liens as $lien) {
			$ou[] = (string) $lien['objet'] . ' ' . (int) $lien['id_objet'];
		}
		$plan['avertissements'][] = 'Ce document est rattaché à : ' . implode(', ', $ou)
			. '. Les raccourcis qui l’insèrent dans ces contenus ne montreront plus rien.';
	}

	return [$plan, ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_supprimer_document_executer(array $plan, array $args, array $contexte): array {
	$id = (int) $plan['id_objet'];
	$supprimer = charger_fonction('supprimer_document', 'action', true);
	if (!$supprimer) {
		return [null, 'Le plugin Médias ne fournit pas l’action de suppression.'];
	}
	$supprimer($id);

	if (sql_countsel('spip_documents', 'id_document=' . $id)) {
		return [null, 'SPIP a refusé la suppression de ce document.'];
	}

	return [[
		'objet' => 'document',
		'id_objet' => $id,
		'message' => 'Document ' . $id . ' supprimé.',
	], ''];
}

/**
 * Plan de téléchargement : c'est une lecture, mais de données qui sortent
 * du site, donc soumise au même aperçu.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_telecharger_document_preparer(array $args, array $contexte): array {
	$id = (int) ($args['id_document'] ?? 0);
	$ligne = sql_fetsel('titre, fichier, extension, taille, distant', 'spip_documents', 'id_document=' . $id);
	if (!$ligne) {
		return [null, 'Document ' . $id . ' introuvable.'];
	}
	if ((string) $ligne['distant'] === 'oui') {
		return [null, 'Ce document est distant : récupérez-le directement à son adresse.'];
	}
	if ((int) $ligne['taille'] > (int) _MCP_DOCUMENT_BASE64_MAX) {
		return [null, 'Document trop volumineux pour être transmis dans la conversation ('
			. mcp_medias_taille_lisible((int) $ligne['taille']) . ', limite '
			. mcp_medias_taille_lisible((int) _MCP_DOCUMENT_BASE64_MAX) . ').'];
	}

	return [[
		'operation' => 'lecture_sensible',
		'objet' => 'document',
		'id_objet' => $id,
		'titre' => 'Transmettre le contenu du document ' . $id . ' « '
			. mcp_apercu_court((string) $ligne['titre'] ?: (string) $ligne['fichier']) . ' »',
		'champs' => [
			'fichier' => [
				'libelle' => 'Fichier',
				'avant' => (string) $ligne['fichier'],
				'apres' => 'transmis à l’assistant (' . mcp_medias_taille_lisible((int) $ligne['taille']) . ')',
			],
		],
		'effets' => [
			'Le contenu du fichier sortira du site et entrera dans la conversation.',
		],
		'avertissements' => [
			'Ne transmettez pas de document confidentiel sans y avoir réfléchi.',
		],
		'irreversible' => false,
		'autorisation' => ['faire' => 'voir', 'type' => 'document', 'id' => $id],
	], ''];
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_telecharger_document_executer(array $plan, array $args, array $contexte): array {
	return mcp_outil_telecharger_document_lire($args, $contexte);
}

/**
 * Lecture directe, employée si l'aperçu des lectures sensibles est désactivé.
 *
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_telecharger_document_lire(array $args, array $contexte): array {
	$id = (int) ($args['id_document'] ?? 0);
	$ligne = sql_fetsel('titre, fichier, extension, taille, distant', 'spip_documents', 'id_document=' . $id);
	if (!$ligne) {
		return [null, 'Document ' . $id . ' introuvable.'];
	}
	include_spip('inc/autoriser');
	if (!autoriser('voir', 'document', $id)) {
		return [null, 'Vos droits ne vous permettent pas de voir ce document.'];
	}
	if ((string) $ligne['distant'] === 'oui') {
		return [null, 'Ce document est distant : récupérez-le directement à son adresse.'];
	}

	include_spip('inc/documents');
	$chemin = get_spip_doc((string) $ligne['fichier']);
	if (!$chemin || !file_exists($chemin)) {
		return [null, 'Fichier absent du serveur : le document est cassé.'];
	}
	if (filesize($chemin) > (int) _MCP_DOCUMENT_BASE64_MAX) {
		return [null, 'Document trop volumineux ('
			. mcp_medias_taille_lisible((int) filesize($chemin)) . ').'];
	}
	$contenu = file_get_contents($chemin);
	if ($contenu === false) {
		return [null, 'Lecture du fichier impossible.'];
	}

	return [[
		'id_document' => $id,
		'nom_fichier' => basename((string) $ligne['fichier']),
		'extension' => (string) $ligne['extension'],
		'taille_octets' => strlen($contenu),
		'contenu_base64' => base64_encode($contenu),
		'message' => 'Contenu du document ' . $id . ' transmis.',
	], ''];
}
