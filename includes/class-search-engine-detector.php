<?php
/**
 * Search Engine Detector service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Search_Engine_Detector
 *
 * Advisory User-Agent classifier to prevent search engine crawler index fragmentation.
 * Note: String matching on User-Agent is advisory protection, not access control / security authentication.
 */
class Search_Engine_Detector {

	/**
	 * Default list of known major search engine crawler User-Agent substrings.
	 *
	 * @var string[]
	 */
	protected $default_bots = array(
		'Googlebot',
		'Google-InspectionTool',
		'GoogleOther',
		'AdsBot-Google',
		'Bingbot',
		'BingPreview',
		'YandexBot',
		'YandexImages',
		'YandexAccessibilityBot',
	);

	/**
	 * Check if the given User-Agent belongs to a major search engine bot.
	 *
	 * @param string|null $user_agent Optional User-Agent string. If null, reads $_SERVER['HTTP_USER_AGENT'].
	 * @return bool True if recognized search engine bot, false otherwise.
	 */
	public function is_search_engine_bot( $user_agent = null ) {
		if ( null === $user_agent ) {
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		}

		$user_agent = trim( (string) $user_agent );
		if ( '' === $user_agent ) {
			return false;
		}

		$bots = $this->default_bots;

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_bots = apply_filters( 'ai_markdown_generator_search_engine_user_agents', $bots, $user_agent );
			if ( is_array( $filtered_bots ) ) {
				$bots = $filtered_bots;
			}
		}

		$ua_lower = strtolower( $user_agent );

		foreach ( $bots as $bot ) {
			if ( ! is_string( $bot ) || '' === trim( $bot ) ) {
				continue;
			}
			if ( false !== strpos( $ua_lower, strtolower( trim( $bot ) ) ) ) {
				return true;
			}
		}

		return false;
	}
}
