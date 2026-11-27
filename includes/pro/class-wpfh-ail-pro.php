<?php
/**
 * Pro Module for ForgeHub AI Internal Linker.
 *
 * Provides:
 * 1. Bulk AJAX Batch Internal Linking Engine
 * 2. Orphan Page Detector (0 inbound internal links)
 * 3. Keyword -> URL Automation Rules (safe the_content auto-linker)
 *
 * @package ForgeHub_AI_Internal_Linker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIL_Pro
 */
class WPFH_AIL_Pro {

	/**
	 * Option key for Keyword -> URL automation rules.
	 *
	 * @var string
	 */
	const RULES_OPTION = 'wpfh_ail_keyword_rules';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AIL_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AIL_Pro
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
		add_action( 'wpfh_ail_render_pro_sections', array( $this, 'render_pro_workspace' ) );
		add_action( 'wp_ajax_wpfh_ail_pro_get_batch_queue', array( $this, 'ajax_get_batch_queue' ) );
		add_action( 'wp_ajax_wpfh_ail_pro_process_batch_item', array( $this, 'ajax_process_batch_item' ) );
		add_action( 'wp_ajax_wpfh_ail_pro_scan_orphans', array( $this, 'ajax_scan_orphans' ) );
		add_action( 'wp_ajax_wpfh_ail_pro_save_rules', array( $this, 'ajax_save_rules' ) );
		add_filter( 'the_content', array( $this, 'apply_keyword_rules_to_content' ), 20 );
	}

	/**
	 * Return saved keyword rules.
	 *
	 * @return array
	 */
	public static function get_rules() {
		$rules = get_option( self::RULES_OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Render Pro Workspace inside Settings > AI Internal Linker.
	 *
	 * @return void
	 */
	public function render_pro_workspace() {
		$rules      = self::get_rules();
		$settings   = WPFH_AIL_Settings::get_all();
		$post_types = ! empty( $settings['post_types'] ) ? $settings['post_types'] : array( 'post', 'page' );
		?>
		<div class="wpfh-ail-card" id="wpfh-ail-pro-bulk">
			<h2><?php esc_html_e( 'Bulk AJAX Internal Linking Engine (Pro)', 'forgehub-ai-internal-linker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Scan published posts in safe one-by-one AJAX batches and automatically insert AI-matched internal links without duplicating existing links or touching headings.', 'forgehub-ai-internal-linker' ); ?>
			</p>
			<div class="wpfh-ail-pro-controls">
				<label>
					<?php esc_html_e( 'Post Type:', 'forgehub-ai-internal-linker' ); ?>
					<select id="wpfh-ail-batch-post-type">
						<option value="all"><?php esc_html_e( 'All Enabled Types', 'forgehub-ai-internal-linker' ); ?></option>
						<?php foreach ( $post_types as $pt ) : ?>
							<option value="<?php echo esc_attr( $pt ); ?>"><?php echo esc_html( ucfirst( $pt ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>
					<?php esc_html_e( 'Max Links to Add / Post:', 'forgehub-ai-internal-linker' ); ?>
					<input type="number" id="wpfh-ail-batch-max-links" value="2" min="1" max="5" class="small-text" />
				</label>
				<button type="button" class="button button-primary" id="wpfh-ail-batch-start">
					<?php esc_html_e( 'Start Bulk Internal Linking', 'forgehub-ai-internal-linker' ); ?>
				</button>
				<button type="button" class="button button-secondary" id="wpfh-ail-batch-stop" disabled>
					<?php esc_html_e( 'Stop', 'forgehub-ai-internal-linker' ); ?>
				</button>
			</div>
			<div class="wpfh-ail-progress-wrap" id="wpfh-ail-batch-progress-wrap" style="display:none;">
				<div class="wpfh-ail-progress-bar" id="wpfh-ail-batch-progress-bar"></div>
			</div>
			<div class="wpfh-ail-status" id="wpfh-ail-batch-status" role="status" aria-live="polite"></div>
			<div class="wpfh-ail-log" id="wpfh-ail-batch-log"></div>
		</div>

		<div class="wpfh-ail-card" id="wpfh-ail-pro-orphans">
			<h2><?php esc_html_e( 'Orphan Page Detector (Pro)', 'forgehub-ai-internal-linker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Find published posts and pages with zero inbound internal links so search crawlers and readers never miss them.', 'forgehub-ai-internal-linker' ); ?>
			</p>
			<p>
				<button type="button" class="button button-primary" id="wpfh-ail-scan-orphans-btn">
					<?php esc_html_e( 'Scan for Orphan Pages', 'forgehub-ai-internal-linker' ); ?>
				</button>
			</p>
			<div class="wpfh-ail-status" id="wpfh-ail-orphan-status" role="status" aria-live="polite"></div>
			<div id="wpfh-ail-orphan-results"></div>
		</div>

		<div class="wpfh-ail-card" id="wpfh-ail-pro-rules">
			<h2><?php esc_html_e( 'Keyword to URL Automation Rules (Pro)', 'forgehub-ai-internal-linker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Automatically link exact keywords to target URLs on render without modifying database content or touching existing anchors and headings.', 'forgehub-ai-internal-linker' ); ?>
			</p>
			<table class="widefat striped wpfh-ail-rules-table" id="wpfh-ail-rules-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Keyword / Phrase', 'forgehub-ai-internal-linker' ); ?></th>
						<th><?php esc_html_e( 'Target URL', 'forgehub-ai-internal-linker' ); ?></th>
						<th><?php esc_html_e( 'Max / Post', 'forgehub-ai-internal-linker' ); ?></th>
						<th><?php esc_html_e( 'New Tab', 'forgehub-ai-internal-linker' ); ?></th>
						<th><?php esc_html_e( 'Action', 'forgehub-ai-internal-linker' ); ?></th>
					</tr>
				</thead>
				<tbody id="wpfh-ail-rules-body">
					<?php
					if ( empty( $rules ) ) {
						$rules = array(
							array(
								'keyword'      => '',
								'url'          => '',
								'max_per_post' => 1,
								'new_tab'      => 0,
							),
						);
					}
					foreach ( $rules as $rule ) :
						?>
						<tr class="wpfh-ail-rule-row">
							<td><input type="text" class="regular-text wpfh-ail-rule-keyword" value="<?php echo esc_attr( $rule['keyword'] ?? '' ); ?>" placeholder="e.g. Core Web Vitals" /></td>
							<td><input type="url" class="regular-text wpfh-ail-rule-url" value="<?php echo esc_attr( $rule['url'] ?? '' ); ?>" placeholder="https://example.com/core-web-vitals/" /></td>
							<td><input type="number" class="small-text wpfh-ail-rule-max" min="1" max="10" value="<?php echo esc_attr( (string) ( $rule['max_per_post'] ?? 1 ) ); ?>" /></td>
							<td><input type="checkbox" class="wpfh-ail-rule-newtab" <?php checked( ! empty( $rule['new_tab'] ) ); ?> /></td>
							<td><button type="button" class="button button-link-delete wpfh-ail-remove-rule"><?php esc_html_e( 'Remove', 'forgehub-ai-internal-linker' ); ?></button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="wpfh-ail-rules-actions">
				<button type="button" class="button button-secondary" id="wpfh-ail-add-rule-btn">
					<?php esc_html_e( '+ Add Rule', 'forgehub-ai-internal-linker' ); ?>
				</button>
				<button type="button" class="button button-primary" id="wpfh-ail-save-rules-btn">
					<?php esc_html_e( 'Save Keyword Rules', 'forgehub-ai-internal-linker' ); ?>
				</button>
			</p>
			<div class="wpfh-ail-status" id="wpfh-ail-rules-status" role="status" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * AJAX: Return list of published post IDs for bulk linking queue.
	 *
	 * @return void
	 */
	public function ajax_get_batch_queue() {
		check_ajax_referer( 'wpfh_ail_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-internal-linker' ) ), 403 );
		}

		$settings   = WPFH_AIL_Settings::get_all();
		$post_type  = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'all';
		$post_types = ( 'all' === $post_type ) ? $settings['post_types'] : array( $post_type );

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'fields'                 => 'ids',
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		wp_send_json_success(
			array(
				'post_ids' => array_map( 'absint', $query->posts ),
				'total'    => count( $query->posts ),
			)
		);
	}

	/**
	 * AJAX: Process a single post in the bulk internal linking queue.
	 *
	 * @return void
	 */
	public function ajax_process_batch_item() {
		check_ajax_referer( 'wpfh_ail_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-internal-linker' ) ), 403 );
		}

		$post_id   = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$max_links = isset( $_POST['max_links'] ) ? max( 1, min( 5, absint( $_POST['max_links'] ) ) ) : 2;
		$post      = get_post( $post_id );

		if ( ! $post || 'publish' !== $post->post_status ) {
			wp_send_json_error( array( 'message' => __( 'Post not found or not published.', 'forgehub-ai-internal-linker' ) ) );
		}

		$settings   = WPFH_AIL_Settings::get_all();
		$candidates = WPFH_AIL_AI::get_candidate_posts( $post_id, $post->post_content, $settings );
		$result     = WPFH_AIL_AI::suggest_links( $post->post_title, $post->post_content, $candidates, $max_links );

		if ( empty( $result['success'] ) ) {
			wp_send_json_error(
				array(
					'post_id' => $post_id,
					'title'   => $post->post_title,
					'message' => $result['error'],
				)
			);
		}

		$updated_content = $post->post_content;
		$inserted        = 0;

		foreach ( $result['suggestions'] as $suggestion ) {
			$after = self::inject_link_safely( $updated_content, $suggestion['anchor_text'], $suggestion['html'] );
			if ( $after !== $updated_content ) {
				$updated_content = $after;
				++$inserted;
			}
		}

		if ( $inserted > 0 ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $updated_content,
				)
			);
			$nudge = WPFH_AI_Internal_Linker::get_instance()->get_review_nudge();
			if ( $nudge ) {
				$nudge->record_success( $inserted );
			}
		}

		wp_send_json_success(
			array(
				'post_id'  => $post_id,
				'title'    => $post->post_title,
				'inserted' => $inserted,
			)
		);
	}

	/**
	 * AJAX: Scan all published posts/pages to detect orphan pages (0 inbound internal links).
	 *
	 * @return void
	 */
	public function ajax_scan_orphans() {
		check_ajax_referer( 'wpfh_ail_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-internal-linker' ) ), 403 );
		}

		$settings   = WPFH_AIL_Settings::get_all();
		$post_types = ! empty( $settings['post_types'] ) ? $settings['post_types'] : array( 'post', 'page' );

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => 250,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$inbound_counts = array();
		$posts_meta     = array();
		$url_to_id      = array();
		$site_host      = wp_parse_url( home_url(), PHP_URL_HOST );

		foreach ( $query->posts as $p ) {
			$permalink                 = get_permalink( $p->ID );
			$norm_url                  = untrailingslashit( strtolower( (string) $permalink ) );
			$url_to_id[ $norm_url ]    = (int) $p->ID;
			$inbound_counts[ $p->ID ]  = 0;
			$posts_meta[ $p->ID ]      = array(
				'id'        => (int) $p->ID,
				'title'     => $p->post_title,
				'post_type' => $p->post_type,
				'url'       => $permalink,
				'edit_url'  => get_edit_post_link( $p->ID, 'raw' ),
				'outbound'  => 0,
			);
		}

		foreach ( $query->posts as $p ) {
			if ( preg_match_all( '/href=["\']([^"\']+)["\']/i', (string) $p->post_content, $matches ) ) {
				$seen_targets = array();
				foreach ( $matches[1] as $href ) {
					$href_host = wp_parse_url( $href, PHP_URL_HOST );
					if ( $href_host && $site_host && strtolower( $href_host ) !== strtolower( $site_host ) ) {
						continue;
					}
					$abs_href = ( 0 === strpos( $href, '/' ) ) ? home_url( $href ) : $href;
					$norm     = untrailingslashit( strtolower( (string) strtok( $abs_href, '#?' ) ) );
					if ( isset( $url_to_id[ $norm ] ) ) {
						$target_id = $url_to_id[ $norm ];
						if ( $target_id !== (int) $p->ID && ! in_array( $target_id, $seen_targets, true ) ) {
							++$inbound_counts[ $target_id ];
							++$posts_meta[ $p->ID ]['outbound'];
							$seen_targets[] = $target_id;
						}
					}
				}
			}
		}

		$orphans = array();
		foreach ( $inbound_counts as $pid => $count ) {
			if ( 0 === $count ) {
				$orphans[] = $posts_meta[ $pid ];
			}
		}

		wp_send_json_success(
			array(
				'total_scanned' => count( $query->posts ),
				'orphan_count'  => count( $orphans ),
				'orphans'       => $orphans,
			)
		);
	}

	/**
	 * AJAX: Save Keyword -> URL automation rules.
	 *
	 * @return void
	 */
	public function ajax_save_rules() {
		check_ajax_referer( 'wpfh_ail_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-internal-linker' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded JSON is sanitized field by field below.
		$raw_json = isset( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : '[]';
		$decoded  = json_decode( (string) $raw_json, true );
		$clean    = array();

		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$kw  = isset( $row['keyword'] ) ? trim( sanitize_text_field( (string) $row['keyword'] ) ) : '';
				$url = isset( $row['url'] ) ? esc_url_raw( trim( (string) $row['url'] ) ) : '';
				if ( '' === $kw || '' === $url ) {
					continue;
				}
				$clean[] = array(
					'keyword'      => $kw,
					'url'          => $url,
					'max_per_post' => isset( $row['max_per_post'] ) ? max( 1, min( 10, absint( $row['max_per_post'] ) ) ) : 1,
					'new_tab'      => ! empty( $row['new_tab'] ) ? 1 : 0,
				);
			}
		}

		update_option( self::RULES_OPTION, $clean );

		wp_send_json_success(
			array(
				'count'   => count( $clean ),
				/* translators: %d: number of saved keyword rules */
				'message' => sprintf( __( 'Saved %d keyword automation rule(s).', 'forgehub-ai-internal-linker' ), count( $clean ) ),
			)
		);
	}

	/**
	 * Apply Keyword -> URL automation rules safely on frontend singular content.
	 *
	 * @param string $content Post HTML content.
	 * @return string
	 */
	public function apply_keyword_rules_to_content( $content ) {
		if ( is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$rules = self::get_rules();
		if ( empty( $rules ) ) {
			return $content;
		}

		$current_url = untrailingslashit( strtolower( (string) get_permalink() ) );

		foreach ( $rules as $rule ) {
			$keyword = isset( $rule['keyword'] ) ? (string) $rule['keyword'] : '';
			$url     = isset( $rule['url'] ) ? (string) $rule['url'] : '';
			$max     = isset( $rule['max_per_post'] ) ? max( 1, (int) $rule['max_per_post'] ) : 1;

			if ( '' === $keyword || '' === $url ) {
				continue;
			}
			if ( untrailingslashit( strtolower( $url ) ) === $current_url ) {
				continue;
			}

			$attrs = 'href="' . esc_url( $url ) . '"';
			if ( ! empty( $rule['new_tab'] ) ) {
				$attrs .= ' target="_blank" rel="noopener"';
			}

			$link_html = '<a ' . $attrs . '>$0</a>';
			$content   = self::replace_text_outside_protected_tags( $content, $keyword, $link_html, $max );
		}

		return $content;
	}

	/**
	 * Safely inject an anchor HTML snippet on the first match of anchor_text outside HTML tags/anchors/headings.
	 *
	 * @param string $content     HTML content.
	 * @param string $anchor_text Anchor text to match.
	 * @param string $link_html   Full anchor HTML.
	 * @return string
	 */
	private static function inject_link_safely( $content, $anchor_text, $link_html ) {
		$safe_replacement = str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $link_html );
		return self::replace_text_outside_protected_tags( $content, $anchor_text, $safe_replacement, 1 );
	}

	/**
	 * Replace occurrences of a phrase only in plain text nodes outside <a>, <h1>-<h6>, <code>, <pre>, <script>, <style>.
	 *
	 * @param string $html        Input HTML.
	 * @param string $phrase      Plain text phrase.
	 * @param string $replacement Replacement HTML.
	 * @param int    $limit       Max replacements.
	 * @return string
	 */
	private static function replace_text_outside_protected_tags( $html, $phrase, $replacement, $limit = 1 ) {
		if ( '' === $phrase || $limit <= 0 ) {
			return $html;
		}

		$parts          = preg_split( '/(<[^>]+>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$protected_tags = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'script', 'style' );
		$depth          = array();
		$replaced       = 0;
		$pattern        = '/\b' . preg_quote( $phrase, '/' ) . '\b/iu';

		foreach ( $parts as $idx => $part ) {
			if ( 0 === strpos( $part, '<' ) ) {
				if ( preg_match( '/^<\s*(\/)?\s*([a-z0-9]+)/i', $part, $m ) ) {
					$is_close = ! empty( $m[1] );
					$tag      = strtolower( $m[2] );
					if ( in_array( $tag, $protected_tags, true ) ) {
						if ( $is_close ) {
							$depth[ $tag ] = max( 0, ( $depth[ $tag ] ?? 1 ) - 1 );
						} elseif ( false === strpos( $part, '/>' ) ) {
							$depth[ $tag ] = ( $depth[ $tag ] ?? 0 ) + 1;
						}
					}
				}
				continue;
			}

			if ( $replaced >= $limit ) {
				continue;
			}

			$in_protected = false;
			foreach ( $depth as $count ) {
				if ( $count > 0 ) {
					$in_protected = true;
					break;
				}
			}
			if ( $in_protected ) {
				continue;
			}

			$remaining    = $limit - $replaced;
			$count_done   = 0;
			$parts[ $idx ] = preg_replace( $pattern, $replacement, $part, $remaining, $count_done );
			$replaced     += $count_done;
		}

		return implode( '', $parts );
	}
}
