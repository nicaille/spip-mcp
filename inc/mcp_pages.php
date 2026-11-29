<?php

/**
 * Serveur MCP — pages HTML servies par le point d'entrée.
 *
 * Trois pages, toutes autonomes : elles n'empruntent ni les squelettes
 * publics du site ni ceux de l'espace privé, afin de rester lisibles quelle
 * que soit la configuration et de ne jamais dépendre d'un squelette que
 * l'intégrateur aurait réécrit.
 *
 * - la page d'autorisation OAuth ;
 * - la page d'aperçu d'une action, avec validation humaine ;
 * - la page d'erreur.
 *
 * @package SPIP\MCP\Pages
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/mcp_http');
include_spip('inc/mcp_apercu');
// Ces pages sont servies depuis une action publique : les filtres d'affichage
// et de dates ne sont pas chargés d'office, il faut les demander.
include_spip('inc/filtres');
include_spip('inc/filtres_dates');

/**
 * Feuille de style commune aux pages du serveur.
 *
 * @return string
 */
function mcp_page_style(): string {
	return <<<'CSS'
		:root {
			--fond: #ffffff; --fond-2: #f5f6f8; --texte: #16181d; --texte-2: #5b6069;
			--bord: #d8dbe0; --accent: #0b5fbd; --accent-texte: #ffffff;
			--ajout: #0f6b32; --ajout-fond: #e8f6ed; --retrait: #a01222; --retrait-fond: #fdecee;
		}
		@media (prefers-color-scheme: dark) {
			:root {
				--fond: #15171c; --fond-2: #1d2027; --texte: #e8eaed; --texte-2: #a3a9b4;
				--bord: #343841; --accent: #5aa0f2; --accent-texte: #0d1117;
				--ajout: #86e0a6; --ajout-fond: #15301f; --retrait: #ffacb5; --retrait-fond: #33161a;
			}
		}
		* { box-sizing: border-box; }
		body {
			margin: 0; padding: 24px 16px 64px; background: var(--fond); color: var(--texte);
			font: 16px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
		}
		main { max-width: 760px; margin: 0 auto; }
		h1 { font-size: 1.45rem; line-height: 1.25; margin: 0 0 4px; }
		h2 { font-size: 1.1rem; margin: 28px 0 8px; }
		p.sous-titre { color: var(--texte-2); margin: 0 0 24px; }
		.carte {
			background: var(--fond-2); border: 1px solid var(--bord); border-radius: 10px;
			padding: 16px 18px; margin: 0 0 18px;
		}
		.carte h2:first-child { margin-top: 0; }
		label { display: block; font-weight: 600; margin: 14px 0 6px; }
		input[type=text], input[type=password] {
			width: 100%; padding: 11px 12px; font-size: 1rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
			border: 1px solid var(--bord); border-radius: 8px; background: var(--fond); color: var(--texte);
		}
		button, .bouton {
			display: inline-block; padding: 12px 20px; font-size: 1rem; font-weight: 600;
			border: 1px solid var(--accent); border-radius: 8px; background: var(--accent);
			color: var(--accent-texte); cursor: pointer; text-decoration: none; margin: 16px 8px 0 0;
		}
		button.secondaire, .bouton.secondaire {
			background: transparent; color: var(--texte); border-color: var(--bord);
		}
		button.danger { background: var(--retrait); border-color: var(--retrait); color: #fff; }
		table { width: 100%; border-collapse: collapse; margin: 10px 0 0; font-size: 0.94rem; }
		th, td { text-align: left; vertical-align: top; padding: 8px 10px; border-bottom: 1px solid var(--bord); }
		th { color: var(--texte-2); font-weight: 600; width: 22%; }
		td.avant { color: var(--retrait); }
		td.apres { color: var(--ajout); }
		pre {
			overflow-x: auto; padding: 12px 14px; border-radius: 8px; background: var(--fond);
			border: 1px solid var(--bord); font-size: 0.86rem; line-height: 1.5;
			font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
		}
		pre .plus { color: var(--ajout); background: var(--ajout-fond); display: block; }
		pre .moins { color: var(--retrait); background: var(--retrait-fond); display: block; }
		.vis-a-vis { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
		.vis-a-vis > div { border: 1px solid var(--bord); border-radius: 8px; padding: 12px 14px; background: var(--fond); overflow-wrap: anywhere; }
		.vis-a-vis h3 { margin: 0 0 8px; font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--texte-2); }
		@media (max-width: 620px) { .vis-a-vis { grid-template-columns: 1fr; } th { width: auto; } }
		.alerte { border-left: 4px solid var(--retrait); padding: 10px 14px; background: var(--retrait-fond); border-radius: 0 8px 8px 0; margin: 0 0 18px; }
		.succes { border-left: 4px solid var(--ajout); padding: 10px 14px; background: var(--ajout-fond); border-radius: 0 8px 8px 0; margin: 0 0 18px; }
		.liste-portees { list-style: none; padding: 0; margin: 10px 0 0; }
		.liste-portees li { padding: 6px 0 6px 26px; position: relative; }
		.liste-portees li::before { content: "✓"; position: absolute; left: 4px; color: var(--ajout); font-weight: 700; }
		code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.9em; background: var(--fond); padding: 1px 5px; border-radius: 4px; border: 1px solid var(--bord); }
		footer { margin: 32px 0 0; padding-top: 16px; border-top: 1px solid var(--bord); color: var(--texte-2); font-size: 0.85rem; }
		CSS;
}

/**
 * Enveloppe HTML commune.
 *
 * @param string $titre
 * @param string $corps
 * @param int $statut
 * @return never
 */
function mcp_page_envoyer(string $titre, string $corps, int $statut = 200) {
	$langue = substr((string) (lire_config('langue_site') ?: 'fr'), 0, 5);
	$nom_site = entites_html((string) (lire_config('nom_site') ?: ''));
	$style = mcp_page_style();
	$html = <<<HTML
		<!doctype html>
		<html lang="{$langue}">
		<head>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="robots" content="noindex, nofollow">
		<meta name="referrer" content="no-referrer">
		<title>{$titre}</title>
		<style>{$style}</style>
		</head>
		<body>
		<main>
		{$corps}
		<footer>{$nom_site} — serveur MCP</footer>
		</main>
		</body>
		</html>
		HTML;

	mcp_repondre($html, $statut, ['Content-Type' => 'text/html; charset=utf-8']);
}

/**
 * Page d'erreur.
 *
 * @param string $titre
 * @param string $message
 * @param int $statut
 * @return never
 */
function mcp_oauth_page_erreur(string $titre, string $message, int $statut = 400) {
	$titre_e = entites_html($titre);
	$message_e = entites_html($message);
	mcp_page_envoyer(
		$titre_e,
		'<h1>' . $titre_e . '</h1><div class="alerte">' . $message_e . '</div>',
		$statut
	);
}

/**
 * Page d'autorisation OAuth.
 *
 * @param array $params
 * @param array $portees
 * @param array $client
 * @param string $erreur
 * @return never
 */
function mcp_oauth_page_autorisation(array $params, array $portees, array $client, string $erreur = '') {
	$nom_site = entites_html((string) (lire_config('nom_site') ?: 'ce site'));
	$nom_client = entites_html((string) ($client['nom'] ?: 'Application MCP'));
	$horodatage = time();
	$sceau = mcp_oauth_sceau($params + ['horodatage' => $horodatage]);
	$action = entites_html(mcp_url_endpoint('autorisation'));

	$caches = '';
	foreach ($params as $nom => $valeur) {
		$caches .= '<input type="hidden" name="' . entites_html((string) $nom)
			. '" value="' . entites_html((string) $valeur) . '">' . "\n";
	}
	$caches .= '<input type="hidden" name="horodatage" value="' . $horodatage . '">' . "\n";
	$caches .= '<input type="hidden" name="sceau" value="' . entites_html($sceau) . '">' . "\n";

	$libelles = mcp_portees_disponibles();
	$liste = '';
	foreach ($portees as $portee) {
		$texte = mcp_traduire((string) ($libelles[$portee] ?? ''));
		$liste .= '<li>' . entites_html($texte !== '' ? $texte : $portee) . '</li>';
	}

	$bloc_erreur = $erreur !== ''
		? '<div class="alerte">' . entites_html($erreur) . '</div>'
		: '';

	// Si la personne est déjà connectée à l'espace privé, on lui épargne le
	// copier-coller de clé.
	$bloc_session = '';
	if (mcp_oauth_session_eligible()) {
		$qui = entites_html((string) ($GLOBALS['visiteur_session']['nom'] ?? ''));
		$bloc_session = <<<HTML
			<div class="carte">
			<h2>Autoriser avec mon compte</h2>
			<p>Vous êtes connecté·e à l’espace privé en tant que <strong>{$qui}</strong>.
			Une clé API sera créée à votre nom pour cette application, révocable à tout
			moment depuis « Clés API MCP ».</p>
			<form method="post" action="{$action}">
			{$caches}
			<input type="hidden" name="methode" value="session">
			<button type="submit">Autoriser cette application</button>
			</form>
			</div>
			HTML;
	}

	$corps = <<<HTML
		<h1>Autoriser l’accès à {$nom_site}</h1>
		<p class="sous-titre">L’application <strong>{$nom_client}</strong> demande à agir
		dans ce site SPIP en votre nom.</p>
		{$bloc_erreur}
		<div class="carte">
		<h2>Ce que l’application pourra faire</h2>
		<ul class="liste-portees">{$liste}</ul>
		<p style="color:var(--texte-2);margin:14px 0 0">Dans la limite de vos droits SPIP :
		ce que vous ne pouvez pas faire vous-même, l’application ne le pourra pas non plus.
		Toute écriture passe par un aperçu que vous verrez avant exécution.</p>
		</div>
		{$bloc_session}
		<div class="carte">
		<h2>Autoriser avec une clé API</h2>
		<form method="post" action="{$action}">
		{$caches}
		<input type="hidden" name="methode" value="cle">
		<label for="cle_api">Clé API personnelle</label>
		<input type="password" id="cle_api" name="cle_api" autocomplete="off"
		  autocapitalize="off" autocorrect="off" spellcheck="false"
		  placeholder="spipmcp_…" required>
		<p style="color:var(--texte-2);font-size:0.9rem;margin:8px 0 0">
		Créez-la dans l’espace privé : <code>Publication → Clés API MCP</code>.
		Elle ne s’affiche qu’une seule fois.</p>
		<button type="submit">Autoriser</button>
		</form>
		</div>
		HTML;

	mcp_page_envoyer('Autoriser l’accès à ' . $nom_site, $corps, $erreur !== '' ? 400 : 200);
}

/**
 * Page d'aperçu d'une action, avec validation humaine.
 *
 * L'URL porte le jeton, qui est un secret à usage unique et de courte durée.
 * Mais le clic de validation, lui, exige en plus une session de l'espace privé
 * appartenant à l'auteur de l'aperçu, ou à un administrateur : c'est ce qui
 * garantit qu'un humain, et non l'assistant, a donné son accord.
 *
 * @param string $jeton
 * @return never
 */
function mcp_page_apercu(string $jeton) {
	$morceaux = mcp_decouper_jeton($jeton, _MCP_ETIQUETTE_APERCU);
	if (!$morceaux) {
		mcp_oauth_page_erreur('Aperçu introuvable', 'Ce lien d’aperçu est illisible.', 404);
	}
	$ligne = sql_fetsel('*', 'spip_mcp_apercus', 'prefixe=' . sql_quote($morceaux['prefixe']));
	if (
		!$ligne
		|| !mcp_empreinte_egale((string) $ligne['empreinte'], mcp_empreinte($morceaux['secret'], 'apercu'))
	) {
		mcp_oauth_page_erreur('Aperçu introuvable', 'Ce lien d’aperçu n’existe pas ou plus.', 404);
	}

	$plan = (array) json_decode((string) $ligne['apercu'], true);
	$expire = strtotime((string) $ligne['date_expiration']) < time();

	// Qui regarde ?
	$id_visiteur = (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0);
	$peut_valider = false;
	if ($id_visiteur) {
		include_spip('inc/autoriser');
		$peut_valider = ($id_visiteur === (int) $ligne['id_auteur']) || autoriser('webmestre');
	}

	// Traitement du clic.
	$message = '';
	if (mcp_methode() === 'POST' && $peut_valider && !$expire) {
		$sceau_attendu = mcp_oauth_sceau([
			'apercu' => (int) $ligne['id_apercu'],
			'auteur' => $id_visiteur,
		]);
		if (!hash_equals($sceau_attendu, (string) (_request('sceau') ?? ''))) {
			$message = 'Formulaire expiré : rechargez la page.';
		} elseif ((string) (_request('decision') ?? '') === 'valider') {
			if ($ligne['statut'] === 'attente') {
				sql_updateq('spip_mcp_apercus', ['statut' => 'valide'], 'id_apercu=' . (int) $ligne['id_apercu']);
				$ligne['statut'] = 'valide';
			}
		} elseif ((string) (_request('decision') ?? '') === 'refuser') {
			sql_updateq('spip_mcp_apercus', ['statut' => 'refuse'], 'id_apercu=' . (int) $ligne['id_apercu']);
			$ligne['statut'] = 'refuse';
		}
	}

	$titre = entites_html((string) ($plan['titre'] ?? 'Action en attente'));
	$corps = '<h1>Aperçu avant exécution</h1>';
	$corps .= '<p class="sous-titre">' . $titre . '</p>';

	// Bandeau d'état.
	$etats = [
		'attente' => ['', 'En attente : rien n’a été écrit dans le site.'],
		'valide' => ['succes', 'Validé. L’assistant peut maintenant exécuter cette action une seule fois.'],
		'consomme' => ['succes', 'Cette action a été exécutée.'],
		'refuse' => ['alerte', 'Cette action a été refusée. Le jeton est définitivement inerte.'],
		'expire' => ['alerte', 'Cet aperçu a expiré.'],
	];
	$etat = $etats[(string) $ligne['statut']] ?? ['', ''];
	if ($expire && $ligne['statut'] === 'attente') {
		$etat = $etats['expire'];
	}
	if ($etat[1] !== '') {
		$classe = $etat[0] !== '' ? $etat[0] : 'carte';
		$corps .= '<div class="' . $classe . '">' . entites_html($etat[1]) . '</div>';
	}
	if ($message !== '') {
		$corps .= '<div class="alerte">' . entites_html($message) . '</div>';
	}

	// Identité de la cible.
	$corps .= '<div class="carte"><h2>Cible</h2><table>';
	$corps .= '<tr><th>Opération</th><td>' . entites_html((string) ($plan['operation'] ?? '')) . '</td></tr>';
	if (!empty($plan['objet'])) {
		$corps .= '<tr><th>Objet</th><td><code>' . entites_html((string) $plan['objet']) . '</code>';
		if (!empty($plan['id_objet'])) {
			$corps .= ' n° ' . (int) $plan['id_objet'];
		}
		$corps .= '</td></tr>';
	}
	$corps .= '<tr><th>Outil appelé</th><td><code>' . entites_html((string) $ligne['outil']) . '</code></td></tr>';
	$auteur = sql_getfetsel('nom', 'spip_auteurs', 'id_auteur=' . (int) $ligne['id_auteur']);
	$corps .= '<tr><th>Demandé par</th><td>' . entites_html((string) $auteur) . '</td></tr>';
	$corps .= '<tr><th>Demandé le</th><td>' . entites_html(
		affdate_heure((string) $ligne['date'])
	) . '</td></tr>';
	if (!empty($plan['url_objet'])) {
		$url = entites_html((string) $plan['url_objet']);
		$corps .= '<tr><th>Adresse</th><td><a href="' . $url . '">' . $url . '</a></td></tr>';
	}
	$corps .= '</table></div>';

	// Champs modifiés.
	$champs = (array) ($plan['champs'] ?? []);
	if ($champs) {
		$corps .= '<div class="carte"><h2>Modifications</h2>';
		$courts = [];
		$longs = [];
		foreach ($champs as $nom => $champ) {
			$long = mb_strlen((string) ($champ['avant'] ?? '')) > _MCP_SEUIL_DIFF
				|| mb_strlen((string) ($champ['apres'] ?? '')) > _MCP_SEUIL_DIFF;
			if ($long) {
				$longs[$nom] = $champ;
			} else {
				$courts[$nom] = $champ;
			}
		}
		if ($courts) {
			$corps .= '<table><tr><th>Champ</th><th>Actuel</th><th>Proposé</th></tr>';
			foreach ($courts as $nom => $champ) {
				$corps .= '<tr><th>' . entites_html((string) ($champ['libelle'] ?? $nom)) . '</th>'
					. '<td class="avant">' . entites_html((string) ($champ['avant'] ?? '')) . '</td>'
					. '<td class="apres">' . entites_html((string) ($champ['apres'] ?? '')) . '</td></tr>';
			}
			$corps .= '</table>';
		}
		foreach ($longs as $nom => $champ) {
			$corps .= '<h2>' . entites_html((string) ($champ['libelle'] ?? $nom)) . '</h2>';
			$corps .= mcp_page_diff_html(
				(string) ($champ['avant'] ?? ''),
				(string) ($champ['apres'] ?? '')
			);
			// Rendu typographique SPIP, pour voir le contenu tel qu'il sortira.
			if (mcp_page_champ_est_riche((string) $nom)) {
				$corps .= '<div class="vis-a-vis">'
					. '<div><h3>Rendu actuel</h3>' . mcp_page_rendre_spip((string) ($champ['avant'] ?? '')) . '</div>'
					. '<div><h3>Rendu proposé</h3>' . mcp_page_rendre_spip((string) ($champ['apres'] ?? '')) . '</div>'
					. '</div>';
			}
		}
		$corps .= '</div>';
	}

	if (!empty($plan['effets'])) {
		$corps .= '<div class="carte"><h2>Effets</h2><ul>';
		foreach ((array) $plan['effets'] as $effet) {
			$corps .= '<li>' . entites_html((string) $effet) . '</li>';
		}
		$corps .= '</ul></div>';
	}
	if (!empty($plan['avertissements'])) {
		$corps .= '<div class="alerte"><strong>À noter</strong><ul>';
		foreach ((array) $plan['avertissements'] as $avertissement) {
			$corps .= '<li>' . entites_html((string) $avertissement) . '</li>';
		}
		$corps .= '</ul></div>';
	}

	// Décision.
	if ($ligne['statut'] === 'attente' && !$expire) {
		if ($peut_valider) {
			$sceau = mcp_oauth_sceau([
				'apercu' => (int) $ligne['id_apercu'],
				'auteur' => $id_visiteur,
			]);
			$action = entites_html(mcp_url_endpoint('apercu/' . $jeton));
			$corps .= '<div class="carte"><h2>Votre décision</h2>'
				. '<form method="post" action="' . $action . '">'
				. '<input type="hidden" name="sceau" value="' . entites_html($sceau) . '">'
				. '<button type="submit" name="decision" value="valider">Valider cette action</button>'
				. '<button type="submit" name="decision" value="refuser" class="secondaire">Refuser</button>'
				. '</form></div>';
		} else {
			$retour = rawurlencode(mcp_url_endpoint('apercu/' . $jeton));
			$corps .= '<div class="carte"><h2>Validation</h2>'
				. '<p>Pour valider ou refuser, connectez-vous à l’espace privé avec le compte '
				. 'qui a demandé cette action.</p>'
				. '<a class="bouton" href="' . entites_html(mcp_url_site() . '/ecrire/?url=' . $retour)
				. '">Se connecter</a></div>';
		}
	}

	mcp_page_envoyer('Aperçu — ' . $titre, $corps, 200);
}

/**
 * Ce champ contient-il du texte à raccourcis SPIP ?
 *
 * @param string $nom
 * @return bool
 */
function mcp_page_champ_est_riche(string $nom): bool {
	return in_array($nom, ['texte', 'chapo', 'descriptif', 'ps', 'bio', 'texte_mot'], true);
}

/**
 * Rendre un texte avec les raccourcis typographiques de SPIP.
 *
 * C'est le rendu réel du contenu — raccourcis, modèles de documents, liens
 * internes — tel qu'il apparaîtra sur le site. La mise en page du squelette
 * public, elle, n'est pas reproduite.
 *
 * @param string $texte
 * @return string
 */
function mcp_page_rendre_spip(string $texte): string {
	if (trim($texte) === '') {
		return '<p style="color:var(--texte-2)"><em>vide</em></p>';
	}
	include_spip('inc/texte');
	$rendu = propre($texte);

	// Ceinture et bretelles : le texte vient d'un assistant, on ne laisse
	// passer que ce que SPIP produit lui-même.
	return (string) $rendu;
}

/**
 * Différentiel colorisé en HTML.
 *
 * @param string $avant
 * @param string $apres
 * @return string
 */
function mcp_page_diff_html(string $avant, string $apres): string {
	$diff = mcp_apercu_differentiel($avant, $apres);
	$sortie = '';
	foreach (explode("\n", $diff) as $ligne) {
		$signe = substr($ligne, 0, 1);
		$contenu = entites_html(substr($ligne, 2)) ?: '&nbsp;';
		if ($signe === '+') {
			$sortie .= '<span class="plus">+ ' . $contenu . '</span>';
		} elseif ($signe === '-') {
			$sortie .= '<span class="moins">− ' . $contenu . '</span>';
		} else {
			$sortie .= '<span>&nbsp; ' . $contenu . '</span>';
		}
	}

	return '<pre>' . $sortie . '</pre>';
}
