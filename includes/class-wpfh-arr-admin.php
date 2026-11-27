<?php
/**
 * Admin Settings Page, Comments Row Action ("AI Reply Draft"), and AJAX Handlers
 * for ForgeHub AI Review & Comment Responder.
 *
 * @package ForgeHub_AI_Review_Reply
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_ARR_Admin
 */
class WPFH_ARR_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_ARR_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_ARR_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'comment_row_actions', array( $this, 'add_comment_row_action' ), 20, 2 );
		add_action( 'wp_ajax_wpfh_arr_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_wpfh_arr_generate_draft', array( $this, 'ajax_generate_draft' ) );
	}

	/**
	 * Register Settings submenu page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'ForgeHub AI Review & Comment Responder', 'forgehub-ai-review-reply' ),
			__( 'AI Review Responder', 'forgehub-ai-review-reply' ),
			'manage_options',
			'forgehub-ai-review-reply',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register WordPress settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_arr_settings_group',
			WPFH_ARR_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_ARR_Settings', 'sanitize' ),
				'default'           => WPFH_ARR_Settings::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS with filemtime() cache busting.
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$allowed_hooks = array(
			'settings_page_forgehub-ai-review-reply',
			'edit-comments.php',
			'product_page_product-reviews',
		);
		if ( ! in_array( $hook, $allowed_hooks, true ) ) {
			return;
		}

		$css_path = WPFH_ARR_PATH . 'assets/css/admin.css';
		$js_path  = WPFH_ARR_PATH . 'assets/js/admin.js';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_ARR_VERSION;
		$js_ver   = file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_ARR_VERSION;

		wp_enqueue_style( 'wpfh-arr-admin', WPFH_ARR_URL . 'assets/css/admin.css', array(), $css_ver );
		wp_enqueue_script( 'wpfh-arr-admin', WPFH_ARR_URL . 'assets/js/admin.js', array( 'jquery' ), $js_ver, true );

		wp_localize_script(
			'wpfh-arr-admin',
			'wpfhArrData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wpfh_arr_ajax_nonce' ),
				'providers' => WPFH_ARR_Settings::get_providers(),
				'isPro'     => wpfh_arr_is_pro(),
				'i18n'      => array(
					'testing'        => __( 'Testing API connection...', 'forgehub-ai-review-reply' ),
					'generating'     => __( 'Generating AI reply draft...', 'forgehub-ai-review-reply' ),
					'draftReady'     => __( 'AI reply draft inserted. Review and click Reply to publish.', 'forgehub-ai-review-reply' ),
					'lowStarNotice'  => __( '1-2 star review detected: Apology & Support escalation template applied.', 'forgehub-ai-review-reply' ),
					'regenerateBtn'  => __( 'Regenerate AI Draft', 'forgehub-ai-review-reply' ),
					'bulkStarting'   => __( 'Loading comments for bulk AI reply queue...', 'forgehub-ai-review-reply' ),
					'bulkStopped'    => __( 'Bulk reply queue stopped by user.', 'forgehub-ai-review-reply' ),
					'bulkDone'       => __( 'Bulk AI reply queue completed.', 'forgehub-ai-review-reply' ),
					'publishing'     => __( 'Publishing saved AI draft...', 'forgehub-ai-review-reply' ),
					'published'      => __( 'Reply published!', 'forgehub-ai-review-reply' ),
					'errorGeneric'   => __( 'An unexpected error occurred.', 'forgehub-ai-review-reply' ),
				),
			)
		);
	}

	/**
	 * Add "AI Reply Draft" action link to every eligible comment row on wp-admin/edit-comments.php.
	 *
	 * @param array      $actions Existing row actions.
	 * @param WP_Comment $comment Current comment object.
	 * @return array
	 */
	public function add_comment_row_action( $actions, $comment ) {
		if ( ! $comment instanceof WP_Comment ) {
			return $actions;
		}
		if ( ! current_user_can( 'moderate_comments' ) && ! current_user_can( 'edit_comment', $comment->comment_ID ) ) {
			return $actions;
		}
		if ( in_array( $comment->comment_approved, array( 'spam', 'trash' ), true ) ) {
			return $actions;
		}

		$saved_draft = (string) get_comment_meta( (int) $comment->comment_ID, '_wpfh_arr_auto_draft', true );
		$btn_label   = __( 'AI Reply Draft', 'forgehub-ai-review-reply' );

		$actions['wpfh_ai_reply'] = sprintf(
			'<button type="button" class="button-link wpfh-arr-draft-btn" data-comment-id="%d" data-post-id="%d" data-saved-draft="%s">%s</button>',
			(int) $comment->comment_ID,
			(int) $comment->comment_post_ID,
			esc_attr( $saved_draft ),
			esc_html( $btn_label )
		);

		return $actions;
	}

	/**
	 * Render the Settings admin page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = WPFH_ARR_Settings::get_all();
		$providers = WPFH_ARR_Settings::get_providers();
		$tones     = WPFH_ARR_Settings::get_tones();
		$lengths   = WPFH_ARR_Settings::get_lengths();
		$is_pro    = wpfh_arr_is_pro();
		$has_key   = ! empty( $settings['api_key'] );
		?>
		<div class="wrap wpfh-arr-wrap">
			<div class="wpfh-arr-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub AI Review & Comment Responder', 'forgehub-ai-review-reply' ); ?></h1>
					<p class="wpfh-arr-subtitle">
						<?php esc_html_e( 'Generate polite, context-aware reply drafts directly inside the Comments screen using your own AI API key (BYOK). Zero server bloat and zero monthly word markups.', 'forgehub-ai-review-reply' ); ?>
					</p>
				</div>
				<span class="wpfh-arr-edition-pill <?php echo $is_pro ? 'is-pro' : 'is-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-ai-review-reply' ) : esc_html__( 'Free Edition', 'forgehub-ai-review-reply' ); ?>
				</span>
			</div>

			<form method="post" action="options.php" class="wpfh-arr-card">
				<?php settings_fields( 'wpfh_arr_settings_group' ); ?>
				<input type="hidden" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[keep_existing_key]" value="1" />

				<h2><?php esc_html_e( '1. BYOK AI Provider & Model Settings', 'forgehub-ai-review-reply' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wpfh-arr-provider"><?php esc_html_e( 'AI Provider', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<select id="wpfh-arr-provider" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[provider]" class="regular-text">
								<?php foreach ( $providers as $key => $info ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['provider'], $key ); ?>>
										<?php echo esc_html( $info['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-arr-api-key"><?php esc_html_e( 'API Key (BYOK)', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<input type="password" id="wpfh-arr-api-key" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[api_key]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( 'Saved (leave blank to keep current key)', 'forgehub-ai-review-reply' ) : esc_attr__( 'sk-... / AIza... / sk-ant-...', 'forgehub-ai-review-reply' ); ?>" />
							<button type="button" id="wpfh-arr-test-btn" class="button button-secondary">
								<?php esc_html_e( 'Test API Connection', 'forgehub-ai-review-reply' ); ?>
							</button>
							<span id="wpfh-arr-test-status" class="wpfh-arr-inline-status" aria-live="polite"></span>
							<p class="description">
								<?php esc_html_e( 'Stored locally in your site database and sent directly to your chosen provider. Zero third-party proxy.', 'forgehub-ai-review-reply' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-arr-model"><?php esc_html_e( 'Preset Model', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<select id="wpfh-arr-model" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[model]" class="regular-text">
								<?php
								$cur_models = isset( $providers[ $settings['provider'] ]['models'] ) ? $providers[ $settings['provider'] ]['models'] : array( 'gpt-4o-mini' );
								foreach ( $cur_models as $m ) :
									?>
									<option value="<?php echo esc_attr( $m ); ?>" <?php selected( $settings['model'], $m ); ?>>
										<?php echo esc_html( $m ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-arr-custom-model"><?php esc_html_e( 'Custom Model Override', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<input type="text" id="wpfh-arr-custom-model" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[custom_model]" value="<?php echo esc_attr( $settings['custom_model'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Optional: enter any model ID (e.g. gpt-4.1-mini)', 'forgehub-ai-review-reply' ); ?>" />
						</td>
					</tr>
					<tr class="wpfh-arr-custom-ep-row" <?php echo 'custom' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
						<th scope="row"><label for="wpfh-arr-custom-endpoint"><?php esc_html_e( 'Custom Endpoint URL', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<input type="url" id="wpfh-arr-custom-endpoint" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[custom_endpoint]" value="<?php echo esc_attr( $settings['custom_endpoint'] ); ?>" class="regular-text" placeholder="https://openrouter.ai/api/v1/chat/completions" />
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( '2. Reply Style & Context Settings', 'forgehub-ai-review-reply' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wpfh-arr-tone"><?php esc_html_e( 'Default Reply Tone', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<select id="wpfh-arr-tone" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[reply_tone]" class="regular-text">
								<?php foreach ( $tones as $tone_key => $tone_label ) : ?>
									<option value="<?php echo esc_attr( $tone_key ); ?>" <?php selected( $settings['reply_tone'], $tone_key ); ?>>
										<?php echo esc_html( $tone_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-arr-length"><?php esc_html_e( 'Reply Length', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<select id="wpfh-arr-length" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[reply_length]" class="regular-text">
								<?php foreach ( $lengths as $len_key => $len_label ) : ?>
									<option value="<?php echo esc_attr( $len_key ); ?>" <?php selected( $settings['reply_length'], $len_key ); ?>>
										<?php echo esc_html( $len_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-arr-language"><?php esc_html_e( 'Reply Language', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<input type="text" id="wpfh-arr-language" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[reply_language]" value="<?php echo esc_attr( $settings['reply_language'] ); ?>" class="regular-text" placeholder="auto" />
							<p class="description">
								<?php esc_html_e( 'Use "auto" to automatically match the commenter\'s language, or enter a specific language (e.g. English, Turkish, German).', 'forgehub-ai-review-reply' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-arr-signature"><?php esc_html_e( 'Sign-off / Signature', 'forgehub-ai-review-reply' ); ?></label></th>
						<td>
							<input type="text" id="wpfh-arr-signature" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[signature]" value="<?php echo esc_attr( $settings['signature'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Optional, e.g. Best regards, The Support Team', 'forgehub-ai-review-reply' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Context Options', 'forgehub-ai-review-reply' ); ?></th>
						<td>
							<label class="wpfh-arr-check">
								<input type="checkbox" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[include_post_context]" value="1" <?php checked( ! empty( $settings['include_post_context'] ), true ); ?> />
								<?php esc_html_e( 'Include the post or product title as context for more accurate replies', 'forgehub-ai-review-reply' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php
				/**
				 * Allow Pro module to inject WooCommerce Brand Voice & 1-2 Star Apology settings inside the main form.
				 *
				 * @param array $settings Current settings.
				 */
				do_action( 'wpfh_arr_settings_form_extra', $settings );
				?>

				<?php submit_button( __( 'Save Settings', 'forgehub-ai-review-reply' ) ); ?>
			</form>

			<?php
			/**
			 * Allow Pro module to render the Bulk Comment & Review Reply Queue workspace below the form.
			 *
			 * @param array $settings Current settings.
			 */
			do_action( 'wpfh_arr_after_settings_form', $settings );
			?>

			<?php if ( ! $is_pro ) : ?>
				<div class="wpfh-arr-footer-note">
					<?php esc_html_e( 'Running a WooCommerce store? Need custom Brand Voice for product reviews, automatic 1-2 star apology & support escalation templates, and a Bulk AJAX Reply Queue?', 'forgehub-ai-review-reply' ); ?>
					<a href="<?php echo esc_url( wpfh_arr_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Explore Priority Support & Pro', 'forgehub-ai-review-reply' ); ?> &rarr;
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AJAX handler: Test BYOK AI connection.
	 *
	 * @return void
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'wpfh_arr_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-review-reply' ) ), 403 );
		}

		$override = array();
		if ( isset( $_POST['provider'] ) ) {
			$override['provider'] = sanitize_key( wp_unslash( $_POST['provider'] ) );
		}
		if ( isset( $_POST['api_key'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) ) {
			$override['api_key'] = trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) );
		}
		if ( isset( $_POST['model'] ) ) {
			$override['model'] = sanitize_text_field( wp_unslash( $_POST['model'] ) );
		}
		if ( isset( $_POST['custom_model'] ) ) {
			$override['custom_model'] = sanitize_text_field( wp_unslash( $_POST['custom_model'] ) );
		}
		if ( isset( $_POST['custom_endpoint'] ) ) {
			$override['custom_endpoint'] = esc_url_raw( wp_unslash( $_POST['custom_endpoint'] ) );
		}

		$res = WPFH_ARR_AI::test_connection( $override );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				/* translators: 1: Provider name, 2: Model ID */
				'message' => sprintf( __( 'Connected to %1$s (%2$s).', 'forgehub-ai-review-reply' ), $res['provider'], $res['model'] ),
			)
		);
	}

	/**
	 * AJAX handler: Generate AI Reply Draft for a comment ID.
	 *
	 * @return void
	 */
	public function ajax_generate_draft() {
		check_ajax_referer( 'wpfh_arr_ajax_nonce', 'nonce' );

		$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
		if ( $comment_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid comment ID.', 'forgehub-ai-review-reply' ) ) );
		}

		if ( ! current_user_can( 'moderate_comments' ) && ! current_user_can( 'edit_comment', $comment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to reply to this comment.', 'forgehub-ai-review-reply' ) ), 403 );
		}

		$res = WPFH_ARR_AI::generate_reply_draft( $comment_id );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		wp_send_json_success( $res );
	}
}
