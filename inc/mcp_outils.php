<?php

/**
 * Serveur MCP — registre et répartiteur d'outils.
 *
 * Le répartiteur, et lui seul, décide quand une écriture a lieu. Un outil
 * d'écriture ne fournit jamais qu'un couple de fonctions : `preparer`, qui
 * calcule ce qui changerait, et `executer`, qui applique un plan déjà
 * approuvé. Il est donc structurellement impossible qu'un outil écrive sans
 * être passé par l'aperçu.
 *
 * @package SPIP\MCP\Outils
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_auth');
include_spip('inc/mcp_objets');
include_spip('inc/mcp_apercu');
include_spip('inc/mcp_journal');

/**
 * Catalogue complet des outils, assemblé depuis les familles disponibles.
 *
 * Chaque famille vit dans `outils/mcp_<famille>.php` et expose une fonction
 * `mcp_outils_<famille>()`. Une famille peut se déclarer indisponible : les
 * outils Formidable n'apparaissent pas si le plugin n'est pas installé.
 *
 * @return array<string,array>
 */
function mcp_outils_catalogue(): array {
	static $catalogue = null;
	if ($catalogue !== null) {
		return $catalogue;
	}

	$familles = ['socle', 'rubriques', 'articles', 'objets', 'medias', 'mots', 'auteurs', 'formidable', 'faq', 'gis'];
	$catalogue = [];
	foreach ($familles as $famille) {
		include_spip('outils/mcp_' . $famille);
		$fonction = 'mcp_outils_' . $famille;
		if (!function_exists($fonction)) {
			continue;
		}
		foreach ((array) $fonction() as $nom => $definition) {
			$definition['famille'] = $famille;
			$catalogue[$nom] = $definition;
		}
	}

	// Les outils génériques sur objets détectés peuvent être désactivés.
	if (lire_config('mcp/objets_dynamiques', 'oui') !== 'oui') {
		foreach ($catalogue as $nom => $definition) {
			if (($definition['famille'] ?? '') === 'objets') {
				unset($catalogue[$nom]);
			}
		}
	}

	return $catalogue;
}

/**
 * Un outil est-il disponible sur ce site ?
 *
 * @param array $definition
 * @return bool
 */
function mcp_outil_disponible(array $definition): bool {
	if (empty($definition['disponible'])) {
		return true;
	}
	$test = $definition['disponible'];

	return is_callable($test) ? (bool) $test() : true;
}

/**
 * Liste des outils au format attendu par `tools/list`.
 *
 * @param array $contexte
 * @return array
 */
function mcp_outils_lister(array $contexte): array {
	$liste = [];
	foreach (mcp_outils_catalogue() as $nom => $definition) {
		if (!mcp_outil_disponible($definition)) {
			continue;
		}
		$portee = (string) ($definition['portee'] ?? 'lecture');
		if (!mcp_portee_autorise((array) $contexte['portee'], $portee)) {
			continue;
		}

		$proprietes = (array) ($definition['schema'] ?? []);
		$requis = (array) ($definition['requis'] ?? []);
		$ecriture = !empty($definition['ecriture']);

		// Les outils d'écriture reçoivent tous le même paramètre de confirmation.
		if ($ecriture || !empty($definition['lecture_sensible'])) {
			$proprietes['confirmation'] = [
				'type' => 'string',
				'description' => 'Jeton renvoyé par l’aperçu. À omettre au premier appel : '
					. 'le serveur renvoie alors l’aperçu de ce qui serait fait, sans rien écrire.',
			];
		}

		$liste[] = [
			'name' => $nom,
			'title' => (string) ($definition['titre'] ?? $nom),
			'description' => mcp_outil_description($definition),
			'inputSchema' => [
				'type' => 'object',
				'properties' => $proprietes ?: new stdClass(),
				'required' => array_values($requis),
				'additionalProperties' => false,
			],
			'annotations' => [
				'readOnlyHint' => !$ecriture,
				'destructiveHint' => !empty($definition['destructif']),
				'idempotentHint' => !empty($definition['idempotent']),
				'openWorldHint' => !empty($definition['monde_ouvert']),
			],
		];
	}

	return $liste;
}

/**
 * Description complète d'un outil, aperçu compris.
 *
 * @param array $definition
 * @return string
 */
function mcp_outil_description(array $definition): string {
	$description = (string) ($definition['description'] ?? '');
	if (!empty($definition['ecriture'])) {
		$description .= "\n\nDéroulement obligatoire en deux temps : appeler une première fois "
			. 'sans « confirmation » renvoie un aperçu lisible de ce qui serait modifié et un jeton ; '
			. 'rien n’est écrit. Rappeler ensuite le même outil avec les mêmes arguments et ce jeton '
			. 'exécute l’action. Présentez toujours l’aperçu à l’utilisateur et attendez son accord '
			. 'avant le second appel.';
	} elseif (!empty($definition['lecture_sensible'])) {
		$description .= "\n\nCette lecture porte sur des données personnelles ou volumineuses : "
			. 'elle passe par le même aperçu en deux temps que les écritures.';
	}

	return $description;
}

/**
 * Valider et normaliser les arguments reçus.
 *
 * @param array $definition
 * @param array $arguments
 * @return array{0:array,1:array} Arguments propres, liste d'erreurs.
 */
function mcp_outils_valider(array $definition, array $arguments): array {
	$schema = (array) ($definition['schema'] ?? []);
	$requis = (array) ($definition['requis'] ?? []);
	$erreurs = [];
	$propres = [];

	foreach ($requis as $nom) {
		if (!isset($arguments[$nom]) || $arguments[$nom] === '' || $arguments[$nom] === null) {
			$erreurs[] = 'Paramètre obligatoire manquant : ' . $nom;
		}
	}

	foreach ($arguments as $nom => $valeur) {
		if ($nom === 'confirmation') {
			$propres[$nom] = is_string($valeur) ? trim($valeur) : '';
			continue;
		}
		if (!isset($schema[$nom])) {
			$erreurs[] = 'Paramètre inconnu : ' . $nom;
			continue;
		}
		if ($valeur === null) {
			continue;
		}
		$attendu = (string) ($schema[$nom]['type'] ?? 'string');
		switch ($attendu) {
			case 'integer':
				if (!is_numeric($valeur)) {
					$erreurs[] = $nom . ' doit être un entier.';
					break;
				}
				$valeur = (int) $valeur;
				if (isset($schema[$nom]['minimum']) && $valeur < $schema[$nom]['minimum']) {
					$erreurs[] = $nom . ' doit être au moins ' . $schema[$nom]['minimum'] . '.';
					break;
				}
				if (isset($schema[$nom]['maximum']) && $valeur > $schema[$nom]['maximum']) {
					$valeur = (int) $schema[$nom]['maximum'];
				}
				$propres[$nom] = $valeur;
				break;
			case 'number':
				if (!is_numeric($valeur)) {
					$erreurs[] = $nom . ' doit être un nombre.';
					break;
				}
				$propres[$nom] = (float) $valeur;
				break;
			case 'boolean':
				$propres[$nom] = is_string($valeur)
					? in_array(strtolower($valeur), ['1', 'true', 'oui', 'on'], true)
					: (bool) $valeur;
				break;
			case 'array':
				if (!is_array($valeur)) {
					$erreurs[] = $nom . ' doit être une liste.';
					break;
				}
				$propres[$nom] = $valeur;
				break;
			case 'object':
				if (!is_array($valeur)) {
					$erreurs[] = $nom . ' doit être un objet.';
					break;
				}
				$propres[$nom] = $valeur;
				break;
			default:
				if (is_array($valeur)) {
					$erreurs[] = $nom . ' doit être une chaîne.';
					break;
				}
				$valeur = (string) $valeur;
				if (!empty($schema[$nom]['enum']) && !in_array($valeur, (array) $schema[$nom]['enum'], true)) {
					$erreurs[] = $nom . ' doit valoir : ' . implode(', ', (array) $schema[$nom]['enum']) . '.';
					break;
				}
				if (isset($schema[$nom]['maxLength']) && mb_strlen($valeur) > $schema[$nom]['maxLength']) {
					$erreurs[] = $nom . ' dépasse ' . $schema[$nom]['maxLength'] . ' caractères.';
					break;
				}
				$propres[$nom] = $valeur;
		}
	}

	return [$propres, $erreurs];
}

/**
 * Appeler un outil. Point d'entrée unique de `tools/call`.
 *
 * @param string $nom
 * @param array $arguments
 * @param array $contexte
 * @return array Résultat MCP (`content`, `structuredContent`, `isError`).
 */
function mcp_outils_appeler(string $nom, array $arguments, array $contexte): array {
	$debut = microtime(true);
	$catalogue = mcp_outils_catalogue();

	if (!isset($catalogue[$nom])) {
		return mcp_outil_erreur('Outil inconnu : ' . $nom . '. Appelez `tools/list` pour la liste exacte.');
	}
	$definition = $catalogue[$nom];

	if (!mcp_outil_disponible($definition)) {
		return mcp_outil_erreur(
			'L’outil ' . $nom . ' n’est pas disponible sur ce site : '
			. (string) ($definition['indisponible_motif'] ?? 'le plugin requis n’est pas actif.')
		);
	}

	$portee = (string) ($definition['portee'] ?? 'lecture');
	if (!mcp_portee_autorise((array) $contexte['portee'], $portee)) {
		return mcp_outil_erreur(
			'Votre clé API n’a pas la portée « ' . $portee . ' ». '
			. 'Créez une nouvelle clé dans l’espace privé si cet accès est voulu.'
		);
	}

	[$propres, $erreurs] = mcp_outils_valider($definition, $arguments);
	if ($erreurs) {
		return mcp_outil_erreur(implode("\n", $erreurs));
	}

	$contexte['outil'] = $nom;
	$contexte['arguments'] = $propres;
	$deux_temps = !empty($definition['ecriture'])
		|| (!empty($definition['lecture_sensible'])
			&& lire_config('mcp/apercu_lectures_sensibles', 'oui') === 'oui');

	// Lecture simple.
	if (!$deux_temps) {
		$lire = $definition['lire'] ?? null;
		if (!is_callable($lire)) {
			return mcp_outil_erreur('Outil ' . $nom . ' mal déclaré.');
		}
		[$donnees, $erreur] = $lire($propres, $contexte);
		if ($erreur) {
			mcp_journaliser($contexte, 'lecture', '', 0, $erreur, false, $debut);

			return mcp_outil_erreur($erreur);
		}
		if (lire_config('mcp/journal_lectures', 'oui') === 'oui') {
			mcp_journaliser($contexte, 'lecture', '', 0, 'ok', true, $debut);
		}

		return mcp_outil_succes($donnees, $definition);
	}

	// Préparation du plan : toujours recalculée sur l'état courant de la base.
	$preparer = $definition['preparer'] ?? null;
	if (!is_callable($preparer)) {
		return mcp_outil_erreur('Outil ' . $nom . ' mal déclaré.');
	}
	[$plan, $erreur] = $preparer($propres, $contexte);
	if ($erreur) {
		mcp_journaliser($contexte, 'refus', '', 0, $erreur, false, $debut);

		return mcp_outil_erreur($erreur);
	}
	if (!is_array($plan)) {
		return mcp_outil_erreur('Impossible de préparer cette action.');
	}

	// Vérification des droits SPIP, sur l'auteur incarné.
	if (!empty($plan['autorisation'])) {
		$droit = $plan['autorisation'];
		include_spip('inc/autoriser');
		$autorise = autoriser(
			(string) ($droit['faire'] ?? ''),
			(string) ($droit['type'] ?? ''),
			(int) ($droit['id'] ?? 0),
			null,
			(array) ($droit['options'] ?? [])
		);
		if (!$autorise) {
			$message = 'Droits insuffisants : votre compte SPIP n’a pas l’autorisation « '
				. (string) ($droit['faire'] ?? '') . ' » sur cet objet.';
			mcp_journaliser($contexte, 'refus', (string) ($plan['objet'] ?? ''), (int) ($plan['id_objet'] ?? 0), $message, false, $debut);

			return mcp_outil_erreur($message);
		}
	}

	$confirmation = (string) ($propres['confirmation'] ?? '');

	// Premier temps : aperçu.
	if ($confirmation === '') {
		$reponse = mcp_apercu_creer($plan, $contexte);
		mcp_journaliser(
			$contexte,
			'apercu',
			(string) ($plan['objet'] ?? ''),
			(int) ($plan['id_objet'] ?? 0),
			(string) ($plan['titre'] ?? ''),
			true,
			$debut
		);

		return $reponse;
	}

	// Second temps : exécution.
	[$apercu, $motif] = mcp_apercu_relire($confirmation, $nom, $propres, $contexte);
	if (!$apercu) {
		mcp_journaliser($contexte, 'refus', (string) ($plan['objet'] ?? ''), (int) ($plan['id_objet'] ?? 0), $motif, false, $debut);

		return mcp_outil_erreur($motif);
	}

	// L'état a-t-il bougé entre l'aperçu et maintenant ?
	$conflit = mcp_outils_detecter_conflit((array) json_decode((string) $apercu['apercu'], true), $plan);
	if ($conflit) {
		mcp_journaliser($contexte, 'refus', (string) ($plan['objet'] ?? ''), (int) ($plan['id_objet'] ?? 0), $conflit, false, $debut);

		return mcp_outil_erreur($conflit);
	}

	$executer = $definition['executer'] ?? null;
	if (!is_callable($executer)) {
		return mcp_outil_erreur('Outil ' . $nom . ' mal déclaré : exécution absente.');
	}
	[$resultat, $erreur] = $executer($plan, $propres, $contexte);
	if ($erreur) {
		mcp_journaliser($contexte, 'erreur', (string) ($plan['objet'] ?? ''), (int) ($plan['id_objet'] ?? 0), $erreur, false, $debut);

		return mcp_outil_erreur($erreur);
	}

	mcp_apercu_consommer((int) $apercu['id_apercu']);
	mcp_journaliser(
		$contexte,
		'execution',
		(string) ($plan['objet'] ?? ''),
		(int) ($resultat['id_objet'] ?? $plan['id_objet'] ?? 0),
		(string) ($plan['titre'] ?? ''),
		true,
		$debut
	);

	$structure = array_merge(['phase' => 'execution', 'execute' => true], $resultat);

	// Une lecture sensible passe par l'aperçu comme une écriture, mais ce qu'on
	// attend d'elle au second appel, ce sont les données : renvoyer un simple
	// accusé priverait l'assistant de ce qu'il venait chercher.
	if (empty($definition['ecriture'])) {
		$reponse = mcp_outil_succes($resultat, $definition);
		$reponse['structuredContent'] = $structure;

		return $reponse;
	}

	$resume = (string) ($resultat['message'] ?? 'Action exécutée.');

	return [
		'content' => [['type' => 'text', 'text' => '✅ ' . $resume]],
		'structuredContent' => $structure,
	];
}

/**
 * Comparer l'état capturé à l'aperçu et l'état courant.
 *
 * Si une valeur « avant » a changé entre-temps — quelqu'un a modifié
 * l'article depuis l'espace privé, par exemple — l'exécution est refusée
 * plutôt que d'écraser un travail qui n'était pas dans l'aperçu.
 *
 * @param array $ancien Plan enregistré lors de l'aperçu.
 * @param array $frais Plan recalculé à l'instant.
 * @return string Message de conflit, ou chaîne vide.
 */
function mcp_outils_detecter_conflit(array $ancien, array $frais): string {
	$champs_anciens = (array) ($ancien['champs'] ?? []);
	$champs_frais = (array) ($frais['champs'] ?? []);
	$divergents = [];

	foreach ($champs_anciens as $nom => $champ) {
		$avant_ancien = (string) ($champ['avant'] ?? '');
		// Le champ a disparu du plan frais : la valeur cible est désormais
		// déjà en place, donc l'état a bougé.
		if (!isset($champs_frais[$nom])) {
			if ($avant_ancien !== (string) ($champ['apres'] ?? '')) {
				$divergents[] = $nom;
			}
			continue;
		}
		if ((string) ($champs_frais[$nom]['avant'] ?? '') !== $avant_ancien) {
			$divergents[] = $nom;
		}
	}

	if (!$divergents) {
		return '';
	}

	return 'Le contenu a changé dans le site depuis l’aperçu (champs : '
		. implode(', ', $divergents) . '). Rien n’a été écrit. '
		. 'Demandez un nouvel aperçu pour voir l’état actuel.';
}

/**
 * Fabriquer un résultat d'outil en succès.
 *
 * On renvoie systématiquement les deux formes : un texte lisible pour
 * l'utilisateur, et les données structurées pour l'assistant.
 *
 * @param mixed $donnees
 * @param array $definition
 * @return array
 */
function mcp_outil_succes($donnees, array $definition = []): array {
	$texte = is_string($donnees)
		? $donnees
		: (string) json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	$resultat = ['content' => [['type' => 'text', 'text' => $texte]]];
	if (is_array($donnees)) {
		$resultat['structuredContent'] = array_is_list($donnees) ? ['resultats' => $donnees] : $donnees;
	}

	return $resultat;
}

/**
 * Fabriquer un résultat d'outil en erreur.
 *
 * On passe par `isError` plutôt que par une erreur de protocole : le modèle
 * voit le message et peut se corriger.
 *
 * @param string $message
 * @return array
 */
function mcp_outil_erreur(string $message): array {
	return [
		'content' => [['type' => 'text', 'text' => '⛔ ' . $message]],
		'isError' => true,
	];
}
