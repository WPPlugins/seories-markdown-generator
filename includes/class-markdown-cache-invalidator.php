<?php
/**
 * Markdown Cache Invalidator class.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Markdown_Cache_Invalidator
 *
 * Hooks into WordPress events to invalidate cache (increment generation version) when content/settings change.
 */
class Markdown_Cache_Invalidator {

	/**
	 * Cache service instance.
	 *
	 * @var Markdown_Cache
	 */
	protected $cache;

	/**
	 * Constructor.
	 *
	 * @param Markdown_Cache $cache Cache instance.
	 */
	public function __construct( Markdown_Cache $cache ) {
		$this->cache = $cache;
	}

	/**
	 * Register invalidation action hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// 1. Post/Content changes
		add_action( 'save_post', array( $this, 'handle_save_post' ), 10, 3 );
		add_action( 'transition_post_status', array( $this, 'handle_post_status_transition' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'trigger_invalidation' ) );
		add_action( 'wp_trash_post', array( $this, 'trigger_invalidation' ) );
		add_action( 'clean_post_cache', array( $this, 'trigger_invalidation' ) );

		// 2. Comment changes
		add_action( 'comment_post', array( $this, 'handle_comment_post' ), 10, 3 );
		add_action( 'edit_comment', array( $this, 'trigger_invalidation' ) );
		add_action( 'transition_comment_status', array( $this, 'handle_comment_status_transition' ), 10, 3 );
		add_action( 'deleted_comment', array( $this, 'trigger_invalidation' ) );
		add_action( 'trash_comment', array( $this, 'trigger_invalidation' ) );

		// 3. Taxonomy/Term changes
		add_action( 'create_term', array( $this, 'trigger_invalidation' ) );
		add_action( 'edit_term', array( $this, 'trigger_invalidation' ) );
		add_action( 'delete_term', array( $this, 'trigger_invalidation' ) );
		add_action( 'set_object_terms', array( $this, 'trigger_invalidation' ) );

		// 4. Site appearance/Menu/Widget/Theme changes
		add_action( 'switch_theme', array( $this, 'trigger_invalidation' ) );
		add_action( 'wp_update_nav_menu', array( $this, 'trigger_invalidation' ) );
		add_action( 'customize_save_after', array( $this, 'trigger_invalidation' ) );

		// 5. Option updates (general settings, widget settings, theme mods)
		add_action( 'updated_option', array( $this, 'handle_option_update' ), 10, 3 );
		add_action( 'added_option', array( $this, 'handle_option_add' ), 10, 2 );
		add_action( 'deleted_option', array( $this, 'handle_option_delete' ), 10, 1 );

		// 6. Custom developer purges
		add_action( 'ai_markdown_generator_invalidate_cache', array( $this, 'trigger_invalidation' ) );
	}

	/**
	 * Generic cache invalidator trigger.
	 *
	 * @return void
	 */
	public function trigger_invalidation() {
		$this->cache->bump_generation();
	}

	/**
	 * Invalidate cache when post is saved/updated.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether this is an update.
	 * @return void
	 */
	public function handle_save_post( $post_id, $post, $update ) {
		// Avoid invalidating on autosaves or revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( 'revision' === $post->post_type ) {
			return;
		}

		// Only invalidate for published posts to prevent draft changes from flushing cache.
		if ( 'publish' === $post->post_status ) {
			$this->trigger_invalidation();
		}
	}

	/**
	 * Invalidate cache when post transitions status.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Old post status.
	 * @param \WP_Post $post       Post object.
	 * @return void
	 */
	public function handle_post_status_transition( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status ) {
			return;
		}

		// If transitioning to or from 'publish', invalidate.
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			$this->trigger_invalidation();
		}
	}

	/**
	 * Invalidate cache on new comment approval.
	 *
	 * @param int   $comment_id       Comment ID.
	 * @param mixed $comment_approved Approve status (1, 0, 'spam').
	 * @param array $commentdata      Comment data array.
	 * @return void
	 */
	public function handle_comment_post( $comment_id, $comment_approved, $commentdata ) {
		if ( 1 === $comment_approved || '1' === $comment_approved || 'approve' === $comment_approved ) {
			$this->trigger_invalidation();
		}
	}

	/**
	 * Invalidate cache when comment transitions status.
	 *
	 * @param string $new_status New comment status.
	 * @param string $old_status Old comment status.
	 * @param mixed  $comment    Comment object or array.
	 * @return void
	 */
	public function handle_comment_status_transition( $new_status, $old_status, $comment ) {
		if ( $new_status === $old_status ) {
			return;
		}

		// Invalidate if either status is approved.
		if ( 'approved' === $new_status || 'approved' === $old_status || '1' === $new_status || '1' === $old_status ) {
			$this->trigger_invalidation();
		}
	}

	/**
	 * Invalidate cache on output-affecting option changes.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Old option value.
	 * @param mixed  $value     New option value.
	 * @return void
	 */
	public function handle_option_update( $option, $old_value, $value ) {
		if ( $old_value === $value ) {
			return;
		}

		if ( $this->is_option_affecting( $option ) ) {
			$this->trigger_invalidation();
		}
	}

	/**
	 * Invalidate cache when option is added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return void
	 */
	public function handle_option_add( $option, $value ) {
		if ( $this->is_option_affecting( $option ) ) {
			$this->trigger_invalidation();
		}
	}

	/**
	 * Invalidate cache when option is deleted.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	public function handle_option_delete( $option ) {
		if ( $this->is_option_affecting( $option ) ) {
			$this->trigger_invalidation();
		}
	}

	/**
	 * Check if an option name affects frontend output.
	 *
	 * @param string $option Option name.
	 * @return bool True if output-affecting, false otherwise.
	 */
	protected function is_option_affecting( $option ) {
		// Prevent infinite loop on generation updates.
		if ( 'ai_markdown_cache_generation' === $option ) {
			return false;
		}

		$exact_options = array(
			'blogname',
			'blogdescription',
			'show_on_front',
			'page_on_front',
			'page_for_posts',
			'permalink_structure',
			'WPLANG',
			'sidebars_widgets',
			Settings::OPTION_KEY,
		);

		if ( in_array( $option, $exact_options, true ) ) {
			return true;
		}

		// Check prefix matches.
		$prefixes = array(
			'widget_',
			'theme_mods_',
		);

		foreach ( $prefixes as $prefix ) {
			if ( 0 === strpos( $option, $prefix ) ) {
				return true;
			}
		}

		return false;
	}
}
