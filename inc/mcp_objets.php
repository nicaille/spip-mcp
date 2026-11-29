<?php

/**
 * Serveur MCP — détection des objets éditoriaux du site.
 *
 * Le serveur ne connaît pas à l'avance la liste des contenus d'un site SPIP :
 * il l'apprend à chaque démarrage en interrogeant les déclarations du cœur et
 * des plugins installés (`lister_tables_objets_sql()`). Un site qui ajoute
 * « Événements », « Produits » ou « Fiches patrimoine » voit ces objets
 * apparaître dans les outils sans qu'une ligne de code ne change ici.
 *
 * De la déclaration SPIP, on dérive :
 * - un schéma JSON par objet (types, champs modifiables, obligations) ;
 * - la liste des statuts réellement possibles ;
 * - les relations de parenté ;
 * - les capacités annexes : langue, traductions, logo, documents, mots-clés.
 *
 * @package SPIP\MCP\Objets
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Champs jamais exposés en écriture, quels que soient les objets.
 *
 * @return array
 */
function mcp_champs_interdits(): array {
	return [
		'maj', 'pass', 'htpass', 'low_sec', 'alea_actuel', 'alea_futur',
		'cookie_oubli', 'backup_cles', 'id_secteur', 'popularite', 'visites',
		'referers', 'compteur_visites', 'export', 'prefs', 'webmestre',
	];
}

/**
 * Détecter tous les objets éditoriaux exploitables du site.
 *
 * @param bool $force Recalculer même si un résultat est déjà en cache mémoire.
 * @return array<string,array> type d'objet => description normalisée
 */
function mcp_objets_detecter(bool $force = false): array {
	static $cache = null;
	if ($cache !== null && !$force) {
		return $cache;
	}

	include_spip('base/objets');
	$exclues = array_filter(array_map('trim', explode(',', (string) _MCP_OBJETS_EXCLUS)));
	$refuses = (array) lire_config('mcp/objets_refuses', []);

	$detectes = [];
	$tables = lister_tables_objets_sql();
	if (!is_array($tables)) {
		return $cache = [];
	}

	foreach ($tables as $table_sql => $infos) {
		if (!is_array($infos) || in_array($table_sql, $exclues, true)) {
			continue;
		}
		// Les tables du plugin lui-même et tout ce qui n'a pas de clé primaire
		// simple sont hors jeu.
		if (str_starts_with($table_sql, 'spip_mcp_')) {
			continue;
		}
		$type = (string) ($infos['type'] ?? '');
		if ($type === '' || in_array($type, $refuses, true)) {
			continue;
		}
		$cle_primaire = id_table_objet($type);
		if (!$cle_primaire || empty($infos['field'][$cle_primaire])) {
			continue;
		}

		$detectes[$type] = mcp_objet_normaliser($type, $table_sql, $infos);
	}

	ksort($detectes);

	return $cache = $detectes;
}

/**
 * Normaliser la déclaration SPIP d'un objet en description exploitable.
 *
 * @param string $type
 * @param string $table_sql
 * @param array $infos
 * @return array
 */
function mcp_objet_normaliser(string $type, string $table_sql, array $infos): array {
	$cle_primaire = (string) id_table_objet($type);
	$interdits = mcp_champs_interdits();

	// Deux sources, deux rôles. La déclaration (`lister_tables_objets_sql`)
	// porte la sémantique éditoriale : champs éditables, statuts, titre,
	// parentés. La table réelle (`trouver_table`) porte la vérité sur ce qui
	// existe. Les deux divergent dès qu'un site ajoute un champ avec Champs
	// Extras, qui crée la colonne sans l'inscrire dans la déclaration — et
	// divergent aussi quand un plugin déclare des colonnes que son
	// installation n'a pas encore créées.
	$champs_declares = (array) ($infos['field'] ?? []);
	$champs_reels = mcp_colonnes_reelles($table_sql);
	// Sans table installée, on se rabat sur la déclaration et on le signale.
	$table_installee = $champs_reels !== [];
	$champs_sql = $table_installee ? $champs_reels : $champs_declares;
	$editables = (array) ($infos['champs_editables'] ?? []);

	// Statuts réellement déclarés pour cet objet.
	$statuts = [];
	if (!empty($infos['statut_textes_instituer']) && is_array($infos['statut_textes_instituer'])) {
		foreach ($infos['statut_textes_instituer'] as $code => $chaine) {
			$statuts[(string) $code] = (string) $chaine;
		}
	} elseif (isset($champs_sql['statut'])) {
		$statuts = ['prepa' => '', 'prop' => '', 'publie' => '', 'refuse' => '', 'poubelle' => ''];
	}

	// Parenté : SPIP la déclare sous forme de liste de couples type/champ.
	$parents = [];
	foreach ((array) ($infos['parent'] ?? []) as $parent) {
		if (!empty($parent['champ'])) {
			$parents[] = [
				'type' => (string) ($parent['type'] ?? ''),
				'champ' => (string) $parent['champ'],
			];
		}
	}
	if (!$parents && isset($champs_sql['id_rubrique'])) {
		$parents[] = ['type' => 'rubrique', 'champ' => 'id_rubrique'];
	}

	$description = [
		'type' => $type,
		'table_sql' => $table_sql,
		'cle_primaire' => $cle_primaire,
		'libelle' => mcp_objet_libelle($infos, $type),
		'libelle_pluriel' => mcp_objet_libelle($infos, $type, true),
		'genre' => mcp_objet_genre($infos),
		'modifiable' => ($infos['editable'] ?? '') === 'oui' && $editables !== [],
		'principale' => ($infos['principale'] ?? '') === 'oui',
		'page_publique' => (string) ($infos['page'] ?? ''),
		'champs_sql' => array_keys($champs_sql),
		'table_installee' => $table_installee,
		// Colonnes présentes en base mais absentes de la déclaration : c'est la
		// signature d'un champ ajouté au site, typiquement par Champs Extras.
		'champs_hors_declaration' => array_values(array_diff(
			array_keys($champs_reels),
			array_keys($champs_declares)
		)),
		// Colonnes déclarées mais absentes de la base : écrire dedans échouerait.
		'champs_declares_absents' => $table_installee
			? array_values(array_diff(array_keys($champs_declares), array_keys($champs_reels)))
			: [],
		'champs_modifiables' => [],
		'champs_editables_declares' => array_values(array_diff($editables, $interdits)),
		'champs' => [],
		'statuts' => $statuts,
		'champ_statut' => isset($champs_sql['statut']) ? 'statut' : '',
		'parents' => $parents,
		'champ_titre' => mcp_objet_champ_titre($infos, $champs_sql),
		'champ_date' => (string) ($infos['date'] ?? (isset($champs_sql['date']) ? 'date' : '')),
		'multilingue' => isset($champs_sql['lang']),
		'traductions' => isset($champs_sql['id_trad']),
		'champs_recherche' => array_keys((array) ($infos['rechercher_champs'] ?? [])),
		'declare_par' => mcp_objet_origine($table_sql),
	];

	$description['champs_modifiables'] = mcp_objet_champs_modifiables($type, $description);

	// Description champ par champ, en préférant le type réel de la colonne au
	// type déclaré lorsque les deux existent.
	foreach ($champs_sql as $nom => $sql) {
		if (in_array($nom, $interdits, true) || $nom === $cle_primaire) {
			continue;
		}
		$description['champs'][$nom] = mcp_champ_decrire((string) $nom, (string) $sql, $description);
		if (in_array($nom, $description['champs_hors_declaration'], true)) {
			$description['champs'][$nom]['hors_declaration'] = true;
		}
	}

	// Capacités annexes, déduites de ce qui est installé sur le site.
	$description['capacites'] = mcp_objet_capacites($type, $table_sql, $champs_sql);

	return $description;
}

/**
 * Colonnes réellement présentes dans une table, d'après la base.
 *
 * `trouver_table()` interroge le schéma réel, là où `lister_tables_objets_sql()`
 * ne rend que les déclarations. Renvoie un tableau vide si la table n'existe
 * pas encore : un plugin peut être actif avant que son installation ait créé
 * ses tables.
 *
 * @param string $table_sql
 * @return array<string,string> nom de colonne => déclaration SQL
 */
function mcp_colonnes_reelles(string $table_sql): array {
	static $cache = [];
	if (isset($cache[$table_sql])) {
		return $cache[$table_sql];
	}
	$trouver_table = charger_fonction('trouver_table', 'base');
	$desc = $trouver_table($table_sql);

	return $cache[$table_sql] = (array) ($desc['field'] ?? []);
}

/**
 * Quels champs d'un objet le connecteur accepte-t-il d'écrire ?
 *
 * La règle de SPIP est plus permissive qu'on ne croit : quand on passe un
 * tableau `$set` à `objet_modifier()`, `collecter_requests()` l'emploie tel
 * quel — `champs_editables` n'est pas consulté — et `objet_modifier_champs()`
 * ne retient ensuite que les colonnes réellement présentes dans la table.
 * Autrement dit, tout champ existant est techniquement inscriptible.
 *
 * On applique donc une politique explicite, plus prudente que SPIP mais sans
 * écarter les champs propres au site :
 *
 * - la colonne doit exister en base ;
 * - elle ne doit pas figurer dans la liste des champs jamais exposés ;
 * - elle ne doit pas être la clé primaire, ni un champ à workflow ou à
 *   parenté, qui ont leurs propres outils ;
 * - et elle doit être soit déclarée éditable par le plugin qui fournit
 *   l'objet, soit un champ extra déclaré, soit une colonne absente de la
 *   déclaration — ce qui est précisément la signature d'un champ ajouté au
 *   site par Champs Extras ou à la main.
 *
 * @param string $type
 * @param array $description Description en cours de construction.
 * @return array
 */
function mcp_objet_champs_modifiables(string $type, array $description): array {
	$candidats = (array) $description['champs_modifiables'];
	if (!$candidats) {
		$candidats = [];
	}
	// Déclarés éditables par le plugin qui fournit l'objet.
	$autorises = (array) ($description['champs_editables_declares'] ?? []);
	// Champs extras déclarés pour ce type.
	$autorises = array_merge($autorises, array_keys(mcp_champs_extras($type)));
	// Colonnes hors déclaration : par construction, ce ne sont pas des champs
	// du cœur, mais des ajouts propres à ce site.
	$autorises = array_merge($autorises, (array) $description['champs_hors_declaration']);

	// Champs que SPIP protège lui-même, et qui ont des outils dédiés ici.
	$reserves = array_filter([
		$description['cle_primaire'],
		$description['champ_statut'],
		'id_trad',
		'langue_choisie',
		'statut',
		'id_parent',
		'id_rubrique',
		'id_secteur',
	]);
	foreach ($description['parents'] as $parent) {
		$reserves[] = $parent['champ'];
	}

	$existants = array_keys(mcp_colonnes_reelles($description['table_sql']));
	if (!$existants) {
		$existants = (array) $description['champs_sql'];
	}

	$retenus = array_intersect(
		array_unique($autorises),
		$existants
	);
	$retenus = array_diff($retenus, mcp_champs_interdits(), $reserves);

	return array_values($retenus);
}

/**
 * Déduire le champ portant le titre lisible de l'objet.
 *
 * SPIP déclare parfois une expression SQL (`nom AS titre`) : on en extrait la
 * colonne réelle.
 *
 * @param array $infos
 * @param array $champs_sql
 * @return string
 */
function mcp_objet_champ_titre(array $infos, array $champs_sql): string {
	$titre = (string) ($infos['titre'] ?? '');
	if ($titre !== '') {
		if (preg_match('/^\s*([a-z_0-9]+)\s+AS\s+titre/i', $titre, $trouve)) {
			if (isset($champs_sql[$trouve[1]])) {
				return $trouve[1];
			}
		}
	}
	foreach (['titre', 'nom', 'libelle'] as $candidat) {
		if (isset($champs_sql[$candidat])) {
			return $candidat;
		}
	}

	return '';
}

/**
 * Libellé traduit d'un type d'objet.
 *
 * @param array $infos
 * @param string $type
 * @param bool $pluriel
 * @return string
 */
function mcp_objet_libelle(array $infos, string $type, bool $pluriel = false): string {
	$cle = (string) ($pluriel ? ($infos['texte_objets'] ?? '') : ($infos['texte_objet'] ?? ''));
	$traduit = mcp_traduire($cle);
	if ($traduit !== '') {
		return $traduit;
	}

	return $pluriel ? $type . 's' : $type;
}

/**
 * Genre grammatical d'un type d'objet, d'après ses chaînes de langue.
 *
 * SPIP ne déclare pas le genre. Mais tout objet est fourni par un plugin, et ce
 * plugin traduit des libellés qui portent le déterminant : « Créer une fiche »,
 * « Ajouter un auteur », « Créer un point géolocalisé ». On lit donc le genre
 * dans ces chaînes, dans la langue courante, ce qui évite d'écrire « Fiche 1
 * créé » là où il faut « créée ».
 *
 * Hors du français, aucun déterminant ne se détache ainsi : la fonction rend
 * alors une chaîne vide et l'appelant retombe sur une formulation neutre.
 *
 * @param array $infos Déclaration SPIP de l'objet.
 * @return string 'f', 'm', ou chaîne vide si indéterminable.
 */
function mcp_objet_genre(array $infos): string {
	// Les libellés qui parlent de l'objet portent un déterminant : « Créer une
	// fiche », « Modifier le document », « Logo du dépôt », « Modifier cette
	// réponse ». On les lit dans l'ordre où ils sont les plus fiables.
	$cles = [
		'texte_creer',
		'texte_ajouter',
		'texte_creer_associer',
		'info_1_objet',
		'texte_modifier',
		'texte_logo_objet',
	];
	// « l' », « les » et « des » ne disent rien du genre : ils sont absents.
	$determinants = [
		'cette' => 'f',
		'de la' => 'f',
		'une' => 'f',
		'la' => 'f',
		'cet' => 'm',
		'ce' => 'm',
		'du' => 'm',
		'un' => 'm',
		'le' => 'm',
	];

	foreach ($cles as $cle) {
		$texte = mcp_traduire((string) ($infos[$cle] ?? ''));
		if ($texte === '') {
			continue;
		}
		// Le premier déterminant rencontré est celui de l'objet : dans
		// « Créer et associer une rubrique », c'est bien « une » qui compte.
		$meilleur = null;
		$genre = '';
		foreach ($determinants as $mot => $g) {
			$motif = '/(?:^|\s)' . preg_quote($mot, '/') . '\s/ui';
			if (preg_match($motif, $texte, $trouve, PREG_OFFSET_CAPTURE)) {
				$position = (int) $trouve[0][1];
				if ($meilleur === null || $position < $meilleur) {
					$meilleur = $position;
					$genre = $g;
				}
			}
		}
		if ($genre !== '') {
			return $genre;
		}
	}

	return '';
}

/**
 * Accorder un participe passé au genre d'un objet.
 *
 * @param string $genre 'f', 'm' ou vide.
 * @param string $masculin Forme masculine, par exemple « créé ».
 * @param string $neutre Formulation de repli quand le genre est inconnu.
 * @return string
 */
function mcp_accorder(string $genre, string $masculin, string $neutre): string {
	if ($genre === 'm') {
		return $masculin;
	}
	if ($genre === 'f') {
		return $masculin . 'e';
	}

	return $neutre;
}

/**
 * Quel plugin (ou le cœur) déclare cette table ?
 *
 * @param string $table_sql
 * @return string
 */
function mcp_objet_origine(string $table_sql): string {
	$coeur = [
		'spip_articles', 'spip_rubriques', 'spip_auteurs', 'spip_documents',
		'spip_mots', 'spip_groupes_mots', 'spip_syndic', 'spip_syndic_articles',
		'spip_breves', 'spip_forum', 'spip_messages', 'spip_types_documents',
	];
	if (in_array($table_sql, $coeur, true)) {
		return 'spip';
	}

	return 'plugin';
}

/**
 * Capacités annexes d'un objet, déduites des plugins présents.
 *
 * @param string $type
 * @param string $table_sql
 * @param array $champs_sql
 * @return array
 */
function mcp_objet_capacites(string $type, string $table_sql, array $champs_sql): array {
	$capacites = [];

	if (isset($champs_sql['lang'])) {
		$capacites[] = 'langue';
	}
	if (isset($champs_sql['id_trad'])) {
		$capacites[] = 'traduction';
	}
	if (isset($champs_sql['statut'])) {
		$capacites[] = 'workflow';
	}

	// Dans le mécanisme de liens de SPIP, c'est l'objet *source* qui porte la
	// table de liaison : les mots-clés se lient par `spip_mots_liens`, les
	// documents par `spip_documents_liens`. On teste donc l'associabilité de la
	// source, et la déclaration qui autorise cette cible.
	include_spip('action/editer_liens');
	$associable = static function (string $source): bool {
		return !function_exists('objet_associable') || (bool) objet_associable($source);
	};

	// Documents joints : règle exacte du plugin Médias, qui autorise les
	// articles d'office et les autres objets selon le réglage du site.
	if (mcp_table_existe('spip_documents_liens') && $associable('document')) {
		$declares = array_filter(array_map('trim', explode(',', (string) lire_config('documents_objets', ''))));
		if ($type === 'article' || in_array($table_sql, $declares, true)) {
			$capacites[] = 'documents';
		}
	}
	// Mots-clés : seulement si au moins un groupe s'applique à cette table.
	if (mcp_table_existe('spip_mots_liens') && $associable('mot') && mcp_groupes_mots_pour($type)) {
		$capacites[] = 'mots';
	}
	// Auteurs liés.
	if (mcp_table_existe('spip_auteurs_liens') && $associable('auteur')) {
		$capacites[] = 'auteurs';
	}
	// Géolocalisation : le plugin GIS tient la liste des objets géolocalisables
	// dans sa propre configuration. Une table de liaison ne suffit pas.
	if (mcp_table_existe('spip_gis_liens') && $associable('gis')) {
		$declares = (array) lire_config('gis/gis_objets', []);
		if (in_array($table_sql, $declares, true)) {
			$capacites[] = 'gis';
		}
	}
	// Champs extras déclarés sur cet objet.
	if (mcp_champs_extras_disponibles() && mcp_champs_extras($type)) {
		$capacites[] = 'champs_extras';
	}

	return $capacites;
}

/**
 * Y a-t-il au moins un groupe de mots-clés déclaré pour ce type d'objet ?
 *
 * Le plugin Mots range dans `tables_liees` des noms au format `table_objet()`,
 * donc sans le préfixe : « articles », « rubriques ». On accepte aussi la forme
 * préfixée, que l'on rencontre sur des sites où la valeur a été posée à la main
 * ou par une version ancienne.
 *
 * @param string $type Type d'objet.
 * @return bool
 */
function mcp_groupes_mots_pour(string $type): bool {
	static $groupes = null;
	if ($groupes === null) {
		$groupes = [];
		if (mcp_table_existe('spip_groupes_mots')) {
			foreach ((array) sql_allfetsel('tables_liees', 'spip_groupes_mots') as $ligne) {
				foreach (explode(',', (string) $ligne['tables_liees']) as $table) {
					$table = trim($table);
					if ($table !== '') {
						$groupes[$table] = true;
					}
				}
			}
		}
	}

	return isset($groupes[table_objet($type)]) || isset($groupes[table_objet_sql($type)]);
}

/**
 * Une table existe-t-elle réellement dans la base ?
 *
 * @param string $table_sql
 * @return bool
 */
function mcp_table_existe(string $table_sql): bool {
	static $connues = [];
	if (isset($connues[$table_sql])) {
		return $connues[$table_sql];
	}
	$trouver_table = charger_fonction('trouver_table', 'base');
	$desc = $trouver_table($table_sql);

	return $connues[$table_sql] = (bool) ($desc && !empty($desc['field']));
}

/**
 * Le plugin Champs Extras est-il actif ?
 *
 * @return bool
 */
function mcp_champs_extras_disponibles(): bool {
	return function_exists('champs_extras_objet') || test_plugin_actif('CHAMPS_EXTRAS');
}

/**
 * Champs extras déclarés pour un type d'objet.
 *
 * @param string $type
 * @return array<string,array> nom du champ => saisie
 */
function mcp_champs_extras(string $type): array {
	if (!mcp_champs_extras_disponibles()) {
		return [];
	}
	if (!function_exists('champs_extras_objet')) {
		include_spip('inc/cextras');
	}
	if (!function_exists('champs_extras_objet')) {
		return [];
	}
	$table = table_objet_sql($type);
	$extras = champs_extras_objet($table);

	return is_array($extras) ? $extras : [];
}

/**
 * Décrire un champ : type JSON, contrainte de longueur, rôle éditorial.
 *
 * @param string $nom
 * @param string $sql Déclaration SQL telle que SPIP la donne.
 * @param array $objet Description de l'objet en cours de construction.
 * @return array
 */
function mcp_champ_decrire(string $nom, string $sql, array $objet): array {
	$bas = strtolower($sql);
	$champ = [
		'type' => 'string',
		'sql' => $sql,
		'modifiable' => in_array($nom, (array) $objet['champs_modifiables'], true),
	];

	if (preg_match('/^\s*(tiny|small|medium|big)?int|^\s*integer|^\s*bigint/', $bas)) {
		$champ['type'] = 'integer';
	} elseif (preg_match('/^\s*(double|float|decimal|numeric)/', $bas)) {
		$champ['type'] = 'number';
	} elseif (str_contains($bas, 'datetime') || str_contains($bas, 'timestamp')) {
		$champ['type'] = 'string';
		$champ['format'] = 'date-time';
		$champ['exemple'] = '2026-03-14 09:30:00';
	} elseif (preg_match('/^\s*date\b/', $bas)) {
		$champ['type'] = 'string';
		$champ['format'] = 'date';
	} elseif (preg_match("/^\s*enum\s*\(([^)]*)\)/i", $sql, $trouve)) {
		$champ['type'] = 'string';
		$valeurs = array_map(
			static fn($v) => trim($v, " '\""),
			explode(',', $trouve[1])
		);
		$champ['valeurs'] = array_values(array_filter($valeurs, static fn($v) => $v !== ''));
	} elseif (preg_match('/varchar\s*\(\s*(\d+)/i', $sql, $trouve)) {
		$champ['longueur_max'] = (int) $trouve[1];
	} elseif (preg_match('/char\s*\(\s*(\d+)/i', $sql, $trouve)) {
		$champ['longueur_max'] = (int) $trouve[1];
	}

	// Rôles éditoriaux reconnus.
	if ($nom === $objet['champ_titre']) {
		$champ['role'] = 'titre';
	} elseif ($nom === 'statut') {
		$champ['role'] = 'statut';
		if ($objet['statuts']) {
			$champ['valeurs'] = array_keys($objet['statuts']);
		}
		$champ['modifiable'] = false;
		$champ['note'] = 'Passer par l’outil de changement de statut, qui respecte le workflow SPIP.';
	} elseif ($nom === 'lang') {
		$champ['role'] = 'langue';
		$champ['exemple'] = 'fr';
	} elseif ($nom === 'id_trad') {
		$champ['role'] = 'groupe_traduction';
		$champ['modifiable'] = false;
	} elseif (preg_match('/^id_/', $nom)) {
		$champ['role'] = 'relation';
	} elseif (in_array($nom, ['texte', 'chapo', 'descriptif', 'ps', 'bio'], true)) {
		$champ['role'] = 'texte_riche';
		$champ['note'] = 'Accepte les raccourcis typographiques SPIP.';
	}

	foreach ($objet['parents'] as $parent) {
		if ($parent['champ'] === $nom) {
			$champ['role'] = 'parent';
			$champ['objet_lie'] = $parent['type'];
		}
	}

	return $champ;
}

/**
 * Description d'un seul objet, ou null s'il n'est pas exposé.
 *
 * @param string $type
 * @return array|null
 */
function mcp_objet_decrire(string $type): ?array {
	$type = mcp_objet_type_normaliser($type);
	if (!$type) {
		return null;
	}
	$objets = mcp_objets_detecter();

	return $objets[$type] ?? null;
}

/**
 * Normaliser un type d'objet fourni par l'assistant.
 *
 * Accepte « articles », « spip_articles », « article » : SPIP sait résoudre
 * ses propres surnoms.
 *
 * @param string $entree
 * @return string Chaîne vide si rien ne correspond.
 */
function mcp_objet_type_normaliser(string $entree): string {
	$entree = trim(strtolower($entree));
	if ($entree === '') {
		return '';
	}
	$objets = mcp_objets_detecter();

	// 1. Le type exact.
	if (isset($objets[$entree])) {
		return $entree;
	}

	// 2. La résolution de SPIP, qui connaît les surnoms déclarés par les
	//    plugins. Attention : `objet_type()` ne signale pas l'échec, il rend
	//    son argument débarrassé de son préfixe et de son « s » final. Il faut
	//    donc toujours vérifier que ce qu'il rend existe vraiment, sans quoi
	//    « nexistepas » deviendrait un type « nexistepa » parfaitement
	//    imaginaire.
	include_spip('base/objets');
	$type = (string) objet_type($entree);
	if ($type !== '' && isset($objets[$type])) {
		return $type;
	}

	// 3. Un pluriel simple que SPIP n'aurait pas résolu.
	$singulier = rtrim($entree, 's');
	if ($singulier !== '' && isset($objets[$singulier])) {
		return $singulier;
	}

	// 4. Un nom de table, avec ou sans le préfixe.
	foreach ($objets as $nom => $objet) {
		if ($objet['table_sql'] === $entree || $objet['table_sql'] === 'spip_' . $entree) {
			return $nom;
		}
	}

	return '';
}

/**
 * Propriétés de schéma JSON pour les champs qu'un site a ajoutés à un objet.
 *
 * Les familles d'outils spécialisées — articles, rubriques, mots-clés, auteurs,
 * documents, points géolocalisés — énumèrent leurs champs, ce qui leur permet
 * de les décrire finement. Mais un site qui ajoute un champ avec Champs Extras
 * attend de le retrouver là, et pas seulement dans les outils génériques. On
 * complète donc leur schéma avec les colonnes propres au site.
 *
 * @param string $type
 * @param array $deja Noms déjà présents dans le schéma de l'outil.
 * @return array
 */
function mcp_schema_champs_ajoutes(string $type, array $deja = []): array {
	include_spip('inc/mcp_apercu');
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [];
	}
	$extras = mcp_champs_extras($type);
	$proprietes = [];
	foreach ((array) $objet['champs_hors_declaration'] as $nom) {
		if (in_array($nom, $deja, true) || !in_array($nom, (array) $objet['champs_modifiables'], true)) {
			continue;
		}
		$champ = (array) ($objet['champs'][$nom] ?? []);
		$libelle = mcp_apercu_libelle_champ($type, $nom, $objet);
		$explication = (string) ($extras[$nom]['options']['explication'] ?? '');
		$proprietes[$nom] = array_filter([
			'type' => (string) ($champ['type'] ?? 'string'),
			'description' => $libelle . ' — champ propre à ce site'
				. ($explication !== '' ? ' : ' . $explication : '.'),
			'maxLength' => $champ['longueur_max'] ?? null,
			'enum' => $champ['valeurs'] ?? null,
		], static fn($v) => $v !== null);
	}

	return $proprietes;
}

/**
 * Retenir, parmi les arguments reçus, les champs d'un objet à écrire.
 *
 * Réunit les champs qu'un outil spécialisé énumère et ceux que le site a
 * ajoutés, puis ne garde que ce que la politique d'écriture autorise.
 *
 * @param string $type
 * @param array $args Arguments de l'appel.
 * @param array $fixes Champs énumérés par l'outil.
 * @return array
 */
function mcp_champs_demandes(string $type, array $args, array $fixes): array {
	$objet = mcp_objet_decrire($type);
	$ajoutes = $objet ? array_keys(mcp_schema_champs_ajoutes($type, $fixes)) : [];
	$noms = array_merge($fixes, $ajoutes);

	return array_intersect_key($args, array_flip($noms));
}

/**
 * Inventaire court de tous les objets détectés, pour l'outil de découverte.
 *
 * @return array
 */
function mcp_objets_inventaire(): array {
	$inventaire = [];
	foreach (mcp_objets_detecter() as $type => $objet) {
		$inventaire[] = [
			'type' => $type,
			'libelle' => $objet['libelle'],
			'libelle_pluriel' => $objet['libelle_pluriel'],
			'table_sql' => $objet['table_sql'],
			'modifiable' => $objet['modifiable'],
			'statuts' => array_keys($objet['statuts']),
			'parents' => array_column($objet['parents'], 'type'),
			'capacites' => $objet['capacites'],
			'origine' => $objet['declare_par'],
			'nombre' => mcp_objet_compter($type),
		];
	}

	return $inventaire;
}

/**
 * Compter les enregistrements d'un objet, sans faire échouer la découverte
 * si la table n'est pas réellement installée.
 *
 * @param string $type
 * @return int|null
 */
function mcp_objet_compter(string $type): ?int {
	$table = table_objet_sql($type);
	if (!$table || !mcp_table_existe($table)) {
		return null;
	}
	$compte = sql_countsel($table);

	return $compte === false ? null : (int) $compte;
}

/**
 * Liste des plugins actifs, utile au diagnostic et à l'outil `site_decrire`.
 *
 * @return array<string,string> préfixe => version
 */
function mcp_plugins_actifs(): array {
	$liste = [];
	if (function_exists('liste_plugin_actifs')) {
		foreach ((array) liste_plugin_actifs() as $prefixe => $infos) {
			$liste[strtolower((string) $prefixe)] = (string) ($infos['version'] ?? '');
		}
	}
	ksort($liste);

	return $liste;
}
