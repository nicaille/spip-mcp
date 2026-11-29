<?php

/**
 * Tâche périodique de purge du plugin Serveur MCP.
 *
 * @package SPIP\MCP\Genie
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Purger journal, jetons et aperçus périmés.
 *
 * @param int $derniere_execution
 * @return int 1 pour marquer la tâche comme accomplie.
 */
function genie_mcp_purger_dist($derniere_execution) {
	include_spip('inc/mcp_http');
	include_spip('inc/mcp_journal');
	$supprimees = mcp_purger();
	if ($supprimees) {
		spip_log('Purge MCP : ' . $supprimees . ' ligne(s) supprimée(s).', 'mcp');
	}

	return 1;
}
