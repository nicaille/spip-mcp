<?php

/**
 * Serveur MCP — journal d'audit.
 *
 * Toute phase est tracée : l'aperçu demandé, l'exécution, le refus, l'erreur.
 * C'est ce journal qui permet de répondre, des semaines plus tard, à la
 * question « qui a fait modifier quoi, et avec quel aperçu ? ».
 *
 * @package SPIP\MCP\Journal
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Écrire une entrée de journal.
 *
 * @param array $contexte
 * @param string $phase 'lecture', 'apercu', 'execution', 'refus', 'erreur'
 * @param string $objet
 * @param int $id_objet
 * @param string $resultat
 * @param bool $succes
 * @param float|null $debut Horodatage de départ, pour mesurer la durée.
 * @return void
 */
function mcp_journaliser(
	array $contexte,
	string $phase,
	string $objet = '',
	int $id_objet = 0,
	string $resultat = '',
	bool $succes = true,
	?float $debut = null
): void {
	$arguments = '';
	if (_MCP_JOURNAL_ARGUMENTS && !empty($contexte['arguments'])) {
		$a_journaliser = (array) $contexte['arguments'];
		// Le jeton de confirmation est un secret : on n'en garde que le préfixe.
		if (!empty($a_journaliser['confirmation'])) {
			$morceaux = explode('_', (string) $a_journaliser['confirmation']);
			$a_journaliser['confirmation'] = ($morceaux[1] ?? '') . '…';
		}
		// Les contenus binaires n'ont rien à faire dans un journal.
		if (isset($a_journaliser['content_base64'])) {
			$a_journaliser['content_base64'] = '(' . strlen((string) $a_journaliser['content_base64']) . ' octets)';
		}
		$arguments = (string) json_encode($a_journaliser, JSON_UNESCAPED_UNICODE);
		if (strlen($arguments) > 20000) {
			$arguments = substr($arguments, 0, 20000) . '…';
		}
	}

	sql_insertq('spip_mcp_journal', [
		'date' => date('Y-m-d H:i:s'),
		'id_auteur' => (int) ($contexte['id_auteur'] ?? 0),
		'id_cle' => (int) ($contexte['id_cle'] ?? 0),
		'outil' => substr((string) ($contexte['outil'] ?? ''), 0, 64),
		'phase' => substr($phase, 0, 16),
		'objet' => substr($objet, 0, 30),
		'id_objet' => $id_objet,
		'arguments' => $arguments,
		'resultat' => substr($resultat, 0, 2000),
		'succes' => $succes ? 'oui' : 'non',
		'ip' => mcp_ip(),
		'client' => mcp_client_agent(),
		'duree' => $debut ? (int) round((microtime(true) - $debut) * 1000) : 0,
	]);
}

/**
 * Purger le journal et les jetons périmés.
 *
 * @return int Nombre de lignes supprimées.
 */
function mcp_purger(): int {
	// La purge est appelée par le cron, qui n'arrive pas toujours par le même
	// chemin que les requêtes ordinaires.
	include_spip('base/abstract_sql');

	$supprimees = 0;

	$jours = max(1, (int) _MCP_JOURNAL_JOURS);
	$limite = date('Y-m-d H:i:s', time() - $jours * 86400);
	$supprimees += (int) sql_delete('spip_mcp_journal', 'date<' . sql_quote($limite));

	// Jetons OAuth expirés ou consommés depuis plus d'un jour.
	$hier = date('Y-m-d H:i:s', time() - 86400);
	$supprimees += (int) sql_delete(
		'spip_mcp_jetons',
		'date_expiration<' . sql_quote($hier)
		. ' OR (statut!=' . sql_quote('actif') . ' AND maj<' . sql_quote($hier) . ')'
	);

	// Aperçus : on garde la trace des aperçus consommés le temps du journal,
	// mais les jetons inertes partent vite.
	$supprimees += (int) sql_delete(
		'spip_mcp_apercus',
		'date_expiration<' . sql_quote($hier) . " AND statut IN ('attente','expire','refuse')"
	);
	$supprimees += (int) sql_delete(
		'spip_mcp_apercus',
		'date<' . sql_quote($limite)
	);

	// Codes d'autorisation : durée de vie très courte, on nettoie à la minute.
	sql_updateq(
		'spip_mcp_jetons',
		['statut' => 'revoque'],
		"type='code' AND statut='actif' AND date_expiration<" . sql_quote(date('Y-m-d H:i:s'))
	);

	return $supprimees;
}
