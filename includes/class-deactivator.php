<?php
/**
 * Plugin deactivation handler.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Deactivator
 *
 * Handles plugin deactivation routines without deleting user data.
 */
class Deactivator {

	/**
	 * Run deactivation logic.
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated network-wide in Multisite.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		// Clean deactivation routine.
		// User data and options are intentionally preserved upon deactivation.
		flush_rewrite_rules();
	}
}
