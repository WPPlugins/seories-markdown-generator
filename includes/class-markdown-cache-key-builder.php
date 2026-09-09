<?php
/**
 * Markdown Cache Key Builder class.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Cache_Key_Builder
 *
 * Creates deterministic, normalized cache keys.
 */
class Markdown_Cache_Key_Builder {

	/**
	 * Build normalized cache key context.
	 *
	 * @param string $context_type Context type ('singular', 'home', 'post_type_archive', 'taxonomy').
	 * @param mixed  $subject      Post object, Archive context object, or null.
	 * @param string $url          Canonical URL.
	 * @param int    $page         Pagination page number.
	 * @param string $locale       Locale code.
	 * @param int    $generation   Cache generation number.
	 * @param array  $settings     Plugin settings array.
	 * @param mixed  $rules        Extraction rules (value object).
	 * @return string Deterministic cache key hash.
	 */
	public function build_key( $context_type, $subject, $url, $page, $locale, $generation, array $settings, $rules ) {
		$site_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;

		// 1. Normalize Canonical URL
		$normalized_url = $this->normalize_url( $url );

		// 2. Identify Subject ID and Modification Time
		$subject_id    = 0;
		$modified_time = '';

		if ( 'singular' === $context_type && $subject instanceof \WP_Post ) {
			$subject_id    = (int) $subject->ID;
			$modified_time = isset( $subject->post_modified_gmt ) ? (string) $subject->post_modified_gmt : '';
			if ( '0000-00-00 00:00:00' === $modified_time || '' === $modified_time ) {
				$modified_time = isset( $subject->post_modified ) ? (string) $subject->post_modified : '';
			}
		} elseif ( $subject instanceof Archive_Context ) {
			$subject_id    = (int) $subject->get_term_id();
			$modified_time = 'archive';
		}

		// 3. Settings Fingerprint (exclude caching settings to avoid fragmentation)
		$relevant_settings = $settings;
		unset( $relevant_settings['enable_cache'] );
		unset( $relevant_settings['cache_ttl'] );
		$settings_hash = md5( serialize( $relevant_settings ) );

		// 4. Extraction Rules Fingerprint
		$rules_hash = '';
		if ( $rules instanceof Extraction_Rules ) {
			$rules_hash = md5(
				(string) $rules->get_main_content_selector() . '|' .
				implode( ',', $rules->get_excluded_selectors() )
			);
		}

		// 5. Combine Context into Components Array
		$components = array(
			'site_id'       => $site_id,
			'context_type'  => $context_type,
			'subject_id'    => $subject_id,
			'modified_time' => $modified_time,
			'url'           => $normalized_url,
			'page'          => (int) $page,
			'locale'        => (string) $locale,
			'generation'    => (int) $generation,
			'settings_hash' => $settings_hash,
			'rules_hash'    => $rules_hash,
			'schema'        => 1,
		);

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter cache key components before hashing.
			 *
			 * @param array<string, mixed> $components Key components array.
			 * @param string               $context_type Context type.
			 * @param mixed                $subject Subject instance or null.
			 * @param string               $url Canonical URL.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_cache_key_components', $components, $context_type, $subject, $url );
			if ( is_array( $filtered ) ) {
				$components = $filtered;
			}
		}

		$raw_key = sprintf(
			'site:%d|type:%s|id:%d|mod:%s|url:%s|page:%d|lang:%s|gen:%d|set:%s|rules:%s|schema:%s',
			isset( $components['site_id'] ) ? (int) $components['site_id'] : $site_id,
			isset( $components['context_type'] ) ? (string) $components['context_type'] : $context_type,
			isset( $components['subject_id'] ) ? (int) $components['subject_id'] : $subject_id,
			isset( $components['modified_time'] ) ? (string) $components['modified_time'] : $modified_time,
			isset( $components['url'] ) ? (string) $components['url'] : $normalized_url,
			isset( $components['page'] ) ? (int) $components['page'] : (int) $page,
			isset( $components['locale'] ) ? (string) $components['locale'] : (string) $locale,
			isset( $components['generation'] ) ? (int) $components['generation'] : (int) $generation,
			isset( $components['settings_hash'] ) ? (string) $components['settings_hash'] : $settings_hash,
			isset( $components['rules_hash'] ) ? (string) $components['rules_hash'] : $rules_hash,
			isset( $components['schema'] ) ? (string) $components['schema'] : '1'
		);

		// If extra components are supplied by filters, append their deterministic signature.
		$extra = array_diff_key(
			$components,
			array(
				'site_id'       => 1,
				'context_type'  => 1,
				'subject_id'    => 1,
				'modified_time' => 1,
				'url'           => 1,
				'page'          => 1,
				'locale'        => 1,
				'generation'    => 1,
				'settings_hash' => 1,
				'rules_hash'    => 1,
				'schema'        => 1,
			)
		);
		if ( ! empty( $extra ) ) {
			ksort( $extra );
			$raw_key .= '|extra:' . md5( serialize( $extra ) );
		}

		return md5( $raw_key );
	}

	/**
	 * Normalize URL for deterministic matching.
	 *
	 * @param string $url URL to normalize.
	 * @return string Normalized URL.
	 */
	protected function normalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return strtolower( $url );
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'http';
		$host   = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path   = isset( $parts['path'] ) ? $parts['path'] : '';

		// Sort Query Parameters.
		$query = '';
		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			parse_str( $parts['query'], $query_params );
			if ( is_array( $query_params ) ) {
				ksort( $query_params );
				$query = '?' . http_build_query( $query_params );
			}
		}

		// Normalize trailing slashes in path.
		if ( '/' !== $path && '/' === substr( $path, -1 ) ) {
			$path = rtrim( $path, '/' );
		}

		return $scheme . '://' . $host . $port . $path . $query;
	}
}
