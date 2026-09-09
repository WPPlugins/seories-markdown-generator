<?php
/**
 * Settings repository and access service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 *
 * Provides centralized, typed, sanitized access to plugin configuration.
 */
class Settings {

	/**
	 * WordPress option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'ai_markdown_generator_settings';

	/**
	 * Content type registry instance.
	 *
	 * @var Content_Type_Registry
	 */
	protected $content_type_registry;

	/**
	 * AI bot registry instance.
	 *
	 * @var AI_Bot_Registry
	 */
	protected $ai_bot_registry;

	/**
	 * Selector validator instance.
	 *
	 * @var Selector_Validator
	 */
	protected $selector_validator;

	/**
	 * Cached settings in-memory.
	 *
	 * @var array|null
	 */
	protected $cache = null;

	/**
	 * Constructor.
	 *
	 * @param Content_Type_Registry|null $content_type_registry Content Type Registry.
	 * @param AI_Bot_Registry|null       $ai_bot_registry       AI Bot Registry.
	 * @param Selector_Validator|null    $selector_validator    Selector Validator.
	 */
	public function __construct(
		Content_Type_Registry $content_type_registry = null,
		AI_Bot_Registry $ai_bot_registry = null,
		Selector_Validator $selector_validator = null
	) {
		$this->content_type_registry = $content_type_registry ? $content_type_registry : new Content_Type_Registry();
		$this->ai_bot_registry       = $ai_bot_registry ? $ai_bot_registry : new AI_Bot_Registry();
		$this->selector_validator    = $selector_validator ? $selector_validator : new Selector_Validator();
	}

	/**
	 * Get default settings array.
	 *
	 * @return array
	 */
	public function get_defaults() {
		$supported_post_types = $this->content_type_registry->get_supported_post_type_names();
		if ( empty( $supported_post_types ) ) {
			$supported_post_types = array( 'post', 'page' );
		}

		return array(
			'enable_accept_negotiation' => true,
			'enable_ai_bot_delivery'    => false,
			'allowed_ai_bots'           => array(),
			'allowed_post_types'        => $supported_post_types,
			'enable_home'               => true,
			'enable_cpt_archives'       => true,
			'enable_category_archives'  => true,
			'enable_tag_archives'       => true,
			'enable_taxonomy_archives'  => true,
			'enable_pagination'         => true,
			'global_main_selector'      => '',
			'global_excluded_selectors' => array(),
			'post_type_rules'           => array(),
			'archive_rules'             => array(),
			'enable_cache'              => true,
			'cache_ttl'                 => 3600,
		);
	}

	/**
	 * Get all active settings merged with defaults.
	 *
	 * @return array
	 */
	public function get_all() {
		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$raw = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, null ) : null;

		if ( ! is_array( $raw ) ) {
			$this->cache = $this->get_defaults();
			return $this->cache;
		}

		$defaults    = $this->get_defaults();
		$this->cache = $this->normalize( array_merge( $defaults, $raw ) );

		return $this->cache;
	}

	/**
	 * Clear in-memory cached settings.
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->cache = null;
	}

	/**
	 * Get a specific setting value.
	 *
	 * @param string $key           Setting key.
	 * @param mixed  $default_value Optional fallback default.
	 * @return mixed
	 */
	public function get( $key, $default_value = null ) {
		$all = $this->get_all();
		if ( isset( $all[ $key ] ) ) {
			return $all[ $key ];
		}
		$defaults = $this->get_defaults();
		return isset( $defaults[ $key ] ) ? $defaults[ $key ] : $default_value;
	}

	/**
	 * Check if Accept header content negotiation is enabled.
	 *
	 * @return bool
	 */
	public function is_accept_negotiation_enabled() {
		return (bool) $this->get( 'enable_accept_negotiation', true );
	}

	/**
	 * Check if automatic AI bot delivery is enabled.
	 *
	 * @return bool
	 */
	public function is_ai_bot_delivery_enabled() {
		return (bool) $this->get( 'enable_ai_bot_delivery', false );
	}

	/**
	 * Get list of allowed AI bot IDs.
	 *
	 * @return string[]
	 */
	public function get_allowed_ai_bots() {
		$bots = $this->get( 'allowed_ai_bots', array() );
		if ( ! is_array( $bots ) ) {
			return array();
		}
		// Filter strictly against registry allowlist.
		$valid_ids = $this->ai_bot_registry->get_all_bot_ids();
		return array_values( array_intersect( $bots, $valid_ids ) );
	}

	/**
	 * Check if a specific AI bot is allowed.
	 *
	 * @param string $bot_id Bot identifier.
	 * @return bool
	 */
	public function is_ai_bot_allowed( $bot_id ) {
		return in_array( $bot_id, $this->get_allowed_ai_bots(), true );
	}

	/**
	 * Get list of allowed post types for Markdown delivery.
	 *
	 * @return string[]
	 */
	public function get_allowed_post_types() {
		$types = $this->get( 'allowed_post_types', array() );
		if ( ! is_array( $types ) ) {
			return array();
		}
		// Filter strictly against supported post types from registry.
		$supported = $this->content_type_registry->get_supported_post_type_names();
		return array_values( array_intersect( $types, $supported ) );
	}

	/**
	 * Check if a post type is allowed for Markdown delivery.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public function is_post_type_allowed( $post_type ) {
		return in_array( $post_type, $this->get_allowed_post_types(), true );
	}

	/**
	 * Check if homepage Markdown delivery is enabled.
	 *
	 * @return bool
	 */
	public function is_home_enabled() {
		return (bool) $this->get( 'enable_home', true );
	}

	/**
	 * Check if public CPT archives Markdown delivery is enabled.
	 *
	 * @return bool
	 */
	public function is_cpt_archives_enabled() {
		return (bool) $this->get( 'enable_cpt_archives', true );
	}

	/**
	 * Check if category archives Markdown delivery is enabled.
	 *
	 * @return bool
	 */
	public function is_category_archives_enabled() {
		return (bool) $this->get( 'enable_category_archives', true );
	}

	/**
	 * Check if tag archives Markdown delivery is enabled.
	 *
	 * @return bool
	 */
	public function is_tag_archives_enabled() {
		return (bool) $this->get( 'enable_tag_archives', true );
	}

	/**
	 * Check if custom taxonomy archives Markdown delivery is enabled.
	 *
	 * @return bool
	 */
	public function is_taxonomy_archives_enabled() {
		return (bool) $this->get( 'enable_taxonomy_archives', true );
	}

	/**
	 * Check if pagination on archives Markdown delivery is enabled.
	 *
	 * @return bool
	 */
	public function is_pagination_enabled() {
		return (bool) $this->get( 'enable_pagination', true );
	}

	/**
	 * Sanitize and validate raw input from Settings API.
	 *
	 * @param mixed $input Raw input data.
	 * @return array Sanitized settings array.
	 */
	public function sanitize( $input ) {
		$this->clear_cache();

		if ( ! is_array( $input ) ) {
			return $this->get_defaults();
		}

		$sanitized = array();

		// 1. Boolean flags.
		$boolean_keys = array(
			'enable_accept_negotiation',
			'enable_ai_bot_delivery',
			'enable_home',
			'enable_cpt_archives',
			'enable_category_archives',
			'enable_tag_archives',
			'enable_taxonomy_archives',
			'enable_pagination',
			'enable_cache',
		);

		foreach ( $boolean_keys as $key ) {
			$sanitized[ $key ] = ! empty( $input[ $key ] );
		}

		// 2. Allowed AI bots list (validated against registry).
		$valid_bot_ids = $this->ai_bot_registry->get_all_bot_ids();
		$allowed_bots  = array();
		if ( isset( $input['allowed_ai_bots'] ) && is_array( $input['allowed_ai_bots'] ) ) {
			foreach ( $input['allowed_ai_bots'] as $bot_id ) {
				if ( is_string( $bot_id ) && in_array( $bot_id, $valid_bot_ids, true ) ) {
					$allowed_bots[] = $bot_id;
				}
			}
		}
		$sanitized['allowed_ai_bots'] = array_values( array_unique( $allowed_bots ) );

		// 3. Allowed post types (validated against supported post types).
		$supported_types = $this->content_type_registry->get_supported_post_type_names();
		$allowed_types   = array();
		if ( isset( $input['allowed_post_types'] ) && is_array( $input['allowed_post_types'] ) ) {
			foreach ( $input['allowed_post_types'] as $pt ) {
				if ( is_string( $pt ) ) {
					$clean_pt = function_exists( 'sanitize_key' ) ? sanitize_key( $pt ) : strtolower( trim( $pt ) );
					if ( '' !== $clean_pt && in_array( $clean_pt, $supported_types, true ) ) {
						$allowed_types[] = $clean_pt;
					}
				}
			}
		}
		$sanitized['allowed_post_types'] = array_values( array_unique( $allowed_types ) );

		// 4. Global selector rules.
		$sanitized['global_main_selector']      = isset( $input['global_main_selector'] ) ? $this->selector_validator->sanitize_selector( (string) $input['global_main_selector'] ) : '';
		$sanitized['global_excluded_selectors'] = isset( $input['global_excluded_selectors'] ) ? $this->selector_validator->validate_and_sanitize_selector_list( $input['global_excluded_selectors'] ) : array();

		// 5. Post type specific rules.
		$sanitized_pt_rules = array();
		if ( isset( $input['post_type_rules'] ) && is_array( $input['post_type_rules'] ) ) {
			foreach ( $input['post_type_rules'] as $pt => $pt_data ) {
				$clean_pt = function_exists( 'sanitize_key' ) ? sanitize_key( $pt ) : strtolower( trim( (string) $pt ) );
				if ( '' === $clean_pt || ! in_array( $clean_pt, $supported_types, true ) || ! is_array( $pt_data ) ) {
					continue;
				}
				$main_sel   = isset( $pt_data['main_selector'] ) ? $this->selector_validator->sanitize_selector( (string) $pt_data['main_selector'] ) : '';
				$exclusions = isset( $pt_data['excluded_selectors'] ) ? $this->selector_validator->validate_and_sanitize_selector_list( $pt_data['excluded_selectors'] ) : array();
				if ( '' !== $main_sel || ! empty( $exclusions ) ) {
					$sanitized_pt_rules[ $clean_pt ] = array(
						'main_selector'      => $main_sel,
						'excluded_selectors' => $exclusions,
					);
				}
			}
		}
		$sanitized['post_type_rules'] = $sanitized_pt_rules;

		// 6. Archive specific rules.
		$allowed_archive_keys = array( 'home', 'cpt_archive', 'taxonomy_archive' );
		$sanitized_arc_rules  = array();
		if ( isset( $input['archive_rules'] ) && is_array( $input['archive_rules'] ) ) {
			foreach ( $input['archive_rules'] as $arc_key => $arc_data ) {
				if ( ! is_string( $arc_key ) || ! in_array( $arc_key, $allowed_archive_keys, true ) || ! is_array( $arc_data ) ) {
					continue;
				}
				$main_sel   = isset( $arc_data['main_selector'] ) ? $this->selector_validator->sanitize_selector( (string) $arc_data['main_selector'] ) : '';
				$exclusions = isset( $arc_data['excluded_selectors'] ) ? $this->selector_validator->validate_and_sanitize_selector_list( $arc_data['excluded_selectors'] ) : array();
				if ( '' !== $main_sel || ! empty( $exclusions ) ) {
					$sanitized_arc_rules[ $arc_key ] = array(
						'main_selector'      => $main_sel,
						'excluded_selectors' => $exclusions,
					);
				}
			}
		}
		$sanitized['archive_rules'] = $sanitized_arc_rules;

		// 7. Cache TTL
		$ttl          = isset( $input['cache_ttl'] ) ? (int) $input['cache_ttl'] : 3600;
		$allowed_ttls = array( 300, 900, 3600, 21600, 86400 );
		if ( ! in_array( $ttl, $allowed_ttls, true ) ) {
			$ttl = 3600;
		}
		$sanitized['cache_ttl'] = $ttl;

		return $sanitized;
	}

	/**
	 * Normalize settings values to expected strict types.
	 *
	 * @param array $settings Raw or merged settings.
	 * @return array Normalized settings.
	 */
	protected function normalize( array $settings ) {
		$sanitized = array();

		$boolean_keys = array(
			'enable_accept_negotiation',
			'enable_ai_bot_delivery',
			'enable_home',
			'enable_cpt_archives',
			'enable_category_archives',
			'enable_tag_archives',
			'enable_taxonomy_archives',
			'enable_pagination',
			'enable_cache',
		);

		foreach ( $boolean_keys as $key ) {
			$sanitized[ $key ] = ! empty( $settings[ $key ] );
		}

		$valid_bot_ids = $this->ai_bot_registry->get_all_bot_ids();
		$allowed_bots  = array();
		if ( isset( $settings['allowed_ai_bots'] ) && is_array( $settings['allowed_ai_bots'] ) ) {
			foreach ( $settings['allowed_ai_bots'] as $bot_id ) {
				if ( is_string( $bot_id ) && in_array( $bot_id, $valid_bot_ids, true ) ) {
					$allowed_bots[] = $bot_id;
				}
			}
		}
		$sanitized['allowed_ai_bots'] = array_values( array_unique( $allowed_bots ) );

		$supported_types = $this->content_type_registry->get_supported_post_type_names();
		$allowed_types   = array();
		if ( isset( $settings['allowed_post_types'] ) && is_array( $settings['allowed_post_types'] ) ) {
			foreach ( $settings['allowed_post_types'] as $pt ) {
				if ( is_string( $pt ) ) {
					$clean_pt = function_exists( 'sanitize_key' ) ? sanitize_key( $pt ) : strtolower( trim( $pt ) );
					if ( '' !== $clean_pt && in_array( $clean_pt, $supported_types, true ) ) {
						$allowed_types[] = $clean_pt;
					}
				}
			}
		}
		$sanitized['allowed_post_types'] = array_values( array_unique( $allowed_types ) );

		$sanitized['global_main_selector']      = isset( $settings['global_main_selector'] ) ? $this->selector_validator->sanitize_selector( (string) $settings['global_main_selector'] ) : '';
		$sanitized['global_excluded_selectors'] = isset( $settings['global_excluded_selectors'] ) ? $this->selector_validator->validate_and_sanitize_selector_list( $settings['global_excluded_selectors'] ) : array();

		$sanitized_pt_rules = array();
		if ( isset( $settings['post_type_rules'] ) && is_array( $settings['post_type_rules'] ) ) {
			foreach ( $settings['post_type_rules'] as $pt => $pt_data ) {
				$clean_pt = function_exists( 'sanitize_key' ) ? sanitize_key( $pt ) : strtolower( trim( (string) $pt ) );
				if ( '' === $clean_pt || ! in_array( $clean_pt, $supported_types, true ) || ! is_array( $pt_data ) ) {
					continue;
				}
				$main_sel   = isset( $pt_data['main_selector'] ) ? $this->selector_validator->sanitize_selector( (string) $pt_data['main_selector'] ) : '';
				$exclusions = isset( $pt_data['excluded_selectors'] ) ? $this->selector_validator->validate_and_sanitize_selector_list( $pt_data['excluded_selectors'] ) : array();
				if ( '' !== $main_sel || ! empty( $exclusions ) ) {
					$sanitized_pt_rules[ $clean_pt ] = array(
						'main_selector'      => $main_sel,
						'excluded_selectors' => $exclusions,
					);
				}
			}
		}
		$sanitized['post_type_rules'] = $sanitized_pt_rules;

		$allowed_archive_keys = array( 'home', 'cpt_archive', 'taxonomy_archive' );
		$sanitized_arc_rules  = array();
		if ( isset( $settings['archive_rules'] ) && is_array( $settings['archive_rules'] ) ) {
			foreach ( $settings['archive_rules'] as $arc_key => $arc_data ) {
				if ( ! is_string( $arc_key ) || ! in_array( $arc_key, $allowed_archive_keys, true ) || ! is_array( $arc_data ) ) {
					continue;
				}
				$main_sel   = isset( $arc_data['main_selector'] ) ? $this->selector_validator->sanitize_selector( (string) $arc_data['main_selector'] ) : '';
				$exclusions = isset( $arc_data['excluded_selectors'] ) ? $this->selector_validator->validate_and_sanitize_selector_list( $arc_data['excluded_selectors'] ) : array();
				if ( '' !== $main_sel || ! empty( $exclusions ) ) {
					$sanitized_arc_rules[ $arc_key ] = array(
						'main_selector'      => $main_sel,
						'excluded_selectors' => $exclusions,
					);
				}
			}
		}
		$sanitized['archive_rules'] = $sanitized_arc_rules;

		$ttl          = isset( $settings['cache_ttl'] ) ? (int) $settings['cache_ttl'] : 3600;
		$allowed_ttls = array( 300, 900, 3600, 21600, 86400 );
		if ( ! in_array( $ttl, $allowed_ttls, true ) ) {
			$ttl = 3600;
		}
		$sanitized['cache_ttl'] = $ttl;

		return $sanitized;
	}

	/**
	 * Reset all settings to defaults.
	 *
	 * @return bool
	 */
	public function reset_to_defaults() {
		$this->clear_cache();
		$defaults = $this->get_defaults();

		if ( function_exists( 'update_option' ) ) {
			if ( function_exists( 'get_option' ) ) {
				$current = (int) get_option( 'ai_markdown_cache_generation', 1 );
				update_option( 'ai_markdown_cache_generation', $current + 1, true );
			}
			return (bool) update_option( self::OPTION_KEY, $defaults, true );
		}

		return true;
	}
}
