<?php
/**
 * BYOK Multi-AI Internal Linking Engine for ForgeHub AI Internal Linker.
 *
 * Supports OpenAI, Anthropic Claude, Google Gemini, OpenRouter, DeepSeek,
 * and Custom OpenAI-Compatible endpoints via native wp_remote_post().
 *
 * @package ForgeHub_AI_Internal_Linker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIL_AI
 */
class WPFH_AIL_AI {

	/**
	 * Supported AI providers metadata.
	 *
	 * @return array
	 */
	public static function get_providers() {
		return array(
			'openai'     => array(
				'label'         => 'OpenAI (GPT-4o / GPT-4o Mini)',
				'default_model' => 'gpt-4o-mini',
				'key_url'       => 'https://platform.openai.com/api-keys',
				'models'        => array(
					'gpt-4o-mini' => 'GPT-4o Mini (Fast & Cost-Effective)',
					'gpt-4o'      => 'GPT-4o (Flagship Semantic Matching)',
				),
			),
			'anthropic'  => array(
				'label'         => 'Anthropic Claude (3.5 Haiku / Sonnet)',
				'default_model' => 'claude-3-5-haiku-20241022',
				'key_url'       => 'https://console.anthropic.com/settings/keys',
				'models'        => array(
					'claude-3-5-haiku-20241022'  => 'Claude 3.5 Haiku (Fast & Accurate)',
					'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet (Editorial Quality)',
				),
			),
			'gemini'     => array(
				'label'         => 'Google Gemini (2.0 Flash / 1.5 Pro)',
				'default_model' => 'gemini-2.0-flash',
				'key_url'       => 'https://aistudio.google.com/app/apikey',
				'models'        => array(
					'gemini-2.0-flash' => 'Gemini 2.0 Flash (Fast & Generous Tier)',
					'gemini-1.5-flash' => 'Gemini 1.5 Flash',
					'gemini-1.5-pro'   => 'Gemini 1.5 Pro (Deep Semantic Context)',
				),
			),
			'openrouter' => array(
				'label'         => 'OpenRouter (Multi-Model Gateway)',
				'default_model' => 'openai/gpt-4o-mini',
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Documentation link for user BYOK key.
				'key_url'       => 'https://openrouter.ai/keys',
				'models'        => array(
					'openai/gpt-4o-mini'          => 'OpenAI GPT-4o Mini (via OpenRouter)',
					'anthropic/claude-3.5-sonnet' => 'Claude 3.5 Sonnet (via OpenRouter)',
					'google/gemini-flash-1.5'     => 'Gemini 1.5 Flash (via OpenRouter)',
					'deepseek/deepseek-chat'      => 'DeepSeek V3 (via OpenRouter)',
				),
			),
			'deepseek'   => array(
				'label'         => 'DeepSeek (V3 Chat / R1 Reasoner)',
				'default_model' => 'deepseek-chat',
				'key_url'       => 'https://platform.deepseek.com/api_keys',
				'models'        => array(
					'deepseek-chat'     => 'DeepSeek V3 Chat (Ultra Low-Cost)',
					'deepseek-reasoner' => 'DeepSeek R1 Reasoner',
				),
			),
			'custom'     => array(
				'label'         => 'Custom OpenAI-Compatible (Ollama, Groq, vLLM)',
				'default_model' => 'llama-3.3-70b-versatile',
				'key_url'       => '',
				'models'        => array(),
			),
		);
	}

	/**
	 * Fetch candidate published posts for internal linking, excluding current post and optionally already-linked URLs.
	 *
	 * @param int    $current_post_id Current post ID.
	 * @param string $current_content Current post HTML content.
	 * @param array  $settings        Plugin settings.
	 * @return array List of candidate arrays [id, title, url, excerpt].
	 */
	public static function get_candidate_posts( $current_post_id, $current_content = '', $settings = array() ) {
		if ( empty( $settings ) ) {
			$settings = WPFH_AIL_Settings::get_all();
		}

		$post_types = ! empty( $settings['post_types'] ) && is_array( $settings['post_types'] ) ? $settings['post_types'] : array( 'post', 'page' );
		$limit      = isset( $settings['max_candidates'] ) ? max( 10, min( 150, (int) $settings['max_candidates'] ) ) : 60;
		$exclude    = ! empty( $settings['exclude_already_linked'] );

		$existing_urls = array();
		if ( $exclude && '' !== $current_content && preg_match_all( '/href=["\']([^"\']+)["\']/i', $current_content, $matches ) ) {
			foreach ( $matches[1] as $href ) {
				$existing_urls[] = untrailingslashit( strtolower( $href ) );
			}
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => $limit + 10,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$candidates = array();
		if ( ! empty( $query->posts ) ) {
			foreach ( $query->posts as $p ) {
				if ( (int) $p->ID === (int) $current_post_id ) {
					continue;
				}
				$permalink = get_permalink( $p->ID );
				if ( ! $permalink ) {
					continue;
				}
				$norm = untrailingslashit( strtolower( $permalink ) );
				if ( $exclude && in_array( $norm, $existing_urls, true ) ) {
					continue;
				}
				$candidates[] = array(
					'id'    => (int) $p->ID,
					'title' => html_entity_decode( wp_strip_all_tags( (string) $p->post_title ), ENT_QUOTES, 'UTF-8' ),
					'url'   => $permalink,
				);
				if ( count( $candidates ) >= $limit ) {
					break;
				}
			}
		}

		return $candidates;
	}

	/**
	 * Request AI internal link suggestions for a given post title, content, and candidate list.
	 *
	 * @param string $title           Current post title.
	 * @param string $content         Current post content.
	 * @param array  $candidates      Candidate posts [id, title, url].
	 * @param int    $max_suggestions Number of suggestions (default 3).
	 * @return array ['success' => bool, 'suggestions' => array, 'error' => string]
	 */
	public static function suggest_links( $title, $content, $candidates, $max_suggestions = 3 ) {
		$settings = WPFH_AIL_Settings::get_all();
		$provider = $settings['provider'];
		$api_key  = trim( (string) $settings['api_key'] );
		$model    = '' !== trim( (string) $settings['custom_model'] ) ? trim( (string) $settings['custom_model'] ) : trim( (string) $settings['model'] );
		$endpoint = trim( (string) $settings['custom_endpoint'] );

		if ( '' === $api_key && 'custom' !== $provider ) {
			return array(
				'success' => false,
				'error'   => __( 'API key is missing. Add your BYOK API key under Settings > AI Internal Linker.', 'forgehub-ai-internal-linker' ),
			);
		}

		if ( empty( $candidates ) ) {
			return array(
				'success' => false,
				'error'   => __( 'No other published posts or pages were found to link to.', 'forgehub-ai-internal-linker' ),
			);
		}

		$providers = self::get_providers();
		if ( '' === $model && isset( $providers[ $provider ]['default_model'] ) ) {
			$model = $providers[ $provider ]['default_model'];
		}

		$max_suggestions = max( 1, min( 5, (int) $max_suggestions ) );
		$plain_content   = wp_strip_all_tags( strip_shortcodes( (string) $content ) );
		$plain_content   = preg_replace( '/\s+/', ' ', trim( $plain_content ) );
		if ( strlen( $plain_content ) > 2400 ) {
			$plain_content = substr( $plain_content, 0, 2400 ) . '...';
		}

		$candidate_lines = array();
		$candidate_map   = array();
		foreach ( $candidates as $c ) {
			$candidate_map[ (int) $c['id'] ] = $c;
			$candidate_lines[]               = sprintf( '[ID:%d] %s (%s)', (int) $c['id'], $c['title'], $c['url'] );
		}

		$system_prompt = sprintf(
			'You are an expert technical SEO strategist. Analyze the source article and pick the top %d most topically relevant internal link targets from the candidate list ONLY. Return ONLY valid JSON with key "suggestions" containing an array of objects. Each object MUST have: "target_id" (integer matching a candidate [ID:x]), "anchor_text" (short natural phrase 2-6 words, preferably an exact phrase present in the source article), "reason" (concise 1-sentence relevance explanation), and "score" (integer 1-100). Never invent URLs or IDs not in the candidate list. Do not wrap in markdown fences.',
			$max_suggestions
		);

		$user_prompt = "Source Article Title:\n" . $title . "\n\nSource Article Excerpt:\n" . $plain_content . "\n\nCandidate Target Posts:\n" . implode( "\n", $candidate_lines );

		$raw_result = self::dispatch_request( $provider, $api_key, $model, $endpoint, $system_prompt, $user_prompt );
		if ( empty( $raw_result['success'] ) ) {
			return $raw_result;
		}

		return self::parse_suggestions( $raw_result['text'], $candidate_map, $max_suggestions, $settings );
	}

	/**
	 * Test configured BYOK API connection with a lightweight ping prompt.
	 *
	 * @param array $override Optional unsaved settings override.
	 * @return array ['success' => bool, 'message' => string, 'error' => string]
	 */
	public static function test_connection( $override = array() ) {
		$settings = array_merge( WPFH_AIL_Settings::get_all(), $override );
		$provider = sanitize_key( (string) $settings['provider'] );
		$api_key  = trim( (string) $settings['api_key'] );
		$model    = '' !== trim( (string) $settings['custom_model'] ) ? trim( (string) $settings['custom_model'] ) : trim( (string) $settings['model'] );
		$endpoint = trim( (string) $settings['custom_endpoint'] );

		if ( '' === $api_key && 'custom' !== $provider ) {
			return array(
				'success' => false,
				'error'   => __( 'Please enter an API key before testing the connection.', 'forgehub-ai-internal-linker' ),
			);
		}

		$providers = self::get_providers();
		if ( '' === $model && isset( $providers[ $provider ]['default_model'] ) ) {
			$model = $providers[ $provider ]['default_model'];
		}

		$res = self::dispatch_request(
			$provider,
			$api_key,
			$model,
			$endpoint,
			'Return ONLY valid JSON: {"status":"ok"}.',
			'Ping'
		);

		if ( empty( $res['success'] ) ) {
			return $res;
		}

		return array(
			'success' => true,
			/* translators: 1: AI provider slug, 2: model identifier */
			'message' => sprintf( __( 'Connected successfully to %1$s (%2$s).', 'forgehub-ai-internal-linker' ), $provider, $model ),
		);
	}

	/**
	 * Dispatch request to the selected BYOK provider.
	 *
	 * @param string $provider      Provider slug.
	 * @param string $api_key       API key.
	 * @param string $model         Model ID.
	 * @param string $endpoint      Custom endpoint URL.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User prompt.
	 * @return array
	 */
	private static function dispatch_request( $provider, $api_key, $model, $endpoint, $system_prompt, $user_prompt ) {
		switch ( $provider ) {
			case 'openai':
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				return self::call_openai_compatible( 'https://api.openai.com/v1', $api_key, $model, $system_prompt, $user_prompt );
			case 'openrouter':
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				return self::call_openai_compatible( 'https://openrouter.ai/api/v1', $api_key, $model, $system_prompt, $user_prompt );
			case 'deepseek':
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				return self::call_openai_compatible( 'https://api.deepseek.com', $api_key, $model, $system_prompt, $user_prompt );
			case 'custom':
				if ( '' === $endpoint ) {
					return array(
						'success' => false,
						'error'   => __( 'Custom endpoint URL is required for the Custom provider.', 'forgehub-ai-internal-linker' ),
					);
				}
				return self::call_openai_compatible( $endpoint, $api_key, $model, $system_prompt, $user_prompt );
			case 'anthropic':
				return self::call_anthropic( $api_key, $model, $system_prompt, $user_prompt );
			case 'gemini':
				return self::call_gemini( $api_key, $model, $system_prompt, $user_prompt );
			default:
				return array(
					'success' => false,
					'error'   => __( 'Unsupported AI provider.', 'forgehub-ai-internal-linker' ),
				);
		}
	}

	/**
	 * Call OpenAI / OpenRouter / DeepSeek / Custom OpenAI-compatible Chat Completions API.
	 *
	 * @param string $base_url      API base URL.
	 * @param string $api_key       Bearer API key.
	 * @param string $model         Model ID.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User prompt.
	 * @return array
	 */
	private static function call_openai_compatible( $base_url, $api_key, $model, $system_prompt, $user_prompt ) {
		$url     = rtrim( $base_url, '/' ) . '/chat/completions';
		$headers = array( 'Content-Type' => 'application/json' );
		if ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$payload = array(
			'model'           => $model,
			'temperature'     => 0.3,
			'max_tokens'      => 900,
			'response_format' => array( 'type' => 'json_object' ),
			'messages'        => array(
				array(
					'role'    => 'system',
					'content' => $system_prompt,
				),
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
				'timeout' => 45,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code . ' error from AI provider.';
			return array(
				'success' => false,
				'error'   => sanitize_text_field( (string) $msg ),
			);
		}

		$text = isset( $body['choices'][0]['message']['content'] ) ? (string) $body['choices'][0]['message']['content'] : '';
		return array(
			'success' => true,
			'text'    => $text,
		);
	}

	/**
	 * Call Anthropic Claude Messages API.
	 *
	 * @param string $api_key       Anthropic API key.
	 * @param string $model         Model ID.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User prompt.
	 * @return array
	 */
	private static function call_anthropic( $api_key, $model, $system_prompt, $user_prompt ) {
		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
		$url      = 'https://api.anthropic.com/v1/messages';
		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
					'content-type'      => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => $model,
						'max_tokens' => 900,
						'system'     => $system_prompt,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => $user_prompt,
							),
						),
					)
				),
				'timeout' => 45,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code . ' error from Anthropic.';
			return array(
				'success' => false,
				'error'   => sanitize_text_field( (string) $msg ),
			);
		}

		$text = isset( $body['content'][0]['text'] ) ? (string) $body['content'][0]['text'] : '';
		return array(
			'success' => true,
			'text'    => $text,
		);
	}

	/**
	 * Call Google Gemini generateContent API.
	 *
	 * @param string $api_key       Gemini API key.
	 * @param string $model         Model ID.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User prompt.
	 * @return array
	 */
	private static function call_gemini( $api_key, $model, $system_prompt, $user_prompt ) {
		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
		$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent?key=' . rawurlencode( $api_key );

		$payload = array(
			'systemInstruction' => array(
				'parts' => array(
					array( 'text' => $system_prompt ),
				),
			),
			'contents'          => array(
				array(
					'parts' => array(
						array( 'text' => $user_prompt ),
					),
				),
			),
			'generationConfig'  => array(
				'temperature'      => 0.3,
				'responseMimeType' => 'application/json',
			),
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 45,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code . ' error from Gemini.';
			return array(
				'success' => false,
				'error'   => sanitize_text_field( (string) $msg ),
			);
		}

		$text = isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ? (string) $body['candidates'][0]['content']['parts'][0]['text'] : '';
		return array(
			'success' => true,
			'text'    => $text,
		);
	}

	/**
	 * Build an HTML anchor snippet respecting plugin target/rel settings.
	 *
	 * @param string $url      Target URL.
	 * @param string $anchor   Anchor text.
	 * @param array  $settings Plugin settings.
	 * @return string
	 */
	public static function build_link_html( $url, $anchor, $settings = array() ) {
		$attrs = array(
			'href="' . esc_url( $url ) . '"',
		);

		$rels = array();
		if ( ! empty( $settings['open_new_tab'] ) ) {
			$attrs[] = 'target="_blank"';
			$rels[]  = 'noopener';
		}
		if ( ! empty( $settings['rel_attribute'] ) ) {
			$rels[] = sanitize_key( (string) $settings['rel_attribute'] );
		}
		$rels = array_values( array_unique( array_filter( $rels ) ) );
		if ( ! empty( $rels ) ) {
			$attrs[] = 'rel="' . esc_attr( implode( ' ', $rels ) ) . '"';
		}

		return '<a ' . implode( ' ', $attrs ) . '>' . esc_html( $anchor ) . '</a>';
	}

	/**
	 * Parse and validate JSON suggestions against the real candidate map.
	 *
	 * @param string $text            Raw AI JSON response.
	 * @param array  $candidate_map   Map of post ID => candidate array.
	 * @param int    $max_suggestions Maximum number of suggestions.
	 * @param array  $settings        Plugin settings.
	 * @return array
	 */
	private static function parse_suggestions( $text, $candidate_map, $max_suggestions, $settings ) {
		$text = trim( (string) $text );
		if ( preg_match( '/```(?:json)?\s*(\{.*?\})\s*```/s', $text, $matches ) ) {
			$text = $matches[1];
		}

		$decoded = json_decode( $text, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) || empty( $decoded['suggestions'] ) || ! is_array( $decoded['suggestions'] ) ) {
			return array(
				'success' => false,
				'error'   => __( 'AI returned an unexpected format. Please try again or switch model.', 'forgehub-ai-internal-linker' ),
			);
		}

		$suggestions = array();
		$seen_ids    = array();
		foreach ( $decoded['suggestions'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$target_id = isset( $item['target_id'] ) ? absint( $item['target_id'] ) : 0;
			if ( ! isset( $candidate_map[ $target_id ] ) || in_array( $target_id, $seen_ids, true ) ) {
				continue;
			}
			$candidate = $candidate_map[ $target_id ];
			$anchor    = isset( $item['anchor_text'] ) ? sanitize_text_field( (string) $item['anchor_text'] ) : '';
			if ( '' === $anchor ) {
				$anchor = $candidate['title'];
			}
			$reason = isset( $item['reason'] ) ? sanitize_text_field( (string) $item['reason'] ) : '';
			$score  = isset( $item['score'] ) ? max( 1, min( 100, (int) $item['score'] ) ) : 85;

			$suggestions[] = array(
				'target_id'   => $target_id,
				'title'       => $candidate['title'],
				'url'         => esc_url_raw( $candidate['url'] ),
				'anchor_text' => $anchor,
				'reason'      => $reason,
				'score'       => $score,
				'html'        => self::build_link_html( $candidate['url'], $anchor, $settings ),
			);
			$seen_ids[] = $target_id;

			if ( count( $suggestions ) >= $max_suggestions ) {
				break;
			}
		}

		if ( empty( $suggestions ) ) {
			return array(
				'success' => false,
				'error'   => __( 'No valid internal link matches were returned for this post.', 'forgehub-ai-internal-linker' ),
			);
		}

		return array(
			'success'     => true,
			'suggestions' => $suggestions,
		);
	}
}
