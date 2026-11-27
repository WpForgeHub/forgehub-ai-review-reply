<?php
/**
 * Settings helper for ForgeHub AI Review & Comment Responder.
 *
 * @package ForgeHub_AI_Review_Reply
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_ARR_Settings
 */
class WPFH_ARR_Settings {

	const OPTION_NAME = 'wpfh_arr_settings';

	/**
	 * Supported AI providers and preset models.
	 *
	 * @return array
	 */
	public static function get_providers() {
		return array(
			'openai'    => array(
				'label'         => 'OpenAI (GPT-4o)',
				'default_model' => 'gpt-4o-mini',
				'models'        => array( 'gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini', 'gpt-4.1' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'endpoint'      => 'https://api.openai.com/v1/chat/completions',
			),
			'anthropic' => array(
				'label'         => 'Anthropic Claude',
				'default_model' => 'claude-3-5-haiku-latest',
				'models'        => array( 'claude-3-5-haiku-latest', 'claude-3-5-sonnet-latest', 'claude-sonnet-4-20250514' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'endpoint'      => 'https://api.anthropic.com/v1/messages',
			),
			'gemini'    => array(
				'label'         => 'Google Gemini',
				'default_model' => 'gemini-2.5-flash',
				'models'        => array( 'gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-2.5-pro' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'endpoint'      => 'https://generativelanguage.googleapis.com/v1beta/models/',
			),
			'custom'    => array(
				'label'         => 'Custom OpenAI-Compatible (OpenRouter, DeepSeek, Ollama)',
				'default_model' => 'gpt-4o-mini',
				'models'        => array( 'gpt-4o-mini', 'deepseek-chat' ),
				'endpoint'      => '',
			),
		);
	}

	/**
	 * Supported reply tones.
	 *
	 * @return array
	 */
	public static function get_tones() {
		return array(
			'polite'       => __( 'Polite & Helpful (Default)', 'forgehub-ai-review-reply' ),
			'friendly'     => __( 'Warm & Friendly', 'forgehub-ai-review-reply' ),
			'professional' => __( 'Formal & Professional', 'forgehub-ai-review-reply' ),
			'concise'      => __( 'Short & Concise', 'forgehub-ai-review-reply' ),
			'enthusiastic' => __( 'Appreciative & Enthusiastic', 'forgehub-ai-review-reply' ),
		);
	}

	/**
	 * Supported reply length options.
	 *
	 * @return array
	 */
	public static function get_lengths() {
		return array(
			'short'    => __( 'Short (1-2 sentences)', 'forgehub-ai-review-reply' ),
			'medium'   => __( 'Medium (2-4 sentences)', 'forgehub-ai-review-reply' ),
			'detailed' => __( 'Detailed (4-6 sentences)', 'forgehub-ai-review-reply' ),
		);
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'provider'               => 'openai',
			'api_key'                => '',
			'model'                  => 'gpt-4o-mini',
			'custom_model'           => '',
			'custom_endpoint'        => '',
			'reply_tone'             => 'polite',
			'reply_length'           => 'medium',
			'reply_language'         => 'auto',
			'include_post_context'   => 1,
			'signature'              => '',
			// Pro settings (used only when Pro module is active).
			'pro_brand_name'         => '',
			'pro_brand_voice'        => '',
			'pro_woo_auto_draft'     => 0,
			'pro_low_rating_enabled' => 1,
			'pro_support_email'      => '',
			'pro_support_url'        => '',
			'pro_apology_template'   => 'Sincere apology for the disappointing experience with {product}. Acknowledge their specific concern, avoid excuses, and invite {author} to reach our support team at {support_email} or {support_url} so we can make it right immediately.',
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Get active model ID (custom override wins over dropdown).
	 *
	 * @param array|null $settings Settings array.
	 * @return string
	 */
	public static function get_active_model( $settings = null ) {
		if ( null === $settings ) {
			$settings = self::get_all();
		}
		if ( ! empty( $settings['custom_model'] ) ) {
			return trim( (string) $settings['custom_model'] );
		}
		$providers = self::get_providers();
		$provider  = isset( $settings['provider'] ) ? $settings['provider'] : 'openai';
		if ( ! empty( $settings['model'] ) ) {
			return trim( (string) $settings['model'] );
		}
		return isset( $providers[ $provider ]['default_model'] ) ? $providers[ $provider ]['default_model'] : 'gpt-4o-mini';
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $raw Raw submitted input.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$defaults  = self::get_defaults();
		$existing  = self::get_all();
		$providers = self::get_providers();
		$tones     = self::get_tones();
		$lengths   = self::get_lengths();
		$raw       = is_array( $raw ) ? $raw : array();

		$provider = isset( $raw['provider'] ) ? sanitize_key( $raw['provider'] ) : $defaults['provider'];
		if ( ! isset( $providers[ $provider ] ) ) {
			$provider = 'openai';
		}

		$api_key = isset( $raw['api_key'] ) ? trim( sanitize_text_field( $raw['api_key'] ) ) : '';
		if ( '' === $api_key && ! empty( $raw['keep_existing_key'] ) && ! empty( $existing['api_key'] ) ) {
			$api_key = $existing['api_key'];
		}

		$model        = isset( $raw['model'] ) ? sanitize_text_field( $raw['model'] ) : $providers[ $provider ]['default_model'];
		$custom_model = isset( $raw['custom_model'] ) ? sanitize_text_field( $raw['custom_model'] ) : '';
		$custom_ep    = isset( $raw['custom_endpoint'] ) ? esc_url_raw( $raw['custom_endpoint'] ) : '';

		$reply_tone = isset( $raw['reply_tone'] ) ? sanitize_key( $raw['reply_tone'] ) : $defaults['reply_tone'];
		if ( ! isset( $tones[ $reply_tone ] ) ) {
			$reply_tone = 'polite';
		}

		$reply_length = isset( $raw['reply_length'] ) ? sanitize_key( $raw['reply_length'] ) : $defaults['reply_length'];
		if ( ! isset( $lengths[ $reply_length ] ) ) {
			$reply_length = 'medium';
		}

		$reply_language = isset( $raw['reply_language'] ) ? trim( sanitize_text_field( $raw['reply_language'] ) ) : 'auto';
		if ( '' === $reply_language ) {
			$reply_language = 'auto';
		}

		$signature = isset( $raw['signature'] ) ? trim( sanitize_text_field( $raw['signature'] ) ) : '';

		// Preserve Pro settings if form is saved on Free build.
		$pro_brand_name = array_key_exists( 'pro_brand_name', $raw )
			? sanitize_text_field( $raw['pro_brand_name'] )
			: $existing['pro_brand_name'];

		$pro_brand_voice = array_key_exists( 'pro_brand_voice', $raw )
			? sanitize_textarea_field( $raw['pro_brand_voice'] )
			: $existing['pro_brand_voice'];

		$pro_woo_auto_draft = array_key_exists( 'pro_brand_name', $raw )
			? ( ! empty( $raw['pro_woo_auto_draft'] ) ? 1 : 0 )
			: (int) $existing['pro_woo_auto_draft'];

		$pro_low_rating_enabled = array_key_exists( 'pro_brand_name', $raw )
			? ( ! empty( $raw['pro_low_rating_enabled'] ) ? 1 : 0 )
			: (int) $existing['pro_low_rating_enabled'];

		$pro_support_email = array_key_exists( 'pro_support_email', $raw )
			? sanitize_email( $raw['pro_support_email'] )
			: $existing['pro_support_email'];

		$pro_support_url = array_key_exists( 'pro_support_url', $raw )
			? esc_url_raw( $raw['pro_support_url'] )
			: $existing['pro_support_url'];

		$pro_apology_template = array_key_exists( 'pro_apology_template', $raw )
			? sanitize_textarea_field( $raw['pro_apology_template'] )
			: $existing['pro_apology_template'];

		return array(
			'provider'               => $provider,
			'api_key'                => $api_key,
			'model'                  => $model,
			'custom_model'           => $custom_model,
			'custom_endpoint'        => $custom_ep,
			'reply_tone'             => $reply_tone,
			'reply_length'           => $reply_length,
			'reply_language'         => $reply_language,
			'include_post_context'   => ! empty( $raw['include_post_context'] ) ? 1 : 0,
			'signature'              => $signature,
			'pro_brand_name'         => $pro_brand_name,
			'pro_brand_voice'        => $pro_brand_voice,
			'pro_woo_auto_draft'     => $pro_woo_auto_draft,
			'pro_low_rating_enabled' => $pro_low_rating_enabled,
			'pro_support_email'      => $pro_support_email,
			'pro_support_url'        => $pro_support_url,
			'pro_apology_template'   => $pro_apology_template,
		);
	}
}
