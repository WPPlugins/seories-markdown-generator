<?php
/**
 * Robots evaluation orchestrator.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Robots_Evaluator
 *
 * Orchestrates parsing and policy evaluation for robots directives.
 *
 * Input: raw HTML string + raw response headers.
 * Output: Robots_Decision indicating whether Markdown publication is permitted.
 *
 * Fail-closed behaviour
 * ---------------------
 * The evaluator is fail-closed: when input is invalid, empty/whitespace, too large, or when
 * required extensions are unavailable, it returns a denied decision rather than
 * an ambiguous allowed one.
 *
 * Security contract
 * -----------------
 * - Baseline denied decisions cannot be promoted to allowed via the final filter.
 * - Baseline allowed decisions CAN be further restricted to denied via the filter.
 * - Baseline reasons are always preserved; filter reasons are merged.
 * - Non-Robots_Decision filter returns are silently ignored.
 *
 * HTML size limit
 * ---------------
 * Default: 5 MB. Filterable via 'ai_markdown_generator_max_robots_html_bytes'.
 * Values below 1 byte or above 50 MB are clamped.
 */
class Robots_Evaluator {

	/**
	 * Absolute minimum HTML size limit (1 byte).
	 */
	const MIN_HTML_BYTES = 1;

	/**
	 * Absolute maximum HTML size limit (50 MB).
	 */
	const ABSOLUTE_MAX_HTML_BYTES = 52428800;

	/**
	 * Default maximum HTML size limit (5 MB).
	 */
	const DEFAULT_MAX_HTML_BYTES = 5242880;

	/**
	 * Robots parser service.
	 *
	 * @var Robots_Parser
	 */
	protected $parser;

	/**
	 * Robots policy service.
	 *
	 * @var Robots_Policy
	 */
	protected $policy;

	/**
	 * Constructor.
	 *
	 * @param Robots_Parser|null $parser Parser instance (or null to use default).
	 * @param Robots_Policy|null $policy Policy instance (or null to use default).
	 */
	public function __construct( Robots_Parser $parser = null, Robots_Policy $policy = null ) {
		$this->parser = null !== $parser ? $parser : new Robots_Parser();
		$this->policy = null !== $policy ? $policy : new Robots_Policy();
	}

	/**
	 * Get the robots parser service.
	 *
	 * @return Robots_Parser
	 */
	public function get_parser() {
		return $this->parser;
	}

	/**
	 * Get the robots policy service.
	 *
	 * @return Robots_Policy
	 */
	public function get_policy() {
		return $this->policy;
	}

	/**
	 * Evaluate robots directives from HTML and response headers.
	 *
	 * @param string       $html         Raw HTML content of the page.
	 * @param array|string $headers      Raw response headers (array, string, or Traversable).
	 * @param string       $target_scope Target bot scope. Default 'general'.
	 * @return Robots_Decision
	 */
	public function evaluate( $html, $headers = array(), $target_scope = 'general' ) {
		// 1. Validate HTML input type.
		if ( ! is_string( $html ) ) {
			return Robots_Decision::deny(
				array( 'invalid_html_input' ),
				null,
				array( 'invalid_html_input' )
			);
		}

		// 2. Reject empty/whitespace-only HTML (fail-closed).
		if ( '' === trim( $html ) ) {
			return Robots_Decision::deny(
				array( 'empty_robots_source' ),
				null,
				array( 'empty_robots_source' )
			);
		}

		// 3. Enforce HTML size limit.
		$max_bytes = $this->get_max_html_bytes();
		if ( strlen( $html ) > $max_bytes ) {
			return Robots_Decision::deny(
				array( 'robots_input_too_large' ),
				null,
				array( 'robots_input_too_large' )
			);
		}

		// 4. Check DOMDocument availability (required for HTML parsing).
		if ( ! class_exists( 'DOMDocument' ) ) {
			return Robots_Decision::deny(
				array( 'dom_extension_unavailable' ),
				null,
				array( 'dom_extension_unavailable' )
			);
		}

		// 5. Parse HTML meta directives (pass max_bytes to parser to align bounds).
		$html_directives = $this->parser->parse_html( $html, $max_bytes );
		$html_warnings   = $this->parser->get_last_warnings();

		// 6. Parse HTTP header directives.
		$header_directives = $this->parser->parse_headers( $headers );
		$header_warnings   = $this->parser->get_last_warnings();

		$all_warnings = array_merge( $html_warnings, $header_warnings );

		// 7. Check for fatal parse failure / warning tags to prevent false positives.
		$fatal_warnings = array(
			'html_too_large',
			'invalid_html_input',
			'empty_html_input',
			'dom_extension_unavailable',
			'dom_parse_failed',
		);

		foreach ( $fatal_warnings as $fatal ) {
			if ( in_array( $fatal, $all_warnings, true ) ) {
				$reason = $fatal;
				if ( 'html_too_large' === $reason ) {
					$reason = 'robots_input_too_large';
				}
				if ( 'empty_html_input' === $reason ) {
					$reason = 'empty_robots_source';
				}
				return Robots_Decision::deny(
					array( $reason ),
					$this->merge_directives( $html_directives, $header_directives ),
					$all_warnings
				);
			}
		}

		// 8. Merge HTML and header directives.
		$merged = $this->merge_directives( $html_directives, $header_directives );

		// 9. Apply policy.
		$baseline = $this->policy->evaluate( $merged, $target_scope );

		// Attach warnings to the baseline decision.
		$baseline = $this->attach_warnings( $baseline, $all_warnings );

		// 10. Apply final evaluator-level filter.
		return $this->apply_final_filter( $baseline, $merged, $html, $headers );
	}

	// -------------------------------------------------------------------------
	// Internal helpers
	// -------------------------------------------------------------------------

	/**
	 * Get the effective maximum HTML size limit in bytes.
	 *
	 * Applies the 'ai_markdown_generator_max_robots_html_bytes' filter and clamps
	 * the result to [MIN_HTML_BYTES, ABSOLUTE_MAX_HTML_BYTES].
	 *
	 * @return int
	 */
	protected function get_max_html_bytes() {
		$max = self::DEFAULT_MAX_HTML_BYTES;

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter the maximum HTML byte size accepted for robots evaluation.
			 *
			 * @param int $max Default maximum (5 MB).
			 */
			$filtered = apply_filters( 'ai_markdown_generator_max_robots_html_bytes', $max );
			if ( is_int( $filtered ) || ( is_string( $filtered ) && ctype_digit( $filtered ) ) ) {
				$max = (int) $filtered;
			}
		}

		// Clamp to safe range.
		return max( self::MIN_HTML_BYTES, min( self::ABSOLUTE_MAX_HTML_BYTES, $max ) );
	}

	/**
	 * Merge two Robots_Directives instances.
	 *
	 * Directives from X-Robots-Tag headers are merged with meta directives.
	 * Directives from both sources are combined and preserved.
	 *
	 * @param Robots_Directives $html_directives   Directives from HTML.
	 * @param Robots_Directives $header_directives Directives from headers.
	 * @return Robots_Directives
	 */
	protected function merge_directives( Robots_Directives $html_directives, Robots_Directives $header_directives ) {
		$merged_directives  = array();
		$merged_unknown     = array();
		$merged_sources     = array_values(
			array_unique(
				array_merge(
					$html_directives->get_sources(),
					$header_directives->get_sources()
				)
			)
		);
		$merged_sources_map = array();

		// Collect all scopes.
		$all_scopes = array_unique(
			array_merge(
				$html_directives->get_scopes(),
				$header_directives->get_scopes()
			)
		);

		foreach ( $all_scopes as $scope ) {
			$html_scope   = $html_directives->get_all( $scope );
			$header_scope = $header_directives->get_all( $scope );
			$merged_scope = array_merge( $html_scope, $header_scope );

			if ( ! empty( $merged_scope ) ) {
				$merged_directives[ $scope ] = $merged_scope;
			}

			// Merge sources map.
			$html_map   = $html_directives->get_sources_map();
			$header_map = $header_directives->get_sources_map();

			$scope_html_map   = isset( $html_map[ $scope ] ) ? $html_map[ $scope ] : array();
			$scope_header_map = isset( $header_map[ $scope ] ) ? $header_map[ $scope ] : array();

			$merged_sources_map[ $scope ] = array_merge( $scope_html_map, $scope_header_map );

			$html_unk   = $html_directives->get_unknown( $scope );
			$header_unk = $header_directives->get_unknown( $scope );
			$merged_unk = array_values( array_unique( array_merge( $html_unk, $header_unk ) ) );
			if ( ! empty( $merged_unk ) ) {
				$merged_unknown[ $scope ] = $merged_unk;
			}
		}

		return new Robots_Directives( $merged_directives, $merged_unknown, $merged_sources, $merged_sources_map );
	}

	/**
	 * Re-create a Robots_Decision with additional warnings attached.
	 *
	 * Since Robots_Decision is immutable, this creates a new instance with
	 * merged warnings.
	 *
	 * @param Robots_Decision $decision Original decision.
	 * @param string[]        $warnings Additional warnings to attach.
	 * @return Robots_Decision
	 */
	protected function attach_warnings( Robots_Decision $decision, array $warnings ) {
		if ( empty( $warnings ) ) {
			return $decision;
		}

		$all_warnings = array_values( array_unique( array_merge( $decision->get_warnings(), $warnings ) ) );

		// Re-build with merged warnings.
		$directives = $this->rebuild_directives_from_decision( $decision );

		if ( $decision->is_allowed() ) {
			return Robots_Decision::allow( $decision->get_reasons(), $directives, $all_warnings );
		}

		return Robots_Decision::deny( $decision->get_reasons(), $directives, $all_warnings );
	}

	/**
	 * Reconstruct a Robots_Directives instance from a Robots_Decision's stored data.
	 *
	 * @param Robots_Decision $decision Source decision.
	 * @return Robots_Directives
	 */
	protected function rebuild_directives_from_decision( Robots_Decision $decision ) {
		$scopes = array( 'general' => $decision->get_general_directives() );
		foreach ( $decision->get_bot_directives() as $scope => $directives ) {
			$scopes[ $scope ] = $directives;
		}

		// Reconstruct sources mapping for policy reasoning.
		$sources_map    = array();
		$sources        = $decision->get_sources();
		$primary_source = ! empty( $sources ) ? $sources[0] : '';

		foreach ( $scopes as $scope => $directives ) {
			$sources_map[ $scope ] = array();
			foreach ( $directives as $dir => $val ) {
				$sources_map[ $scope ][ $dir ] = $primary_source;
			}
		}

		return new Robots_Directives( $scopes, array(), $sources, $sources_map );
	}

	/**
	 * Apply the final evaluator-level decision filter.
	 *
	 * Security contract:
	 *   - Baseline denied: filter cannot promote to allowed.
	 *   - Baseline allowed: filter may further restrict (deny).
	 *   - Baseline reasons always preserved.
	 *   - Non-Robots_Decision return is silently ignored.
	 *
	 * @param Robots_Decision   $baseline Baseline decision.
	 * @param Robots_Directives $merged   Merged directives.
	 * @param string            $html     Original HTML input.
	 * @param array|string      $headers  Original headers input.
	 * @return Robots_Decision
	 */
	protected function apply_final_filter( Robots_Decision $baseline, Robots_Directives $merged, $html, $headers ) {
		if ( ! function_exists( 'apply_filters' ) ) {
			return $baseline;
		}

		/**
		 * Filter the final robots evaluation decision.
		 *
		 * May further restrict (deny) an allowed decision but cannot promote
		 * a denied decision to allowed.
		 *
		 * @param Robots_Decision   $decision  Baseline decision.
		 * @param Robots_Directives $merged    Merged directives from all sources.
		 * @param Robots_Evaluator  $evaluator Evaluator instance.
		 */
		$filtered = apply_filters( 'ai_markdown_generator_robots_decision', $baseline, $merged, $this );

		if ( ! ( $filtered instanceof Robots_Decision ) ) {
			return $baseline;
		}

		// Baseline denied: filter cannot promote to allowed.
		if ( $baseline->is_denied() ) {
			if ( $filtered->is_allowed() ) {
				return $baseline;
			}

			// Merge denial reasons.
			$merged_reasons = array_values( array_unique( array_merge( $baseline->get_reasons(), $filtered->get_reasons() ) ) );
			return Robots_Decision::deny(
				$merged_reasons,
				$this->rebuild_directives_from_decision( $baseline ),
				$baseline->get_warnings()
			);
		}

		// Baseline allowed: filter may restrict.
		return $filtered;
	}
}
