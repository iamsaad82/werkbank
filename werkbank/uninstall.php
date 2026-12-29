<?php
/** Beim Löschen: Schlüssel und Protokoll (mit alten Werten) entfernen. Eigene Inhaltstypen und Weiterleitungen bleiben. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'werkbank_access' );
delete_option( 'werkbank_journal' );
delete_option( 'werkbank_seo' );
delete_option( 'werkbank_summary' );
delete_site_transient( 'werkbank_release' );
