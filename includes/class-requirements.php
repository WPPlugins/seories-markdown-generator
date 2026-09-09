<?php
/**
 * System and environment requirements validator.
 *
 * @package AI_Markdown_Generator
 */

namespace AI_Markdown_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Requirements
 *
 * Verifies compatibility of the current runtime environment against
 * minimum required PHP and WordPress versions.
 */
class Requirements {

	/**
	 * Minimum supported PHP version.
	 *
	 * @var string
	 */
	const MINIMUM_PHP_VERSION = '7.4';

	/**
	 * Minimum supported WordPress version.
	 *
	 * @var string
	 */
	const MINIMUM_WP_VERSION = '6.4';

	/**
	 * Check if current PHP version satisfies plugin minimum requirement.
	 *
	 * @param string|null $version_to_check Optional PHP version to test against.
	 * @return bool True if satisfied, false otherwise.
	 */
	public static function is_php_compatible( $version_to_check = null ) {
		$current_version = null !== $version_to_check ? $version_to_check : PHP_VERSION;
		return version_compare( $current_version, self::MINIMUM_PHP_VERSION, '>=' );
	}

	/**
	 * Check if current WordPress version satisfies plugin minimum requirement.
	 *
	 * @param string|null $version_to_check Optional WP version to test against.
	 * @return bool True if satisfied, false otherwise.
	 */
	public static function is_wp_compatible( $version_to_check = null ) {
		global $wp_version;

		$current_version = null !== $version_to_check ? $version_to_check : ( isset( $wp_version ) ? $wp_version : '0' );

		// Clean potential branch suffixes (e.g., 6.4-beta1, 6.4-RC1).
		$clean_version = preg_replace( '/-.*$/', '', $current_version );

		return version_compare( $clean_version, self::MINIMUM_WP_VERSION, '>=' );
	}

	/**
	 * Verify all environment requirements.
	 *
	 * @param string|null $php_version Optional PHP version to test against.
	 * @param string|null $wp_version  Optional WP version to test against.
	 * @return bool True if all requirements are satisfied, false otherwise.
	 */
	public static function check( $php_version = null, $wp_version = null ) {
		return self::is_php_compatible( $php_version ) && self::is_wp_compatible( $wp_version );
	}

	/**
	 * Render administrative notice if requirements are not met.
	 *
	 * Hooked to 'admin_notices' and 'network_admin_notices' safely.
	 *
	 * @param string|null $custom_php_version Optional PHP version for testing.
	 * @param string|null $custom_wp_version  Optional WordPress version for testing.
	 * @return void
	 */
	public static function render_admin_notice( $custom_php_version = null, $custom_wp_version = null ) {
		// Only display for privileged users who can manage plugins.
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$errors = array();

		if ( ! self::is_php_compatible( $custom_php_version ) ) {
			$current_php = null !== $custom_php_version ? $custom_php_version : PHP_VERSION;
			$errors[]    = sprintf(
				/* translators: 1: Required PHP version, 2: Current PHP version */
				esc_html__( 'SEOries Markdown Generator requires PHP version %1$s or higher. Your server is currently running PHP %2$s.', 'seories-markdown-generator' ),
				self::MINIMUM_PHP_VERSION,
				esc_html( $current_php )
			);
		}

		if ( ! self::is_wp_compatible( $custom_wp_version ) ) {
			global $wp_version;
			$current_wp = null !== $custom_wp_version ? $custom_wp_version : ( isset( $wp_version ) ? $wp_version : 'unknown' );

			$errors[] = sprintf(
				/* translators: 1: Required WordPress version, 2: Current WordPress version */
				esc_html__( 'SEOries Markdown Generator requires WordPress version %1$s or higher. Your site is currently running WordPress %2$s.', 'seories-markdown-generator' ),
				self::MINIMUM_WP_VERSION,
				esc_html( $current_wp )
			);
		}

		if ( empty( $errors ) ) {
			return;
		}

		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'SEOries Markdown Generator Plugin Activation Notice:', 'seories-markdown-generator' ); ?></strong>
			</p>
			<ul>
				<?php foreach ( $errors as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}
}
