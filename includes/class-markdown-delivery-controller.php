<?php
/**
 * Markdown Delivery Controller.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Delivery_Controller
 *
 * Orchestrates the delivery of Markdown content for .md requests (singular posts, home, archives, taxonomies).
 */
class Markdown_Delivery_Controller {

	/**
	 * Content Resolver.
	 *
	 * @var Content_Resolver
	 */
	private $resolver;

	/**
	 * Archive Resolver.
	 *
	 * @var Archive_Resolver|null
	 */
	private $archive_resolver;

	/**
	 * Source Fetcher.
	 *
	 * @var Source_Fetcher
	 */
	private $fetcher;

	/**
	 * Robots Evaluator.
	 *
	 * @var Robots_Evaluator
	 */
	private $robots_evaluator;

	/**
	 * Markdown Renderer.
	 *
	 * @var Markdown_Renderer
	 */
	private $renderer;

	/**
	 * Frontmatter Generator.
	 *
	 * @var Frontmatter_Generator|null
	 */
	private $frontmatter_generator;

	/**
	 * Rendered Content Extractor.
	 *
	 * @var Rendered_Content_Extractor|null
	 */
	private $rendered_content_extractor;

	/**
	 * Content Parser.
	 *
	 * @var Content_Parser|null
	 */
	private $content_parser;

	/**
	 * Extraction Rules Repository.
	 *
	 * @var Extraction_Rules_Repository|null
	 */
	private $rules_repository;

	/**
	 * Cache service instance.
	 *
	 * @var Markdown_Cache|null
	 */
	private $cache;

	/**
	 * Constructor.
	 *
	 * @param Content_Resolver                 $resolver                   Content resolver instance.
	 * @param Source_Fetcher                   $fetcher                    Source fetcher instance.
	 * @param Robots_Evaluator                 $robots_evaluator           Robots evaluator instance.
	 * @param Markdown_Renderer                $renderer                   Markdown renderer instance.
	 * @param Archive_Resolver|null            $archive_resolver           Optional Archive resolver instance.
	 * @param Frontmatter_Generator|null       $frontmatter_generator      Optional Frontmatter generator instance.
	 * @param Rendered_Content_Extractor|null  $rendered_content_extractor Optional Rendered content extractor instance.
	 * @param Content_Parser|null              $content_parser             Optional Content parser instance.
	 * @param Extraction_Rules_Repository|null $rules_repository           Optional Extraction rules repository instance.
	 * @param Markdown_Cache|null              $cache                      Optional Markdown cache instance.
	 */
	public function __construct(
		Content_Resolver $resolver,
		Source_Fetcher $fetcher,
		Robots_Evaluator $robots_evaluator,
		Markdown_Renderer $renderer,
		Archive_Resolver $archive_resolver = null,
		Frontmatter_Generator $frontmatter_generator = null,
		Rendered_Content_Extractor $rendered_content_extractor = null,
		Content_Parser $content_parser = null,
		Extraction_Rules_Repository $rules_repository = null,
		Markdown_Cache $cache = null
	) {
		$this->resolver                   = $resolver;
		$this->fetcher                    = $fetcher;
		$this->robots_evaluator           = $robots_evaluator;
		$this->renderer                   = $renderer;
		$this->archive_resolver           = $archive_resolver;
		$this->frontmatter_generator      = $frontmatter_generator;
		$this->rendered_content_extractor = $rendered_content_extractor;
		$this->content_parser             = $content_parser;
		$this->rules_repository           = $rules_repository;
		$this->cache                      = $cache;
	}

	/**
	 * Get Archive Resolver instance lazily.
	 *
	 * @return Archive_Resolver
	 */
	protected function get_archive_resolver() {
		if ( null === $this->archive_resolver ) {
			$this->archive_resolver = new Archive_Resolver();
		}
		return $this->archive_resolver;
	}

	/**
	 * Get Frontmatter Generator instance lazily.
	 *
	 * @return Frontmatter_Generator
	 */
	protected function get_frontmatter_generator() {
		if ( null === $this->frontmatter_generator ) {
			$this->frontmatter_generator = new Frontmatter_Generator();
		}
		return $this->frontmatter_generator;
	}

	/**
	 * Get Rendered Content Extractor instance lazily.
	 *
	 * @return Rendered_Content_Extractor
	 */
	protected function get_rendered_content_extractor() {
		if ( null === $this->rendered_content_extractor ) {
			$this->rendered_content_extractor = new Rendered_Content_Extractor();
		}
		return $this->rendered_content_extractor;
	}

	/**
	 * Get Content Parser instance lazily.
	 *
	 * @return Content_Parser
	 */
	protected function get_content_parser() {
		if ( null === $this->content_parser ) {
			$this->content_parser = new Content_Parser();
		}
		return $this->content_parser;
	}

	/**
	 * Get Extraction Rules Repository instance lazily.
	 *
	 * @return Extraction_Rules_Repository
	 */
	protected function get_rules_repository() {
		if ( null === $this->rules_repository ) {
			$this->rules_repository = new Extraction_Rules_Repository();
		}
		return $this->rules_repository;
	}

	/**
	 * Get Cache instance lazily.
	 *
	 * @return Markdown_Cache
	 */
	protected function get_cache() {
		if ( null === $this->cache ) {
			$this->cache = new Markdown_Cache( new Settings() );
		}
		return $this->cache;
	}

	/**
	 * Representation Negotiator instance.
	 *
	 * @var Representation_Negotiator|null
	 */
	private $representation_negotiator;

	/**
	 * Get Representation Negotiator instance lazily.
	 *
	 * @return Representation_Negotiator
	 */
	public function get_representation_negotiator() {
		if ( null === $this->representation_negotiator ) {
			$this->representation_negotiator = new Representation_Negotiator();
		}
		return $this->representation_negotiator;
	}

	/**
	 * Set Representation Negotiator instance.
	 *
	 * @param Representation_Negotiator $negotiator Negotiator instance.
	 * @return void
	 */
	public function set_representation_negotiator( Representation_Negotiator $negotiator ) {
		$this->representation_negotiator = $negotiator;
	}

	/**
	 * Hook into WordPress to handle the request.
	 *
	 * @return void
	 */
	public function handle_request() {
		$request = Markdown_Request::from_globals();

		// Recursion guard: Internal loopback source fetch requests MUST NOT trigger Markdown negotiation/rendering.
		if ( $request->is_source_request() ) {
			return;
		}

		// Negotiate representation for canonical URLs or legacy ai_md requests.
		$negotiator = $this->get_representation_negotiator();
		$decision   = $negotiator->negotiate();

		$deliver = $decision->is_markdown() || 1 === (int) get_query_var( 'ai_md' );
		if ( ! $request->is_method_allowed() ) {
			if ( $deliver ) {
				$this->send_405( $request->is_head() );
			}
			return;
		}

		// Exclude ineligible contexts for negotiation.
		if ( is_admin() || is_feed() || is_search() || is_attachment() || is_preview() ) {
			return;
		}
		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return;
		}

		if ( ! $deliver ) {
			if ( 'negotiation_disabled' !== $decision->get_reason() && ! $this->headers_sent()
				&& ( is_singular() || is_home() || is_front_page() || is_archive() ) ) {
				$this->send_header( 'Vary: ' . $this->get_vary_header_value() );
				// Even explicit Markdown requests can fall back to HTML for protected crawlers.
				$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
				if ( false !== stripos( $accept, 'text/markdown' ) || 'search_engine_bot_html_protection' === $decision->get_reason() ) {
					$this->prevent_page_storage();
				}
			}
			return;
		}

		// 1. Try resolving singular post or homepage
		$post = $this->resolver->resolve_post();
		if ( $post ) {
			$this->handle_singular_delivery( $post, $request );
			return;
		}

		// 2. Try resolving public archive or taxonomy context
		$archive_context = $this->get_archive_resolver()->resolve();
		if ( $archive_context ) {
			$this->handle_archive_delivery( $archive_context, $request );
			return;
		}

		if ( 1 !== (int) get_query_var( 'ai_md' ) && ! $this->headers_sent() ) {
			// The requested representation is unavailable, e.g. pagination is disabled.
			$this->send_header( 'Vary: ' . $this->get_vary_header_value() );
			$this->prevent_page_storage();
		}

		// If legacy .md request was passed via ai_md, send 404. For canonical URL negotiation with no matching context, fall through to WP HTML.
		if ( 1 === (int) get_query_var( 'ai_md' ) ) {
			$this->log_debug_404_reason( 'archive_not_resolved' );
			$this->send_error_response( 404, 'Not Found', $request->is_head() );
		}
	}

	/**
	 * Handle delivery for a singular post or homepage.
	 *
	 * @param \WP_Post         $post    Resolved post object.
	 * @param Markdown_Request $request Incoming Markdown request.
	 * @return void
	 * @throws \Throwable On source fetch or rendering failure.
	 */
	protected function handle_singular_delivery( \WP_Post $post, Markdown_Request $request ) {
		$is_home_post = ( 'home' === $post->post_type || ( 0 === (int) $post->ID && 'index' === $post->post_name ) || ( function_exists( 'get_option' ) && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID ) );
		if ( $is_home_post && function_exists( 'home_url' ) ) {
			$permalink = home_url( '/' );
		} else {
			$permalink = get_permalink( $post );
		}

		if ( ! is_string( $permalink ) || '' === $permalink ) {
			$this->handle_delivery_error( 'source_fetch', new \RuntimeException( 'Missing or invalid permalink' ), $post );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		// 1. Check cache eligibility.
		$cache           = $this->get_cache();
		$cache_enabled   = $cache->is_cacheable( $request, 'singular', $post );
		$effective_rules = $this->get_rules_repository()->get_effective_rules_for_post( $post );
		$locale          = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
		$page            = function_exists( 'get_query_var' ) ? (int) get_query_var( 'page', 1 ) : 1;
		if ( $page < 1 ) {
			$page = 1;
		}

		if ( $cache_enabled ) {
			$entry = $cache->get_cached_entry( 'singular', $post, $permalink, $page, $locale, $effective_rules );
			if ( $entry ) {
				// Evaluate conditional HTTP request (ETag / If-None-Match, If-Modified-Since).
				if ( $cache->evaluate_conditional_request( $entry ) ) {
					$this->send_304( $entry, $request->is_head() );
					return;
				}
				$this->send_cached_success( $entry, $request->is_head(), 'HIT' );
				return;
			}
		}

		// 2. Lock & Fetch (Stampede Lock).
		$lock_acquired = false;
		if ( $cache_enabled ) {
			$lock_acquired = $cache->acquire_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
		}

		// Stage 1: Source Fetch.
		$source_response = null;
		try {
			$source_response = $this->fetcher->fetch( $permalink );
		} catch ( \Throwable $e ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
			}
			if ( 'TERMINATED' === $e->getMessage() ) {
				throw $e;
			}
			$this->handle_delivery_error( 'source_fetch', $e, $post );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		if ( 404 === $source_response->get_status_code() ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
			}
			$this->send_error_response( 404, 'Not Found', $request->is_head() );
			return;
		} elseif ( 200 !== $source_response->get_status_code() ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
			}
			$this->handle_delivery_error( 'source_fetch', new \RuntimeException( 'Source response HTTP ' . $source_response->get_status_code() ), $post );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		// Stage 2: Robots Evaluation.
		$robots_decision = $this->evaluate_robots_or_fail( $source_response, $post, $request );
		if ( ! $robots_decision ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
			}
			return;
		}

		// Stage 3: Markdown Render.
		$markdown = '';
		try {
			$markdown = $this->renderer->render( $post, $source_response->get_body() );
		} catch ( \Throwable $e ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
			}
			if ( 'TERMINATED' === $e->getMessage() ) {
				throw $e;
			}
			$this->handle_delivery_error( 'markdown_render', $e, $post );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		if ( '' === trim( $markdown ) ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
			}
			$exception = new \RuntimeException( 'Empty markdown content rendered' );
			$this->handle_delivery_error( 'markdown_render', $exception, $post );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		$modified_time = 0;
		if ( isset( $post->post_modified_gmt ) && '0000-00-00 00:00:00' !== $post->post_modified_gmt ) {
			$modified_time = strtotime( $post->post_modified_gmt );
		} elseif ( isset( $post->post_modified ) ) {
			$modified_time = strtotime( $post->post_modified );
		}
		if ( false === $modified_time ) {
			$modified_time = 0;
		}

		// Cache entry.
		if ( $cache_enabled && $lock_acquired ) {
			$robots_val = $robots_decision ? $robots_decision->get_x_robots_tag_header_value() : '';
			$cache->set_cached_entry(
				'singular',
				$post,
				$permalink,
				$page,
				$locale,
				$effective_rules,
				$markdown,
				$robots_val,
				$modified_time
			);
			$cache->release_lock( 'singular', $post, $permalink, $page, $locale, $effective_rules );
		}

		$cache_status = $cache_enabled ? ( $lock_acquired ? 'MISS' : 'BYPASS' ) : 'BYPASS';
		$this->send_success( $markdown, $permalink, $request->is_head(), $robots_decision, $cache_status, $modified_time );
	}

	/**
	 * Build a semantic listing from the posts selected by WordPress for this page.
	 *
	 * @param Archive_Context $context Posts index context.
	 * @return string
	 */
	private function render_posts_index( Archive_Context $context ) {
		global $wp_query;

		$html = '<h1>' . esc_html( $context->get_title() ) . '</h1>';
		foreach ( $wp_query->posts as $post ) {
			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
				continue;
			}

			$url = esc_url( get_permalink( $post ) );
			if ( '' === $url ) {
				continue;
			}

			$title = get_the_title( $post );
			$html .= '<h2><a href="' . $url . '">' . esc_html( '' !== $title ? $title : get_permalink( $post ) ) . '</a></h2>';
			if ( '' !== $post->post_excerpt ) {
				$html .= '<p>' . esc_html( wp_strip_all_tags( $post->post_excerpt ) ) . '</p>';
			}
		}

		$page = $context->get_paged();
		if ( $page > 1 ) {
			$html .= '<p><a href="' . esc_url( get_pagenum_link( $page - 1, false ) ) . '">' . esc_html__( 'Previous page', 'seories-markdown-generator' ) . '</a></p>';
		}
		if ( $page < (int) $wp_query->max_num_pages ) {
			$html .= '<p><a href="' . esc_url( get_pagenum_link( $page + 1, false ) ) . '">' . esc_html__( 'Next page', 'seories-markdown-generator' ) . '</a></p>';
		}

		return $html;
	}

	/**
	 * Handle delivery for a post type archive or taxonomy context.
	 *
	 * @param Archive_Context  $context Archive context.
	 * @param Markdown_Request $request Incoming Markdown request.
	 * @return void
	 * @throws \Throwable On source fetch or rendering failure.
	 */
	protected function handle_archive_delivery( Archive_Context $context, Markdown_Request $request ) {
		$permalink = $context->get_canonical_url();

		if ( ! is_string( $permalink ) || '' === $permalink ) {
			$this->handle_delivery_error( 'source_fetch', new \RuntimeException( 'Missing or invalid canonical archive URL' ), $context );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		// 1. Check cache eligibility.
		$cache           = $this->get_cache();
		$cache_enabled   = $cache->is_cacheable( $request, 'archive', $context );
		$effective_rules = $this->get_rules_repository()->get_effective_rules_for_archive( $context );
		$locale          = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
		$page            = function_exists( 'get_query_var' ) ? (int) get_query_var( 'paged', 1 ) : 1;
		if ( $page < 1 ) {
			$page = 1;
		}

		if ( $cache_enabled ) {
			$entry = $cache->get_cached_entry( 'archive', $context, $permalink, $page, $locale, $effective_rules );
			if ( $entry ) {
				// Evaluate conditional HTTP request (ETag / If-None-Match, If-Modified-Since).
				if ( $cache->evaluate_conditional_request( $entry ) ) {
					$this->send_304( $entry, $request->is_head() );
					return;
				}
				$this->send_cached_success( $entry, $request->is_head(), 'HIT' );
				return;
			}
		}

		// 2. Lock & Fetch (Stampede Lock).
		$lock_acquired = false;
		if ( $cache_enabled ) {
			$lock_acquired = $cache->acquire_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
		}

		// Stage 1: Source Fetch.
		$source_response = null;
		try {
			$source_response = $this->fetcher->fetch( $permalink );
		} catch ( \Throwable $e ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
			}
			if ( 'TERMINATED' === $e->getMessage() ) {
				throw $e;
			}
			$this->handle_delivery_error( 'source_fetch', $e, $context );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		if ( 404 === $source_response->get_status_code() ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
			}
			$this->log_debug_404_reason( 'archive_source_not_found', $context );
			$this->send_error_response( 404, 'Not Found', $request->is_head() );
			return;
		} elseif ( 200 !== $source_response->get_status_code() ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
			}
			$this->handle_delivery_error( 'source_fetch', new \RuntimeException( 'Source response HTTP ' . $source_response->get_status_code() ), $context );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		// Stage 2: Robots Evaluation.
		$robots_decision = $this->evaluate_robots_or_fail( $source_response, $context, $request );
		if ( ! $robots_decision ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
			}
			return;
		}

		// Stage 3: Content Extraction & Markdown Render.
		$markdown = '';
		try {
			$clean_html  = 'posts_index' === $context->get_context_type()
				? $this->render_posts_index( $context )
				: $this->get_rendered_content_extractor()->extract( $source_response->get_body(), $effective_rules );
			$body_md     = $this->get_content_parser()->parse( $clean_html );
			$frontmatter = $this->get_frontmatter_generator()->generate_for_archive( $context );
			$markdown    = $this->get_content_parser()->normalize_markdown( $frontmatter . "\n\n" . $body_md );
		} catch ( \Throwable $e ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
			}
			if ( 'TERMINATED' === $e->getMessage() ) {
				throw $e;
			}
			$this->handle_delivery_error( 'markdown_render', $e, $context );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		if ( '' === trim( $markdown ) ) {
			if ( $lock_acquired ) {
				$cache->release_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
			}
			$exception = new \RuntimeException( 'Empty markdown content rendered for archive' );
			$this->handle_delivery_error( 'markdown_render', $exception, $context );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return;
		}

		$modified_time = time();

		// Cache entry.
		if ( $cache_enabled && $lock_acquired ) {
			$robots_val = $robots_decision ? $robots_decision->get_x_robots_tag_header_value() : '';
			$cache->set_cached_entry(
				'archive',
				$context,
				$permalink,
				$page,
				$locale,
				$effective_rules,
				$markdown,
				$robots_val,
				$modified_time
			);
			$cache->release_lock( 'archive', $context, $permalink, $page, $locale, $effective_rules );
		}

		$cache_status = $cache_enabled ? ( $lock_acquired ? 'MISS' : 'BYPASS' ) : 'BYPASS';
		$this->send_success( $markdown, $permalink, $request->is_head(), $robots_decision, $cache_status, $modified_time );
	}

	/**
	 * Evaluate robots rules or send appropriate failure response.
	 *
	 * @param Source_Response               $source_response Source HTTP response.
	 * @param \WP_Post|Archive_Context|null $subject         Post or Archive context.
	 * @param Markdown_Request              $request         Markdown request instance.
	 * @return Robots_Decision|null Robots decision instance or null if disallowed.
	 * @throws \Throwable On robots evaluation failure.
	 */
	protected function evaluate_robots_or_fail( Source_Response $source_response, $subject, Markdown_Request $request ) {
		$robots_decision = null;
		try {
			$robots_decision = $this->robots_evaluator->evaluate(
				$source_response->get_body(),
				$source_response->get_headers(),
				'general'
			);
		} catch ( \Throwable $e ) {
			if ( 'TERMINATED' === $e->getMessage() ) {
				throw $e;
			}
			$this->handle_delivery_error( 'robots_evaluation', $e, $subject );
			$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
			return null;
		}

		if ( ! $robots_decision->is_allowed() ) {
			$reasons      = $robots_decision->get_reasons();
			$infra_errors = array(
				'dom_extension_unavailable',
				'dom_parse_failed',
				'empty_robots_source',
				'robots_input_too_large',
				'html_too_large',
				'invalid_html_input',
				'empty_html_input',
			);

			$matched_infra = array_intersect( $reasons, $infra_errors );
			if ( ! empty( $matched_infra ) ) {
				$exception = new \RuntimeException( 'Robots evaluation infra error: ' . implode( ', ', $matched_infra ) );
				$this->handle_delivery_error( 'robots_evaluation', $exception, $subject );
				$this->send_error_response( 503, 'Service Unavailable', $request->is_head() );
				return null;
			}
			// Note: noindex is not access control for content negotiation. Allow delivery while carrying X-Robots-Tag header.
		}

		return $robots_decision;
	}

	/**
	 * Log safe symbolic 404 failure reason when debug hook is attached.
	 *
	 * @param string                        $reason_code Safe symbolic reason code.
	 * @param \WP_Post|Archive_Context|null $subject     Associated subject context.
	 * @return void
	 */
	protected function log_debug_404_reason( $reason_code, $subject = null ) {
		if ( function_exists( 'do_action' ) ) {
			do_action( 'ai_markdown_generator_debug_404_reason', $reason_code, $subject );
		}
	}

	/**
	 * Log delivery error safely and fire developer action hook.
	 *
	 * @param string                        $stage     Error stage ('source_fetch', 'robots_evaluation', 'markdown_render').
	 * @param \Throwable                    $exception Exception instance causing the failure.
	 * @param \WP_Post|Archive_Context|null $subject   Associated post or archive object.
	 * @return void
	 */
	protected function handle_delivery_error( $stage, $exception, $subject = null ) {
		try {
			if ( function_exists( 'do_action' ) ) {
				do_action( 'ai_markdown_generator_delivery_error', $stage, $exception, $subject );
			}
		} catch ( \Throwable $ignored ) {
			// Prevent action handler exceptions from altering main delivery flow.
		}
	}

	/**
	 * Send 405 Method Not Allowed response.
	 *
	 * @param bool $is_head Whether this is a HEAD request.
	 * @return void
	 */
	protected function send_405( $is_head ) {
		$headers = array(
			'Allow'                  => 'GET, HEAD',
			'Content-Type'           => 'text/plain; charset=UTF-8',
			'X-Content-Type-Options' => 'nosniff',
		);
		$this->send_raw_response( 'Method Not Allowed', $headers, 405, $is_head );
	}

	/**
	 * Send an error response (404, 503).
	 *
	 * @param int    $status  HTTP status code.
	 * @param string $message Short fixed error message.
	 * @param bool   $is_head Whether this is a HEAD request.
	 * @return void
	 */
	protected function send_error_response( $status, $message, $is_head ) {
		if ( 404 === $status ) {
			global $wp_query;
			if ( is_object( $wp_query ) && method_exists( $wp_query, 'set_404' ) ) {
				$wp_query->set_404();
			}
		}

		$headers = array(
			'Content-Type'           => 'text/plain; charset=UTF-8',
			'X-Content-Type-Options' => 'nosniff',
		);

		$this->send_raw_response( $message, $headers, $status, $is_head );
	}

	/**
	 * Send 304 Not Modified response.
	 *
	 * @param Markdown_Cache_Entry $entry   Cache entry.
	 * @param bool                 $is_head Whether this is a HEAD request.
	 * @return void
	 */
	protected function send_304( Markdown_Cache_Entry $entry, $is_head ) {
		$permalink = $entry->get_canonical_url();
		$safe_url  = function_exists( 'esc_url_raw' ) ? esc_url_raw( $permalink ) : ( function_exists( 'esc_url' ) ? esc_url( $permalink ) : $permalink );

		$headers = array(
			'X-Content-Type-Options' => 'nosniff',
			'X-AI-Markdown-Cache'    => 'HIT',
			'Link'                   => '<' . $safe_url . '>; rel="canonical"',
		);

		$robots_header = $entry->get_robots_header();
		if ( '' !== $robots_header ) {
			$headers['X-Robots-Tag'] = $robots_header;
		}

		$etag = $entry->get_etag();
		if ( '' !== $etag ) {
			$headers['ETag'] = '"' . $etag . '"';
		}

		$modified = $entry->get_modified_time();
		if ( $modified > 0 ) {
			$headers['Last-Modified'] = gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT';
		}

		$this->send_raw_response( '', $headers, 304, $is_head );
	}

	/**
	 * Send cached 200 OK Markdown response.
	 *
	 * @param Markdown_Cache_Entry $entry        Cache entry.
	 * @param bool                 $is_head      Whether this is a HEAD request.
	 * @param string               $cache_status Cache status header value ('HIT', 'MISS', 'BYPASS').
	 * @return void
	 */
	protected function send_cached_success( Markdown_Cache_Entry $entry, $is_head, $cache_status = 'HIT' ) {
		$permalink = $entry->get_canonical_url();
		$safe_url  = function_exists( 'esc_url_raw' ) ? esc_url_raw( $permalink ) : ( function_exists( 'esc_url' ) ? esc_url( $permalink ) : $permalink );

		$headers = array(
			'Content-Type'           => $entry->get_content_type(),
			'X-Content-Type-Options' => 'nosniff',
			'X-AI-Markdown-Cache'    => $cache_status,
			'Link'                   => '<' . $safe_url . '>; rel="canonical"',
		);

		$robots_header = $entry->get_robots_header();
		if ( '' !== $robots_header ) {
			$headers['X-Robots-Tag'] = $robots_header;
		}

		$etag = $entry->get_etag();
		if ( '' !== $etag ) {
			$headers['ETag'] = '"' . $etag . '"';
		}

		$modified = $entry->get_modified_time();
		if ( $modified > 0 ) {
			$headers['Last-Modified'] = gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT';
		}

		$this->send_raw_response( $entry->get_markdown(), $headers, 200, $is_head );
	}

	/**
	 * Send 200 OK Markdown response.
	 *
	 * @param string               $markdown        Markdown content.
	 * @param string               $permalink       Canonical HTML URL.
	 * @param bool                 $is_head         Whether this is a HEAD request.
	 * @param Robots_Decision|null $robots_decision Evaluated robots decision.
	 * @param string               $cache_status    Cache status ('HIT', 'MISS', 'BYPASS').
	 * @param int                  $modified_time   Last modified timestamp.
	 * @return void
	 */
	protected function send_success( $markdown, $permalink, $is_head, Robots_Decision $robots_decision = null, $cache_status = 'BYPASS', $modified_time = 0 ) {
		$safe_url = function_exists( 'esc_url_raw' ) ? esc_url_raw( $permalink ) : ( function_exists( 'esc_url' ) ? esc_url( $permalink ) : $permalink );

		$headers = array(
			'Content-Type'           => 'text/markdown; charset=UTF-8',
			'X-Content-Type-Options' => 'nosniff',
			'X-AI-Markdown-Cache'    => $cache_status,
			'Link'                   => '<' . $safe_url . '>; rel="canonical"',
		);

		if ( $robots_decision instanceof Robots_Decision ) {
			$x_robots_tag = $robots_decision->get_x_robots_tag_header_value();
			if ( '' !== $x_robots_tag ) {
				$headers['X-Robots-Tag'] = $x_robots_tag;
			}
		}

		if ( '' !== $markdown ) {
			$headers['ETag'] = '"' . md5( $markdown ) . '"';
		}

		if ( $modified_time > 0 ) {
			$headers['Last-Modified'] = gmdate( 'D, d M Y H:i:s', $modified_time ) . ' GMT';
		}

		$this->send_raw_response( $markdown, $headers, 200, $is_head );
	}

	/**
	 * Calculate Vary header value safely.
	 *
	 * @return string
	 */
	protected function get_vary_header_value() {
		return $this->merge_vary_headers( headers_list() );
	}

	/**
	 * Merge whole field names from every Vary line, preserving existing spelling.
	 *
	 * @param string[] $headers Pending response headers.
	 * @return string
	 */
	protected function merge_vary_headers( array $headers ) {
		$fields = array();
		foreach ( $headers as $line ) {
			if ( 0 !== stripos( $line, 'Vary:' ) ) {
				continue;
			}
			foreach ( explode( ',', substr( $line, 5 ) ) as $field ) {
				$field = trim( $field );
				if ( '*' === $field ) {
					return '*';
				}
				if ( '' !== $field ) {
					$fields[ strtolower( $field ) ] = $field;
				}
			}
		}
		$fields['accept']     = 'Accept';
		$fields['user-agent'] = 'User-Agent';
		return implode( ', ', $fields );
	}

	/**
	 * Suppress full-page storage after the internal Markdown cache lookup.
	 */
	private function prevent_page_storage() {
		if ( did_action( 'template_redirect' ) && ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared WordPress page-cache plugin convention.
			define( 'DONOTCACHEPAGE', true );
		}
		$this->send_header( 'Cache-Control: private, no-store' );
	}

	/**
	 * Clean any active cleanable output buffers to prevent external minifiers or plugins from corrupting the raw response.
	 *
	 * @return void
	 */
	protected function clean_output_buffers() {
		if ( ( defined( 'AI_MARKDOWN_GENERATOR_TESTS' ) && AI_MARKDOWN_GENERATOR_TESTS ) || defined( 'PHPUNIT_COMPOSER_INSTALL' ) || defined( '__PHPUNIT_PHAR__' ) ) {
			return;
		}

		while ( ob_get_level() > 0 ) {
			$level = ob_get_level();
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for non-removable or closed output buffers.
			if ( ! @ob_end_clean() ) {
				break;
			}
			if ( ob_get_level() === $level ) {
				break;
			}
		}
	}

	/**
	 * Send raw response safely, clearing output buffers and sending headers before echoing content.
	 *
	 * @param string $body    Response body string.
	 * @param array  $headers Associative array of header name => header value.
	 * @param int    $status  HTTP status code (default 200).
	 * @param bool   $is_head Whether this is a HEAD request.
	 * @return void
	 */
	protected function send_raw_response( $body, array $headers = array(), $status = 200, $is_head = false ) {
		$this->clean_output_buffers();

		$output = is_string( $body ) ? Markdown_Renderer::prepare_download( $body ) : '';

		if ( ! $this->headers_sent() ) {
			status_header( $status );
			$this->prevent_page_storage();
			$headers['Vary'] = $this->get_vary_header_value();

			foreach ( $headers as $name => $value ) {
				if ( '' !== $value && null !== $value ) {
					$this->send_header( $name . ': ' . $value );
				}
			}

			if ( ! $is_head && '' !== $output && ! isset( $headers['Content-Length'] ) ) {
				$this->send_header( 'Content-Length: ' . strlen( $output ) );
			}

			if ( ! isset( $headers['X-Accel-Buffering'] ) ) {
				$this->send_header( 'X-Accel-Buffering: no' );
			}
		}

		if ( ! $is_head && '' !== $output ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Prepared UTF-8 Markdown bytes, not HTML.
			echo $output;
		}

		if ( function_exists( 'flush' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe flush for output stream transmission.
			@flush();
		}

		$this->terminate();
	}

	/**
	 * Check if HTTP headers have already been sent.
	 * Isolated to allow overriding in unit tests.
	 *
	 * @return bool True if headers were sent, false otherwise.
	 */
	protected function headers_sent() {
		return headers_sent();
	}

	/**
	 * Send HTTP header.
	 * Isolated to allow overriding and recording in unit tests.
	 *
	 * @param string $header  Header string.
	 * @param bool   $replace Whether to replace previously sent header.
	 * @return void
	 */
	protected function send_header( $header, $replace = true ) {
		header( $header, $replace );
	}

	/**
	 * Terminate execution.
	 * Isolated to allow overriding in unit tests.
	 *
	 * @return void
	 */
	protected function terminate() {
		exit;
	}
}
