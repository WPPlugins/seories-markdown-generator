<?php
/**
 * Uninstallation cleanup routine for SEOries Markdown Generator.
 *
 * Triggered automatically when the plugin is deleted via WordPress administration.
 *
 * @package AI_Markdown_Generator
 */

// If uninstall not called from WordPress, exit.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Delete settings, cache options, and custom post meta for single site.
delete_option( 'ai_markdown_generator_settings' );
delete_option( 'ai_markdown_cache_generation' );
if ( function_exists( 'delete_post_meta_by_key' ) ) {
	delete_post_meta_by_key( '_ai_md_main_selector' );
	delete_post_meta_by_key( '_ai_md_excluded_selectors' );
}

// Delete options across all sites if multisite.
if ( is_multisite() ) {
	$ai_markdown_generator_sites = get_sites( array( 'fields' => 'ids' ) );
	if ( is_array( $ai_markdown_generator_sites ) ) {
		foreach ( $ai_markdown_generator_sites as $ai_markdown_generator_site_id ) {
			switch_to_blog( (int) $ai_markdown_generator_site_id );
			delete_option( 'ai_markdown_generator_settings' );
			delete_option( 'ai_markdown_cache_generation' );
			if ( function_exists( 'delete_post_meta_by_key' ) ) {
				delete_post_meta_by_key( '_ai_md_main_selector' );
				delete_post_meta_by_key( '_ai_md_excluded_selectors' );
			}
			restore_current_blog();
		}
	}
}
