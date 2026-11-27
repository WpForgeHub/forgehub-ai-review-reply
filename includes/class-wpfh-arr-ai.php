<?php
/**
 * BYOK Multi-AI Reply Draft Engine for ForgeHub AI Review & Comment Responder.
 *
 * Supports OpenAI, Anthropic Claude, Google Gemini, and Custom OpenAI-Compatible
 * endpoints for generating polite, context-aware comment and product review replies.
 *
 * @package ForgeHub_AI_Review_Reply
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_ARR_AI
 */
class WPFH_ARR_AI {

	/**
	 * Test the configured BYOK AI API connection.
	 *
	 * @param array|null $override Optional unsaved settings override.
	 * @return array|WP_Error
	 */
	public static function test_connection( $override = null ) {
		$settings = is_array( $override ) ? wp_parse_args( $override, WPFH_ARR_Settings::get_all() ) : WPFH_ARR_Settings::get_all();
		if ( empty( $settings['api_key'] ) && 'custom' !== $settings['provider'] ) {
			return new WP_Error( 'wpfh_arr_no_key', __( 'Please enter an API key before testing the connection.', 'forgehub-ai-review-reply' ) );
		}

		$system = 'You are a concise connection test responder. Reply with a short one-sentence confirmation: "Connection OK."';
		$user   = 'Confirm API connectivity.';
		$resp   = self::call_provider( $settings, $system, $user, 80 );

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		return array(
			'provider' => $settings['provider'],
			'model'    => WPFH_ARR_Settings::get_active_model( $settings ),
			'reply'    => wp_trim_words( wp_strip_all_tags( $resp ), 20 ),
		);
	}

	/**
	 * Generate a polite, context-aware AI reply draft for a WordPress comment or WooCommerce review.
	 *
	 * @param int   $comment_id Target comment ID.
	 * @param array $options    Optional overrides (tone, length, language).
	 * @return array|WP_Error
	 */
	public static function generate_reply_draft( $comment_id, $options = array() ) {
		$comment = get_comment( absint( $comment_id ) );
		if ( ! $comment ) {
			return new WP_Error( 'wpfh_arr_invalid_comment', __( 'Comment could not be found.', 'forgehub-ai-review-reply' ) );
		}

		$settings = WPFH_ARR_Settings::get_all();
		if ( empty( $settings['api_key'] ) && 'custom' !== $settings['provider'] ) {
			return new WP_Error( 'wpfh_arr_no_key', __( 'API key is not configured. Open Settings > AI Review Responder to add your BYOK API key.', 'forgehub-ai-review-reply' ) );
		}

		$post         = get_post( (int) $comment->comment_post_ID );
		$post_title   = $post ? wp_strip_all_tags( $post->post_title ) : '';
		$post_type    = $post ? (string) $post->post_type : 'post';
		$is_woo_rev   = ( 'product' === $post_type || 'review' === $comment->comment_type );
		$rating_raw   = get_comment_meta( (int) $comment->comment_ID, 'rating', true );
		$rating       = is_numeric( $rating_raw ) ? (int) $rating_raw : 0;
		$author_name  = '' !== trim( (string) $comment->comment_author ) ? sanitize_text_field( $comment->comment_author ) : __( 'there', 'forgehub-ai-review-reply' );
		$comment_text = trim( wp_strip_all_tags( (string) $comment->comment_content ) );

		if ( '' === $comment_text ) {
			return new WP_Error( 'wpfh_arr_empty_comment', __( 'The selected comment has no text content to reply to.', 'forgehub-ai-review-reply' ) );
		}

		$tone     = ! empty( $options['tone'] ) ? sanitize_key( $options['tone'] ) : $settings['reply_tone'];
		$length   = ! empty( $options['length'] ) ? sanitize_key( $options['length'] ) : $settings['reply_length'];
		$language = ! empty( $options['language'] ) ? sanitize_text_field( $options['language'] ) : $settings['reply_language'];

		$length_guide = '2-4 concise sentences';
		if ( 'short' === $length ) {
			$length_guide = '1-2 brief sentences';
		} elseif ( 'detailed' === $length ) {
			$length_guide = '4-6 thoughtful sentences';
		}

		$lang_instruction = ( 'auto' === strtolower( $language ) || '' === $language )
			? 'Reply in the exact same language as the commenter.'
			: sprintf( 'Write the reply in %s.', $language );

		$site_name      = wp_strip_all_tags( get_bloginfo( 'name' ) );
		$system_prompt  = "You are a helpful, polite community manager for \"{$site_name}\".\n";
		$system_prompt .= "Write a ready-to-publish reply to a reader comment or customer review.\n";
		$system_prompt .= "RULES:\n";
		$system_prompt .= "1. Tone: {$tone}. Length: {$length_guide}.\n";
		$system_prompt .= "2. {$lang_instruction}\n";
		$system_prompt .= "3. Address the commenter naturally by name if appropriate, reference what they actually said, and avoid generic robotic filler.\n";
		$system_prompt .= "4. Output ONLY the plain reply text (no quotes around the whole message, no subject line, no markdown code fences).\n";

		if ( ! empty( $settings['signature'] ) ) {
			$system_prompt .= '5. End the reply with this sign-off: ' . sanitize_text_field( $settings['signature'] ) . "\n";
		}

		$context = array(
			'comment'      => $comment,
			'post'         => $post,
			'is_woo_rev'   => $is_woo_rev,
			'rating'       => $rating,
			'author_name'  => $author_name,
			'post_title'   => $post_title,
			'settings'     => $settings,
			'is_escalated' => false,
		);

		/**
		 * Filter the system prompt before sending it to the AI provider (used by Pro Brand Voice & 1-2 Star Apology Template).
		 *
		 * @param string $system_prompt System instruction text.
		 * @param array  $context       Comment, post, rating, and settings context.
		 */
		$system_prompt = apply_filters( 'wpfh_arr_system_prompt', $system_prompt, $context );

		$user_lines   = array();
		$user_lines[] = 'Commenter Name: ' . $author_name;
		if ( ! empty( $settings['include_post_context'] ) && '' !== $post_title ) {
			$label        = $is_woo_rev ? 'WooCommerce Product' : 'Post / Page Title';
			$user_lines[] = $label . ': ' . $post_title;
		}
		if ( $is_woo_rev && $rating > 0 ) {
			$user_lines[] = sprintf( 'Star Rating: %d / 5', $rating );
		}
		$user_lines[] = "Comment Content:\n" . $comment_text;

		$user_prompt = implode( "\n", $user_lines );

		/**
		 * Filter the user prompt sent to the AI provider.
		 *
		 * @param string $user_prompt User prompt text.
		 * @param array  $context     Comment, post, rating, and settings context.
		 */
		$user_prompt = apply_filters( 'wpfh_arr_user_prompt', $user_prompt, $context );

		$raw_reply = self::call_provider( $settings, $system_prompt, $user_prompt, 500 );

		if ( is_wp_error( $raw_reply ) ) {
			$nudge = WPFH_AI_Review_Reply::get_instance()->get_review_nudge();
			if ( $nudge ) {
				$nudge->record_error();
			}
			return $raw_reply;
		}

		$draft = self::clean_reply_text( $raw_reply );
		if ( '' === $draft ) {
			return new WP_Error( 'wpfh_arr_empty_reply', __( 'The AI provider returned an empty reply draft.', 'forgehub-ai-review-reply' ) );
		}

		$nudge = WPFH_AI_Review_Reply::get_instance()->get_review_nudge();
		if ( $nudge ) {
			$nudge->record_success();
		}

		$result = array(
			'comment_id'   => (int) $comment->comment_ID,
			'post_id'      => (int) $comment->comment_post_ID,
			'draft'        => $draft,
			'is_woo_rev'   => $is_woo_rev,
			'rating'       => $rating,
			'is_low_star'  => ( $is_woo_rev && $rating > 0 && $rating <= 2 ),
			'provider'     => $settings['provider'],
			'model'        => WPFH_ARR_Settings::get_active_model( $settings ),
		);

		/**
		 * Fires after an AI reply draft is successfully generated.
		 *
		 * @param array      $result  Draft result payload.
		 * @param WP_Comment $comment Target comment object.
		 */
		do_action( 'wpfh_arr_after_generate_draft', $result, $comment );

		return $result;
	}

	/**
	 * Clean surrounding markdown fences or stray quotes from model output.
	 *
	 * @param string $raw Raw model response text.
	 * @return string
	 */
	private static function clean_reply_text( $raw ) {
		$clean = trim( (string) $raw );
		$clean = preg_replace( '/^```[a-zA-Z]*\s*/', '', $clean );
		$clean = preg_replace( '/\s*```$/', '', $clean );
		$clean = trim( $clean );
		if ( strlen( $clean ) >= 2 && '"' === $clean[0] && '"' === substr( $clean, -1 ) ) {
			$clean = trim( substr( $clean, 1, -1 ) );
		}
		return sanitize_textarea_field( $clean );
	}

	/**
	 * Execute an HTTP request against the configured BYOK AI provider.
	 *
	 * @param array  $settings      Settings array.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User content payload.
	 * @param int    $max_tokens    Max output tokens.
	 * @return string|WP_Error
	 */
	private static function call_provider( $settings, $system_prompt, $user_prompt, $max_tokens = 500 ) {
		$provider = isset( $settings['provider'] ) ? $settings['provider'] : 'openai';
		$api_key  = trim( (string) $settings['api_key'] );
		$model    = WPFH_ARR_Settings::get_active_model( $settings );

		if ( 'anthropic' === $provider ) {
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
			$endpoint = 'https://api.anthropic.com/v1/messages';
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 60,
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $api_key,
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => $model,
							'max_tokens' => (int) $max_tokens,
							'system'     => $system_prompt,
							'messages'   => array(
								array(
									'role'    => 'user',
									'content' => $user_prompt,
								),
							),
						)
					),
				)
			);
			return self::extract_http_reply( $response, 'anthropic' );
		}

		if ( 'gemini' === $provider ) {
			$endpoint = sprintf(
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
				rawurlencode( $model ),
				rawurlencode( $api_key )
			);
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 60,
					'headers' => array(
						'Content-Type' => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'system_instruction' => array(
								'parts' => array(
									array( 'text' => $system_prompt ),
								),
							),
							'contents'           => array(
								array(
									'role'  => 'user',
									'parts' => array(
										array( 'text' => $user_prompt ),
									),
								),
							),
							'generationConfig'   => array(
								'temperature'     => 0.5,
								'maxOutputTokens' => (int) $max_tokens,
							),
						)
					),
				)
			);
			return self::extract_http_reply( $response, 'gemini' );
		}

		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
		$endpoint = 'https://api.openai.com/v1/chat/completions';
		if ( 'custom' === $provider ) {
			$custom_ep = isset( $settings['custom_endpoint'] ) ? trim( (string) $settings['custom_endpoint'] ) : '';
			if ( '' === $custom_ep ) {
				return new WP_Error( 'wpfh_arr_no_endpoint', __( 'Please enter a Custom API Endpoint URL in Settings.', 'forgehub-ai-review-reply' ) );
			}
			$endpoint = $custom_ep;
		}

		$headers = array(
			'Content-Type' => 'application/json',
		);
		if ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 60,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'model'       => $model,
						'temperature' => 0.5,
						'max_tokens'  => (int) $max_tokens,
						'messages'    => array(
							array(
								'role'    => 'system',
								'content' => $system_prompt,
							),
							array(
								'role'    => 'user',
								'content' => $user_prompt,
							),
						),
					)
				),
			)
		);

		return self::extract_http_reply( $response, 'openai' );
	}

	/**
	 * Extract text reply or return clear WP_Error from wp_remote_post response.
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @param string         $provider Provider key.
	 * @return string|WP_Error
	 */
	private static function extract_http_reply( $response, $provider ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) ) {
				if ( isset( $data['error']['message'] ) ) {
					$msg = (string) $data['error']['message'];
				} elseif ( isset( $data['message'] ) ) {
					$msg = (string) $data['message'];
				}
			}
			if ( '' === $msg ) {
				/* translators: %d: HTTP status code */
				$msg = sprintf( __( 'AI provider returned HTTP %d.', 'forgehub-ai-review-reply' ), $code );
			}
			return new WP_Error( 'wpfh_arr_api_error', $msg );
		}

		if ( 'anthropic' === $provider ) {
			if ( ! empty( $data['content'][0]['text'] ) ) {
				return (string) $data['content'][0]['text'];
			}
		} elseif ( 'gemini' === $provider ) {
			if ( ! empty( $data['candidates'][0]['content']['parts'][0]['text'] ) ) {
				return (string) $data['candidates'][0]['content']['parts'][0]['text'];
			}
		} else {
			if ( ! empty( $data['choices'][0]['message']['content'] ) ) {
				return (string) $data['choices'][0]['message']['content'];
			}
		}

		return new WP_Error( 'wpfh_arr_empty_reply', __( 'The AI provider returned an empty response.', 'forgehub-ai-review-reply' ) );
	}
}
