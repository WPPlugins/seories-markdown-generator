<?php
/**
 * Singular content eligibility evaluator.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Content_Eligibility_Evaluator
 *
 * Evaluates whether a specific WordPress post is eligible for Markdown publication
 * based on post type, status, password protection, visibility, and custom filters.
 *
 * Security model: Eligibility filters may further restrict eligible content,
 * but cannot make baseline-ineligible content eligible. If the baseline evaluation
 * produces a denied decision, no filter can override it to allowed.
 */
class Content_Eligibility_Evaluator {

	/**
	 * Content type registry instance.
	 *
	 * @var Content_Type_Registry
	 */
	protected $registry;

	/**
	 * Constructor.
	 *
	 * @param Content_Type_Registry|null $registry Content type registry instance.
	 */
	public function __construct( Content_Type_Registry $registry = null ) {
		$this->registry = null !== $registry ? $registry : new Content_Type_Registry();
	}

	/**
	 * Get the associated Content Type Registry.
	 *
	 * @return Content_Type_Registry
	 */
	public function get_registry() {
		return $this->registry;
	}

	/**
	 * Evaluate a specific post for Markdown publication eligibility.
	 *
	 * Accepts only WP_Post instances or valid integer post IDs that resolve
	 * to a WP_Post via get_post(). Any other input type is rejected as invalid_post.
	 *
	 * @param \WP_Post|int|mixed $post WP_Post instance or integer post ID.
	 * @return Eligibility_Decision
	 */
	public function evaluate( $post ) {
		// 1. Resolve input to a WP_Post object.
		$post_obj = $this->resolve_post( $post );

		if ( ! ( $post_obj instanceof \WP_Post ) ) {
			return Eligibility_Decision::deny(
				array( 'invalid_post' ),
				array( 'input_type' => gettype( $post ) )
			);
		}

		$post_id   = (int) $post_obj->ID;
		$post_type = (string) $post_obj->post_type;
		$reasons   = array();
		$context   = array(
			'post_id'   => $post_id,
			'post_type' => $post_type,
		);

		// 2. Validate Post Type against Registry.
		if ( ! $this->registry->is_supported( $post_type ) ) {
			$type_obj = $this->registry->get_post_type_object( $post_type );

			if ( in_array( $post_type, $this->registry->get_excluded_post_types(), true ) ) {
				$reasons[] = 'excluded_post_type';
			} elseif ( ! $type_obj ) {
				$reasons[] = 'unsupported_post_type';
			} elseif ( empty( $type_obj->public ) ) {
				$reasons[] = 'post_type_not_public';
			} elseif ( empty( $type_obj->_builtin ) && empty( $type_obj->publicly_queryable ) ) {
				$reasons[] = 'post_type_not_publicly_queryable';
			} else {
				$reasons[] = 'unsupported_post_type';
			}
		}

		// 3. Validate Post Status (strictly 'publish').
		$status                 = function_exists( 'get_post_status' ) ? get_post_status( $post_obj ) : ( isset( $post_obj->post_status ) ? $post_obj->post_status : '' );
		$context['post_status'] = is_string( $status ) ? $status : '';
		if ( 'publish' !== $status ) {
			$reasons[] = 'post_not_published';
		}

		// 4. Validate Password Protection (check post field directly, do not rely solely on cookie state).
		$has_password = ! empty( $post_obj->post_password );
		$is_pw_req    = function_exists( 'post_password_required' ) && post_password_required( $post_obj );
		if ( $has_password || $is_pw_req ) {
			$reasons[] = 'password_protected';
		}

		// 5. Validate Public Visibility.
		if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post_obj ) ) {
			if ( ! in_array( 'post_not_published', $reasons, true ) ) {
				$reasons[] = 'not_publicly_viewable';
			}
		}

		// 6. Validate Permalink Availability.
		$permalink = function_exists( 'get_permalink' ) ? get_permalink( $post_obj ) : '';
		if ( empty( $permalink ) || false === $permalink ) {
			$reasons[] = 'missing_permalink';
		}

		// 7. Construct baseline decision.
		$baseline_decision = empty( $reasons )
			? Eligibility_Decision::allow( array( 'allowed' ), $context )
			: Eligibility_Decision::deny( $reasons, $context );

		// 8. Apply final filter.
		return $this->apply_eligibility_filter( $baseline_decision, $post_obj );
	}

	/**
	 * Resolve a post input to a WP_Post instance.
	 *
	 * Only accepts:
	 * - WP_Post instances (returned as-is)
	 * - Integer post IDs (resolved via get_post(), result must be WP_Post)
	 *
	 * @param mixed $post Input post or ID.
	 * @return \WP_Post|null
	 */
	protected function resolve_post( $post ) {
		if ( $post instanceof \WP_Post ) {
			return $post;
		}

		// Accept integer or numeric string IDs.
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

	/**
	 * Apply the content eligibility filter safely.
	 *
	 * Security model: The filter may further restrict an allowed baseline decision
	 * (returning a denied decision), or leave the baseline decision unchanged.
	 * The filter CANNOT convert a denied baseline decision into an allowed one.
	 *
	 * When the filter returns a denied decision for an already-denied baseline,
	 * the result preserves the original baseline reasons merged with any new ones.
	 *
	 * @param Eligibility_Decision $baseline_decision The baseline evaluation result.
	 * @param \WP_Post             $post_obj          The post being evaluated.
	 * @return Eligibility_Decision
	 */
	protected function apply_eligibility_filter( Eligibility_Decision $baseline_decision, \WP_Post $post_obj ) {
		if ( ! function_exists( 'apply_filters' ) ) {
			return $baseline_decision;
		}

		/**
		 * Filter content eligibility decision.
		 *
		 * Allows developers to add additional restrictions or domain-specific
		 * rules (e.g. paywall, membership requirements). The filter may:
		 * - Return the original $decision unchanged (no effect).
		 * - Return a new denied Eligibility_Decision to restrict eligible content.
		 *
		 * The filter cannot make baseline-ineligible content eligible. If the
		 * baseline decision is denied, any attempt to return an allowed decision
		 * from this filter is silently rejected and the baseline denial is kept.
		 *
		 * @param Eligibility_Decision          $decision  Baseline decision.
		 * @param \WP_Post                      $post_obj  Post object being evaluated.
		 * @param Content_Eligibility_Evaluator $evaluator Evaluator instance.
		 */
		$filtered = apply_filters( 'ai_markdown_generator_content_eligibility', $baseline_decision, $post_obj, $this );

		// If filter returned a non-Decision value, keep baseline.
		if ( ! ( $filtered instanceof Eligibility_Decision ) ) {
			return $baseline_decision;
		}

		// If baseline is denied, filter cannot promote to allowed.
		if ( $baseline_decision->is_denied() ) {
			if ( $filtered->is_allowed() ) {
				// Reject the filter's attempt to override a baseline denial.
				return $baseline_decision;
			}

			// Filter added a new denial: merge reasons to preserve baseline security reasons.
			$merged_reasons = array_values( array_unique( array_merge( $baseline_decision->get_reasons(), $filtered->get_reasons() ) ) );
			return Eligibility_Decision::deny( $merged_reasons, $baseline_decision->get_context() );
		}

		// Baseline is allowed: filter may restrict it or leave it as-is.
		return $filtered;
	}
}
