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

		foreach ( array( 'bulk_estimate', 'bulk_start', 'bulk_step', 'bulk_stop', 'bulk_remove', 'bulk_check', 'post_refresh', 'post_drop', 'test_key' ) as $action ) {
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
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'aevf_admin' ),
				'hasKey' => '' !== (string) AEVF_Settings::get( 'api_key' ),
				'i18n'   => array(
					/* translators: %s: number of posts */
					'confirmRemove' => __( 'Remove the Embedwise videos from %s posts? Videos you added yourself stay.', 'embedwise-video-embeds-for-youtube' ),
					/* translators: %s: number of posts */
					'add'           => __( 'Add videos (%s posts)', 'embedwise-video-embeds-for-youtube' ),
					/* translators: %s: number of posts */
					'remove'        => __( 'Remove videos (%s posts)', 'embedwise-video-embeds-for-youtube' ),
					/* translators: %s: number of posts */
					'check'         => __( 'Check existing videos (%s posts)', 'embedwise-video-embeds-for-youtube' ),
					/* translators: 1: posts done, 2: posts in total */
					'reviewing'     => __( 'Checking videos: %1$s of %2$s posts done', 'embedwise-video-embeds-for-youtube' ),
					/* translators: %s: number of videos */
					'reviewed'      => __( 'All done. Videos removed because they did not fit or are gone: %s. New ones for those posts are looked for in the background over the next hours.', 'embedwise-video-embeds-for-youtube' ),
					'reviewedOk'    => __( 'All done. Every video still fits its post.', 'embedwise-video-embeds-for-youtube' ),
					'checking'      => __( 'Counting posts and searches...', 'embedwise-video-embeds-for-youtube' ),
					/* translators: 1: hours, 2: minutes */
					'refill'        => __( 'Refills in %1$s h %2$s min', 'embedwise-video-embeds-for-youtube' ),
					'working'       => __( 'Working...', 'embedwise-video-embeds-for-youtube' ),
					'done'          => __( 'All done. Every matching post has been processed.', 'embedwise-video-embeds-for-youtube' ),
					/* translators: 1: posts done, 2: posts in total */
					'adding'        => __( 'Adding videos: %1$s of %2$s posts done', 'embedwise-video-embeds-for-youtube' ),
					/* translators: 1: posts done, 2: posts in total */
					'removing'      => __( 'Removing videos: %1$s of %2$s posts done', 'embedwise-video-embeds-for-youtube' ),
					'removed'       => __( 'All done. The videos are removed.', 'embedwise-video-embeds-for-youtube' ),
					/* translators: 1: posts done, 2: posts in total */
					'stopped'       => __( 'Stopped after %1$s of %2$s posts. The posts already done stay as they are.', 'embedwise-video-embeds-for-youtube' ),
					'busy'          => __( 'The background job is working on a post. Waiting for it to finish...', 'embedwise-video-embeds-for-youtube' ),
					'slow'          => __( 'This post is taking longer than usual. Still working on it...', 'embedwise-video-embeds-for-youtube' ),
					/* translators: 1: attempt number, 2: number of attempts */
					'retrying'      => __( 'No answer from your server. Trying again (%1$s of %2$s)...', 'embedwise-video-embeds-for-youtube' ),
					'stuck'         => __( 'It looks stuck: your server stopped answering. Nothing is lost. Click "Try again" to carry on, or Stop to end it here.', 'embedwise-video-embeds-for-youtube' ),
					/* translators: %s: error message */
					'failing'       => __( 'Stopped because three posts in a row failed. YouTube said: %s', 'embedwise-video-embeds-for-youtube' ),
					'expired'       => __( 'Your login session has expired. Reload this page and try again.', 'embedwise-video-embeds-for-youtube' ),
					'error'         => __( 'Something went wrong. Try again in a moment.', 'embedwise-video-embeds-for-youtube' ),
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
			'total'     => (int) AEVF_Processor::scope()['total'],
			'left'      => AEVF_YouTube::quota_left(),
			'budget'    => AEVF_YouTube::budget(),
			'reset'     => AEVF_YouTube::reset_time(),
		);
	}

	/**
	 * Countdown to the next quota refill.
	 *
	 * @return string
	 */
	private static function refill_text() {
		$minutes = (int) ceil( max( 0, AEVF_YouTube::reset_time() - time() ) / 60 );
		/* translators: 1: hours, 2: minutes */
		return sprintf( __( 'Refills in %1$s h %2$s min', 'embedwise-video-embeds-for-youtube' ), (int) floor( $minutes / 60 ), $minutes % 60 );
	}

	/**
	 * Plain-language cost of a bulk run, shown before it starts.
	 *
	 * @param array $e Result of AEVF_Processor::estimate().
	 * @return string[] Lines.
	 */
	private static function estimate_lines( array $e ) {
		if ( ! $e['posts'] ) {
			return array( __( 'No posts are waiting in this selection. Tick "Include posts already handled" to go over them again.', 'embedwise-video-embeds-for-youtube' ) );
		}
		/* translators: %s: number of posts */
		$lines = array( sprintf( _n( '%s post selected.', '%s posts selected.', $e['posts'], 'embedwise-video-embeds-for-youtube' ), number_format_i18n( $e['posts'] ) ) );
		if ( $e['skipped'] ) {
			/* translators: %s: number of posts */
			$lines[0] .= ' ' . sprintf( _n( '%s needs no search (too short, or already has its videos).', '%s need no search (too short, or already have their videos).', $e['skipped'], 'embedwise-video-embeds-for-youtube' ), number_format_i18n( $e['skipped'] ) );
		}
		if ( ! $e['low'] ) {
			$lines[] = __( 'This uses none of your daily quota.', 'embedwise-video-embeds-for-youtube' );
			return $lines;
		}

		$today   = AEVF_YouTube::bulk_left();
		$per_day = max( 1, AEVF_YouTube::budget() - (int) AEVF_Settings::get( 'reserve_searches' ) );
		$lines[] = sprintf(
			/* translators: 1: usual number of searches, 2: highest number of searches */
			__( 'This uses about %1$s free searches out of your daily quota, or up to %2$s if the posts are about games, films or music.', 'embedwise-video-embeds-for-youtube' ),
			number_format_i18n( $e['low'] ),
			number_format_i18n( $e['high'] )
		);
		/* translators: %s: number of searches */
		$line = sprintf( _n( 'You have %s search left for bulk runs today.', 'You have %s searches left for bulk runs today.', $today, 'embedwise-video-embeds-for-youtube' ), number_format_i18n( $today ) );
		if ( $e['high'] <= $today ) {
			$line .= ' ' . __( 'It finishes today.', 'embedwise-video-embeds-for-youtube' );
		} elseif ( $e['low'] <= $today ) {
			$line .= ' ' . __( 'It should finish today. Anything left over continues by itself after the refill.', 'embedwise-video-embeds-for-youtube' );
		} else {
			$days = (int) ceil( ( $e['low'] - $today ) / $per_day );
			/* translators: %s: number of daily refills */
			$line .= ' ' . sprintf( _n( 'The rest continues by itself after the next refill (about %s more day).', 'The rest continues by itself after each refill (about %s more days).', $days, 'embedwise-video-embeds-for-youtube' ), number_format_i18n( $days ) );
		}
		$lines[] = $line;
		return $lines;
	}

	/**
	 * Which posts the current bulk run covers.
	 *
	 * @return string
	 */
	private static function scope_label() {
		$scope  = AEVF_Processor::scope();
		$number = number_format_i18n( $scope['number'] );
		switch ( $scope['type'] ) {
			case 'days':
				/* translators: %s: number of days */
				$label = sprintf( _n( 'posts from the last %s day', 'posts from the last %s days', $scope['number'], 'embedwise-video-embeds-for-youtube' ), $number );
				break;
			case 'months':
				/* translators: %s: number of months */
				$label = sprintf( _n( 'posts from the last %s month', 'posts from the last %s months', $scope['number'], 'embedwise-video-embeds-for-youtube' ), $number );
				break;
			case 'latest':
				/* translators: %s: number of articles */
				$label = sprintf( _n( 'the latest %s article', 'the latest %s articles', $scope['number'], 'embedwise-video-embeds-for-youtube' ), $number );
				break;
			default:
				$label = __( 'all posts', 'embedwise-video-embeds-for-youtube' );
		}
		$videos = $scope['videos'] ? $scope['videos'] : (int) AEVF_Settings::get( 'videos_per_post' );
		/* translators: 1: which posts, 2: number of videos */
		return sprintf( _n( 'Bulk run in progress: %1$s, up to %2$s video each. It keeps going in the background while this page is closed.', 'Bulk run in progress: %1$s, up to %2$s videos each. It keeps going in the background while this page is closed.', $videos, 'embedwise-video-embeds-for-youtube' ), $label, number_format_i18n( $videos ) );
	}

	/**
	 * Top-level Embedwise menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Embedwise', 'embedwise-video-embeds-for-youtube' ),
			__( 'Embedwise', 'embedwise-video-embeds-for-youtube' ),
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
			'dashboard' => __( 'Dashboard', 'embedwise-video-embeds-for-youtube' ),
			'settings'  => __( 'Settings', 'embedwise-video-embeds-for-youtube' ),
			'guide'     => __( 'API key guide', 'embedwise-video-embeds-for-youtube' ),
			'about'     => __( 'About & support', 'embedwise-video-embeds-for-youtube' ),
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
			'kofi'    => array( 'https://ko-fi.com/gunjanjaswal', __( 'Support on Ko-fi', 'embedwise-video-embeds-for-youtube' ) ),
			'website' => array( 'https://www.gunjanjaswal.me', 'gunjanjaswal.me' ),
			'email'   => array( 'mailto:hello@gunjanjaswal.me', 'hello@gunjanjaswal.me' ),
			'github'  => array( 'https://github.com/gunjanjaswal', 'github.com/gunjanjaswal' ),
			'repo'    => array( 'https://github.com/gunjanjaswal/Embedwise-Video-Embeds-for-YouTube', __( 'Docs & source', 'embedwise-video-embeds-for-youtube' ) ),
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
			<h1 class="screen-reader-text"><?php esc_html_e( 'Embedwise Video Embeds for YouTube', 'embedwise-video-embeds-for-youtube' ); ?></h1>
			<header class="aevf-hero">
				<div class="aevf-hero-main">
					<img class="aevf-logo" src="<?php echo esc_url( AEVF_URL . 'assets/img/logo.svg' ); ?>" alt="" width="68" height="68">
					<div>
						<p class="aevf-hero-title">Embed<span>wise</span> <span class="aevf-hero-for">Video Embeds for YouTube</span> <span class="aevf-pill">v<?php echo esc_html( AEVF_VERSION ); ?></span></p>
						<p class="aevf-hero-sub"><?php esc_html_e( 'Relevant, safe YouTube videos placed through every article, matched to what it is about.', 'embedwise-video-embeds-for-youtube' ); ?></p>
						<p class="aevf-hero-status">
							<?php if ( $ready ) : ?>
								<span class="aevf-chip aevf-chip-ok"><?php esc_html_e( 'API key connected', 'embedwise-video-embeds-for-youtube' ); ?></span>
							<?php else : ?>
								<a class="aevf-chip aevf-chip-warn" href="<?php echo esc_url( admin_url( 'admin.php?page=aevf&tab=guide' ) ); ?>"><?php esc_html_e( 'API key needed: see the guide', 'embedwise-video-embeds-for-youtube' ); ?></a>
							<?php endif; ?>
							<span class="aevf-chip"><?php echo esc_html( $s['auto_new'] ? __( 'New posts: automatic', 'embedwise-video-embeds-for-youtube' ) : __( 'New posts: off', 'embedwise-video-embeds-for-youtube' ) ); ?></span>
						</p>
					</div>
				</div>
				<div class="aevf-hero-actions">
					<a class="aevf-btn aevf-btn-kofi" href="<?php echo esc_url( $links['kofi'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['kofi'][1] ); ?></a>
					<a class="aevf-btn aevf-btn-ghost" href="<?php echo esc_url( $links['repo'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['repo'][1] ); ?></a>
				</div>
			</header>

			<nav class="aevf-tabs" aria-label="<?php esc_attr_e( 'Embedwise sections', 'embedwise-video-embeds-for-youtube' ); ?>">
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
						esc_html__( 'Made with care by %s', 'embedwise-video-embeds-for-youtube' ),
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
		$pct     = min( 100, round( 100 * $stats['left'] / max( 1, $stats['budget'] ) ) );
		?>
		<section class="aevf-card">
			<div class="aevf-card-head">
				<h2><?php esc_html_e( 'Bulk tools', 'embedwise-video-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Add videos to your existing posts, or take them away again. Runs keep going in the background when you close this page.', 'embedwise-video-embeds-for-youtube' ); ?></p>
			</div>
			<div class="aevf-stats" id="aevf-stats">
				<?php self::stat( 'done', __( 'Posts with videos', 'embedwise-video-embeds-for-youtube' ), $stats['done'] ); ?>
				<?php self::stat( 'remaining', __( 'Waiting', 'embedwise-video-embeds-for-youtube' ), $stats['remaining'] ); ?>
				<?php self::stat( 'existing', __( 'Already had YouTube', 'embedwise-video-embeds-for-youtube' ), $stats['existing'] ); ?>
				<?php self::stat( 'short', __( 'Too short', 'embedwise-video-embeds-for-youtube' ), $stats['short'] ); ?>
				<?php self::stat( 'none', __( 'No match yet', 'embedwise-video-embeds-for-youtube' ), $stats['none'] ); ?>
				<?php self::stat( 'error', __( 'Errors', 'embedwise-video-embeds-for-youtube' ), $stats['error'] ); ?>
			</div>
			<div class="aevf-quota">
				<div class="aevf-quota-label">
					<span><?php esc_html_e( 'Free YouTube searches left today', 'embedwise-video-embeds-for-youtube' ); ?></span>
					<strong id="aevf-quota-text"><?php echo esc_html( number_format_i18n( $stats['left'] ) . ' / ' . number_format_i18n( $stats['budget'] ) ); ?></strong>
				</div>
				<div class="aevf-bar"><span id="aevf-quota-bar" style="width:<?php echo esc_attr( (string) $pct ); ?>%"></span></div>
				<p class="aevf-refill">
					<strong id="aevf-refill" data-reset="<?php echo esc_attr( (string) $stats['reset'] ); ?>"><?php echo esc_html( self::refill_text() ); ?></strong>
					<?php
					printf(
						/* translators: %s: date and time */
						esc_html__( '(%s, your site time)', 'embedwise-video-embeds-for-youtube' ),
						esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stats['reset'] ) )
					);
					?>
				</p>
				<p class="description">
					<?php
					printf(
						/* translators: 1: searches a day, 2: searches kept for new posts */
						esc_html__( 'Google counts the free quota per day, not per month: %1$s searches, refilled every day at midnight Pacific Time. Bulk runs leave the last %2$s for posts you publish today. Searches made by other sites with the same key are not counted here.', 'embedwise-video-embeds-for-youtube' ),
						esc_html( number_format_i18n( $stats['budget'] ) ),
						esc_html( number_format_i18n( (int) $s['reserve_searches'] ) )
					);
					?>
				</p>
			</div>

			<div class="aevf-bulk" id="aevf-bulk-form">
				<div class="aevf-field">
					<label for="aevf-scope"><?php esc_html_e( 'Which posts', 'embedwise-video-embeds-for-youtube' ); ?></label>
					<div class="aevf-scope-row">
						<select id="aevf-scope">
							<option value="all"><?php esc_html_e( 'All posts', 'embedwise-video-embeds-for-youtube' ); ?></option>
							<option value="days" data-default="30"><?php esc_html_e( 'Posts from the last ... days', 'embedwise-video-embeds-for-youtube' ); ?></option>
							<option value="months" data-default="3"><?php esc_html_e( 'Posts from the last ... months', 'embedwise-video-embeds-for-youtube' ); ?></option>
							<option value="latest" data-default="30"><?php esc_html_e( 'The latest ... articles', 'embedwise-video-embeds-for-youtube' ); ?></option>
						</select>
						<input type="number" id="aevf-number" min="1" max="<?php echo esc_attr( (string) AEVF_Processor::MAX_LATEST ); ?>" value="30" aria-label="<?php esc_attr_e( 'How many', 'embedwise-video-embeds-for-youtube' ); ?>" hidden>
					</div>
				</div>
				<div class="aevf-field">
					<label for="aevf-videos"><?php esc_html_e( 'Videos in each post', 'embedwise-video-embeds-for-youtube' ); ?></label>
					<select id="aevf-videos">
						<option value="0">
							<?php
							/* translators: %s: number of videos */
							echo esc_html( sprintf( __( 'Same as Settings (%s)', 'embedwise-video-embeds-for-youtube' ), number_format_i18n( (int) $s['videos_per_post'] ) ) );
							?>
						</option>
						<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
							<option value="<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_html( number_format_i18n( $i ) ); ?></option>
						<?php endfor; ?>
					</select>
				</div>
				<label class="aevf-redo"><input type="checkbox" id="aevf-redo" value="1"> <?php esc_html_e( 'Include posts already handled, and bring them to this number of videos', 'embedwise-video-embeds-for-youtube' ); ?></label>
				<p class="description">
					<?php
					printf(
						/* translators: %s: number of words */
						esc_html__( 'Short posts get fewer videos: one for every %s words.', 'embedwise-video-embeds-for-youtube' ),
						esc_html( number_format_i18n( (int) $s['words_per_video'] ) )
					);
					if ( ! empty( $s['categories'] ) ) {
						echo ' ' . esc_html__( 'Only the categories ticked in Settings are used.', 'embedwise-video-embeds-for-youtube' );
					}
					?>
				</p>
				<div class="aevf-estimate" id="aevf-estimate" aria-live="polite"></div>
			</div>

			<div class="aevf-actions">
				<button type="button" class="aevf-btn aevf-btn-primary" id="aevf-bulk-start" <?php disabled( '' === $s['api_key'] ); ?>><?php esc_html_e( 'Add videos', 'embedwise-video-embeds-for-youtube' ); ?></button>
				<button type="button" class="aevf-btn aevf-btn-light" id="aevf-bulk-stop" <?php disabled( ! $stats['running'] ); ?>><?php esc_html_e( 'Stop', 'embedwise-video-embeds-for-youtube' ); ?></button>
				<button type="button" class="aevf-btn aevf-btn-light" id="aevf-bulk-check" <?php disabled( '' === $s['api_key'] ); ?>><?php esc_html_e( 'Check existing videos', 'embedwise-video-embeds-for-youtube' ); ?></button>
				<button type="button" class="aevf-btn aevf-btn-danger" id="aevf-bulk-remove"><?php esc_html_e( 'Remove videos', 'embedwise-video-embeds-for-youtube' ); ?></button>
			</div>
			<p class="description"><?php esc_html_e( '"Check existing videos" compares the videos already on the chosen posts with each article again. Videos that fit stay. Videos that do not fit are taken off straight away and replaced by better ones. Checking uses no searches, each post that needs a replacement uses one or two.', 'embedwise-video-embeds-for-youtube' ); ?></p>
			<div class="aevf-progress" id="aevf-progress" data-running="<?php echo $stats['running'] ? '1' : '0'; ?>" data-total="<?php echo esc_attr( (string) $stats['total'] ); ?>" data-left="<?php echo esc_attr( (string) $stats['remaining'] ); ?>" hidden>
				<div class="aevf-progress-head">
					<span class="aevf-spinner" aria-hidden="true"></span>
					<strong id="aevf-progress-text"></strong>
					<button type="button" class="aevf-btn aevf-btn-light" id="aevf-retry" hidden><?php esc_html_e( 'Try again', 'embedwise-video-embeds-for-youtube' ); ?></button>
				</div>
				<div class="aevf-bar" id="aevf-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-labelledby="aevf-progress-text"><span id="aevf-progress-bar"></span></div>
				<?php if ( $stats['running'] ) : ?>
					<p class="description aevf-run-label"><?php echo esc_html( self::scope_label() ); ?></p>
				<?php endif; ?>
			</div>
			<p class="aevf-status" id="aevf-bulk-status" aria-live="polite"></p>
			<p class="aevf-auto">
				<?php
				if ( '' === $s['api_key'] ) {
					esc_html_e( 'Add your YouTube API key in Settings to get started.', 'embedwise-video-embeds-for-youtube' );
				} elseif ( $s['auto_new'] ) {
					esc_html_e( 'New posts: on. Each post you publish gets its videos by itself within a few minutes.', 'embedwise-video-embeds-for-youtube' );
				} else {
					esc_html_e( 'New posts: off. Turn it on in Settings to add videos by itself when you publish.', 'embedwise-video-embeds-for-youtube' );
				}
				?>
			</p>
			<?php if ( is_array( $recheck ) && ! empty( $recheck['time'] ) ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: 1: time ago, 2: videos checked, 3: videos removed */
						esc_html__( 'Last removed-video check: %1$s ago. Checked %2$d, dropped %3$d.', 'embedwise-video-embeds-for-youtube' ),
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
						esc_html__( 'Last YouTube message: %1$s (%2$s ago)', 'embedwise-video-embeds-for-youtube' ),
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
				array( __( 'Official first', 'embedwise-video-embeds-for-youtube' ), __( 'Trailer or official video in slot one, then the videos that fit the article best.', 'embedwise-video-embeds-for-youtube' ) ),
				array( __( 'Always safe', 'embedwise-video-embeds-for-youtube' ), __( 'Strict safe search, no age-restricted videos and a blocked word list.', 'embedwise-video-embeds-for-youtube' ) ),
				array( __( 'Fits the article', 'embedwise-video-embeds-for-youtube' ), __( 'Spread evenly between paragraphs, fewer on short posts, never duplicated.', 'embedwise-video-embeds-for-youtube' ) ),
				array( __( 'Self-healing', 'embedwise-video-embeds-for-youtube' ), __( 'Deleted or blocked videos are found daily and replaced.', 'embedwise-video-embeds-for-youtube' ) ),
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
				<h2><?php esc_html_e( 'Settings', 'embedwise-video-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Choose how many videos each post gets, where they appear and how many of your free daily YouTube searches to use.', 'embedwise-video-embeds-for-youtube' ); ?></p>
			</div>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="aevf-key"><?php esc_html_e( 'YouTube API key', 'embedwise-video-embeds-for-youtube' ); ?></label></th>
					<td>
						<div class="aevf-key-row">
							<input type="password" id="aevf-key" class="regular-text" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" autocomplete="new-password" placeholder="<?php echo '' !== $s['api_key'] ? esc_attr__( 'Saved. Leave blank to keep the current key.', 'embedwise-video-embeds-for-youtube' ) : esc_attr__( 'Paste your API key', 'embedwise-video-embeds-for-youtube' ); ?>">
							<button type="button" class="aevf-btn aevf-btn-light" id="aevf-test-key" <?php disabled( '' === $s['api_key'] ); ?>><?php esc_html_e( 'Test saved key', 'embedwise-video-embeds-for-youtube' ); ?></button>
						</div>
						<p class="aevf-test-result" id="aevf-test-result" aria-live="polite"></p>
						<?php if ( '' !== $s['api_key'] ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[clear_api_key]" value="1"> <?php esc_html_e( 'Remove saved key', 'embedwise-video-embeds-for-youtube' ); ?></label>
						<?php endif; ?>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to the API key guide tab */
								esc_html__( 'Free from Google Cloud. New to this? Follow the %s.', 'embedwise-video-embeds-for-youtube' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=aevf&tab=guide' ) ) . '">' . esc_html__( 'step-by-step API key guide', 'embedwise-video-embeds-for-youtube' ) . '</a>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-per"><?php esc_html_e( 'Videos per post', 'embedwise-video-embeds-for-youtube' ); ?></label></th>
					<td>
						<select id="aevf-per" name="<?php echo esc_attr( $name ); ?>[videos_per_post]">
							<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
								<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( (int) $s['videos_per_post'], $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
							<?php endfor; ?>
						</select>
						<p class="description"><?php esc_html_e( 'The first video is the official one (trailer or official video) when there is one. The rest are the videos that fit the article best, gameplay from popular creators for games. Videos you added yourself count toward this number. Posts given their own number in a bulk run keep it.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-wpv"><?php esc_html_e( 'Words per video', 'embedwise-video-embeds-for-youtube' ); ?></label></th>
					<td>
						<input type="number" id="aevf-wpv" min="100" max="2000" step="50" name="<?php echo esc_attr( $name ); ?>[words_per_video]" value="<?php echo esc_attr( (string) $s['words_per_video'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'Short articles get fewer videos: one for every this many words. Videos are spread evenly between paragraphs, never at the very end.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Categories', 'embedwise-video-embeds-for-youtube' ); ?></th>
					<td>
						<fieldset class="aevf-cats">
							<?php foreach ( $cats as $cat ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[categories][]" value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', (array) $s['categories'] ), true ) ); ?>> <?php echo esc_html( $cat->name ); ?></label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Leave all unticked to add videos in every category.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'New posts', 'embedwise-video-embeds-for-youtube' ); ?></th>
					<td><label class="aevf-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[auto_new]" value="1" <?php checked( $s['auto_new'] ); ?>> <?php esc_html_e( 'Add videos automatically when a post is published', 'embedwise-video-embeds-for-youtube' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Player', 'embedwise-video-embeds-for-youtube' ); ?></th>
					<td>
						<label class="aevf-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[lite_player]" value="1" <?php checked( $s['lite_player'] ); ?>> <?php esc_html_e( 'Lightweight player: show the thumbnail and load YouTube only when clicked (faster pages)', 'embedwise-video-embeds-for-youtube' ); ?></label><br>
						<label class="aevf-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_caption]" value="1" <?php checked( $s['show_caption'] ); ?>> <?php esc_html_e( 'Show the video title and channel under each video', 'embedwise-video-embeds-for-youtube' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-budget"><?php esc_html_e( 'Searches per day', 'embedwise-video-embeds-for-youtube' ); ?></label></th>
					<td>
						<input type="number" id="aevf-budget" min="1" name="<?php echo esc_attr( $name ); ?>[daily_searches]" value="<?php echo esc_attr( (string) $s['daily_searches'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'Google gives 100 free searches a day. Lower this if other sites share the same key, or raise it if Google has increased your quota.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-reserve"><?php esc_html_e( 'Keep for new posts', 'embedwise-video-embeds-for-youtube' ); ?></label></th>
					<td>
						<input type="number" id="aevf-reserve" min="0" name="<?php echo esc_attr( $name ); ?>[reserve_searches]" value="<?php echo esc_attr( (string) $s['reserve_searches'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'Searches that bulk runs never touch, so posts you publish today still get videos.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'News videos', 'embedwise-video-embeds-for-youtube' ); ?></th>
					<td>
						<label class="aevf-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[intl_news]" value="1" <?php checked( $s['intl_news'] ); ?>> <?php esc_html_e( 'Only from international news channels in English', 'embedwise-video-embeds-for-youtube' ); ?></label>
						<p class="description"><?php esc_html_e( 'News videos are used only from about 40 channels such as BBC News, Reuters, CNN, Al Jazeera English and The Economist. Local, regional and other-language news is skipped. Videos that are not news are not affected. For videos already on your posts, click "Check existing videos" on the dashboard after saving.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aevf-blocked"><?php esc_html_e( 'Blocked words', 'embedwise-video-embeds-for-youtube' ); ?></label></th>
					<td>
						<textarea id="aevf-blocked" rows="3" class="large-text" name="<?php echo esc_attr( $name ); ?>[blocked_words]"><?php echo esc_textarea( $s['blocked_words'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line. Videos with these words in the title, description or tags are skipped. Adult content is always blocked: strict safe search, age-restricted videos excluded and a built-in word list.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'embedwise-video-embeds-for-youtube' ), 'aevf-btn aevf-btn-primary' ); ?>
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
				__( 'Open Google Cloud', 'embedwise-video-embeds-for-youtube' ),
				__( 'Go to the Google Cloud console and sign in with any Google account. It is free and no billing account or card is needed for the YouTube Data API.', 'embedwise-video-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/', __( 'Open Google Cloud console', 'embedwise-video-embeds-for-youtube' ) ),
			),
			array(
				__( 'Create a project', 'embedwise-video-embeds-for-youtube' ),
				__( 'Click the project picker at the top of the page, then "New project". Name it something like "Embedwise" and click Create. Make sure the new project is selected.', 'embedwise-video-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/projectcreate', __( 'Create a project', 'embedwise-video-embeds-for-youtube' ) ),
			),
			array(
				__( 'Enable YouTube Data API v3', 'embedwise-video-embeds-for-youtube' ),
				__( 'Open APIs & Services > Library, search for "YouTube Data API v3", open it and click Enable.', 'embedwise-video-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/apis/library/youtube.googleapis.com', __( 'Open YouTube Data API v3', 'embedwise-video-embeds-for-youtube' ) ),
			),
			array(
				__( 'Create an API key', 'embedwise-video-embeds-for-youtube' ),
				__( 'Open APIs & Services > Credentials, click "Create credentials" and choose "API key". Copy the key that appears.', 'embedwise-video-embeds-for-youtube' ),
				array( 'https://console.cloud.google.com/apis/credentials', __( 'Open Credentials', 'embedwise-video-embeds-for-youtube' ) ),
			),
			array(
				__( 'Restrict the key (recommended)', 'embedwise-video-embeds-for-youtube' ),
				__( 'Click the key to edit it. Under "API restrictions" choose "Restrict key", tick YouTube Data API v3 and save. The key then only works for YouTube, so it is useless to anyone else if it ever leaks. Leave "Application restrictions" on None, because the requests come from your server.', 'embedwise-video-embeds-for-youtube' ),
				null,
			),
			array(
				__( 'Paste it here and test it', 'embedwise-video-embeds-for-youtube' ),
				__( 'Paste the key in the Settings tab, save, then click "Test saved key". A test does not use any of your daily searches.', 'embedwise-video-embeds-for-youtube' ),
				array( admin_url( 'admin.php?page=aevf&tab=settings' ), __( 'Go to Settings', 'embedwise-video-embeds-for-youtube' ) ),
			),
			array(
				__( 'Add videos', 'embedwise-video-embeds-for-youtube' ),
				__( 'On the Dashboard, choose which existing posts to cover and click "Add videos". New posts get videos on their own when they are published.', 'embedwise-video-embeds-for-youtube' ),
				array( admin_url( 'admin.php?page=aevf' ), __( 'Go to Dashboard', 'embedwise-video-embeds-for-youtube' ) ),
			),
		);
		?>
		<section class="aevf-card">
			<div class="aevf-card-head">
				<h2><?php esc_html_e( 'Get your free YouTube API key', 'embedwise-video-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Takes about five minutes. You only do this once.', 'embedwise-video-embeds-for-youtube' ); ?></p>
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
				<h2><?php esc_html_e( 'How the free quota works', 'embedwise-video-embeds-for-youtube' ); ?></h2>
				<p><?php esc_html_e( 'Google gives every project 100 free searches a day. The plugin stays inside that on its own.', 'embedwise-video-embeds-for-youtube' ); ?></p>
			</div>
			<table class="widefat striped aevf-table">
				<thead><tr><th><?php esc_html_e( 'What', 'embedwise-video-embeds-for-youtube' ); ?></th><th><?php esc_html_e( 'Searches', 'embedwise-video-embeds-for-youtube' ); ?></th></tr></thead>
				<tbody>
					<tr><td><?php esc_html_e( 'A typical post (a second, broader search if nothing fits)', 'embedwise-video-embeds-for-youtube' ); ?></td><td>1-2</td></tr>
					<tr><td><?php esc_html_e( 'A film or music post (extra search for the official video)', 'embedwise-video-embeds-for-youtube' ); ?></td><td>1-3</td></tr>
					<tr><td><?php esc_html_e( 'A gaming post (trailer and gameplay searches)', 'embedwise-video-embeds-for-youtube' ); ?></td><td>2-4</td></tr>
					<tr><td><?php esc_html_e( 'Checking existing videos, and the daily check', 'embedwise-video-embeds-for-youtube' ); ?></td><td>0</td></tr>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'The quota is per day, not per month. When it is used up, processing pauses and continues by itself after midnight Pacific Time, when Google refills it. The same search is not repeated for a week. Looking up video details comes out of a separate pool of 10,000 a day, which the plugin barely touches. You can ask Google for more in the Cloud console under IAM & Admin > Quotas.', 'embedwise-video-embeds-for-youtube' ); ?></p>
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
					<p><?php esc_html_e( 'WordPress developer. I build fast, focused plugins that do one job well.', 'embedwise-video-embeds-for-youtube' ); ?></p>
					<ul class="aevf-links">
						<li><span><?php esc_html_e( 'Website', 'embedwise-video-embeds-for-youtube' ); ?></span><a href="<?php echo esc_url( $links['website'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['website'][1] ); ?></a></li>
						<li><span><?php esc_html_e( 'Email', 'embedwise-video-embeds-for-youtube' ); ?></span><a href="<?php echo esc_url( $links['email'][0] ); ?>"><?php echo esc_html( $links['email'][1] ); ?></a></li>
						<li><span>GitHub</span><a href="<?php echo esc_url( $links['github'][0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $links['github'][1] ); ?></a></li>
						<li><span><?php esc_html_e( 'Plugin source', 'embedwise-video-embeds-for-youtube' ); ?></span><a href="<?php echo esc_url( $links['repo'][0] ); ?>" target="_blank" rel="noopener">Embedwise-Video-Embeds-for-YouTube</a></li>
						<li><span><?php esc_html_e( 'More plugins', 'embedwise-video-embeds-for-youtube' ); ?></span><a href="https://profiles.wordpress.org/gunjanjaswal/#content-plugins" target="_blank" rel="noopener">profiles.wordpress.org/gunjanjaswal</a></li>
					</ul>
				</div>
			</div>
			<div class="aevf-kofi">
				<h3><?php esc_html_e( 'Enjoying Embedwise?', 'embedwise-video-embeds-for-youtube' ); ?></h3>
				<p><?php esc_html_e( 'It is free, with no upsells. If it keeps your readers watching, a coffee helps me keep it updated.', 'embedwise-video-embeds-for-youtube' ); ?></p>
				<a class="aevf-btn aevf-btn-kofi aevf-btn-lg" href="<?php echo esc_url( $links['kofi'][0] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy me a coffee on Ko-fi', 'embedwise-video-embeds-for-youtube' ); ?></a>
				<p class="description">
					<?php
					printf(
						/* translators: %s: GitHub issues link */
						esc_html__( 'Found a bug or have an idea? Open an issue on %s.', 'embedwise-video-embeds-for-youtube' ),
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
		wp_send_json_success( array( 'message' => __( 'The key works. Embedwise can reach YouTube.', 'embedwise-video-embeds-for-youtube' ) ) );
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
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'embedwise-video-embeds-for-youtube' ) ), 403 );
		}
	}

	/**
	 * Choices from the bulk form. AEVF_Processor::make_scope() clamps them.
	 *
	 * @return array
	 */
	private static function bulk_input() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		return array(
			'type'   => isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'all',
			'number' => isset( $_POST['number'] ) ? absint( $_POST['number'] ) : 0,
			'videos' => isset( $_POST['videos'] ) ? absint( $_POST['videos'] ) : 0,
			'redo'   => isset( $_POST['redo'] ) ? absint( $_POST['redo'] ) : 0,
		);
		// phpcs:enable
	}

	/**
	 * Posts and searches a bulk run would use.
	 */
	public static function ajax_bulk_estimate() {
		self::guard();
		$in       = self::bulk_input();
		$estimate = AEVF_Processor::estimate( $in );
		wp_send_json_success(
			array(
				'posts'     => $estimate['posts'],
				'removable' => AEVF_Processor::count_removable( $in ),
				'lines'     => self::estimate_lines( $estimate ),
				'stats'     => self::stats(),
			)
		);
	}

	/**
	 * Start a bulk run.
	 */
	public static function ajax_bulk_start() {
		self::guard();
		AEVF_Processor::start_bulk( self::bulk_input() );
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
				'busy'    => is_wp_error( $result ) && 'aevf_busy' === $result->get_error_code(),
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
	 * Remove plugin videos from the next few chosen posts, for live progress.
	 */
	public static function ajax_bulk_remove() {
		self::guard();
		$result = AEVF_Processor::remove_step( self::bulk_input() );
		wp_send_json_success( array_merge( $result, array( 'stats' => self::stats() ) ) );
	}

	/**
	 * Check the videos on the next few chosen posts again, for live progress.
	 */
	public static function ajax_bulk_check() {
		self::guard();
		$result = AEVF_Processor::review_step( self::bulk_input(), isset( $_POST['since'] ) ? absint( $_POST['since'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array_merge( $result, array( 'stats' => self::stats() ) ) );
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
			wp_send_json_error( array( 'message' => __( 'Unknown video.', 'embedwise-video-embeds-for-youtube' ) ) );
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
		AEVF_Processor::clear_cache( $post_id );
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
		add_meta_box( 'aevf-box', __( 'Embedwise', 'embedwise-video-embeds-for-youtube' ), array( __CLASS__, 'render_box' ), 'post', 'side', 'default' );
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
			<p><label><input type="checkbox" name="aevf_disabled" value="1" <?php checked( $disabled ); ?>> <?php esc_html_e( 'No videos on this post', 'embedwise-video-embeds-for-youtube' ); ?></label></p>
			<p>
				<label for="aevf-keywords"><?php esc_html_e( 'Search keywords', 'embedwise-video-embeds-for-youtube' ); ?></label>
				<input type="text" id="aevf-keywords" name="aevf_keywords" class="widefat" value="<?php echo esc_attr( $keywords ); ?>" placeholder="<?php echo esc_attr( AEVF_Picker::title_topic( $post )['query'] ); ?>">
				<span class="description"><?php esc_html_e( 'Optional, for example: strava year in sport 2026. Leave blank to use the title and article.', 'embedwise-video-embeds-for-youtube' ); ?></span>
			</p>
			<div class="aevf-box-list"><?php echo wp_kses_post( self::box_list( $post->ID ) ); ?></div>
			<?php if ( 'publish' === $post->post_status ) : ?>
				<p><button type="button" class="button aevf-refresh"><?php esc_html_e( 'Find videos now', 'embedwise-video-embeds-for-youtube' ); ?></button></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Videos are added after the post is published.', 'embedwise-video-embeds-for-youtube' ); ?></p>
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
				'queued'   => __( 'Waiting for videos.', 'embedwise-video-embeds-for-youtube' ),
				'existing' => __( 'This post already has enough YouTube videos.', 'embedwise-video-embeds-for-youtube' ),
				'short'    => __( 'Too short for a video at the current words-per-video setting.', 'embedwise-video-embeds-for-youtube' ),
				'none'     => __( 'No suitable video found yet. Try other keywords.', 'embedwise-video-embeds-for-youtube' ),
				'error'    => (string) get_post_meta( $post_id, '_aevf_error', true ),
			);
			$text = isset( $labels[ $status ] ) && '' !== $labels[ $status ] ? $labels[ $status ] : __( 'No videos yet.', 'embedwise-video-embeds-for-youtube' );
			return '<p class="description">' . esc_html( $text ) . '</p>';
		}
		$html = '<ul class="aevf-list">';
		foreach ( $videos as $v ) {
			$html .= sprintf(
				'<li><img src="%1$s" alt="" width="64" height="36" loading="lazy"><span><a href="%2$s" target="_blank" rel="noopener">%3$s</a><small>%4$s</small></span><button type="button" class="button-link aevf-drop" data-video="%5$s" aria-label="%6$s">&times;</button></li>',
				esc_url( 'https://i.ytimg.com/vi/' . rawurlencode( $v['id'] ) . '/mqdefault.jpg' ),
				esc_url( 'https://www.youtube.com/watch?v=' . rawurlencode( $v['id'] ) ),
				esc_html( $v['title'] ),
				esc_html( trim( $v['channel'] . ( ! empty( $v['views'] ) ? ' · ' . sprintf( /* translators: %s: view count */ __( '%s views', 'embedwise-video-embeds-for-youtube' ), number_format_i18n( (int) $v['views'] ) ) : '' ) ) ),
				esc_attr( $v['id'] ),
				/* translators: %s: video title */
				esc_attr( sprintf( __( 'Remove %s', 'embedwise-video-embeds-for-youtube' ), $v['title'] ) )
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
			$actions['aevf_add']    = __( 'Add YouTube videos', 'embedwise-video-embeds-for-youtube' );
			$actions['aevf_remove'] = __( 'Remove YouTube videos (Embedwise)', 'embedwise-video-embeds-for-youtube' );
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
			? sprintf( _n( 'Removed Embedwise videos from %d post.', 'Removed Embedwise videos from %d posts.', $count, 'embedwise-video-embeds-for-youtube' ), $count )
			/* translators: %d: number of posts */
			: sprintf( _n( '%d post queued for videos. They are added in the background within a few minutes.', '%d posts queued for videos. They are added in the background within a few minutes.', $count, 'embedwise-video-embeds-for-youtube' ), $count );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}
}
