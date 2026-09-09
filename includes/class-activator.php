<?php
/**
 * Plugin activation handler.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 *
 * Handles plugin activation routines and prerequisite safety checks.
 */
class Activator {

	/**
	 * Run activation logic.
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide in Multisite.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		// Verify environment requirements during activation.
		if ( ! Requirements::check() ) {
			// Do not block activation harshly or produce fatal errors;
			// admin notices hooked in main file will instruct administrator.
			return;
		}

		// Flush rewrite rules on activation to remove legacy .md rules from database.
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules( false );
		}
	}
}
