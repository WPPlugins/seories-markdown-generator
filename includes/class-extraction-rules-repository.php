<?php
/**
 * Extraction Rules Repository service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Extraction_Rules_Repository
 *
 * Resolves, combines, and normalizes extraction rules across Global, Post Type,
 * Archive, and Per-Post meta levels with strict precedence and safety boundaries.
 */
class Extraction_Rules_Repository {

	/**
	 * Post meta key for per-post custom main content selector.
	 *
	 * @var string
	 */
	const META_MAIN_SELECTOR = '_ai_md_main_selector';

	/**
	 * Post meta key for per-post excluded selectors.
	 *
	 * @var string
	 */
	const META_EXCLUDED_SELECTORS = '_ai_md_excluded_selectors';

	/**
	 * Settings repository instance.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Selector validator instance.
	 *
	 * @var Selector_Validator
	 */
	protected $validator;

	/**
	 * Content type registry instance.
	 *
	 * @var Content_Type_Registry
	 */
	protected $content_type_registry;

	/**
	 * Constructor.
	 *
	 * @param Settings|null              $settings              Settings repository.
	 * @param Selector_Validator|null    $validator             Selector validator.
	 * @param Content_Type_Registry|null $content_type_registry Content type registry.
	 */
	public function __construct(
		Settings $settings = null,
		Selector_Validator $validator = null,
		Content_Type_Registry $content_type_registry = null
	) {
		$this->settings              = $settings ? $settings : new Settings();
		$this->validator             = $validator ? $validator : new Selector_Validator();
		$this->content_type_registry = $content_type_registry ? $content_type_registry : new Content_Type_Registry();
	}

	/**
	 * Get global extraction rules.
	 *
	 * @return Extraction_Rules
	 */
	public function get_global_rules() {
		$main_sel   = $this->settings->get( 'global_main_selector', '' );
		$exclusions = $this->settings->get( 'global_excluded_selectors', array() );

		$valid_main       = $this->validator->sanitize_selector( (string) $main_sel );
		$valid_exclusions = $this->validator->validate_and_sanitize_selector_list( (array) $exclusions );

		return new Extraction_Rules(
			'' !== $valid_main ? $valid_main : null,
			$valid_exclusions,
			'global'
		);
	}

	/**
	 * Get extraction rules configured for a specific post type.
	 *
	 * @param string $post_type Post type name.
	 * @return Extraction_Rules
	 */
	public function get_post_type_rules( $post_type ) {
		$post_type = (string) $post_type;
		if ( '' === $post_type ) {
			return new Extraction_Rules( null, array(), 'post_type' );
		}

		$all_pt_rules = $this->settings->get( 'post_type_rules', array() );
		if ( ! is_array( $all_pt_rules ) || ! isset( $all_pt_rules[ $post_type ] ) || ! is_array( $all_pt_rules[ $post_type ] ) ) {
			return new Extraction_Rules( null, array(), 'post_type' );
		}

		$raw        = $all_pt_rules[ $post_type ];
		$main_sel   = isset( $raw['main_selector'] ) ? (string) $raw['main_selector'] : '';
		$exclusions = isset( $raw['excluded_selectors'] ) ? (array) $raw['excluded_selectors'] : array();

		$valid_main       = $this->validator->sanitize_selector( $main_sel );
		$valid_exclusions = $this->validator->validate_and_sanitize_selector_list( $exclusions );

		return new Extraction_Rules(
			'' !== $valid_main ? $valid_main : null,
			$valid_exclusions,
			'post_type'
		);
	}

	/**
	 * Get extraction rules configured for an archive context.
	 *
	 * @param string $archive_type Archive type key ('home', 'cpt_archive', 'taxonomy_archive').
	 * @return Extraction_Rules
	 */
	public function get_archive_rules( $archive_type ) {
		$archive_type = (string) $archive_type;
		if ( '' === $archive_type ) {
			return new Extraction_Rules( null, array(), 'archive' );
		}

		$all_archive_rules = $this->settings->get( 'archive_rules', array() );
		if ( ! is_array( $all_archive_rules ) || ! isset( $all_archive_rules[ $archive_type ] ) || ! is_array( $all_archive_rules[ $archive_type ] ) ) {
			return new Extraction_Rules( null, array(), 'archive' );
		}

		$raw        = $all_archive_rules[ $archive_type ];
		$main_sel   = isset( $raw['main_selector'] ) ? (string) $raw['main_selector'] : '';
		$exclusions = isset( $raw['excluded_selectors'] ) ? (array) $raw['excluded_selectors'] : array();

		$valid_main       = $this->validator->sanitize_selector( $main_sel );
		$valid_exclusions = $this->validator->validate_and_sanitize_selector_list( $exclusions );

		return new Extraction_Rules(
			'' !== $valid_main ? $valid_main : null,
			$valid_exclusions,
			'archive'
		);
	}

	/**
	 * Get per-post extraction rules stored in post meta.
	 *
	 * @param int|\WP_Post $post Post ID or WP_Post object.
	 * @return Extraction_Rules
	 */
	public function get_post_rules( $post ) {
		$post_id = 0;
		if ( $post instanceof \WP_Post ) {
			$post_id = (int) $post->ID;
		} elseif ( is_numeric( $post ) ) {
			$post_id = (int) $post;
		}

		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return new Extraction_Rules( null, array(), 'post' );
		}

		$raw_main       = get_post_meta( $post_id, self::META_MAIN_SELECTOR, true );
		$raw_exclusions = get_post_meta( $post_id, self::META_EXCLUDED_SELECTORS, true );

		$valid_main       = $this->validator->sanitize_selector( (string) $raw_main );
		$valid_exclusions = $this->validator->validate_and_sanitize_selector_list( (array) $raw_exclusions );

		return new Extraction_Rules(
			'' !== $valid_main ? $valid_main : null,
			$valid_exclusions,
			'post'
		);
	}

	/**
	 * Combine rules across hierarchy into effective extraction rules for a singular post.
	 *
	 * Hierarchy:
	 * 1. Main Selector: Ad-hoc -> Post -> Post Type -> Global -> null (Auto)
	 * 2. Excluded Selectors: Global + Post Type + Post + Ad-hoc (merged and deduplicated)
	 *
	 * @param int|\WP_Post          $post   Post instance or ID.
	 * @param Extraction_Rules|null $ad_hoc Optional ad-hoc preview rules.
	 * @return Extraction_Rules Effective consolidated rules.
	 */
	public function get_effective_rules_for_post( $post, Extraction_Rules $ad_hoc = null ) {
		$post_obj  = ( $post instanceof \WP_Post ) ? $post : ( function_exists( 'get_post' ) ? get_post( $post ) : null );
		$post_type = ( $post_obj instanceof \WP_Post ) ? $post_obj->post_type : '';

		$global_rules = $this->get_global_rules();
		$pt_rules     = '' !== $post_type ? $this->get_post_type_rules( $post_type ) : new Extraction_Rules();
		$post_rules   = ( $post_obj instanceof \WP_Post ) ? $this->get_post_rules( $post_obj ) : new Extraction_Rules();

		// Determine effective main selector (highest specificity wins).
		$effective_main = null;
		if ( $ad_hoc && $ad_hoc->has_main_content_selector() ) {
			$effective_main = $ad_hoc->get_main_content_selector();
		} elseif ( $post_rules->has_main_content_selector() ) {
			$effective_main = $post_rules->get_main_content_selector();
		} elseif ( $pt_rules->has_main_content_selector() ) {
			$effective_main = $pt_rules->get_main_content_selector();
		} elseif ( $global_rules->has_main_content_selector() ) {
			$effective_main = $global_rules->get_main_content_selector();
		}

		// Merge all excluded selectors.
		$all_exclusions = array();
		if ( $global_rules->has_excluded_selectors() ) {
			$all_exclusions = array_merge( $all_exclusions, $global_rules->get_excluded_selectors() );
		}
		if ( $pt_rules->has_excluded_selectors() ) {
			$all_exclusions = array_merge( $all_exclusions, $pt_rules->get_excluded_selectors() );
		}
		if ( $post_rules->has_excluded_selectors() ) {
			$all_exclusions = array_merge( $all_exclusions, $post_rules->get_excluded_selectors() );
		}
		if ( $ad_hoc && $ad_hoc->has_excluded_selectors() ) {
			$all_exclusions = array_merge( $all_exclusions, $ad_hoc->get_excluded_selectors() );
		}

		$consolidated_exclusions = $this->validator->validate_and_sanitize_selector_list(
			$all_exclusions,
			Selector_Validator::MAX_TOTAL_SELECTORS
		);

		$effective = new Extraction_Rules(
			$effective_main,
			$consolidated_exclusions,
			$ad_hoc ? 'ad_hoc' : ( ( $post_obj instanceof \WP_Post ) ? 'post' : 'global' )
		);

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter effective extraction rules for post.
			 *
			 * @param Extraction_Rules            $effective       Effective rules.
			 * @param \WP_Post|null               $post_obj        Post object.
			 * @param Archive_Context|null        $archive_context Null for singular post context.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_effective_rules', $effective, $post_obj, null );
			if ( $filtered instanceof Extraction_Rules ) {
				$effective = $filtered;
			}
		}

		return $effective;
	}

	/**
	 * Combine rules across hierarchy into effective extraction rules for an archive context.
	 *
	 * @param Archive_Context|string $context Archive context instance or type key.
	 * @param Extraction_Rules|null  $ad_hoc  Optional ad-hoc rules.
	 * @return Extraction_Rules Effective consolidated rules.
	 */
	public function get_effective_rules_for_archive( $context, Extraction_Rules $ad_hoc = null ) {
		$context_type = 'home';
		if ( $context instanceof Archive_Context ) {
			$type = $context->get_context_type();
			if ( 'post_type_archive' === $type ) {
				$context_type = 'cpt_archive';
			} elseif ( 'taxonomy_archive' === $type ) {
				$context_type = 'taxonomy_archive';
			} else {
				$context_type = 'home';
			}
		} elseif ( is_string( $context ) && '' !== $context ) {
			$context_type = $context;
		}

		$global_rules  = $this->get_global_rules();
		$archive_rules = $this->get_archive_rules( $context_type );

		// Determine effective main selector.
		$effective_main = null;
		if ( $ad_hoc && $ad_hoc->has_main_content_selector() ) {
			$effective_main = $ad_hoc->get_main_content_selector();
		} elseif ( $archive_rules->has_main_content_selector() ) {
			$effective_main = $archive_rules->get_main_content_selector();
		} elseif ( $global_rules->has_main_content_selector() ) {
			$effective_main = $global_rules->get_main_content_selector();
		}

		// Merge exclusions.
		$all_exclusions = array();
		if ( $global_rules->has_excluded_selectors() ) {
			$all_exclusions = array_merge( $all_exclusions, $global_rules->get_excluded_selectors() );
		}
		if ( $archive_rules->has_excluded_selectors() ) {
			$all_exclusions = array_merge( $all_exclusions, $archive_rules->get_excluded_selectors() );
		}
		if ( $ad_hoc && $ad_hoc->has_excluded_selectors() ) {
			$all_exclusions = array_merge( $all_exclusions, $ad_hoc->get_excluded_selectors() );
		}

		$consolidated_exclusions = $this->validator->validate_and_sanitize_selector_list(
			$all_exclusions,
			Selector_Validator::MAX_TOTAL_SELECTORS
		);

		$effective = new Extraction_Rules(
			$effective_main,
			$consolidated_exclusions,
			$ad_hoc ? 'ad_hoc' : 'archive'
		);

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter effective extraction rules for archive context.
			 *
			 * @param Extraction_Rules            $effective       Effective rules.
			 * @param \WP_Post|null               $post            Null for archive context.
			 * @param Archive_Context|string|null $context         Archive context instance or type key.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_effective_rules', $effective, null, $context );
			if ( $filtered instanceof Extraction_Rules ) {
				$effective = $filtered;
			}
		}

		return $effective;
	}

	/**
	 * Helper method to retrieve effective extraction rules for any context.
	 *
	 * @param \WP_Post|int|null           $post            Optional post instance or ID.
	 * @param Archive_Context|string|null $archive_context Optional archive context.
	 * @param Extraction_Rules|null       $ad_hoc          Optional ad-hoc preview rules.
	 * @return Extraction_Rules
	 */
	public function get_effective_rules( $post = null, $archive_context = null, Extraction_Rules $ad_hoc = null ) {
		if ( null !== $post ) {
			return $this->get_effective_rules_for_post( $post, $ad_hoc );
		}
		if ( null !== $archive_context ) {
			return $this->get_effective_rules_for_archive( $archive_context, $ad_hoc );
		}
		return $this->get_global_rules();
	}
}
