<?php

/**
 * Parcours complet du connecteur, en HTTP, avec une vraie clé API.
 *
 *   php tests/spip/connecteur.php <dossier du site>
 *
 * On tient une clé, on demande un aperçu, on vérifie que rien n'a été écrit,
 * puis on exécute avec le jeton et on vérifie que l'écriture a bien eu lieu.
 * Et surtout, on vérifie les refus : c'est là que vit la garantie. Un aperçu
 * qui écrirait quand même, un jeton rejouable ou un jeton qui accepterait
 * d'autres arguments que ceux montrés, et la promesse « rien ne part sans
 * avoir été montré » ne vaut plus rien.
 *
 * Les appels passent par le réseau, sur le point d'entrée public, comme un
 * assistant le ferait. Rien n'est court-circuité côté PHP.
 */

require __DIR__ . '/amorce.php';

include_spip('inc/mcp_http');
include_spip('inc/mcp_auth');

$echecs = 0;
$numero = 0;

/** Comparer et dire. */
function verifier(string $quoi, $attendu, $obtenu): bool {
	global $echecs;
	$ok = $attendu === $obtenu;
	printf(
		"  %s %s : %s\n",
		$ok ? '✓' : '✗',
		$quoi,
		$ok
			? (is_bool($obtenu) ? ($obtenu ? 'oui' : 'non') : (string) $obtenu)
			: 'attendu « ' . var_export($attendu, true) . ' », obtenu « ' . var_export($obtenu, true) . ' »'
	);
	if (!$ok) {
		$echecs++;
	}

	return $ok;
}

/** Vérifier qu'un texte contient ce qu'il faut, sans l'imposer au mot. */
function verifier_contient(string $quoi, string $aiguille, string $botte): bool {
	global $echecs;
	$ok = mb_stripos($botte, $aiguille) !== false;
	printf(
		"  %s %s%s\n",
		$ok ? '✓' : '✗',
		$quoi,
		$ok ? '' : ' — « ' . $aiguille . ' » absent de : ' . mb_substr(trim($botte), 0, 160)
	);
	if (!$ok) {
		$echecs++;
	}

	return $ok;
}

/** Un appel JSON-RPC sur le point d'entrée public. */
function appeler(?string $cle, string $methode, array $params = []): array {
	global $numero;
	$corps = json_encode([
		'jsonrpc' => '2.0',
		'id' => ++$numero,
		'method' => $methode,
		'params' => $params,
	], JSON_UNESCAPED_UNICODE);

	$entetes = ['Content-Type: application/json', 'Accept: application/json'];
	if ($cle !== null) {
		$entetes[] = 'Authorization: Bearer ' . $cle;
	}

	$ch = curl_init(URL_SITE . '/spip.php?action=api_mcp');
	curl_setopt_array($ch, [
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $corps,
		CURLOPT_HTTPHEADER => $entetes,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 30,
	]);
	$reponse = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);

	return [$code, json_decode((string) $reponse, true) ?: [], (string) $reponse];
}

/** Appeler un outil, et rendre son résultat MCP. */
function outil(?string $cle, string $nom, array $arguments = []): array {
	[$code, $json] = appeler($cle, 'tools/call', ['name' => $nom, 'arguments' => $arguments]);

	return [$code, $json['result'] ?? [], $json['error'] ?? null];
}

/** Le texte lisible d'un résultat d'outil. */
function texte(array $resultat): string {
	return (string) ($resultat['content'][0]['text'] ?? '');
}

// ─── Mise en place ───────────────────────────────────────────────────────────
echo "mise en place\n";

$id_rubrique = sql_getfetsel('id_rubrique', 'spip_rubriques', 'titre=' . sql_quote('Essais du connecteur'));
if (!$id_rubrique) {
	include_spip('action/editer_objet');
	$id_rubrique = objet_inserer('rubrique', 0, [
		'titre' => 'Essais du connecteur',
		'id_parent' => 0,
		'statut' => 'publie',
	]);
	sql_updateq('spip_rubriques', ['statut' => 'publie'], 'id_rubrique=' . (int) $id_rubrique);
}
echo "  rubrique d'essai : $id_rubrique\n";

// La suppression définitive est refusée par défaut : on l'autorise, comme le
// ferait une administratrice, pour pouvoir éprouver le verrou humain.
ecrire_config('mcp/suppression_definitive', 'oui');

$cle_ecriture = mcp_cle_creer((int) $compte['id_auteur'], 'Essais CI', ['lecture', 'ecriture']);
$cle_lecture = mcp_cle_creer((int) $compte['id_auteur'], 'Essais CI lecture seule', ['lecture']);
if (!$cle_ecriture || !$cle_lecture) {
	echo "ECHEC impossible de créer une clé API\n";
	exit(1);
}
echo '  clé en écriture : ' . $cle_ecriture['prefixe'] . "…\n";
echo '  clé en lecture seule : ' . $cle_lecture['prefixe'] . "…\n";

// ─── Authentification ────────────────────────────────────────────────────────
echo "\nauthentification\n";

[$code] = appeler(null, 'tools/list');
verifier('sans clé : refusé', 401, $code);

[$code] = appeler('mcp_inexistante_' . str_repeat('x', 32), 'tools/list');
verifier('clé inconnue : refusée', 401, $code);

[$code, $json] = appeler($cle_ecriture['cle'], 'initialize', [
	'protocolVersion' => '2025-06-18',
	'capabilities' => [],
	'clientInfo' => ['name' => 'banc-essai', 'version' => '1'],
]);
verifier('initialize : accepté', 200, $code);
verifier_contient('le serveur se présente', 'spip', strtolower(json_encode($json['result']['serverInfo'] ?? [])));

[$code, $json] = appeler($cle_ecriture['cle'], 'tools/list');
verifier('tools/list : accepté', 200, $code);
$outils = array_column((array) ($json['result']['tools'] ?? []), null, 'name');
printf("  · %d outils annoncés\n", count($outils));
foreach (['lister_rubriques', 'creer_article', 'supprimer_objet'] as $attendu) {
	verifier("l'outil $attendu est annoncé", true, isset($outils[$attendu]));
}
$schema_creer = (array) ($outils['creer_article']['inputSchema']['properties'] ?? []);
verifier('creer_article expose « confirmation »', true, isset($schema_creer['confirmation']));

// ─── Lecture ─────────────────────────────────────────────────────────────────
echo "\nlecture\n";

[$code, $resultat] = outil($cle_ecriture['cle'], 'lister_rubriques');
verifier('lister_rubriques : accepté', 200, $code);
verifier_contient('la rubrique d’essai est listée', 'Essais du connecteur', texte($resultat));

// ─── Aperçu : rien ne doit être écrit ────────────────────────────────────────
echo "\naperçu\n";

$titre = 'Article posé par le banc d’essai';
$arguments = [
	'id_rubrique' => (int) $id_rubrique,
	'titre' => $titre,
	'texte' => 'Corps de l’article, écrit par le parcours de vérification.',
];

$avant = (int) sql_countsel('spip_articles');
[$code, $apercu] = outil($cle_ecriture['cle'], 'creer_article', $arguments);
verifier('aperçu : accepté', 200, $code);
$structure = (array) ($apercu['structuredContent'] ?? []);
verifier('phase annoncée', 'apercu', (string) ($structure['phase'] ?? ''));
verifier('rien n’est annoncé comme exécuté', false, (bool) ($structure['execute'] ?? true));
$jeton = (string) ($structure['jeton'] ?? '');
verifier('un jeton est remis', true, $jeton !== '');
verifier_contient('l’aperçu montre le titre', $titre, texte($apercu));
verifier('aucun article créé par l’aperçu', $avant, (int) sql_countsel('spip_articles'));

// ─── Portée ──────────────────────────────────────────────────────────────────
echo "\nportée de la clé\n";

[$code, $refus] = outil($cle_lecture['cle'], 'creer_article', $arguments);
verifier('clé en lecture seule : erreur signalée', true, (bool) ($refus['isError'] ?? false));
verifier_contient('le refus parle de portée', 'portée', texte($refus));
$outils_lecture = [];
[$code, $json] = appeler($cle_lecture['cle'], 'tools/list');
$outils_lecture = array_column((array) ($json['result']['tools'] ?? []), null, 'name');
verifier('creer_article n’est pas annoncé à une clé en lecture', false, isset($outils_lecture['creer_article']));

// ─── Refus : jeton falsifié, arguments changés ───────────────────────────────
echo "\nrefus attendus\n";

$falsifie = substr($jeton, 0, -4) . 'zzzz';
[$code, $refus] = outil($cle_ecriture['cle'], 'creer_article', $arguments + ['confirmation' => $falsifie]);
verifier('jeton falsifié : erreur signalée', true, (bool) ($refus['isError'] ?? false));
verifier('aucun article créé', $avant, (int) sql_countsel('spip_articles'));

$autres = $arguments;
$autres['titre'] = 'Un titre qui n’était pas dans l’aperçu';
[$code, $refus] = outil($cle_ecriture['cle'], 'creer_article', $autres + ['confirmation' => $jeton]);
verifier('arguments changés : erreur signalée', true, (bool) ($refus['isError'] ?? false));
verifier_contient('le refus parle des arguments', 'argument', texte($refus));
verifier('toujours aucun article créé', $avant, (int) sql_countsel('spip_articles'));

// ─── Exécution ───────────────────────────────────────────────────────────────
echo "\nexécution confirmée\n";

[$code, $execution] = outil($cle_ecriture['cle'], 'creer_article', $arguments + ['confirmation' => $jeton]);
verifier('exécution : acceptée', 200, $code);
$structure = (array) ($execution['structuredContent'] ?? []);
verifier('phase annoncée', 'execution', (string) ($structure['phase'] ?? ''));
verifier('exécution confirmée', true, (bool) ($structure['execute'] ?? false));
verifier('un article de plus', $avant + 1, (int) sql_countsel('spip_articles'));

$id_article = (int) ($structure['id_objet'] ?? 0);
$article = $id_article ? sql_fetsel('*', 'spip_articles', 'id_article=' . $id_article) : null;
verifier('l’article existe en base', true, (bool) $article);
if ($article) {
	verifier('titre enregistré', $titre, (string) $article['titre']);
	verifier('rubrique respectée', (int) $id_rubrique, (int) $article['id_rubrique']);
	verifier('créé en brouillon', 'prepa', (string) $article['statut']);
}

[$code, $refus] = outil($cle_ecriture['cle'], 'creer_article', $arguments + ['confirmation' => $jeton]);
verifier('jeton rejoué : erreur signalée', true, (bool) ($refus['isError'] ?? false));
verifier_contient('le refus dit que le jeton est à usage unique', 'usage unique', texte($refus));
verifier('pas de second article', $avant + 1, (int) sql_countsel('spip_articles'));

// ─── Verrou humain sur une action irréversible ───────────────────────────────
echo "\nverrou humain\n";

$suppression = ['type' => 'article', 'id' => $id_article, 'definitif' => true];
[$code, $apercu] = outil($cle_ecriture['cle'], 'supprimer_objet', $suppression);
$structure = (array) ($apercu['structuredContent'] ?? []);
verifier('aperçu de suppression : accepté', 200, $code);
verifier('validation humaine exigée', true, (bool) ($structure['validation_humaine_requise'] ?? false));
$jeton_suppression = (string) ($structure['jeton'] ?? '');

[$code, $refus] = outil($cle_ecriture['cle'], 'supprimer_objet', $suppression + ['confirmation' => $jeton_suppression]);
verifier('exécution sans clic : erreur signalée', true, (bool) ($refus['isError'] ?? false));
verifier_contient('le refus renvoie à l’espace privé', 'privé', texte($refus));
verifier('l’article est toujours là', true, (bool) sql_countsel('spip_articles', 'id_article=' . $id_article));

// Le clic, tel que la page privée le pose.
$morceaux = mcp_decouper_jeton($jeton_suppression, _MCP_ETIQUETTE_APERCU);
sql_updateq(
	'spip_mcp_apercus',
	['statut' => 'valide'],
	'prefixe=' . sql_quote((string) ($morceaux['prefixe'] ?? ''))
);
echo "  · validation posée, comme le fait la page privée\n";

[$code, $execution] = outil($cle_ecriture['cle'], 'supprimer_objet', $suppression + ['confirmation' => $jeton_suppression]);
$structure = (array) ($execution['structuredContent'] ?? []);
verifier('exécution après clic : acceptée', 200, $code);
verifier('exécution confirmée', true, (bool) ($structure['execute'] ?? false));
verifier('l’article a disparu', 0, (int) sql_countsel('spip_articles', 'id_article=' . $id_article));

// ─── Journal d'audit ─────────────────────────────────────────────────────────
echo "\njournal d'audit\n";

foreach (['apercu', 'execution', 'refus'] as $phase) {
	verifier(
		"des lignes « $phase » sont journalisées",
		true,
		(int) sql_countsel('spip_mcp_journal', 'phase=' . sql_quote($phase)) > 0
	);
}
verifier(
	'le journal attribue les appels à la clé',
	true,
	(int) sql_countsel('spip_mcp_journal', 'id_cle=' . (int) $cle_ecriture['id_cle']) > 0
);

// ─── Révocation ──────────────────────────────────────────────────────────────
echo "\nrévocation\n";

mcp_cle_revoquer((int) $cle_ecriture['id_cle']);
[$code] = appeler($cle_ecriture['cle'], 'tools/list');
verifier('clé révoquée : refusée', 401, $code);

echo "\n";
if ($echecs) {
	printf("%d vérification(s) du connecteur ont échoué.\n", $echecs);
	exit(1);
}
echo "Le connecteur a passé tout le parcours.\n";
