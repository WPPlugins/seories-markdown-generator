<?php
/**
 * YAML Frontmatter generator service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Frontmatter_Generator
 *
 * Extracts metadata from a WordPress post and builds a sanitized YAML
 * frontmatter block. Handles value escaping to prevent YAML injection or
 * formatting errors.
 */
class Frontmatter_Generator {

	/**
	 * Generate YAML frontmatter for a given post.
	 *
	 * @param \WP_Post $post WP_Post instance.
	 * @return string YAML frontmatter block (surrounded by ---).
	 */
	public function generate( \WP_Post $post ) {
		if ( 'home' === $post->post_type || ( 0 === (int) $post->ID && 'index' === $post->post_name ) ) {
			$home_url = function_exists( 'home_url' ) ? home_url( '/' ) : '';
			$title    = ! empty( $post->post_title ) ? $post->post_title : ( function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : 'Home' );
			$meta     = array(
				'title'     => $title,
				'permalink' => ! empty( $home_url ) ? $home_url : ( function_exists( 'get_permalink' ) ? get_permalink( $post ) : 'https://example.com/' ),
				'post_type' => 'home',
			);
		} else {
			$is_front_page = ( function_exists( 'get_option' ) && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID );
			$permalink     = $is_front_page && function_exists( 'home_url' ) ? home_url( '/' ) : ( function_exists( 'get_permalink' ) ? get_permalink( $post ) : '' );
			$title         = function_exists( 'get_the_title' ) ? get_the_title( $post ) : ( isset( $post->post_title ) ? $post->post_title : '' );
			$date          = function_exists( 'get_the_date' ) ? get_the_date( 'c', $post ) : ( isset( $post->post_date ) ? $post->post_date : '' );
			$modified      = function_exists( 'get_the_modified_date' ) ? get_the_modified_date( 'c', $post ) : ( isset( $post->post_modified ) ? $post->post_modified : '' );
			$post_type     = isset( $post->post_type ) ? (string) $post->post_type : '';

			$meta = array(
				'title'     => $title,
				'date'      => $date,
				'modified'  => $modified,
				'author'    => $this->get_author_name( $post ),
				'permalink' => $permalink,
				'post_type' => $post_type,
			);
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter the frontmatter metadata (legacy hook).
			 *
			 * @param array    $meta Default metadata fields.
			 * @param \WP_Post $post Post object being evaluated.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_frontmatter_meta', $meta, $post );
			if ( is_array( $filtered ) ) {
				$meta = $filtered;
			}

			/**
			 * Filter the frontmatter metadata.
			 *
			 * @param array    $meta Default metadata fields.
			 * @param \WP_Post $post Post object being evaluated.
			 * @param string   $type Context type ('single').
			 */
			$filtered_data = apply_filters( 'ai_markdown_generator_frontmatter_data', $meta, $post, 'single' );
			if ( is_array( $filtered_data ) ) {
				$meta = $filtered_data;
			}
		}

		return $this->to_yaml( $meta );
	}

	/**
	 * Generate YAML frontmatter for an archive or taxonomy context.
	 *
	 * @param Archive_Context $context Archive context instance.
	 * @return string YAML frontmatter block (surrounded by ---).
	 */
	public function generate_for_archive( Archive_Context $context ) {
		$content_type = in_array( $context->get_context_type(), array( 'post_type_archive', 'posts_index' ), true ) ? 'archive' : 'taxonomy';

		$meta = array(
			'title'        => $context->get_title(),
			'permalink'    => $context->get_canonical_url(),
			'content_type' => $content_type,
		);

		if ( 'post_type_archive' === $context->get_context_type() ) {
			$meta['post_type'] = (string) $context->get_post_type();
		} elseif ( 'taxonomy' === $context->get_context_type() ) {
			$meta['taxonomy']  = (string) $context->get_taxonomy();
			$meta['term_slug'] = (string) $context->get_term_slug();
		}

		if ( $context->is_paged() ) {
			$meta['page'] = $context->get_paged();
		}

		$baseline_meta = $meta;

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter the archive frontmatter metadata (legacy hook).
			 *
			 * @param array           $meta    Default metadata fields.
			 * @param Archive_Context $context Archive context object.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_archive_frontmatter', $meta, $context );
			if ( is_array( $filtered ) ) {
				$meta = $filtered;
			} else {
				$meta = $baseline_meta;
			}

			/**
			 * Filter the archive frontmatter metadata.
			 *
			 * @param array           $meta    Default metadata fields.
			 * @param Archive_Context $context Archive context object.
			 * @param string          $type    Context type ('archive').
			 */
			$filtered_data = apply_filters( 'ai_markdown_generator_frontmatter_data', $meta, $context, 'archive' );
			if ( is_array( $filtered_data ) ) {
				$meta = $filtered_data;
			}
		}

		return $this->to_yaml( $meta );
	}

	/**
	 * Get the author display name safely.
	 *
	 * @param \WP_Post $post WP_Post instance.
	 * @return string Author display name, or empty string.
	 */
	protected function get_author_name( \WP_Post $post ) {
		if ( ! empty( $post->post_author ) && function_exists( 'get_the_author_meta' ) ) {
			$author = get_the_author_meta( 'display_name', (int) $post->post_author );
			if ( is_string( $author ) ) {
				return trim( $author );
			}
		}
		return '';
	}

	/**
	 * Convert an associative metadata array into a valid YAML block.
	 *
	 * @param array $data Metadata key-value pairs.
	 * @return string YAML block.
	 */
	protected function to_yaml( array $data ) {
		if ( isset( $data['title'] ) && is_string( $data['title'] ) ) {
			$data['title'] = html_entity_decode( $data['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$yaml = "---\n";
		foreach ( $data as $key => $value ) {
			$safe_key = $this->sanitize_key( $key );
			if ( '' === $safe_key ) {
				continue;
			}
			$safe_value = $this->sanitize_value( $value );
			$yaml      .= "{$safe_key}: {$safe_value}\n";
		}
		$yaml .= "---\n";
		return $yaml;
	}

	/**
	 * Sanitize metadata keys.
	 *
	 * Keys should only contain alphanumeric characters, underscores, and hyphens.
	 *
	 * @param string $key Raw key.
	 * @return string Sanitized key.
	 */
	protected function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key );
	}

	/**
	 * Sanitize and escape YAML metadata values to prevent injection.
	 *
	 * Supports booleans, integers, floats, nulls, arrays, and strings.
	 * Strings are double-quoted and escaped. Skips objects, resources, and callables.
	 * Handles nested associative arrays by generating inline maps.
	 *
	 * @param mixed $value Raw metadata value.
	 * @param int   $depth Recursion depth.
	 * @return string Safe YAML value representation.
	 */
	protected function sanitize_value( $value, $depth = 1 ) {
		if ( $depth > 5 ) {
			return 'null';
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( is_float( $value ) ) {
			if ( is_nan( $value ) || is_infinite( $value ) ) {
				return 'null';
			}
			return (string) $value;
		}
		if ( null === $value ) {
			return 'null';
		}
		if ( is_array( $value ) ) {
			$is_assoc = false;
			if ( ! empty( $value ) ) {
				$keys     = array_keys( $value );
				$is_assoc = array_keys( $keys ) !== $keys;
			}

			if ( $is_assoc ) {
				$items = array();
				foreach ( $value as $k => $v ) {
					$safe_k = $this->sanitize_key( $k );
					if ( '' !== $safe_k ) {
						$safe_v = $this->sanitize_value( $v, $depth + 1 );
						if ( 'null' !== $safe_v ) {
							$items[] = "{$safe_k}: {$safe_v}";
						}
					}
				}
				return '{ ' . implode( ', ', $items ) . ' }';
			} else {
				$items = array();
				foreach ( $value as $val ) {
					$safe_val = $this->sanitize_value( $val, $depth + 1 );
					if ( 'null' !== $safe_val ) {
						$items[] = $safe_val;
					}
				}
				return '[' . implode( ', ', $items ) . ']';
			}
		}

		// Prevent string conversion warnings/errors for objects, resources.
		if ( is_object( $value ) || is_resource( $value ) || ! is_scalar( $value ) ) {
			return 'null';
		}

		$val_str = (string) $value;

		// Escape backslashes and double quotes.
		$escaped = str_replace( array( '\\', '"' ), array( '\\\\', '\"' ), $val_str );

		// Escape control characters and carriage return, line feeds, tabs.
		$escaped = str_replace(
			array( "\r", "\n", "\t" ),
			array( '\r', '\n', '\t' ),
			$escaped
		);

		// Remove other non-printable/control characters.
		$escaped = preg_replace( '/[\x00-\x1F\x7F]/', '', $escaped );

		// YAML treats NEL and Unicode line separators as breaks in some parsers.
		$escaped = str_replace(
			array( "\u{0085}", "\u{2028}", "\u{2029}", '<', '>' ),
			array( '\u0085', '\u2028', '\u2029', '\u003C', '\u003E' ),
			$escaped
		);
		$escaped = preg_replace( '/[\x{0080}-\x{009F}\x{FFFE}\x{FFFF}]/u', '', $escaped );

		return '"' . $escaped . '"';
	}
}
