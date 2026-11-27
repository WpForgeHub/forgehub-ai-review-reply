<?php
/**
 * Plugin Name:       ForgeHub AI Review & Comment Responder
 * Plugin URI:        https://wpforgehub.com/product/ai-review-reply/
 * Description:       BYOK AI comment and WooCommerce review responder. Generate polite reply drafts in one click via OpenAI, Claude, Gemini, or Custom API, plus Pro brand voice, 1-2 star apology templates, and bulk reply queue.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-ai-review-reply
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_ARR_VERSION', '1.0.0' );
define( 'WPFH_ARR_FILE', __FILE__ );
define( 'WPFH_ARR_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_ARR_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_arr_fs' ) ) {
	function wpfh_arr_fs() {
		global $wpfh_arr_fs;

		if ( ! isset( $wpfh_arr_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_arr_fs_config',
				array(
					'id'         => get_option( 'wpfh_arr_fs_id', '' ),
					'public_key' => get_option( 'wpfh_arr_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_ARR_FORCE_PRO' ) && WPFH_ARR_FORCE_PRO;
			$fs_path   = WPFH_ARR_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_arr_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-ai-review-reply',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-ai-review-reply',
							'first-path' => 'options-general.php?page=forgehub-ai-review-reply',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_arr_fs->add_action( 'after_uninstall', 'wpfh_arr_uninstall_cleanup' );
			} else {
				$wpfh_arr_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-ai-review-reply', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-ai-review-reply', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/ai-review-reply/#pricing';
					}
				};
			}
		}

		return $wpfh_arr_fs;
	}

	wpfh_arr_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_arr_uninstall_cleanup() {
	delete_option( 'wpfh_arr_settings' );
	delete_option( 'wpfh_arr_auto_log' );
	delete_option( 'wpfh_arr_review_nudge' );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_arr_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/ai-review-reply/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_arr_fs' ) ) {
		$url = wpfh_arr_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_arr_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_ARR_PATH . 'includes/pro/class-wpfh-arr-pro.php' )
		&& function_exists( 'wpfh_arr_fs' )
		&& wpfh_arr_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_AI_Review_Reply {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AI_Review_Reply|null
	 */
	private static $instance = null;

	/**
	 * Review nudge instance.
	 *
	 * @var WPFH_Review_Nudge|null
	 */
	private $review_nudge = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AI_Review_Reply
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_ARR_FILE ), array( $this, 'action_links' ) );
		register_activation_hook( WPFH_ARR_FILE, array( $this, 'on_activate' ) );
	}

	/**
	 * Initialize default options on first activation.
	 *
	 * @return void
	 */
	public function on_activate() {
		require_once WPFH_ARR_PATH . 'includes/class-wpfh-arr-settings.php';
		if ( false === get_option( WPFH_ARR_Settings::OPTION_NAME, false ) ) {
			add_option( WPFH_ARR_Settings::OPTION_NAME, WPFH_ARR_Settings::get_defaults() );
		}
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_ARR_PATH . 'includes/class-wpfh-review-nudge.php';
		require_once WPFH_ARR_PATH . 'includes/class-wpfh-arr-settings.php';
		require_once WPFH_ARR_PATH . 'includes/class-wpfh-arr-ai.php';
		require_once WPFH_ARR_PATH . 'includes/class-wpfh-arr-admin.php';

		$this->review_nudge = new WPFH_Review_Nudge(
			array(
				'plugin_slug'   => 'forgehub-ai-review-reply',
				'plugin_name'   => 'ForgeHub AI Review & Comment Responder',
				'option_prefix' => 'wpfh_arr',
				'github_url'    => 'https://github.com/WpForgeHub/forgehub-ai-review-reply',
				'min_actions'   => 5,
				'min_days'      => 7,
				'trigger_mode'  => 'or',
				'screens'       => array( 'settings_page_forgehub-ai-review-reply', 'edit-comments', 'product_page_product-reviews' ),
			)
		);
		$this->review_nudge->register();

		WPFH_ARR_Admin::get_instance();

		// <wpfh-pro-only>
		if ( wpfh_arr_is_pro() ) {
			$pro_file = WPFH_ARR_PATH . 'includes/pro/class-wpfh-arr-pro.php';
			if ( file_exists( $pro_file ) ) {
				require_once $pro_file;
				WPFH_ARR_Pro::get_instance();
			}
		}
		// </wpfh-pro-only>
	}

	/**
	 * Return review nudge instance.
	 *
	 * @return WPFH_Review_Nudge|null
	 */
	public function get_review_nudge() {
		return $this->review_nudge;
	}

	/**
	 * Add Settings and calm Priority Support & Pro links to the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url = admin_url( 'options-general.php?page=forgehub-ai-review-reply' );
		$custom_links = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-ai-review-reply' ) . '</a>',
		);

		if ( ! wpfh_arr_is_pro() ) {
			$custom_links[] = '<a href="' . esc_url( wpfh_arr_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Priority Support & Pro', 'forgehub-ai-review-reply' ) . '</a>';
		}

		return array_merge( $custom_links, $links );
	}
}

WPFH_AI_Review_Reply::get_instance();
