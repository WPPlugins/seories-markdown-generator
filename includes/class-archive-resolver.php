<?php
/**
 * Archive and taxonomy resolver service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Archive_Resolver
 *
 * Resolves .md request paths to valid, public, and viewable Archive_Context instances.
 */
class Archive_Resolver {

	/**
	 * List of WordPress internal/built-in post types excluded from archive generation.
	 *
	 * @var array
	 */
	protected $excluded_post_types = array(
		'post',
		'page',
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
	 * List of WordPress internal/system taxonomies excluded from archive generation.
	 *
	 * @var array
	 */
	protected $excluded_taxonomies = array(
		'nav_menu',
		'link_category',
		'post_format',
		'wp_theme',
		'wp_template_part_area',
	);

	/**
	 * Settings instance.
	 *
	 * @var Settings|null
	 */
	protected $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings|null $settings Optional Settings instance.
	 */
	public function __construct( Settings $settings = null ) {
		$this->settings = $settings;
	}

	/**
	 * Get Settings instance lazily.
	 *
	 * @return Settings
	 */
	protected function get_settings() {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
		}
		return $this->settings;
	}

	/**
	 * Resolve the current or specified path to an eligible Archive_Context object.
	 *
	 * @param string|null $path Optional path to resolve. If null, uses query_var 'ai_md_path'.
	 * @return Archive_Context|null Archive_Context if matched and eligible, null otherwise.
	 */
	public function resolve( $path = null ) {
		if ( null === $path ) {
			if ( 1 !== (int) get_query_var( 'ai_md' ) ) {
				return $this->resolve_canonical_archive();
			}
			$path = (string) get_query_var( 'ai_md_path' );
		}

		if ( ! is_string( $path ) || '' === trim( $path ) ) {
			return null;
		}

		// Security checks.
		if ( ! $this->is_safe_path( $path ) ) {
			return null;
		}

		// Parse pagination.
		$paged     = 1;
		$base_path = $path;
		$pag_base  = $this->get_pagination_base();
		$escaped   = preg_quote( $pag_base, '#' );

		if ( preg_match( '#^(.*?)/' . $escaped . '/([^/]+)$#i', $path, $matches ) ) {
			$raw_paged = $matches[2];
			if ( ! ctype_digit( $raw_paged ) ) {
				return null;
			}
			$paged = (int) $raw_paged;
			if ( $paged <= 1 ) {
				// Page 1 must not use duplicate path; must be requested at base URL.
				return null;
			}
			$base_path = $matches[1];
		}

		// Pagination scope check from settings.
		if ( $paged > 1 && ! $this->get_settings()->is_pagination_enabled() ) {
			return null;
		}

		$clean_base_path = trim( $base_path, '/' );
		if ( '' === $clean_base_path ) {
			return null;
		}

		// 1. Try Post Type Archives
		$pt_context = $this->resolve_post_type_archive( $clean_base_path, $paged );
		if ( $pt_context instanceof Archive_Context ) {
			return $pt_context;
		}

		// 2. Try Taxonomy Archives
		$tax_context = $this->resolve_taxonomy_archive( $clean_base_path, $paged );
		if ( $tax_context instanceof Archive_Context ) {
			return $tax_context;
		}

		return null;
	}

	/**
	 * Resolve the posts index independently of the static front page.
	 *
	 * @return Archive_Context|null
	 */
	private function resolve_posts_index() {
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		if ( ! $this->get_settings()->is_home_enabled() || is_404() || ( $paged > 1 && ! $this->get_settings()->is_pagination_enabled() ) ) {
			return null;
		}

		$title = get_bloginfo( 'name' );
		if ( ! is_front_page() && 'page' === get_option( 'show_on_front' ) ) {
			$page_id    = (int) get_option( 'page_for_posts' );
			$posts_page = $page_id > 0 ? get_post( $page_id ) : null;
			if ( ! $posts_page instanceof \WP_Post || 'publish' !== $posts_page->post_status || ! empty( $posts_page->post_password ) ) {
				return null;
			}
			$title = get_the_title( $posts_page );
		}

		$url = get_pagenum_link( $paged, false );

		return new Archive_Context(
			array(
				'context_type'  => 'posts_index',
				'title'         => $title,
				'canonical_url' => $url,
				'markdown_url'  => $url,
				'paged'         => $paged,
			)
		);
	}

	/**
	 * Resolve the current queried canonical archive context.
	 *
	 * @return Archive_Context|null Archive_Context if matched and eligible, null otherwise.
	 */
	public function resolve_canonical_archive() {
		if ( function_exists( 'is_home' ) && is_home() ) {
			return $this->resolve_posts_index();
		}

		if ( ! function_exists( 'is_archive' ) || ! is_archive() ) {
			return null;
		}

		// 1. Post Type Archive
		if ( function_exists( 'is_post_type_archive' ) && is_post_type_archive() ) {
			if ( ! $this->get_settings()->is_cpt_archives_enabled() ) {
				return null;
			}

			if ( ! function_exists( 'get_query_var' ) || ! function_exists( 'get_post_type_archive_link' ) ) {
				return null;
			}

			$post_type = get_query_var( 'post_type' );
			if ( is_array( $post_type ) ) {
				$post_type = reset( $post_type );
			}

			if ( ! $post_type || in_array( $post_type, $this->excluded_post_types, true ) ) {
				return null;
			}

			if ( ! $this->get_settings()->is_post_type_allowed( $post_type ) ) {
				return null;
			}

			$pt_obj = function_exists( 'get_post_type_object' ) ? get_post_type_object( $post_type ) : null;
			if ( ! $pt_obj ) {
				return null;
			}

			if ( empty( $pt_obj->has_archive ) ) {
				return null;
			}

			if ( function_exists( 'is_post_type_viewable' ) ) {
				if ( ! is_post_type_viewable( $pt_obj ) ) {
					return null;
				}
			} elseif ( empty( $pt_obj->public ) || empty( $pt_obj->publicly_queryable ) ) {
				return null;
			}

			$archive_link = get_post_type_archive_link( $post_type );
			if ( ! is_string( $archive_link ) || '' === $archive_link ) {
				return null;
			}

			$paged = function_exists( 'get_query_var' ) ? (int) get_query_var( 'paged', 1 ) : 1;
			if ( $paged < 1 ) {
				$paged = 1;
			}

			if ( $paged > 1 && ! $this->get_settings()->is_pagination_enabled() ) {
				return null;
			}

			$canonical_url = $this->build_canonical_archive_url( $archive_link, $paged );
			$markdown_url  = $this->build_markdown_archive_url( $archive_link, $paged );
			$title         = isset( $pt_obj->labels->name ) ? (string) $pt_obj->labels->name : ucfirst( $post_type );
			$description   = isset( $pt_obj->description ) ? (string) $pt_obj->description : '';

			return new Archive_Context(
				array(
					'context_type'  => 'post_type_archive',
					'title'         => $title,
					'description'   => $description,
					'canonical_url' => $canonical_url,
					'markdown_url'  => $markdown_url,
					'post_type'     => $post_type,
					'paged'         => $paged,
				)
			);
		}

		// 2. Taxonomy Term Archive
		if ( ( function_exists( 'is_category' ) && is_category() ) ||
			( function_exists( 'is_tag' ) && is_tag() ) ||
			( function_exists( 'is_tax' ) && is_tax() ) ) {

			if ( ! function_exists( 'get_queried_object' ) || ! function_exists( 'get_term_link' ) ) {
				return null;
			}

			$term = get_queried_object();
			if ( ! $term || is_wp_error( $term ) || ! $term instanceof \WP_Term ) {
				return null;
			}

			$taxonomy = $term->taxonomy;
			if ( in_array( $taxonomy, $this->excluded_taxonomies, true ) ) {
				return null;
			}

			// Check category, tag, or custom taxonomy settings.
			if ( 'category' === $taxonomy && ! $this->get_settings()->is_category_archives_enabled() ) {
				return null;
			} elseif ( 'post_tag' === $taxonomy && ! $this->get_settings()->is_tag_archives_enabled() ) {
				return null;
			} elseif ( 'category' !== $taxonomy && 'post_tag' !== $taxonomy && ! $this->get_settings()->is_taxonomy_archives_enabled() ) {
				return null;
			}

			$tax_obj = function_exists( 'get_taxonomy' ) ? get_taxonomy( $taxonomy ) : null;
			if ( ! $tax_obj ) {
				return null;
			}

			if ( function_exists( 'is_taxonomy_viewable' ) ) {
				if ( ! is_taxonomy_viewable( $tax_obj ) ) {
					return null;
				}
			} elseif ( empty( $tax_obj->public ) || empty( $tax_obj->publicly_queryable ) ) {
				return null;
			}

			$term_link = get_term_link( $term, $taxonomy );
			if ( ! is_string( $term_link ) || is_wp_error( $term_link ) || '' === $term_link ) {
				return null;
			}

			$paged = function_exists( 'get_query_var' ) ? (int) get_query_var( 'paged', 1 ) : 1;
			if ( $paged < 1 ) {
				$paged = 1;
			}

			if ( $paged > 1 && ! $this->get_settings()->is_pagination_enabled() ) {
				return null;
			}

			$canonical_url = $this->build_canonical_archive_url( $term_link, $paged );
			$markdown_url  = $this->build_markdown_archive_url( $term_link, $paged );
			$title         = isset( $term->name ) ? (string) $term->name : $term->slug;
			$description   = isset( $term->description ) ? (string) $term->description : '';

			return new Archive_Context(
				array(
					'context_type'  => 'taxonomy',
					'title'         => $title,
					'description'   => $description,
					'canonical_url' => $canonical_url,
					'markdown_url'  => $markdown_url,
					'taxonomy'      => $taxonomy,
					'term_id'       => (int) $term->term_id,
					'term_slug'     => (string) $term->slug,
					'term_object'   => $term,
					'paged'         => $paged,
				)
			);
		}

		return null;
	}

	/**
	 * Validate request path against directory traversal, encoded slashes, and control characters.
	 *
	 * @param string $path Raw request path.
	 * @return bool True if path is safe.
	 */
	protected function is_safe_path( $path ) {
		if ( false !== strpos( $path, "\0" ) || false !== strpos( $path, '%00' ) ) {
			return false;
		}

		if ( false !== strpos( $path, '..' ) ) {
			return false;
		}

		if ( preg_match( '/%2f|%5c/i', $path ) ) {
			return false;
		}

		if ( preg_match( '/[\x00-\x1F\x7F]/', $path ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Try resolving path as a public Post Type archive.
	 *
	 * @param string $clean_base_path Normalized request path without pagination.
	 * @param int    $paged           Page number.
	 * @return Archive_Context|null
	 */
	protected function resolve_post_type_archive( $clean_base_path, $paged ) {
		if ( ! $this->get_settings()->is_cpt_archives_enabled() ) {
			return null;
		}

		if ( ! function_exists( 'get_post_types' ) || ! function_exists( 'get_post_type_archive_link' ) ) {
			return null;
		}

		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		if ( ! is_array( $post_types ) || empty( $post_types ) ) {
			return null;
		}

		foreach ( $post_types as $pt_name => $pt_obj ) {
			if ( in_array( $pt_name, $this->excluded_post_types, true ) ) {
				continue;
			}

			if ( ! $this->get_settings()->is_post_type_allowed( $pt_name ) ) {
				continue;
			}

			if ( empty( $pt_obj->has_archive ) ) {
				continue;
			}

			if ( function_exists( 'is_post_type_viewable' ) ) {
				if ( ! is_post_type_viewable( $pt_obj ) ) {
					continue;
				}
			} elseif ( empty( $pt_obj->public ) || empty( $pt_obj->publicly_queryable ) ) {
				continue;
			}

			$archive_link = get_post_type_archive_link( $pt_name );
			if ( ! is_string( $archive_link ) || '' === $archive_link ) {
				continue;
			}

			$relative_path = $this->get_relative_url_path( $archive_link );
			if ( strtolower( $clean_base_path ) === strtolower( $relative_path ) ) {
				$canonical_url = $this->build_canonical_archive_url( $archive_link, $paged );
				$markdown_url  = $this->build_markdown_archive_url( $archive_link, $paged );
				$title         = isset( $pt_obj->labels->name ) ? (string) $pt_obj->labels->name : ucfirst( $pt_name );
				$description   = isset( $pt_obj->description ) ? (string) $pt_obj->description : '';

				return new Archive_Context(
					array(
						'context_type'  => 'post_type_archive',
						'title'         => $title,
						'description'   => $description,
						'canonical_url' => $canonical_url,
						'markdown_url'  => $markdown_url,
						'post_type'     => $pt_name,
						'paged'         => $paged,
					)
				);
			}
		}

		return null;
	}

	/**
	 * Try resolving path as a public Taxonomy term archive.
	 *
	 * @param string $clean_base_path Normalized request path without pagination.
	 * @param int    $paged           Page number.
	 * @return Archive_Context|null
	 */
	protected function resolve_taxonomy_archive( $clean_base_path, $paged ) {
		if ( ! function_exists( 'get_taxonomies' ) || ! function_exists( 'get_term_link' ) ) {
			return null;
		}

		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		if ( ! is_array( $taxonomies ) || empty( $taxonomies ) ) {
			return null;
		}

		$segments    = explode( '/', $clean_base_path );
		$target_slug = end( $segments );

		foreach ( $taxonomies as $tax_name => $tax_obj ) {
			if ( in_array( $tax_name, $this->excluded_taxonomies, true ) ) {
				continue;
			}

			// Check category, tag, or custom taxonomy settings.
			if ( 'category' === $tax_name && ! $this->get_settings()->is_category_archives_enabled() ) {
				continue;
			} elseif ( 'post_tag' === $tax_name && ! $this->get_settings()->is_tag_archives_enabled() ) {
				continue;
			} elseif ( 'category' !== $tax_name && 'post_tag' !== $tax_name && ! $this->get_settings()->is_taxonomy_archives_enabled() ) {
				continue;
			}

			if ( function_exists( 'is_taxonomy_viewable' ) ) {
				if ( ! is_taxonomy_viewable( $tax_obj ) ) {
					continue;
				}
			} elseif ( empty( $tax_obj->public ) || empty( $tax_obj->publicly_queryable ) ) {
				continue;
			}

			$term = null;
			if ( function_exists( 'get_term_by' ) ) {
				$term = get_term_by( 'slug', $target_slug, $tax_name );
			}

			if ( ! $term || is_wp_error( $term ) || ! $term instanceof \WP_Term ) {
				continue;
			}

			$term_link = get_term_link( $term, $tax_name );
			if ( ! is_string( $term_link ) || is_wp_error( $term_link ) || '' === $term_link ) {
				continue;
			}

			$relative_path = $this->get_relative_url_path( $term_link );
			if ( strtolower( $clean_base_path ) === strtolower( $relative_path ) ) {
				$canonical_url = $this->build_canonical_archive_url( $term_link, $paged );
				$markdown_url  = $this->build_markdown_archive_url( $term_link, $paged );
				$title         = isset( $term->name ) ? (string) $term->name : $target_slug;
				$description   = isset( $term->description ) ? (string) $term->description : '';

				return new Archive_Context(
					array(
						'context_type'  => 'taxonomy',
						'title'         => $title,
						'description'   => $description,
						'canonical_url' => $canonical_url,
						'markdown_url'  => $markdown_url,
						'taxonomy'      => $tax_name,
						'term_id'       => (int) $term->term_id,
						'term_slug'     => (string) $term->slug,
						'term_object'   => $term,
						'paged'         => $paged,
					)
				);
			}
		}

		return null;
	}

	/**
	 * Extract normalized relative path from a full URL.
	 *
	 * Accounts for subdirectory WordPress installations.
	 *
	 * @param string $url Full canonical URL.
	 * @return string Relative URL path without leading or trailing slashes.
	 */
	protected function get_relative_url_path( $url ) {
		$parsed = wp_parse_url( $url );
		$path   = isset( $parsed['path'] ) ? trim( (string) $parsed['path'], '/' ) : '';

		if ( function_exists( 'home_url' ) ) {
			$home_parsed = wp_parse_url( home_url( '/' ) );
			$home_path   = isset( $home_parsed['path'] ) ? trim( (string) $home_parsed['path'], '/' ) : '';
			if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
				$path = trim( substr( $path, strlen( $home_path ) ), '/' );
			} elseif ( $path === $home_path ) {
				$path = '';
			}
		}

		return $path;
	}

	/**
	 * Get the configured WordPress pagination base slug.
	 *
	 * Defaults to 'page' if $wp_rewrite is not set or custom pagination_base is empty.
	 *
	 * @return string Pagination base slug.
	 */
	public function get_pagination_base() {
		global $wp_rewrite;
		if ( is_object( $wp_rewrite ) && ! empty( $wp_rewrite->pagination_base ) && is_string( $wp_rewrite->pagination_base ) ) {
			return $wp_rewrite->pagination_base;
		}
		return 'page';
	}

	/**
	 * Build canonical HTML URL accounting for pagination.
	 *
	 * @param string $base_url Base archive URL.
	 * @param int    $paged    Page number.
	 * @return string Canonical HTML URL.
	 */
	protected function build_canonical_archive_url( $base_url, $paged ) {
		if ( $paged > 1 ) {
			$pag_base = $this->get_pagination_base();
			return rtrim( $base_url, '/' ) . '/' . $pag_base . '/' . $paged . '/';
		}
		return $base_url;
	}

	/**
	 * Build Markdown URL accounting for pagination.
	 *
	 * @param string $base_url Base archive URL.
	 * @param int    $paged    Page number.
	 * @return string Markdown representation URL.
	 */
	protected function build_markdown_archive_url( $base_url, $paged ) {
		if ( $paged > 1 ) {
			$pag_base = $this->get_pagination_base();
			return rtrim( $base_url, '/' ) . '/' . $pag_base . '/' . $paged . '.md';
		}
		return rtrim( $base_url, '/' ) . '.md';
	}
}
