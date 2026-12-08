<?php
/**
 * Admin screens: bulk writer and settings.
 *
 * @package AIMW
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class AIMW_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'AI Meta Writer', 'ai-meta-writer-for-rank-math' ),
			__( 'AI Meta Writer', 'ai-meta-writer-for-rank-math' ),
			'edit_posts',
			'aimw',
			array( __CLASS__, 'render_bulk' ),
			'dashicons-edit-large',
			81
		);
		add_submenu_page( 'aimw', __( 'Bulk Writer', 'ai-meta-writer-for-rank-math' ), __( 'Bulk Writer', 'ai-meta-writer-for-rank-math' ), 'edit_posts', 'aimw', array( __CLASS__, 'render_bulk' ) );
		add_submenu_page( 'aimw', __( 'Settings', 'ai-meta-writer-for-rank-math' ), __( 'Settings', 'ai-meta-writer-for-rank-math' ), 'manage_options', 'aimw-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Scripts and styles on our pages only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'aimw' ) ) {
			return;
		}
		wp_enqueue_style( 'aimw-admin', AIMW_URL . 'assets/admin.css', array(), AIMW_VERSION );

		$settings  = AIMW_Settings::get();
		$providers = AIMW_Settings::providers();
		$provider  = $settings['provider'];

		wp_enqueue_script( 'aimw-admin', AIMW_URL . 'assets/admin.js', array( 'wp-api-fetch' ), AIMW_VERSION, true );
		wp_localize_script(
			'aimw-admin',
			'AIMW',
			array(
				'page'        => false !== strpos( $hook, 'aimw-settings' ) ? 'settings' : 'bulk',
				'postTypes'   => AIMW_Rest::post_types(),
				'provider'    => $provider,
				'providerLbl' => $providers[ $provider ]['label'],
				'model'       => $settings['models'][ $provider ],
				'hasKey'      => 'demo' === $provider || '' !== AIMW_Settings::api_key( $provider ),
				'titleMax'    => (int) $settings['title_max'],
				'titleBudget' => AIMW_Generator::title_budget( $settings ),
				'descMin'     => (int) $settings['desc_min'],
				'descMax'     => (int) $settings['desc_max'],
				'suffix'      => $settings['append_site_name'] ? ' ' . AIMW_Rank_Math::separator() . ' ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) : '',
				'delayMs'     => (int) $settings['delay_ms'],
				'rankMath'    => AIMW_Rank_Math::active(),
				'settingsUrl' => admin_url( 'admin.php?page=aimw-settings' ),
			)
		);
	}

	/**
	 * Bulk writer page. The table is drawn by admin.js.
	 */
	public static function render_bulk() {
		?>
		<div class="wrap aimw">
			<h1 class="aimw-h1"><?php esc_html_e( 'AI Meta Writer', 'ai-meta-writer-for-rank-math' ); ?></h1>
			<p class="aimw-sub"><?php esc_html_e( 'Pick posts, generate SEO titles and descriptions, review and edit them, then save to Rank Math. Nothing is saved until you approve it, and every save can be undone.', 'ai-meta-writer-for-rank-math' ); ?></p>
			<?php self::notices(); ?>
			<div id="aimw-app"><p><?php esc_html_e( 'Loading...', 'ai-meta-writer-for-rank-math' ); ?></p></div>
		</div>
		<?php
	}

	/**
	 * Notices shown on both pages.
	 */
	private static function notices() {
		if ( ! AIMW_Rank_Math::active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Rank Math is not active. Values are still saved to the Rank Math fields, but they only show on your site when Rank Math is active.', 'ai-meta-writer-for-rank-math' ) . '</p></div>';
		}
	}

	/**
	 * Settings page.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s         = AIMW_Settings::get();
		$providers = AIMW_Settings::providers();
		$opt       = AIMW_Settings::OPTION;
		$kopt      = AIMW_Settings::KEY_OPTION;
		?>
		<div class="wrap aimw">
			<h1 class="aimw-h1"><?php esc_html_e( 'AI Meta Writer settings', 'ai-meta-writer-for-rank-math' ); ?></h1>
			<?php self::notices(); ?>
			<form method="post" action="options.php" class="aimw-settings" autocomplete="off">
				<?php settings_fields( 'aimw_settings_group' ); ?>

				<div class="aimw-card">
					<h2><?php esc_html_e( 'AI provider', 'ai-meta-writer-for-rank-math' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Bring your own API key. Requests go straight from your server to the provider you choose. The key is stored in your WordPress database and never shown again after saving. You can also define it in wp-config.php (see README).', 'ai-meta-writer-for-rank-math' ); ?></p>
					<table class="form-table" role="presentation">
						<?php foreach ( $providers as $id => $p ) : ?>
							<tr class="aimw-provider-row">
								<th scope="row">
									<label>
										<input type="radio" name="<?php echo esc_attr( $opt ); ?>[provider]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $s['provider'], $id ); ?> />
										<?php echo esc_html( $p['label'] ); ?>
									</label>
								</th>
								<td>
									<p class="description"><?php echo esc_html( $p['note'] ); ?></p>
									<?php if ( $p['needs_key'] ) : ?>
										<div class="aimw-inline">
											<label><?php esc_html_e( 'API key', 'ai-meta-writer-for-rank-math' ); ?>
												<?php if ( AIMW_Settings::key_from_constant( $id ) ) : ?>
													<code><?php echo esc_html( $p['key_prefix'] ); ?></code> <?php esc_html_e( 'set in wp-config.php', 'ai-meta-writer-for-rank-math' ); ?>
												<?php else : ?>
													<input type="password" class="regular-text" name="<?php echo esc_attr( $kopt ); ?>[<?php echo esc_attr( $id ); ?>]" value="" placeholder="<?php echo esc_attr( AIMW_Settings::key_hint( $id ) ? sprintf( /* translators: masked key */ __( 'Saved (%s). Leave empty to keep.', 'ai-meta-writer-for-rank-math' ), AIMW_Settings::key_hint( $id ) ) : __( 'Paste your key', 'ai-meta-writer-for-rank-math' ) ); ?>" autocomplete="new-password" />
												<?php endif; ?>
											</label>
											<?php if ( AIMW_Settings::key_hint( $id ) && ! AIMW_Settings::key_from_constant( $id ) ) : ?>
												<label class="aimw-remove"><input type="checkbox" name="<?php echo esc_attr( $kopt ); ?>[remove_<?php echo esc_attr( $id ); ?>]" value="1" /> <?php esc_html_e( 'Remove key', 'ai-meta-writer-for-rank-math' ); ?></label>
											<?php endif; ?>
											<a href="<?php echo esc_url( $p['key_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a key', 'ai-meta-writer-for-rank-math' ); ?></a>
										</div>
										<div class="aimw-inline">
											<label><?php esc_html_e( 'Model', 'ai-meta-writer-for-rank-math' ); ?>
												<input type="text" list="aimw-models-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $opt ); ?>[models][<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( $s['models'][ $id ] ); ?>" />
											</label>
											<datalist id="aimw-models-<?php echo esc_attr( $id ); ?>">
												<?php foreach ( $p['models'] as $m ) : ?>
													<option value="<?php echo esc_attr( $m ); ?>"></option>
												<?php endforeach; ?>
											</datalist>
										</div>
									<?php else : ?>
										<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[models][<?php echo esc_attr( $id ); ?>]" value="rules" />
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>
					<p>
						<button type="button" class="button" id="aimw-test"><?php esc_html_e( 'Test saved connection', 'ai-meta-writer-for-rank-math' ); ?></button>
						<span id="aimw-test-result" class="aimw-test-result" aria-live="polite"></span>
					</p>
				</div>

				<div class="aimw-card">
					<h2><?php esc_html_e( 'Writing rules', 'ai-meta-writer-for-rank-math' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="aimw-context"><?php esc_html_e( 'About your site', 'ai-meta-writer-for-rank-math' ); ?></label></th>
							<td>
								<textarea id="aimw-context" class="large-text" rows="3" name="<?php echo esc_attr( $opt ); ?>[site_context]" placeholder="<?php esc_attr_e( 'Example: Online store selling handmade ceramic tableware to home cooks in the US and UK.', 'ai-meta-writer-for-rank-math' ); ?>"><?php echo esc_textarea( $s['site_context'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'One or two sentences: what you sell or write about, and for whom. Sent with every request.', 'ai-meta-writer-for-rank-math' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aimw-tone"><?php esc_html_e( 'Tone', 'ai-meta-writer-for-rank-math' ); ?></label></th>
							<td>
								<select id="aimw-tone" name="<?php echo esc_attr( $opt ); ?>[tone]">
									<?php foreach ( AIMW_Settings::tones() as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['tone'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aimw-lang"><?php esc_html_e( 'Language', 'ai-meta-writer-for-rank-math' ); ?></label></th>
							<td>
								<input id="aimw-lang" type="text" name="<?php echo esc_attr( $opt ); ?>[language]" value="<?php echo esc_attr( $s['language'] ); ?>" placeholder="<?php esc_attr_e( 'Same as content', 'ai-meta-writer-for-rank-math' ); ?>" />
								<p class="description"><?php esc_html_e( 'Leave empty to match each page. Or set one, like "British English" or "German".', 'ai-meta-writer-for-rank-math' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Lengths', 'ai-meta-writer-for-rank-math' ); ?></th>
							<td class="aimw-lengths">
								<label><?php esc_html_e( 'Title max', 'ai-meta-writer-for-rank-math' ); ?> <input type="number" min="30" max="80" name="<?php echo esc_attr( $opt ); ?>[title_max]" value="<?php echo esc_attr( $s['title_max'] ); ?>" /></label>
								<label><?php esc_html_e( 'Description min', 'ai-meta-writer-for-rank-math' ); ?> <input type="number" min="50" max="200" name="<?php echo esc_attr( $opt ); ?>[desc_min]" value="<?php echo esc_attr( $s['desc_min'] ); ?>" /></label>
								<label><?php esc_html_e( 'Description max', 'ai-meta-writer-for-rank-math' ); ?> <input type="number" min="70" max="320" name="<?php echo esc_attr( $opt ); ?>[desc_max]" value="<?php echo esc_attr( $s['desc_max'] ); ?>" /></label>
								<p class="description"><?php esc_html_e( 'Characters. Defaults (60 / 120 / 155) fit what Google usually shows.', 'ai-meta-writer-for-rank-math' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Options', 'ai-meta-writer-for-rank-math' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[append_site_name]" value="1" <?php checked( $s['append_site_name'], 1 ); ?> /> <?php esc_html_e( 'Add separator and site name to titles (Rank Math variables %sep% %sitename%)', 'ai-meta-writer-for-rank-math' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[suggest_keyword]" value="1" <?php checked( $s['suggest_keyword'], 1 ); ?> /> <?php esc_html_e( 'Fill the Rank Math focus keyword when it is empty', 'ai-meta-writer-for-rank-math' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aimw-delay"><?php esc_html_e( 'Pause between requests', 'ai-meta-writer-for-rank-math' ); ?></label></th>
							<td>
								<input id="aimw-delay" type="number" min="0" max="60000" step="100" name="<?php echo esc_attr( $opt ); ?>[delay_ms]" value="<?php echo esc_attr( $s['delay_ms'] ); ?>" /> ms
								<p class="description"><?php esc_html_e( 'Free tiers limit requests per minute. 1500 ms is safe for most. On a rate limit the plugin waits and retries once.', 'ai-meta-writer-for-rank-math' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save settings', 'ai-meta-writer-for-rank-math' ) ); ?>
			</form>
		</div>
		<?php
	}
}
