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

/** Date du commit étiqueté, au format que SVP attend. */
function date_etiquette(string $etiquette): string {
	return commande(['git', 'log', '-1', '--format=%cd', '--date=format:%Y-%m-%d %H:%M:%S', $etiquette]);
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

	// Le nom et le slogan traduits, pour que la source soit lisible avant
	// même l'installation : SVP ne peut pas lire le fichier de langue du
	// plugin tant que celui-ci n'est pas sur le site.
	$nom = DEPOT_TITRE;
	$slogan = '';
	$description = '';
	$lang = @shell_exec('git show ' . escapeshellarg($etiquette . ':lang/paquet-mcp_fr.php') . ' 2>/dev/null');
	if (is_string($lang) && $lang !== '') {
		foreach ([['mcp_nom', 'nom'], ['mcp_slogan', 'slogan'], ['mcp_description', 'description']] as [$cle, $var]) {
			if (preg_match("/'" . $cle . "'\s*=>\s*'((?:[^'\\\\]|\\\\.)*)'/s", $lang, $m)) {
				$valeur = str_replace(["\\'", '\\\\'], ["'", '\\'], $m[1]);
				$$var = $valeur;
			}
		}
	}

	$archives .= "\t\t<archive>\n"
		. "\t\t\t<zip>\n"
		. "\t\t\t\t<file>" . xml($etiquette) . ".zip</file>\n"
		. "\t\t\t\t<date>" . xml(date_etiquette($etiquette)) . "</date>\n"
		. "\t\t\t\t<source>" . xml(DEPOT_URL . '/tree/' . $etiquette) . "</source>\n"
		. "\t\t\t</zip>\n"
		. "\t\t\t<multis>\n"
		. "\t\t\t\t<nom>" . xml($nom) . "</nom>\n"
		. "\t\t\t\t<slogan>" . xml($slogan) . "</slogan>\n"
		. "\t\t\t\t<description>" . xml($description) . "</description>\n"
		. "\t\t\t</multis>\n"
		. "\t\t\t" . str_replace("\n", "\n\t\t\t", $element) . "\n"
		. "\t\t</archive>\n";
}

$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
	. "<!--\n"
	. "\tSource de plugins pour SVP, générée par tools/generer-depot.php.\n"
	. "\tNe pas modifier à la main : relancer le script après chaque étiquette.\n"
	. "-->\n"
	. "<depots>\n"
	. "\t<depot>\n"
	. "\t\t<titre>" . xml(DEPOT_TITRE) . "</titre>\n"
	. "\t\t<descriptif>" . xml(DEPOT_DESCRIPTIF) . "</descriptif>\n"
	. "\t\t<type>manuel</type>\n"
	. "\t\t<url_serveur>" . xml(DEPOT_URL) . "</url_serveur>\n"
	. "\t\t<url_brouteur>" . xml(DEPOT_URL) . "</url_brouteur>\n"
	. "\t\t<url_archives>" . xml($url_archives) . "</url_archives>\n"
	. "\t\t<url_commits>" . xml(DEPOT_URL . '/commits/main') . "</url_commits>\n"
	. "\t</depot>\n"
	. "\t<archives>\n"
	. $archives
	. "\t</archives>\n"
	. "</depots>\n";

file_put_contents('depot.xml', $xml);
printf(
	"depot.xml écrit : %d version(s) — %s\n",
	count($etiquettes),
	implode(', ', $etiquettes)
);
