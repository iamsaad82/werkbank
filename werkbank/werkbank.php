<?php
/**
 * Plugin Name: Werkbank
 * Description: Befristeter MCP-Zugang zum Umbauen dieser Website. Nach der Arbeit deaktivieren und löschen.
 * Version:     0.12.2
 * Author:      PXL Systems
 * Update URI:  https://github.com/iamsaad82/werkbank
 * License:     GPL-2.0-or-later
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WERKBANK_VERSION', '0.12.2' );
require_once __DIR__ . '/includes/access.php';
require_once __DIR__ . '/includes/journal.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/report.php';
require_once __DIR__ . '/includes/updates.php';
require_once __DIR__ . '/includes/updater.php';
require_once __DIR__ . '/includes/connect.php';
require_once __DIR__ . '/includes/tools.php';
require_once __DIR__ . '/includes/design.php';
require_once __DIR__ . '/includes/builders.php';
require_once __DIR__ . '/includes/bridge.php';
require_once __DIR__ . '/includes/review.php';
require_once __DIR__ . '/includes/types.php';
require_once __DIR__ . '/includes/mcp.php';
require_once __DIR__ . '/includes/admin.php';

Werkbank_Admin::init();
Werkbank_Updater::init();
Werkbank_Report::init();
Werkbank_Connect::init();
Werkbank_MCP::init();
Werkbank_Design::init();
Werkbank_Review::init();
register_deactivation_hook( __FILE__, array( 'Werkbank_Access', 'revoke' ) );
