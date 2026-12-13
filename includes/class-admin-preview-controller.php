<?php
/**
 * Admin Preview Controller service.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin_Preview_Controller
 *
 * Provides a secure WordPress Admin preview screen and Markdown download endpoint
 * accessible strictly to authorized users with edit privileges.
 */
class Admin_Preview_Controller {

	/**
	 * Markdown Renderer instance.
	 *
	 * @var Markdown_Renderer
	 */
	protected $renderer;

	/**
	 * Rendered Content Extractor instance.
	 *
	 * @var Rendered_Content_Extractor
	 */
	protected $extractor;

	/**
	 * Content Parser instance.
	 *
	 * @var Content_Parser
	 */
	protected $parser;

	/**
	 * Frontmatter Generator instance.
	 *
	 * @var Frontmatter_Generator
	 */
	protected $frontmatter_generator;

	/**
	 * Source Fetcher instance.
	 *
	 * @var Source_Fetcher
	 */
	protected $fetcher;

	/**
	 * Extraction Rules Repository instance.
	 *
	 * @var Extraction_Rules_Repository
	 */
	protected $rules_repository;

	/**
	 * Selector Validator instance.
	 *
	 * @var Selector_Validator
	 */
	protected $validator;

	/**
	 * Constructor.
	 *
	 * @param Markdown_Renderer                $renderer              Markdown Renderer.
	 * @param Rendered_Content_Extractor       $extractor             Rendered Content Extractor.
	 * @param Content_Parser                   $parser                Content Parser.
	 * @param Frontmatter_Generator            $frontmatter_generator Frontmatter Generator.
	 * @param Source_Fetcher                   $fetcher               Source Fetcher.
	 * @param Extraction_Rules_Repository|null $rules_repository      Extraction Rules Repository.
	 * @param Selector_Validator|null          $validator             Selector Validator.
	 */
	public function __construct(
		Markdown_Renderer $renderer,
		Rendered_Content_Extractor $extractor,
		Content_Parser $parser,
		Frontmatter_Generator $frontmatter_generator,
		Source_Fetcher $fetcher,
		Extraction_Rules_Repository $rules_repository = null,
		Selector_Validator $validator = null
	) {
		$this->renderer              = $renderer;
		$this->extractor             = $extractor;
		$this->parser                = $parser;
		$this->frontmatter_generator = $frontmatter_generator;
		$this->fetcher               = $fetcher;
		$this->rules_repository      = $rules_repository ? $rules_repository : new Extraction_Rules_Repository();
		$this->validator             = $validator ? $validator : new Selector_Validator();
	}

	/**
	 * Register WordPress admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post', array( $this, 'handle_save_post' ) );
		add_action( 'admin_post_ai_md_preview', array( $this, 'handle_admin_preview' ) );
		add_action( 'admin_post_ai_md_download', array( $this, 'handle_admin_download' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_meta_box_assets' ) );
	}

	/**
	 * Enqueue styles for the meta box on edit and create post screens for public post types.
	 *
	 * @param string $hook Page hook suffix.
	 * @return void
	 */
	public function enqueue_meta_box_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$current_post_type = $this->get_current_screen_post_type();
		$public_post_types = get_post_types( array( 'public' => true ), 'names' );

		if ( '' === $current_post_type || ! in_array( $current_post_type, $public_post_types, true ) ) {
			return;
		}

		$css_url = function_exists( 'plugins_url' )
			? plugins_url( 'assets/css/admin-meta-box.css', AI_MARKDOWN_GENERATOR_FILE )
			: AI_MARKDOWN_GENERATOR_URL . 'assets/css/admin-meta-box.css';

		$css_path = defined( 'AI_MARKDOWN_GENERATOR_DIR' ) ? AI_MARKDOWN_GENERATOR_DIR . 'assets/css/admin-meta-box.css' : '';
		$css_ver  = ( $css_path && file_exists( $css_path ) ) ? (string) filemtime( $css_path ) : ( defined( 'AI_MARKDOWN_GENERATOR_VERSION' ) ? AI_MARKDOWN_GENERATOR_VERSION : '0.1.0' );

		wp_enqueue_style(
			'ai-markdown-generator-admin-meta-box',
			$css_url,
			array(),
			$css_ver
		);
	}

	/**
	 * Detect current post type on post edit or create screens.
	 *
	 * @return string Post type name or empty string if not determinable.
	 */
	private function get_current_screen_post_type() {
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && ! empty( $screen->post_type ) ) {
				return (string) $screen->post_type;
			}
		}

		if ( ! empty( $GLOBALS['post_type'] ) ) {
			return (string) $GLOBALS['post_type'];
		}

		if ( ! empty( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof \WP_Post && ! empty( $GLOBALS['post']->post_type ) ) {
			return (string) $GLOBALS['post']->post_type;
		}

		return '';
	}

	/**
	 * Register Meta Box on post edit screens.
	 *
	 * @return void
	 */
	public function register_meta_box() {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		foreach ( $post_types as $pt ) {
			add_meta_box(
				'ai_md_preview_box',
				__( 'SEOries Markdown Generator', 'seories-markdown-generator' ),
				array( $this, 'render_meta_box' ),
				$pt,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render edit screen Meta Box HTML.
	 *
	 * @param \WP_Post $post Current post object.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		if ( ! $post instanceof \WP_Post || $post->ID <= 0 ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$nonce       = wp_create_nonce( 'ai_md_preview_' . $post->ID );
		$preview_url = add_query_arg(
			array(
				'action'   => 'ai_md_preview',
				'post_id'  => $post->ID,
				'_wpnonce' => $nonce,
			),
			admin_url( 'admin-post.php' )
		);

		$main_sel   = (string) get_post_meta( $post->ID, Extraction_Rules_Repository::META_MAIN_SELECTOR, true );
		$exclusions = (array) get_post_meta( $post->ID, Extraction_Rules_Repository::META_EXCLUDED_SELECTORS, true );
		$excl_text  = implode( "\n", $exclusions );

		wp_nonce_field( 'ai_md_save_post_meta_' . $post->ID, 'ai_md_post_meta_nonce' );
		?>
		<p class="description">
			<?php esc_html_e( 'Configure custom Markdown output and selector rules for this content.', 'seories-markdown-generator' ); ?>
		</p>
		<p>
			<label for="ai_md_meta_main_selector"><strong><?php esc_html_e( 'Custom Main Content Selector:', 'seories-markdown-generator' ); ?></strong></label><br>
			<input type="text" id="ai_md_meta_main_selector" name="_ai_md_main_selector" class="ai-md-meta-main-selector" value="<?php echo esc_attr( $main_sel ); ?>" placeholder="<?php echo esc_attr( __( 'Example: .post-custom-body', 'seories-markdown-generator' ) ); ?>">
		</p>
		<p>
			<label for="ai_md_meta_excluded_selectors"><strong><?php esc_html_e( 'Excluded Selectors:', 'seories-markdown-generator' ); ?></strong></label><br>
			<textarea id="ai_md_meta_excluded_selectors" name="_ai_md_excluded_selectors" class="ai-md-meta-excluded-selectors" rows="3" placeholder=".advertisement&#10;.custom-cta"><?php echo esc_textarea( $excl_text ); ?></textarea>
		</p>
		<p>
			<a href="<?php echo esc_url( $preview_url ); ?>" class="button button-secondary" target="_blank" rel="noopener"><?php esc_html_e( 'Markdown Preview', 'seories-markdown-generator' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Handle saving per-post extraction rules meta box data.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function handle_save_post( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return;
		}

		// Nonce check.
		$meta_nonce = isset( $_POST['ai_md_post_meta_nonce'] ) ? sanitize_key( wp_unslash( $_POST['ai_md_post_meta_nonce'] ) ) : '';
		if ( '' === $meta_nonce || ! wp_verify_nonce( $meta_nonce, 'ai_md_save_post_meta_' . $post_id ) ) {
			return;
		}

		// Autosave guard.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Revision guard.
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Capability check.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Sanitize and save main selector.
		if ( isset( $_POST['_ai_md_main_selector'] ) ) {
			$raw_main   = sanitize_text_field( wp_unslash( $_POST['_ai_md_main_selector'] ) );
			$clean_main = $this->validator->sanitize_selector( $raw_main );
			if ( '' !== $clean_main ) {
				update_post_meta( $post_id, Extraction_Rules_Repository::META_MAIN_SELECTOR, $clean_main );
			} else {
				delete_post_meta( $post_id, Extraction_Rules_Repository::META_MAIN_SELECTOR );
			}
		}

		// Sanitize and save excluded selectors.
		if ( isset( $_POST['_ai_md_excluded_selectors'] ) ) {
			$raw_exclusions   = sanitize_textarea_field( wp_unslash( $_POST['_ai_md_excluded_selectors'] ) );
			$clean_exclusions = $this->validator->validate_and_sanitize_selector_list( $raw_exclusions );
			if ( ! empty( $clean_exclusions ) ) {
				update_post_meta( $post_id, Extraction_Rules_Repository::META_EXCLUDED_SELECTORS, $clean_exclusions );
			} else {
				delete_post_meta( $post_id, Extraction_Rules_Repository::META_EXCLUDED_SELECTORS );
			}
		}
	}

	/**
	 * Handle admin preview endpoint (`admin_post_ai_md_preview`).
	 *
	 * Supports GET (live saved rules preview) and POST (ad-hoc rules testing without saving).
	 *
	 * @return void
	 */
	public function handle_admin_preview() {
		$nonce = '';
		if ( isset( $_GET['_wpnonce'] ) ) {
			$nonce = sanitize_key( wp_unslash( $_GET['_wpnonce'] ) );
		} elseif ( isset( $_POST['_wpnonce'] ) ) {
			$nonce = sanitize_key( wp_unslash( $_POST['_wpnonce'] ) );
		} elseif ( isset( $_REQUEST['_wpnonce'] ) ) {
			$nonce = sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) );
		}

		$post_id = 0;
		if ( isset( $_GET['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_GET['post_id'] ) );
		} elseif ( isset( $_POST['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_POST['post_id'] ) );
		} elseif ( isset( $_REQUEST['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_REQUEST['post_id'] ) );
		}

		if ( '' === $nonce || 0 === $post_id || ! wp_verify_nonce( $nonce, 'ai_md_preview_' . $post_id ) ) {
			$this->send_403();
			return;
		}

		$post = $this->authorize_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$ad_hoc_rules = null;
		$test_main    = '';
		$test_excl    = '';

		// Check for ad-hoc preview test submission.
		$is_test_preview = isset( $_POST['is_test_preview'] ) ? sanitize_text_field( wp_unslash( $_POST['is_test_preview'] ) ) : '';
		if ( '1' === $is_test_preview ) {
			if ( isset( $_POST['test_main_selector'] ) ) {
				$test_main = sanitize_text_field( wp_unslash( $_POST['test_main_selector'] ) );
			}
			if ( isset( $_POST['test_excluded_selectors'] ) ) {
				$test_excl = sanitize_textarea_field( wp_unslash( $_POST['test_excluded_selectors'] ) );
			}

			$clean_test_main = $this->validator->sanitize_selector( $test_main );
			$clean_test_excl = $this->validator->validate_and_sanitize_selector_list( $test_excl );

			$ad_hoc_rules = new Extraction_Rules(
				'' !== $clean_test_main ? $clean_test_main : null,
				$clean_test_excl,
				'ad_hoc'
			);
		}

		$effective_rules = $this->rules_repository->get_effective_rules_for_post( $post, $ad_hoc_rules );
		$render_result   = $this->generate_markdown_for_post_with_diagnostic( $post, $effective_rules );
		$markdown        = $render_result['markdown'];
		$diagnostic      = $render_result['diagnostic'];

		$permalink    = get_permalink( $post );
		$download_url = add_query_arg(
			array(
				'action'   => 'ai_md_download',
				'post_id'  => $post->ID,
				'_wpnonce' => wp_create_nonce( 'ai_md_preview_' . $post->ID ),
			),
			admin_url( 'admin-post.php' )
		);

		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'Cache-Control: no-store, private' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'X-Content-Type-Options: nosniff' );
		}

		$this->render_preview_html( $post, $markdown, $permalink, $download_url, $diagnostic, $test_main, $test_excl, $effective_rules );
		$this->terminate();
	}

	/**
	 * Handle admin download endpoint (`admin_post_ai_md_download`).
	 *
	 * @return void
	 */
	public function handle_admin_download() {
		$nonce = '';
		if ( isset( $_GET['_wpnonce'] ) ) {
			$nonce = sanitize_key( wp_unslash( $_GET['_wpnonce'] ) );
		} elseif ( isset( $_POST['_wpnonce'] ) ) {
			$nonce = sanitize_key( wp_unslash( $_POST['_wpnonce'] ) );
		} elseif ( isset( $_REQUEST['_wpnonce'] ) ) {
			$nonce = sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) );
		}

		$post_id = 0;
		if ( isset( $_GET['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_GET['post_id'] ) );
		} elseif ( isset( $_POST['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_POST['post_id'] ) );
		} elseif ( isset( $_REQUEST['post_id'] ) ) {
			$post_id = absint( wp_unslash( $_REQUEST['post_id'] ) );
		}

		if ( '' === $nonce || 0 === $post_id || ! wp_verify_nonce( $nonce, 'ai_md_preview_' . $post_id ) ) {
			$this->send_403();
			return;
		}

		$post = $this->authorize_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$effective_rules = $this->rules_repository->get_effective_rules_for_post( $post );
		$render_result   = $this->generate_markdown_for_post_with_diagnostic( $post, $effective_rules );
		$markdown        = $render_result['markdown'];

		$slug     = ! empty( $post->post_name ) ? $post->post_name : 'post-' . $post->ID;
		$filename = sanitize_file_name( $slug ) . '.md';

		$headers = array(
			'Content-Type'           => 'text/markdown; charset=UTF-8',
			'Content-Disposition'    => 'attachment; filename="' . esc_attr( $filename ) . '"',
			'Cache-Control'          => 'no-store, private',
			'X-Robots-Tag'           => 'noindex, nofollow',
			'X-Content-Type-Options' => 'nosniff',
		);

		$this->send_raw_response( $markdown, $headers, 200 );
	}

	/**
	 * Authorize post and user capability or terminate with 403 Forbidden.
	 *
	 * @param int         $post_id Post ID.
	 * @param string|null $nonce   Optional Nonce string. If provided, verifies nonce as well.
	 * @return \WP_Post|null Authorized post object or null if failed.
	 */
	protected function authorize_post( $post_id, $nonce = null ) {
		if ( ! is_user_logged_in() ) {
			$this->send_403();
			return null;
		}

		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			$this->send_403();
			return null;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			$this->send_403();
			return null;
		}

		// Capability check with filter.
		$capability = 'edit_post';
		if ( function_exists( 'apply_filters' ) ) {
			$capability = (string) apply_filters( 'ai_markdown_generator_admin_preview_capability', $capability, $post_id );
		}

		if ( ! current_user_can( $capability, $post_id ) ) {
			$this->send_403();
			return null;
		}

		if ( null !== $nonce ) {
			$clean_nonce = sanitize_key( (string) $nonce );
			if ( '' === $clean_nonce || ! wp_verify_nonce( $clean_nonce, 'ai_md_preview_' . $post_id ) ) {
				$this->send_403();
				return null;
			}
		}

		return $post;
	}

	/**
	 * Backward compatibility alias for authorize_or_fail.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $nonce   Nonce string.
	 * @return \WP_Post|null Authorized post object.
	 */
	protected function authorize_or_fail( $post_id, $nonce ) {
		return $this->authorize_post( $post_id, $nonce );
	}

	/**
	 * Generate Markdown content for a post with extraction diagnostics.
	 *
	 * @param \WP_Post              $post  Post object.
	 * @param Extraction_Rules|null $rules Extraction rules.
	 * @return array Array with 'markdown' (string) and 'diagnostic' (Extraction_Diagnostic).
	 */
	protected function generate_markdown_for_post_with_diagnostic( $post, Extraction_Rules $rules = null ) {
		if ( ! $post instanceof \WP_Post ) {
			return array(
				'markdown'   => '',
				'diagnostic' => new Extraction_Diagnostic(),
			);
		}

		try {
			$permalink = get_permalink( $post );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$source_response = $this->fetcher->fetch( $permalink );
				if ( 200 === $source_response->get_status_code() ) {
					return $this->renderer->render_with_diagnostic( $post, $source_response->get_body(), $rules );
				}
			}
		} catch ( \Throwable $e ) {
			// Fall back to direct rendering if loopback fetch fails in local / admin context.
		}

		// Fallback rendering directly from post content.
		try {
			$frontmatter = $this->frontmatter_generator->generate( $post );
			$parsed_body = $this->parser->parse( $post->post_content );
			$fallback_md = rtrim( $frontmatter ) . "\n\n" . $parsed_body;
			return array(
				'markdown'   => $fallback_md,
				'diagnostic' => new Extraction_Diagnostic( 0, 0, array(), true, array( __( 'Canonical HTML could not be fetched; parsed raw post_content directly.', 'seories-markdown-generator' ) ), 'fallback' ),
			);
		} catch ( \Throwable $e ) {
			return array(
				'markdown'   => '',
				'diagnostic' => new Extraction_Diagnostic(),
			);
		}
	}

	/**
	 * Generate Markdown content for a post safely (legacy backward compatibility).
	 *
	 * @param \WP_Post $post Post object.
	 * @return string Markdown content.
	 */
	protected function generate_markdown_for_post( $post ) {
		$result = $this->generate_markdown_for_post_with_diagnostic( $post );
		return $result['markdown'];
	}

	/**
	 * Render HTML preview page.
	 *
	 * @param \WP_Post                   $post            Post object.
	 * @param string                     $markdown        Markdown content.
	 * @param string                     $permalink       Canonical URL.
	 * @param string                     $download_url    Download URL.
	 * @param Extraction_Diagnostic|null $diagnostic      Extraction diagnostic instance.
	 * @param string                     $test_main       Ad-hoc test main selector.
	 * @param string                     $test_excl       Ad-hoc test excluded selectors.
	 * @param Extraction_Rules|null      $effective_rules Effective applied rules.
	 * @return void
	 */
	protected function render_preview_html(
		\WP_Post $post,
		$markdown,
		$permalink,
		$download_url,
		Extraction_Diagnostic $diagnostic = null,
		$test_main = '',
		$test_excl = '',
		Extraction_Rules $effective_rules = null
	) {
		$title      = get_the_title( $post );
		$post_type  = $post->post_type;
		$is_empty   = ( '' === trim( $markdown ) );
		$nonce      = wp_create_nonce( 'ai_md_preview_' . $post->ID );
		$diagnostic = $diagnostic ? $diagnostic : new Extraction_Diagnostic();

		$css_url = function_exists( 'plugins_url' )
			? plugins_url( 'assets/css/admin-preview.css', AI_MARKDOWN_GENERATOR_FILE )
			: AI_MARKDOWN_GENERATOR_URL . 'assets/css/admin-preview.css';

		$css_path = defined( 'AI_MARKDOWN_GENERATOR_DIR' ) ? AI_MARKDOWN_GENERATOR_DIR . 'assets/css/admin-preview.css' : '';
		$css_ver  = ( $css_path && file_exists( $css_path ) ) ? (string) filemtime( $css_path ) : ( defined( 'AI_MARKDOWN_GENERATOR_VERSION' ) ? AI_MARKDOWN_GENERATOR_VERSION : '0.1.0' );

		wp_enqueue_style(
			'ai-markdown-generator-admin-preview',
			$css_url,
			array(),
			$css_ver
		);
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php /* translators: %s: post title */ echo esc_html( sprintf( __( 'Markdown Preview - %s', 'seories-markdown-generator' ), $title ) ); ?></title>
			<?php wp_print_styles( array( 'ai-markdown-generator-admin-preview' ) ); ?>
		</head>
		<body>
			<div class="preview-container">
				<div class="header">
					<h1><?php /* translators: %s: post title */ echo esc_html( sprintf( __( 'Markdown Preview: %s', 'seories-markdown-generator' ), $title ) ); ?></h1>
					<div class="meta-info">
						<span class="badge"><?php echo esc_html( $post_type ); ?></span> |
						<strong>Canonical URL:</strong> <a href="<?php echo esc_url( $permalink ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $permalink ); ?></a>
					</div>
				</div>

				<div class="test-rules-panel">
					<h3 class="test-rules-heading"><?php esc_html_e( 'Test Output Rules Without Saving (Ad-hoc Testing)', 'seories-markdown-generator' ); ?></h3>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="ai_md_preview">
						<input type="hidden" name="post_id" value="<?php echo esc_attr( $post->ID ); ?>">
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
						<input type="hidden" name="is_test_preview" value="1">

						<div class="test-rules-row">
							<div class="test-rules-col-main">
								<label for="test_main_selector"><strong><?php esc_html_e( 'Test Main Content Selector:', 'seories-markdown-generator' ); ?></strong></label><br>
								<input type="text" id="test_main_selector" name="test_main_selector" class="test-rules-input" value="<?php echo esc_attr( $test_main ); ?>" placeholder="<?php echo esc_attr( __( 'Example: article.post or .entry-content', 'seories-markdown-generator' ) ); ?>">
							</div>
							<div class="test-rules-col-excluded">
								<label for="test_excluded_selectors"><strong><?php esc_html_e( 'Test Excluded Selectors (One per line):', 'seories-markdown-generator' ); ?></strong></label><br>
								<textarea id="test_excluded_selectors" name="test_excluded_selectors" class="test-rules-textarea" rows="2" placeholder=".sidebar, .ad-banner, .social-share"><?php echo esc_textarea( $test_excl ); ?></textarea>
							</div>
						</div>

						<div>
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Update Preview', 'seories-markdown-generator' ); ?></button>
							<a href="
							<?php
							echo esc_url(
								add_query_arg(
									array(
										'action'   => 'ai_md_preview',
										'post_id'  => $post->ID,
										'_wpnonce' => $nonce,
									),
									admin_url( 'admin-post.php' )
								)
							);
							?>
										" class="button button-secondary button-reset"><?php esc_html_e( 'Reset to Saved Rules', 'seories-markdown-generator' ); ?></a>
						</div>
					</form>
				</div>

				<div class="diagnostic-panel <?php echo $diagnostic->is_fallback_used() ? 'has-fallback' : ''; ?>">
					<div class="diagnostic-metric">
						<strong><?php esc_html_e( 'Active Root Selector:', 'seories-markdown-generator' ); ?></strong>
						<code><?php echo esc_html( $diagnostic->get_root_selector_used() ); ?></code>
					</div>
					<div class="diagnostic-metric">
						<strong><?php esc_html_e( 'Applied Selectors:', 'seories-markdown-generator' ); ?></strong>
						<span class="badge badge-info"><?php echo esc_html( (string) $diagnostic->get_applied_selectors_count() ); ?></span>
					</div>
					<div class="diagnostic-metric">
						<strong><?php esc_html_e( 'Matched Elements:', 'seories-markdown-generator' ); ?></strong>
						<span class="badge badge-success"><?php echo esc_html( (string) $diagnostic->get_matched_elements_count() ); ?></span>
					</div>
					<?php if ( $diagnostic->is_fallback_used() ) : ?>
						<div class="diagnostic-metric">
							<span class="badge badge-warning"><?php esc_html_e( 'Fail-Safe Fallback Active', 'seories-markdown-generator' ); ?></span>
						</div>
					<?php endif; ?>

					<?php if ( $diagnostic->has_warnings() ) : ?>
						<div class="diagnostic-warnings">
							<?php foreach ( $diagnostic->get_warnings() as $warning ) : ?>
								<div class="warning-item"><?php echo esc_html( $warning ); ?></div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( $is_empty ) : ?>
					<div class="empty-notice">
						<strong><?php esc_html_e( 'Error:', 'seories-markdown-generator' ); ?></strong>
						<?php esc_html_e( 'Markdown content could not be generated or returned empty.', 'seories-markdown-generator' ); ?>
					</div>
				<?php else : ?>
					<div class="actions">
						<button type="button" id="copy-btn" class="button button-secondary"><?php esc_html_e( 'Copy to Clipboard', 'seories-markdown-generator' ); ?></button>
						<a href="<?php echo esc_url( $download_url ); ?>" class="button"><?php esc_html_e( 'Download as .md File', 'seories-markdown-generator' ); ?></a>
						<span id="copy-status" class="copy-status" aria-live="polite" data-success-text="<?php esc_attr_e( 'Copied to clipboard.', 'seories-markdown-generator' ); ?>" data-error-text="<?php esc_attr_e( 'Automatic copy failed. You can select the text and use Ctrl+C.', 'seories-markdown-generator' ); ?>"></span>
					</div>
					<textarea id="markdown-content" readonly><?php echo esc_textarea( $markdown ); ?></textarea>
					<?php
					$script_url = function_exists( 'plugins_url' )
						? plugins_url( 'assets/js/admin-preview.js', AI_MARKDOWN_GENERATOR_FILE )
						: AI_MARKDOWN_GENERATOR_URL . 'assets/js/admin-preview.js';
					wp_enqueue_script(
						'ai-markdown-generator-admin-preview',
						$script_url,
						array(),
						AI_MARKDOWN_GENERATOR_VERSION,
						true
					);
					wp_print_scripts( array( 'ai-markdown-generator-admin-preview' ) );
					?>
				<?php endif; ?>
			</div>
		</body>
		</html>
		<?php
	}

	/**
	 * Send 403 Forbidden and exit.
	 *
	 * @return void
	 */
	protected function send_403() {
		$headers = array(
			'Content-Type'           => 'text/plain; charset=UTF-8',
			'Cache-Control'          => 'no-store, private',
			'X-Robots-Tag'           => 'noindex, nofollow',
			'X-Content-Type-Options' => 'nosniff',
		);
		$this->send_raw_response( 'Forbidden', $headers, 403 );
	}

	/**
	 * Clean any active cleanable output buffers to prevent external minifiers or plugins from corrupting the raw response.
	 *
	 * @return void
	 */
	protected function clean_output_buffers() {
		if ( ( defined( 'AI_MARKDOWN_GENERATOR_TESTS' ) && AI_MARKDOWN_GENERATOR_TESTS ) || defined( 'PHPUNIT_COMPOSER_INSTALL' ) || defined( '__PHPUNIT_PHAR__' ) ) {
			return;
		}

		while ( ob_get_level() > 0 ) {
			$level = ob_get_level();
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe suppression for non-removable or closed output buffers.
			if ( ! @ob_end_clean() ) {
				break;
			}
			if ( ob_get_level() === $level ) {
				break;
			}
		}
	}

	/**
	 * Send raw response safely, clearing output buffers and sending headers before echoing content.
	 *
	 * @param string $body    Response body string.
	 * @param array  $headers Associative array of header name => header value.
	 * @param int    $status  HTTP status code (default 200).
	 * @return void
	 */
	protected function send_raw_response( $body, array $headers = array(), $status = 200 ) {
		$this->clean_output_buffers();

		$output = is_string( $body ) ? Markdown_Renderer::prepare_download( $body ) : '';

		if ( ! $this->headers_sent() ) {
			status_header( $status );

			foreach ( $headers as $name => $value ) {
				if ( '' !== $value && null !== $value ) {
					$this->send_header( $name . ': ' . $value );
				}
			}

			if ( '' !== $output && ! isset( $headers['Content-Length'] ) ) {
				$this->send_header( 'Content-Length: ' . strlen( $output ) );
			}

			if ( ! isset( $headers['X-Accel-Buffering'] ) ) {
				$this->send_header( 'X-Accel-Buffering: no' );
			}
		}

		if ( '' !== $output ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Prepared UTF-8 Markdown bytes, not HTML.
			echo $output;
		}

		if ( function_exists( 'flush' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Safe flush for output stream transmission.
			@flush();
		}

		$this->terminate();
	}

	/**
	 * Check if HTTP headers have already been sent.
	 * Isolated to allow overriding in unit tests.
	 *
	 * @return bool True if headers were sent, false otherwise.
	 */
	protected function headers_sent() {
		return headers_sent();
	}

	/**
	 * Send HTTP header.
	 * Isolated to allow overriding and recording in unit tests.
	 *
	 * @param string $header  Header string.
	 * @param bool   $replace Whether to replace previously sent header.
	 * @return void
	 */
	protected function send_header( $header, $replace = true ) {
		header( $header, $replace );
	}

	/**
	 * Terminate execution (isolated for testing).
	 *
	 * @return void
	 */
	protected function terminate() {
		exit;
	}
}
