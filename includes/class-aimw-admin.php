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
			__( 'AI Meta Writer', 'ai-seo-meta-writer' ),
			__( 'AI Meta Writer', 'ai-seo-meta-writer' ),
			'edit_posts',
			'aimw',
			array( __CLASS__, 'render_bulk' ),
			'dashicons-edit-large',
			81
		);
		add_submenu_page( 'aimw', __( 'Bulk Writer', 'ai-seo-meta-writer' ), __( 'Bulk Writer', 'ai-seo-meta-writer' ), 'edit_posts', 'aimw', array( __CLASS__, 'render_bulk' ) );
		add_submenu_page( 'aimw', __( 'Settings', 'ai-seo-meta-writer' ), __( 'Settings', 'ai-seo-meta-writer' ), 'manage_options', 'aimw-settings', array( __CLASS__, 'render_settings' ) );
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
				'suffix'      => $settings['append_site_name'] ? ' ' . AIMW_SEO::separator() . ' ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) : '',
				'seoLabel'    => AIMW_SEO::target()['label'],
				'seoHasKw'    => ! empty( AIMW_SEO::target()['supports_kw'] ),
				'delayMs'     => (int) $settings['delay_ms'],
				'seoActive'   => AIMW_SEO::active(),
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
			<h1 class="aimw-h1"><?php esc_html_e( 'AI Meta Writer', 'ai-seo-meta-writer' ); ?></h1>
			<p class="aimw-sub"><?php esc_html_e( 'Pick posts, generate SEO titles and descriptions, review and edit them, then save them to your SEO plugin. Nothing is saved until you approve it, and every save can be undone.', 'ai-seo-meta-writer' ); ?></p>
			<?php self::notices(); ?>
			<div id="aimw-app"><p><?php esc_html_e( 'Loading...', 'ai-seo-meta-writer' ); ?></p></div>
		</div>
		<?php
	}

	/**
	 * Notices shown on both pages.
	 */
	private static function notices() {
		$t = AIMW_SEO::target();
		if ( ! AIMW_SEO::active_targets() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'No supported SEO plugin is active (Rank Math, Yoast SEO, All in One SEO, SEOPress or The SEO Framework). Values are saved to the Rank Math fields until you activate one.', 'ai-seo-meta-writer' ) . '</p></div>';
		} elseif ( ! $t['active'] ) {
			/* translators: %s: SEO plugin name */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'Settings say to save to %s, but it is not active. Values will be stored but not shown on your site.', 'ai-seo-meta-writer' ), $t['label'] ) ) . '</p></div>';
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
			<h1 class="aimw-h1"><?php esc_html_e( 'AI Meta Writer settings', 'ai-seo-meta-writer' ); ?></h1>
			<?php self::notices(); ?>
			<form method="post" action="options.php" class="aimw-settings" autocomplete="off">
				<?php settings_fields( 'aimw_settings_group' ); ?>

				<div class="aimw-card">
					<h2><?php esc_html_e( 'SEO plugin', 'ai-seo-meta-writer' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="aimw-seo"><?php esc_html_e( 'Save titles and descriptions to', 'ai-seo-meta-writer' ); ?></label></th>
							<td>
								<select id="aimw-seo" name="<?php echo esc_attr( $opt ); ?>[seo_plugin]">
									<?php
									$auto_t = AIMW_SEO::active_targets();
									$auto_l = $auto_t ? reset( $auto_t ) : __( 'none active', 'ai-seo-meta-writer' );
									?>
									<option value="auto" <?php selected( $s['seo_plugin'], 'auto' ); ?>><?php echo esc_html( sprintf( /* translators: %s: plugin name */ __( 'Auto-detect (%s)', 'ai-seo-meta-writer' ), $auto_l ) ); ?></option>
									<?php foreach ( AIMW_SEO::targets() as $tid => $t ) : ?>
										<option value="<?php echo esc_attr( $tid ); ?>" <?php selected( $s['seo_plugin'], $tid ); ?>><?php echo esc_html( $t['label'] . ( $t['active'] ? '' : ' (' . __( 'not active', 'ai-seo-meta-writer' ) . ')' ) ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Supports Rank Math, Yoast SEO, All in One SEO, SEOPress and The SEO Framework. Auto-detect picks the active one.', 'ai-seo-meta-writer' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="aimw-card">
					<h2><?php esc_html_e( 'AI provider', 'ai-seo-meta-writer' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Bring your own API key. Requests go straight from your server to the provider you choose. The key is stored in your WordPress database and never shown again after saving. You can also define it in wp-config.php (see README).', 'ai-seo-meta-writer' ); ?></p>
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
											<label><?php esc_html_e( 'API key', 'ai-seo-meta-writer' ); ?>
												<?php if ( AIMW_Settings::key_from_constant( $id ) ) : ?>
													<code><?php echo esc_html( $p['key_prefix'] ); ?></code> <?php esc_html_e( 'set in wp-config.php', 'ai-seo-meta-writer' ); ?>
												<?php else : ?>
													<input type="password" class="regular-text" name="<?php echo esc_attr( $kopt ); ?>[<?php echo esc_attr( $id ); ?>]" value="" placeholder="<?php echo esc_attr( AIMW_Settings::key_hint( $id ) ? sprintf( /* translators: masked key */ __( 'Saved (%s). Leave empty to keep.', 'ai-seo-meta-writer' ), AIMW_Settings::key_hint( $id ) ) : __( 'Paste your key', 'ai-seo-meta-writer' ) ); ?>" autocomplete="new-password" />
												<?php endif; ?>
											</label>
											<?php if ( AIMW_Settings::key_hint( $id ) && ! AIMW_Settings::key_from_constant( $id ) ) : ?>
												<label class="aimw-remove"><input type="checkbox" name="<?php echo esc_attr( $kopt ); ?>[remove_<?php echo esc_attr( $id ); ?>]" value="1" /> <?php esc_html_e( 'Remove key', 'ai-seo-meta-writer' ); ?></label>
											<?php endif; ?>
											<a href="<?php echo esc_url( $p['key_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a key', 'ai-seo-meta-writer' ); ?></a>
										</div>
										<div class="aimw-inline">
											<label><?php esc_html_e( 'Model', 'ai-seo-meta-writer' ); ?>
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
						<button type="button" class="button" id="aimw-test"><?php esc_html_e( 'Test saved connection', 'ai-seo-meta-writer' ); ?></button>
						<span id="aimw-test-result" class="aimw-test-result" aria-live="polite"></span>
					</p>
				</div>

				<div class="aimw-card">
					<h2><?php esc_html_e( 'Writing rules', 'ai-seo-meta-writer' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="aimw-context"><?php esc_html_e( 'About your site', 'ai-seo-meta-writer' ); ?></label></th>
							<td>
								<textarea id="aimw-context" class="large-text" rows="3" name="<?php echo esc_attr( $opt ); ?>[site_context]" placeholder="<?php esc_attr_e( 'Example: Online store selling handmade ceramic tableware to home cooks in the US and UK.', 'ai-seo-meta-writer' ); ?>"><?php echo esc_textarea( $s['site_context'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'One or two sentences: what you sell or write about, and for whom. Sent with every request.', 'ai-seo-meta-writer' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aimw-tone"><?php esc_html_e( 'Tone', 'ai-seo-meta-writer' ); ?></label></th>
							<td>
								<select id="aimw-tone" name="<?php echo esc_attr( $opt ); ?>[tone]">
									<?php foreach ( AIMW_Settings::tones() as $k => $label ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['tone'], $k ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aimw-lang"><?php esc_html_e( 'Language', 'ai-seo-meta-writer' ); ?></label></th>
							<td>
								<input id="aimw-lang" type="text" name="<?php echo esc_attr( $opt ); ?>[language]" value="<?php echo esc_attr( $s['language'] ); ?>" placeholder="<?php esc_attr_e( 'Same as content', 'ai-seo-meta-writer' ); ?>" />
								<p class="description"><?php esc_html_e( 'Leave empty to match each page. Or set one, like "British English" or "German".', 'ai-seo-meta-writer' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Lengths', 'ai-seo-meta-writer' ); ?></th>
							<td class="aimw-lengths">
								<label><?php esc_html_e( 'Title max', 'ai-seo-meta-writer' ); ?> <input type="number" min="30" max="80" name="<?php echo esc_attr( $opt ); ?>[title_max]" value="<?php echo esc_attr( $s['title_max'] ); ?>" /></label>
								<label><?php esc_html_e( 'Description min', 'ai-seo-meta-writer' ); ?> <input type="number" min="50" max="200" name="<?php echo esc_attr( $opt ); ?>[desc_min]" value="<?php echo esc_attr( $s['desc_min'] ); ?>" /></label>
								<label><?php esc_html_e( 'Description max', 'ai-seo-meta-writer' ); ?> <input type="number" min="70" max="320" name="<?php echo esc_attr( $opt ); ?>[desc_max]" value="<?php echo esc_attr( $s['desc_max'] ); ?>" /></label>
								<p class="description"><?php esc_html_e( 'Characters. Defaults (60 / 120 / 155) fit what Google usually shows.', 'ai-seo-meta-writer' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Options', 'ai-seo-meta-writer' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[append_site_name]" value="1" <?php checked( $s['append_site_name'], 1 ); ?> /> <?php esc_html_e( 'Add separator and site name to titles (uses the variables of your SEO plugin, so its separator setting still applies)', 'ai-seo-meta-writer' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[suggest_keyword]" value="1" <?php checked( $s['suggest_keyword'], 1 ); ?> /> <?php esc_html_e( 'Fill the focus keyword when it is empty (not available in The SEO Framework)', 'ai-seo-meta-writer' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aimw-delay"><?php esc_html_e( 'Pause between requests', 'ai-seo-meta-writer' ); ?></label></th>
							<td>
								<input id="aimw-delay" type="number" min="0" max="60000" step="100" name="<?php echo esc_attr( $opt ); ?>[delay_ms]" value="<?php echo esc_attr( $s['delay_ms'] ); ?>" /> ms
								<p class="description"><?php esc_html_e( 'Free tiers limit requests per minute. 1500 ms is safe for most. On a rate limit the plugin waits and retries once.', 'ai-seo-meta-writer' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save settings', 'ai-seo-meta-writer' ) ); ?>
			</form>
		</div>
		<?php
	}
}
