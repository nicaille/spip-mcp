<?php

/**
 * Génère `depot.xml`, la source de plugins que SVP sait consommer.
 *
 * À lancer depuis la racine du dépôt, après avoir posé une étiquette :
 *
 *     git tag -a v1.0.1 -m "…" && php tools/generer-depot.php
 *
 * Le script lit les étiquettes `v*` du dépôt et, pour chacune, le `paquet.xml`
 * tel qu'il était à cette étiquette. Chaque version publiée figure donc dans
 * la source avec ses propres métadonnées — compatibilité SPIP comprise — et
 * SVP propose à chaque site la plus récente qu'il peut installer.
 *
 * L'archive téléchargée est celle que GitHub produit pour l'étiquette. SVP
 * reconstitue son adresse en collant `url_archives` et le nom du fichier,
 * puis retire le dossier racine du zip au déballage.
 *
 * Aucune dépendance : PHP et git suffisent.
 */

const DEPOT_TITRE = 'Serveur MCP pour SPIP';
const DEPOT_DESCRIPTIF = 'Source de mise à jour du plugin Serveur MCP, '
	. 'qui expose un site SPIP comme serveur Model Context Protocol.';
const DEPOT_URL = 'https://github.com/nicaille/spip-mcp';

/**
 * Exécuter une commande et rendre sa sortie, ou mourir avec le message d'erreur.
 */
function commande(array $arguments): string {
	$commande = implode(' ', array_map('escapeshellarg', $arguments));
	exec($commande . ' 2>&1', $sortie, $code);
	if ($code !== 0) {
		fwrite(STDERR, "Échec de : $commande\n" . implode("\n", $sortie) . "\n");
		exit(1);
	}

	return implode("\n", $sortie);
}

/** Étiquettes de version, de la plus ancienne à la plus récente. */
function etiquettes(): array {
	$brut = commande(['git', 'tag', '--list', 'v*', '--sort=v:refname']);
	$liste = array_values(array_filter(array_map('trim', explode("\n", $brut))));

	return $liste;
}

/** Le `paquet.xml` tel qu'il était à une étiquette donnée. */
function paquet_a_etiquette(string $etiquette): string {
	return commande(['git', 'show', $etiquette . ':paquet.xml']);
}

/**
 * Date du commit étiqueté, en secondes depuis 1970.
 *
 * SVP attend un horodatage dans `<date>` : il le passe tel quel à `date()`
 * pour remplir `maj_archive`. Une date déjà formatée y provoque une erreur.
 */
function horodatage_etiquette(string $etiquette): string {
	return commande(['git', 'log', '-1', '--format=%ct', $etiquette]);
}

/** Date du commit étiqueté, au format que SVP range dans `date_modif`. */
function date_etiquette(string $etiquette): string {
	return commande(['git', 'log', '-1', '--format=%cd', '--date=format:%Y-%m-%d %H:%M:%S', $etiquette]);
}

/**
 * Poids de l'archive de l'étiquette, en octets.
 *
 * GitHub produit ses archives avec `git archive` ; on la fabrique donc ici de
 * la même façon, avec le même dossier racine, pour annoncer un poids juste
 * sans télécharger quoi que ce soit. Au pire le chiffre affiché par SPIP est
 * un peu à côté : il ne sert qu'à informer.
 */
function poids_archive(string $etiquette): string {
	$prefixe = basename(depot_github()) . '-' . ltrim($etiquette, 'v') . '/';
	$commande = 'git archive --format=zip --prefix=' . escapeshellarg($prefixe)
		. ' ' . escapeshellarg($etiquette) . ' | wc -c';
	exec($commande, $sortie, $code);
	if ($code !== 0 || !isset($sortie[0])) {
		return '0';
	}

	return trim($sortie[0]);
}

/** Nom du dépôt GitHub, pour composer l'adresse des archives. */
function depot_github(): string {
	$distant = commande(['git', 'remote', 'get-url', 'origin']);
	if (preg_match('#github\.com[:/]([^/]+/[^/.]+)#', $distant, $trouve)) {
		return $trouve[1];
	}
	fwrite(STDERR, "Le dépôt distant « origin » n'est pas sur GitHub : $distant\n");
	exit(1);
}

/** Échapper du texte pour un contenu XML. */
function xml(string $texte): string {
	return htmlspecialchars($texte, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Langues pour lesquelles l'étiquette fournit un fichier de langue du paquet.
 *
 * Le français d'abord : c'est la langue de référence du plugin, celle que SPIP
 * retient quand la langue de la personne n'est pas traduite.
 */
function langues_a_etiquette(string $etiquette): array {
	exec('git ls-tree --name-only ' . escapeshellarg($etiquette . ':lang') . ' 2>/dev/null', $sortie, $code);
	if ($code !== 0) {
		return [];
	}
	$langues = [];
	foreach ($sortie as $fichier) {
		if (preg_match('#^paquet-mcp_([a-z_]+)\.php$#', trim($fichier), $trouve)) {
			$langues[] = $trouve[1];
		}
	}
	usort($langues, fn($a, $b) => $a === 'fr' ? -1 : ($b === 'fr' ? 1 : strcmp($a, $b)));

	return $langues;
}

/** Le nom, le slogan et la description, lus dans un fichier de langue du paquet. */
function chaines_paquet(string $etiquette, string $langue): array {
	exec('git show ' . escapeshellarg($etiquette . ':lang/paquet-mcp_' . $langue . '.php') . ' 2>/dev/null', $sortie, $code);
	if ($code !== 0) {
		return [];
	}
	$source = implode("\n", $sortie);
	$chaines = [];
	foreach (['nom', 'slogan', 'description'] as $champ) {
		if (preg_match("/'mcp_" . $champ . "'\s*=>\s*'((?:[^'\\\\]|\\\\.)*)'/s", $source, $trouve)) {
			$chaines[$champ] = str_replace(["\\'", '\\\\'], ["'", '\\'], $trouve[1]);
		}
	}

	return $chaines;
}

/**
 * Rendre une valeur traduite pour `<multis>`.
 *
 * Du texte simple quand le plugin n'a qu'une langue ; un `<multi>`, que SPIP
 * sait rendre dans la langue de la personne, quand il en a plusieurs.
 */
function multi(array $par_langue): string {
	$par_langue = array_filter($par_langue, fn($valeur) => trim($valeur) !== '');
	if (!$par_langue) {
		return '';
	}
	if (count($par_langue) === 1) {
		return xml(reset($par_langue));
	}
	$rendu = '';
	foreach ($par_langue as $langue => $valeur) {
		$rendu .= '[' . $langue . ']' . xml($valeur);
	}

	return '<multi>' . $rendu . '</multi>';
}

// ---------------------------------------------------------------------------

$etiquettes = etiquettes();
if (!$etiquettes) {
	fwrite(STDERR, "Aucune étiquette « v* » dans ce dépôt. Posez-en une avant de générer la source :\n");
	fwrite(STDERR, "  git tag -a v1.0.0 -m 'Première version'\n");
	exit(1);
}

$github = depot_github();
$url_archives = 'https://github.com/' . $github . '/archive/refs/tags';

$archives = '';
foreach ($etiquettes as $etiquette) {
	$paquet = trim(paquet_a_etiquette($etiquette));
	// On ne garde que l'élément <paquet> : SVP le relit avec son propre
	// lecteur de paquet.xml, attributs compris.
	if (!preg_match('#<paquet\b.*</paquet>#ims', $paquet, $trouve)) {
		fwrite(STDERR, "Pas d'élément <paquet> dans le paquet.xml de $etiquette, étiquette ignorée.\n");
		continue;
	}
	$element = $trouve[0];

	// Le nom, le slogan et la description traduits, pour que la source soit
	// lisible avant même l'installation : SVP ne peut pas lire les fichiers de
	// langue du plugin tant que celui-ci n'est pas sur le site.
	$traduit = ['nom' => [], 'slogan' => [], 'description' => []];
	foreach (langues_a_etiquette($etiquette) as $langue) {
		foreach (chaines_paquet($etiquette, $langue) as $champ => $valeur) {
			$traduit[$champ][$langue] = $valeur;
		}
	}
	if (!$traduit['nom']) {
		$traduit['nom'] = ['fr' => DEPOT_TITRE];
	}

	// L'attribut `dtd` est indispensable : sans lui SVP relit l'archive avec le
	// lecteur de `plugin.xml`, ne trouve rien, et écarte la version faute de
	// compatibilité déclarée.
	$archives .= '<archive id="' . xml($etiquette) . '" dtd="paquet">' . "\n"
		. "<zip>\n"
		. "\t<file>" . xml($etiquette) . ".zip</file>\n"
		. "\t<size>" . xml(poids_archive($etiquette)) . "</size>\n"
		. "\t<date>" . xml(horodatage_etiquette($etiquette)) . "</date>\n"
		. "\t<last_commit>" . xml(date_etiquette($etiquette)) . "</last_commit>\n"
		. "\t<source>" . xml(DEPOT_URL . '/tree/' . $etiquette) . "</source>\n"
		. "</zip>\n"
		. "<multis>\n"
		. "\t<nom>" . multi($traduit['nom']) . "</nom>\n"
		. "\t<slogan>" . multi($traduit['slogan']) . "</slogan>\n"
		. "\t<description>" . multi($traduit['description']) . "</description>\n"
		. "</multis>\n"
		. $element . "\n"
		. "</archive>\n\n";
}

// Le fichier n'a pas de racine unique : SVP le lit à coups d'expressions
// régulières, et cherche `<depot>` par `<depot[^>]*>`, qui attraperait un
// `<depots>` englobant. C'est le format du dépôt officiel de la zone SPIP.
$xml = "<!--\n"
	. "\tSource de plugins pour SVP, générée par tools/generer-depot.php.\n"
	. "\tNe pas modifier à la main : relancer le script après chaque étiquette.\n"
	. "-->\n"
	. "<depot>\n"
	. "\t<titre>" . xml(DEPOT_TITRE) . "</titre>\n"
	. "\t<descriptif>" . xml(DEPOT_DESCRIPTIF) . "</descriptif>\n"
	. "\t<type>manuel</type>\n"
	. "\t<url_serveur>" . xml(DEPOT_URL) . "</url_serveur>\n"
	. "\t<url_brouteur>" . xml(DEPOT_URL) . "</url_brouteur>\n"
	. "\t<url_archives>" . xml($url_archives) . "</url_archives>\n"
	. "\t<url_commits>" . xml(DEPOT_URL . '/commits/main') . "</url_commits>\n"
	. "</depot>\n"
	. "<archives>\n"
	. $archives
	. "</archives>\n";

file_put_contents('depot.xml', $xml);
printf(
	"depot.xml écrit : %d version(s) — %s\n",
	count($etiquettes),
	implode(', ', $etiquettes)
);
