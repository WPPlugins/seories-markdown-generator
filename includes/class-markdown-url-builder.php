<?php
/**
 * Markdown URL builder service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_URL_Builder
 *
 * Safely generates .md representation URLs for WordPress contents, archives, and taxonomy terms.
 */
class Markdown_URL_Builder {

	/**
	 * Build the Markdown URL for a specific post.
	 *
	 * @param \WP_Post $post Post object.
	 * @return string Markdown URL, or empty string if invalid.
	 */
	public function build( \WP_Post $post ) {
		$permalink = function_exists( 'get_permalink' ) ? get_permalink( $post ) : '';

		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return '';
		}

		return $this->build_from_url( $permalink );
	}

	/**
	 * Build the Markdown URL for the home page (static front page).
	 *
	 * @return string Markdown URL for home page.
	 */
	public function build_home() {
		$home_url = function_exists( 'home_url' ) ? home_url( '/' ) : '';

		if ( ! is_string( $home_url ) || '' === $home_url ) {
			return '';
		}

		return rtrim( $home_url, '/' ) . '/index.md';
	}

	/**
	 * Build the Markdown URL for a post type archive.
	 *
	 * @param string $post_type Post type name.
	 * @param int    $paged     Page number.
	 * @return string Markdown URL, or empty string if invalid.
	 */
	public function build_archive( $post_type, $paged = 1 ) {
		if ( ! function_exists( 'get_post_type_archive_link' ) ) {
			return '';
		}

		$archive_link = get_post_type_archive_link( $post_type );
		if ( ! is_string( $archive_link ) || '' === $archive_link ) {
			return '';
		}

		if ( $paged > 1 ) {
			$pag_base     = $this->get_pagination_base();
			$archive_link = ( function_exists( 'trailingslashit' ) ? trailingslashit( $archive_link ) : rtrim( $archive_link, '/' ) . '/' ) . $pag_base . '/' . (int) $paged . '/';
		}

		return $this->build_from_url( $archive_link );
	}

	/**
	 * Build the Markdown URL for a taxonomy term archive.
	 *
	 * @param \WP_Term|int $term  Term object or term ID.
	 * @param int          $paged Page number.
	 * @return string Markdown URL, or empty string if invalid.
	 */
	public function build_term( $term, $paged = 1 ) {
		if ( ! function_exists( 'get_term_link' ) ) {
			return '';
		}

		$taxonomy  = is_object( $term ) && isset( $term->taxonomy ) ? $term->taxonomy : '';
		$term_link = get_term_link( $term, $taxonomy );
		if ( ! is_string( $term_link ) || is_wp_error( $term_link ) || '' === $term_link ) {
			return '';
		}

		if ( $paged > 1 ) {
			$pag_base  = $this->get_pagination_base();
			$term_link = ( function_exists( 'trailingslashit' ) ? trailingslashit( $term_link ) : rtrim( $term_link, '/' ) . '/' ) . $pag_base . '/' . (int) $paged . '/';
		}

		return $this->build_from_url( $term_link );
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
	 * Build a Markdown URL from a canonical HTML URL.
	 *
	 * @param string $url Canonical HTML URL.
	 * @return string Markdown URL, or empty string if invalid.
	 */
	public function build_from_url( $url ) {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return '';
		}

		$parsed = wp_parse_url( $url );

		if ( ! $parsed || empty( $parsed['host'] ) ) {
			return '';
		}

		$path = isset( $parsed['path'] ) ? $parsed['path'] : '/';

		if ( '/' === substr( $path, -1 ) && '/' !== $path ) {
			$path = substr( $path, 0, -1 );
		}

		if ( '/' === $path || '' === $path ) {
			$path = '/index.md';
		} elseif ( '.md' !== substr( $path, -3 ) ) {
			$path .= '.md';
		}

		$result = '';
		if ( ! empty( $parsed['scheme'] ) ) {
			$result .= $parsed['scheme'] . '://';
		}

		$host = $parsed['host'];
		// Prevent IPv6 port corruption.
		if ( false !== strpos( $host, ':' ) && '[' !== $host[0] ) {
			$host = '[' . $host . ']';
		}
		$result .= $host;

		if ( ! empty( $parsed['port'] ) ) {
			$result .= ':' . $parsed['port'];
		}

		$result .= $path;

		return $result;
	}
}
