<?php
/**
 * Robots policy: rules for Markdown publication eligibility.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Robots_Policy
 *
 * Evaluates parsed robots directives for Markdown delivery guidance.
 *
 * Policy rules & architectural principles:
 *   - Robots directives (such as 'noindex', 'none', or 'noarchive') provide search indexing
 *     guidance and do not act as access control barriers.
 *   - Public, published, and viewable content remains eligible for Markdown delivery.
 *   - Detected robots directives are preserved and forwarded as HTTP 'X-Robots-Tag' headers
 *     in Markdown responses to ensure downstream AI consumers receive consistent indexing metadata.
 *   - Custom filters ('ai_markdown_generator_robots_policy') may apply additional restrictions
 *     but cannot bypass core content eligibility rules (draft, private, or password-protected content).
 *   - Traditional search engine crawlers (Googlebot, Bingbot, YandexBot) are served standard HTML
 *     at the representation negotiation layer.
 */
class Robots_Policy {

	/**
	 * Evaluate parsed directives against the robots policy for a specific target scope.
	 *
	 * Robots metadata provides indexing and presentation instructions for web crawlers rather
	 * than access control. Public, viewable, and published content remains accessible as Markdown
	 * while effective robots directives are preserved for header propagation via X-Robots-Tag.
	 *
	 * @param Robots_Directives $directives   Parsed directives to evaluate.
	 * @param string            $target_scope Target bot scope. Default 'general'.
	 * @return Robots_Decision
	 */
	public function evaluate( Robots_Directives $directives, $target_scope = 'general' ) {
		$target = is_string( $target_scope ) ? strtolower( trim( $target_scope ) ) : 'general';
		$target = preg_replace( '/[^a-z0-9_\-]/', '', $target );
		if ( '' === $target ) {
			$target = 'general';
		}

		// Baseline policy: allow publication, directives preserved in decision for header emission.
		$baseline = Robots_Decision::allow( array( 'robots_allowed' ), $directives );

		return $this->apply_policy_filter(
			$baseline,
			$directives,
			false
		);
	}

	/**
	 * Determine the specific reason code for a noindex directive source.
	 *
	 * Maps correctly to the source label that triggered the noindex in the evaluated scope.
	 *
	 * @param Robots_Directives $directives Parsed directives.
	 * @param string            $scope      The scope that triggered the directive.
	 * @return string Reason code.
	 */
	protected function determine_noindex_reason( Robots_Directives $directives, $scope ) {
		$source = $directives->get_directive_source( 'noindex', $scope );

		if ( 'x_robots_tag' === $source ) {
			return 'x_robots_tag_noindex';
		}
		if ( is_string( $source ) && 0 === strpos( $source, 'meta_' ) ) {
			return $source . '_noindex'; // e.g. meta_robots_noindex, meta_googlebot_noindex.
		}

		return 'meta_robots_noindex';
	}

	/**
	 * Apply the robots policy filter to the baseline decision.
	 *
	 * Security contract:
	 *   - If $is_baseline_denied is true, filter cannot promote the decision to allowed.
	 *   - If the filter adds new denial reasons, they are merged with baseline reasons.
	 *   - If the filter returns a non-Robots_Decision value, baseline is kept.
	 *
	 * @param Robots_Decision   $baseline    The baseline policy decision.
	 * @param Robots_Directives $directives  The directives that produced the decision.
	 * @param bool              $is_baseline_denied Whether the baseline is a denial.
	 * @return Robots_Decision
	 */
	protected function apply_policy_filter( Robots_Decision $baseline, Robots_Directives $directives, $is_baseline_denied ) {
		if ( ! function_exists( 'apply_filters' ) ) {
			return $baseline;
		}

		/**
		 * Filter the robots policy decision.
		 *
		 * Allows additional restrictions to be added to the robots policy decision.
		 *
		 * @param Robots_Decision   $decision   Baseline decision.
		 * @param Robots_Directives $directives Parsed directives.
		 * @param Robots_Policy     $policy     Policy instance.
		 */
		$filtered = apply_filters( 'ai_markdown_generator_robots_policy', $baseline, $directives, $this );

		if ( ! ( $filtered instanceof Robots_Decision ) ) {
			return $baseline;
		}

		// Baseline denied: filter cannot promote to allowed.
		if ( $is_baseline_denied ) {
			if ( $filtered->is_allowed() ) {
				return $baseline;
			}

			// Filter added a denial: merge reasons.
			$merged = array_values( array_unique( array_merge( $baseline->get_reasons(), $filtered->get_reasons() ) ) );
			return Robots_Decision::deny( $merged, $directives );
		}

		// Baseline allowed: filter may further restrict.
		return $filtered;
	}
}
