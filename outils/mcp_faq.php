<?php

/**
 * Serveur MCP — outils FAQ en données structurées (JSON-LD).
 *
 * Une FAQ attachée à un article ou à une rubrique, émise en `FAQPage` JSON-LD,
 * rend le contenu citable par les moteurs de recherche et les assistants.
 *
 * Plusieurs plugins SPIP rendent ce service, et ils ne stockent pas la FAQ au
 * même endroit. Plutôt que de parier sur l'un d'eux, ces outils détectent le
 * stockage au démarrage, dans cet ordre :
 *
 * 1. une déclaration explicite fournie par le pipeline `mcp_declarer_faq`,
 *    ce qui permet à n'importe quel plugin ou à un site de brancher le sien ;
 * 2. une table dédiée du genre `spip_faq` ou `spip_faqs`, repérée à ses
 *    colonnes `objet` et `id_objet` ;
 * 3. un champ extra nommé `faq`, `faq_json` ou `questions_faq`.
 *
 * Si rien n'est trouvé, les outils ne sont pas exposés et le motif est dit.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_crud');

/**
 * Déterminer où ce site range ses FAQ.
 *
 * @return array|null Description du stockage, ou null si aucun n'est reconnu.
 */
function mcp_faq_stockage(): ?array {
	static $stockage = false;
	if ($stockage !== false) {
		return $stockage;
	}

	// 1. Déclaration par pipeline : le plugin qui gère la FAQ décrit lui-même
	//    son rangement, et ces outils fonctionnent sans rien connaître de lui.
	//    On n'appelle le pipeline que si quelqu'un l'a branché : SPIP journalise
	//    une erreur à chaque appel d'un pipeline vide, et ce code tourne à
	//    chaque requête. Le test fiable est l'existence de la fonction que SPIP
	//    compile dans son cache de pipelines, comme le fait `pipeline()`.
	if (mcp_pipeline_branche('mcp_declarer_faq')) {
		$declaration = pipeline('mcp_declarer_faq', []);
		if (is_array($declaration) && !empty($declaration['genre'])) {
			return $stockage = $declaration;
		}
	}

	// 2. Table dédiée.
	foreach (['spip_faq', 'spip_faqs', 'spip_questions_faq'] as $table) {
		if (!mcp_table_existe($table)) {
			continue;
		}
		$trouver_table = charger_fonction('trouver_table', 'base');
		$desc = $trouver_table($table);
		$colonnes = array_keys((array) ($desc['field'] ?? []));
		if (in_array('objet', $colonnes, true) && in_array('id_objet', $colonnes, true)) {
			return $stockage = [
				'genre' => 'table',
				'table' => $table,
				'colonnes' => $colonnes,
				'champ_question' => mcp_faq_premiere_colonne($colonnes, ['question', 'titre', 'nom']),
				'champ_reponse' => mcp_faq_premiere_colonne($colonnes, ['reponse', 'texte', 'descriptif']),
				'champ_rang' => mcp_faq_premiere_colonne($colonnes, ['rang', 'ordre', 'position']),
			];
		}
	}

	// 3. Champ extra.
	foreach (['article', 'rubrique'] as $type) {
		foreach (array_keys(mcp_champs_extras($type)) as $nom) {
			if (in_array($nom, ['faq', 'faq_json', 'questions_faq', 'jsonld_faq'], true)) {
				return $stockage = ['genre' => 'champ', 'champ' => $nom];
			}
		}
	}

	return $stockage = null;
}

/**
 * Un pipeline est-il réellement branché par un plugin ?
 *
 * SPIP compile un pipeline en une fonction `execute_pipeline_<nom>` rangée
 * dans son cache. Un pipeline que personne n'implémente n'a pas de fonction,
 * et l'appeler quand même remplit le journal d'erreurs. La globale
 * `spip_pipeline` n'est pas peuplée sur le chemin public : c'est donc bien
 * l'existence de la fonction qu'il faut tester, après avoir chargé le cache
 * comme `pipeline()` le fait lui-même.
 *
 * @param string $nom
 * @return bool
 */
function mcp_pipeline_branche(string $nom): bool {
	$fonction = 'execute_pipeline_' . $nom;
	if (function_exists($fonction)) {
		return true;
	}
	if (defined('_CACHE_PIPELINES') && @is_readable(_CACHE_PIPELINES)) {
		include_once _CACHE_PIPELINES;
	}

	return function_exists($fonction);
}

/**
 * Première colonne présente parmi une liste de candidates.
 *
 * @param array $colonnes
 * @param array $candidates
 * @return string
 */
function mcp_faq_premiere_colonne(array $colonnes, array $candidates): string {
	foreach ($candidates as $candidate) {
		if (in_array($candidate, $colonnes, true)) {
			return $candidate;
		}
	}

	return '';
}

/**
 * Le site sait-il stocker une FAQ ?
 *
 * @return bool
 */
function mcp_faq_disponible(): bool {
	$stockage = mcp_faq_stockage();
	if (!$stockage) {
		return false;
	}
	if ($stockage['genre'] === 'table') {
		return $stockage['champ_question'] !== '' && $stockage['champ_reponse'] !== '';
	}

	return true;
}

/**
 * Déclaration des outils FAQ.
 *
 * @return array
 */
function mcp_outils_faq(): array {
	$indisponible = 'aucun plugin de FAQ en données structurées n’a été détecté sur ce site. '
		. 'Un plugin peut se déclarer par le pipeline mcp_declarer_faq.';
	$cible = [
		'objet' => [
			'type' => 'string',
			'description' => 'Type d’objet portant la FAQ (« article » ou « rubrique » le plus souvent).',
		],
		'id_objet' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Identifiant de l’objet.'],
	];

	return [

		'lire_faq' => [
			'titre' => 'Lire la FAQ d’un contenu',
			'description' => 'Renvoie les questions et réponses attachées à un article ou à '
				. 'une rubrique, dans leur ordre d’affichage.',
			'portee' => 'lecture',
			'disponible' => 'mcp_faq_disponible',
			'indisponible_motif' => $indisponible,
			'schema' => $cible,
			'requis' => ['objet', 'id_objet'],
			'lire' => 'mcp_outil_lire_faq',
			'idempotent' => true,
		],

		'definir_faq' => [
			'titre' => 'Définir la FAQ d’un contenu',
			'description' => 'Remplace entièrement la FAQ d’un contenu par la liste fournie. '
				. 'Lisez la FAQ existante d’abord : ce qui n’est pas renvoyé disparaît.',
			'portee' => 'ecriture',
			'disponible' => 'mcp_faq_disponible',
			'indisponible_motif' => $indisponible,
			'ecriture' => true,
			'schema' => array_merge($cible, [
				'questions' => [
					'type' => 'array',
					'description' => 'Liste d’objets { "question": "…", "reponse": "…" }, '
						. 'dans l’ordre d’affichage souhaité. Une liste vide efface la FAQ.',
				],
			]),
			'requis' => ['objet', 'id_objet', 'questions'],
			'preparer' => 'mcp_outil_definir_faq_preparer',
			'executer' => 'mcp_outil_definir_faq_executer',
		],
	];
}

/**
 * Lire la FAQ d'un objet, quel que soit le stockage.
 *
 * @param string $type
 * @param int $id
 * @return array Liste de couples question / réponse.
 */
function mcp_faq_lire(string $type, int $id): array {
	$stockage = mcp_faq_stockage();
	if (!$stockage) {
		return [];
	}

	if ($stockage['genre'] === 'table') {
		$ordre = $stockage['champ_rang'] ?: $stockage['champ_question'];
		$lignes = sql_allfetsel(
			'*',
			$stockage['table'],
			'objet=' . sql_quote($type) . ' AND id_objet=' . $id,
			'',
			$ordre
		);
		$faq = [];
		foreach ((array) $lignes as $ligne) {
			$faq[] = [
				'question' => (string) ($ligne[$stockage['champ_question']] ?? ''),
				'reponse' => (string) ($ligne[$stockage['champ_reponse']] ?? ''),
			];
		}

		return $faq;
	}

	// Stockage dans un champ : JSON ou sérialisé.
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [];
	}
	$brut = (string) sql_getfetsel(
		$stockage['champ'],
		$objet['table_sql'],
		$objet['cle_primaire'] . '=' . $id
	);
	if (trim($brut) === '') {
		return [];
	}
	$decode = json_decode($brut, true);
	if (!is_array($decode)) {
		$decode = @unserialize($brut);
	}
	if (!is_array($decode)) {
		return [];
	}

	return mcp_faq_normaliser($decode);
}

/**
 * Normaliser une liste de questions, quelles que soient les clés employées.
 *
 * @param array $brut
 * @return array
 */
function mcp_faq_normaliser(array $brut): array {
	$faq = [];
	foreach ($brut as $entree) {
		if (!is_array($entree)) {
			continue;
		}
		$question = (string) ($entree['question'] ?? $entree['q'] ?? $entree['titre'] ?? '');
		$reponse = (string) ($entree['reponse'] ?? $entree['r'] ?? $entree['texte'] ?? $entree['answer'] ?? '');
		if (trim($question) === '') {
			continue;
		}
		$faq[] = ['question' => $question, 'reponse' => $reponse];
	}

	return $faq;
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_lire_faq(array $args, array $contexte): array {
	$type = mcp_objet_type_normaliser((string) ($args['objet'] ?? ''));
	if (!$type) {
		return [null, 'Type d’objet inconnu : ' . (string) ($args['objet'] ?? '') . '.'];
	}
	$id = (int) ($args['id_objet'] ?? 0);
	if (mcp_crud_titre_de($type, $id) === null) {
		return [null, 'L’objet ' . $type . ' ' . $id . ' n’existe pas.'];
	}
	include_spip('inc/autoriser');
	if (!autoriser('voir', $type, $id)) {
		return [null, 'Vos droits ne vous permettent pas de voir cet objet.'];
	}

	$faq = mcp_faq_lire($type, $id);
	$stockage = mcp_faq_stockage();

	return [[
		'objet' => $type,
		'id_objet' => $id,
		'nombre_de_questions' => count($faq),
		'questions' => $faq,
		'stockage' => (string) ($stockage['genre'] ?? ''),
	], ''];
}

/**
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_definir_faq_preparer(array $args, array $contexte): array {
	$type = mcp_objet_type_normaliser((string) ($args['objet'] ?? ''));
	if (!$type) {
		return [null, 'Type d’objet inconnu : ' . (string) ($args['objet'] ?? '') . '.'];
	}
	$id = (int) ($args['id_objet'] ?? 0);
	$titre_objet = mcp_crud_titre_de($type, $id);
	if ($titre_objet === null) {
		return [null, 'L’objet ' . $type . ' ' . $id . ' n’existe pas.'];
	}

	$nouvelles = mcp_faq_normaliser((array) ($args['questions'] ?? []));
	$brutes = (array) ($args['questions'] ?? []);
	if ($brutes && !$nouvelles) {
		return [null, 'Aucune question exploitable : chaque entrée doit avoir au moins '
			. 'une clé « question ».'];
	}
	foreach ($nouvelles as $rang => $entree) {
		if (trim($entree['reponse']) === '') {
			return [null, 'La question « ' . mcp_apercu_court($entree['question'])
				. ' » n’a pas de réponse. Une FAQ sans réponse n’est pas valide en JSON-LD.'];
		}
	}

	$anciennes = mcp_faq_lire($type, $id);

	// Vis-à-vis lisible : une ligne « Q. … / R. … » par entrée.
	$avant = mcp_faq_en_texte($anciennes);
	$apres = mcp_faq_en_texte($nouvelles);

	$plan = [
		'operation' => $anciennes ? 'modification' : 'creation',
		'objet' => $type,
		'id_objet' => $id,
		'titre' => ($nouvelles ? 'Définir' : 'Effacer') . ' la FAQ de ' . $type . ' ' . $id
			. ' « ' . mcp_apercu_court((string) $titre_objet) . ' »'
			. ($nouvelles ? ' (' . count($nouvelles) . ' question(s))' : ''),
		'url_objet' => mcp_apercu_url_objet($type, $id),
		'champs' => [
			'faq' => [
				'libelle' => 'FAQ',
				'avant' => $avant,
				'apres' => $apres,
			],
		],
		'effets' => [
			'La FAQ est émise en données structurées FAQPage sur la page publique.',
		],
		'avertissements' => [],
		'irreversible' => false,
		'faq' => $nouvelles,
		'autorisation' => ['faire' => 'modifier', 'type' => $type, 'id' => $id],
	];

	if ($anciennes) {
		$combien = count($anciennes);
		$plan['avertissements'][] = $combien === 1
			? 'Remplacement total : la question actuelle est écrasée par celles fournies.'
			: 'Remplacement total : les ' . $combien . ' questions actuelles sont écrasées '
				. 'par celles fournies.';
	}
	if (!$nouvelles) {
		$plan['avertissements'][] = 'La liste fournie est vide : la FAQ sera effacée.';
		$plan['irreversible'] = true;
	}
	$sans_ponctuation = 0;
	foreach ($nouvelles as $entree) {
		if (!str_ends_with(rtrim($entree['question']), '?')) {
			$sans_ponctuation++;
		}
	}
	if ($sans_ponctuation) {
		$plan['avertissements'][] = $sans_ponctuation === 1
			? 'Une question ne se termine pas par un point d’interrogation : les moteurs '
				. 'reconnaissent mieux les vraies questions.'
			: $sans_ponctuation . ' questions ne se terminent pas par un point '
				. 'd’interrogation : les moteurs reconnaissent mieux les vraies questions.';
	}

	return [$plan, ''];
}

/**
 * Rendre une FAQ en texte, pour le vis-à-vis de l'aperçu.
 *
 * @param array $faq
 * @return string
 */
function mcp_faq_en_texte(array $faq): string {
	if (!$faq) {
		return '';
	}
	$lignes = [];
	foreach ($faq as $rang => $entree) {
		$lignes[] = 'Q' . ($rang + 1) . '. ' . $entree['question'];
		$lignes[] = 'R' . ($rang + 1) . '. ' . $entree['reponse'];
		$lignes[] = '';
	}

	return rtrim(implode("\n", $lignes));
}

/**
 * @param array $plan
 * @param array $args
 * @param array $contexte
 * @return array{0:?array,1:string}
 */
function mcp_outil_definir_faq_executer(array $plan, array $args, array $contexte): array {
	$type = (string) $plan['objet'];
	$id = (int) $plan['id_objet'];
	$faq = (array) $plan['faq'];
	$stockage = mcp_faq_stockage();
	if (!$stockage) {
		return [null, 'Aucun stockage de FAQ n’est disponible sur ce site.'];
	}

	if ($stockage['genre'] === 'table') {
		sql_delete(
			$stockage['table'],
			'objet=' . sql_quote($type) . ' AND id_objet=' . $id
		);
		$rang = 0;
		foreach ($faq as $entree) {
			$rang++;
			$champs = [
				'objet' => $type,
				'id_objet' => $id,
				$stockage['champ_question'] => $entree['question'],
				$stockage['champ_reponse'] => $entree['reponse'],
			];
			if ($stockage['champ_rang']) {
				$champs[$stockage['champ_rang']] = $rang;
			}
			if (in_array('maj', (array) $stockage['colonnes'], true)) {
				$champs['maj'] = date('Y-m-d H:i:s');
			}
			if (!sql_insertq($stockage['table'], $champs)) {
				return [null, 'Écriture de la question ' . $rang . ' impossible.'];
			}
		}
	} else {
		include_spip('action/editer_objet');
		$valeur = $faq ? (string) json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
		$erreur = objet_modifier($type, $id, [$stockage['champ'] => $valeur]);
		if ($erreur) {
			return [null, (string) $erreur];
		}
	}

	// Le cache public doit oublier la page.
	include_spip('inc/invalideur');
	if (function_exists('suivre_invalideur')) {
		suivre_invalideur("id='" . $type . '/' . $id . "'");
	}

	return [[
		'objet' => $type,
		'id_objet' => $id,
		'nombre_de_questions' => count($faq),
		'message' => $faq
			? count($faq) . ' question(s) enregistrée(s) pour ' . $type . ' ' . $id . '.'
			: 'FAQ effacée pour ' . $type . ' ' . $id . '.',
	], ''];
}
