<?php
/**
 * Admin: settings page, bulk tools, per-post box and Posts list bulk actions.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes_post', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_post', array( __CLASS__, 'save_box' ), 10, 2 );
		add_filter( 'bulk_actions-edit-post', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-post', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'active_submenu' ) );

		foreach ( array( 'bulk_start', 'bulk_step', 'bulk_stop', 'bulk_remove', 'post_refresh', 'post_drop', 'test_key' ) as $action ) {
			add_action( 'wp_ajax_aevf_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'aevf',
			AEVF_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AEVF_Settings', 'sanitize' ),
				'default'           => AEVF_Settings::defaults(),
			)
		);
	}

	/**
	 * Admin assets on the settings page and post editor.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		$editor = $screen && 'post' === $screen->base && 'post' === $screen->post_type;
		if ( 'toplevel_page_aevf' !== $hook && ! $editor ) {
			return;
		}
		wp_enqueue_style( 'aevf-admin', AEVF_URL . 'assets/css/admin.css', array(), AEVF_VERSION );
		wp_enqueue_script( 'aevf-admin', AEVF_URL . 'assets/js/admin.js', array(), AEVF_VERSION, true );
		wp_localize_script(
			'aevf-admin',
			'aevfAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'aevf_admin' ),
				'i18n'  => array(
					'confirmRemove' => __( 'Remove all VideoForge videos from every post? Videos you added yourself stay.', 'videoforge-automatic-embeds-for-youtube' ),
					'working'       => __( 'Working...', 'videoforge-automatic-embeds-for-youtube' ),
					'done'          => __( 'All done. Every matching post has been processed.', 'videoforge-automatic-embeds-for-youtube' ),
					'paused'        => __( 'Paused. It keeps going in the background every few minutes.', 'videoforge-automatic-embeds-for-youtube' ),
					'error'         => __( 'Something went wrong. Try again in a moment.', 'videoforge-automatic-embeds-for-youtube' ),
				),
			)
		);
	}

	/**
	 * Status counts for the bulk panel.
	 *
	 * @return array
	 */
	public static function stats() {
		return array(
			'done'      => AEVF_Processor::count_status( 'done' ),
			'existing'  => AEVF_Processor::count_status( 'existing' ),
			'short'     => AEVF_Processor::count_status( 'short' ),
			'none'      => AEVF_Processor::count_status( 'none' ),
			'error'     => AEVF_Processor::count_status( 'error' ),
			'remaining' => AEVF_Processor::remaining(),
			'running'   => (bool) get_option( AEVF_Processor::BULK_OPT ),
			'used'      => AEVF_YouTube::usage(),
			'budget'    => AEVF_YouTube::budget(),
		);
	}

	/**
	 * Top-level VideoForge menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'VideoForge', 'videoforge-automatic-embeds-for-youtube' ),
			__( 'VideoForge', 'videoforge-automatic-embeds-for-youtube' ),
			'manage_options',
			'aevf',
			array( __CLASS__, 'page' ),
			self::menu_icon(),
			58
		);
		foreach ( self::tabs() as $slug => $label ) {
			add_submenu_page( 'aevf', $label, $label, 'manage_options', 'dashboard' === $slug ? 'aevf' : 'aevf&tab=' . $slug, array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * Highlight the submenu item of the open tab.
	 *
	 * @param string|null $file Current submenu file.
	 * @return string|null
	 */
	public static function active_submenu( $file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- menu highlight only.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- menu highlight only.
		if ( 'aevf' === $page && '' !== $tab && isset( self::tabs()[ $tab ] ) ) {
			return 'aevf&tab=' . $tab;
		}
		return $file;
	}

	/**
	 * Page tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'dashboard' => __( 'Dashboard', 'videoforge-automatic-embeds-for-youtube' ),
			'settings'  => __( 'Settings', 'videoforge-automatic-embeds-for-youtube' ),
			'guide'     => __( 'API key guide', 'videoforge-automatic-embeds-for-youtube' ),
			'about'     => __( 'About & support', 'videoforge-automatic-embeds-for-youtube' ),
		);
	}

	/**
	 * Monochrome menu icon (WordPress tints it to match the admin colour scheme).
	 *
	 * @return string
	 */
	private static function menu_icon() {
		// Base64 of a 20x20 film-frame SVG, the format WordPress expects for admin menu icons.
		return 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTQgM2gxMmEzIDMgMCAwIDEgMyAzdjhhMyAzIDAgMCAxLTMgM0g0YTMgMyAwIDAgMS0zLTNWNmEzIDMgMCAwIDEgMy0zem0xLjUgMnYxMGg5VjV6TTIuNiA2djEuNmgxLjRWNnptMCAzLjJ2MS42aDEuNFY5LjJ6bTAgMy4yVjE0aDEuNHYtMS42ek0xNiA2djEuNmgxLjRWNnptMCAzLjJ2MS42aDEuNFY5LjJ6bTAgMy4yVjE0aDEuNHYtMS42ek04LjMgNy4ydjUuNkwxMi42IDEweiIvPjwvc3ZnPg==';
	}

	/**
	 * Author links shown on the page.
	 *
	 * @return array
	 */
	private static function author_links() {
		return array(
			'kofi'    => array( 'https://ko-fi.com/gunjanjaswal', __( 'Support on Ko-fi', 'videoforge-automatic-embeds-for-youtube' ) ),
			'website' => array( 'https://www.gunjanjaswal.me', 'gunjanjaswal.me' ),
			'email'   => array( 'mailto:hello@gunjanjaswal.me', 'hello@gunjanjaswal.me' ),
			'github'  => array( 'https://github.com/gunjanjaswal', 'github.com/gunjanjaswal' ),
			'repo'    => array( 'https://github.com/gunjanjaswal/VideoForge-Automatic-Embeds-for-YouTube', __( 'Docs & source', 'videoforge-automatic-embeds-for-youtube' ) ),
		);
	}

	/**
	 * The admin page: header, tabs and the active tab.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs  = self::tabs();
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch only.
		$tab   = isset( $tabs[ $tab ] ) ? $tab : 'dashboard';
		$s     = AEVF_Settings::all();
		$links = self::author_links();
		$ready = '' !== $s['api_key'];
		?>
		<div class="wrap aevf-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'VideoForge Automatic Embeds for YouTube', 'videoforge-automatic-embeds-for-youtube' ); ?></h1>
			<header class="aevf-hero">
				<div class="aevf-hero-main">
					<img class="aevf-logo" src="<?php echo esc_url( AEVF_URL . 'assets/img/logo.svg' ); ?>" alt="" width="68" height="68">
					<div>
						<p class="aevf-hero-title">Video<span>Forge</span> <span class="aevf-hero-for">Automatic Embeds for YouTube</span> <span class="aevf-pill">v<?php echo esc_html( AEVF_VERSION ); ?></span></p>
						<p class="aevf-hero-sub"><?php esc_html_e( 'Relevant, safe YouTube videos placed through every article, picked from the post title.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
						<p class="aevf-hero-status">
							<?php if ( $ready ) : ?>
								<span class="aevf-chip aevf-chip-ok"><?php esc_html_e( 'API key connected', 'videoforge-automatic-embeds-for-youtube' ); ?></span>
							<?php else : ?>
								<a class="aevf-chip aevf-chip-warn" href="<?php echo esc_url( admin_url( 'admin.php?page=aevf&tab=guide' ) ); ?>"><?php esc_html_e( 'API key needed: see the guide', 'videoforge-automatic-embeds-for-youtube' ); ?></a>
							<?php endif; ?>
							<span class="aevf-chip"><?php echo esc_html( $s['auto_new'] ? __( 'New posts: automatic', 'videoforge-automatic-embeds-for-youtube' ) : __( 'New posts: off', 'videoforge-automatic-embeds-for-youtube' ) ); ?></span>
						</p>
					</div>
				</div>
				<div class="aevf-hero-actions">
					<a class="aevf-btn aevf-btn-kofi" href="<?php echo esc_url( $links['kofi'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['kofi'][1] ); ?></a>
					<a class="aevf-btn aevf-btn-ghost" href="<?php echo esc_url( $links['repo'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['repo'][1] ); ?></a>
				</div>
			</header>

			<nav class="aevf-tabs" aria-label="<?php esc_attr_e( 'VideoForge sections', 'videoforge-automatic-embeds-for-youtube' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=aevf' . ( 'dashboard' === $slug ? '' : '&tab=' . $slug ) ) ); ?>" class="aevf-tab<?php echo $tab === $slug ? ' is-active' : ''; ?>" <?php echo $tab === $slug ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			settings_errors();
			call_user_func( array( __CLASS__, 'tab_' . $tab ), $s );
			?>

			<footer class="aevf-footer">
				<span>
					<?php
					printf(
						/* translators: %s: author name with link */
						esc_html__( 'Made with care by %s', 'videoforge-automatic-embeds-for-youtube' ),
						'<a href="' . esc_url( $links['website'][0] ) . '" target="_blank" rel="noopener">Gunjan Jaswal</a>'
					);
					?>
				</span>
				<a href="<?php echo esc_url( $links['email'][0] ); ?>"><?php echo esc_html( $links['email'][1] ); ?></a>
				<a href="<?php echo esc_url( $links['github'][0] ); ?>" target="_blank" rel="noopener">GitHub</a>
				<a href="<?php echo esc_url( $links['kofi'][0] ); ?>" target="_blank" rel="noopener">Ko-fi</a>
			</footer>
		</div>
		<?php
	}

	/**
	 * Dashboard tab: live counts, quota and bulk buttons.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_dashboard( $s ) {
		$stats   = self::stats();
		$last    = get_option( 'aevf_last_error' );
		$recheck = get_option( 'aevf_last_recheck' );
		$pct     = min( 100, round( 100 * $stats['used'] / max( 1, $stats['budget'] ) ) );
		?>
		<section class="aevf-card">
			<div class="aevf-card-head">
				<h2><?php esc_html_e( 'Bulk tools', 'videoforge-automatic-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Add videos to your existing posts, or take them all away again. Runs keep going in the background when you close this page.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
			</div>
			<div class="aevf-stats" id="aevf-stats">
				<?php self::stat( 'done', __( 'Posts with videos', 'videoforge-automatic-embeds-for-youtube' ), $stats['done'] ); ?>
				<?php self::stat( 'remaining', __( 'Waiting', 'videoforge-automatic-embeds-for-youtube' ), $stats['remaining'] ); ?>
				<?php self::stat( 'existing', __( 'Already had YouTube', 'videoforge-automatic-embeds-for-youtube' ), $stats['existing'] ); ?>
				<?php self::stat( 'short', __( 'Too short', 'videoforge-automatic-embeds-for-youtube' ), $stats['short'] ); ?>
				<?php self::stat( 'none', __( 'No match yet', 'videoforge-automatic-embeds-for-youtube' ), $stats['none'] ); ?>
				<?php self::stat( 'error', __( 'Errors', 'videoforge-automatic-embeds-for-youtube' ), $stats['error'] ); ?>
			</div>
			<div class="aevf-quota">
				<div class="aevf-quota-label">
					<span><?php esc_html_e( 'YouTube quota used today', 'videoforge-automatic-embeds-for-youtube' ); ?></span>
					<strong id="aevf-quota-text"><?php echo esc_html( number_format_i18n( $stats['used'] ) . ' / ' . number_format_i18n( $stats['budget'] ) ); ?></strong>
				</div>
				<div class="aevf-bar"><span id="aevf-quota-bar" style="width:<?php echo esc_attr( (string) $pct ); ?>%"></span></div>
				<p class="description">
					<?php
					printf(
						/* translators: %s: number of quota units */
						esc_html__( 'Bulk runs stop before the last %s units, which are kept for new posts, and carry on after the quota resets at midnight Pacific Time.', 'videoforge-automatic-embeds-for-youtube' ),
						esc_html( number_format_i18n( (int) $s['new_reserve'] ) )
					);
					?>
				</p>
			</div>
			<div class="aevf-actions">
				<button type="button" class="aevf-btn aevf-btn-primary" id="aevf-bulk-start" <?php disabled( '' === $s['api_key'] ); ?>><?php esc_html_e( 'Add videos to all matching posts', 'videoforge-automatic-embeds-for-youtube' ); ?></button>
				<button type="button" class="aevf-btn aevf-btn-light" id="aevf-bulk-stop" <?php disabled( ! $stats['running'] ); ?>><?php esc_html_e( 'Stop', 'videoforge-automatic-embeds-for-youtube' ); ?></button>
				<button type="button" class="aevf-btn aevf-btn-danger" id="aevf-bulk-remove"><?php esc_html_e( 'Remove videos from all posts', 'videoforge-automatic-embeds-for-youtube' ); ?></button>
			</div>
			<p class="aevf-status" id="aevf-bulk-status" aria-live="polite"><?php echo $stats['running'] ? esc_html__( 'A bulk run is in progress. It keeps going in the background while this page is closed.', 'videoforge-automatic-embeds-for-youtube' ) : ''; ?></p>
			<?php if ( is_array( $recheck ) && ! empty( $recheck['time'] ) ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: 1: time ago, 2: videos checked, 3: videos removed */
						esc_html__( 'Last removed-video check: %1$s ago. Checked %2$d, dropped %3$d.', 'videoforge-automatic-embeds-for-youtube' ),
						esc_html( human_time_diff( (int) $recheck['time'] ) ),
						(int) $recheck['checked'],
						(int) $recheck['removed']
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( is_array( $last ) && ! empty( $last['message'] ) && time() - (int) $last['time'] < DAY_IN_SECONDS ) : ?>
				<p class="aevf-error">
					<?php
					printf(
						/* translators: 1: error message, 2: time ago */
						esc_html__( 'Last YouTube message: %1$s (%2$s ago)', 'videoforge-automatic-embeds-for-youtube' ),
						esc_html( $last['message'] ),
						esc_html( human_time_diff( (int) $last['time'] ) )
					);
					?>
				</p>
			<?php endif; ?>
		</section>

		<section class="aevf-features">
			<?php
			$features = array(
				array( __( 'Official first', 'videoforge-automatic-embeds-for-youtube' ), __( 'Trailer or official video in slot one, then the most-watched relevant videos.', 'videoforge-automatic-embeds-for-youtube' ) ),
				array( __( 'Always safe', 'videoforge-automatic-embeds-for-youtube' ), __( 'Strict safe search, no age-restricted videos and a blocked word list.', 'videoforge-automatic-embeds-for-youtube' ) ),
				array( __( 'Fits the article', 'videoforge-automatic-embeds-for-youtube' ), __( 'Spread evenly between paragraphs, fewer on short posts, never duplicated.', 'videoforge-automatic-embeds-for-youtube' ) ),
				array( __( 'Self-healing', 'videoforge-automatic-embeds-for-youtube' ), __( 'Deleted or blocked videos are found daily and replaced.', 'videoforge-automatic-embeds-for-youtube' ) ),
			);
			foreach ( $features as $f ) {
				printf( '<div class="aevf-feature"><strong>%1$s</strong><span>%2$s</span></div>', esc_html( $f[0] ), esc_html( $f[1] ) );
			}
			?>
		</section>
		<?php
	}

	/**
	 * Settings tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_settings( $s ) {
		$cats = get_categories( array( 'hide_empty' => false ) );
		$name = AEVF_Settings::OPTION;
		?>
		<form method="post" action="options.php" class="aevf-card">
			<?php settings_fields( 'aevf' ); ?>
			<div class="aevf-card-head">
				<h2><?php esc_html_e( 'Settings', 'videoforge-automatic-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Choose how many videos each post gets, where they appear and how much of your daily YouTube quota to use.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="aevf-key"><?php esc_html_e( 'YouTube API key', 'videoforge-automatic-embeds-for-youtube' ); ?></label></th>
					<td>
						<div class="aevf-key-row">
							<input type="password" id="aevf-key" class="regular-text" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" autocomplete="new-password" placeholder="<?php echo '' !== $s['api_key'] ? esc_attr__( 'Saved. Leave blank to keep the current key.', 'videoforge-automatic-embeds-for-youtube' ) : esc_attr__( 'Paste your API key', 'videoforge-automatic-embeds-for-youtube' ); ?>">
							<button type="button" class="aevf-btn aevf-btn-light" id="aevf-test-key" <?php disabled( '' === $s['api_key'] ); ?>><?php esc_html_e( 'Test saved key', 'videoforge-automatic-embeds-for-youtube' ); ?></button>
						</div>
						<p class="aevf-test-result" id="aevf-test-result" aria-live="polite"></p>
						<?php if ( '' !== $s['api_key'] ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[clear_api_key]" value="1"> <?php esc_html_e( 'Remove saved key', 'videoforge-automatic-embeds-for-youtube' ); ?></label>
						<?php endif; ?>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to the API key guide tab */
								esc_html__( 'Free from Google Cloud. New to this? Follow the %s.', 'videoforge-automatic-embeds-for-youtube' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=aevf&tab=guide' ) ) . '">' . esc_html__( 'step-by-step API key guide', 'videoforge-automatic-embeds-for-youtube' ) . '</a>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-per"><?php esc_html_e( 'Videos per post', 'videoforge-automatic-embeds-for-youtube' ); ?></label></th>
					<td>
						<select id="aevf-per" name="<?php echo esc_attr( $name ); ?>[videos_per_post]">
							<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
								<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( (int) $s['videos_per_post'], $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
							<?php endfor; ?>
						</select>
						<p class="description"><?php esc_html_e( 'The first video is the official one (trailer or official video) when there is one. The rest are the most-watched relevant videos, gameplay from popular creators for games. Videos you added yourself count toward this number.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-wpv"><?php esc_html_e( 'Words per video', 'videoforge-automatic-embeds-for-youtube' ); ?></label></th>
					<td>
						<input type="number" id="aevf-wpv" min="100" max="2000" step="50" name="<?php echo esc_attr( $name ); ?>[words_per_video]" value="<?php echo esc_attr( (string) $s['words_per_video'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'Short articles get fewer videos: one for every this many words. Videos are spread evenly between paragraphs, never at the very end.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Categories', 'videoforge-automatic-embeds-for-youtube' ); ?></th>
					<td>
						<fieldset class="aevf-cats">
							<?php foreach ( $cats as $cat ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[categories][]" value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', (array) $s['categories'] ), true ) ); ?>> <?php echo esc_html( $cat->name ); ?></label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Leave all unticked to add videos in every category.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'New posts', 'videoforge-automatic-embeds-for-youtube' ); ?></th>
					<td><label class="aevf-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[auto_new]" value="1" <?php checked( $s['auto_new'] ); ?>> <?php esc_html_e( 'Add videos automatically when a post is published', 'videoforge-automatic-embeds-for-youtube' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Player', 'videoforge-automatic-embeds-for-youtube' ); ?></th>
					<td>
						<label class="aevf-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[lite_player]" value="1" <?php checked( $s['lite_player'] ); ?>> <?php esc_html_e( 'Lightweight player: show the thumbnail and load YouTube only when clicked (faster pages)', 'videoforge-automatic-embeds-for-youtube' ); ?></label><br>
						<label class="aevf-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_caption]" value="1" <?php checked( $s['show_caption'] ); ?>> <?php esc_html_e( 'Show the video title and channel under each video', 'videoforge-automatic-embeds-for-youtube' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-budget"><?php esc_html_e( 'Daily quota budget', 'videoforge-automatic-embeds-for-youtube' ); ?></label></th>
					<td>
						<input type="number" id="aevf-budget" min="200" step="100" name="<?php echo esc_attr( $name ); ?>[daily_budget]" value="<?php echo esc_attr( (string) $s['daily_budget'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'Units the plugin may use per day. Keep it below your Google quota (10,000 by default).', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-reserve"><?php esc_html_e( 'Keep for new posts', 'videoforge-automatic-embeds-for-youtube' ); ?></label></th>
					<td>
						<input type="number" id="aevf-reserve" min="0" step="100" name="<?php echo esc_attr( $name ); ?>[new_reserve]" value="<?php echo esc_attr( (string) $s['new_reserve'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'Units bulk runs on old posts never touch, so posts you publish today still get videos.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-blocked"><?php esc_html_e( 'Blocked words', 'videoforge-automatic-embeds-for-youtube' ); ?></label></th>
					<td>
						<textarea id="aevf-blocked" rows="3" class="large-text" name="<?php echo esc_attr( $name ); ?>[blocked_words]"><?php echo esc_textarea( $s['blocked_words'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line. Videos with these words in the title, description or tags are skipped. Adult content is always blocked: strict safe search, age-restricted videos excluded and a built-in word list.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'videoforge-automatic-embeds-for-youtube' ), 'aevf-btn aevf-btn-primary' ); ?>
		</form>
		<?php
	}

	/**
	 * API key guide tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_guide( $s ) {
		$steps = array(
			array(
				__( 'Open Google Cloud', 'videoforge-automatic-embeds-for-youtube' ),
				__( 'Go to the Google Cloud console and sign in with any Google account. It is free and no billing account or card is needed for the YouTube Data API.', 'videoforge-automatic-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/', __( 'Open Google Cloud console', 'videoforge-automatic-embeds-for-youtube' ) ),
			),
			array(
				__( 'Create a project', 'videoforge-automatic-embeds-for-youtube' ),
				__( 'Click the project picker at the top of the page, then "New project". Name it something like "VideoForge" and click Create. Make sure the new project is selected.', 'videoforge-automatic-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/projectcreate', __( 'Create a project', 'videoforge-automatic-embeds-for-youtube' ) ),
			),
			array(
				__( 'Enable YouTube Data API v3', 'videoforge-automatic-embeds-for-youtube' ),
				__( 'Open APIs & Services > Library, search for "YouTube Data API v3", open it and click Enable.', 'videoforge-automatic-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/apis/library/youtube.googleapis.com', __( 'Open YouTube Data API v3', 'videoforge-automatic-embeds-for-youtube' ) ),
			),
			array(
				__( 'Create an API key', 'videoforge-automatic-embeds-for-youtube' ),
				__( 'Open APIs & Services > Credentials, click "Create credentials" and choose "API key". Copy the key that appears.', 'videoforge-automatic-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/apis/credentials', __( 'Open Credentials', 'videoforge-automatic-embeds-for-youtube' ) ),
			),
			array(
				__( 'Restrict the key (recommended)', 'videoforge-automatic-embeds-for-youtube' ),
				__( 'Click the key to edit it. Under "API restrictions" choose "Restrict key", tick YouTube Data API v3 and save. The key then only works for YouTube, so it is useless to anyone else if it ever leaks. Leave "Application restrictions" on None, because the requests come from your server.', 'videoforge-automatic-embeds-for-youtube' ),
				null,
			),
			array(
				__( 'Paste it here and test it', 'videoforge-automatic-embeds-for-youtube' ),
				__( 'Paste the key in the Settings tab, save, then click "Test saved key". A test costs 1 unit of your daily quota.', 'videoforge-automatic-embeds-for-youtube' ),
				array( admin_url( 'admin.php?page=aevf&tab=settings' ), __( 'Go to Settings', 'videoforge-automatic-embeds-for-youtube' ) ),
			),
			array(
				__( 'Add videos', 'videoforge-automatic-embeds-for-youtube' ),
				__( 'On the Dashboard, click "Add videos to all matching posts" for your existing articles. New posts get videos on their own when they are published.', 'videoforge-automatic-embeds-for-youtube' ),
				array( admin_url( 'admin.php?page=aevf' ), __( 'Go to Dashboard', 'videoforge-automatic-embeds-for-youtube' ) ),
			),
		);
		?>
		<section class="aevf-card">
			<div class="aevf-card-head">
				<h2><?php esc_html_e( 'Get your free YouTube API key', 'videoforge-automatic-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Takes about five minutes. You only do this once.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
			</div>
			<ol class="aevf-steps">
				<?php foreach ( $steps as $step ) : ?>
					<li>
						<strong><?php echo esc_html( $step[0] ); ?></strong>
						<p><?php echo esc_html( $step[1] ); ?></p>
						<?php if ( $step[2] ) : ?>
							<a class="aevf-btn aevf-btn-light" href="<?php echo esc_url( $step[2][0] ); ?>" <?php echo 0 === strpos( $step[2][0], 'http' ) && false === strpos( $step[2][0], admin_url() ) ? 'target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $step[2][1] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>

		<section class="aevf-card">
			<div class="aevf-card-head">
				<h2><?php esc_html_e( 'How the free quota works', 'videoforge-automatic-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Google gives every project 10,000 units a day for free. The plugin stays inside it on its own.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
			</div>
			<table class="widefat striped aevf-table">
				<thead><tr><th><?php esc_html_e( 'What', 'videoforge-automatic-embeds-for-youtube' ); ?></th><th><?php esc_html_e( 'Cost', 'videoforge-automatic-embeds-for-youtube' ); ?></th></tr></thead>
				<tbody>
					<tr><td><?php esc_html_e( 'One search', 'videoforge-automatic-embeds-for-youtube' ); ?></td><td>100</td></tr>
					<tr><td><?php esc_html_e( 'Details for up to 50 videos', 'videoforge-automatic-embeds-for-youtube' ); ?></td><td>1</td></tr>
					<tr><td><?php esc_html_e( 'A typical post', 'videoforge-automatic-embeds-for-youtube' ); ?></td><td>101</td></tr>
					<tr><td><?php esc_html_e( 'A gaming post (trailer plus gameplay search)', 'videoforge-automatic-embeds-for-youtube' ); ?></td><td>202</td></tr>
					<tr><td><?php esc_html_e( 'Daily check of 200 posts for removed videos', 'videoforge-automatic-embeds-for-youtube' ); ?></td><td>~10</td></tr>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Searches are cached for a week. When the daily budget is spent, processing pauses and continues after midnight Pacific Time, when Google resets the quota. Need more? Google has a free quota increase form in the Cloud console under IAM & Admin > Quotas.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
		</section>
		<?php
	}

	/**
	 * About and support tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_about( $s ) {
		$links = self::author_links();
		?>
		<section class="aevf-card aevf-about">
			<div class="aevf-author">
				<div class="aevf-avatar" aria-hidden="true">GJ</div>
				<div>
					<h2>Gunjan Jaswal</h2>
					<p><?php esc_html_e( 'WordPress developer. I build fast, focused plugins that do one job well.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
					<ul class="aevf-links">
						<li><span><?php esc_html_e( 'Website', 'videoforge-automatic-embeds-for-youtube' ); ?></span><a href="<?php echo esc_url( $links['website'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['website'][1] ); ?></a></li>
						<li><span><?php esc_html_e( 'Email', 'videoforge-automatic-embeds-for-youtube' ); ?></span><a href="<?php echo esc_url( $links['email'][0] ); ?>"><?php echo esc_html( $links['email'][1] ); ?></a></li>
						<li><span>GitHub</span><a href="<?php echo esc_url( $links['github'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['github'][1] ); ?></a></li>
						<li><span><?php esc_html_e( 'Plugin source', 'videoforge-automatic-embeds-for-youtube' ); ?></span><a href="<?php echo esc_url( $links['repo'][0] ); ?>" target="_blank" rel="noopener">VideoForge-Automatic-Embeds-for-YouTube</a></li>
						<li><span><?php esc_html_e( 'More plugins', 'videoforge-automatic-embeds-for-youtube' ); ?></span><a href="https://profiles.wordpress.org/gunjanjaswal/#content-plugins" target="_blank" rel="noopener">profiles.wordpress.org/gunjanjaswal</a></li>
					</ul>
				</div>
			</div>
			<div class="aevf-kofi">
				<h3><?php esc_html_e( 'Enjoying VideoForge?', 'videoforge-automatic-embeds-for-youtube' ); ?></h3>
				<p><?php esc_html_e( 'It is free, with no upsells. If it keeps your readers watching, a coffee helps me keep it updated.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
				<a class="aevf-btn aevf-btn-kofi aevf-btn-lg" href="<?php echo esc_url( $links['kofi'][0] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy me a coffee on Ko-fi', 'videoforge-automatic-embeds-for-youtube' ); ?></a>
				<p class="description">
					<?php
					printf(
						/* translators: %s: GitHub issues link */
						esc_html__( 'Found a bug or have an idea? Open an issue on %s.', 'videoforge-automatic-embeds-for-youtube' ),
						'<a href="' . esc_url( $links['repo'][0] . '/issues' ) . '" target="_blank" rel="noopener">GitHub</a>'
					);
					?>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * One stat tile.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param int    $value Value.
	 */
	private static function stat( $key, $label, $value ) {
		printf(
			'<div class="aevf-stat aevf-stat-%1$s"><strong data-aevf-stat="%1$s">%2$s</strong><span>%3$s</span></div>',
			esc_attr( $key ),
			esc_html( number_format_i18n( (int) $value ) ),
			esc_html( $label )
		);
	}

	/**
	 * Test the saved API key with a 1-unit lookup of a well-known public video.
	 */
	public static function ajax_test_key() {
		self::guard();
		$result = AEVF_YouTube::videos( array( 'jNQXAC9IVRw' ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'The key works. VideoForge can reach YouTube.', 'videoforge-automatic-embeds-for-youtube' ) ) );
	}

	/**
	 * Check the admin AJAX nonce and capability.
	 *
	 * @param string $cap     Capability.
	 * @param int    $post_id Post ID for meta capabilities.
	 */
	private static function guard( $cap = 'manage_options', $post_id = 0 ) {
		check_ajax_referer( 'aevf_admin', 'nonce' );
		$ok = $post_id ? current_user_can( $cap, $post_id ) : current_user_can( $cap );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'videoforge-automatic-embeds-for-youtube' ) ), 403 );
		}
	}

	/**
	 * Start a bulk run.
	 */
	public static function ajax_bulk_start() {
		self::guard();
		update_option( AEVF_Processor::BULK_OPT, 1 );
		wp_send_json_success( self::stats() );
	}

	/**
	 * Process one post while the page is open, for live progress.
	 */
	public static function ajax_bulk_step() {
		self::guard();
		$result  = AEVF_Processor::process_next();
		$message = '';
		$halt    = false;
		if ( null === $result ) {
			$halt = true;
		} elseif ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			$halt    = 'aevf_quota' === $result->get_error_code() || 'aevf_no_key' === $result->get_error_code();
		}
		wp_send_json_success(
			array(
				'stats'   => self::stats(),
				'message' => $message,
				'halt'    => $halt,
				'done'    => null === $result,
			)
		);
	}

	/**
	 * Stop a bulk run. New posts still get videos.
	 */
	public static function ajax_bulk_stop() {
		self::guard();
		update_option( AEVF_Processor::BULK_OPT, 0 );
		wp_send_json_success( self::stats() );
	}

	/**
	 * Remove plugin videos from every post.
	 */
	public static function ajax_bulk_remove() {
		self::guard();
		AEVF_Processor::remove_all();
		wp_send_json_success( self::stats() );
	}

	/**
	 * Find (or re-find) videos for one post.
	 */
	public static function ajax_post_refresh() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		self::guard( 'edit_post', $post_id );
		$keywords = isset( $_POST['keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['keywords'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		if ( null !== $keywords ) {
			update_post_meta( $post_id, '_aevf_keywords', $keywords );
		}
		$result = AEVF_Processor::process_post( $post_id, true );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'html' => self::box_list( $post_id ) ) );
	}

	/**
	 * Drop one video from a post and never pick it for that post again.
	 */
	public static function ajax_post_drop() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		self::guard( 'edit_post', $post_id );
		$id = isset( $_POST['video'] ) ? sanitize_text_field( wp_unslash( $_POST['video'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		if ( ! AEVF_YouTube::valid_id( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown video.', 'videoforge-automatic-embeds-for-youtube' ) ) );
		}
		$videos = array_values(
			array_filter(
				AEVF_Processor::stored( $post_id ),
				function ( $v ) use ( $id ) {
					return $v['id'] !== $id;
				}
			)
		);
		if ( empty( $videos ) ) {
			delete_post_meta( $post_id, '_aevf_videos' );
		} else {
			update_post_meta( $post_id, '_aevf_videos', $videos );
		}
		$excluded   = (array) get_post_meta( $post_id, '_aevf_excluded', true );
		$excluded[] = $id;
		update_post_meta( $post_id, '_aevf_excluded', array_values( array_unique( array_filter( $excluded ) ) ) );
		wp_send_json_success( array( 'html' => self::box_list( $post_id ) ) );
	}

	/**
	 * Per-post box in the editor sidebar.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function add_box( $post ) {
		add_meta_box( 'aevf-box', __( 'VideoForge', 'videoforge-automatic-embeds-for-youtube' ), array( __CLASS__, 'render_box' ), 'post', 'side', 'default' );
	}

	/**
	 * Render the per-post box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_box( $post ) {
		wp_nonce_field( 'aevf_box', 'aevf_box_nonce' );
		$disabled = (bool) get_post_meta( $post->ID, '_aevf_disabled', true );
		$keywords = (string) get_post_meta( $post->ID, '_aevf_keywords', true );
		?>
		<div class="aevf-box" data-post="<?php echo esc_attr( (string) $post->ID ); ?>">
			<p><label><input type="checkbox" name="aevf_disabled" value="1" <?php checked( $disabled ); ?>> <?php esc_html_e( 'No videos on this post', 'videoforge-automatic-embeds-for-youtube' ); ?></label></p>
			<p>
				<label for="aevf-keywords"><?php esc_html_e( 'Search keywords', 'videoforge-automatic-embeds-for-youtube' ); ?></label>
				<input type="text" id="aevf-keywords" name="aevf_keywords" class="widefat" value="<?php echo esc_attr( $keywords ); ?>" placeholder="<?php echo esc_attr( AEVF_Picker::keywords_from_title( $post->post_title ) ); ?>">
				<span class="description"><?php esc_html_e( 'Optional. Leave blank to use the title.', 'videoforge-automatic-embeds-for-youtube' ); ?></span>
			</p>
			<div class="aevf-box-list"><?php echo wp_kses_post( self::box_list( $post->ID ) ); ?></div>
			<?php if ( 'publish' === $post->post_status ) : ?>
				<p><button type="button" class="button aevf-refresh"><?php esc_html_e( 'Find videos now', 'videoforge-automatic-embeds-for-youtube' ); ?></button></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Videos are added after the post is published.', 'videoforge-automatic-embeds-for-youtube' ); ?></p>
			<?php endif; ?>
			<p class="aevf-box-msg description" aria-live="polite"></p>
		</div>
		<?php
	}

	/**
	 * List of picked videos for the box.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function box_list( $post_id ) {
		$videos = AEVF_Processor::stored( $post_id );
		$status = (string) get_post_meta( $post_id, '_aevf_status', true );
		if ( empty( $videos ) ) {
			$labels = array(
				'queued'   => __( 'Waiting for videos.', 'videoforge-automatic-embeds-for-youtube' ),
				'existing' => __( 'This post already has enough YouTube videos.', 'videoforge-automatic-embeds-for-youtube' ),
				'short'    => __( 'Too short for a video at the current words-per-video setting.', 'videoforge-automatic-embeds-for-youtube' ),
				'none'     => __( 'No suitable video found yet. Try other keywords.', 'videoforge-automatic-embeds-for-youtube' ),
				'error'    => (string) get_post_meta( $post_id, '_aevf_error', true ),
			);
			$text = isset( $labels[ $status ] ) && '' !== $labels[ $status ] ? $labels[ $status ] : __( 'No videos yet.', 'videoforge-automatic-embeds-for-youtube' );
			return '<p class="description">' . esc_html( $text ) . '</p>';
		}
		$html = '<ul class="aevf-list">';
		foreach ( $videos as $v ) {
			$html .= sprintf(
				'<li><img src="%1$s" alt="" width="64" height="36" loading="lazy"><span><a href="%2$s" target="_blank" rel="noopener">%3$s</a><small>%4$s</small></span><button type="button" class="button-link aevf-drop" data-video="%5$s" aria-label="%6$s">&times;</button></li>',
				esc_url( 'https://i.ytimg.com/vi/' . rawurlencode( $v['id'] ) . '/mqdefault.jpg' ),
				esc_url( 'https://www.youtube.com/watch?v=' . rawurlencode( $v['id'] ) ),
				esc_html( $v['title'] ),
				esc_html( trim( $v['channel'] . ( ! empty( $v['views'] ) ? ' · ' . sprintf( /* translators: %s: view count */ __( '%s views', 'videoforge-automatic-embeds-for-youtube' ), number_format_i18n( (int) $v['views'] ) ) : '' ) ) ),
				esc_attr( $v['id'] ),
				/* translators: %s: video title */
				esc_attr( sprintf( __( 'Remove %s', 'videoforge-automatic-embeds-for-youtube' ), $v['title'] ) )
			);
		}
		return $html . '</ul>';
	}

	/**
	 * Save the per-post box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_box( $post_id, $post ) {
		if ( ! isset( $_POST['aevf_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aevf_box_nonce'] ) ), 'aevf_box' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['aevf_disabled'] ) ) {
			update_post_meta( $post_id, '_aevf_disabled', 1 );
		} else {
			delete_post_meta( $post_id, '_aevf_disabled' );
		}
		$keywords = isset( $_POST['aevf_keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['aevf_keywords'] ) ) : '';
		$old      = (string) get_post_meta( $post_id, '_aevf_keywords', true );
		if ( '' === $keywords ) {
			delete_post_meta( $post_id, '_aevf_keywords' );
		} else {
			update_post_meta( $post_id, '_aevf_keywords', $keywords );
		}
		// New keywords on a published post: pick fresh videos in the background.
		if ( $keywords !== $old && 'publish' === $post->post_status && get_post_meta( $post_id, '_aevf_status', true ) ) {
			delete_post_meta( $post_id, '_aevf_videos' );
			update_post_meta( $post_id, '_aevf_status', 'queued' );
		}
	}

	/**
	 * Posts list bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		if ( current_user_can( 'manage_options' ) ) {
			$actions['aevf_add']    = __( 'Add YouTube videos', 'videoforge-automatic-embeds-for-youtube' );
			$actions['aevf_remove'] = __( 'Remove YouTube videos (VideoForge)', 'videoforge-automatic-embeds-for-youtube' );
		}
		return $actions;
	}

	/**
	 * Handle the Posts list bulk actions.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Post IDs.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'aevf_add', 'aevf_remove' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return $redirect;
		}
		$count = 0;
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			if ( 'aevf_remove' === $action ) {
				AEVF_Processor::remove_from_post( $id );
				++$count;
			} elseif ( AEVF_Settings::post_in_scope( $id ) ) {
				delete_post_meta( $id, '_aevf_videos' );
				update_post_meta( $id, '_aevf_status', 'queued' );
				++$count;
			}
		}
		if ( 'aevf_add' === $action && $count ) {
			wp_schedule_single_event( time() + 10, AEVF_Processor::QUEUE_HOOK . '_soon' );
		}
		return add_query_arg(
			array(
				'aevf_done'  => $action,
				'aevf_count' => $count,
			),
			$redirect
		);
	}

	/**
	 * Notice after a Posts list bulk action.
	 */
	public static function notices() {
		if ( ! isset( $_GET['aevf_done'], $_GET['aevf_count'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		$count = absint( $_GET['aevf_count'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done  = sanitize_key( wp_unslash( $_GET['aevf_done'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$text  = 'aevf_remove' === $done
			/* translators: %d: number of posts */
			? sprintf( _n( 'Removed VideoForge videos from %d post.', 'Removed VideoForge videos from %d posts.', $count, 'videoforge-automatic-embeds-for-youtube' ), $count )
			/* translators: %d: number of posts */
			: sprintf( _n( '%d post queued for videos. They are added in the background within a few minutes.', '%d posts queued for videos. They are added in the background within a few minutes.', $count, 'videoforge-automatic-embeds-for-youtube' ), $count );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}
}
