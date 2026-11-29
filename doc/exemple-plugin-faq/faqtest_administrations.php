<?php
if (!defined('_ECRIRE_INC_VERSION')) { return; }

function faqtest_upgrade($nom_meta_base_version, $version_cible) {
	$maj = [];
	$maj['create'] = [['maj_tables', ['spip_faq']]];
	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

function faqtest_vider_tables($nom_meta_base_version) {
	sql_drop_table('spip_faq', true);
	effacer_meta($nom_meta_base_version);
}
