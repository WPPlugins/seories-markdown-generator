<?php
/**
 * Rendered Content Extractor service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Rendered_Content_Extractor
 *
 * Extracts the complete primary content area from canonical rendered HTML page output,
 * stripping site-wide header, footer, navigation, form, dialog, and script elements
 * while preserving profile/article headers and published comments.
 */
class Rendered_Content_Extractor {

	/**
	 * Default content area CSS selectors in priority order.
	 *
	 * @var array
	 */
	protected $default_selectors = array(
		'main',
		'[role="main"]',
		'article',
		'#main-content',
		'#main_content',
		'#primary',
		'#content',
		'.main-content',
		'.content-area',
		'.site-main',
		'.entry-content',
		'.post-content',
		'.page-content',
		'body',
	);

	/**
	 * Default excluded element CSS selectors to strip from the extracted root.
	 *
	 * @var array
	 */
	protected $default_excluded_selectors = array(
		'script',
		'style',
		'noscript',
		'template',
		'iframe',
		'.site-navigation',
		'#site-navigation',
		'.main-navigation',
		'.primary-navigation',
		'.header-navigation',
		'.footer-navigation',
		'.nav-menu',
		'.menu-primary-container',
		'header nav',
		'footer nav',
		'form',
		'input',
		'textarea',
		'select',
		'button',
		'.comment-respond',
		'#respond',
		'.comment-reply',
		'.comment-reply-link',
		'dialog',
		'[role="dialog"]',
		'[role="alertdialog"]',
		'.modal',
		'.popup',
		'.modal-dialog',
		'#modal',
		'#popup',
		'.overlay',
		'.popup-overlay',
		'.modal-overlay',
		'[role="toolbar"]',
		'.social-share',
		'.share-buttons',
		'.social-links-share',
		'.post-share',
		'.entry-share',
		'.share-box',
		'.sharedaddy',
		'.print-button',
		'.copy-button',
		'.admin-bar',
		'#wpadminbar',
		'.cookie-banner',
		'.cookie-notice',
		'#cookie-notice',
		'.cmplz-cookiebanner',
		'#onetrust-consent-sdk',
		'.cc-window',
		'.screen-reader-text',
		'.sr-only',
		'header.site-header',
		'header#masthead',
		'header[role="banner"]',
		'header.site-top',
		'footer.site-footer',
		'footer#colophon',
		'footer[role="contentinfo"]',
		'[hidden]',
		'[aria-hidden="true"]',
		'[inert]',
	);

	/**
	 * Selector validator instance.
	 *
	 * @var Selector_Validator
	 */
	protected $validator;

	/**
	 * Last winning candidate metadata.
	 *
	 * @var array|null
	 */
	protected $last_winning_candidate = null;

	/**
	 * Constructor.
	 *
	 * @param Selector_Validator|null $validator Selector validator instance.
	 */
	public function __construct( Selector_Validator $validator = null ) {
		$this->validator = $validator ? $validator : new Selector_Validator();
	}

	/**
	 * Get configured content area CSS selectors.
	 *
	 * Filters through 'ai_markdown_generator_content_selectors'.
	 *
	 * @return array List of CSS selectors in priority order.
	 */
	public function get_content_selectors() {
		$selectors = $this->default_selectors;

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'ai_markdown_generator_content_selectors', $selectors, $this );
			if ( is_array( $filtered ) ) {
				$selectors = $filtered;
			}
		}

		return $selectors;
	}

	/**
	 * Get configured excluded element CSS selectors.
	 *
	 * Filters through 'ai_markdown_generator_excluded_selectors'.
	 *
	 * @return array List of CSS selectors to strip.
	 */
	public function get_excluded_selectors() {
		$excluded = $this->default_excluded_selectors;

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'ai_markdown_generator_excluded_selectors', $excluded, $this );
			if ( is_array( $filtered ) ) {
				$excluded = $filtered;
			}
		}

		return $excluded;
	}

	/**
	 * Extract the main content area HTML from full rendered page HTML.
	 *
	 * @param string                $html  Full rendered page HTML string.
	 * @param Extraction_Rules|null $rules Optional extraction rules.
	 * @return string Inner HTML of extracted primary content area, or empty string if not found.
	 */
	public function extract( $html, Extraction_Rules $rules = null ) {
		$result = $this->extract_with_diagnostic( $html, $rules );
		return $result['html'];
	}

	/**
	 * Extract the main content area HTML from full rendered page HTML with diagnostics.
	 *
	 * @param string                $html  Full rendered page HTML string.
	 * @param Extraction_Rules|null $rules Optional extraction rules.
	 * @return array Array containing 'html' (string) and 'diagnostic' (Extraction_Diagnostic).
	 */
	public function extract_with_diagnostic( $html, Extraction_Rules $rules = null ) {
		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return array(
				'html'       => '',
				'diagnostic' => new Extraction_Diagnostic( 0, 0, array(), false, array(), 'none' ),
			);
		}

		// Sanitize null bytes.
		$html = str_replace( "\x00", '', $html );

		if ( ! class_exists( '\DOMDocument' ) || ! class_exists( '\DOMXPath' ) ) {
			return array(
				'html'       => '',
				'diagnostic' => new Extraction_Diagnostic( 0, 0, array(), false, array( __( 'DOMDocument or DOMXPath extension is missing.', 'seories-markdown-generator' ) ), 'none' ),
			);
		}

		$previous_libxml_state = libxml_use_internal_errors( true );

		$html = Content_Parser::clear_raw_text( $html );

		// Preprocess <main> tag for libxml HTML4 parser compatibility so child nodes are preserved.
		$html = preg_replace( '/<main(\s|>)/i', '<div data-tag="main"$1', $html );
		$html = str_ireplace( '</main>', '</div>', $html );

		$dom = new \DOMDocument();

		// Prepend HTML5 doctype if not present so DOMDocument recognizes HTML5 elements.
		if ( false === strpos( $html, '<!DOCTYPE' ) && false === strpos( $html, '<!doctype' ) ) {
			$html = '<!DOCTYPE html>' . $html;
		}

		// Convert UTF-8 characters to numeric entities cleanly across all PHP versions.
		if ( function_exists( 'mb_encode_numericentity' ) ) {
			$encoded_html = mb_encode_numericentity( $html, array( 0x80, 0x10ffff, 0, 0x1fffff ), 'UTF-8' );
		} else {
			$encoded_html = $html;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for libxml HTML5/malformed parsing.
		$loaded = @$dom->loadHTML( $encoded_html, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING );

		if ( ! $loaded ) {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous_libxml_state );
			return array(
				'html'       => '',
				'diagnostic' => new Extraction_Diagnostic( 0, 0, array(), false, array( __( 'HTML parsing failed.', 'seories-markdown-generator' ) ), 'none' ),
			);
		}

		$xpath = new \DOMXPath( $dom );

		// 1. Compute baseline extraction (automatic root selection + default exclusions).
		$baseline_node = $this->pick_best_candidate( $dom, $xpath );
		$baseline_html = $baseline_node ? $this->sanitize_and_render_node( $dom, $baseline_node, array() ) : '';

		if ( null === $rules || $rules->is_empty() ) {
			$final_html = $baseline_html;
			$diagnostic = new Extraction_Diagnostic( 0, 0, array(), false, array(), 'auto' );
		} else {
			$warnings              = array();
			$unmatched_selectors   = array();
			$applied_selectors_cnt = 0;
			$matched_elements_cnt  = 0;
			$fallback_used         = false;
			$root_selector_used    = 'auto';
			$target_node           = null;

			// 2. Resolve target root content node with custom main content selector if configured.
			if ( $rules->has_main_content_selector() ) {
				$main_selector = $rules->get_main_content_selector();
				++$applied_selectors_cnt;

				$query = $this->validator->css_selector_to_xpath( $main_selector );
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for dynamic CSS-to-XPath evaluation.
				$main_nodes = ( '' !== $query ) ? @$xpath->query( $query ) : null;

				if ( $main_nodes && $main_nodes->length > 0 ) {
					$target_node        = $main_nodes->item( 0 );
					$root_selector_used = $main_selector;
					++$matched_elements_cnt;
				} else {
					$unmatched_selectors[] = $main_selector;
					$warnings[]            = __( 'Main content selector did not match any elements; automatic selection used.', 'seories-markdown-generator' );
					$target_node           = $baseline_node;
					$root_selector_used    = 'auto (fallback)';
				}
			} else {
				$target_node        = $baseline_node;
				$root_selector_used = 'auto';
			}

			if ( ! $target_node ) {
				libxml_clear_errors();
				libxml_use_internal_errors( $previous_libxml_state );
				return array(
					'html'       => '',
					'diagnostic' => new Extraction_Diagnostic( $applied_selectors_cnt, 0, $unmatched_selectors, false, $warnings, $root_selector_used ),
				);
			}

			// 3. Apply exclusions on isolated DOM copy.
			$custom_exclusions      = $rules->get_excluded_selectors();
			$applied_selectors_cnt += count( $custom_exclusions );

			$diag_info = array(
				'matched_count' => 0,
				'unmatched'     => array(),
				'warnings'      => array(),
			);

			$custom_html = $this->sanitize_and_render_node( $dom, $target_node, $custom_exclusions, $diag_info );

			$matched_elements_cnt += $diag_info['matched_count'];
			$unmatched_selectors   = array_merge( $unmatched_selectors, $diag_info['unmatched'] );
			$warnings              = array_merge( $warnings, $diag_info['warnings'] );

			// 4. Content Loss Protection: If custom output is completely emptied while baseline produced content, fail-safe to baseline.
			$clean_custom_text   = trim( wp_strip_all_tags( $custom_html ) );
			$clean_baseline_text = trim( wp_strip_all_tags( $baseline_html ) );

			if ( '' === $clean_custom_text && '' !== $clean_baseline_text ) {
				$warnings[]    = __( 'Safe default extraction used because exclusion rules would remove all content.', 'seories-markdown-generator' );
				$final_html    = $baseline_html;
				$fallback_used = true;
			} else {
				$final_html = $custom_html;
			}

			$diagnostic = new Extraction_Diagnostic(
				$applied_selectors_cnt,
				$matched_elements_cnt,
				$unmatched_selectors,
				$fallback_used,
				$warnings,
				$root_selector_used
			);
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$winning_selector = isset( $this->last_winning_candidate['selector'] ) ? $this->last_winning_candidate['selector'] : 'main';
			$score_details    = array(
				'selector'   => $winning_selector,
				'score'      => isset( $this->last_winning_candidate['score'] ) ? $this->last_winning_candidate['score'] : 0,
				'text_len'   => isset( $this->last_winning_candidate['text_len'] ) ? $this->last_winning_candidate['text_len'] : 0,
				'headings'   => isset( $this->last_winning_candidate['headings_count'] ) ? $this->last_winning_candidate['headings_count'] : 0,
				'paragraphs' => isset( $this->last_winning_candidate['paragraphs_count'] ) ? $this->last_winning_candidate['paragraphs_count'] : 0,
			);

			if ( function_exists( 'do_action' ) ) {
				do_action( 'ai_markdown_generator_content_extracted', $winning_selector, $final_html, $score_details, $html );
			}
			if ( function_exists( 'apply_filters' ) ) {
				$filtered_debug = apply_filters( 'ai_markdown_generator_content_extracted', $final_html, $winning_selector, $score_details, $html );
				if ( is_string( $filtered_debug ) ) {
					$final_html = $filtered_debug;
				}
			}
		}

		libxml_clear_errors();
		libxml_use_internal_errors( $previous_libxml_state );

		return array(
			'html'       => $final_html,
			'diagnostic' => $diagnostic,
		);
	}

	/**
	 * Pick the best candidate DOMNode for baseline automatic extraction.
	 *
	 * @param \DOMDocument $dom   DOMDocument instance.
	 * @param \DOMXPath    $xpath DOMXPath instance.
	 * @return \DOMNode|null Winning candidate node.
	 */
	public function pick_best_candidate( \DOMDocument $dom, \DOMXPath $xpath ) {
		$content_selectors = $this->get_content_selectors();
		$candidates        = array();
		$seen_nodes        = array();
		$num_selectors     = count( $content_selectors );

		foreach ( $content_selectors as $selector_index => $selector ) {
			$query = $this->css_selector_to_xpath( $selector );
			if ( empty( $query ) ) {
				continue;
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for dynamic XPath evaluation.
			$nodes = @$xpath->query( $query );
			if ( ! $nodes ) {
				continue;
			}

			foreach ( $nodes as $node ) {
				if ( ! ( $node instanceof \DOMElement ) ) {
					continue;
				}

				// Deduplicate nodes.
				$node_id = spl_object_hash( $node );
				if ( isset( $seen_nodes[ $node_id ] ) ) {
					continue;
				}
				$seen_nodes[ $node_id ] = true;

				$tag_name     = strtolower( $node->tagName );
				$is_main_tag  = ( 'main' === $tag_name || 'main' === $node->getAttribute( 'data-tag' ) );
				$is_role_main = ( 'main' === strtolower( $node->getAttribute( 'role' ) ) );
				$is_article   = ( 'article' === $tag_name );
				$is_body      = ( 'body' === $tag_name );

				// Check if this is a comment / review / widget / sidebar leaf element.
				$class_attr       = ' ' . strtolower( (string) $node->getAttribute( 'class' ) ) . ' ';
				$id_attr          = ' ' . strtolower( (string) $node->getAttribute( 'id' ) ) . ' ';
				$is_sub_leaf_card = (
					false !== strpos( $class_attr, ' review' ) ||
					false !== strpos( $class_attr, ' comment' ) ||
					false !== strpos( $class_attr, ' testimonial' ) ||
					false !== strpos( $class_attr, ' author-bio' ) ||
					false !== strpos( $class_attr, ' widget' ) ||
					false !== strpos( $class_attr, ' sidebar' ) ||
					false !== strpos( $id_attr, ' comment' ) ||
					false !== strpos( $id_attr, ' review' )
				);

				if ( $is_sub_leaf_card && ! $is_main_tag && ! $is_role_main && ! $is_body ) {
					continue;
				}

				// Metrics calculation.
				$clean_text = trim( preg_replace( '/\s+/', ' ', $node->textContent ) );
				$text_len   = function_exists( 'mb_strlen' ) ? mb_strlen( $clean_text, 'UTF-8' ) : strlen( $clean_text );

				$h1_count          = $this->count_xpath_nodes( $xpath, './/h1', $node );
				$other_h_count     = $this->count_xpath_nodes( $xpath, './/h2 | .//h3 | .//h4 | .//h5 | .//h6', $node );
				$headings_count    = $h1_count + $other_h_count;
				$paragraphs_count  = $this->count_xpath_nodes( $xpath, './/p', $node );
				$list_items_count  = $this->count_xpath_nodes( $xpath, './/li', $node );
				$tables_count      = $this->count_xpath_nodes( $xpath, './/table', $node );
				$table_cells_count = $this->count_xpath_nodes( $xpath, './/td | .//th', $node );
				$sections_count    = $this->count_xpath_nodes( $xpath, './/section | .//article | .//fieldset | .//div', $node );

				// Assign tier priority.
				if ( $is_main_tag || $is_role_main ) {
					$tier = 1;
				} elseif ( $is_article ) {
					$tier = 2;
				} elseif ( $is_body ) {
					$tier = 4;
				} else {
					$tier = 3;
				}

				// Determine whether candidate is meaningful.
				$is_meaningful = false;
				if ( $is_body ) {
					if ( $headings_count > 0 || $tables_count > 0 || ( $paragraphs_count >= 2 && $text_len >= 80 ) || $text_len >= 120 ) {
						$is_meaningful = true;
					}
				} else {
					if ( $text_len > 0 ) {
						$is_meaningful = true;
					}
				}

				if ( ! $is_meaningful ) {
					continue;
				}

				// Link density calculation.
				$links_text_len = 0;
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for relative link querying.
				$link_nodes = @$xpath->query( './/a', $node );
				if ( $link_nodes ) {
					foreach ( $link_nodes as $link_node ) {
						$l_text          = trim( $link_node->textContent );
						$links_text_len += function_exists( 'mb_strlen' ) ? mb_strlen( $l_text, 'UTF-8' ) : strlen( $l_text );
					}
				}

				$link_density = ( $text_len > 0 ) ? ( $links_text_len / $text_len ) : 0;

				// Navigation and form density.
				$nav_count           = $this->count_xpath_nodes( $xpath, './/nav | .//*[@role="navigation"] | .//ul[contains(@class,"menu")] | .//ul[contains(@class,"nav")]', $node );
				$form_controls_count = $this->count_xpath_nodes( $xpath, './/form | .//input | .//textarea | .//select | .//button', $node );

				// Score computation.
				$score = ( $text_len * 1.0 )
					+ ( $h1_count * 100 )
					+ ( $other_h_count * 40 )
					+ ( $paragraphs_count * 25 )
					+ ( $list_items_count * 15 )
					+ ( $tables_count * 40 )
					+ ( $table_cells_count * 10 )
					+ ( $sections_count * 20 );

				if ( $link_density > 0.5 ) {
					$score *= max( 0.1, ( 1.0 - ( ( $link_density - 0.5 ) * 1.5 ) ) );
				}

				$score -= ( ( $nav_count * 40 ) + ( $form_controls_count * 20 ) );

				if ( $is_main_tag || $is_role_main ) {
					$score += 500;
				} elseif ( $is_article ) {
					$score += 250;
				}

				$priority_bonus = ( $num_selectors - $selector_index ) * 10;
				$score         += $priority_bonus;

				$score = max( 0, $score );

				$candidates[] = array(
					'node'                => $node,
					'selector'            => $selector,
					'tier'                => $tier,
					'score'               => $score,
					'text_len'            => $text_len,
					'headings_count'      => $h1_count + $other_h_count,
					'paragraphs_count'    => $paragraphs_count,
					'list_items_count'    => $list_items_count,
					'tables_count'        => $tables_count,
					'table_cells_count'   => $table_cells_count,
					'sections_count'      => $sections_count,
					'link_density'        => $link_density,
					'nav_count'           => $nav_count,
					'form_controls_count' => $form_controls_count,
				);
			}
		}

		if ( empty( $candidates ) ) {
			return null;
		}

		$winner                       = $this->select_winning_candidate( $candidates );
		$this->last_winning_candidate = $winner;
		return isset( $winner['node'] ) ? $winner['node'] : null;
	}

	/**
	 * Select the best root candidate node from collected candidates.
	 *
	 * Uses prioritized semantic selection:
	 * 1. Meaningful <main> or [role="main"]
	 * 2. Meaningful primary <article>
	 * 3. Common content containers (preferring ancestor over sub-cards)
	 * 4. Cleaned <body> fallback
	 *
	 * @param array $candidates List of candidate arrays.
	 * @return array Winning candidate item.
	 */
	protected function select_winning_candidate( array $candidates ) {
		// Group by priority tier.
		$tier_1 = array(); // main / [role="main"].
		$tier_2 = array(); // primary article.
		$tier_3 = array(); // content containers.
		$tier_4 = array(); // body fallback.

		foreach ( $candidates as $candidate ) {
			if ( 1 === $candidate['tier'] ) {
				$tier_1[] = $candidate;
			} elseif ( 2 === $candidate['tier'] ) {
				$tier_2[] = $candidate;
			} elseif ( 3 === $candidate['tier'] ) {
				$tier_3[] = $candidate;
			} elseif ( 4 === $candidate['tier'] ) {
				$tier_4[] = $candidate;
			}
		}

		// Tier 1: Meaningful <main>.
		if ( ! empty( $tier_1 ) ) {
			return $this->pick_best_in_tier( $tier_1 );
		}

		// Tier 2: Meaningful primary <article>.
		if ( ! empty( $tier_2 ) ) {
			return $this->pick_best_in_tier( $tier_2 );
		}

		// Tier 3: Common content containers.
		if ( ! empty( $tier_3 ) ) {
			return $this->pick_best_in_tier( $tier_3 );
		}

		// Tier 4: Body fallback.
		if ( ! empty( $tier_4 ) ) {
			return $tier_4[0];
		}

		return $candidates[0];
	}

	/**
	 * Pick the best candidate in a tier, preferring outer/ancestor containers and highest score.
	 *
	 * @param array $candidates Candidates in the same tier.
	 * @return array Best candidate.
	 */
	protected function pick_best_in_tier( array $candidates ) {
		$best = $candidates[0];

		for ( $i = 1, $len = count( $candidates ); $i < $len; $i++ ) {
			$candidate = $candidates[ $i ];

			// If candidate is ancestor of current best, prefer ancestor container.
			if ( $this->is_ancestor_of( $candidate['node'], $best['node'] ) ) {
				$best = $candidate;
				continue;
			}

			// If current best is ancestor of candidate, keep current best (ancestor).
			if ( $this->is_ancestor_of( $best['node'], $candidate['node'] ) ) {
				continue;
			}

			// Otherwise compare scores.
			if ( $candidate['score'] > $best['score'] ) {
				$best = $candidate;
			}
		}

		return $best;
	}

	/**
	 * Check if node A is an ancestor of node B.
	 *
	 * @param \DOMNode $ancestor Potential ancestor node.
	 * @param \DOMNode $node     Child/descendant node.
	 * @return bool True if ancestor is a parent/ancestor of node.
	 */
	protected function is_ancestor_of( \DOMNode $ancestor, \DOMNode $node ) {
		$parent = $node->parentNode;
		while ( null !== $parent ) {
			if ( $parent->isSameNode( $ancestor ) ) {
				return true;
			}
			$parent = $parent->parentNode;
		}
		return false;
	}

	/**
	 * Count matching child nodes relative to a context node.
	 *
	 * @param \DOMXPath $xpath   DOMXPath instance.
	 * @param string    $query   Relative XPath query.
	 * @param \DOMNode  $context Context node.
	 * @return int Node count.
	 */
	protected function count_xpath_nodes( \DOMXPath $xpath, $query, \DOMNode $context ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for relative XPath node count.
		$nodes = @$xpath->query( $query, $context );
		return $nodes ? $nodes->length : 0;
	}

	/**
	 * Sanitize an extracted DOM node copy and return its clean inner HTML string.
	 *
	 * Strips excluded selectors, hidden elements, dialogs, modals, and forms while
	 * preserving inner content/profile headers and published comments.
	 *
	 * @param \DOMDocument $dom               DOMDocument instance.
	 * @param \DOMNode     $node              Target DOMNode.
	 * @param array        $custom_exclusions Custom excluded CSS selectors.
	 * @param array|null   $diagnostic_info   Optional reference to collect diagnostic info.
	 * @return string Cleaned inner HTML string.
	 */
	protected function sanitize_and_render_node( \DOMDocument $dom, \DOMNode $node, array $custom_exclusions = array(), &$diagnostic_info = null ) {
		// Create a separate working DOM document with a deep clone of the node.
		$work_dom = new \DOMDocument( '1.0', 'UTF-8' );
		$imported = $work_dom->importNode( $node, true );
		$work_dom->appendChild( $imported );

		$xpath = new \DOMXPath( $work_dom );

		// 1. Remove system default excluded elements by selector.
		$default_exclusions = $this->get_excluded_selectors();
		foreach ( $default_exclusions as $selector ) {
			$query = $this->css_selector_to_xpath( $selector, true );
			if ( empty( $query ) ) {
				continue;
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for default exclusion XPath queries.
			$nodes = @$xpath->query( $query, $imported );
			if ( ! $nodes ) {
				continue;
			}

			$to_remove = array();
			foreach ( $nodes as $match ) {
				if ( ! $match->isSameNode( $imported ) ) {
					$to_remove[] = $match;
				}
			}

			foreach ( $to_remove as $rem_node ) {
				if ( $rem_node->parentNode ) {
					$rem_node->parentNode->removeChild( $rem_node );
				}
			}
		}

		// 2. Remove user-defined custom excluded elements with diagnostic tracking and root node protection.
		if ( ! empty( $custom_exclusions ) ) {
			foreach ( $custom_exclusions as $custom_sel ) {
				$query = $this->validator->css_selector_to_xpath( $custom_sel, true );
				if ( empty( $query ) ) {
					if ( is_array( $diagnostic_info ) ) {
						/* translators: %s: selector string */
						$diagnostic_info['warnings'][] = sprintf( __( 'Selector "%s" is invalid and could not be applied.', 'seories-markdown-generator' ), $custom_sel );
					}
					continue;
				}

				// Check if selector directly targets the root node itself.
				$root_check_query = $this->validator->css_selector_to_xpath( $custom_sel, false );
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for root node check XPath queries.
				$all_matches  = ( '' !== $root_check_query ) ? @$xpath->query( $root_check_query ) : null;
				$targets_root = false;

				if ( $all_matches ) {
					foreach ( $all_matches as $doc_match ) {
						if ( $doc_match->isSameNode( $imported ) ) {
							$targets_root = true;
							break;
						}
					}
				}

				if ( $targets_root && is_array( $diagnostic_info ) ) {
					/* translators: %s: selector string */
					$diagnostic_info['warnings'][] = sprintf( __( 'Selector "%s" was prevented from removal because it targets the main content root container.', 'seories-markdown-generator' ), $custom_sel );
				}

				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for custom exclusion XPath queries.
				$nodes = @$xpath->query( $query, $imported );
				if ( ! $nodes || 0 === $nodes->length ) {
					if ( is_array( $diagnostic_info ) && ! $targets_root ) {
						$diagnostic_info['unmatched'][] = $custom_sel;
					}
					continue;
				}

				$to_remove = array();
				foreach ( $nodes as $match ) {
					if ( $match->isSameNode( $imported ) ) {
						// Root content node protection!
						if ( is_array( $diagnostic_info ) && ! $targets_root ) {
							/* translators: %s: selector string */
							$diagnostic_info['warnings'][] = sprintf( __( 'Selector "%s" was prevented from removal because it targets the main content root container.', 'seories-markdown-generator' ), $custom_sel );
						}
						continue;
					}
					$to_remove[] = $match;
				}

				if ( is_array( $diagnostic_info ) ) {
					$diagnostic_info['matched_count'] += count( $to_remove );
				}

				foreach ( $to_remove as $rem_node ) {
					if ( $rem_node->parentNode ) {
						$rem_node->parentNode->removeChild( $rem_node );
					}
				}
			}
		}

		// 3. Remove inline style-hidden elements (display:none, visibility:hidden).
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for inline style querying.
		$hidden_styled = @$xpath->query( './/*[@style]', $imported );
		if ( $hidden_styled ) {
			$to_remove_hidden = array();
			foreach ( $hidden_styled as $elem ) {
				$style = strtolower( (string) $elem->getAttribute( 'style' ) );
				if ( preg_match( '/display\s*:\s*none/i', $style ) || preg_match( '/visibility\s*:\s*hidden/i', $style ) ) {
					$to_remove_hidden[] = $elem;
				}
			}
			foreach ( $to_remove_hidden as $rem_node ) {
				if ( $rem_node->parentNode && ! $rem_node->isSameNode( $imported ) ) {
					$rem_node->parentNode->removeChild( $rem_node );
				}
			}
		}

		// 4. Remove slider/carousel clone elements (swiper-slide-duplicate, slick-cloned, owl-item cloned).
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for slider clone querying.
		$clone_nodes = @$xpath->query(
			'.//*[contains(concat(" ", normalize-space(@class), " "), " swiper-slide-duplicate ") or contains(concat(" ", normalize-space(@class), " "), " slick-cloned ") or (contains(concat(" ", normalize-space(@class), " "), " owl-item ") and contains(concat(" ", normalize-space(@class), " "), " cloned ")) or contains(concat(" ", normalize-space(@class), " "), " is-cloned ")]',
			$imported
		);
		if ( $clone_nodes ) {
			$to_rem_clones = array();
			foreach ( $clone_nodes as $cn ) {
				if ( ! $cn->isSameNode( $imported ) ) {
					$to_rem_clones[] = $cn;
				}
			}
			foreach ( $to_rem_clones as $cn ) {
				if ( $cn->parentNode ) {
					$cn->parentNode->removeChild( $cn );
				}
			}
		}

		// 5. Remove elements with hidden, aria-hidden="true", or inert attributes.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for hidden attribute querying.
		$attr_hidden = @$xpath->query( './/*[@hidden or @aria-hidden="true" or @inert]', $imported );
		if ( $attr_hidden ) {
			$to_rem_attr = array();
			foreach ( $attr_hidden as $ah ) {
				if ( ! $ah->isSameNode( $imported ) ) {
					$to_rem_attr[] = $ah;
				}
			}
			foreach ( $to_rem_attr as $ah ) {
				if ( $ah->parentNode ) {
					$ah->parentNode->removeChild( $ah );
				}
			}
		}

		// 6. Remove site navigation / non-pagination nav elements while preserving content pagination.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for navigation element querying.
		$nav_elements = @$xpath->query( './/nav | .//*[@role="navigation"]', $imported );
		if ( $nav_elements ) {
			$to_rem_nav = array();
			foreach ( $nav_elements as $ne ) {
				if ( ! $this->is_pagination_navigation( $ne, $xpath ) && ! $ne->isSameNode( $imported ) ) {
					$to_rem_nav[] = $ne;
				}
			}
			foreach ( $to_rem_nav as $rn ) {
				if ( $rn->parentNode ) {
					$rn->parentNode->removeChild( $rn );
				}
			}
		}

		// 7. If the extracted root itself is body, remove any site-wide header or footer tags.
		if ( 'body' === strtolower( $node->tagName ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for site header querying.
			$site_headers = @$xpath->query( './/header[contains(concat(" ", normalize-space(@class), " "), " site-header ") or contains(concat(" ", normalize-space(@class), " "), " site-top ") or @id="masthead" or @role="banner" or .//nav]', $imported );
			if ( $site_headers ) {
				$to_rem = array();
				foreach ( $site_headers as $sh ) {
					if ( ! $sh->isSameNode( $imported ) ) {
						$to_rem[] = $sh;
					}
				}
				foreach ( $to_rem as $sh ) {
					if ( $sh->parentNode ) {
						$sh->parentNode->removeChild( $sh );
					}
				}
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for site footer querying.
			$site_footers = @$xpath->query( './/footer', $imported );
			if ( $site_footers ) {
				$to_rem = array();
				foreach ( $site_footers as $sf ) {
					if ( ! $sf->isSameNode( $imported ) ) {
						$to_rem[] = $sf;
					}
				}
				foreach ( $to_rem as $sf ) {
					if ( $sf->parentNode ) {
						$sf->parentNode->removeChild( $sf );
					}
				}
			}
		}

		// 8. Return inner HTML of the cleaned imported node.
		return $this->get_node_inner_html( $work_dom, $imported );
	}

	/**
	 * Get inner HTML string of a DOMNode.
	 *
	 * @param \DOMDocument $dom  DOMDocument instance.
	 * @param \DOMNode     $node Target DOMNode.
	 * @return string Inner HTML string.
	 */
	protected function get_node_inner_html( \DOMDocument $dom, \DOMNode $node ) {
		$inner_html = '';
		if ( $node->childNodes ) {
			foreach ( $node->childNodes as $child ) {
				$inner_html .= $dom->saveHTML( $child );
			}
		}
		return $inner_html;
	}

	/**
	 * Convert a CSS selector to an XPath expression.
	 *
	 * @param string $selector CSS selector.
	 * @param bool   $relative Whether to produce a relative XPath expression (.// instead of //).
	 * @return string XPath expression string.
	 */
	public function css_selector_to_xpath( $selector, $relative = false ) {
		return $this->validator->css_selector_to_xpath( $selector, $relative );
	}

	/**
	 * Determine if a given navigation node represents content pagination rather than site-wide menus.
	 *
	 * Preserves pagination elements such as .pagination, .nav-links, elements with rel="next"/rel="prev",
	 * and navs with pagination-related aria-labels.
	 *
	 * @param \DOMNode  $node  Navigation DOMNode.
	 * @param \DOMXPath $xpath DOMXPath instance.
	 * @return bool True if node is pagination.
	 */
	public function is_pagination_navigation( \DOMNode $node, \DOMXPath $xpath ) {
		if ( ! $node instanceof \DOMElement ) {
			return false;
		}

		$class_attr = strtolower( (string) $node->getAttribute( 'class' ) );
		$label_attr = strtolower( (string) $node->getAttribute( 'aria-label' ) );

		// 1. Direct class check on the navigation container
		$pagination_class_patterns = array(
			'pagination',
			'nav-links',
			'page-numbers',
			'paging',
			'paginate',
			'posts-navigation',
			'post-navigation',
		);
		foreach ( $pagination_class_patterns as $pattern ) {
			if ( false !== strpos( $class_attr, $pattern ) ) {
				return true;
			}
		}

		// 2. Aria-label semantic check (multi-language: pagination, sayfalama, sayfalandırma, pages, etc.)
		$pagination_label_patterns = array(
			'pagination',
			'sayfalama',
			'sayfalandırma',
			'pages',
			'posts navigation',
			'post navigation',
			'page navigation',
			'numbered pagination',
		);
		foreach ( $pagination_label_patterns as $pattern ) {
			if ( false !== strpos( $label_attr, $pattern ) ) {
				return true;
			}
		}

		// 3. Inspect child elements for pagination markers (rel="next", rel="prev", class="page-numbers", aria-current="page")
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for pagination child querying.
		$pag_children = @$xpath->query(
			'.//*[contains(concat(" ", normalize-space(@class), " "), " page-numbers ") or @rel="next" or @rel="prev" or @aria-current="page" or contains(concat(" ", normalize-space(@class), " "), " prev ") or contains(concat(" ", normalize-space(@class), " "), " next ") or contains(concat(" ", normalize-space(@class), " "), " current ")]',
			$node
		);
		if ( $pag_children && $pag_children->length > 0 ) {
			return true;
		}

		return false;
	}
}
