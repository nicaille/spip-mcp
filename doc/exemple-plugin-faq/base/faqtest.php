<?php
if (!defined('_ECRIRE_INC_VERSION')) { return; }

function faqtest_declarer_tables_principales($tables) {
	$champs = [
		'id_faq' => 'bigint(21) NOT NULL',
		'objet' => "varchar(30) DEFAULT '' NOT NULL",
		'id_objet' => "bigint(21) DEFAULT '0' NOT NULL",
		'question' => "text DEFAULT '' NOT NULL",
		'reponse' => "text DEFAULT '' NOT NULL",
		'rang' => "integer DEFAULT '0' NOT NULL",
		'maj' => 'TIMESTAMP',
	];
	$cles = [
		'PRIMARY KEY' => 'id_faq',
		'KEY objet' => 'objet,id_objet',
	];
	$tables['spip_faq'] = ['field' => &$champs, 'key' => &$cles];

	return $tables;
}
