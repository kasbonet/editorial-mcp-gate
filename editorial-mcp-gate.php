<?php
/**
 * Plugin Name: Editorial MCP Gate
 * Description: Site-scoped MCP connections for WordPress editorial work.
 * Version: 0.1.0
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Author: Peyman Pourkhaleghi
 * License: GPL-3.0-only
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: editorial-mcp-gate
 * Domain Path: /languages
 *
 * @package EditorialMCPGate
 */

namespace EditorialMCPGate;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.0';

require_once __DIR__ . '/includes/class-store.php';
require_once __DIR__ . '/includes/class-registry.php';
require_once __DIR__ . '/includes/class-editorial.php';
require_once __DIR__ . '/includes/class-server.php';
require_once __DIR__ . '/includes/class-admin.php';

register_activation_hook( __FILE__, array( Store::class, 'install' ) );
add_action( 'editorial_mcp_gate_cleanup', array( Store::class, 'cleanup' ) );
add_action( 'rest_api_init', array( Server::class, 'register' ) );
add_action( 'admin_menu', array( Admin::class, 'register' ) );
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'editorial-mcp-gate', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);
