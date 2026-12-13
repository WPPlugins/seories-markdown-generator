<?php
/**
 * Plugin Name:       SEOries Markdown Generator
 * Plugin URI:        https://ai-markdown.orkunkoksalan.com.tr/
 * Description:       Generates clean, structured Markdown representations of WordPress content for AI systems, LLMs, and markdown consumers.
 * Version:           0.1.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Mahmut Orkun Köksalan
 * Author URI:        https://orkunkoksalan.com.tr
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seories-markdown-generator
 * Domain Path:       /languages
 *
 * @package SEOries_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

// Define plugin core constants.
if ( ! defined( 'AI_MARKDOWN_GENERATOR_VERSION' ) ) {
	define( 'AI_MARKDOWN_GENERATOR_VERSION', '0.1.3' );
}

if ( ! defined( 'AI_MARKDOWN_GENERATOR_FILE' ) ) {
	define( 'AI_MARKDOWN_GENERATOR_FILE', __FILE__ );
}

if ( ! defined( 'AI_MARKDOWN_GENERATOR_DIR' ) ) {
	define( 'AI_MARKDOWN_GENERATOR_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'AI_MARKDOWN_GENERATOR_URL' ) ) {
	define( 'AI_MARKDOWN_GENERATOR_URL', plugin_dir_url( __FILE__ ) );
}

// Load core plugin components.
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-requirements.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-activator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-deactivator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-eligibility-decision.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-content-type-registry.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-content-eligibility-evaluator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-robots-directives.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-robots-parser.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-robots-decision.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-robots-policy.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-robots-evaluator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-frontmatter-generator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-content-parser.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-selector-validator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-extraction-rules.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-extraction-diagnostic.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-extraction-rules-repository.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-rendered-content-extractor.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-renderer.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-url-builder.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-request.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-content-resolver.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-archive-context.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-archive-resolver.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-source-response.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-source-fetcher.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-representation-decision.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-search-engine-detector.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-ai-bot-registry.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-settings.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-representation-negotiator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-admin-preview-controller.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-admin-settings-controller.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-delivery-controller.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-cache-entry.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-cache-key-builder.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-cache-store.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-cache.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-markdown-cache-invalidator.php';
require_once AI_MARKDOWN_GENERATOR_DIR . 'includes/class-plugin.php';

// Register activation and deactivation hooks.
register_activation_hook(
	__FILE__,
	array( __NAMESPACE__ . '\\Activator', 'activate' )
);

register_deactivation_hook(
	__FILE__,
	array( __NAMESPACE__ . '\\Deactivator', 'deactivate' )
);

/**
 * Bootstrap the plugin execution.
 *
 * @return void
 */
function ai_markdown_generator_bootstrap() {
	if ( Requirements::check() ) {
		$plugin = new Plugin( AI_MARKDOWN_GENERATOR_VERSION, AI_MARKDOWN_GENERATOR_FILE );
		$plugin->run();
	} else {
		add_action( 'admin_notices', array( __NAMESPACE__ . '\\Requirements', 'render_admin_notice' ) );
		add_action( 'network_admin_notices', array( __NAMESPACE__ . '\\Requirements', 'render_admin_notice' ) );
	}
}

// Execute bootstrap after all plugins are loaded.
add_action( 'plugins_loaded', __NAMESPACE__ . '\\ai_markdown_generator_bootstrap' );
