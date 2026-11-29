<?php

/**
 * Serveur MCP — moteur d'aperçu.
 *
 * Aucune écriture n'est possible en un seul appel. Tout outil qui modifie le
 * site fonctionne en deux temps :
 *
 * 1. l'assistant appelle l'outil sans jeton : le serveur calcule ce qui
 *    changerait, le rend lisible, l'enregistre, et renvoie un jeton. Rien
 *    n'est écrit.
 * 2. l'assistant rappelle le même outil avec le même jeton : le serveur
 *    revérifie que les arguments sont identiques, que les droits sont
 *    toujours là, et exécute.
 *
 * Deux niveaux de validation sont possibles, réglables par type d'opération :
 *
 * - « conversation » : l'aperçu affiché dans la conversation, plus la demande
 *   d'autorisation d'outil du client MCP, tiennent lieu de validation ;
 * - « clic » : le jeton reste inerte jusqu'à ce qu'un humain connecté à
 *   l'espace privé ait ouvert la page d'aperçu et cliqué sur « Valider ».
 *   C'est le réglage par défaut pour tout ce qui est irréversible.
 *
 * @package SPIP\MCP\Apercu
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_auth');

/**
 * Longueur au-delà de laquelle un champ est présenté en différentiel
 * plutôt qu'en vis-à-vis.
 */
if (!defined('_MCP_SEUIL_DIFF')) {
	define('_MCP_SEUIL_DIFF', 160);
}

/**
 * Empreinte canonique des arguments d'un appel.
 *
 * Le jeton est lié à cette empreinte : un assistant ne peut pas obtenir un
 * aperçu sur un texte anodin puis exécuter autre chose avec le même jeton.
 *
 * @param string $outil
 * @param array $arguments
 * @return string
 */
function mcp_apercu_empreinte_arguments(string $outil, array $arguments): string {
	unset($arguments['confirmation']);
	$arguments = mcp_apercu_trier_recursif($arguments);
	$canonique = json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	return hash('sha256', $outil . "\0" . (string) $canonique);
}

/**
 * Trier récursivement les clés d'un tableau, pour une empreinte stable.
 *
 * @param mixed $valeur
 * @return mixed
 */
function mcp_apercu_trier_recursif($valeur) {
	if (!is_array($valeur)) {
		return $valeur;
	}
	$valeur = array_map('mcp_apercu_trier_recursif', $valeur);
	if (!array_is_list($valeur)) {
		ksort($valeur);
	}

	return $valeur;
}

/**
 * Le plan d'action exige-t-il une validation humaine par clic ?
 *
 * @param array $plan
 * @return bool
 */
function mcp_apercu_exige_clic(array $plan): bool {
	$politique = (string) lire_config('mcp/validation', 'irreversible');
	if ($politique === 'toujours') {
		return true;
	}
	if ($politique === 'jamais') {
		return false;
	}

	// Politique par défaut : clic obligatoire dès que l'action ne se répare
	// pas d'elle-même.
	return !empty($plan['irreversible']);
}

/**
 * Enregistrer un aperçu et composer sa présentation.
 *
 * @param array $plan Plan d'action produit par l'outil.
 * @param array $contexte Contexte d'appel (auteur, clé, outil, arguments).
 * @return array Réponse MCP prête à être renvoyée.
 */
function mcp_apercu_creer(array $plan, array $contexte): array {
	$jeton = mcp_engendrer_jeton(_MCP_ETIQUETTE_APERCU);
	$exige_clic = mcp_apercu_exige_clic($plan);
	$plan['validation_humaine'] = $exige_clic;

	$duree = (int) _MCP_APERCU_DUREE;
	$id_apercu = sql_insertq('spip_mcp_apercus', [
		'prefixe' => $jeton['prefixe'],
		'empreinte' => mcp_empreinte($jeton['secret'], 'apercu'),
		'id_auteur' => (int) $contexte['id_auteur'],
		'id_cle' => (int) ($contexte['id_cle'] ?? 0),
		'outil' => (string) $contexte['outil'],
		'objet' => (string) ($plan['objet'] ?? ''),
		'id_objet' => (int) ($plan['id_objet'] ?? 0),
		'arguments' => (string) json_encode($contexte['arguments'], JSON_UNESCAPED_UNICODE),
		'empreinte_arguments' => mcp_apercu_empreinte_arguments(
			(string) $contexte['outil'],
			(array) $contexte['arguments']
		),
		'apercu' => (string) json_encode($plan, JSON_UNESCAPED_UNICODE),
		'resume' => substr((string) ($plan['titre'] ?? ''), 0, 500),
		'date' => date('Y-m-d H:i:s'),
		'date_expiration' => date('Y-m-d H:i:s', time() + $duree),
		'statut' => 'attente',
	]);

	$url_html = '';
	if ($id_apercu && lire_config('mcp/apercu_lien_html', 'oui') === 'oui') {
		$url_html = mcp_url_endpoint('apercu/' . $jeton['complet']);
	}

	$texte = mcp_apercu_rendre($plan, [
		'jeton' => $jeton['complet'],
		'outil' => (string) $contexte['outil'],
		'url_html' => $url_html,
		'expire_dans' => $duree,
		'exige_clic' => $exige_clic,
	]);

	return [
		'content' => [['type' => 'text', 'text' => $texte]],
		'structuredContent' => [
			'phase' => 'apercu',
			'execute' => false,
			'jeton' => $jeton['complet'],
			'outil' => (string) $contexte['outil'],
			'validation_humaine_requise' => $exige_clic,
			'url_apercu' => $url_html,
			'expire_le' => date('c', time() + $duree),
			'plan' => $plan,
		],
	];
}

/**
 * Relire un jeton d'aperçu et vérifier qu'il correspond bien à cet appel.
 *
 * @param string $complet
 * @param string $outil
 * @param array $arguments
 * @param array $contexte
 * @return array{0:?array,1:string} La ligne d'aperçu, ou null et un motif.
 */
function mcp_apercu_relire(string $complet, string $outil, array $arguments, array $contexte): array {
	$morceaux = mcp_decouper_jeton($complet, _MCP_ETIQUETTE_APERCU);
	if (!$morceaux) {
		return [null, 'Jeton de confirmation illisible.'];
	}
	$ligne = sql_fetsel('*', 'spip_mcp_apercus', 'prefixe=' . sql_quote($morceaux['prefixe']));
	if (!$ligne) {
		return [null, 'Jeton de confirmation inconnu.'];
	}
	if (!mcp_empreinte_egale((string) $ligne['empreinte'], mcp_empreinte($morceaux['secret'], 'apercu'))) {
		return [null, 'Jeton de confirmation invalide.'];
	}
	if ($ligne['statut'] === 'consomme') {
		return [null, 'Ce jeton a déjà été utilisé. Les jetons d’aperçu sont à usage unique.'];
	}
	if ($ligne['statut'] === 'refuse') {
		return [null, 'Cette action a été refusée dans l’espace privé.'];
	}
	if (strtotime((string) $ligne['date_expiration']) < time()) {
		sql_updateq('spip_mcp_apercus', ['statut' => 'expire'], 'id_apercu=' . (int) $ligne['id_apercu']);

		return [null, 'Jeton expiré. Demandez un nouvel aperçu.'];
	}
	if ((int) $ligne['id_auteur'] !== (int) $contexte['id_auteur']) {
		return [null, 'Ce jeton appartient à un autre auteur.'];
	}
	if ((string) $ligne['outil'] !== $outil) {
		return [null, 'Ce jeton a été émis pour l’outil ' . $ligne['outil'] . '.'];
	}
	$attendue = mcp_apercu_empreinte_arguments($outil, $arguments);
	if (!hash_equals((string) $ligne['empreinte_arguments'], $attendue)) {
		return [
			null,
			'Les arguments ont changé depuis l’aperçu. Rien n’a été exécuté : '
			. 'demandez un nouvel aperçu avec les arguments définitifs.',
		];
	}
	$plan = json_decode((string) $ligne['apercu'], true);
	if (!empty($plan['validation_humaine']) && $ligne['statut'] !== 'valide') {
		return [
			null,
			'Cette action attend une validation humaine. Ouvrez la page d’aperçu '
			. 'et cliquez sur « Valider » dans l’espace privé, puis rappelez l’outil '
			. 'avec le même jeton.',
		];
	}

	return [$ligne, ''];
}

/**
 * Marquer un aperçu comme consommé.
 *
 * @param int $id_apercu
 * @return void
 */
function mcp_apercu_consommer(int $id_apercu): void {
	sql_updateq('spip_mcp_apercus', ['statut' => 'consomme'], 'id_apercu=' . (int) $id_apercu);
}

/**
 * Composer la présentation textuelle d'un plan d'action.
 *
 * C'est ce que l'utilisateur voit dans sa conversation. On privilégie un
 * tableau avant/après lisible, un différentiel pour les textes longs, et un
 * rappel explicite que rien n'a encore été écrit.
 *
 * @param array $plan
 * @param array $options
 * @return string
 */
function mcp_apercu_rendre(array $plan, array $options = []): string {
	$lignes = [];
	$operations = [
		'creation' => 'Création',
		'modification' => 'Modification',
		'suppression' => 'Suppression',
		'statut' => 'Changement de statut',
		'deplacement' => 'Déplacement',
		'liaison' => 'Liaison',
		'traduction' => 'Traduction',
		'lecture_sensible' => 'Lecture de données sensibles',
	];
	$operation = $operations[(string) ($plan['operation'] ?? '')] ?? 'Action';

	$lignes[] = '## Aperçu — ' . $operation;
	$lignes[] = '';
	$lignes[] = '> **Rien n’a été écrit dans le site.** Ce message décrit ce qui *serait* fait.';
	$lignes[] = '';
	if (!empty($plan['titre'])) {
		$lignes[] = '**' . $plan['titre'] . '**';
		$lignes[] = '';
	}

	// Identité de la cible.
	$cible = [];
	if (!empty($plan['objet'])) {
		$cible[] = 'Objet : `' . $plan['objet'] . '`';
	}
	if (!empty($plan['id_objet'])) {
		$cible[] = 'Identifiant : `' . (int) $plan['id_objet'] . '`';
	}
	if (!empty($plan['url_objet'])) {
		$cible[] = 'Adresse : ' . $plan['url_objet'];
	}
	if ($cible) {
		$lignes[] = implode(' · ', $cible);
		$lignes[] = '';
	}

	// Champs : vis-à-vis pour les valeurs courtes.
	$champs = (array) ($plan['champs'] ?? []);
	$courts = [];
	$longs = [];
	foreach ($champs as $nom => $champ) {
		$avant = (string) ($champ['avant'] ?? '');
		$apres = (string) ($champ['apres'] ?? '');
		if (mb_strlen($avant) > _MCP_SEUIL_DIFF || mb_strlen($apres) > _MCP_SEUIL_DIFF) {
			$longs[$nom] = $champ;
		} else {
			$courts[$nom] = $champ;
		}
	}

	if ($courts) {
		$lignes[] = '| Champ | Valeur actuelle | Valeur proposée |';
		$lignes[] = '| --- | --- | --- |';
		foreach ($courts as $nom => $champ) {
			$libelle = (string) ($champ['libelle'] ?? $nom);
			$avant = mcp_apercu_cellule((string) ($champ['avant'] ?? ''));
			$apres = mcp_apercu_cellule((string) ($champ['apres'] ?? ''));
			$marque = ($avant === $apres) ? '' : ' ✎';
			$lignes[] = '| ' . $libelle . $marque . ' | ' . $avant . ' | ' . $apres . ' |';
		}
		$lignes[] = '';
	}

	foreach ($longs as $nom => $champ) {
		$libelle = (string) ($champ['libelle'] ?? $nom);
		$lignes[] = '### ' . $libelle;
		$lignes[] = '';
		$diff = mcp_apercu_differentiel(
			(string) ($champ['avant'] ?? ''),
			(string) ($champ['apres'] ?? '')
		);
		$lignes[] = '```diff';
		$lignes[] = $diff;
		$lignes[] = '```';
		$lignes[] = '';
	}

	// Effets de bord.
	if (!empty($plan['effets'])) {
		$lignes[] = '### Effets de cette action';
		$lignes[] = '';
		foreach ((array) $plan['effets'] as $effet) {
			$lignes[] = '- ' . $effet;
		}
		$lignes[] = '';
	}

	if (!empty($plan['avertissements'])) {
		$lignes[] = '### À noter';
		$lignes[] = '';
		foreach ((array) $plan['avertissements'] as $avertissement) {
			$lignes[] = '- ⚠️ ' . $avertissement;
		}
		$lignes[] = '';
	}

	if (!empty($plan['irreversible'])) {
		$lignes[] = '> ⚠️ **Action irréversible** : elle ne pourra pas être annulée depuis l’assistant.';
		$lignes[] = '';
	}

	// Rendu dans le site.
	if (!empty($options['url_html'])) {
		$lignes[] = '### Voir le rendu';
		$lignes[] = '';
		$lignes[] = 'Rendu du contenu tel qu’il sortirait des raccourcis SPIP, avec le vis-à-vis complet :';
		$lignes[] = '';
		$lignes[] = $options['url_html'];
		$lignes[] = '';
	}

	// Mode opératoire.
	$lignes[] = '### Pour exécuter';
	$lignes[] = '';
	if (!empty($options['exige_clic'])) {
		$lignes[] = 'Cette action exige une **validation humaine**. Ouvrez la page d’aperçu '
			. 'ci-dessus en étant connecté à l’espace privé, cliquez sur « Valider », '
			. 'puis rappelez l’outil avec le jeton.';
	} else {
		$lignes[] = 'Rappelez `' . (string) ($options['outil'] ?? '') . '` avec exactement les mêmes '
			. 'arguments, en ajoutant le jeton ci-dessous. Toute modification d’un argument '
			. 'invalide le jeton.';
	}
	$lignes[] = '';
	$lignes[] = '```json';
	$lignes[] = '{"confirmation": "' . (string) ($options['jeton'] ?? '') . '"}';
	$lignes[] = '```';
	$lignes[] = '';
	$minutes = (int) round(((int) ($options['expire_dans'] ?? 0)) / 60);
	$lignes[] = '_Jeton à usage unique, valable ' . $minutes . ' minutes._';

	return implode("\n", $lignes);
}

/**
 * Préparer une valeur pour une cellule de tableau Markdown.
 *
 * @param string $valeur
 * @return string
 */
function mcp_apercu_cellule(string $valeur): string {
	if ($valeur === '') {
		return '_(vide)_';
	}
	$valeur = str_replace(["\r\n", "\r"], "\n", $valeur);
	$valeur = str_replace("\n", ' ⏎ ', $valeur);
	$valeur = str_replace('|', '\\|', $valeur);
	if (mb_strlen($valeur) > _MCP_SEUIL_DIFF) {
		$valeur = mb_substr($valeur, 0, _MCP_SEUIL_DIFF) . '…';
	}

	return $valeur;
}

/**
 * Différentiel ligne à ligne entre deux textes.
 *
 * Implémenté avec la plus longue sous-séquence commune, calculée par
 * programmation dynamique. Le texte est découpé en lignes, et au-delà d'un
 * certain volume on retombe sur une comparaison par blocs pour ne pas faire
 * exploser la mémoire sur un très long article.
 *
 * @param string $avant
 * @param string $apres
 * @return string
 */
function mcp_apercu_differentiel(string $avant, string $apres): string {
	$a = mcp_apercu_lignes($avant);
	$b = mcp_apercu_lignes($apres);

	if ($a === $b) {
		return '  (aucun changement)';
	}
	// Garde-fou : au-delà de 400 lignes de chaque côté, on résume.
	if (count($a) > 400 || count($b) > 400) {
		return '- ' . count($a) . " ligne(s) remplacée(s)\n"
			. '+ ' . count($b) . ' ligne(s) proposée(s)';
	}

	$sortie = [];
	foreach (mcp_apercu_lcs_diff($a, $b) as $morceau) {
		[$signe, $ligne] = $morceau;
		$sortie[] = $signe . ' ' . $ligne;
	}
	if (!$sortie) {
		return '  (aucun changement)';
	}

	return implode("\n", $sortie);
}

/**
 * Découper un texte en lignes normalisées.
 *
 * @param string $texte
 * @return array
 */
function mcp_apercu_lignes(string $texte): array {
	$texte = str_replace(["\r\n", "\r"], "\n", $texte);

	return $texte === '' ? [] : explode("\n", $texte);
}

/**
 * Calculer un différentiel par plus longue sous-séquence commune.
 *
 * @param array $a
 * @param array $b
 * @return array Liste de couples [signe, ligne], signe valant '-', '+' ou ' '.
 */
function mcp_apercu_lcs_diff(array $a, array $b): array {
	$n = count($a);
	$m = count($b);

	// Table des longueurs de LCS.
	$table = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
	for ($i = $n - 1; $i >= 0; $i--) {
		for ($j = $m - 1; $j >= 0; $j--) {
			$table[$i][$j] = ($a[$i] === $b[$j])
				? $table[$i + 1][$j + 1] + 1
				: max($table[$i + 1][$j], $table[$i][$j + 1]);
		}
	}

	$resultat = [];
	$i = 0;
	$j = 0;
	$contexte_restant = 0;
	while ($i < $n && $j < $m) {
		if ($a[$i] === $b[$j]) {
			if ($contexte_restant > 0) {
				$resultat[] = [' ', $a[$i]];
				$contexte_restant--;
			}
			$i++;
			$j++;
		} elseif ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
			$resultat[] = ['-', $a[$i++]];
			$contexte_restant = 1;
		} else {
			$resultat[] = ['+', $b[$j++]];
			$contexte_restant = 1;
		}
	}
	while ($i < $n) {
		$resultat[] = ['-', $a[$i++]];
	}
	while ($j < $m) {
		$resultat[] = ['+', $b[$j++]];
	}

	return $resultat;
}

/**
 * Construire un plan d'action « modification » à partir d'un objet existant.
 *
 * @param string $type
 * @param int $id
 * @param array $modifications champ => nouvelle valeur
 * @param array $options
 * @return array{0:?array,1:string} Le plan, ou null et un message d'erreur.
 */
function mcp_apercu_plan_modification(string $type, int $id, array $modifications, array $options = []): array {
	$objet = mcp_objet_decrire($type);
	if (!$objet) {
		return [null, 'Type d’objet inconnu : ' . $type];
	}
	$table = $objet['table_sql'];
	$ligne = sql_fetsel('*', $table, $objet['cle_primaire'] . '=' . (int) $id);
	if (!$ligne) {
		return [null, $objet['libelle'] . ' ' . $id . ' introuvable.'];
	}

	$champs = [];
	$inchanges = [];
	foreach ($modifications as $nom => $valeur) {
		$avant = (string) ($ligne[$nom] ?? '');
		$apres = is_scalar($valeur) ? (string) $valeur : (string) json_encode($valeur, JSON_UNESCAPED_UNICODE);
		if ($avant === $apres) {
			$inchanges[] = $nom;
			continue;
		}
		$champs[$nom] = [
			'libelle' => mcp_apercu_libelle_champ($type, $nom, $objet),
			'avant' => $avant,
			'apres' => $apres,
		];
	}

	$titre_objet = $objet['champ_titre'] ? (string) ($ligne[$objet['champ_titre']] ?? '') : '';
	$plan = [
		'operation' => 'modification',
		'objet' => $type,
		'id_objet' => $id,
		'titre' => 'Modifier ' . $objet['libelle'] . ' ' . $id
			. ($titre_objet !== '' ? ' « ' . mcp_apercu_court($titre_objet) . ' »' : ''),
		'url_objet' => mcp_apercu_url_objet($type, $id),
		'champs' => $champs,
		'effets' => [],
		'avertissements' => [],
		'irreversible' => false,
		'modifications' => $modifications,
	];
	if ($inchanges) {
		$plan['avertissements'][] = 'Champs déjà à cette valeur, ils ne seront pas touchés : '
			. implode(', ', $inchanges) . '.';
	}
	if (!$champs) {
		$plan['avertissements'][] = 'Aucun champ ne change : l’exécution n’aurait aucun effet.';
	}
	if ($objet['traductions'] && !empty($ligne['id_trad'])) {
		$plan['effets'][] = 'Cet objet appartient à un groupe de traduction : '
			. 'les autres langues ne sont pas modifiées.';
	}
	foreach ((array) ($options['effets'] ?? []) as $effet) {
		$plan['effets'][] = $effet;
	}

	return [$plan, ''];
}

/**
 * Libellé lisible d'un champ.
 *
 * @param string $type
 * @param string $nom
 * @param array|null $objet
 * @return string
 */
function mcp_apercu_libelle_champ(string $type, string $nom, ?array $objet = null): string {
	$connus = [
		'titre' => 'Titre',
		'soustitre' => 'Sous-titre',
		'surtitre' => 'Surtitre',
		'descriptif' => 'Descriptif',
		'chapo' => 'Chapeau',
		'texte' => 'Texte',
		'ps' => 'Post-scriptum',
		'nom' => 'Nom',
		'nom_site' => 'Nom du site',
		'url_site' => 'Adresse du site',
		'lang' => 'Langue',
		'statut' => 'Statut',
		'id_rubrique' => 'Rubrique',
		'id_parent' => 'Rubrique parente',
		'date' => 'Date',
		'date_redac' => 'Date de rédaction',
		'email' => 'Adresse courriel',
		'bio' => 'Biographie',
		'credits' => 'Crédits',
		'titre_mot' => 'Mot-clé',
	];
	if (isset($connus[$nom])) {
		return $connus[$nom];
	}
	// Champ extra : son libellé de saisie est bien plus parlant.
	$extras = mcp_champs_extras($type);
	if (isset($extras[$nom]['options']['label'])) {
		return (string) $extras[$nom]['options']['label'];
	}

	return ucfirst(str_replace('_', ' ', $nom));
}

/**
 * Tronquer proprement une chaîne.
 *
 * @param string $valeur
 * @param int $longueur
 * @return string
 */
function mcp_apercu_court(string $valeur, int $longueur = 70): string {
	$valeur = trim(preg_replace('/\s+/u', ' ', $valeur) ?? '');

	return mb_strlen($valeur) > $longueur ? mb_substr($valeur, 0, $longueur) . '…' : $valeur;
}

/**
 * URL de consultation d'un objet, publique si elle existe, privée sinon.
 *
 * @param string $type
 * @param int $id
 * @return string
 */
function mcp_apercu_url_objet(string $type, int $id): string {
	if (!$id) {
		return '';
	}
	$objet = mcp_objet_decrire($type);
	if ($objet && $objet['page_publique'] !== '' && function_exists('generer_objet_url')) {
		$url = generer_objet_url($id, $type);
		if ($url) {
			return rtrim(mcp_url_site(), '/') . '/' . ltrim(str_replace(mcp_url_site(), '', $url), '/');
		}
	}
	if (function_exists('generer_url_ecrire_objet')) {
		return mcp_url_site() . '/' . ltrim(generer_url_ecrire_objet($type, $id), '/');
	}

	return '';
}
