<?php
/**
 * Admin Settings Controller.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin_Settings_Controller
 *
 * Integrates with WordPress Settings API to provide configuration management.
 */
class Admin_Settings_Controller {

	/**
	 * Settings service instance.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * AI bot registry instance.
	 *
	 * @var AI_Bot_Registry
	 */
	protected $ai_bot_registry;

	/**
	 * Content type registry instance.
	 *
	 * @var Content_Type_Registry
	 */
	protected $content_type_registry;

	/**
	 * Constructor.
	 *
	 * @param Settings              $settings              Settings service.
	 * @param AI_Bot_Registry       $ai_bot_registry       AI Bot Registry.
	 * @param Content_Type_Registry $content_type_registry Content Type Registry.
	 */
	public function __construct(
		Settings $settings,
		AI_Bot_Registry $ai_bot_registry,
		Content_Type_Registry $content_type_registry
	) {
		$this->settings              = $settings;
		$this->ai_bot_registry       = $ai_bot_registry;
		$this->content_type_registry = $content_type_registry;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_ai_md_reset_settings', array( $this, 'handle_reset_settings' ) );
		add_action( 'admin_post_ai_md_clear_cache', array( $this, 'handle_clear_cache' ) );
	}

	/**
	 * Enqueue admin scripts and styles on the plugin settings screen only.
	 *
	 * @param string $hook Page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_ai-markdown-generator' !== $hook ) {
			return;
		}

		$css_url = function_exists( 'plugins_url' )
			? plugins_url( 'assets/css/admin-settings.css', AI_MARKDOWN_GENERATOR_FILE )
			: AI_MARKDOWN_GENERATOR_URL . 'assets/css/admin-settings.css';

		$js_url = function_exists( 'plugins_url' )
			? plugins_url( 'assets/js/admin-settings.js', AI_MARKDOWN_GENERATOR_FILE )
			: AI_MARKDOWN_GENERATOR_URL . 'assets/js/admin-settings.js';

		$css_path = defined( 'AI_MARKDOWN_GENERATOR_DIR' ) ? AI_MARKDOWN_GENERATOR_DIR . 'assets/css/admin-settings.css' : '';
		$css_ver  = ( $css_path && file_exists( $css_path ) ) ? (string) filemtime( $css_path ) : ( defined( 'AI_MARKDOWN_GENERATOR_VERSION' ) ? AI_MARKDOWN_GENERATOR_VERSION : '0.1.0' );

		$js_path = defined( 'AI_MARKDOWN_GENERATOR_DIR' ) ? AI_MARKDOWN_GENERATOR_DIR . 'assets/js/admin-settings.js' : '';
		$js_ver  = ( $js_path && file_exists( $js_path ) ) ? (string) filemtime( $js_path ) : ( defined( 'AI_MARKDOWN_GENERATOR_VERSION' ) ? AI_MARKDOWN_GENERATOR_VERSION : '0.1.0' );

		wp_enqueue_style(
			'ai-markdown-generator-admin-settings',
			$css_url,
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'ai-markdown-generator-admin-settings',
			$js_url,
			array(),
			$js_ver,
			true
		);
	}

	/**
	 * Register settings, sections, and fields via WordPress Settings API.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'ai_markdown_generator_settings_group',
			Settings::OPTION_KEY,
			array(
				'sanitize_callback' => array( $this->settings, 'sanitize' ),
			)
		);

		// Section 1: General Settings.
		add_settings_section(
			'ai_md_general_section',
			__( 'General Settings', 'seories-markdown-generator' ),
			array( $this, 'render_general_section_intro' ),
			'ai-markdown-generator'
		);

		add_settings_field(
			'enable_accept_negotiation',
			__( 'Markdown Delivery via Accept Header', 'seories-markdown-generator' ),
			array( $this, 'render_field_accept_negotiation' ),
			'ai-markdown-generator',
			'ai_md_general_section'
		);

		add_settings_field(
			'enable_ai_bot_delivery',
			__( 'Automatic AI Bot Delivery', 'seories-markdown-generator' ),
			array( $this, 'render_field_ai_bot_delivery' ),
			'ai-markdown-generator',
			'ai_md_general_section'
		);

		// Section 2: AI Bot Selection.
		add_settings_section(
			'ai_md_ai_bots_section',
			__( 'AI Bot Selection', 'seories-markdown-generator' ),
			array( $this, 'render_ai_bots_section_intro' ),
			'ai-markdown-generator'
		);

		add_settings_field(
			'allowed_ai_bots_search_user',
			__( 'Search Indexer and User Request Bots', 'seories-markdown-generator' ),
			array( $this, 'render_field_search_user_bots' ),
			'ai-markdown-generator',
			'ai_md_ai_bots_section'
		);

		add_settings_field(
			'allowed_ai_bots_training',
			__( 'Model Training Bots', 'seories-markdown-generator' ),
			array( $this, 'render_field_training_bots' ),
			'ai-markdown-generator',
			'ai_md_ai_bots_section'
		);

		// Section 3: Content & Archive Scoping.
		add_settings_section(
			'ai_md_content_scope_section',
			__( 'Markdown Content Scope', 'seories-markdown-generator' ),
			array( $this, 'render_content_scope_section_intro' ),
			'ai-markdown-generator'
		);

		add_settings_field(
			'allowed_post_types',
			__( 'Singular Post Types', 'seories-markdown-generator' ),
			array( $this, 'render_field_post_types' ),
			'ai-markdown-generator',
			'ai_md_content_scope_section'
		);

		add_settings_field(
			'archive_scopes',
			__( 'General and Archive Scope', 'seories-markdown-generator' ),
			array( $this, 'render_field_archive_scopes' ),
			'ai-markdown-generator',
			'ai_md_content_scope_section'
		);

		// Section 4: Output Rules & Selector Management.
		add_settings_section(
			'ai_md_output_rules_section',
			__( 'Markdown Output Rules & Selector Management', 'seories-markdown-generator' ),
			array( $this, 'render_output_rules_section_intro' ),
			'ai-markdown-generator'
		);

		add_settings_field(
			'global_output_rules',
			__( 'Global Rules (All Content)', 'seories-markdown-generator' ),
			array( $this, 'render_field_global_output_rules' ),
			'ai-markdown-generator',
			'ai_md_output_rules_section'
		);

		add_settings_field(
			'post_type_output_rules',
			__( 'Post Type Rules (CPT)', 'seories-markdown-generator' ),
			array( $this, 'render_field_post_type_output_rules' ),
			'ai-markdown-generator',
			'ai_md_output_rules_section'
		);

		add_settings_field(
			'archive_output_rules',
			__( 'Archive Context Rules', 'seories-markdown-generator' ),
			array( $this, 'render_field_archive_output_rules' ),
			'ai-markdown-generator',
			'ai_md_output_rules_section'
		);

		// Section 5: Cache & Performance.
		add_settings_section(
			'ai_md_cache_section',
			__( 'Cache & Performance Settings', 'seories-markdown-generator' ),
			array( $this, 'render_cache_section_intro' ),
			'ai-markdown-generator'
		);

		add_settings_field(
			'enable_cache',
			__( 'Markdown Caching', 'seories-markdown-generator' ),
			array( $this, 'render_field_enable_cache' ),
			'ai-markdown-generator',
			'ai_md_cache_section'
		);

		add_settings_field(
			'cache_ttl',
			__( 'Cache Lifetime (TTL)', 'seories-markdown-generator' ),
			array( $this, 'render_field_cache_ttl' ),
			'ai-markdown-generator',
			'ai_md_cache_section'
		);
	}

	/**
	 * Register options submenu page under Settings.
	 *
	 * @return void
	 */
	public function register_menu_page() {
		add_options_page(
			__( 'SEOries Markdown Generator', 'seories-markdown-generator' ),
			__( 'SEOries Markdown Generator', 'seories-markdown-generator' ),
			'manage_options',
			'ai-markdown-generator',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Render settings page wrapper.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'seories-markdown-generator' ) );
		}

		$reset_notice = isset( $_GET['settings-reset'] ) && '1' === $_GET['settings-reset']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cache_notice = isset( $_GET['cache-cleared'] ) && '1' === $_GET['cache-cleared']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Status Metrics Data.
		$accept_enabled     = $this->settings->is_accept_negotiation_enabled();
		$bot_enabled        = $this->settings->is_ai_bot_delivery_enabled();
		$bot_count          = count( $this->settings->get_allowed_ai_bots() );
		$post_types_count   = count( $this->settings->get_allowed_post_types() );
		$archive_scopes_cnt = ( $this->settings->is_home_enabled() ? 1 : 0 )
			+ ( $this->settings->is_cpt_archives_enabled() ? 1 : 0 )
			+ ( $this->settings->is_category_archives_enabled() ? 1 : 0 )
			+ ( $this->settings->is_tag_archives_enabled() ? 1 : 0 )
			+ ( $this->settings->is_taxonomy_archives_enabled() ? 1 : 0 );

		$cache_enabled = (bool) $this->settings->get( 'enable_cache', true );
		$store         = new Markdown_Cache_Store();
		$backend_name  = $store->use_object_cache() ? 'Object Cache' : 'Transients API';
		$ttl_secs      = (int) $this->settings->get( 'cache_ttl', 3600 );
		/* translators: %d: Cache TTL duration number */
		$ttl_human = ( $ttl_secs >= 3600 ) ? sprintf( __( '%d Hours', 'seories-markdown-generator' ), round( $ttl_secs / 3600 ) ) : sprintf( __( '%d Minutes', 'seories-markdown-generator' ), round( $ttl_secs / 60 ) );
		?>
		<div class="wrap ai-md-wrap">
			<h1 class="wp-heading-inline screen-reader-text"><?php esc_html_e( 'SEOries Markdown Generator Settings', 'seories-markdown-generator' ); ?></h1>
			<hr class="wp-header-end">

			<?php
			if ( function_exists( 'settings_errors' ) ) {
				settings_errors();
			}

			if ( $reset_notice ) :
				?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings successfully restored to defaults.', 'seories-markdown-generator' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $cache_notice ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Markdown cache cleared successfully.', 'seories-markdown-generator' ); ?></p>
				</div>
			<?php endif; ?>

			<!-- Header Banner -->
			<div class="ai-md-header">
				<div class="ai-md-header-title">
					<div class="ai-md-icon-badge" aria-hidden="true">
						<?php
						$icon_url = function_exists( 'plugins_url' )
							? plugins_url( 'assets/images/icon.svg', AI_MARKDOWN_GENERATOR_FILE )
							: AI_MARKDOWN_GENERATOR_URL . 'assets/images/icon.svg';
						?>
						<img src="<?php echo esc_url( $icon_url ); ?>" width="44" height="44" alt="<?php esc_attr_e( 'SEOries Markdown Generator', 'seories-markdown-generator' ); ?>" />
					</div>
					<div>
						<div class="ai-md-header-heading"><?php esc_html_e( 'SEOries Markdown Generator Settings', 'seories-markdown-generator' ); ?></div>
						<p><?php esc_html_e( 'Secure and structured Markdown delivery engine for LLMs, AI systems, and crawlers.', 'seories-markdown-generator' ); ?></p>
					</div>
				</div>
				<div class="ai-md-version-pill">
					v<?php echo esc_html( defined( 'AI_MARKDOWN_GENERATOR_VERSION' ) ? AI_MARKDOWN_GENERATOR_VERSION : '0.1.0' ); ?>
				</div>
			</div>

			<!-- Status Metrics Grid -->
			<div class="ai-md-status-grid">
				<div class="ai-md-card-metric">
					<div class="ai-md-metric-header">
						<span class="ai-md-metric-title"><?php esc_html_e( 'Accept Negotiation', 'seories-markdown-generator' ); ?></span>
						<span class="ai-md-status-dot <?php echo $accept_enabled ? 'active' : 'inactive'; ?>">
							<?php echo $accept_enabled ? esc_html__( 'Active', 'seories-markdown-generator' ) : esc_html__( 'Disabled', 'seories-markdown-generator' ); ?>
						</span>
					</div>
					<div class="ai-md-metric-value"><?php echo $accept_enabled ? esc_html__( 'text/markdown', 'seories-markdown-generator' ) : esc_html__( 'Disabled', 'seories-markdown-generator' ); ?></div>
					<div class="ai-md-metric-sub"><?php esc_html_e( 'Content representation over canonical URL', 'seories-markdown-generator' ); ?></div>
				</div>

				<div class="ai-md-card-metric">
					<div class="ai-md-metric-header">
						<span class="ai-md-metric-title"><?php esc_html_e( 'AI Bot Delivery', 'seories-markdown-generator' ); ?></span>
						<span class="ai-md-status-dot <?php echo $bot_enabled ? 'active' : 'inactive'; ?>">
							<?php echo $bot_enabled ? esc_html__( 'Active', 'seories-markdown-generator' ) : esc_html__( 'Disabled', 'seories-markdown-generator' ); ?>
						</span>
					</div>
					<div class="ai-md-metric-value">
						<?php
						/* translators: %d: count of active bots */
						echo $bot_enabled ? esc_html( sprintf( __( '%d AI Bots Allowed', 'seories-markdown-generator' ), $bot_count ) ) : esc_html__( 'None Selected', 'seories-markdown-generator' );
						?>
					</div>
					<div class="ai-md-metric-sub"><?php esc_html_e( 'Automatic delivery via User-Agent detection', 'seories-markdown-generator' ); ?></div>
				</div>

				<div class="ai-md-card-metric">
					<div class="ai-md-metric-header">
						<span class="ai-md-metric-title"><?php esc_html_e( 'Content Scope', 'seories-markdown-generator' ); ?></span>
						<span class="ai-md-status-dot active"><?php esc_html_e( 'Configured', 'seories-markdown-generator' ); ?></span>
					</div>
					<div class="ai-md-metric-value">
						<?php
						/* translators: 1: post type count, 2: archive count */
						echo esc_html( sprintf( __( '%1$d Types / %2$d Archives', 'seories-markdown-generator' ), $post_types_count, $archive_scopes_cnt ) );
						?>
					</div>
					<div class="ai-md-metric-sub"><?php esc_html_e( 'Singular posts, pages, CPTs & taxonomies', 'seories-markdown-generator' ); ?></div>
				</div>

				<div class="ai-md-card-metric">
					<div class="ai-md-metric-header">
						<span class="ai-md-metric-title"><?php esc_html_e( 'Cache', 'seories-markdown-generator' ); ?></span>
						<span class="ai-md-status-dot <?php echo $cache_enabled ? 'active' : 'inactive'; ?>">
							<?php echo $cache_enabled ? esc_html__( 'Active', 'seories-markdown-generator' ) : esc_html__( 'Disabled', 'seories-markdown-generator' ); ?>
						</span>
					</div>
					<div class="ai-md-metric-value"><?php echo esc_html( $backend_name ); ?></div>
					<div class="ai-md-metric-sub">
						<?php
						/* translators: %s: Human-readable TTL string */
						echo esc_html( sprintf( __( 'TTL: %s | Per-page caching', 'seories-markdown-generator' ), $ttl_human ) );
						?>
					</div>
				</div>
			</div>

			<!-- Main Layout Container: Left Sidebar Navigation & Right Content Area -->
			<div class="ai-md-layout-container">
				<!-- Left Sidebar Navigation -->
				<nav class="ai-md-sidebar-nav ai-md-nav-tabs" aria-label="<?php esc_attr_e( 'Settings Navigation', 'seories-markdown-generator' ); ?>">
					<ul class="ai-md-nav-list" role="tablist">
						<?php
						$tabs     = $this->get_tabs();
						$first_id = array_key_first( $tabs );
						$built_in = array( 'general', 'bots', 'scope', 'selectors', 'cache', 'maintenance' );

						foreach ( $tabs as $tab_id => $tab_label ) {
							$is_active  = ( $tab_id === $first_id );
							$active_cls = $is_active ? ' active nav-tab-active' : '';
							$is_pro     = ! in_array( $tab_id, $built_in, true );
							$raw_icon   = $this->get_tab_icon( $tab_id );
							$icon_svg   = is_string( $raw_icon ) ? (string) preg_replace( '#<(script|style|foreignObject|iframe)[^>]*>.*?</\\1>#is', '', $raw_icon ) : '';
							?>
							<li role="presentation" class="ai-md-nav-li">
								<a href="#tab-<?php echo esc_attr( $tab_id ); ?>" class="ai-md-nav-item<?php echo esc_attr( $active_cls ); ?>"
									id="nav-tab-<?php echo esc_attr( $tab_id ); ?>"
									data-tab="tab-<?php echo esc_attr( $tab_id ); ?>"
									role="tab"
									aria-controls="tab-<?php echo esc_attr( $tab_id ); ?>"
									aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>">
									<span class="ai-md-nav-icon"><?php echo wp_kses( $icon_svg, $this->get_allowed_svg_tags() ); ?></span>
									<span class="ai-md-nav-text"><?php echo esc_html( $tab_label ); ?></span>
									<?php if ( $is_pro ) : ?>
										<span class="ai-md-pro-badge"><?php esc_html_e( 'PRO', 'seories-markdown-generator' ); ?></span>
									<?php endif; ?>
								</a>
							</li>
							<?php
						}
						?>
					</ul>
				</nav>

				<!-- Right Main Content Area -->
				<main class="ai-md-main-content">
					<!-- Settings Form (Tabs 1 to 5) -->
					<form method="post" action="options.php" id="ai-md-settings-form">
						<?php settings_fields( 'ai_markdown_generator_settings_group' ); ?>
						<input type="hidden" id="ai_md_active_tab" name="ai_md_active_tab" value="tab-general">

						<!-- Tab 1: General -->
						<div class="ai-md-tab-panel active" id="tab-general" role="tabpanel" aria-labelledby="nav-tab-general">
							<?php
							$this->render_section_pane( 'ai_md_general_section' );
							$this->render_submit_bar();
							?>
						</div>

						<!-- Tab 2: AI Bots -->
						<div class="ai-md-tab-panel" id="tab-bots" role="tabpanel" aria-labelledby="nav-tab-bots">
							<?php
							$this->render_section_pane( 'ai_md_ai_bots_section' );
							$this->render_submit_bar();
							?>
						</div>

						<!-- Tab 3: Content Scope -->
						<div class="ai-md-tab-panel" id="tab-scope" role="tabpanel" aria-labelledby="nav-tab-scope">
							<?php
							$this->render_section_pane( 'ai_md_content_scope_section' );
							$this->render_submit_bar();
							?>
						</div>

						<!-- Tab 4: Selectors & Output Rules -->
						<div class="ai-md-tab-panel" id="tab-selectors" role="tabpanel" aria-labelledby="nav-tab-selectors">
							<?php
							$this->render_section_pane( 'ai_md_output_rules_section' );
							$this->render_submit_bar();
							?>
						</div>

						<!-- Tab 5: Cache & Performance -->
						<div class="ai-md-tab-panel" id="tab-cache" role="tabpanel" aria-labelledby="nav-tab-cache">
							<?php
							$this->render_section_pane( 'ai_md_cache_section' );
							$this->render_submit_bar();
							?>
						</div>
					</form>

										<!-- Pro Teaser Tab (Rendered when Pro is absent/inactive) -->
					<?php if ( isset( $tabs['pro_features_teaser'] ) ) : ?>
						<div class="ai-md-tab-panel" id="tab-pro_features_teaser" role="tabpanel" aria-labelledby="nav-tab-pro_features_teaser">
							<h2><?php esc_html_e( 'Unlock Premium AI Markdown Generator Pro Features', 'seories-markdown-generator' ); ?></h2>
							<p class="description">
								<?php esc_html_e( 'Take control of your site’s AI representation with automated manifests, granular bot policy rules, targeted cache purging, and diagnostic tools.', 'seories-markdown-generator' ); ?>
							</p>

							<div class="ai-md-pro-teaser-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-top: 20px;">
								<div class="ai-md-teaser-card" style="background: #fff; border: 1px solid #c3c4c7; border-radius: 6px; padding: 20px; border-left: 4px solid #2271b1;">
									<h3 style="margin-top: 0; color: #1d2327;"><?php esc_html_e( '/llms.txt & /llms-full.txt Engine', 'seories-markdown-generator' ); ?></h3>
									<p><?php esc_html_e( 'Generate standardized site manifests conforming to llmstxt.org specs for LLMs, AI agents, and search crawlers.', 'seories-markdown-generator' ); ?></p>
									<span class="ai-md-pro-badge" style="background: #f0f6fc; color: #2271b1; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase;"><?php esc_html_e( 'Pro Feature', 'seories-markdown-generator' ); ?></span>
								</div>

								<div class="ai-md-teaser-card" style="background: #fff; border: 1px solid #c3c4c7; border-radius: 6px; padding: 20px; border-left: 4px solid #2271b1;">
									<h3 style="margin-top: 0; color: #1d2327;"><?php esc_html_e( 'Granular Bot Policies', 'seories-markdown-generator' ); ?></h3>
									<p><?php esc_html_e( 'Enforce custom delivery policies per User-Agent token (Markdown Auto, HTML Only, or Disabled) with built-in presets.', 'seories-markdown-generator' ); ?></p>
									<span class="ai-md-pro-badge" style="background: #f0f6fc; color: #2271b1; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase;"><?php esc_html_e( 'Pro Feature', 'seories-markdown-generator' ); ?></span>
								</div>

								<div class="ai-md-teaser-card" style="background: #fff; border: 1px solid #c3c4c7; border-radius: 6px; padding: 20px; border-left: 4px solid #2271b1;">
									<h3 style="margin-top: 0; color: #1d2327;"><?php esc_html_e( 'Cloudflare CDN Purge & Cache Warmup', 'seories-markdown-generator' ); ?></h3>
									<p><?php esc_html_e( 'Automatically purge Cloudflare CDN edge cache on post updates and execute background cache warming for high performance.', 'seories-markdown-generator' ); ?></p>
									<span class="ai-md-pro-badge" style="background: #f0f6fc; color: #2271b1; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase;"><?php esc_html_e( 'Pro Feature', 'seories-markdown-generator' ); ?></span>
								</div>

								<div class="ai-md-teaser-card" style="background: #fff; border: 1px solid #c3c4c7; border-radius: 6px; padding: 20px; border-left: 4px solid #2271b1;">
									<h3 style="margin-top: 0; color: #1d2327;"><?php esc_html_e( 'Extraction Diagnostics', 'seories-markdown-generator' ); ?></h3>
									<p><?php esc_html_e( 'Visually inspect DOM element selection, loss ratio metrics, baseline vs extracted character lengths, and fallback behavior.', 'seories-markdown-generator' ); ?></p>
									<span class="ai-md-pro-badge" style="background: #f0f6fc; color: #2271b1; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase;"><?php esc_html_e( 'Pro Feature', 'seories-markdown-generator' ); ?></span>
								</div>
							</div>

							<div class="ai-md-cta-box" style="margin-top: 25px; padding: 20px; background: #f6f7f7; border: 1px solid #c3c4c7; border-radius: 6px; text-align: center;">
								<h3 style="margin-top: 0;"><?php esc_html_e( 'Ready to upgrade to AI Markdown Generator Pro?', 'seories-markdown-generator' ); ?></h3>
								<p><?php esc_html_e( 'Activate your Pro License to instantly unlock all features across your site.', 'seories-markdown-generator' ); ?></p>
								<p style="margin-top: 15px; margin-bottom: 0;">
									<a href="https://ai-markdown.orkunkoksalan.com.tr/" target="_blank" rel="noopener noreferrer" class="button button-primary button-hero"><?php esc_html_e( 'Get Pro / Learn More', 'seories-markdown-generator' ); ?></a>
									<a href="https://ai-markdown.orkunkoksalan.com.tr/docs/" target="_blank" rel="noopener noreferrer" class="button button-secondary button-hero" style="margin-left: 10px;"><?php esc_html_e( 'Documentation', 'seories-markdown-generator' ); ?></a>
								</p>
							</div>
						</div>
					<?php endif; ?>

					<!-- Tab 6: Maintenance (Independent action forms without save button) -->
					<div class="ai-md-tab-panel" id="tab-maintenance" role="tabpanel" aria-labelledby="nav-tab-maintenance">
						<h2><?php esc_html_e( 'Maintenance and Operation Tools', 'seories-markdown-generator' ); ?></h2>
						<p><?php esc_html_e( 'Safely manage cache invalidation and restore factory default settings from this section.', 'seories-markdown-generator' ); ?></p>

						<!-- Clear Cache Action Card -->
						<div class="ai-md-action-box">
							<h3><?php esc_html_e( 'Clear Cache', 'seories-markdown-generator' ); ?></h3>
							<p>
								<?php esc_html_e( 'Manually invalidates all cached Markdown responses. Next request will freshly regenerate content.', 'seories-markdown-generator' ); ?>
							</p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="ai_md_clear_cache">
								<?php wp_nonce_field( 'ai_md_clear_cache_action', 'ai_md_clear_cache_nonce' ); ?>
								<?php submit_button( __( 'Clear Cache', 'seories-markdown-generator' ), 'primary', 'ai_md_clear_cache_submit', false ); ?>
							</form>
						</div>

						<!-- Reset Settings Action Card -->
						<div class="ai-md-action-box danger-zone">
							<h3><?php esc_html_e( 'Reset to Defaults', 'seories-markdown-generator' ); ?></h3>
							<p>
								<?php esc_html_e( 'Restores all plugin settings to safe initial defaults. Your posts, post meta, and other plugin data remain unaffected.', 'seories-markdown-generator' ); ?>
							</p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Are you sure you want to restore all plugin settings to default values?', 'seories-markdown-generator' ) ); ?>');">
								<input type="hidden" name="action" value="ai_md_reset_settings">
								<?php wp_nonce_field( 'ai_md_reset_settings_action', 'ai_md_reset_settings_nonce' ); ?>
								<?php submit_button( __( 'Reset to Defaults', 'seories-markdown-generator' ), 'delete', 'ai_md_reset_submit', false ); ?>
							</form>
						</div>
					</div>

					<?php
					// Render dynamic custom tabs registered via filter.
					foreach ( $tabs as $tab_id => $tab_label ) {
						if ( ! in_array( $tab_id, $built_in, true ) ) {
							$safe_tab_id = sanitize_key( $tab_id );
							?>
							<div class="ai-md-tab-panel" id="tab-<?php echo esc_attr( $safe_tab_id ); ?>" role="tabpanel" aria-labelledby="nav-tab-<?php echo esc_attr( $safe_tab_id ); ?>">
								<?php
								/**
								 * Fires to render custom admin tab content.
								 *
								 * @param string $safe_tab_id Sanitized tab ID.
								 */
								do_action( 'ai_markdown_generator_render_tab_' . $safe_tab_id, $safe_tab_id );
								?>
							</div>
							<?php
						}
					}
					?>

				</main>
			</div>
		</div>
		<?php
	}

	/**
	 * Get registered admin settings tabs.
	 *
	 * Applies the 'ai_markdown_generator_admin_tabs' filter to allow Pro add-ons to register tabs.
	 *
	 * @return array<string, string> Tab ID => Tab label map.
	 */
	public function get_tabs() {
		$tabs = array(
			'general'     => __( 'General Delivery', 'seories-markdown-generator' ),
			'bots'        => __( 'AI Bots', 'seories-markdown-generator' ),
			'scope'       => __( 'Content Scope', 'seories-markdown-generator' ),
			'selectors'   => __( 'Selectors & Rules', 'seories-markdown-generator' ),
			'cache'       => __( 'Cache & Performance', 'seories-markdown-generator' ),
			'maintenance' => __( 'Maintenance & Tools', 'seories-markdown-generator' ),
		);

		$show_teasers = function_exists( 'apply_filters' ) ? apply_filters( 'ai_markdown_generator_show_pro_teasers', true ) : true;
		if ( $show_teasers && ! class_exists( '\AI_Markdown_Generator_Pro\Pro_Plugin' ) ) {
			$tabs['pro_features_teaser'] = __( 'Pro Features', 'seories-markdown-generator' );
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter registered admin settings tabs.
			 *
			 * @param array $tabs Array of registered tab IDs and labels.
			 */
			$filtered = apply_filters( 'ai_markdown_generator_admin_tabs', $tabs );
			if ( is_array( $filtered ) ) {
				$sanitized = array();
				foreach ( $filtered as $tab_id => $tab_label ) {
					$safe_id = sanitize_key( $tab_id );
					if ( '' !== $safe_id && is_string( $tab_label ) ) {
						$sanitized[ $safe_id ] = $tab_label;
					}
				}
				if ( ! empty( $sanitized ) ) {
					$tabs = $sanitized;
				}
			}
		}

		return $tabs;
	}

	/**
	 * Render standard submit bar inside settings tab panels.
	 *
	 * @return void
	 */
	public function render_submit_bar() {
		?>
		<div class="ai-md-submit-bar">
			<?php submit_button( __( 'Save Changes', 'seories-markdown-generator' ), 'primary', 'submit', false ); ?>
			<span class="description" style="margin-left: 12px;"><?php esc_html_e( 'Markdown cache is automatically refreshed when settings are saved.', 'seories-markdown-generator' ); ?></span>
		</div>
		<?php
	}

	/**
	 * Helper method to render a specific section pane.
	 *
	 * @param string $section_id Section ID.
	 * @param string $page       Page slug.
	 * @return void
	 */
	public function render_section_pane( $section_id, $page = 'ai-markdown-generator' ) {
		global $wp_settings_sections, $wp_settings_fields, $wp_test_settings_sections, $wp_test_settings_fields;
		$sections = isset( $wp_settings_sections[ $page ] ) ? $wp_settings_sections[ $page ] : ( isset( $wp_test_settings_sections[ $page ] ) ? $wp_test_settings_sections[ $page ] : array() );
		$fields   = isset( $wp_settings_fields[ $page ] ) ? $wp_settings_fields[ $page ] : ( isset( $wp_test_settings_fields[ $page ] ) ? $wp_test_settings_fields[ $page ] : array() );

		if ( isset( $sections[ $section_id ] ) ) {
			$section = $sections[ $section_id ];
			if ( ! empty( $section['title'] ) ) {
				echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
			}
			if ( ! empty( $section['callback'] ) && is_callable( $section['callback'] ) ) {
				call_user_func( $section['callback'] );
			}
			if ( isset( $fields[ $section_id ] ) ) {
				echo '<table class="form-table" role="presentation">';
				foreach ( $fields[ $section_id ] as $field_id => $field ) {
					echo '<tr>';
					echo '<th scope="row">' . esc_html( $field['title'] ) . '</th>';
					echo '<td>';
					if ( ! empty( $field['callback'] ) && is_callable( $field['callback'] ) ) {
						call_user_func( $field['callback'], isset( $field['args'] ) ? $field['args'] : array() );
					}
					echo '</td>';
					echo '</tr>';
				}
				echo '</table>';
			}
		}
	}

	/**
	 * Render General section intro.
	 *
	 * @return void
	 */
	public function render_general_section_intro() {
		echo '<p>' . esc_html__( 'Configure Markdown delivery preferences for HTTP Accept header and AI bots over canonical URLs.', 'seories-markdown-generator' ) . '</p>';
	}

	/**
	 * Render Accept negotiation field.
	 *
	 * @return void
	 */
	public function render_field_accept_negotiation() {
		$enabled = $this->settings->is_accept_negotiation_enabled();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_accept_negotiation]" value="1" <?php checked( $enabled, true ); ?>>
			<strong><?php esc_html_e( 'Serve Markdown on HTTP Accept request (Recommended)', 'seories-markdown-generator' ); ?></strong>
		</label>
		<p class="description">
			<?php esc_html_e( 'Serves Markdown representation when a client requests the canonical URL with Accept: text/markdown header. Normal visitors and search engines continue to receive HTML.', 'seories-markdown-generator' ); ?>
		</p>
		<?php
	}

	/**
	 * Render AI bot delivery field.
	 *
	 * @return void
	 */
	public function render_field_ai_bot_delivery() {
		$enabled = $this->settings->is_ai_bot_delivery_enabled();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_ai_bot_delivery]" value="1" <?php checked( $enabled, true ); ?>>
			<strong><?php esc_html_e( 'Automatically serve Markdown to selected AI bots', 'seories-markdown-generator' ); ?></strong>
		</label>
		<p class="description">
			<?php esc_html_e( 'When enabled, selected AI bots receive clean Markdown automatically even with standard Accept headers. If no bots are selected, automatic delivery is not performed.', 'seories-markdown-generator' ); ?>
		</p>
		<?php
	}

	/**
	 * Render AI bots section intro and security advisory notice.
	 *
	 * @return void
	 */
	public function render_ai_bots_section_intro() {
		?>
		<p><?php esc_html_e( 'Select AI bots and clients eligible for automatic Markdown delivery.', 'seories-markdown-generator' ); ?></p>
		<div class="notice notice-info inline" style="margin: 10px 0 15px 0; padding: 10px 12px;">
			<p>
				<strong><?php esc_html_e( 'Security Notice:', 'seories-markdown-generator' ); ?></strong>
				<?php esc_html_e( 'User-Agent matching is not an authentication mechanism. User-Agent headers can be spoofed. This feature only selects representation format (HTML/Markdown) and never grants access to private, draft, or unauthorized content.', 'seories-markdown-generator' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render search and user bots checklist.
	 *
	 * @return void
	 */
	public function render_field_search_user_bots() {
		$bots         = $this->ai_bot_registry->get_bots_by_category( AI_Bot_Registry::CATEGORY_SEARCH_USER );
		$allowed_bots = $this->settings->get_allowed_ai_bots();

		echo '<fieldset><legend class="screen-reader-text"><span>' . esc_html__( 'Search Indexer and User Request Bots', 'seories-markdown-generator' ) . '</span></legend>';

		// Group by vendor.
		$grouped = array();
		foreach ( $bots as $id => $bot ) {
			$vendor                    = isset( $bot['vendor'] ) ? $bot['vendor'] : __( 'Other', 'seories-markdown-generator' );
			$grouped[ $vendor ][ $id ] = $bot;
		}

		foreach ( $grouped as $vendor => $vendor_bots ) {
			echo '<div style="margin-bottom: 12px;">';
			echo '<strong style="display: block; margin-bottom: 4px;">' . esc_html( $vendor ) . '</strong>';
			foreach ( $vendor_bots as $id => $bot ) {
				$checked = in_array( $id, $allowed_bots, true );
				?>
				<div style="margin-bottom: 6px; margin-left: 10px;">
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[allowed_ai_bots][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $checked, true ); ?>>
						<code><?php echo esc_html( $bot['token'] ); ?></code>
					</label>
					<?php if ( ! empty( $bot['description'] ) ) : ?>
						<p class="description" style="margin: 2px 0 0 24px;"><?php echo esc_html( $bot['description'] ); ?></p>
					<?php endif; ?>
				</div>
				<?php
			}
			echo '</div>';
		}

		echo '</fieldset>';
	}

	/**
	 * Render training bots checklist with explicit warning.
	 *
	 * @return void
	 */
	public function render_field_training_bots() {
		$bots         = $this->ai_bot_registry->get_bots_by_category( AI_Bot_Registry::CATEGORY_TRAINING );
		$allowed_bots = $this->settings->get_allowed_ai_bots();

		?>
		<div class="notice notice-warning inline" style="margin: 0 0 12px 0; padding: 8px 12px;">
			<p>
				<strong><?php esc_html_e( 'Training Bots Advisory:', 'seories-markdown-generator' ); ?></strong>
				<?php esc_html_e( 'These crawlers are associated with model development and training data collection. Enabling them does not guarantee direct search traffic or attribution. Disabled by default.', 'seories-markdown-generator' ); ?>
			</p>
		</div>
		<fieldset>
			<legend class="screen-reader-text"><span><?php esc_html_e( 'Model Training Bots', 'seories-markdown-generator' ); ?></span></legend>
			<?php
			foreach ( $bots as $id => $bot ) {
				$checked = in_array( $id, $allowed_bots, true );
				?>
				<div style="margin-bottom: 8px;">
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[allowed_ai_bots][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $checked, true ); ?>>
						<code><?php echo esc_html( $bot['token'] ); ?></code> (<?php echo esc_html( $bot['vendor'] ); ?>)
					</label>
					<?php if ( ! empty( $bot['description'] ) ) : ?>
						<p class="description" style="margin: 2px 0 0 24px;"><?php echo esc_html( $bot['description'] ); ?></p>
					<?php endif; ?>
				</div>
				<?php
			}
			?>
		</fieldset>
		<?php
	}

	/**
	 * Render Content Scope section intro.
	 *
	 * @return void
	 */
	public function render_content_scope_section_intro() {
		echo '<p>' . esc_html__( 'Select which singular post types and archive pages are eligible for Markdown delivery.', 'seories-markdown-generator' ) . '</p>';
	}

	/**
	 * Render post types checklist.
	 *
	 * @return void
	 */
	public function render_field_post_types() {
		$supported_objects  = $this->content_type_registry->get_supported_post_type_objects();
		$allowed_post_types = $this->settings->get_allowed_post_types();

		if ( empty( $supported_objects ) ) {
			echo '<p class="description">' . esc_html__( 'No eligible public post types found.', 'seories-markdown-generator' ) . '</p>';
			return;
		}

		echo '<fieldset><legend class="screen-reader-text"><span>' . esc_html__( 'Singular Post Types', 'seories-markdown-generator' ) . '</span></legend>';
		foreach ( $supported_objects as $name => $obj ) {
			$label   = isset( $obj->labels->name ) ? $obj->labels->name : ucfirst( $name );
			$checked = in_array( $name, $allowed_post_types, true );
			?>
			<div style="margin-bottom: 6px;">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[allowed_post_types][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( $checked, true ); ?>>
					<strong><?php echo esc_html( $label ); ?></strong> (<code><?php echo esc_html( $name ); ?></code>)
				</label>
			</div>
			<?php
		}
		echo '<p class="description">' . esc_html__( 'Only public, queryable, and non-system-excluded post types are listed.', 'seories-markdown-generator' ) . '</p>';
		echo '</fieldset>';
	}

	/**
	 * Render archive scopes checklist.
	 *
	 * @return void
	 */
	public function render_field_archive_scopes() {
		$home_enabled  = $this->settings->is_home_enabled();
		$cpt_enabled   = $this->settings->is_cpt_archives_enabled();
		$cat_enabled   = $this->settings->is_category_archives_enabled();
		$tag_enabled   = $this->settings->is_tag_archives_enabled();
		$tax_enabled   = $this->settings->is_taxonomy_archives_enabled();
		$paged_enabled = $this->settings->is_pagination_enabled();

		?>
		<fieldset>
			<legend class="screen-reader-text"><span><?php esc_html_e( 'General and Archive Scope', 'seories-markdown-generator' ); ?></span></legend>
			<p class="description" style="margin-bottom: 8px;">
				<?php esc_html_e( 'Choose which public archive pages can provide a Markdown representation when requested. Regular visitors and traditional search crawlers continue to receive normal HTML.', 'seories-markdown-generator' ); ?>
			</p>
			<div style="margin-bottom: 8px;">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_home]" value="1" <?php checked( $home_enabled, true ); ?>>
					<strong><?php esc_html_e( 'Home page', 'seories-markdown-generator' ); ?></strong>
				</label>
				<p class="description" style="margin: 2px 0 0 24px;">
					<?php esc_html_e( 'Your site\'s main front page.', 'seories-markdown-generator' ); ?>
				</p>
			</div>
			<div style="margin-bottom: 8px;">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_cpt_archives]" value="1" <?php checked( $cpt_enabled, true ); ?>>
					<strong><?php esc_html_e( 'Public CPT archives', 'seories-markdown-generator' ); ?></strong>
				</label>
				<p class="description" style="margin: 2px 0 0 24px;">
					<?php esc_html_e( 'Listing pages for public custom content types, such as projects or products.', 'seories-markdown-generator' ); ?>
				</p>
			</div>
			<div style="margin-bottom: 8px;">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_category_archives]" value="1" <?php checked( $cat_enabled, true ); ?>>
					<strong><?php esc_html_e( 'Category archives', 'seories-markdown-generator' ); ?></strong>
				</label>
				<p class="description" style="margin: 2px 0 0 24px;">
					<?php esc_html_e( 'Listing pages for posts in a category.', 'seories-markdown-generator' ); ?>
				</p>
			</div>
			<div style="margin-bottom: 8px;">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_tag_archives]" value="1" <?php checked( $tag_enabled, true ); ?>>
					<strong><?php esc_html_e( 'Tag archives', 'seories-markdown-generator' ); ?></strong>
				</label>
				<p class="description" style="margin: 2px 0 0 24px;">
					<?php esc_html_e( 'Listing pages for posts with a tag.', 'seories-markdown-generator' ); ?>
				</p>
			</div>
			<div style="margin-bottom: 8px;">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_taxonomy_archives]" value="1" <?php checked( $tax_enabled, true ); ?>>
					<strong><?php esc_html_e( 'Public custom taxonomy archives', 'seories-markdown-generator' ); ?></strong>
				</label>
				<p class="description" style="margin: 2px 0 0 24px;">
					<?php esc_html_e( 'Listing pages for public custom classifications created by your theme or plugins.', 'seories-markdown-generator' ); ?>
				</p>
			</div>
			<div style="margin-bottom: 8px;">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_pagination]" value="1" <?php checked( $paged_enabled, true ); ?>>
					<strong><?php esc_html_e( 'Paginated archives (/page/2/)', 'seories-markdown-generator' ); ?></strong>
				</label>
				<p class="description" style="margin: 2px 0 0 24px;">
					<?php esc_html_e( 'Later pages of long archive listings.', 'seories-markdown-generator' ); ?>
				</p>
			</div>
			<p class="description" style="margin-top: 10px;">
				<?php esc_html_e( 'Search results, author archives, date archives, and feeds are strictly excluded by the system.', 'seories-markdown-generator' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Render Output Rules section intro and syntax helper.
	 *
	 * @return void
	 */
	public function render_output_rules_section_intro() {
		?>
		<p><?php esc_html_e( 'Define safe CSS selectors to strip unwanted HTML blocks from theme, page builder, or plugins.', 'seories-markdown-generator' ); ?></p>
		<div class="notice notice-info inline" style="margin: 10px 0 15px 0; padding: 12px 14px;">
			<p><strong><?php esc_html_e( 'Supported CSS Selector Syntax:', 'seories-markdown-generator' ); ?></strong></p>
			<ul style="list-style: disc; margin-left: 20px;">
				<li><code>#id</code>, <code>.class</code>, <code>tag</code>, <code>tag.class</code>, <code>tag#id</code></li>
				<li><code>.parent .child</code> <?php esc_html_e( '(descendant selector)', 'seories-markdown-generator' ); ?>, <code>.parent > .child</code> <?php esc_html_e( '(direct child selector)', 'seories-markdown-generator' ); ?></li>
				<li><code>[data-attr]</code>, <code>[data-attr="value"]</code>, <code>[class*="banner"]</code></li>
				<li><?php esc_html_e( 'Comma-separated groups:', 'seories-markdown-generator' ); ?> <code>.site-header, .advertisement, #cookie-notice</code></li>
			</ul>
			<p class="description" style="margin-top: 8px;">
				<?php esc_html_e( 'Raw XPath, *, :hover, and script injections are rejected for security. If an erroneous or overly broad selector would remove all content, the fail-safe mechanism activates to preserve content. You can test rules in the Markdown Preview panel before saving.', 'seories-markdown-generator' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render Global output rules field.
	 *
	 * @return void
	 */
	public function render_field_global_output_rules() {
		$main_sel   = (string) $this->settings->get( 'global_main_selector', '' );
		$exclusions = (array) $this->settings->get( 'global_excluded_selectors', array() );
		$excl_text  = implode( "\n", $exclusions );
		?>
		<div style="margin-bottom: 12px;">
			<label for="ai_md_global_main_selector"><strong><?php esc_html_e( 'Global Main Content Selector (Optional):', 'seories-markdown-generator' ); ?></strong></label><br>
			<input type="text" id="ai_md_global_main_selector" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[global_main_selector]" value="<?php echo esc_attr( $main_sel ); ?>" class="regular-text" placeholder="<?php echo esc_attr( __( 'Example: #main-content or article.post', 'seories-markdown-generator' ) ); ?>">
			<p class="description"><?php esc_html_e( 'If left empty, the system automatically detects the best main content container.', 'seories-markdown-generator' ); ?></p>
		</div>
		<div>
			<label for="ai_md_global_excluded_selectors"><strong><?php esc_html_e( 'Global Excluded Selectors (One per line):', 'seories-markdown-generator' ); ?></strong></label><br>
			<textarea id="ai_md_global_excluded_selectors" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[global_excluded_selectors]" rows="4" cols="50" class="large-text code" placeholder=".site-banner&#10;.sharedaddy&#10;#custom-sidebar"><?php echo esc_textarea( $excl_text ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Specify elements to be stripped from all Markdown representations.', 'seories-markdown-generator' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render Post Type specific output rules field.
	 *
	 * @return void
	 */
	public function render_field_post_type_output_rules() {
		$supported_types = $this->content_type_registry->get_supported_post_type_names();
		$pt_rules        = (array) $this->settings->get( 'post_type_rules', array() );

		if ( empty( $supported_types ) ) {
			echo '<p class="description">' . esc_html__( 'No active public post types found.', 'seories-markdown-generator' ) . '</p>';
			return;
		}

		foreach ( $supported_types as $pt ) {
			$post_type_obj = function_exists( 'get_post_type_object' ) ? get_post_type_object( $pt ) : null;
			$label         = $post_type_obj ? ( isset( $post_type_obj->labels->singular_name ) ? $post_type_obj->labels->singular_name : ( isset( $post_type_obj->label ) ? $post_type_obj->label : ucfirst( $pt ) ) ) : ucfirst( $pt );
			$current_data  = isset( $pt_rules[ $pt ] ) && is_array( $pt_rules[ $pt ] ) ? $pt_rules[ $pt ] : array();
			$main_sel      = isset( $current_data['main_selector'] ) ? (string) $current_data['main_selector'] : '';
			$exclusions    = isset( $current_data['excluded_selectors'] ) ? (array) $current_data['excluded_selectors'] : array();
			$excl_text     = implode( "\n", $exclusions );
			?>
			<div style="background: #fdfdfd; border: 1px solid #c3c4c7; border-radius: 4px; padding: 12px; margin-bottom: 15px;">
				<h4 style="margin: 0 0 10px 0;">
					<?php
					/* translators: 1: post type label, 2: post type slug */
					echo esc_html( sprintf( __( 'Post Type: %1$s (%2$s)', 'seories-markdown-generator' ), $label, $pt ) );
					?>
				</h4>
				<div style="margin-bottom: 8px;">
					<label><strong><?php esc_html_e( 'Main Content Selector:', 'seories-markdown-generator' ); ?></strong></label><br>
					<input type="text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[post_type_rules][<?php echo esc_attr( $pt ); ?>][main_selector]" value="<?php echo esc_attr( $main_sel ); ?>" class="regular-text" placeholder="<?php echo esc_attr( __( 'Example: .entry-content', 'seories-markdown-generator' ) ); ?>">
				</div>
				<div>
					<label><strong><?php esc_html_e( 'Excluded Selectors (One per line):', 'seories-markdown-generator' ); ?></strong></label><br>
					<textarea name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[post_type_rules][<?php echo esc_attr( $pt ); ?>][excluded_selectors]" rows="3" cols="50" class="large-text code" placeholder=".author-bio&#10;.related-posts"><?php echo esc_textarea( $excl_text ); ?></textarea>
				</div>
			</div>
			<?php
		}
	}

	/**
	 * Render Archive context specific output rules field.
	 *
	 * @return void
	 */
	public function render_field_archive_output_rules() {
		$arc_rules = (array) $this->settings->get( 'archive_rules', array() );
		$contexts  = array(
			'home'             => __( 'Home Page', 'seories-markdown-generator' ),
			'cpt_archive'      => __( 'Public CPT Archives', 'seories-markdown-generator' ),
			'taxonomy_archive' => __( 'Category / Tag / Taxonomy Archives', 'seories-markdown-generator' ),
		);

		foreach ( $contexts as $arc_key => $arc_label ) {
			$current_data = isset( $arc_rules[ $arc_key ] ) && is_array( $arc_rules[ $arc_key ] ) ? $arc_rules[ $arc_key ] : array();
			$main_sel     = isset( $current_data['main_selector'] ) ? (string) $current_data['main_selector'] : '';
			$exclusions   = isset( $current_data['excluded_selectors'] ) ? (array) $current_data['excluded_selectors'] : array();
			$excl_text    = implode( "\n", $exclusions );
			?>
			<div style="background: #fdfdfd; border: 1px solid #c3c4c7; border-radius: 4px; padding: 12px; margin-bottom: 15px;">
				<h4 style="margin: 0 0 10px 0;"><?php echo esc_html( $arc_label ); ?></h4>
				<div style="margin-bottom: 8px;">
					<label><strong><?php esc_html_e( 'Main Content Selector:', 'seories-markdown-generator' ); ?></strong></label><br>
					<input type="text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[archive_rules][<?php echo esc_attr( $arc_key ); ?>][main_selector]" value="<?php echo esc_attr( $main_sel ); ?>" class="regular-text" placeholder="<?php echo esc_attr( __( 'Example: #primary', 'seories-markdown-generator' ) ); ?>">
				</div>
				<div>
					<label><strong><?php esc_html_e( 'Excluded Selectors (One per line):', 'seories-markdown-generator' ); ?></strong></label><br>
					<textarea name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[archive_rules][<?php echo esc_attr( $arc_key ); ?>][excluded_selectors]" rows="3" cols="50" class="large-text code" placeholder=".filters&#10;.archive-header-banner"><?php echo esc_textarea( $excl_text ); ?></textarea>
				</div>
			</div>
			<?php
		}
	}

	/**
	 * Handle settings reset POST action.
	 *
	 * @return void
	 */
	public function handle_reset_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'seories-markdown-generator' ), 403 );
		}

		check_admin_referer( 'ai_md_reset_settings_action', 'ai_md_reset_settings_nonce' );

		$this->settings->reset_to_defaults();

		$redirect_url = add_query_arg(
			array(
				'page'           => 'ai-markdown-generator',
				'settings-reset' => '1',
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect_url );
		$this->terminate();
	}

	/**
	 * Render cache section introduction.
	 *
	 * @return void
	 */
	public function render_cache_section_intro() {
		$store   = new Markdown_Cache_Store();
		$backend = $store->use_object_cache() ? __( 'Persistent Object Cache (Redis/Memcached active)', 'seories-markdown-generator' ) : __( 'WordPress Transients API (Database fallback)', 'seories-markdown-generator' );
		?>
		<p><?php esc_html_e( 'Manage caching policy to optimize Markdown compilation performance.', 'seories-markdown-generator' ); ?></p>
		<div style="background: #f0f6fc; border-left: 4px solid #72aee6; padding: 12px; margin: 10px 0; border-radius: 0 4px 4px 0;">
			<strong><?php esc_html_e( 'Active Storage Backend:', 'seories-markdown-generator' ); ?></strong>
			<span><?php echo esc_html( $backend ); ?></span>
		</div>
		<?php
	}

	/**
	 * Render enable cache checkbox.
	 *
	 * @return void
	 */
	public function render_field_enable_cache() {
		$enabled = (bool) $this->settings->get( 'enable_cache', true );
		?>
		<label for="ai_md_enable_cache">
			<input type="checkbox" id="ai_md_enable_cache" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_cache]" value="1" <?php checked( $enabled, true ); ?>>
			<?php esc_html_e( 'Cache public Markdown representations.', 'seories-markdown-generator' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'Once compiled, Markdown output for visitors and AI bots is served from cache for the configured duration.', 'seories-markdown-generator' ); ?>
		</p>
		<?php
	}

	/**
	 * Render cache TTL select field.
	 *
	 * @return void
	 */
	public function render_field_cache_ttl() {
		$ttl     = (int) $this->settings->get( 'cache_ttl', 3600 );
		$options = array(
			300   => __( '5 Minutes', 'seories-markdown-generator' ),
			900   => __( '15 Minutes', 'seories-markdown-generator' ),
			3600  => __( '1 Hour', 'seories-markdown-generator' ),
			21600 => __( '6 Hours', 'seories-markdown-generator' ),
			86400 => __( '24 Hours', 'seories-markdown-generator' ),
		);
		?>
		<select id="ai_md_cache_ttl" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[cache_ttl]">
			<?php foreach ( $options as $val => $label ) : ?>
				<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $ttl, $val ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php esc_html_e( 'Determine the maximum duration cached Markdown representations remain valid.', 'seories-markdown-generator' ); ?>
		</p>
		<?php
	}

	/**
	 * Handle manual cache clear POST action.
	 *
	 * @return void
	 */
	public function handle_clear_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'seories-markdown-generator' ), 403 );
		}

		check_admin_referer( 'ai_md_clear_cache_action', 'ai_md_clear_cache_nonce' );

		$cache = new Markdown_Cache( $this->settings );
		$cache->bump_generation();

		$redirect_url = add_query_arg(
			array(
				'page'          => 'ai-markdown-generator',
				'cache-cleared' => '1',
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect_url );
		$this->terminate();
	}

	/**
	 * Terminate request execution (isolated for testing).
	 *
	 * @return void
	 */
	protected function terminate() {
		exit;
	}

	/**
	 * Get allowed HTML/SVG tags and attributes for admin tab navigation icons.
	 *
	 * Strict allowlist permitting only standard SVG visual elements and attributes.
	 * Explicitly disallows script execution, event handlers, foreignObject, and non-visual elements.
	 *
	 * @return array<string, array<string, bool>> Allowed tags and attributes specification for wp_kses.
	 */
	public function get_allowed_svg_tags() {
		return array(
			'svg'      => array(
				'class'           => true,
				'aria-hidden'     => true,
				'aria-label'      => true,
				'role'            => true,
				'xmlns'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
				'viewBox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'path'     => array(
				'd'               => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'circle'   => array(
				'cx'           => true,
				'cy'           => true,
				'r'            => true,
				'fill'         => true,
				'stroke'       => true,
				'stroke-width' => true,
			),
			'line'     => array(
				'x1'              => true,
				'y1'              => true,
				'x2'              => true,
				'y2'              => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'rect'     => array(
				'x'               => true,
				'y'               => true,
				'width'           => true,
				'height'          => true,
				'rx'              => true,
				'ry'              => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'polyline' => array(
				'points'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'polygon'  => array(
				'points'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'g'        => array(
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
		);
	}

	/**
	 * Retrieve clean inline SVG icon for settings tabs.
	 *
	 * @param string $tab_id Tab identifier.
	 * @return string Inline SVG markup.
	 */
	public function get_tab_icon( $tab_id ) {
		switch ( $tab_id ) {
			case 'general':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>';
				break;
			case 'bots':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="10" rx="2"></rect><circle cx="12" cy="5" r="2"></circle><path d="M12 7v4"></path><line x1="8" y1="16" x2="8" y2="16"></line><line x1="16" y1="16" x2="16" y2="16"></line></svg>';
				break;
			case 'scope':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>';
				break;
			case 'selectors':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>';
				break;
			case 'cache':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>';
				break;
			case 'maintenance':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path></svg>';
				break;
			case 'llms_txt':
			case 'llms-txt':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>';
				break;
			case 'bot_policies':
			case 'bot-policies':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>';
				break;
			case 'bot_access_report':
			case 'bot-access-report':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>';
				break;
			case 'advanced_cache':
			case 'advanced-cache':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"></path><path d="M16 21h5v-5"></path></svg>';
				break;
			case 'extraction_diagnostic':
			case 'extraction-diagnostic':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line><path d="M11 8v6"></path><path d="M8 11h6"></path></svg>';
				break;
			case 'pro_license':
			case 'pro-license':
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>';
				break;
			default:
				$icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>';
				break;
		}

		/**
		 * Filter the SVG icon markup for an admin settings tab.
		 *
		 * @param string $icon   Inline SVG icon markup.
		 * @param string $tab_id Tab identifier.
		 */
		return apply_filters( 'ai_markdown_generator_admin_tab_icon', $icon, $tab_id );
	}
}
