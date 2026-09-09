<?php
/**
 * Post type capability and support registry.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Content_Type_Registry
 *
 * Discovers and validates WordPress post types that satisfy technical
 * requirements for singular Markdown content generation.
 */
class Content_Type_Registry {

	/**
	 * Default system post types always excluded from Markdown publication.
	 *
	 * This list is a mandatory security base and cannot be reduced by filters.
	 *
	 * @var string[]
	 */
	const DEFAULT_EXCLUDED_POST_TYPES = array(
		'attachment',
		'revision',
		'nav_menu_item',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_navigation',
	);

	/**
	 * Get the list of excluded post type identifiers.
	 *
	 * Applies the 'ai_markdown_generator_excluded_post_types' filter.
	 *
	 * Note: This filter does not remove or replace the default security list.
	 * It only allows adding additional post types to be excluded. All types in
	 * DEFAULT_EXCLUDED_POST_TYPES are always excluded regardless of filter output.
	 *
	 * @return string[]
	 */
	public function get_excluded_post_types() {
		// Start with the mandatory default exclusion list.
		$excluded = self::DEFAULT_EXCLUDED_POST_TYPES;

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter to add additional excluded post types.
			 *
			 * This filter allows developers to exclude more post types beyond the
			 * default system list. It cannot remove or replace default exclusions.
			 * All types in DEFAULT_EXCLUDED_POST_TYPES are always excluded regardless
			 * of what this filter returns.
			 *
			 * @param string[] $additional_excluded Additional post types to exclude (empty by default).
			 */
			$additional = apply_filters( 'ai_markdown_generator_excluded_post_types', array() );

			// Merge additional exclusions with defaults.
			if ( is_array( $additional ) ) {
				foreach ( $additional as $type ) {
					if ( is_string( $type ) ) {
						$clean = $this->sanitize_post_type_name( $type );
						if ( '' !== $clean && ! in_array( $clean, $excluded, true ) ) {
							$excluded[] = $clean;
						}
					}
				}
			}
		}

		return $excluded;
	}

	/**
	 * Get all registered post type objects that are technically supported for Markdown generation.
	 *
	 * @return \WP_Post_Type[]
	 */
	public function get_supported_post_type_objects() {
		$supported_names = $this->get_supported_post_type_names();
		$objects         = array();

		foreach ( $supported_names as $name ) {
			$obj = $this->get_post_type_object( $name );
			if ( $obj ) {
				$objects[ $name ] = $obj;
			}
		}

		return $objects;
	}

	/**
	 * Determine if a post type object is viewable according to WordPress Core standards.
	 *
	 * - Excluded system types (attachment, revision, etc.) are always rejected.
	 * - Built-in types: viewable if _builtin === true and public === true (e.g. post, page).
	 * - Custom types: viewable if public === true and publicly_queryable === true.
	 *
	 * @param object $obj Post type object.
	 * @return bool True if viewable.
	 */
	public function is_post_type_viewable( $obj ) {
		if ( ! is_object( $obj ) || empty( $obj->name ) ) {
			return false;
		}

		$name = (string) $obj->name;
		if ( in_array( $name, $this->get_excluded_post_types(), true ) ) {
			return false;
		}

		$is_builtin            = ! empty( $obj->_builtin );
		$is_public             = ! empty( $obj->public );
		$is_publicly_queryable = ! empty( $obj->publicly_queryable );

		// All supported post types must be public.
		if ( ! $is_public ) {
			return false;
		}

		// Built-in types (e.g. 'post', 'page') are viewable when public is true.
		if ( $is_builtin ) {
			return true;
		}

		// Custom post types require both public and publicly_queryable.
		return $is_publicly_queryable;
	}

	/**
	 * Get the list of supported post type names.
	 *
	 * Post types must be registered, viewable (built-in public, or custom public+publicly_queryable), and not excluded.
	 *
	 * @return string[]
	 */
	public function get_supported_post_type_names() {
		$excluded_types = $this->get_excluded_post_types();
		$candidates     = array();

		if ( function_exists( 'get_post_types' ) ) {
			// Retrieve all registered post type objects and evaluate centrally.
			$all_objects = get_post_types( array(), 'objects' );

			if ( is_array( $all_objects ) ) {
				foreach ( $all_objects as $name => $post_type_object ) {
					$clean_name = (string) $name;
					if ( ! in_array( $clean_name, $excluded_types, true ) && $this->is_post_type_viewable( $post_type_object ) ) {
						$candidates[] = $clean_name;
					}
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter the candidate list of supported post types.
			 *
			 * Allows developers to narrow the technically eligible list or validate
			 * additional custom types. Any type in the returned list must still satisfy
			 * core viewability requirements; ineligible types are
			 * silently removed. This filter cannot add back excluded system types.
			 *
			 * @param string[]              $candidates Candidate post type names passing all technical checks.
			 * @param Content_Type_Registry $registry   Registry instance.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_supported_post_types', $candidates, $this );
			if ( is_array( $filtered ) ) {
				$validated = array();
				foreach ( $filtered as $candidate ) {
					if ( is_string( $candidate ) ) {
						$clean_name = $this->sanitize_post_type_name( $candidate );
						if ( '' !== $clean_name && $this->is_post_type_eligible( $clean_name, $excluded_types ) && ! in_array( $clean_name, $validated, true ) ) {
							$validated[] = $clean_name;
						}
					}
				}
				$candidates = $validated;
			}
		}

		return array_values( array_unique( $candidates ) );
	}

	/**
	 * Check if a specific post type is supported for Markdown publication.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public function is_supported( $post_type ) {
		if ( ! is_string( $post_type ) || '' === trim( $post_type ) ) {
			return false;
		}

		$clean_name = $this->sanitize_post_type_name( $post_type );
		return in_array( $clean_name, $this->get_supported_post_type_names(), true );
	}

	/**
	 * Get the WP_Post_Type object for a given post type safely.
	 *
	 * @param string $post_type Post type name.
	 * @return \WP_Post_Type|null
	 */
	public function get_post_type_object( $post_type ) {
		if ( ! is_string( $post_type ) || '' === trim( $post_type ) ) {
			return null;
		}

		if ( function_exists( 'get_post_type_object' ) ) {
			$obj = get_post_type_object( $post_type );
			return $obj ? $obj : null;
		}

		return null;
	}

	/**
	 * Sanitize a post type name for internal use.
	 *
	 * @param string $post_type Post type name.
	 * @return string Cleaned name, or empty string if invalid.
	 */
	protected function sanitize_post_type_name( $post_type ) {
		if ( ! is_string( $post_type ) ) {
			return '';
		}
		return function_exists( 'sanitize_key' ) ? sanitize_key( $post_type ) : strtolower( trim( $post_type ) );
	}

	/**
	 * Validate a post type name against technical requirements.
	 *
	 * @param string   $post_type      Post type name.
	 * @param string[] $excluded_types Array of excluded post type names.
	 * @return bool
	 */
	protected function is_post_type_eligible( $post_type, array $excluded_types ) {
		if ( in_array( $post_type, $excluded_types, true ) ) {
			return false;
		}

		if ( function_exists( 'post_type_exists' ) && ! post_type_exists( $post_type ) ) {
			return false;
		}

		$obj = $this->get_post_type_object( $post_type );
		if ( ! $obj ) {
			return false;
		}

		return $this->is_post_type_viewable( $obj );
	}
}
