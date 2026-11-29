#!/usr/bin/env bash
#
# Installer le plugin sur un SPIP neuf, depuis une source de plugins, et
# vérifier que ce qui en sort est utilisable.
#
#   tests/verifier.sh [version de SPIP]
#
# Quatre parcours :
#   A. installation neuve de la version en préparation ;
#   B. mise à jour depuis la version précédente, si la source en annonce une ;
#   C. le connecteur répond, et rien n'a protesté dans le journal de SPIP ;
#   D. une clé API, un aperçu, une écriture confirmée — et les refus.
#
# Ces parcours existent parce que `php -l` ne les voit pas : les trois défauts
# corrigés en 1.0.1 et 1.0.2 passaient la syntaxe sans broncher et rendaient le
# plugin inutilisable une fois installé.

set -euo pipefail

version_spip=${1:-4.4.32}
port_site=${PORT_SITE:-8088}
port_source=${PORT_SOURCE:-8080}
export PORT_SITE=$port_site PORT_SOURCE=$port_source

racine=$(cd "$(dirname "$0")/.." && pwd)
travail=${DOSSIER_ESSAIS:-$(mktemp -d)}
mkdir -p "$travail"
source_dir="$travail/source"
echec=0

nettoyer() {
	for pid in ${pid_source:-} ${pid_site:-}; do
		kill "$pid" 2> /dev/null || true
	done
}
trap nettoyer EXIT

verifier() {
	local quoi=$1 attendu=$2 obtenu=$3
	if [ "$obtenu" = "$attendu" ]; then
		echo "  ✓ $quoi : $obtenu"
	else
		echo "  ✗ $quoi : attendu « $attendu », obtenu « $obtenu »"
		echec=1
	fi
}

etape() {
	php "$racine/tests/spip/etape.php" "$site" "$@"
}

# La source, servie en local, avec toutes les versions annoncées.
echo "::group::Fabriquer la source de plugins"
bash "$racine/tests/fabriquer-source.sh" "$source_dir" "$port_source"
php -S "127.0.0.1:$port_source" -t "$source_dir" > "$travail/serveur-source.log" 2>&1 &
pid_source=$!
sleep 1
curl -fsS -o /dev/null "http://127.0.0.1:$port_source/depot.xml"
version_preparee=$(php -r 'echo (string) simplexml_load_file("'"$racine"'/paquet.xml")["version"];')
nb_versions=$(grep -c '<archive ' "$source_dir/depot.xml")
echo "version en préparation : $version_preparee — $nb_versions version(s) dans la source"
echo "::endgroup::"

preparer() {
	site="$travail/$1"
	bash "$racine/tests/preparer-site.sh" "$site" "$version_spip"
	php -S "127.0.0.1:$port_site" -t "$site" > "$travail/serveur-$1.log" 2>&1 &
	pid_site=$!
	sleep 1
	curl -fsS -o /dev/null "http://127.0.0.1:$port_site/"
}

arreter_site() {
	kill "${pid_site:-}" 2> /dev/null || true
	pid_site=
	sleep 1
}

# ─── A. Installation neuve ───────────────────────────────────────────────────
echo "::group::A. Installation neuve de $version_preparee"
preparer site-a
etape source
etape installer derniere
etape tables
etat=$(etape etat)
echo "état : $etat"
verifier "tables créées" "tables=5/5" "$(echo "$etat" | grep -o 'tables=[0-9]*/[0-9]*')"
verifier "version installée" "version=$version_preparee" "$(echo "$etat" | grep -o 'version=[0-9.]*')"
verifier "plugin actif" "actif=oui" "$(echo "$etat" | grep -o 'actif=[a-z]*')"
cron=$(etape cron)
verifier "tâche de purge déclarée" "tache=3600" "$(echo "$cron" | grep -o 'tache=[0-9-]*')"
verifier "tâche de purge résoluble" "fonction=genie_mcp_purger_dist" "$(echo "$cron" | grep -o 'fonction=[a-z_-]*')"
etape purger > /dev/null && echo "  ✓ la purge s'exécute" || { echo "  ✗ la purge échoue"; echec=1; }
echo "::endgroup::"

echo "::group::C. Le connecteur répond"
for chemin in metadonnees/ressource metadonnees/serveur; do
	code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port_site/spip.php?action=api_mcp&arg=$chemin")
	verifier "GET $chemin" "200" "$code"
done
entetes=$(curl -s -D - -o /dev/null -H 'Content-Type: application/json' \
	-d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' \
	"http://127.0.0.1:$port_site/spip.php?action=api_mcp")
verifier "JSON-RPC sans jeton" "401" "$(printf '%s' "$entetes" | sed -n 's,^HTTP/1.1 \([0-9]*\).*,\1,p' | head -1)"
if printf '%s' "$entetes" | grep -qi 'WWW-Authenticate: Bearer.*resource_metadata='; then
	echo "  ✓ en-tête WWW-Authenticate conforme"
else
	echo "  ✗ en-tête WWW-Authenticate absent ou incomplet"
	echec=1
fi
echo "::endgroup::"

echo "::group::D. Clé API, aperçu, écriture confirmée"
if php "$racine/tests/spip/connecteur.php" "$site"; then
	echo "  ✓ le parcours du connecteur est passé"
else
	echo "  ✗ le parcours du connecteur a échoué"
	echec=1
fi
echo "::endgroup::"

echo "::group::Le journal de SPIP"
journal="$site/tmp/log/spip.log"
if [ -f "$journal" ] && grep -iE 'mcp' "$journal" | grep -iqE 'erreur|fatal'; then
	echo "  ✗ le journal de SPIP signale des erreurs :"
	grep -iE 'mcp' "$journal" | grep -iE 'erreur|fatal' | tail -5 | sed 's/^/      /'
	echec=1
else
	echo "  ✓ aucune erreur dans le journal de SPIP"
fi
arreter_site
echo "::endgroup::"

# ─── B. Mise à jour ──────────────────────────────────────────────────────────
if [ "$nb_versions" -lt 2 ]; then
	echo "B. Mise à jour : une seule version dans la source, parcours sans objet."
else
	echo "::group::B. Mise à jour depuis la version précédente"
	preparer site-b
	etape source
	etape installer precedente
	etape tables
	echo "avant : $(etape etat)"
	etape temoin > /dev/null 2>&1 || echo "  (témoin non posé : la version précédente n'a pas de tables)"
	: > "$site/tmp/log/spip.log" 2> /dev/null || true
	etape maj
	etape tables
	etat=$(etape etat)
	echo "après : $etat"
	verifier "tables après mise à jour" "tables=5/5" "$(echo "$etat" | grep -o 'tables=[0-9]*/[0-9]*')"
	verifier "version après mise à jour" "version=$version_preparee" "$(echo "$etat" | grep -o 'version=[0-9.]*')"
	verifier "plus de mise à jour en attente" "maj=-" "$(echo "$etat" | grep -o 'maj=[^ ]*')"
	temoin=$(etape temoin-verifier)
	if printf '%s' "$temoin" | grep -q 'temoin=1'; then
		verifier "ligne conservée" "temoin=1" "$(echo "$temoin" | grep -o 'temoin=[0-9]*')"
		verifier "réglage conservé" "reglage=non" "$(echo "$temoin" | grep -o 'reglage=[a-z-]*')"
	else
		echo "  · témoin non posé avant la mise à jour, conservation non vérifiable"
	fi
	if grep -iE 'mcp' "$site/tmp/log/spip.log" 2> /dev/null | grep -iqE 'erreur|fatal'; then
		echo "  ✗ la mise à jour a laissé des erreurs dans le journal :"
		grep -iE 'mcp' "$site/tmp/log/spip.log" | grep -iE 'erreur|fatal' | tail -5 | sed 's/^/      /'
		echec=1
	else
		echo "  ✓ aucune erreur dans le journal pendant la mise à jour"
	fi
	arreter_site
	echo "::endgroup::"
fi

echo
if [ "$echec" = 0 ]; then
	echo "Tout est passé, sur SPIP $version_spip."
	exit 0
fi

# Sur un runner, les journaux disparaissent avec la machine : on les sort ici.
echo "Des vérifications ont échoué, sur SPIP $version_spip." >&2
for fichier in "$travail"/*/tmp/log/*.log "$travail"/serveur-*.log; do
	[ -f "$fichier" ] || continue
	echo "::group::${fichier#$travail/}"
	tail -40 "$fichier"
	echo "::endgroup::"
done
exit 1
