#!/usr/bin/env bash
#
# Installer un SPIP neuf, en SQLite, sans interaction.
#
#   tests/preparer-site.sh <dossier> [version de SPIP]
#
# L'installation passe par l'installeur de SPIP lui-même, pilotée en HTTP :
# c'est le seul chemin qui pose vraiment toutes les métas et toutes les tables,
# et qui casserait si SPIP changeait sa procédure — ce qu'on veut savoir.

set -euo pipefail

site=${1:?dossier du site attendu}
version=${2:-4.4.32}
port=${PORT_SITE:-8088}
base=spip_test
login=admintest
motdepasse=MotDePasseTest42

racine=$(cd "$(dirname "$0")/.." && pwd)
site=$(mkdir -p "$site" && cd "$site" && pwd)

echo "::group::Télécharger SPIP $version"
archive="$site/../spip-$version.zip"
if [ ! -f "$archive" ]; then
	curl -fsSL -o "$archive" "https://files.spip.net/spip/archives/spip-v$version.zip"
fi
unzip -q -o "$archive" -d "$site"
mkdir -p "$site/config/bases" "$site/tmp" "$site/IMG" "$site/local" "$site/plugins/auto"
chmod -R 777 "$site/config" "$site/tmp" "$site/IMG" "$site/local" "$site/plugins"
echo "::endgroup::"

echo "::group::Installer SPIP en SQLite"
php -S "127.0.0.1:$port" -t "$site" > "$site/../serveur-site.log" 2>&1 &
pid_site=$!
trap 'kill $pid_site 2>/dev/null || true' EXIT

for _ in $(seq 1 30); do
	if curl -fsS -o /dev/null "http://127.0.0.1:$port/ecrire/?exec=install" 2> /dev/null; then break; fi
	sleep 1
done

bocal="$site/../cookies.txt"
rm -f "$bocal"
poster() {
	curl -fsS -c "$bocal" -b "$bocal" -o /dev/null "$@"
}

poster "http://127.0.0.1:$port/ecrire/?exec=install"
# 1 → 2 : le moteur SQL.
poster -d 'exec=install&etape=2&chmod=0777&server_db=sqlite3&adresse_db=&login_db=&pass_db=' \
	"http://127.0.0.1:$port/ecrire/?exec=install"
# 2 → 3 : la base, créée pour l'occasion.
poster -d "exec=install&etape=3&adresse_db=&login_db=&pass_db=&server_db=sqlite3&choix_db=new_spip&table_new=$base&tprefix=spip" \
	"http://127.0.0.1:$port/ecrire/?exec=install"
# 3 → 3b : le compte d'administration.
poster --form-string 'exec=install' --form-string 'etape=3b' \
	--form-string 'adresse_db=' --form-string 'login_db=' --form-string 'pass_db=' \
	--form-string 'server_db=sqlite3' --form-string "sel_db=$base" \
	--form-string 'nom=Compte de test' --form-string 'email=essai@example.test' \
	--form-string "login=$login" --form-string "pass=$motdepasse" --form-string "pass_verif=$motdepasse" \
	"http://127.0.0.1:$port/ecrire/?exec=install"
poster -L "http://127.0.0.1:$port/ecrire/?exec=install&etape=4"
poster -L -d 'exec=install&etape=fin' "http://127.0.0.1:$port/ecrire/?exec=install"
echo "::endgroup::"

if [ ! -f "$site/config/connect.php" ]; then
	echo "L'installation de SPIP a échoué : pas de config/connect.php." >&2
	tail -40 "$site/../serveur-site.log" >&2 || true
	exit 1
fi

code=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$port/")
echo "SPIP $version installé — la page d'accueil répond $code"
[ "$code" = "200" ] || { echo "la page d'accueil ne répond pas 200" >&2; exit 1; }
