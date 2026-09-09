<?php
/**
 * Markdown Cache orchestrator class.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Cache
 *
 * Central cache coordinator handling eligibility, read/write, locks, and conditional HTTP.
 */
class Markdown_Cache {

	/**
	 * Settings repository.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Cache store backend.
	 *
	 * @var Markdown_Cache_Store
	 */
	protected $store;

	/**
	 * Cache key builder.
	 *
	 * @var Markdown_Cache_Key_Builder
	 */
	protected $key_builder;

	/**
	 * Constructor.
	 *
	 * @param Settings                        $settings    Settings instance.
	 * @param Markdown_Cache_Store|null       $store       Optional Cache store instance.
	 * @param Markdown_Cache_Key_Builder|null $key_builder Optional Key builder instance.
	 */
	public function __construct(
		Settings $settings,
		Markdown_Cache_Store $store = null,
		Markdown_Cache_Key_Builder $key_builder = null
	) {
		$this->settings    = $settings;
		$this->store       = $store ? $store : new Markdown_Cache_Store();
		$this->key_builder = $key_builder ? $key_builder : new Markdown_Cache_Key_Builder();
	}

	/**
	 * Determine if request and context are cacheable.
	 *
	 * @param Markdown_Request $request      Markdown request instance.
	 * @param string           $context_type Context type ('singular', 'home', 'post_type_archive', 'taxonomy').
	 * @param mixed            $subject      Post object, Archive context object, or null.
	 * @return bool True if cacheable, false otherwise.
	 */
	public function is_cacheable( Markdown_Request $request, $context_type, $subject ) {
		// 1. Check global cache setting
		if ( ! $this->settings->get( 'enable_cache', true ) ) {
			return false;
		}

		// 2. HTTP method must be GET or HEAD
		if ( ! $request->is_method_allowed() ) {
			return false;
		}

		// 3. Exclude admin, previews, feeds, search and loopback requests
		if ( is_admin() || is_preview() || is_feed() || is_search() ) {
			return false;
		}

		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ||
			( defined( 'DOING_CRON' ) && DOING_CRON ) ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}

		// 4. Exclude logged-in users and requests containing authorization credentials
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			return false;
		}

		$headers     = function_exists( 'getallheaders' ) ? getallheaders() : array();
		$auth_server = isset( $_SERVER['HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) ) : '';
		if ( isset( $headers['Authorization'] ) || isset( $headers['authorization'] ) || '' !== $auth_server ) {
			return false;
		}

		// 5. Check DONOTCACHEPAGE constant
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return false;
		}

		// 6. singular context checks
		if ( 'singular' === $context_type && $subject instanceof \WP_Post ) {
			if ( 'publish' !== $subject->post_status ) {
				return false;
			}
			if ( ! empty( $subject->post_password ) ) {
				return false;
			}
		}

		$is_cacheable = true;
		if ( function_exists( 'apply_filters' ) ) {
			$is_cacheable = apply_filters( 'ai_markdown_generator_cache_enabled', $is_cacheable, $context_type, $subject );
		}

		return (bool) $is_cacheable;
	}

	/**
	 * Retrieve cached entry if it exists.
	 *
	 * @param string $context_type     Context type.
	 * @param mixed  $subject          Subject.
	 * @param string $url              Canonical URL.
	 * @param int    $page             Page number.
	 * @param string $locale           Locale.
	 * @param mixed  $extraction_rules Extraction rules.
	 * @return Markdown_Cache_Entry|null Cache entry or null.
	 */
	public function get_cached_entry( $context_type, $subject, $url, $page, $locale, $extraction_rules ) {
		$generation = $this->get_generation_number();
		$key        = $this->key_builder->build_key(
			$context_type,
			$subject,
			$url,
			$page,
			$locale,
			$generation,
			$this->settings->get_all(),
			$extraction_rules
		);

		$entry = $this->store->get( $key );
		if ( $entry instanceof Markdown_Cache_Entry ) {
			// Verify internal integrity.
			if ( 1 === $entry->get_schema_version() && $entry->get_canonical_url() === $url ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Write Markdown response to cache.
	 *
	 * @param string $context_type     Context type.
	 * @param mixed  $subject          Subject.
	 * @param string $url              Canonical URL.
	 * @param int    $page             Page number.
	 * @param string $locale           Locale.
	 * @param mixed  $extraction_rules Extraction rules.
	 * @param string $markdown         Markdown content.
	 * @param string $robots_header    Robots tag value.
	 * @param int    $modified_time    Modified timestamp.
	 * @return bool True on success, false on failure.
	 */
	public function set_cached_entry( $context_type, $subject, $url, $page, $locale, $extraction_rules, $markdown, $robots_header, $modified_time = 0 ) {
		if ( '' === trim( $markdown ) ) {
			return false;
		}

		$generation = $this->get_generation_number();
		$key        = $this->key_builder->build_key(
			$context_type,
			$subject,
			$url,
			$page,
			$locale,
			$generation,
			$this->settings->get_all(),
			$extraction_rules
		);

		$created = time();
		if ( $modified_time <= 0 ) {
			$modified_time = $created;
		}

		$etag  = md5( $markdown );
		$entry = new Markdown_Cache_Entry(
			$markdown,
			$url,
			'text/markdown; charset=UTF-8',
			$robots_header,
			$created,
			$modified_time,
			$etag,
			1
		);

		// Determine TTL.
		$ttl          = (int) $this->settings->get( 'cache_ttl', 3600 );
		$allowed_ttls = array( 300, 900, 3600, 21600, 86400 );
		if ( ! in_array( $ttl, $allowed_ttls, true ) ) {
			$ttl = 3600;
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter Markdown cache TTL.
			 *
			 * @param int    $ttl          Cache TTL in seconds.
			 * @param string $key          Cache key hash.
			 * @param string $context_type Context type ('singular', 'home', 'post_type_archive', 'taxonomy').
			 * @param mixed  $subject      Subject instance or null.
			 */
			$ttl = (int) apply_filters( 'ai_markdown_generator_cache_ttl', $ttl, $key, $context_type, $subject );
		}

		// Clamp TTL between 60 seconds (1 minute) and 604800 seconds (7 days).
		if ( $ttl < 60 ) {
			$ttl = 60;
		} elseif ( $ttl > 604800 ) {
			$ttl = 604800;
		}

		return $this->store->set( $key, $entry, $ttl );
	}

	/**
	 * Acquire stampede lock.
	 *
	 * @param string $context_type     Context type.
	 * @param mixed  $subject          Subject.
	 * @param string $url              Canonical URL.
	 * @param int    $page             Page number.
	 * @param string $locale           Locale.
	 * @param mixed  $extraction_rules Extraction rules.
	 * @return bool True if lock acquired, false otherwise.
	 */
	public function acquire_lock( $context_type, $subject, $url, $page, $locale, $extraction_rules ) {
		$generation = $this->get_generation_number();
		$key        = $this->key_builder->build_key(
			$context_type,
			$subject,
			$url,
			$page,
			$locale,
			$generation,
			$this->settings->get_all(),
			$extraction_rules
		);

		return $this->store->acquire_lock( $key, 15 );
	}

	/**
	 * Release stampede lock.
	 *
	 * @param string $context_type     Context type.
	 * @param mixed  $subject          Subject.
	 * @param string $url              Canonical URL.
	 * @param int    $page             Page number.
	 * @param string $locale           Locale.
	 * @param mixed  $extraction_rules Extraction rules.
	 * @return bool True on success, false on failure.
	 */
	public function release_lock( $context_type, $subject, $url, $page, $locale, $extraction_rules ) {
		$generation = $this->get_generation_number();
		$key        = $this->key_builder->build_key(
			$context_type,
			$subject,
			$url,
			$page,
			$locale,
			$generation,
			$this->settings->get_all(),
			$extraction_rules
		);

		return $this->store->release_lock( $key );
	}

	/**
	 * Evaluate client headers against cached ETag and Last-Modified.
	 *
	 * @param Markdown_Cache_Entry $entry Cache entry.
	 * @return bool True if matches (304 Not Modified), false otherwise.
	 */
	public function evaluate_conditional_request( Markdown_Cache_Entry $entry ) {
		$client_etag           = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
		$client_modified_since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) : '';

		$cache_etag     = $entry->get_etag();
		$cache_modified = $entry->get_modified_time();

		$match_etag = false;
		if ( '' !== $client_etag ) {
			$normalized_client = trim( $client_etag, '"' );
			if ( 0 === strpos( $normalized_client, 'W/' ) ) {
				$normalized_client = substr( $normalized_client, 2 );
			}
			$normalized_client = trim( $normalized_client, '"' );

			$normalized_cache = trim( $cache_etag, '"' );

			if ( $normalized_client === $normalized_cache || '*' === $normalized_client ) {
				$match_etag = true;
			}
		}

		$match_date = false;
		if ( '' !== $client_modified_since && $cache_modified > 0 ) {
			$client_time = strtotime( $client_modified_since );
			if ( false !== $client_time && $cache_modified <= $client_time ) {
				$match_date = true;
			}
		}

		// RFC 7232: If-None-Match takes precedence over If-Modified-Since.
		if ( '' !== $client_etag ) {
			return $match_etag;
		}

		if ( '' !== $client_modified_since ) {
			return $match_date;
		}

		return false;
	}

	/**
	 * Retrieve active generation number from settings.
	 *
	 * @return int Active generation.
	 */
	public function get_generation_number() {
		$gen = function_exists( 'get_option' ) ? get_option( 'ai_markdown_cache_generation', 1 ) : 1;
		$gen = (int) $gen;
		return $gen > 0 ? $gen : 1;
	}

	/**
	 * Manually invalidate cache by incrementing generation number.
	 *
	 * @return bool True if incremented successfully, false otherwise.
	 */
	public function bump_generation() {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return false;
		}

		$current = (int) get_option( 'ai_markdown_cache_generation', 1 );
		if ( $current < 1 ) {
			$current = 1;
		}
		$next = $current + 1;

		$success = (bool) update_option( 'ai_markdown_cache_generation', $next, true );

		if ( $success && function_exists( 'do_action' ) ) {
			do_action( 'ai_markdown_generator_cache_invalidate', $next );
			do_action(
				'ai_markdown_generator_cache_purged',
				array(
					'purge_type'  => 'global',
					'target_type' => 'all',
					'target_id'   => 0,
					'target_url'  => '',
					'timestamp'   => time(),
					'user_id'     => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				)
			);
		}

		return $success;
	}

	/**
	 * Purge cache for a specific singular Post.
	 *
	 * @param \WP_Post|int $post       Post instance or Post ID.
	 * @param int          $page       Page number (default 1).
	 * @param string|null  $locale     Optional locale (default current locale).
	 * @param string|null  $custom_url Optional specific URL that triggered the purge.
	 * @return array Result dictionary with success, keys_purged, target_url, etc.
	 */
	public function purge_by_post( $post, $page = 1, $locale = null, $custom_url = null ) {
		if ( is_numeric( $post ) ) {
			$post = function_exists( 'get_post' ) ? get_post( (int) $post ) : null;
		}

		if ( ! $post instanceof \WP_Post ) {
			return array(
				'success'      => false,
				'keys_purged'  => 0,
				'target_url'   => (string) $custom_url,
				'context_type' => 'singular',
				'status'       => 'not_found',
			);
		}

		$is_home_post = ( 'home' === $post->post_type || ( 0 === (int) $post->ID && 'index' === $post->post_name ) || ( function_exists( 'get_option' ) && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID ) );
		$permalink    = ( $is_home_post && function_exists( 'home_url' ) ) ? home_url( '/' ) : ( function_exists( 'get_permalink' ) ? get_permalink( $post ) : '' );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			$permalink = function_exists( 'home_url' ) ? home_url( '/?p=' . $post->ID ) : 'https://example.com/?p=' . $post->ID;
		}

		$url_candidates = array();
		if ( ! empty( $custom_url ) && is_string( $custom_url ) ) {
			$url_candidates[] = trim( $custom_url );
		}
		$url_candidates[] = $permalink;
		if ( function_exists( 'get_permalink' ) ) {
			$post_link = get_permalink( $post->ID );
			if ( is_string( $post_link ) && '' !== $post_link ) {
				$url_candidates[] = $post_link;
			}
		}
		if ( ! empty( $post->guid ) && is_string( $post->guid ) ) {
			$url_candidates[] = trim( $post->guid );
		}
		if ( ! empty( $post->post_name ) && function_exists( 'home_url' ) ) {
			$url_candidates[] = home_url( '/' . $post->post_name . '/' );
			$url_candidates[] = home_url( '/' . $post->post_name );
			$url_candidates[] = 'https://example.com/' . $post->post_name . '/';
			$url_candidates[] = 'https://example.com/' . $post->post_name;
		}
		if ( function_exists( 'home_url' ) && $post->ID > 0 ) {
			$url_candidates[] = home_url( '/?p=' . $post->ID );
		}
		if ( $is_home_post && function_exists( 'home_url' ) ) {
			$url_candidates[] = home_url( '/' );
			$url_candidates[] = home_url( '' );
		}
		$url_candidates = array_values( array_unique( array_filter( $url_candidates ) ) );

		$generation = $this->get_generation_number();

		$locales = array();
		if ( ! empty( $locale ) ) {
			$locales[] = (string) $locale;
		}
		if ( function_exists( 'get_locale' ) ) {
			$locales[] = (string) get_locale();
		}
		$locales[] = 'en_US';
		$locales   = array_values( array_unique( array_filter( $locales ) ) );

		$rules_repo       = new Extraction_Rules_Repository( $this->settings );
		$rules_candidates = array(
			$rules_repo->get_effective_rules_for_post( $post ),
			new Extraction_Rules( '', array(), 'default' ),
			null,
		);

		$contexts = array( 'singular' );
		if ( $is_home_post ) {
			$contexts[] = 'home';
			$contexts[] = 'archive';
		}

		$keys = array();
		foreach ( $url_candidates as $cand_url ) {
			foreach ( $locales as $cand_locale ) {
				foreach ( $rules_candidates as $cand_rules ) {
					foreach ( $contexts as $cand_ctx ) {
						$keys[] = $this->key_builder->build_key(
							$cand_ctx,
							$post,
							$cand_url,
							$page,
							$cand_locale,
							$generation,
							$this->settings->get_all(),
							$cand_rules
						);
					}
				}
			}
		}

		$keys_unique  = array_unique( array_filter( $keys ) );
		$purged_count = 0;

		foreach ( $keys_unique as $k ) {
			$existing = $this->store->get( $k );
			$deleted  = $this->store->delete( $k );
			if ( $deleted || $existing instanceof Markdown_Cache_Entry ) {
				++$purged_count;
			}
		}

		$status            = $purged_count > 0 ? 'success' : 'not_found';
		$target_report_url = ! empty( $custom_url ) ? (string) $custom_url : $permalink;

		if ( function_exists( 'do_action' ) ) {
			do_action(
				'ai_markdown_generator_cache_purged',
				array(
					'purge_type'  => 'single',
					'target_type' => 'singular',
					'target_id'   => $post->ID,
					'target_url'  => $target_report_url,
					'status'      => $status,
					'keys_purged' => $purged_count,
					'timestamp'   => time(),
					'user_id'     => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				)
			);
		}

		return array(
			'success'      => ( $purged_count > 0 ),
			'keys_purged'  => $purged_count,
			'target_url'   => $target_report_url,
			'context_type' => 'singular',
			'target_id'    => $post->ID,
			'target_title' => function_exists( 'get_the_title' ) ? get_the_title( $post ) : ( isset( $post->post_title ) ? $post->post_title : '' ),
			'status'       => $status,
		);
	}

	/**
	 * Purge cache for an Archive Context.
	 *
	 * @param Archive_Context $context    Archive context instance.
	 * @param int             $page       Page number (default 1).
	 * @param string|null     $locale     Optional locale.
	 * @param string|null     $custom_url Optional specific URL that triggered the purge.
	 * @return array Result dictionary.
	 */
	public function purge_by_archive( Archive_Context $context, $page = 1, $locale = null, $custom_url = null ) {
		$permalink = $context->get_canonical_url();

		$url_candidates = array();
		if ( ! empty( $custom_url ) && is_string( $custom_url ) ) {
			$url_candidates[] = trim( $custom_url );
		}
		if ( ! empty( $permalink ) ) {
			$url_candidates[] = $permalink;
		}
		if ( 'taxonomy' === $context->get_context_type() && function_exists( 'get_term_link' ) ) {
			$term_obj = $context->get_term_object();
			if ( $term_obj instanceof \WP_Term ) {
				$term_link = get_term_link( $term_obj );
				if ( is_string( $term_link ) && '' !== $term_link ) {
					$url_candidates[] = $term_link;
				}
			} elseif ( $context->get_term_id() && $context->get_taxonomy() ) {
				$term_link = get_term_link( $context->get_term_id(), $context->get_taxonomy() );
				if ( is_string( $term_link ) && '' !== $term_link ) {
					$url_candidates[] = $term_link;
				}
			}
		} elseif ( 'post_type_archive' === $context->get_context_type() && function_exists( 'get_post_type_archive_link' ) ) {
			$pt = $context->get_post_type();
			if ( ! empty( $pt ) ) {
				$pt_link = get_post_type_archive_link( $pt );
				if ( is_string( $pt_link ) && '' !== $pt_link ) {
					$url_candidates[] = $pt_link;
				}
			}
		} elseif ( 'home' === $context->get_context_type() && function_exists( 'home_url' ) ) {
			$url_candidates[] = home_url( '/' );
			$url_candidates[] = home_url( '' );
		}
		$url_candidates = array_values( array_unique( array_filter( $url_candidates ) ) );

		$generation = $this->get_generation_number();

		$locales = array();
		if ( ! empty( $locale ) ) {
			$locales[] = (string) $locale;
		}
		if ( function_exists( 'get_locale' ) ) {
			$locales[] = (string) get_locale();
		}
		$locales[] = 'en_US';
		$locales   = array_values( array_unique( array_filter( $locales ) ) );

		$rules_repo       = new Extraction_Rules_Repository( $this->settings );
		$rules_candidates = array(
			$rules_repo->get_effective_rules_for_archive( $context ),
			new Extraction_Rules( '', array(), 'default' ),
			null,
		);

		$contexts = array( 'archive', $context->get_context_type() );
		if ( 'taxonomy' === $context->get_context_type() ) {
			$contexts[] = 'taxonomy_archive';
		}
		$contexts = array_values( array_unique( array_filter( $contexts ) ) );

		$keys = array();
		foreach ( $url_candidates as $cand_url ) {
			foreach ( $locales as $cand_locale ) {
				foreach ( $rules_candidates as $cand_rules ) {
					foreach ( $contexts as $cand_ctx ) {
						$keys[] = $this->key_builder->build_key(
							$cand_ctx,
							$context,
							$cand_url,
							$page,
							$cand_locale,
							$generation,
							$this->settings->get_all(),
							$cand_rules
						);
					}
				}
			}
		}

		$keys_unique  = array_unique( array_filter( $keys ) );
		$purged_count = 0;

		foreach ( $keys_unique as $k ) {
			$existing = $this->store->get( $k );
			$deleted  = $this->store->delete( $k );
			if ( $deleted || $existing instanceof Markdown_Cache_Entry ) {
				++$purged_count;
			}
		}

		$status            = $purged_count > 0 ? 'success' : 'not_found';
		$target_report_url = ! empty( $custom_url ) ? (string) $custom_url : $permalink;

		if ( function_exists( 'do_action' ) ) {
			do_action(
				'ai_markdown_generator_cache_purged',
				array(
					'purge_type'  => 'single',
					'target_type' => 'archive',
					'target_id'   => $context->get_term_id(),
					'target_url'  => $target_report_url,
					'status'      => $status,
					'keys_purged' => $purged_count,
					'timestamp'   => time(),
					'user_id'     => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				)
			);
		}

		return array(
			'success'      => ( $purged_count > 0 ),
			'keys_purged'  => $purged_count,
			'target_url'   => $target_report_url,
			'context_type' => 'archive',
			'target_id'    => $context->get_term_id(),
			'target_title' => $context->get_title(),
			'status'       => $status,
		);
	}

	/**
	 * Purge cache for a specific URL, Post, or Context.
	 *
	 * @param string      $url          Canonical URL.
	 * @param string      $context_type Optional context type.
	 * @param mixed       $subject      Optional Post object, Archive_Context, or null.
	 * @param mixed       $rules        Optional Extraction_Rules or null.
	 * @param int         $page         Page number.
	 * @param string|null $locale       Locale code.
	 * @return array Result dictionary with success flag, keys_purged, target_url, and status.
	 */
	public function purge_by_url( $url, $context_type = '', $subject = null, $rules = null, $page = 1, $locale = null ) {
		$clean_url = trim( (string) $url );

		// 1. If subject is WP_Post -> delegate to purge_by_post
		if ( $subject instanceof \WP_Post ) {
			return $this->purge_by_post( $subject, $page, $locale, $clean_url );
		}

		// 2. If subject is Archive_Context -> delegate to purge_by_archive
		if ( $subject instanceof Archive_Context ) {
			return $this->purge_by_archive( $subject, $page, $locale, $clean_url );
		}

		// 3. If URL is numeric ID -> resolve to post
		if ( is_numeric( $clean_url ) && (int) $clean_url > 0 ) {
			return $this->purge_by_post( (int) $clean_url, $page, $locale, $clean_url );
		}

		// 4. Try resolving URL to post via WordPress
		if ( function_exists( 'url_to_postid' ) ) {
			$found_post_id = (int) url_to_postid( $clean_url );
			if ( $found_post_id > 0 ) {
				$found_post = get_post( $found_post_id );
				if ( $found_post instanceof \WP_Post ) {
					return $this->purge_by_post( $found_post, $page, $locale, $clean_url );
				}
			}
		}

		// 5. Try resolving page by path
		if ( function_exists( 'get_page_by_path' ) ) {
			$raw_path = (string) wp_parse_url( $clean_url, PHP_URL_PATH );
			$rel_path = trim( $raw_path, '/' );
			if ( '' !== $rel_path ) {
				$page_post = get_page_by_path( $rel_path );
				if ( $page_post instanceof \WP_Post ) {
					return $this->purge_by_post( $page_post, $page, $locale, $clean_url );
				}
				$slug_part = basename( $rel_path );
				if ( $slug_part !== $rel_path ) {
					$page_post = get_page_by_path( $slug_part );
					if ( $page_post instanceof \WP_Post ) {
						return $this->purge_by_post( $page_post, $page, $locale, $clean_url );
					}
				}
			}
		}

		// 6. Try resolving homepage
		if ( function_exists( 'home_url' ) ) {
			$home_url   = home_url( '/' );
			$clean_home = rtrim( $home_url, '/' );
			$check_url  = rtrim( $clean_url, '/' );
			if ( $clean_home === $check_url || '' === $clean_url || '/' === $clean_url ) {
				if ( function_exists( 'get_option' ) && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) > 0 ) {
					$front_post = get_post( (int) get_option( 'page_on_front' ) );
					if ( $front_post instanceof \WP_Post ) {
						return $this->purge_by_post( $front_post, $page, $locale, $clean_url );
					}
				}
				$home_context = Archive_Context::create_home_context( $clean_url );
				return $this->purge_by_archive( $home_context, $page, $locale, $clean_url );
			}
		}

		// 7. Generic URL / custom route multi-context deletion
		$generation = $this->get_generation_number();
		$locales    = array();
		if ( ! empty( $locale ) ) {
			$locales[] = (string) $locale;
		}
		if ( function_exists( 'get_locale' ) ) {
			$locales[] = (string) get_locale();
		}
		$locales[] = 'en_US';
		$locales   = array_values( array_unique( array_filter( $locales ) ) );

		$possible_contexts = array( 'singular', 'archive', 'home', 'post_type_archive', 'taxonomy', 'generic_url' );
		if ( ! empty( $context_type ) ) {
			array_unshift( $possible_contexts, $context_type );
		}
		$possible_contexts = array_values( array_unique( $possible_contexts ) );

		$rules_candidates = array(
			$rules,
			new Extraction_Rules( '', array(), 'default' ),
			null,
		);

		$keys = array();
		foreach ( $possible_contexts as $cand_ctx ) {
			foreach ( $locales as $cand_locale ) {
				foreach ( $rules_candidates as $cand_rules ) {
					$keys[] = $this->key_builder->build_key(
						$cand_ctx,
						$subject,
						$clean_url,
						$page,
						$cand_locale,
						$generation,
						$this->settings->get_all(),
						$cand_rules
					);
				}
			}
		}

		$keys_unique  = array_unique( array_filter( $keys ) );
		$purged_count = 0;

		foreach ( $keys_unique as $k ) {
			$existing = $this->store->get( $k );
			$deleted  = $this->store->delete( $k );
			if ( $deleted || $existing instanceof Markdown_Cache_Entry ) {
				++$purged_count;
			}
		}

		$status     = $purged_count > 0 ? 'success' : 'not_found';
		$target_ctx = ! empty( $context_type ) ? $context_type : 'singular';

		if ( function_exists( 'do_action' ) ) {
			do_action(
				'ai_markdown_generator_cache_purged',
				array(
					'purge_type'  => 'single',
					'target_type' => $target_ctx,
					'target_id'   => 0,
					'target_url'  => $clean_url,
					'status'      => $status,
					'keys_purged' => $purged_count,
					'timestamp'   => time(),
					'user_id'     => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				)
			);
		}

		return array(
			'success'      => ( $purged_count > 0 ),
			'keys_purged'  => $purged_count,
			'target_url'   => $clean_url,
			'context_type' => $target_ctx,
			'target_id'    => 0,
			'target_title' => $clean_url,
			'status'       => $status,
		);
	}

	/**
	 * Purge cache for a specific URL or context (backward compatibility).
	 *
	 * @param string $url          Canonical URL.
	 * @param string $context_type Context type ('singular', 'home', 'post_type_archive', 'taxonomy', 'generic_url').
	 * @param mixed  $subject      Subject instance or null.
	 * @return bool True on success, false on failure.
	 */
	public function purge_url( $url, $context_type = 'singular', $subject = null ) {
		$res = $this->purge_by_url( $url, $context_type, $subject );
		return ! empty( $res['success'] );
	}
}
