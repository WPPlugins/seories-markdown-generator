<?php
/**
 * Archive context value object.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Archive_Context
 *
 * Immutable value object representing a post type archive or taxonomy archive context.
 * Strictly decoupled from WP_Post.
 */
class Archive_Context {

	/**
	 * Context type ('post_type_archive' or 'taxonomy').
	 *
	 * @var string
	 */
	private $context_type;

	/**
	 * Archive title.
	 *
	 * @var string
	 */
	private $title;

	/**
	 * Archive description.
	 *
	 * @var string
	 */
	private $description;

	/**
	 * Canonical HTML URL.
	 *
	 * @var string
	 */
	private $canonical_url;

	/**
	 * Markdown representation URL.
	 *
	 * @var string
	 */
	private $markdown_url;

	/**
	 * Post type name (if post_type_archive).
	 *
	 * @var string|null
	 */
	private $post_type;

	/**
	 * Taxonomy name (if taxonomy).
	 *
	 * @var string|null
	 */
	private $taxonomy;

	/**
	 * Term ID (if taxonomy).
	 *
	 * @var int|null
	 */
	private $term_id;

	/**
	 * Term slug (if taxonomy).
	 *
	 * @var string|null
	 */
	private $term_slug;

	/**
	 * Term object (if taxonomy).
	 *
	 * @var \WP_Term|null
	 */
	private $term_object;

	/**
	 * Pagination page number (1-based).
	 *
	 * @var int
	 */
	private $paged;

	/**
	 * Constructor.
	 *
	 * @param array $args Context properties.
	 */
	public function __construct( array $args ) {
		$this->context_type  = isset( $args['context_type'] ) ? (string) $args['context_type'] : 'post_type_archive';
		$this->title         = isset( $args['title'] ) ? (string) $args['title'] : '';
		$this->description   = isset( $args['description'] ) ? (string) $args['description'] : '';
		$this->canonical_url = isset( $args['canonical_url'] ) ? (string) $args['canonical_url'] : '';
		$this->markdown_url  = isset( $args['markdown_url'] ) ? (string) $args['markdown_url'] : '';
		$this->post_type     = isset( $args['post_type'] ) ? (string) $args['post_type'] : null;
		$this->taxonomy      = isset( $args['taxonomy'] ) ? (string) $args['taxonomy'] : null;
		$this->term_id       = isset( $args['term_id'] ) ? (int) $args['term_id'] : null;
		$this->term_slug     = isset( $args['term_slug'] ) ? (string) $args['term_slug'] : null;
		$this->term_object   = isset( $args['term_object'] ) && $args['term_object'] instanceof \WP_Term ? $args['term_object'] : null;
		$this->paged         = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
	}

	/**
	 * Get context type.
	 *
	 * @return string 'post_type_archive' or 'taxonomy'.
	 */
	public function get_context_type() {
		return $this->context_type;
	}

	/**
	 * Get archive title.
	 *
	 * @return string
	 */
	public function get_title() {
		return $this->title;
	}

	/**
	 * Get archive description.
	 *
	 * @return string
	 */
	public function get_description() {
		return $this->description;
	}

	/**
	 * Get canonical HTML URL.
	 *
	 * @return string
	 */
	public function get_canonical_url() {
		return $this->canonical_url;
	}

	/**
	 * Get Markdown representation URL.
	 *
	 * @return string
	 */
	public function get_markdown_url() {
		return $this->markdown_url;
	}

	/**
	 * Get post type.
	 *
	 * @return string|null
	 */
	public function get_post_type() {
		return $this->post_type;
	}

	/**
	 * Get taxonomy.
	 *
	 * @return string|null
	 */
	public function get_taxonomy() {
		return $this->taxonomy;
	}

	/**
	 * Get term ID.
	 *
	 * @return int|null
	 */
	public function get_term_id() {
		return $this->term_id;
	}

	/**
	 * Get term slug.
	 *
	 * @return string|null
	 */
	public function get_term_slug() {
		return $this->term_slug;
	}

	/**
	 * Get term object.
	 *
	 * @return \WP_Term|null
	 */
	public function get_term_object() {
		return $this->term_object;
	}

	/**
	 * Get pagination page number.
	 *
	 * @return int
	 */
	public function get_paged() {
		return $this->paged;
	}

	/**
	 * Check if the context is paged (page > 1).
	 *
	 * @return bool
	 */
	public function is_paged() {
		return $this->paged > 1;
	}

	/**
	 * Create an Archive_Context instance representing the home / front archive.
	 *
	 * @param string|null $canonical_url Optional canonical URL.
	 * @return Archive_Context
	 */
	public static function create_home_context( $canonical_url = null ) {
		$url = ! empty( $canonical_url ) ? $canonical_url : ( function_exists( 'home_url' ) ? home_url( '/' ) : 'https://example.com/' );
		return new self(
			array(
				'context_type'  => 'home',
				'title'         => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Home',
				'description'   => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'description' ) : '',
				'canonical_url' => $url,
				'markdown_url'  => rtrim( $url, '/' ) . '/index.md',
			)
		);
	}
}
