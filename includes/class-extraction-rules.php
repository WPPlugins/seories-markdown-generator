<?php
/**
 * Extraction Rules value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Extraction_Rules
 *
 * Immutable representation of content extraction rules, including an optional
 * main content selector, excluded CSS selectors, and the scope context.
 */
class Extraction_Rules {

	/**
	 * Optional main content root CSS selector.
	 *
	 * @var string|null
	 */
	protected $main_content_selector;

	/**
	 * List of CSS selectors to exclude.
	 *
	 * @var string[]
	 */
	protected $excluded_selectors;

	/**
	 * Scope of these rules ('global', 'post_type', 'archive', 'post', 'ad_hoc').
	 *
	 * @var string
	 */
	protected $scope;

	/**
	 * Constructor.
	 *
	 * @param string|null $main_content_selector Optional main content selector.
	 * @param array       $excluded_selectors    List of excluded selectors.
	 * @param string      $scope                 Rule scope name.
	 */
	public function __construct( $main_content_selector = null, array $excluded_selectors = array(), $scope = 'global' ) {
		$this->main_content_selector = ( is_string( $main_content_selector ) && '' !== trim( $main_content_selector ) ) ? trim( $main_content_selector ) : null;
		$this->excluded_selectors    = array_values( array_unique( array_filter( array_map( 'trim', $excluded_selectors ) ) ) );
		$this->scope                 = is_string( $scope ) && '' !== $scope ? $scope : 'global';
	}

	/**
	 * Get the configured main content CSS selector.
	 *
	 * @return string|null
	 */
	public function get_main_content_selector() {
		return $this->main_content_selector;
	}

	/**
	 * Check if a custom main content selector is defined.
	 *
	 * @return bool
	 */
	public function has_main_content_selector() {
		return null !== $this->main_content_selector;
	}

	/**
	 * Get list of excluded CSS selectors.
	 *
	 * @return string[]
	 */
	public function get_excluded_selectors() {
		return $this->excluded_selectors;
	}

	/**
	 * Check if any excluded selectors are defined.
	 *
	 * @return bool
	 */
	public function has_excluded_selectors() {
		return ! empty( $this->excluded_selectors );
	}

	/**
	 * Get scope identifier.
	 *
	 * @return string
	 */
	public function get_scope() {
		return $this->scope;
	}

	/**
	 * Check if rules are empty (no main selector and no excluded selectors).
	 *
	 * @return bool
	 */
	public function is_empty() {
		return ! $this->has_main_content_selector() && ! $this->has_excluded_selectors();
	}
}
