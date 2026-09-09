<?php
/**
 * Core plugin orchestration.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 *
 * Coordinates initialization, service accessors, and hooks for the AI Markdown Generator plugin.
 */
class Plugin {

	/**
	 * Plugin version identifier.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Main plugin file path.
	 *
	 * @var string
	 */
	protected $file;

	/**
	 * Flag indicating whether hooks have been registered.
	 *
	 * @var bool
	 */
	protected $is_booted = false;

	/**
	 * Content type registry service instance.
	 *
	 * @var Content_Type_Registry|null
	 */
	protected $content_type_registry = null;

	/**
	 * Content eligibility evaluator service instance.
	 *
	 * @var Content_Eligibility_Evaluator|null
	 */
	protected $content_eligibility_evaluator = null;

	/**
	 * Robots parser service instance.
	 *
	 * @var Robots_Parser|null
	 */
	protected $robots_parser = null;

	/**
	 * Robots policy service instance.
	 *
	 * @var Robots_Policy|null
	 */
	protected $robots_policy = null;

	/**
	 * Robots evaluator service instance.
	 *
	 * @var Robots_Evaluator|null
	 */
	protected $robots_evaluator = null;

	/**
	 * Frontmatter generator service instance.
	 *
	 * @var Frontmatter_Generator|null
	 */
	protected $frontmatter_generator = null;

	/**
	 * Content parser service instance.
	 *
	 * @var Content_Parser|null
	 */
	protected $content_parser = null;

	/**
	 * Rendered content extractor service instance.
	 *
	 * @var Rendered_Content_Extractor|null
	 */
	protected $rendered_content_extractor = null;

	/**
	 * Selector validator service instance.
	 *
	 * @var Selector_Validator|null
	 */
	protected $selector_validator = null;

	/**
	 * Extraction rules repository service instance.
	 *
	 * @var Extraction_Rules_Repository|null
	 */
	protected $extraction_rules_repository = null;

	/**
	 * Markdown renderer service instance.
	 *
	 * @var Markdown_Renderer|null
	 */
	protected $markdown_renderer = null;

	/**
	 * Content resolver instance.
	 *
	 * @var Content_Resolver|null
	 */
	protected $content_resolver = null;

	/**
	 * AI bot registry instance.
	 *
	 * @var AI_Bot_Registry|null
	 */
	protected $ai_bot_registry = null;

	/**
	 * Settings repository instance.
	 *
	 * @var Settings|null
	 */
	protected $settings = null;

	/**
	 * Admin settings controller instance.
	 *
	 * @var Admin_Settings_Controller|null
	 */
	protected $admin_settings_controller = null;

	/**
	 * Source fetcher instance.
	 *
	 * @var Source_Fetcher|null
	 */
	protected $source_fetcher = null;

	/**
	 * Markdown delivery controller instance.
	 *
	 * @var Markdown_Delivery_Controller|null
	 */
	protected $markdown_delivery_controller = null;

	/**
	 * Markdown URL builder instance.
	 *
	 * @var Markdown_URL_Builder|null
	 */
	protected $markdown_url_builder = null;

	/**
	 * Markdown cache instance.
	 *
	 * @var Markdown_Cache|null
	 */
	protected $markdown_cache = null;

	/**
	 * Markdown cache store instance.
	 *
	 * @var Markdown_Cache_Store|null
	 */
	protected $markdown_cache_store = null;

	/**
	 * Markdown cache key builder instance.
	 *
	 * @var Markdown_Cache_Key_Builder|null
	 */
	protected $markdown_cache_key_builder = null;

	/**
	 * Markdown cache invalidator instance.
	 *
	 * @var Markdown_Cache_Invalidator|null
	 */
	protected $markdown_cache_invalidator = null;

	/**
	 * Constructor.
	 *
	 * Initializes plugin state with minimal operations.
	 *
	 * @param string                             $version   Plugin version.
	 * @param string                             $file      Main plugin file path.
	 * @param Content_Type_Registry|null         $registry  Optional Content Type Registry instance.
	 * @param Content_Eligibility_Evaluator|null $evaluator Optional Content Eligibility Evaluator instance.
	 */
	public function __construct(
		$version = AI_MARKDOWN_GENERATOR_VERSION,
		$file = AI_MARKDOWN_GENERATOR_FILE,
		Content_Type_Registry $registry = null,
		Content_Eligibility_Evaluator $evaluator = null
	) {
		$this->version                       = $version;
		$this->file                          = $file;
		$this->content_type_registry         = $registry;
		$this->content_eligibility_evaluator = $evaluator;
	}

	/**
	 * Get the current plugin version.
	 *
	 * @return string
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Get the main plugin file path.
	 *
	 * @return string
	 */
	public function get_file() {
		return $this->file;
	}

	/**
	 * Check if the plugin has completed its lifecycle boot sequence.
	 *
	 * @return bool
	 */
	public function is_booted() {
		return $this->is_booted;
	}

	/**
	 * Get the Content Type Registry service instance.
	 *
	 * @return Content_Type_Registry
	 */
	public function get_content_type_registry() {
		if ( null === $this->content_type_registry ) {
			$this->content_type_registry = new Content_Type_Registry();
		}
		return $this->content_type_registry;
	}

	/**
	 * Get the Content Eligibility Evaluator service instance.
	 *
	 * @return Content_Eligibility_Evaluator
	 */
	public function get_content_eligibility_evaluator() {
		if ( null === $this->content_eligibility_evaluator ) {
			$this->content_eligibility_evaluator = new Content_Eligibility_Evaluator(
				$this->get_content_type_registry()
			);
		}
		return $this->content_eligibility_evaluator;
	}

	/**
	 * Get the Robots Parser service instance.
	 *
	 * @return Robots_Parser
	 */
	public function get_robots_parser() {
		if ( null === $this->robots_parser ) {
			$this->robots_parser = new Robots_Parser();
		}
		return $this->robots_parser;
	}

	/**
	 * Get the Robots Policy service instance.
	 *
	 * @return Robots_Policy
	 */
	public function get_robots_policy() {
		if ( null === $this->robots_policy ) {
			$this->robots_policy = new Robots_Policy();
		}
		return $this->robots_policy;
	}

	/**
	 * Get the Robots Evaluator service instance.
	 *
	 * @return Robots_Evaluator
	 */
	public function get_robots_evaluator() {
		if ( null === $this->robots_evaluator ) {
			$this->robots_evaluator = new Robots_Evaluator(
				$this->get_robots_parser(),
				$this->get_robots_policy()
			);
		}
		return $this->robots_evaluator;
	}

	/**
	 * Get the Frontmatter Generator service instance.
	 *
	 * @return Frontmatter_Generator
	 */
	public function get_frontmatter_generator() {
		if ( null === $this->frontmatter_generator ) {
			$this->frontmatter_generator = new Frontmatter_Generator();
		}
		return $this->frontmatter_generator;
	}

	/**
	 * Get the Content Parser service instance.
	 *
	 * @return Content_Parser
	 */
	public function get_content_parser() {
		if ( null === $this->content_parser ) {
			$this->content_parser = new Content_Parser();
		}
		return $this->content_parser;
	}

	/**
	 * Get the Selector Validator service instance.
	 *
	 * @return Selector_Validator
	 */
	public function get_selector_validator() {
		if ( null === $this->selector_validator ) {
			$this->selector_validator = new Selector_Validator();
		}
		return $this->selector_validator;
	}

	/**
	 * Get the Extraction Rules Repository service instance.
	 *
	 * @return Extraction_Rules_Repository
	 */
	public function get_extraction_rules_repository() {
		if ( null === $this->extraction_rules_repository ) {
			$this->extraction_rules_repository = new Extraction_Rules_Repository(
				$this->get_settings(),
				$this->get_selector_validator(),
				$this->get_content_type_registry()
			);
		}
		return $this->extraction_rules_repository;
	}

	/**
	 * Get the Rendered Content Extractor service instance.
	 *
	 * @return Rendered_Content_Extractor
	 */
	public function get_rendered_content_extractor() {
		if ( null === $this->rendered_content_extractor ) {
			$this->rendered_content_extractor = new Rendered_Content_Extractor(
				$this->get_selector_validator()
			);
		}
		return $this->rendered_content_extractor;
	}

	/**
	 * Get the Markdown Renderer service instance.
	 *
	 * @return Markdown_Renderer
	 */
	public function get_markdown_renderer() {
		if ( null === $this->markdown_renderer ) {
			$this->markdown_renderer = new Markdown_Renderer(
				$this->get_content_eligibility_evaluator(),
				$this->get_frontmatter_generator(),
				$this->get_content_parser(),
				$this->get_rendered_content_extractor(),
				$this->get_extraction_rules_repository()
			);
		}
		return $this->markdown_renderer;
	}

	/**
	 * Get the Content Resolver instance.
	 *
	 * @return Content_Resolver
	 */
	public function get_content_resolver() {
		if ( null === $this->content_resolver ) {
			$this->content_resolver = new Content_Resolver(
				$this->get_content_eligibility_evaluator(),
				$this->get_settings()
			);
		}
		return $this->content_resolver;
	}

	/**
	 * Get the AI Bot Registry instance.
	 *
	 * @return AI_Bot_Registry
	 */
	public function get_ai_bot_registry() {
		if ( null === $this->ai_bot_registry ) {
			$this->ai_bot_registry = new AI_Bot_Registry();
		}
		return $this->ai_bot_registry;
	}

	/**
	 * Get the Settings repository instance.
	 *
	 * @return Settings
	 */
	public function get_settings() {
		if ( null === $this->settings ) {
			$this->settings = new Settings(
				$this->get_content_type_registry(),
				$this->get_ai_bot_registry(),
				$this->get_selector_validator()
			);
		}
		return $this->settings;
	}

	/**
	 * Get the Admin Settings Controller instance.
	 *
	 * @return Admin_Settings_Controller
	 */
	public function get_admin_settings_controller() {
		if ( null === $this->admin_settings_controller ) {
			$this->admin_settings_controller = new Admin_Settings_Controller(
				$this->get_settings(),
				$this->get_ai_bot_registry(),
				$this->get_content_type_registry()
			);
		}
		return $this->admin_settings_controller;
	}

	/**
	 * Get the Source Fetcher instance.
	 *
	 * @return Source_Fetcher
	 */
	public function get_source_fetcher() {
		if ( null === $this->source_fetcher ) {
			$this->source_fetcher = new Source_Fetcher( $this->version );
		}
		return $this->source_fetcher;
	}

	/**
	 * Get the Markdown Cache Store instance.
	 *
	 * @return Markdown_Cache_Store
	 */
	public function get_markdown_cache_store() {
		if ( null === $this->markdown_cache_store ) {
			$this->markdown_cache_store = new Markdown_Cache_Store();
		}
		return $this->markdown_cache_store;
	}

	/**
	 * Get the Markdown Cache Key Builder instance.
	 *
	 * @return Markdown_Cache_Key_Builder
	 */
	public function get_markdown_cache_key_builder() {
		if ( null === $this->markdown_cache_key_builder ) {
			$this->markdown_cache_key_builder = new Markdown_Cache_Key_Builder();
		}
		return $this->markdown_cache_key_builder;
	}

	/**
	 * Get the Markdown Cache instance.
	 *
	 * @return Markdown_Cache
	 */
	public function get_markdown_cache() {
		if ( null === $this->markdown_cache ) {
			$this->markdown_cache = new Markdown_Cache(
				$this->get_settings(),
				$this->get_markdown_cache_store(),
				$this->get_markdown_cache_key_builder()
			);
		}
		return $this->markdown_cache;
	}

	/**
	 * Get the Markdown Cache Invalidator instance.
	 *
	 * @return Markdown_Cache_Invalidator
	 */
	public function get_markdown_cache_invalidator() {
		if ( null === $this->markdown_cache_invalidator ) {
			$this->markdown_cache_invalidator = new Markdown_Cache_Invalidator(
				$this->get_markdown_cache()
			);
		}
		return $this->markdown_cache_invalidator;
	}

	/**
	 * Archive resolver instance.
	 *
	 * @var Archive_Resolver|null
	 */
	protected $archive_resolver = null;

	/**
	 * Get the Archive Resolver instance.
	 *
	 * @return Archive_Resolver
	 */
	public function get_archive_resolver() {
		if ( null === $this->archive_resolver ) {
			$this->archive_resolver = new Archive_Resolver(
				$this->get_settings()
			);
		}
		return $this->archive_resolver;
	}

	/**
	 * Search Engine Detector instance.
	 *
	 * @var Search_Engine_Detector|null
	 */
	protected $search_engine_detector = null;

	/**
	 * Representation Negotiator instance.
	 *
	 * @var Representation_Negotiator|null
	 */
	protected $representation_negotiator = null;

	/**
	 * Admin Preview Controller instance.
	 *
	 * @var Admin_Preview_Controller|null
	 */
	protected $admin_preview_controller = null;

	/**
	 * Get the Search Engine Detector instance.
	 *
	 * @return Search_Engine_Detector
	 */
	public function get_search_engine_detector() {
		if ( null === $this->search_engine_detector ) {
			$this->search_engine_detector = new Search_Engine_Detector();
		}
		return $this->search_engine_detector;
	}

	/**
	 * Get the Representation Negotiator instance.
	 *
	 * @return Representation_Negotiator
	 */
	public function get_representation_negotiator() {
		if ( null === $this->representation_negotiator ) {
			$this->representation_negotiator = new Representation_Negotiator(
				$this->get_search_engine_detector(),
				$this->get_settings(),
				$this->get_ai_bot_registry()
			);
		}
		return $this->representation_negotiator;
	}

	/**
	 * Get the Admin Preview Controller instance.
	 *
	 * @return Admin_Preview_Controller
	 */
	public function get_admin_preview_controller() {
		if ( null === $this->admin_preview_controller ) {
			$this->admin_preview_controller = new Admin_Preview_Controller(
				$this->get_markdown_renderer(),
				$this->get_rendered_content_extractor(),
				$this->get_content_parser(),
				$this->get_frontmatter_generator(),
				$this->get_source_fetcher(),
				$this->get_extraction_rules_repository(),
				$this->get_selector_validator()
			);
		}
		return $this->admin_preview_controller;
	}

	/**
	 * Get the Markdown Delivery Controller instance.
	 *
	 * @return Markdown_Delivery_Controller
	 */
	public function get_markdown_delivery_controller() {
		if ( null === $this->markdown_delivery_controller ) {
			$this->markdown_delivery_controller = new Markdown_Delivery_Controller(
				$this->get_content_resolver(),
				$this->get_source_fetcher(),
				$this->get_robots_evaluator(),
				$this->get_markdown_renderer(),
				$this->get_archive_resolver(),
				$this->get_frontmatter_generator(),
				$this->get_rendered_content_extractor(),
				$this->get_content_parser(),
				$this->get_extraction_rules_repository(),
				$this->get_markdown_cache()
			);
			$this->markdown_delivery_controller->set_representation_negotiator( $this->get_representation_negotiator() );
		}
		return $this->markdown_delivery_controller;
	}

	/**
	 * Get the Markdown URL Builder instance.
	 *
	 * @return Markdown_URL_Builder
	 */
	public function get_markdown_url_builder() {
		if ( null === $this->markdown_url_builder ) {
			$this->markdown_url_builder = new Markdown_URL_Builder();
		}
		return $this->markdown_url_builder;
	}

	/**
	 * Boot the plugin and attach essential hooks.
	 *
	 * Prevents redundant hook registrations if invoked multiple times.
	 *
	 * @return void
	 */
	public function run() {
		if ( $this->is_booted ) {
			return;
		}

		$this->register_hooks();
		$this->is_booted = true;

		/**
		 * Fires after the AI Markdown Generator core plugin has completed booting.
		 *
		 * @param Plugin $this The plugin instance.
		 */
		do_action( 'ai_markdown_generator_loaded', $this );
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		add_filter( 'query_vars', array( $this->get_content_resolver(), 'register_query_vars' ) );

		add_action( 'template_redirect', array( $this->get_markdown_delivery_controller(), 'handle_request' ), 1 );
		add_action( 'wp_head', array( $this, 'add_alternate_link' ) );

		$this->get_admin_settings_controller()->register_hooks();
		$this->get_admin_preview_controller()->register_hooks();
		$this->get_markdown_cache_invalidator()->register_hooks();
	}

	/**
	 * Load plugin textdomain for internationalization.
	 *
	 * Note: In WordPress 4.6+, translations are automatically loaded from WordPress.org.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		// WordPress 4.6+ automatically loads translations for WordPress.org plugins.
	}

	/**
	 * Add Markdown alternate link to wp_head.
	 *
	 * Note: Public .md alternate link tags are disabled by default under canonical content negotiation.
	 *
	 * @return void
	 */
	public function add_alternate_link() {
		// Disabled by default under canonical content negotiation.
		return;
	}
}
