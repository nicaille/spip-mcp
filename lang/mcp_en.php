<?php

/**
 * MCP Server — English strings.
 *
 * @package SPIP\MCP\Langue
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

$GLOBALS[$GLOBALS['idx_lang']] = [

	// A
	'adresse_serveur_explication' => 'This is the address to paste into your assistant when adding a connector. It is the same for everyone: the API key is what tells people apart.',
	'apercu_attente' => 'pending',
	'apercu_consomme' => 'executed',
	'apercu_expire' => 'expired',
	'apercu_refuse' => 'declined',
	'apercu_valide' => 'approved',
	'apercus_attente_explication' => 'These actions were prepared by an assistant, and nothing has been written. Open the preview link sent in the conversation to approve or decline them. They expire on their own after the delay.',
	'aucune_cle' => 'You have no active API key. Create one below to connect an assistant.',
	'aucune_operation' => 'No operation recorded yet.',

	// B
	'bouton_creer_cle' => 'Create API key',
	'bouton_revoquer' => 'Revoke',

	// C
	'champ_libelle_cle' => 'Key name',
	'champ_libelle_cle_exemple' => 'Claude on my laptop',
	'champ_libelle_cle_explication' => 'This name is for you alone: use one per device or per application, so you can revoke the right access if one is lost.',
	'champ_portee' => 'What this key will be allowed to do',
	'champ_portee_explication' => 'A scope can only narrow your SPIP permissions, never widen them. Reading is always included. Every write goes through a preview you will see before it runs.',
	'cle_creee_explication' => 'Here is your API key. It will never be shown again: copy it now and keep it like a password.',
	'cle_creee_adresse' => 'Connector address to enter in your assistant: <code>@adresse@</code>',
	'cles_introduction' => 'An API key lets a conversational assistant act on this site on your behalf, with your permissions and no more. Every write is refused until a preview has been produced — and, depending on the site’s settings, until a human has approved it.',
	'colonne_action' => 'Action',
	'colonne_appels' => 'Calls',
	'colonne_auteur' => 'Author',
	'colonne_cible' => 'Target',
	'colonne_creation' => 'Created',
	'colonne_date' => 'Date',
	'colonne_demande' => 'Prepared action',
	'colonne_derniere_utilisation' => 'Last used',
	'colonne_expiration' => 'Expires',
	'colonne_libelle' => 'Name',
	'colonne_outil' => 'Tool',
	'colonne_phase' => 'Phase',
	'colonne_portee' => 'Scope',
	'colonne_resultat' => 'Result',
	'config_apercu_lectures' => 'Also require a preview for sensitive reads',
	'config_apercu_lectures_explication' => 'Covers exporting form responses, downloading a document and listing authors with their email addresses: reads that take data out of the site.',
	'config_apercu_lien' => 'Attach a preview rendered inside SPIP',
	'config_apercu_lien_explication' => 'Every preview returned in the conversation comes with an address showing the full side-by-side, the rendering of SPIP shortcuts, and the approval buttons.',
	'config_enregistree' => 'Settings saved.',
	'config_journal_lectures' => 'Also log reads',
	'config_journal_lectures_explication' => 'More complete for auditing, but the log grows quickly. Writes, previews and refusals are logged either way.',
	'config_legende_perimetre' => 'Scope',
	'config_legende_technique' => 'Technical',
	'config_legende_validation' => 'Action approval',
	'config_objets_dynamiques' => 'Expose automatically detected editorial objects',
	'config_objets_dynamiques_explication' => 'Lets assistants read and write the content types this site’s plugins provide, not only articles and sections.',
	'config_objets_refuses' => 'Content types never to expose',
	'config_objets_refuses_explication' => 'These types stay invisible to every assistant, whatever permissions the person holds.',
	'config_reecriture' => 'The *.api URL rewriting is active',
	'config_reecriture_explication' => 'Uncheck if your server does not apply the htaccess shipped with SPIP: the connector address then becomes the long form. Currently advertised address:',
	'config_statuts' => 'Statuses allowed to create a key',
	'config_statuts_explication' => 'Only these statuses will see the “MCP API keys” page. An account can always do less than what is allowed here, never more: its SPIP permissions then apply.',
	'config_suppression_definitive' => 'Allow permanent deletion',
	'config_suppression_definitive_explication' => 'Unchecked, assistants can only move things to the bin, which can be undone. Checked, they can erase rows with no way back from SPIP.',
	'config_validation' => 'When to require human approval by click',
	'config_validation_explication' => 'The preview is always produced and returned, in every case: that is the heart of the design and cannot be turned off. This setting only decides whether the token stays inert until someone logged into the private area has clicked “Approve”.',
	'config_validation_irreversible' => 'For irreversible actions only (recommended)',
	'config_validation_jamais' => 'Never: the preview shown in the conversation is enough',
	'config_validation_toujours' => 'For every write, without exception',
	'configuration_introduction' => 'These settings apply to every assistant connected to this site. They can restrict what the connector agrees to do, never widen anyone’s SPIP permissions.',
	'confirmer_revocation' => 'Revoking this key will immediately cut off the assistant using it. Continue?',

	// E
	'encart_auteur_cles' => '@nb@ active API key(s) for this account.',
	'encart_auteur_gerer' => 'Manage my API keys',
	'erreur_creation_cle' => 'The key could not be created. Check the site logs.',
	'erreur_droits' => 'Your permissions do not allow this operation.',
	'erreur_libelle_obligatoire' => 'Give this key a name.',
	'erreur_libelle_trop_long' => 'That name is too long: 180 characters at most.',
	'erreur_portee_obligatoire' => 'Choose at least one scope.',
	'erreur_statuts_obligatoires' => 'Choose at least one status, otherwise nobody will be able to create a key.',
	'erreur_trop_de_cles' => 'You already have twenty active keys. Revoke the ones you no longer use before creating another.',
	'erreur_valeur_invalide' => 'Unrecognised value.',
	'etape_ajouter_connecteur' => 'In your assistant, add a custom connector with this address.',
	'etape_coller_cle' => 'On the authorisation page that opens, paste your API key, then authorise.',
	'etape_copier_adresse' => 'Copy the connector address:',
	'etape_creer_cle' => 'Create an API key above and copy it straight away: it is shown only once.',

	// J
	'jamais_utilisee' => 'never used',
	'journal_introduction' => 'Here are the operations carried out through your API keys. Every preview requested and every execution appears here.',
	'journal_introduction_admin' => 'Here are the operations carried out through every API key on the site. Every preview requested, every execution and every refusal appears here, with its author.',

	// L
	'lien_diagnostic' => 'Diagnose the MCP server',

	// P
	'phase_apercu' => 'preview',
	'phase_erreur' => 'error',
	'phase_execution' => 'execution',
	'phase_lecture' => 'read',
	'phase_refus' => 'refusal',
	'portee_auteurs' => 'View and edit account profiles',
	'portee_configuration' => 'Read the site configuration',
	'portee_ecriture' => 'Create and edit content, after a preview',
	'portee_formulaires' => 'Review and moderate forms',
	'portee_lecture' => 'Read the site’s content',
	'portee_medias' => 'Manage the media library: images and documents',

	// R
	'rappel_apercu' => 'A reminder: the connector never writes in a single call. Your assistant must first show you a preview of what would change, and execute only with your agreement.',
	'revoquee_le' => 'revoked on',

	// S
	'statut_administrateur' => 'Administrators',
	'statut_redacteur' => 'Editors',
	'statut_visiteur' => 'Visitors',

	// T
	'titre_adresse_serveur' => 'Connector address',
	'titre_apercus_attente' => 'Actions awaiting approval',
	'titre_cles_revoquees' => 'Recently revoked keys',
	'titre_comment_connecter' => 'Connect an assistant in four steps',
	'titre_configuration' => 'MCP server',
	'titre_creer_cle' => 'Create an API key',
	'titre_mes_cles' => 'My API keys',
	'titre_operations' => 'Operations',
	'titre_page_cles' => 'MCP API keys',
	'titre_page_journal' => 'MCP connector log',
];
