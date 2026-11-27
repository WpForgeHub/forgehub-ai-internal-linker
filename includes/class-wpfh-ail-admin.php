<?php
/**
 * Admin UI, Settings Page, Post Editor Metabox, and Free AJAX Handlers
 * for ForgeHub AI Internal Linker.
 *
 * @package ForgeHub_AI_Internal_Linker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIL_Admin
 */
class WPFH_AIL_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AIL_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AIL_Admin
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
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'wp_ajax_wpfh_ail_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_wpfh_ail_suggest_links', array( $this, 'ajax_suggest_links' ) );
	}

	/**
	 * Register Settings > AI Internal Linker page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'ForgeHub AI Internal Linker', 'forgehub-ai-internal-linker' ),
			__( 'AI Internal Linker', 'forgehub-ai-internal-linker' ),
			'manage_options',
			'forgehub-ai-internal-linker',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings option group.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_ail_settings_group',
			WPFH_AIL_Settings::OPTION_NAME,
			array( 'WPFH_AIL_Settings', 'sanitize' )
		);
	}

	/**
	 * Enqueue admin CSS & JS with filemtime cache-busting on relevant screens only.
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$allowed = array( 'settings_page_forgehub-ai-internal-linker', 'post.php', 'post-new.php' );
		if ( ! in_array( $hook, $allowed, true ) ) {
			return;
		}

		$css_path = WPFH_AIL_PATH . 'assets/css/admin.css';
		$js_path  = WPFH_AIL_PATH . 'assets/js/admin.js';

		wp_enqueue_style(
			'wpfh-ail-admin',
			WPFH_AIL_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_AIL_VERSION
		);

		wp_enqueue_script(
			'wpfh-ail-admin',
			WPFH_AIL_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_AIL_VERSION,
			true
		);

		$post_id = 0;
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			global $post;
			if ( is_object( $post ) && isset( $post->ID ) ) {
				$post_id = (int) $post->ID;
			}
		}

		wp_localize_script(
			'wpfh-ail-admin',
			'wpfhAilData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wpfh_ail_nonce' ),
				'postId'    => $post_id,
				'isPro'     => wpfh_ail_is_pro(),
				'providers' => WPFH_AIL_AI::get_providers(),
				'i18n'      => array(
					'testing'      => __( 'Testing API connection...', 'forgehub-ai-internal-linker' ),
					'generating'   => __( 'Analyzing content & matching internal links...', 'forgehub-ai-internal-linker' ),
					'copied'       => __( 'Copied!', 'forgehub-ai-internal-linker' ),
					'copyHtml'     => __( 'Copy HTML', 'forgehub-ai-internal-linker' ),
					'inserted'     => __( 'Inserted into editor', 'forgehub-ai-internal-linker' ),
					'insertBtn'    => __( 'Insert Link', 'forgehub-ai-internal-linker' ),
					'requestError' => __( 'Network or server error. Please try again.', 'forgehub-ai-internal-linker' ),
					'batchRunning' => __( 'Processing batch...', 'forgehub-ai-internal-linker' ),
					'batchStopped' => __( 'Batch stopped by user.', 'forgehub-ai-internal-linker' ),
					'batchDone'    => __( 'Bulk internal linking complete.', 'forgehub-ai-internal-linker' ),
					'scanning'     => __( 'Scanning published posts for orphan pages...', 'forgehub-ai-internal-linker' ),
				),
			)
		);
	}

	/**
	 * Register post editor metabox on configured post types.
	 *
	 * @return void
	 */
	public function register_metabox() {
		$settings   = WPFH_AIL_Settings::get_all();
		$post_types = ! empty( $settings['post_types'] ) && is_array( $settings['post_types'] ) ? $settings['post_types'] : array( 'post', 'page' );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'wpfh-ail-metabox',
				__( 'ForgeHub AI Internal Linker (BYOK)', 'forgehub-ai-internal-linker' ),
				array( $this, 'render_metabox' ),
				$post_type,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render the post editor metabox.
	 *
	 * @param WP_Post $post Current post object.
	 * @return void
	 */
	public function render_metabox( $post ) {
		$settings   = WPFH_AIL_Settings::get_all();
		$has_key    = '' !== trim( (string) $settings['api_key'] ) || 'custom' === $settings['provider'];
		$settings_u = admin_url( 'options-general.php?page=forgehub-ai-internal-linker' );
		?>
		<div class="wpfh-ail-metabox" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
			<p class="wpfh-ail-meta-intro">
				<?php esc_html_e( 'Compare this post against your published catalog and get the top relevant internal link suggestions with natural anchor text.', 'forgehub-ai-internal-linker' ); ?>
			</p>

			<?php if ( ! $has_key ) : ?>
				<div class="wpfh-ail-notice wpfh-ail-notice-warn">
					<?php
					printf(
						/* translators: %s: link to settings page */
						wp_kses_post( __( 'No BYOK API key configured yet. <a href="%s">Add your API key</a> to generate suggestions.', 'forgehub-ai-internal-linker' ) ),
						esc_url( $settings_u )
					);
					?>
				</div>
			<?php endif; ?>

			<div class="wpfh-ail-meta-actions">
				<button type="button" class="button button-primary wpfh-ail-suggest-btn" id="wpfh-ail-suggest-btn">
					<?php esc_html_e( 'Suggest Internal Links', 'forgehub-ai-internal-linker' ); ?>
				</button>
			</div>

			<div class="wpfh-ail-status" id="wpfh-ail-meta-status" role="status" aria-live="polite"></div>
			<div class="wpfh-ail-suggestions" id="wpfh-ail-suggestions"></div>
		</div>
		<?php
	}

	/**
	 * Render the Settings > AI Internal Linker page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = WPFH_AIL_Settings::get_all();
		$providers  = WPFH_AIL_AI::get_providers();
		$public_pts = get_post_types( array( 'public' => true ), 'objects' );
		$is_pro     = wpfh_ail_is_pro();
		?>
		<div class="wrap wpfh-ail-wrap">
			<div class="wpfh-ail-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub AI Internal Linker', 'forgehub-ai-internal-linker' ); ?></h1>
					<p class="wpfh-ail-subtitle">
						<?php esc_html_e( 'Bring-Your-Own-Key (BYOK) semantic internal linking assistant. Zero intermediary servers, full editorial control.', 'forgehub-ai-internal-linker' ); ?>
					</p>
				</div>
				<span class="wpfh-ail-badge <?php echo $is_pro ? 'wpfh-ail-badge-pro' : 'wpfh-ail-badge-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-ai-internal-linker' ) : esc_html__( 'Free Edition', 'forgehub-ai-internal-linker' ); ?>
				</span>
			</div>

			<div class="wpfh-ail-card">
				<h2><?php esc_html_e( 'BYOK Multi-AI & Linking Settings', 'forgehub-ai-internal-linker' ); ?></h2>
				<form method="post" action="options.php" id="wpfh-ail-settings-form">
					<?php settings_fields( 'wpfh_ail_settings_group' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="wpfh_ail_provider"><?php esc_html_e( 'AI Provider', 'forgehub-ai-internal-linker' ); ?></label>
							</th>
							<td>
								<select name="wpfh_ail_settings[provider]" id="wpfh_ail_provider" class="regular-text">
									<?php foreach ( $providers as $key => $info ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['provider'], $key ); ?>>
											<?php echo esc_html( $info['label'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description">
									<?php esc_html_e( 'Requests go directly from your server to your chosen provider. Zero middleman markup.', 'forgehub-ai-internal-linker' ); ?>
								</p>
							</td>
						</tr>

						<tr>
							<th scope="row">
								<label for="wpfh_ail_api_key"><?php esc_html_e( 'API Key', 'forgehub-ai-internal-linker' ); ?></label>
							</th>
							<td>
								<input type="password" name="wpfh_ail_settings[api_key]" id="wpfh_ail_api_key" value="<?php echo esc_attr( $settings['api_key'] ); ?>" class="regular-text" autocomplete="off" />
								<button type="button" class="button button-secondary" id="wpfh-ail-test-btn">
									<?php esc_html_e( 'Test API Connection', 'forgehub-ai-internal-linker' ); ?>
								</button>
								<div id="wpfh-ail-test-result" class="wpfh-ail-status" role="status" aria-live="polite"></div>
							</td>
						</tr>

						<tr>
							<th scope="row">
								<label for="wpfh_ail_model"><?php esc_html_e( 'Preset Model', 'forgehub-ai-internal-linker' ); ?></label>
							</th>
							<td>
								<select name="wpfh_ail_settings[model]" id="wpfh_ail_model" class="regular-text" data-selected="<?php echo esc_attr( $settings['model'] ); ?>">
									<?php
									$active_models = isset( $providers[ $settings['provider'] ]['models'] ) ? $providers[ $settings['provider'] ]['models'] : array();
									foreach ( $active_models as $m_id => $m_label ) :
										?>
										<option value="<?php echo esc_attr( $m_id ); ?>" <?php selected( $settings['model'], $m_id ); ?>>
											<?php echo esc_html( $m_label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>

						<tr>
							<th scope="row">
								<label for="wpfh_ail_custom_model"><?php esc_html_e( 'Custom Model ID (Optional)', 'forgehub-ai-internal-linker' ); ?></label>
							</th>
							<td>
								<input type="text" name="wpfh_ail_settings[custom_model]" id="wpfh_ail_custom_model" value="<?php echo esc_attr( $settings['custom_model'] ); ?>" class="regular-text" placeholder="e.g. gpt-4.1-mini, claude-sonnet-4-20250514" />
								<p class="description">
									<?php esc_html_e( 'Overrides the preset model dropdown when filled.', 'forgehub-ai-internal-linker' ); ?>
								</p>
							</td>
						</tr>

						<tr class="wpfh-ail-custom-endpoint-row" <?php echo 'custom' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
							<th scope="row">
								<label for="wpfh_ail_custom_endpoint"><?php esc_html_e( 'Custom OpenAI-Compatible Endpoint', 'forgehub-ai-internal-linker' ); ?></label>
							</th>
							<td>
								<input type="url" name="wpfh_ail_settings[custom_endpoint]" id="wpfh_ail_custom_endpoint" value="<?php echo esc_attr( $settings['custom_endpoint'] ); ?>" class="regular-text" placeholder="https://api.groq.com/openai/v1" />
							</td>
						</tr>

						<tr>
							<th scope="row"><?php esc_html_e( 'Enabled Post Types', 'forgehub-ai-internal-linker' ); ?></th>
							<td>
								<fieldset>
									<?php
									foreach ( $public_pts as $pt ) :
										if ( 'attachment' === $pt->name ) {
											continue;
										}
										$checked = in_array( $pt->name, (array) $settings['post_types'], true );
										?>
										<label class="wpfh-ail-check-inline">
											<input type="checkbox" name="wpfh_ail_settings[post_types][]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( $checked ); ?> />
											<?php echo esc_html( $pt->labels->singular_name ); ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
							</td>
						</tr>

						<tr>
							<th scope="row">
								<label for="wpfh_ail_max_suggestions"><?php esc_html_e( 'Suggestions Per Post', 'forgehub-ai-internal-linker' ); ?></label>
							</th>
							<td>
								<input type="number" min="1" max="5" name="wpfh_ail_settings[max_suggestions]" id="wpfh_ail_max_suggestions" value="<?php echo esc_attr( (string) $settings['max_suggestions'] ); ?>" class="small-text" />
								<p class="description"><?php esc_html_e( 'Default is 3 focused internal link suggestions per post.', 'forgehub-ai-internal-linker' ); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row">
								<label for="wpfh_ail_max_candidates"><?php esc_html_e( 'Max Candidate Posts Analyzed', 'forgehub-ai-internal-linker' ); ?></label>
							</th>
							<td>
								<input type="number" min="10" max="150" name="wpfh_ail_settings[max_candidates]" id="wpfh_ail_max_candidates" value="<?php echo esc_attr( (string) $settings['max_candidates'] ); ?>" class="small-text" />
							</td>
						</tr>

						<tr>
							<th scope="row"><?php esc_html_e( 'Link Guard & Attributes', 'forgehub-ai-internal-linker' ); ?></th>
							<td>
								<label class="wpfh-ail-check-block">
									<input type="checkbox" name="wpfh_ail_settings[exclude_already_linked]" value="1" <?php checked( ! empty( $settings['exclude_already_linked'] ) ); ?> />
									<?php esc_html_e( 'Skip URLs already linked inside the current post (duplicate link guard)', 'forgehub-ai-internal-linker' ); ?>
								</label>
								<label class="wpfh-ail-check-block">
									<input type="checkbox" name="wpfh_ail_settings[open_new_tab]" value="1" <?php checked( ! empty( $settings['open_new_tab'] ) ); ?> />
									<?php esc_html_e( 'Open inserted links in a new tab (target="_blank" rel="noopener")', 'forgehub-ai-internal-linker' ); ?>
								</label>
								<p>
									<label for="wpfh_ail_rel_attribute"><?php esc_html_e( 'Optional rel attribute:', 'forgehub-ai-internal-linker' ); ?></label>
									<select name="wpfh_ail_settings[rel_attribute]" id="wpfh_ail_rel_attribute">
										<option value="" <?php selected( $settings['rel_attribute'], '' ); ?>><?php esc_html_e( 'None (recommended for internal SEO)', 'forgehub-ai-internal-linker' ); ?></option>
										<option value="noopener" <?php selected( $settings['rel_attribute'], 'noopener' ); ?>>noopener</option>
										<option value="nofollow" <?php selected( $settings['rel_attribute'], 'nofollow' ); ?>>nofollow</option>
									</select>
								</p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save Settings', 'forgehub-ai-internal-linker' ) ); ?>
				</form>
			</div>

			<?php
			/**
			 * Render Pro workspace sections when Pro edition is active.
			 */
			do_action( 'wpfh_ail_render_pro_sections' );
			?>

			<div class="wpfh-ail-footer">
				<span>
					<?php
					printf(
						/* translators: %s: plugin version */
						esc_html__( 'ForgeHub AI Internal Linker v%s — 100%% BYOK, Zero-Nag Architecture.', 'forgehub-ai-internal-linker' ),
						esc_html( WPFH_AIL_VERSION )
					);
					?>
				</span>
				<?php if ( ! $is_pro ) : ?>
					<a href="<?php echo esc_url( wpfh_ail_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Priority Support & Pro', 'forgehub-ai-internal-linker' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX: Test BYOK API connection.
	 *
	 * @return void
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'wpfh_ail_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-internal-linker' ) ), 403 );
		}

		$override = array(
			'provider'        => isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'openai',
			'api_key'         => isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '',
			'model'           => isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '',
			'custom_model'    => isset( $_POST['custom_model'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_model'] ) ) : '',
			'custom_endpoint' => isset( $_POST['custom_endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['custom_endpoint'] ) ) : '',
		);

		$result = WPFH_AIL_AI::test_connection( $override );
		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}

		wp_send_json_error( array( 'message' => $result['error'] ) );
	}

	/**
	 * AJAX: Generate top internal link suggestions for the current post.
	 *
	 * @return void
	 */
	public function ajax_suggest_links() {
		check_ajax_referer( 'wpfh_ail_nonce', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied or invalid post ID.', 'forgehub-ai-internal-linker' ) ), 403 );
		}

		$post    = get_post( $post_id );
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : ( $post ? $post->post_title : '' );
		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : ( $post ? $post->post_content : '' );

		$settings   = WPFH_AIL_Settings::get_all();
		$candidates = WPFH_AIL_AI::get_candidate_posts( $post_id, $content, $settings );
		$result     = WPFH_AIL_AI::suggest_links( $title, $content, $candidates, (int) $settings['max_suggestions'] );

		$nudge = WPFH_AI_Internal_Linker::get_instance()->get_review_nudge();
		if ( empty( $result['success'] ) ) {
			if ( $nudge ) {
				$nudge->record_error();
			}
			wp_send_json_error( array( 'message' => $result['error'] ) );
		}

		if ( $nudge ) {
			$nudge->record_success();
		}

		wp_send_json_success(
			array(
				'suggestions' => $result['suggestions'],
				'candidates'  => count( $candidates ),
			)
		);
	}
}
