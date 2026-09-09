<?php
/**
 * Representation Negotiator service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Representation_Negotiator
 *
 * Evaluates HTTP Accept headers and User-Agent classifier to decide
 * whether to serve Markdown or HTML on canonical URLs.
 */
class Representation_Negotiator {

	/**
	 * Search engine detector service.
	 *
	 * @var Search_Engine_Detector
	 */
	protected $search_engine_detector;

	/**
	 * Settings service.
	 *
	 * @var Settings|null
	 */
	protected $settings;

	/**
	 * AI bot registry service.
	 *
	 * @var AI_Bot_Registry|null
	 */
	protected $ai_bot_registry;

	/**
	 * Constructor.
	 *
	 * @param Search_Engine_Detector|null $detector Optional search engine detector instance.
	 * @param Settings|null               $settings Optional settings service instance.
	 * @param AI_Bot_Registry|null        $bot_reg  Optional AI bot registry instance.
	 */
	public function __construct(
		Search_Engine_Detector $detector = null,
		Settings $settings = null,
		AI_Bot_Registry $bot_reg = null
	) {
		$this->search_engine_detector = $detector ? $detector : new Search_Engine_Detector();
		$this->settings               = $settings ? $settings : new Settings();
		$this->ai_bot_registry        = $bot_reg ? $bot_reg : new AI_Bot_Registry();
	}

	/**
	 * Negotiate the representation for an incoming request.
	 *
	 * Precedence:
	 * 1. Global filter toggle
	 * 2. Search engine bot protection (Always HTML)
	 * 3. Accept: text/markdown negotiation (if enabled in settings)
	 * 4. Automatic AI bot delivery (if enabled in settings and bot matches)
	 * 5. Default HTML
	 *
	 * @param string|null $accept_header Optional Accept header string.
	 * @param string|null $user_agent    Optional User-Agent string.
	 * @return Representation_Decision
	 */
	public function negotiate( $accept_header = null, $user_agent = null ) {
		if ( null === $accept_header ) {
			$accept_header = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
		}

		if ( null === $user_agent ) {
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		}

		// 1. Global developer toggle filter.
		$enabled = true;
		if ( function_exists( 'apply_filters' ) ) {
			$enabled = (bool) apply_filters( 'ai_markdown_generator_enable_content_negotiation', true );
		}

		if ( ! $enabled ) {
			return $this->apply_decision_filter( Representation_Decision::html( 'negotiation_disabled' ), $accept_header, $user_agent );
		}

		// 2. Search Engine Bot Protection: Always return HTML to known search engine crawlers.
		if ( $this->search_engine_detector->is_search_engine_bot( $user_agent ) ) {
			return $this->apply_decision_filter( Representation_Decision::html( 'search_engine_bot_html_protection' ), $accept_header, $user_agent );
		}

		// 3. Accept Header negotiation (if enabled in plugin settings).
		if ( $this->settings->is_accept_negotiation_enabled() ) {
			$clean_accept = trim( (string) $accept_header );
			if ( '' !== $clean_accept ) {
				$parsed_ranges = $this->parse_accept_header( $clean_accept );
				if ( ! empty( $parsed_ranges ) ) {
					$decision = $this->evaluate_ranges( $parsed_ranges );
					if ( $decision->is_markdown() ) {
						return $this->apply_decision_filter( $decision, $accept_header, $user_agent );
					}
				}
			}
		}

		// 4. Automatic AI Bot Delivery (if enabled in plugin settings).
		if ( $this->settings->is_ai_bot_delivery_enabled() ) {
			$allowed_bot_ids = $this->settings->get_allowed_ai_bots();
			if ( ! empty( $allowed_bot_ids ) ) {
				$matched_bot = $this->ai_bot_registry->match_user_agent( $user_agent, $allowed_bot_ids );
				if ( null !== $matched_bot ) {
					return $this->apply_decision_filter( Representation_Decision::markdown( 'ai_bot_automatic_delivery' ), $accept_header, $user_agent );
				}
			}
		}

		// 5. Fail-safe default: return HTML.
		return $this->apply_decision_filter( Representation_Decision::html( 'default_html' ), $accept_header, $user_agent );
	}

	/**
	 * Parse Accept header into structured ranges with normalized q values.
	 *
	 * @param string $header Raw Accept header string.
	 * @return array Array of items with 'type', 'subtype', 'q', 'is_explicit_markdown', 'is_explicit_html'.
	 */
	protected function parse_accept_header( $header ) {
		$ranges = array();
		$parts  = explode( ',', $header );

		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}

			$params     = explode( ';', $part );
			$media_type = strtolower( trim( array_shift( $params ) ) );

			$q = 1.0;
			foreach ( $params as $param ) {
				$param = trim( $param );
				if ( 0 === strpos( strtolower( $param ), 'q=' ) ) {
					$val = trim( substr( $param, 2 ) );
					if ( is_numeric( $val ) ) {
						$float_val = (float) $val;
						if ( $float_val >= 0.0 && $float_val <= 1.0 ) {
							$q = $float_val;
						} else {
							// Invalid q value (< 0 or > 1) -> set q to 0 (invalid).
							$q = 0.0;
						}
					} else {
						// Non-numeric q -> invalid.
						$q = 0.0;
					}
				}
			}

			$type_parts = explode( '/', $media_type, 2 );
			$type       = isset( $type_parts[0] ) ? trim( $type_parts[0] ) : '';
			$subtype    = isset( $type_parts[1] ) ? trim( $type_parts[1] ) : '';

			$ranges[] = array(
				'media_type'           => $media_type,
				'type'                 => $type,
				'subtype'              => $subtype,
				'q'                    => $q,
				'is_explicit_markdown' => ( 'text/markdown' === $media_type ),
				'is_explicit_html'     => ( 'text/html' === $media_type || 'application/xhtml+xml' === $media_type ),
			);
		}

		return $ranges;
	}

	/**
	 * Evaluate parsed Accept ranges and make Markdown vs HTML decision.
	 *
	 * @param array $ranges Parsed ranges.
	 * @return Representation_Decision
	 */
	protected function evaluate_ranges( array $ranges ) {
		$q_markdown          = -1.0;
		$q_html              = -1.0;
		$has_explicit_md     = false;
		$has_text_wildcard   = false;
		$has_global_wildcard = false;

		foreach ( $ranges as $range ) {
			$q = $range['q'];

			if ( $range['is_explicit_markdown'] ) {
				$has_explicit_md = true;
				if ( $q > $q_markdown ) {
					$q_markdown = $q;
				}
			} elseif ( $range['is_explicit_html'] ) {
				if ( $q > $q_html ) {
					$q_html = $q;
				}
			} elseif ( 'text/*' === $range['media_type'] ) {
				$has_text_wildcard = true;
				if ( -1.0 === $q_markdown ) {
					$q_markdown = $q;
				}
				if ( -1.0 === $q_html ) {
					$q_html = $q;
				}
			} elseif ( '*/*' === $range['media_type'] ) {
				$has_global_wildcard = true;
				if ( -1.0 === $q_markdown ) {
					$q_markdown = $q;
				}
				if ( -1.0 === $q_html ) {
					$q_html = $q;
				}
			}
		}

		// Fail-safe default: If no explicit Markdown or text/* wildcard requested, return HTML.
		if ( ! $has_explicit_md && ! $has_text_wildcard ) {
			return Representation_Decision::html( 'no_explicit_markdown_requested' );
		}

		// Explicit markdown requested with q = 0.0 -> explicit reject.
		if ( $has_explicit_md && 0.0 === $q_markdown ) {
			return Representation_Decision::html( 'markdown_explicitly_rejected' );
		}

		// If HTML was explicitly given q=1.0 and Markdown has lower q -> return HTML.
		if ( $q_markdown <= 0.0 ) {
			return Representation_Decision::html( 'markdown_q_zero' );
		}

		if ( $q_html > $q_markdown ) {
			return Representation_Decision::html( 'html_q_higher' );
		}

		// Markdown quality is > 0 and >= HTML quality.
		return Representation_Decision::markdown( 'negotiated_markdown' );
	}

	/**
	 * Apply developer decision filter safely.
	 *
	 * @param Representation_Decision $decision      Initial decision.
	 * @param string                  $accept_header Raw accept header.
	 * @param string                  $user_agent    Raw user agent.
	 * @return Representation_Decision
	 */
	protected function apply_decision_filter( Representation_Decision $decision, $accept_header, $user_agent ) {
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'ai_markdown_generator_negotiation_decision', $decision, $accept_header, $user_agent );
			if ( $filtered instanceof Representation_Decision ) {
				return $filtered;
			}
		}
		return $decision;
	}
}
