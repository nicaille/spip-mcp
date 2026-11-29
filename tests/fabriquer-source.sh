#!/usr/bin/env bash
#
# Fabriquer une source de plugins servie en local, avec toutes les versions.
#
#   tests/fabriquer-source.sh <dossier> [port]
#
# On passe par `tools/generer-depot.php`, pas par un format écrit pour
# l'occasion : c'est la source réelle qui est mise à l'épreuve, et les archives
# sont celles que GitHub produirait, au même `git archive`. La version du
# paquet.xml courant est étiquetée localement si elle ne l'est pas encore, pour
# que la version en cours de préparation figure dans la source.

set -euo pipefail

dossier=${1:?dossier de la source attendu}
port=${2:-8080}

racine=$(cd "$(dirname "$0")/.." && pwd)
mkdir -p "$dossier"
dossier=$(cd "$dossier" && pwd)
cd "$racine"

version=$(php -r 'echo (string) simplexml_load_file("paquet.xml")["version"];')

# La version en préparation doit être étiquetée sur le commit présent, sinon
# `git archive` livrerait le contenu d'une étiquette existante et le test
# porterait sur du code qui n'est pas celui qu'on vient d'écrire. On déplace
# donc l'étiquette le temps du test, et on la remet en sortant.
ancienne=
etiquette="v$version"
if cible=$(git rev-parse -q --verify "refs/tags/$etiquette^{commit}"); then
	ancienne=$cible
fi
ranger() {
	if [ -n "$ancienne" ]; then
		git -C "$racine" tag -f "$etiquette" "$ancienne" > /dev/null
	else
		git -C "$racine" tag -d "$etiquette" > /dev/null
	fi
}
if [ "$ancienne" != "$(git rev-parse HEAD)" ]; then
	echo "Étiquette $etiquette placée sur le commit présent, le temps du test."
	git tag -f "$etiquette" HEAD > /dev/null
	trap ranger EXIT
fi

# Le générateur écrit à la racine : on prend sa sortie et on remet le fichier
# du dépôt en place, pour ne pas salir l'arbre de travail.
sauvegarde=$(mktemp)
[ -f depot.xml ] && cp depot.xml "$sauvegarde"
php tools/generer-depot.php
cp depot.xml "$dossier/depot.xml"
if [ -s "$sauvegarde" ]; then cp "$sauvegarde" depot.xml; else rm -f depot.xml; fi
rm -f "$sauvegarde"

# L'archive de la version en préparation doit refléter l'arbre de travail, pas
# le dernier commit : sinon un essai lancé après une modification non commitée
# porterait sur du code déjà poussé, et dirait « tout va bien » sans avoir rien
# vu. `git stash create` fabrique un objet à partir de l'arbre sans y toucher.
arbre=$(git stash create 2> /dev/null || true)
if [ -z "$arbre" ]; then
	arbre=HEAD
else
	echo "L'arbre de travail diffère du dernier commit : c'est lui qui est mis à l'épreuve."
fi
non_suivis=$(git ls-files --others --exclude-standard)
if [ -n "$non_suivis" ]; then
	echo "Attention : des fichiers ne sont pas suivis par git et ne seront donc pas"
	echo "dans l'archive — comme ils ne seraient pas publiés :"
	printf '  %s\n' $non_suivis
fi

# Une archive par version annoncée, construite comme GitHub le ferait.
depot_nom=$(basename "$racine")
for fichier in $(grep -o '<file>[^<]*</file>' "$dossier/depot.xml" | sed 's,</*file>,,g'); do
	etiquette=${fichier%.zip}
	prefixe="$depot_nom-${etiquette#v}/"
	# La version en préparation vient de l'arbre, les précédentes de leur étiquette.
	source_archive=$etiquette
	if [ "$etiquette" = "v$version" ]; then
		source_archive=$arbre
	fi
	git archive --format=zip --prefix="$prefixe" "$source_archive" > "$dossier/$fichier"
	echo "  $fichier : $(wc -c < "$dossier/$fichier") octets (racine $prefixe)"
done

# Les archives sont servies en local, le reste de la source est inchangé.
sed -i "s,<url_archives>[^<]*</url_archives>,<url_archives>http://127.0.0.1:$port</url_archives>," "$dossier/depot.xml"

annoncees=$(grep -c '<archive ' "$dossier/depot.xml")
echo "Source prête : $annoncees version(s), servie sur le port $port."
