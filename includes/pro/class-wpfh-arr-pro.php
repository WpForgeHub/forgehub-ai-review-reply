<?php
/**
 * Pro Module for ForgeHub AI Review & Comment Responder.
 *
 * Provides:
 * 1. WooCommerce Product Reviews Brand Voice & Auto-Draft on new review submission.
 * 2. 1-2 Star Negative Review Apology & Support Escalation Template.
 * 3. Bulk AJAX Comment & Review Reply Queue (save draft or publish replies).
 *
 * @package ForgeHub_AI_Review_Reply
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_ARR_Pro
 */
class WPFH_ARR_Pro {

	const LOG_OPTION = 'wpfh_arr_auto_log';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_ARR_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_ARR_Pro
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
		add_filter( 'wpfh_arr_system_prompt', array( $this, 'apply_brand_voice_and_apology' ), 10, 2 );
		add_action( 'wpfh_arr_settings_form_extra', array( $this, 'render_pro_settings' ) );
		add_action( 'wpfh_arr_after_settings_form', array( $this, 'render_bulk_queue_workspace' ) );
		add_action( 'comment_post', array( $this, 'maybe_schedule_auto_draft' ), 20, 3 );
		add_action( 'wpfh_arr_auto_draft_event', array( $this, 'run_scheduled_auto_draft' ), 10, 1 );
		add_filter( 'comment_text', array( $this, 'append_saved_draft_badge' ), 30, 2 );

		add_action( 'wp_ajax_wpfh_arr_pro_get_queue', array( $this, 'ajax_get_bulk_queue' ) );
		add_action( 'wp_ajax_wpfh_arr_pro_process_item', array( $this, 'ajax_process_bulk_item' ) );
		add_action( 'wp_ajax_wpfh_arr_pro_publish_draft', array( $this, 'ajax_publish_saved_draft' ) );
	}

	/**
	 * Enhance the AI system prompt with WooCommerce Brand Voice and 1-2 Star Apology Escalation rules.
	 *
	 * @param string $system_prompt Base system prompt.
	 * @param array  $context       Comment, post, rating, and settings context.
	 * @return string
	 */
	public function apply_brand_voice_and_apology( $system_prompt, $context ) {
		$settings   = isset( $context['settings'] ) && is_array( $context['settings'] ) ? $context['settings'] : WPFH_ARR_Settings::get_all();
		$is_woo_rev = ! empty( $context['is_woo_rev'] );
		$rating     = isset( $context['rating'] ) ? (int) $context['rating'] : 0;

		if ( ! empty( $settings['pro_brand_name'] ) ) {
			$system_prompt .= 'BRAND NAME: ' . sanitize_text_field( $settings['pro_brand_name'] ) . "\n";
		}

		if ( ! empty( $settings['pro_brand_voice'] ) ) {
			$system_prompt .= "BRAND VOICE & STORE GUIDELINES (STRICT):\n" . sanitize_textarea_field( $settings['pro_brand_voice'] ) . "\n";
		}

		if ( $is_woo_rev && $rating > 0 && $rating <= 2 && ! empty( $settings['pro_low_rating_enabled'] ) ) {
			$template      = ! empty( $settings['pro_apology_template'] ) ? (string) $settings['pro_apology_template'] : '';
			$author_name   = isset( $context['author_name'] ) ? (string) $context['author_name'] : '';
			$product_title = isset( $context['post_title'] ) ? (string) $context['post_title'] : '';
			$support_email = ! empty( $settings['pro_support_email'] ) ? sanitize_email( $settings['pro_support_email'] ) : get_option( 'admin_email' );
			$support_url   = ! empty( $settings['pro_support_url'] ) ? esc_url_raw( $settings['pro_support_url'] ) : home_url( '/' );

			$filled = str_replace(
				array( '{author}', '{product}', '{rating}', '{support_email}', '{support_url}' ),
				array( $author_name, $product_title, (string) $rating, $support_email, $support_url ),
				$template
			);

			$system_prompt .= "LOW-RATING (1-2 STAR) APOLOGY & SUPPORT ESCALATION PROTOCOL (MANDATORY):\n";
			$system_prompt .= "This customer left a {$rating}-star negative WooCommerce product review. Follow these instructions closely:\n";
			$system_prompt .= $filled . "\n";
			if ( '' !== $support_email ) {
				$system_prompt .= "Include direct support email: {$support_email}\n";
			}
			if ( '' !== $support_url ) {
				$system_prompt .= "Include support contact link: {$support_url}\n";
			}
		}

		return $system_prompt;
	}

	/**
	 * Render Pro WooCommerce Brand Voice & 1-2 Star Apology settings inside the main form.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	public function render_pro_settings( $settings ) {
		?>
		<h2><?php esc_html_e( '3. Pro WooCommerce Brand Voice & 1-2 Star Apology Template', 'forgehub-ai-review-reply' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="wpfh-arr-pro-brand-name"><?php esc_html_e( 'Store / Brand Name', 'forgehub-ai-review-reply' ); ?></label></th>
				<td>
					<input type="text" id="wpfh-arr-pro-brand-name" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[pro_brand_name]" value="<?php echo esc_attr( $settings['pro_brand_name'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpfh-arr-pro-brand-voice"><?php esc_html_e( 'Brand Voice & Guidelines', 'forgehub-ai-review-reply' ); ?></label></th>
				<td>
					<textarea id="wpfh-arr-pro-brand-voice" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[pro_brand_voice]" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Speak as an eco-friendly skincare boutique. Mention our 30-day satisfaction guarantee when relevant.', 'forgehub-ai-review-reply' ); ?>"><?php echo esc_textarea( $settings['pro_brand_voice'] ); ?></textarea>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-Draft on New WooCommerce Review', 'forgehub-ai-review-reply' ); ?></th>
				<td>
					<label class="wpfh-arr-check">
						<input type="checkbox" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[pro_woo_auto_draft]" value="1" <?php checked( ! empty( $settings['pro_woo_auto_draft'] ), true ); ?> />
						<?php esc_html_e( 'Automatically generate and save an AI reply draft whenever a new WooCommerce product review is posted', 'forgehub-ai-review-reply' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( '1-2 Star Apology & Support Escalation', 'forgehub-ai-review-reply' ); ?></th>
				<td>
					<label class="wpfh-arr-check">
						<input type="checkbox" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[pro_low_rating_enabled]" value="1" <?php checked( ! empty( $settings['pro_low_rating_enabled'] ), true ); ?> />
						<?php esc_html_e( 'Automatically switch to the Apology & Support Escalation template for 1-star and 2-star reviews', 'forgehub-ai-review-reply' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpfh-arr-pro-support-email"><?php esc_html_e( 'Support Email', 'forgehub-ai-review-reply' ); ?></label></th>
				<td>
					<input type="email" id="wpfh-arr-pro-support-email" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[pro_support_email]" value="<?php echo esc_attr( $settings['pro_support_email'] ); ?>" class="regular-text" placeholder="support@example.com" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpfh-arr-pro-support-url"><?php esc_html_e( 'Support / Helpdesk URL', 'forgehub-ai-review-reply' ); ?></label></th>
				<td>
					<input type="url" id="wpfh-arr-pro-support-url" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[pro_support_url]" value="<?php echo esc_attr( $settings['pro_support_url'] ); ?>" class="regular-text" placeholder="https://example.com/support" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wpfh-arr-pro-apology-tpl"><?php esc_html_e( '1-2 Star Apology Instructions', 'forgehub-ai-review-reply' ); ?></label></th>
				<td>
					<textarea id="wpfh-arr-pro-apology-tpl" name="<?php echo esc_attr( WPFH_ARR_Settings::OPTION_NAME ); ?>[pro_apology_template]" rows="4" class="large-text"><?php echo esc_textarea( $settings['pro_apology_template'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Available placeholders: {author}, {product}, {rating}, {support_email}, {support_url}', 'forgehub-ai-review-reply' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render Pro Bulk Comment & Review Reply Queue workspace card.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	public function render_bulk_queue_workspace( $settings ) {
		unset( $settings );
		?>
		<div class="wpfh-arr-card" id="wpfh-arr-bulk-workspace">
			<h2><?php esc_html_e( 'Pro Bulk Comment & WooCommerce Review Reply Queue', 'forgehub-ai-review-reply' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Process unanswered comments and product reviews safely one item per AJAX request with live progress tracking. Choose whether to save AI drafts for moderation or publish replies immediately.', 'forgehub-ai-review-reply' ); ?>
			</p>
			<div class="wpfh-arr-bulk-controls">
				<div>
					<label for="wpfh-arr-bulk-scope"><strong><?php esc_html_e( 'Target Comments', 'forgehub-ai-review-reply' ); ?></strong></label>
					<select id="wpfh-arr-bulk-scope">
						<option value="unanswered"><?php esc_html_e( 'All Unanswered Comments & Reviews', 'forgehub-ai-review-reply' ); ?></option>
						<option value="woo_reviews"><?php esc_html_e( 'Unanswered WooCommerce Product Reviews Only', 'forgehub-ai-review-reply' ); ?></option>
						<option value="low_rating"><?php esc_html_e( 'Unanswered 1-2 Star Reviews Only', 'forgehub-ai-review-reply' ); ?></option>
					</select>
				</div>
				<div>
					<label for="wpfh-arr-bulk-mode"><strong><?php esc_html_e( 'Action Mode', 'forgehub-ai-review-reply' ); ?></strong></label>
					<select id="wpfh-arr-bulk-mode">
						<option value="save_draft"><?php esc_html_e( 'Save AI Reply Draft (Review before publishing)', 'forgehub-ai-review-reply' ); ?></option>
						<option value="publish_reply"><?php esc_html_e( 'Auto-Publish AI Reply Immediately', 'forgehub-ai-review-reply' ); ?></option>
					</select>
				</div>
				<div>
					<label for="wpfh-arr-bulk-limit"><strong><?php esc_html_e( 'Max Batch Size', 'forgehub-ai-review-reply' ); ?></strong></label>
					<input type="number" id="wpfh-arr-bulk-limit" value="20" min="1" max="100" class="small-text" />
				</div>
				<div class="wpfh-arr-bulk-actions">
					<button type="button" id="wpfh-arr-bulk-start" class="button button-primary">
						<?php esc_html_e( 'Start Bulk Reply Queue', 'forgehub-ai-review-reply' ); ?>
					</button>
					<button type="button" id="wpfh-arr-bulk-stop" class="button button-secondary" disabled="disabled">
						<?php esc_html_e( 'Stop Queue', 'forgehub-ai-review-reply' ); ?>
					</button>
				</div>
			</div>

			<div class="wpfh-arr-progress-wrap" id="wpfh-arr-bulk-progress-wrap" style="display:none;">
				<div class="wpfh-arr-progress-bar"><div id="wpfh-arr-bulk-progress-fill" style="width:0%;"></div></div>
				<p id="wpfh-arr-bulk-status"></p>
				<ul id="wpfh-arr-bulk-log" class="wpfh-arr-log"></ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Schedule automatic AI reply draft when a new WooCommerce product review is posted.
	 *
	 * @param int        $comment_id       Comment ID.
	 * @param int|string $comment_approved Approval status.
	 * @param array      $commentdata      Raw comment data.
	 * @return void
	 */
	public function maybe_schedule_auto_draft( $comment_id, $comment_approved, $commentdata ) {
		if ( 'spam' === (string) $comment_approved || 'trash' === (string) $comment_approved ) {
			return;
		}
		if ( ! empty( $commentdata['comment_parent'] ) ) {
			return;
		}

		$settings = WPFH_ARR_Settings::get_all();
		if ( empty( $settings['pro_woo_auto_draft'] ) || empty( $settings['api_key'] ) ) {
			return;
		}

		$post_id = isset( $commentdata['comment_post_ID'] ) ? absint( $commentdata['comment_post_ID'] ) : 0;
		$is_woo  = ( 'product' === get_post_type( $post_id ) ) || ( isset( $commentdata['comment_type'] ) && 'review' === $commentdata['comment_type'] );
		if ( ! $is_woo ) {
			return;
		}

		if ( ! wp_next_scheduled( 'wpfh_arr_auto_draft_event', array( (int) $comment_id ) ) ) {
			wp_schedule_single_event( time() + 10, 'wpfh_arr_auto_draft_event', array( (int) $comment_id ) );
		}
	}

	/**
	 * Execute scheduled auto-draft generation for a WooCommerce product review.
	 *
	 * @param int $comment_id Target comment ID.
	 * @return void
	 */
	public function run_scheduled_auto_draft( $comment_id ) {
		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return;
		}

		$res = WPFH_ARR_AI::generate_reply_draft( $comment_id );
		$log = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		if ( is_wp_error( $res ) ) {
			$log[] = array(
				'time'       => current_time( 'mysql' ),
				'comment_id' => $comment_id,
				'status'     => 'error',
				'message'    => $res->get_error_message(),
			);
		} else {
			update_comment_meta( $comment_id, '_wpfh_arr_auto_draft', $res['draft'] );
			$log[] = array(
				'time'       => current_time( 'mysql' ),
				'comment_id' => $comment_id,
				'status'     => 'ok',
				'message'    => ! empty( $res['is_low_star'] ) ? 'low_star_draft_saved' : 'draft_saved',
			);
		}

		update_option( self::LOG_OPTION, array_slice( $log, -50 ), false );
	}

	/**
	 * Display a calm saved AI draft preview box inside wp-admin Comments list when a Pro draft exists.
	 *
	 * @param string          $comment_text Rendered comment text.
	 * @param WP_Comment|null $comment      Comment object.
	 * @return string
	 */
	public function append_saved_draft_badge( $comment_text, $comment = null ) {
		if ( ! is_admin() || ! $comment instanceof WP_Comment ) {
			return $comment_text;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'edit-comments', 'product_page_product-reviews' ), true ) ) {
			return $comment_text;
		}

		$saved_draft = (string) get_comment_meta( (int) $comment->comment_ID, '_wpfh_arr_auto_draft', true );
		if ( '' === trim( $saved_draft ) ) {
			return $comment_text;
		}

		$box  = '<div class="wpfh-arr-saved-draft-box">';
		$box .= '<div class="wpfh-arr-saved-draft-head">';
		$box .= '<strong>' . esc_html__( 'Saved AI Reply Draft (Pro)', 'forgehub-ai-review-reply' ) . '</strong>';
		$box .= '<button type="button" class="button button-small wpfh-arr-publish-saved-btn" data-comment-id="' . esc_attr( (string) $comment->comment_ID ) . '">';
		$box .= esc_html__( 'Publish Draft Reply', 'forgehub-ai-review-reply' );
		$box .= '</button>';
		$box .= '</div>';
		$box .= '<p class="wpfh-arr-saved-draft-text">' . esc_html( $saved_draft ) . '</p>';
		$box .= '</div>';

		return $comment_text . $box;
	}

	/**
	 * AJAX handler: Build list of unanswered comments/reviews for the Pro Bulk Reply Queue.
	 *
	 * @return void
	 */
	public function ajax_get_bulk_queue() {
		check_ajax_referer( 'wpfh_arr_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-review-reply' ) ), 403 );
		}

		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'unanswered';
		$limit = isset( $_POST['limit'] ) ? min( 100, max( 1, absint( wp_unslash( $_POST['limit'] ) ) ) ) : 20;

		$args = array(
			'status'  => 'approve',
			'parent'  => 0,
			'number'  => $limit * 3,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		);

		if ( 'woo_reviews' === $scope || 'low_rating' === $scope ) {
			$args['post_type'] = 'product';
		}

		$comments = get_comments( $args );
		$items    = array();

		foreach ( $comments as $c ) {
			if ( count( $items ) >= $limit ) {
				break;
			}

			// Skip comments that already have an admin/child reply.
			$children = get_comments(
				array(
					'parent' => (int) $c->comment_ID,
					'count'  => true,
					'status' => 'approve',
				)
			);
			if ( (int) $children > 0 ) {
				continue;
			}

			$rating_raw = get_comment_meta( (int) $c->comment_ID, 'rating', true );
			$rating     = is_numeric( $rating_raw ) ? (int) $rating_raw : 0;

			if ( 'low_rating' === $scope && ( $rating <= 0 || $rating > 2 ) ) {
				continue;
			}

			$items[] = array(
				'id'      => (int) $c->comment_ID,
				'author'  => sanitize_text_field( (string) $c->comment_author ),
				'rating'  => $rating,
				'excerpt' => wp_trim_words( wp_strip_all_tags( (string) $c->comment_content ), 12 ),
			);
		}

		wp_send_json_success(
			array(
				'items' => $items,
				'total' => count( $items ),
			)
		);
	}

	/**
	 * AJAX handler: Generate (and optionally publish) AI reply for one queued comment.
	 *
	 * @return void
	 */
	public function ajax_process_bulk_item() {
		check_ajax_referer( 'wpfh_arr_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-review-reply' ) ), 403 );
		}

		$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
		$mode       = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'save_draft';

		if ( $comment_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid comment ID.', 'forgehub-ai-review-reply' ) ) );
		}

		$res = WPFH_ARR_AI::generate_reply_draft( $comment_id );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		if ( 'publish_reply' === $mode ) {
			$reply_id = self::insert_admin_reply( $comment_id, $res['draft'] );
			if ( is_wp_error( $reply_id ) ) {
				wp_send_json_error( array( 'message' => $reply_id->get_error_message() ) );
			}
			delete_comment_meta( $comment_id, '_wpfh_arr_auto_draft' );
			$res['published_reply_id'] = (int) $reply_id;
			$res['mode']               = 'publish_reply';
		} else {
			update_comment_meta( $comment_id, '_wpfh_arr_auto_draft', $res['draft'] );
			$res['mode'] = 'save_draft';
		}

		wp_send_json_success( $res );
	}

	/**
	 * AJAX handler: Publish a previously saved Pro AI reply draft directly from Comments list.
	 *
	 * @return void
	 */
	public function ajax_publish_saved_draft() {
		check_ajax_referer( 'wpfh_arr_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-review-reply' ) ), 403 );
		}

		$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
		if ( $comment_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid comment ID.', 'forgehub-ai-review-reply' ) ) );
		}

		$draft = (string) get_comment_meta( $comment_id, '_wpfh_arr_auto_draft', true );
		if ( '' === trim( $draft ) ) {
			wp_send_json_error( array( 'message' => __( 'No saved AI draft found for this comment.', 'forgehub-ai-review-reply' ) ) );
		}

		$reply_id = self::insert_admin_reply( $comment_id, $draft );
		if ( is_wp_error( $reply_id ) ) {
			wp_send_json_error( array( 'message' => $reply_id->get_error_message() ) );
		}

		delete_comment_meta( $comment_id, '_wpfh_arr_auto_draft' );

		wp_send_json_success(
			array(
				'reply_id' => (int) $reply_id,
				'message'  => __( 'Reply published successfully.', 'forgehub-ai-review-reply' ),
			)
		);
	}

	/**
	 * Insert an approved child comment reply authored by the current admin user.
	 *
	 * @param int    $parent_comment_id Parent comment ID.
	 * @param string $reply_text        Reply content.
	 * @return int|WP_Error
	 */
	private static function insert_admin_reply( $parent_comment_id, $reply_text ) {
		$parent = get_comment( absint( $parent_comment_id ) );
		if ( ! $parent ) {
			return new WP_Error( 'wpfh_arr_parent_missing', __( 'Parent comment not found.', 'forgehub-ai-review-reply' ) );
		}

		$user = wp_get_current_user();
		$data = array(
			'comment_post_ID'      => (int) $parent->comment_post_ID,
			'comment_parent'       => (int) $parent->comment_ID,
			'comment_content'      => sanitize_textarea_field( $reply_text ),
			'comment_approved'     => 1,
			'user_id'              => $user && $user->ID ? (int) $user->ID : 0,
			'comment_author'       => $user && $user->display_name ? $user->display_name : get_bloginfo( 'name' ),
			'comment_author_email' => $user && $user->user_email ? $user->user_email : get_option( 'admin_email' ),
			'comment_author_url'   => home_url( '/' ),
		);

		$reply_id = wp_insert_comment( wp_slash( $data ) );
		if ( ! $reply_id ) {
			return new WP_Error( 'wpfh_arr_insert_failed', __( 'Could not save the reply comment.', 'forgehub-ai-review-reply' ) );
		}

		return (int) $reply_id;
	}
}
