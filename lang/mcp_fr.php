<?php

/**
 * Serveur MCP — chaînes de langue françaises (langue de référence).
 *
 * @package SPIP\MCP\Langue
 */

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

$GLOBALS[$GLOBALS['idx_lang']] = [

	// A
	'adresse_serveur_explication' => 'C’est l’adresse à coller dans votre assistant au moment d’ajouter un connecteur. Elle est la même pour tout le monde : c’est la clé API qui distingue les personnes.',
	'apercu_attente' => 'en attente',
	'apercu_consomme' => 'exécuté',
	'apercu_expire' => 'expiré',
	'apercu_refuse' => 'refusé',
	'apercu_valide' => 'validé',
	'apercus_attente_explication' => 'Ces actions ont été préparées par un assistant mais rien n’a été écrit. Ouvrez le lien d’aperçu transmis dans la conversation pour les valider ou les refuser. Passé le délai, elles expirent d’elles-mêmes.',
	'aucune_cle' => 'Vous n’avez aucune clé API active. Créez-en une ci-dessous pour connecter un assistant.',
	'aucune_operation' => 'Aucune opération enregistrée pour l’instant.',

	// B
	'bouton_creer_cle' => 'Créer la clé API',
	'bouton_revoquer' => 'Révoquer',

	// C
	'champ_libelle_cle' => 'Nom de la clé',
	'champ_libelle_cle_exemple' => 'Claude sur mon portable',
	'champ_libelle_cle_explication' => 'Ce nom ne sert qu’à vous : donnez-en un par appareil ou par application, pour pouvoir révoquer le bon accès en cas de perte.',
	'champ_portee' => 'Ce que cette clé pourra faire',
	'champ_portee_explication' => 'Une portée ne peut qu’affiner vos droits SPIP, jamais les étendre. La lecture est toujours incluse. Toute écriture passera par un aperçu que vous verrez avant exécution.',
	'cle_creee_explication' => 'Voici votre clé API. Elle ne sera plus jamais affichée : copiez-la maintenant et conservez-la comme un mot de passe.',
	'cle_creee_adresse' => 'Adresse du connecteur à indiquer dans votre assistant : <code>@adresse@</code>',
	'cles_introduction' => 'Une clé API permet à un assistant conversationnel d’agir dans ce site en votre nom, avec vos droits et pas davantage. Chaque écriture lui est refusée tant qu’un aperçu n’a pas été produit, et selon la configuration du site, tant qu’un humain ne l’a pas validée.',
	'colonne_action' => 'Action',
	'colonne_appels' => 'Appels',
	'colonne_auteur' => 'Auteur',
	'colonne_cible' => 'Cible',
	'colonne_creation' => 'Créée le',
	'colonne_date' => 'Date',
	'colonne_demande' => 'Action préparée',
	'colonne_derniere_utilisation' => 'Dernière utilisation',
	'colonne_expiration' => 'Expire le',
	'colonne_libelle' => 'Nom',
	'colonne_outil' => 'Outil',
	'colonne_phase' => 'Phase',
	'colonne_portee' => 'Portée',
	'colonne_resultat' => 'Résultat',
	'config_apercu_lectures' => 'Soumettre aussi les lectures sensibles à l’aperçu',
	'config_apercu_lectures_explication' => 'Concerne l’export des réponses de formulaire, le téléchargement d’un document et la liste des auteurs avec leurs adresses courriel : des lectures qui font sortir des données du site.',
	'config_apercu_lien' => 'Joindre un lien d’aperçu rendu dans SPIP',
	'config_apercu_lien_explication' => 'Chaque aperçu renvoyé dans la conversation est accompagné d’une adresse qui montre le vis-à-vis complet, le rendu des raccourcis typographiques, et les boutons de validation.',
	'config_enregistree' => 'Configuration enregistrée.',
	'config_journal_lectures' => 'Journaliser aussi les lectures',
	'config_journal_lectures_explication' => 'Plus complet pour l’audit, mais le journal grossit vite. Les écritures, les aperçus et les refus sont journalisés dans tous les cas.',
	'config_legende_perimetre' => 'Périmètre',
	'config_legende_technique' => 'Technique',
	'config_legende_validation' => 'Validation des actions',
	'config_objets_dynamiques' => 'Exposer les objets éditoriaux détectés automatiquement',
	'config_objets_dynamiques_explication' => 'Permet aux assistants de lire et d’écrire dans les types de contenus apportés par les plugins de ce site, et pas seulement dans les articles et les rubriques.',
	'config_objets_refuses' => 'Types de contenus à ne jamais exposer',
	'config_objets_refuses_explication' => 'Ces types resteront invisibles pour tous les assistants, quels que soient les droits de la personne.',
	'config_reecriture' => 'La réécriture des adresses *.api est active',
	'config_reecriture_explication' => 'Décochez si votre serveur n’applique pas le htaccess livré avec SPIP : l’adresse du connecteur devient alors la forme longue. Adresse actuellement annoncée :',
	'config_statuts' => 'Statuts autorisés à créer une clé',
	'config_statuts_explication' => 'Seuls ces statuts verront la page « Clés API MCP ». Un compte peut toujours moins qu’il ne lui est permis ici, jamais plus : ses droits SPIP s’appliquent ensuite.',
	'config_suppression_definitive' => 'Autoriser la suppression définitive',
	'config_suppression_definitive_explication' => 'Décoché, les assistants ne peuvent que mettre à la corbeille, ce qui reste réparable. Coché, ils peuvent effacer en base, sans retour possible depuis SPIP.',
	'config_validation' => 'Quand exiger une validation humaine par clic',
	'config_validation_explication' => 'L’aperçu est toujours produit et renvoyé, dans tous les cas : c’est le cœur du dispositif et cela ne se désactive pas. Ce réglage détermine seulement si le jeton reste inerte jusqu’à ce qu’une personne connectée à l’espace privé ait cliqué sur « Valider ».',
	'config_validation_irreversible' => 'Pour les seules actions irréversibles (recommandé)',
	'config_validation_jamais' => 'Jamais : l’aperçu affiché dans la conversation suffit',
	'config_validation_toujours' => 'Pour toute écriture, sans exception',
	'configuration_introduction' => 'Ces réglages s’appliquent à tous les assistants connectés à ce site. Ils peuvent restreindre ce que le connecteur accepte de faire, jamais élargir les droits SPIP de qui que ce soit.',
	'confirmer_revocation' => 'Révoquer cette clé coupera immédiatement l’accès de l’assistant qui l’utilise. Continuer ?',

	// E
	'encart_auteur_cles' => '@nb@ clé(s) API active(s) pour ce compte.',
	'encart_auteur_gerer' => 'Gérer mes clés API',
	'erreur_creation_cle' => 'La clé n’a pas pu être créée. Vérifiez les journaux du site.',
	'erreur_droits' => 'Vos droits ne permettent pas cette opération.',
	'erreur_libelle_obligatoire' => 'Donnez un nom à cette clé.',
	'erreur_libelle_trop_long' => 'Ce nom est trop long : 180 caractères au maximum.',
	'erreur_portee_obligatoire' => 'Choisissez au moins une portée.',
	'erreur_statuts_obligatoires' => 'Choisissez au moins un statut, sinon personne ne pourra créer de clé.',
	'erreur_trop_de_cles' => 'Vous avez déjà vingt clés actives. Révoquez celles dont vous ne vous servez plus avant d’en créer une nouvelle.',
	'erreur_valeur_invalide' => 'Valeur non reconnue.',
	'etape_ajouter_connecteur' => 'Dans votre assistant, ajoutez un connecteur personnalisé avec cette adresse.',
	'etape_coller_cle' => 'Sur la page d’autorisation qui s’ouvre, collez votre clé API, puis autorisez.',
	'etape_copier_adresse' => 'Copiez l’adresse du connecteur :',
	'etape_creer_cle' => 'Créez une clé API ci-dessus et copiez-la immédiatement : elle ne s’affiche qu’une fois.',

	// J
	'jamais_utilisee' => 'jamais utilisée',
	'journal_introduction' => 'Voici les opérations passées par vos clés API. Chaque aperçu demandé et chaque exécution y figurent.',
	'journal_introduction_admin' => 'Voici les opérations passées par toutes les clés API du site. Chaque aperçu demandé, chaque exécution et chaque refus y figurent, avec leur auteur.',

	// L
	'lien_diagnostic' => 'Diagnostiquer le serveur MCP',

	// P
	'phase_apercu' => 'aperçu',
	'phase_erreur' => 'erreur',
	'phase_execution' => 'exécution',
	'phase_lecture' => 'lecture',
	'phase_refus' => 'refus',
	'portee_auteurs' => 'Consulter et modifier les fiches des comptes',
	'portee_configuration' => 'Lire la configuration du site',
	'portee_ecriture' => 'Créer et modifier des contenus, après aperçu',
	'portee_formulaires' => 'Dépouiller et modérer les formulaires',
	'portee_lecture' => 'Lire les contenus du site',
	'portee_medias' => 'Gérer la médiathèque : images et documents',

	// R
	'rappel_apercu' => 'Rappel : le connecteur n’écrit jamais en un seul appel. Votre assistant doit d’abord vous présenter un aperçu de ce qui changerait, et n’exécuter qu’avec votre accord.',
	'revoquee_le' => 'révoquée le',

	// S
	'statut_administrateur' => 'Administrateurs',
	'statut_redacteur' => 'Rédacteurs',
	'statut_visiteur' => 'Visiteurs',

	// T
	'titre_adresse_serveur' => 'Adresse du connecteur',
	'titre_apercus_attente' => 'Actions en attente de validation',
	'titre_cles_revoquees' => 'Clés révoquées récemment',
	'titre_comment_connecter' => 'Connecter un assistant en quatre étapes',
	'titre_configuration' => 'Serveur MCP',
	'titre_creer_cle' => 'Créer une clé API',
	'titre_mes_cles' => 'Mes clés API',
	'titre_operations' => 'Opérations',
	'titre_page_cles' => 'Clés API MCP',
	'titre_page_journal' => 'Journal du connecteur MCP',
];
