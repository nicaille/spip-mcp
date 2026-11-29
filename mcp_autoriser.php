<?php

/**
 * Serveur MCP — autorisations.
 *
 * @package SPIP\MCP\Autorisations
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Point d'entrée du pipeline d'autorisations.
 *
 * @pipeline autoriser
 * @return void
 */
function mcp_autoriser() {
}

/**
 * Qui peut gérer ses propres clés API ?
 *
 * Par défaut les administrateurs et les rédacteurs, selon le réglage
 * « statuts autorisés » de la configuration du plugin.
 *
 * @param string $faire
 * @param string $type
 * @param int|null $id
 * @param array $qui
 * @param array $opt
 * @return bool
 */
function autoriser_mcp_cles_dist($faire, $type, $id, $qui, $opt) {
	$statuts = (array) lire_config('mcp/statuts_autorises', ['0minirezo', '1comite']);

	return in_array((string) ($qui['statut'] ?? ''), $statuts, true);
}

/**
 * Qui peut créer une clé API ?
 *
 * @param string $faire
 * @param string $type
 * @param int|null $id
 * @param array $qui
 * @param array $opt
 * @return bool
 */
function autoriser_mcpcle_creer_dist($faire, $type, $id, $qui, $opt) {
	return autoriser_mcp_cles_dist($faire, $type, $id, $qui, $opt);
}

/**
 * Qui peut révoquer une clé API ?
 *
 * La sienne, toujours. Celle d'autrui, seulement un webmestre : révoquer une
 * clé coupe l'accès de quelqu'un d'autre, cela ne s'improvise pas.
 *
 * @param string $faire
 * @param string $type
 * @param int|null $id
 * @param array $qui
 * @param array $opt
 * @return bool
 */
function autoriser_mcpcle_supprimer_dist($faire, $type, $id, $qui, $opt) {
	$id = (int) $id;
	if (!$id) {
		return false;
	}
	$proprietaire = (int) sql_getfetsel('id_auteur', 'spip_mcp_cles', 'id_cle=' . $id);
	if ($proprietaire && $proprietaire === (int) ($qui['id_auteur'] ?? 0)) {
		return true;
	}

	return autoriser('webmestre', '', 0, $qui);
}

/**
 * Qui peut consulter le journal du connecteur ?
 *
 * Tout compte autorisé à avoir une clé : il n'y verra que ses propres
 * opérations, sauf s'il administre le site.
 *
 * @param string $faire
 * @param string $type
 * @param int|null $id
 * @param array $qui
 * @param array $opt
 * @return bool
 */
function autoriser_mcp_journal_dist($faire, $type, $id, $qui, $opt) {
	return autoriser_mcp_cles_dist($faire, $type, $id, $qui, $opt);
}

/**
 * Qui peut configurer le connecteur ?
 *
 * @param string $faire
 * @param string $type
 * @param int|null $id
 * @param array $qui
 * @param array $opt
 * @return bool
 */
function autoriser_mcp_configurer_dist($faire, $type, $id, $qui, $opt) {
	return autoriser('configurer', '', 0, $qui);
}
