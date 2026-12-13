<?php
/**
 * Markdown renderer orchestrator.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Renderer
 *
 * Coordinates the full Markdown generation pipeline: checks post eligibility,
 * generates YAML frontmatter, parses the body content, and returns the compiled
 * Markdown document.
 */
class Markdown_Renderer {

	/**
	 * Neutralize raw HTML tags without encoding YAML quotes, URLs or code examples.
	 *
	 * @param string $markdown Serialized Markdown document.
	 * @return string
	 */
	public static function prepare_download( $markdown ) {
		// Preserve Markdown code spans and fenced blocks emitted by Content_Parser.

		$pattern = '~(?<!\x60)(\x60+)(?!\x60).*?(?<!\x60)\1(?!\x60)(*SKIP)(*F)|<br\s*/?>(*SKIP)(*F)|</?[a-z][a-z0-9-]*(?:\s[^<>]*)?/?>~is';
		$output  = preg_replace_callback(
			$pattern,
			static function ( $matches ) {
				return str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $matches[0] );
			},
			$markdown
		);

		return null === $output ? str_replace( '<', '&lt;', $markdown ) : $output;
	}

	/**
	 * Eligibility evaluator service.
	 *
	 * @var Content_Eligibility_Evaluator
	 */
	protected $eligibility_evaluator;

	/**
	 * Frontmatter generator service.
	 *
	 * @var Frontmatter_Generator
	 */
	protected $frontmatter_generator;

	/**
	 * Content parser service.
	 *
	 * @var Content_Parser
	 */
	protected $content_parser;

	/**
	 * Rendered content extractor service.
	 *
	 * @var Rendered_Content_Extractor
	 */
	protected $extractor;

	/**
	 * Extraction rules repository service.
	 *
	 * @var Extraction_Rules_Repository|null
	 */
	protected $rules_repository;

	/**
	 * Constructor.
	 *
	 * @param Content_Eligibility_Evaluator|null $eligibility_evaluator Evaluator instance.
	 * @param Frontmatter_Generator|null         $frontmatter_generator Generator instance.
	 * @param Content_Parser|null                $content_parser        Parser instance.
	 * @param Rendered_Content_Extractor|null    $extractor             Extractor instance.
	 * @param Extraction_Rules_Repository|null   $rules_repository      Extraction rules repository instance.
	 */
	public function __construct(
		Content_Eligibility_Evaluator $eligibility_evaluator = null,
		Frontmatter_Generator $frontmatter_generator = null,
		Content_Parser $content_parser = null,
		Rendered_Content_Extractor $extractor = null,
		Extraction_Rules_Repository $rules_repository = null
	) {
		$this->eligibility_evaluator = null !== $eligibility_evaluator ? $eligibility_evaluator : new Content_Eligibility_Evaluator();
		$this->frontmatter_generator = null !== $frontmatter_generator ? $frontmatter_generator : new Frontmatter_Generator();
		$this->content_parser        = null !== $content_parser ? $content_parser : new Content_Parser();
		$this->extractor             = null !== $extractor ? $extractor : new Rendered_Content_Extractor();
		$this->rules_repository      = $rules_repository;
	}

	/**
	 * Get the associated Content Eligibility Evaluator.
	 *
	 * @return Content_Eligibility_Evaluator
	 */
	public function get_eligibility_evaluator() {
		return $this->eligibility_evaluator;
	}

	/**
	 * Get the associated Frontmatter Generator.
	 *
	 * @return Frontmatter_Generator
	 */
	public function get_frontmatter_generator() {
		return $this->frontmatter_generator;
	}

	/**
	 * Get the associated Content Parser.
	 *
	 * @return Content_Parser
	 */
	public function get_content_parser() {
		return $this->content_parser;
	}

	/**
	 * Get the associated Rendered Content Extractor.
	 *
	 * @return Rendered_Content_Extractor
	 */
	public function get_extractor() {
		return $this->extractor;
	}

	/**
	 * Render a post to its structured Markdown representation.
	 *
	 * Verifies post eligibility first. If ineligible, throws a RuntimeException.
	 * Attempts extraction from $rendered_html first; falls back to the_content / post_content.
	 * If the body remains empty, throws controlled empty_markdown_body RuntimeException.
	 *
	 * @param \WP_Post|int|mixed    $post          WP_Post instance or post ID.
	 * @param string                $rendered_html Optional full rendered page HTML string from canonical request.
	 * @param Extraction_Rules|null $custom_rules  Optional custom extraction rules.
	 * @return string Structured Markdown content.
	 *
	 * @throws \InvalidArgumentException When post object or ID is invalid.
	 * @throws \RuntimeException When post is ineligible or produced body is empty.
	 */
	public function render( $post, $rendered_html = '', Extraction_Rules $custom_rules = null ) {
		$result = $this->render_with_diagnostic( $post, $rendered_html, $custom_rules );
		return $result['markdown'];
	}

	/**
	 * Render a post to its structured Markdown representation along with extraction diagnostics.
	 *
	 * @param \WP_Post|int|mixed    $post          WP_Post instance or post ID.
	 * @param string                $rendered_html Optional full rendered page HTML string.
	 * @param Extraction_Rules|null $custom_rules  Optional custom extraction rules.
	 * @return array Array with 'markdown' (string) and 'diagnostic' (Extraction_Diagnostic).
	 *
	 * @throws \InvalidArgumentException When post object or ID is invalid.
	 * @throws \RuntimeException When post is ineligible or produced body is empty.
	 */
	public function render_with_diagnostic( $post, $rendered_html = '', Extraction_Rules $custom_rules = null ) {
		$post_obj = $this->resolve_post( $post );
		if ( ! $post_obj ) {
			throw new \InvalidArgumentException( 'Invalid post object or ID provided.' );
		}

		if ( 'home' === $post_obj->post_type || ( 0 === (int) $post_obj->ID && 'index' === $post_obj->post_name ) ) {
			// Virtual home post is allowed by default.
		} else {
			$eligibility = $this->eligibility_evaluator->evaluate( $post_obj );
			if ( $eligibility->is_denied() ) {
				$reasons = implode( ', ', $eligibility->get_reasons() );
				throw new \RuntimeException( 'Post is ineligible for Markdown publication. Reasons: ' . esc_html( $reasons ) );
			}
		}

		$frontmatter = $this->frontmatter_generator->generate( $post_obj );
		$body        = '';
		$diagnostic  = new Extraction_Diagnostic( 0, 0, array(), false, array(), 'none' );

		// Resolve effective rules for this post if not explicitly passed.
		$effective_rules = $custom_rules;
		if ( null === $effective_rules && null !== $this->rules_repository ) {
			$effective_rules = $this->rules_repository->get_effective_rules_for_post( $post_obj );
		}

		// 1. Primary: Extract main content area from canonical rendered HTML if provided.
		if ( is_string( $rendered_html ) && '' !== trim( $rendered_html ) ) {
			$extraction_result = $this->extractor->extract_with_diagnostic( $rendered_html, $effective_rules );
			$extracted_html    = $extraction_result['html'];
			$diagnostic        = $extraction_result['diagnostic'];

			if ( '' !== trim( $extracted_html ) ) {
				$body = $this->content_parser->parse( $extracted_html );
			}
		}

		// 2. Fallback: Parse the_content output or raw post_content database field.
		if ( '' === trim( $body ) ) {
			$source = 'processed';
			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'ai_markdown_generator_content_source', $source, $post_obj );
				if ( is_string( $filtered ) && in_array( $filtered, array( 'processed', 'raw' ), true ) ) {
					$source = $filtered;
				}
			}

			$raw_content = isset( $post_obj->post_content ) ? (string) $post_obj->post_content : '';

			if ( 'processed' === $source && function_exists( 'apply_filters' ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				$content = apply_filters( 'the_content', $raw_content );
			} else {
				$content = $raw_content;
			}

			if ( '' !== trim( $content ) ) {
				$body = $this->content_parser->parse( $content );
			}
		}

		// 3. Strict failure: If body is still empty, do not return frontmatter-only; throw controlled exception.
		if ( '' === trim( $body ) ) {
			throw new \RuntimeException( 'empty_markdown_body' );
		}

		$output = $this->content_parser->normalize_markdown( $frontmatter . "\n\n" . $body );

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter final rendered Markdown document output.
			 *
			 * @param string   $output   Rendered Markdown content.
			 * @param \WP_Post $post_obj Post object.
			 */
			$filtered_output = apply_filters( 'ai_markdown_generator_markdown_output', $output, $post_obj );
			if ( is_string( $filtered_output ) ) {
				$output = $this->content_parser->normalize_markdown( $filtered_output );
			}
		}

		return array(
			'markdown'   => $output,
			'diagnostic' => $diagnostic,
		);
	}

	/**
	 * Resolve input post parameter to a WP_Post object.
	 *
	 * @param mixed $post Post ID or WP_Post object.
	 * @return \WP_Post|null
	 */
	protected function resolve_post( $post ) {
		if ( $post instanceof \WP_Post ) {
			return $post;
		}
		if ( is_int( $post ) || ( is_string( $post ) && ctype_digit( $post ) && '' !== $post ) ) {
			if ( function_exists( 'get_post' ) ) {
				$resolved = get_post( (int) $post );
				if ( $resolved instanceof \WP_Post ) {
					return $resolved;
				}
			}
		}
		return null;
	}
}
