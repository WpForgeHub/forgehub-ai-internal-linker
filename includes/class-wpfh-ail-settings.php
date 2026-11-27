<?php
/**
 * Settings helper for ForgeHub AI Internal Linker.
 *
 * @package ForgeHub_AI_Internal_Linker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIL_Settings
 */
class WPFH_AIL_Settings {

	/**
	 * Option name in wp_options.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'wpfh_ail_settings';

	/**
	 * Return default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'provider'              => 'openai',
			'api_key'               => '',
			'model'                 => 'gpt-4o-mini',
			'custom_model'          => '',
			'custom_endpoint'       => '',
			'post_types'            => array( 'post', 'page' ),
			'max_suggestions'       => 3,
			'max_candidates'        => 60,
			'exclude_already_linked' => 1,
			'open_new_tab'          => 0,
			'rel_attribute'         => '',
		);
	}

	/**
	 * Return merged settings.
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
	 * Sanitize settings payload before saving.
	 *
	 * @param array $input Raw submitted settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::get_defaults();
		$existing = self::get_all();
		$input    = is_array( $input ) ? $input : array();

		$allowed_providers = array( 'openai', 'anthropic', 'gemini', 'openrouter', 'deepseek', 'custom' );
		$provider          = isset( $input['provider'] ) ? sanitize_key( (string) $input['provider'] ) : $defaults['provider'];
		if ( ! in_array( $provider, $allowed_providers, true ) ) {
			$provider = $defaults['provider'];
		}

		$api_key = isset( $input['api_key'] ) ? trim( sanitize_text_field( (string) $input['api_key'] ) ) : $existing['api_key'];

		$raw_post_types = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : array( 'post' );
		$public_types   = get_post_types( array( 'public' => true ), 'names' );
		$post_types     = array();
		foreach ( $raw_post_types as $pt ) {
			$clean_pt = sanitize_key( (string) $pt );
			if ( isset( $public_types[ $clean_pt ] ) && 'attachment' !== $clean_pt ) {
				$post_types[] = $clean_pt;
			}
		}
		if ( empty( $post_types ) ) {
			$post_types = array( 'post' );
		}

		$max_suggestions = isset( $input['max_suggestions'] ) ? absint( $input['max_suggestions'] ) : $defaults['max_suggestions'];
		$max_suggestions = max( 1, min( 5, $max_suggestions ) );

		$max_candidates = isset( $input['max_candidates'] ) ? absint( $input['max_candidates'] ) : $defaults['max_candidates'];
		$max_candidates = max( 10, min( 150, $max_candidates ) );

		$allowed_rels = array( '', 'noopener', 'nofollow', 'ugc', 'sponsored' );
		$rel          = isset( $input['rel_attribute'] ) ? sanitize_key( (string) $input['rel_attribute'] ) : '';
		if ( ! in_array( $rel, $allowed_rels, true ) ) {
			$rel = '';
		}

		return array(
			'provider'               => $provider,
			'api_key'                => $api_key,
			'model'                  => isset( $input['model'] ) ? sanitize_text_field( (string) $input['model'] ) : $defaults['model'],
			'custom_model'           => isset( $input['custom_model'] ) ? sanitize_text_field( (string) $input['custom_model'] ) : '',
			'custom_endpoint'        => isset( $input['custom_endpoint'] ) ? esc_url_raw( trim( (string) $input['custom_endpoint'] ) ) : '',
			'post_types'             => array_values( array_unique( $post_types ) ),
			'max_suggestions'        => $max_suggestions,
			'max_candidates'         => $max_candidates,
			'exclude_already_linked' => ! empty( $input['exclude_already_linked'] ) ? 1 : 0,
			'open_new_tab'           => ! empty( $input['open_new_tab'] ) ? 1 : 0,
			'rel_attribute'          => $rel,
		);
	}
}
