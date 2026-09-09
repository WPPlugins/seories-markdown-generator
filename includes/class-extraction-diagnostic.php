<?php
/**
 * Extraction Diagnostic result value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Extraction_Diagnostic
 *
 * Encapsulates execution diagnostics, matched counts, fallback states,
 * and user-friendly warnings for extraction rules.
 */
class Extraction_Diagnostic {

	/**
	 * Total number of custom selectors evaluated.
	 *
	 * @var int
	 */
	protected $applied_selectors_count;

	/**
	 * Total number of elements matched and processed/removed by custom selectors.
	 *
	 * @var int
	 */
	protected $matched_elements_count;

	/**
	 * Selectors that did not match any element in the document.
	 *
	 * @var string[]
	 */
	protected $unmatched_selectors;

	/**
	 * Whether a fail-safe baseline fallback was triggered.
	 *
	 * @var bool
	 */
	protected $fallback_used;

	/**
	 * List of user-friendly, safe diagnostic warnings.
	 *
	 * @var string[]
	 */
	protected $warnings;

	/**
	 * Root content selector effectively selected.
	 *
	 * @var string
	 */
	protected $root_selector_used;

	/**
	 * Constructor.
	 *
	 * @param int    $applied_selectors_count Total applied selectors count.
	 * @param int    $matched_elements_count  Total matched elements count.
	 * @param array  $unmatched_selectors     List of unmatched selectors.
	 * @param bool   $fallback_used           Whether fallback was used.
	 * @param array  $warnings                List of warning messages.
	 * @param string $root_selector_used      Effective root selector description.
	 */
	public function __construct(
		$applied_selectors_count = 0,
		$matched_elements_count = 0,
		array $unmatched_selectors = array(),
		$fallback_used = false,
		array $warnings = array(),
		$root_selector_used = 'auto'
	) {
		$this->applied_selectors_count = (int) $applied_selectors_count;
		$this->matched_elements_count  = (int) $matched_elements_count;
		$this->unmatched_selectors     = array_values( array_unique( $unmatched_selectors ) );
		$this->fallback_used           = (bool) $fallback_used;
		$this->warnings                = array_values( $warnings );
		$this->root_selector_used      = is_string( $root_selector_used ) ? $root_selector_used : 'auto';
	}

	/**
	 * Get total applied selectors count.
	 *
	 * @return int
	 */
	public function get_applied_selectors_count() {
		return $this->applied_selectors_count;
	}

	/**
	 * Get total matched elements count.
	 *
	 * @return int
	 */
	public function get_matched_elements_count() {
		return $this->matched_elements_count;
	}

	/**
	 * Get list of unmatched selectors.
	 *
	 * @return string[]
	 */
	public function get_unmatched_selectors() {
		return $this->unmatched_selectors;
	}

	/**
	 * Check if fail-safe baseline fallback was used.
	 *
	 * @return bool
	 */
	public function is_fallback_used() {
		return $this->fallback_used;
	}

	/**
	 * Get list of diagnostic warnings.
	 *
	 * @return string[]
	 */
	public function get_warnings() {
		return $this->warnings;
	}

	/**
	 * Check if any warnings were recorded.
	 *
	 * @return bool
	 */
	public function has_warnings() {
		return ! empty( $this->warnings );
	}

	/**
	 * Get the effective root selector used.
	 *
	 * @return string
	 */
	public function get_root_selector_used() {
		return $this->root_selector_used;
	}
}
