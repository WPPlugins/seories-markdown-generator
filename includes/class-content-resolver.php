<?php
/**
 * Content Resolver service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Content_Resolver
 *
 * Handles URL rewrite rules and resolves .md requests to valid WP_Post objects.
 */
class Content_Resolver {

	/**
	 * Eligibility evaluator instance.
	 *
	 * @var Content_Eligibility_Evaluator
	 */
	private $evaluator;

	/**
	 * Settings instance.
	 *
	 * @var Settings|null
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Content_Eligibility_Evaluator $evaluator Content Eligibility Evaluator.
	 * @param Settings|null                 $settings  Optional Settings instance.
	 */
	public function __construct( Content_Eligibility_Evaluator $evaluator, Settings $settings = null ) {
		$this->evaluator = $evaluator;
		$this->settings  = $settings;
	}

	/**
	 * Get Settings instance lazily.
	 *
	 * @return Settings
	 */
	protected function get_settings() {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
		}
		return $this->settings;
	}

	/**
	 * Register query variables.
	 *
	 * @param array $vars Existing query variables.
	 * @return array
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'ai_md';
		$vars[] = 'ai_md_path';
		$vars[] = 'ai_md_is_home';
		return $vars;
	}

	/**
	 * Register rewrite rules for .md URLs.
	 *
	 * @return void
	 */
	public function add_rewrite_rules() {
		add_rewrite_rule( '^index\.md/?$', 'index.php?ai_md=1&ai_md_is_home=1', 'top' );
		add_rewrite_rule( '^(.+)\.md/?$', 'index.php?ai_md_path=$matches[1]&ai_md=1', 'top' );
	}

	/**
	 * Check whether the current request is for the homepage index.md.
	 *
	 * @return bool True if homepage index.md request.
	 */
	public function is_home_request() {
		if ( 1 !== (int) get_query_var( 'ai_md' ) ) {
			return false;
		}

		if ( 1 === (int) get_query_var( 'ai_md_is_home' ) ) {
			return true;
		}

		$path = (string) get_query_var( 'ai_md_path' );
		if ( 'index' === $path || '' === $path ) {
			global $wp;
			if ( is_object( $wp ) && isset( $wp->request ) ) {
				$req = trim( (string) $wp->request, '/' );
				if ( 'index.md' === $req || '' === $req ) {
					return true;
				}
			} else {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve the current request to an eligible WP_Post object.
	 *
	 * @return \WP_Post|null Post object if eligible, null otherwise.
	 */
	public function resolve_post() {
		if ( 1 !== (int) get_query_var( 'ai_md' ) ) {
			return $this->resolve_canonical_post();
		}

		// 1. Homepage requests must be resolved first before generic query / archive checks.
		if ( $this->is_home_request() ) {
			return $this->resolve_home_post();
		}

		// 2. Reject search, archives, feeds, previews, and attachments for singular .md routes.
		if ( is_search() || is_archive() || is_feed() || is_preview() || is_attachment() ) {
			return null;
		}

		$path = (string) get_query_var( 'ai_md_path' );
		if ( '' === $path ) {
			return null;
		}

		// Resolve by path using url_to_postid.
		$post_id = 0;
		if ( function_exists( 'url_to_postid' ) ) {
			$post_id = \url_to_postid( '/' . ltrim( $path, '/' ) );
			if ( ! $post_id ) {
				$post_id = \url_to_postid( '/' . ltrim( $path, '/' ) . '/' );
			}
		}

		if ( ! $post_id && function_exists( 'get_page_by_path' ) ) {
			// Fallback to get_page_by_path.
			$post_types = function_exists( 'get_post_types' ) ? \get_post_types( array( 'public' => true ) ) : array( 'post', 'page' );
			$page_obj   = \get_page_by_path( $path, OBJECT, $post_types );
			if ( $page_obj instanceof \WP_Post ) {
				$post_id = $page_obj->ID;
			}
		}

		$post = null;
		if ( $post_id ) {
			$post = get_post( $post_id );
		}

		if ( ! $post ) {
			return null;
		}

		if ( ! $this->get_settings()->is_post_type_allowed( $post->post_type ) ) {
			return null;
		}

		$decision = $this->evaluator->evaluate( $post );
		if ( ! $decision->is_allowed() ) {
			$reasons = $decision->get_reasons();
			if ( count( $reasons ) === 1 && 'missing_permalink' === $reasons[0] ) {
				return $post;
			}
			return null;
		}

		return $post;
	}

	/**
	 * Resolve current queried canonical post or homepage post.
	 *
	 * @return \WP_Post|null Post object if eligible, null otherwise.
	 */
	public function resolve_canonical_post() {
		if ( is_home() ) {
			// The posts index uses the archive delivery pipeline.
			return null;
		}

		if ( is_front_page() ) {
			if ( ! $this->get_settings()->is_home_enabled() ) {
				return null;
			}
			return $this->resolve_home_post();
		}

		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof \WP_Post ) {
				if ( ! $this->get_settings()->is_post_type_allowed( $post->post_type ) ) {
					return null;
				}

				$decision = $this->evaluator->evaluate( $post );
				if ( $decision->is_allowed() ) {
					return $post;
				}
				$reasons = $decision->get_reasons();
				if ( count( $reasons ) === 1 && 'missing_permalink' === $reasons[0] ) {
					return $post;
				}
			}
		}

		return null;
	}

	/**
	 * Resolve homepage post for static front page or virtual home.
	 *
	 * @return \WP_Post|null
	 */
	protected function resolve_home_post() {
		if ( ! $this->get_settings()->is_home_enabled() ) {
			return null;
		}

		// 1. Static front page
		if ( function_exists( 'get_option' ) && 'page' === get_option( 'show_on_front' ) ) {
			$page_id = (int) get_option( 'page_on_front' );
			if ( $page_id > 0 ) {
				$front_post = get_post( $page_id );
				if ( $front_post instanceof \WP_Post ) {
					$decision = $this->evaluator->evaluate( $front_post );
					if ( $decision->is_allowed() ) {
						return $front_post;
					}
					// If static front page is configured but denied (e.g. draft/password), fail closed.
					return null;
				}
			}
		}

		// 2. Posts on front or virtual/theme homepage
		$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Home';
		if ( '' === trim( $site_name ) ) {
			$site_name = 'Home';
		}

		return new \WP_Post(
			(object) array(
				'ID'            => 0,
				'post_title'    => $site_name,
				'post_status'   => 'publish',
				'post_type'     => 'home',
				'post_author'   => 0,
				'post_date'     => '',
				'post_modified' => '',
				'post_content'  => '',
				'post_name'     => 'index',
			)
		);
	}
}
