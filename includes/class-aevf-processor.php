<?php
/**
 * Finds videos for posts in the background: new posts, bulk runs and refills,
 * plus a weekly check that drops videos YouTube has removed.
 *
 * Post meta used:
 *   _aevf_videos   Picked videos (array).
 *   _aevf_status   queued | done | existing | short | none | refill | error
 *   _aevf_checked  Last time the videos were picked or rechecked (timestamp).
 *   _aevf_error    Last error for this post.
 *   _aevf_excluded Video IDs removed by hand; never picked again for this post.
 *   _aevf_disabled 1 = never add videos to this post.
 *   _aevf_keywords Optional search keywords that replace the title.
 *   _aevf_per      Number of videos chosen in a bulk run, instead of the general setting.
 *   _aevf_run      ID of the last bulk run that handled this post.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Processor {

	const BULK_OPT     = 'aevf_bulk_running';
	const SCOPE_OPT    = 'aevf_bulk_scope';
	const LOCK_OPT     = 'aevf_lock';
	const LOCK_TIME    = 90;
	const REMOVE_BATCH = 25;
	const REVIEW_BATCH = 20;
	const QUEUE_HOOK   = 'aevf_process_queue';
	const RECHECK_HOOK = 'aevf_recheck';
	const BATCH        = 5;
	const POST_COST    = 4; // Most searches one post can need (games: topic, broader topic, trailer, gameplay).
	const MAX_LATEST   = 1000;
	const SCAN_LIMIT   = 300;
	const RUN_META     = array( '_aevf_videos', '_aevf_status', '_aevf_checked', '_aevf_error', '_aevf_per', '_aevf_run' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( self::QUEUE_HOOK, array( __CLASS__, 'run_queue' ) );
		add_action( self::QUEUE_HOOK . '_soon', array( __CLASS__, 'run_queue' ) );
		add_action( self::RECHECK_HOOK, array( __CLASS__, 'recheck' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_publish' ), 10, 3 );
	}

	/**
	 * Five-minute cron interval.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['aevf_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (Embedwise)', 'embedwise-video-embeds-for-youtube' ),
		);
		return $schedules;
	}

	/**
	 * Activation: schedule the background jobs.
	 */
	public static function activate() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		if ( ! wp_next_scheduled( self::QUEUE_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'aevf_five_minutes', self::QUEUE_HOOK );
		}
		if ( ! wp_next_scheduled( self::RECHECK_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::RECHECK_HOOK );
		}
	}

	/**
	 * Deactivation: stop the background jobs.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::QUEUE_HOOK );
		wp_clear_scheduled_hook( self::RECHECK_HOOK );
	}

	/**
	 * Queue a post the first time it is published.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || 'post' !== $post->post_type ) {
			return;
		}
		if ( ! AEVF_Settings::get( 'auto_new' ) || get_post_meta( $post->ID, '_aevf_status', true ) ) {
			return;
		}
		update_post_meta( $post->ID, '_aevf_status', 'queued' );
		wp_schedule_single_event( time() + 30, self::QUEUE_HOOK . '_soon' );
	}

	/**
	 * Cron: work through queued posts, then (during a bulk run) unprocessed ones.
	 */
	public static function run_queue() {
		for ( $i = 0; $i < self::BATCH; $i++ ) {
			$result = self::process_next();
			if ( null === $result || ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'aevf_quota', 'aevf_no_key', 'aevf_busy' ), true ) ) ) {
				break;
			}
		}
	}

	/**
	 * Process the next post in line. Only one at a time, so the background job and an
	 * open dashboard never search for the same post twice.
	 *
	 * @return array|WP_Error|null Result, error, or null when nothing is left.
	 */
	public static function process_next() {
		if ( time() - (int) get_option( self::LOCK_OPT, 0 ) < self::LOCK_TIME ) {
			return new WP_Error( 'aevf_busy', __( 'The background job is working on a post right now.', 'embedwise-video-embeds-for-youtube' ) );
		}
		update_option( self::LOCK_OPT, time(), false );
		$result = self::handle_next();
		delete_option( self::LOCK_OPT );
		return $result;
	}

	/**
	 * Find the next post and handle it.
	 *
	 * @return array|WP_Error|null
	 */
	private static function handle_next() {
		$is_bulk = false;
		$ids     = self::next_ids( 1, $is_bulk );
		if ( empty( $ids ) ) {
			if ( get_option( self::BULK_OPT ) ) {
				update_option( self::BULK_OPT, 0 );
			}
			return null;
		}
		// Without a key, posts stay in line instead of being marked as failed.
		if ( '' === (string) AEVF_Settings::get( 'api_key' ) ) {
			return new WP_Error( 'aevf_no_key', __( 'Add a YouTube Data API key in Settings first.', 'embedwise-video-embeds-for-youtube' ) );
		}
		// Old posts leave the searches kept back for new posts, so a bulk run can't
		// starve today's new articles. Bulk work picks up again after the daily reset.
		$is_old = $is_bulk || 'refill' === get_post_meta( $ids[0], '_aevf_status', true );
		if ( $is_old && ( AEVF_YouTube::bulk_left() < 1 || AEVF_YouTube::quota_left() < min( self::POST_COST, AEVF_YouTube::budget() ) ) ) {
			return new WP_Error( 'aevf_quota', __( 'Today\'s searches for bulk runs are used up (the rest are kept for new posts). The run continues by itself after the daily refill.', 'embedwise-video-embeds-for-youtube' ) );
		}
		if ( AEVF_YouTube::quota_left() < 1 ) {
			return new WP_Error( 'aevf_quota', __( 'Today\'s free YouTube searches are used up. Processing continues after the daily refill.', 'embedwise-video-embeds-for-youtube' ) );
		}

		$post_id = $ids[0];
		$scope   = $is_bulk ? self::scope() : array();
		$result  = self::process_post( $post_id, false, $is_bulk ? $scope['videos'] : null );
		if ( is_wp_error( $result ) && 'aevf_quota' === $result->get_error_code() ) {
			return $result;
		}
		if ( is_wp_error( $result ) ) {
			update_post_meta( $post_id, '_aevf_status', 'error' );
			update_post_meta( $post_id, '_aevf_error', $result->get_error_message() );
		}
		if ( $is_bulk ) {
			if ( $scope['videos'] ) {
				update_post_meta( $post_id, '_aevf_per', $scope['videos'] );
			} else {
				delete_post_meta( $post_id, '_aevf_per' );
			}
			if ( $scope['redo'] ) {
				update_post_meta( $post_id, '_aevf_run', $scope['run'] );
			}
		}
		return $result;
	}

	/**
	 * Base query args for posts this plugin may touch.
	 *
	 * @return array
	 */
	private static function base_query() {
		$args = array(
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		$cats = (array) AEVF_Settings::get( 'categories' );
		if ( ! empty( $cats ) ) {
			$args['category__in'] = array_map( 'absint', $cats );
		}
		return $args;
	}

	/**
	 * Turn the choices in the bulk form into a fixed set of posts.
	 *
	 * Dates and the "latest" list are settled once, so a run that lasts several days
	 * keeps working on the same posts.
	 *
	 * @param array $in type (all, days, months, latest), number, videos (0 = as in Settings), redo.
	 * @return array
	 */
	public static function make_scope( array $in ) {
		$in    = array_merge(
			array(
				'type'   => 'all',
				'number' => 0,
				'videos' => 0,
				'redo'   => 0,
			),
			$in
		);
		$scope = array(
			'type'   => in_array( $in['type'], array( 'days', 'months', 'latest' ), true ) ? $in['type'] : 'all',
			'number' => min( self::MAX_LATEST, max( 1, (int) $in['number'] ) ),
			'videos' => min( 5, max( 0, (int) $in['videos'] ) ),
			'redo'   => empty( $in['redo'] ) ? 0 : 1,
			'run'    => uniqid( '', true ),
			'after'  => '',
			'ids'    => array(),
			'total'  => 0,
		);
		if ( 'days' === $scope['type'] || 'months' === $scope['type'] ) {
			$scope['after'] = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $scope['number'] . ' ' . $scope['type'] ) );
		} elseif ( 'latest' === $scope['type'] ) {
			$q            = new WP_Query( array_merge( self::base_query(), array( 'posts_per_page' => $scope['number'] ) ) );
			$scope['ids'] = array_map( 'intval', $q->posts );
		}
		return $scope;
	}

	/**
	 * Scope of the current bulk run.
	 *
	 * @return array
	 */
	public static function scope() {
		$scope = get_option( self::SCOPE_OPT );
		return is_array( $scope ) ? $scope : self::make_scope( array() );
	}

	/**
	 * Start a bulk run.
	 *
	 * @param array $in Bulk form choices, see make_scope().
	 */
	public static function start_bulk( array $in ) {
		$scope = self::make_scope( $in );
		update_option( self::SCOPE_OPT, $scope, false );
		update_option( self::BULK_OPT, 1 );
		$scope['total'] = self::remaining();
		update_option( self::SCOPE_OPT, $scope, false );
	}

	/**
	 * Query args for queued and refill posts.
	 *
	 * @param string[] $status Statuses to include.
	 * @return array
	 */
	private static function queued_query( array $status = array( 'queued', 'refill' ) ) {
		return array_merge(
			self::base_query(),
			array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => '_aevf_status',
						'value'   => $status,
						'compare' => 'IN',
					),
					array(
						'key'     => '_aevf_disabled',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
	}

	/**
	 * Query args for the posts a bulk run still has to handle.
	 *
	 * @param array $scope Scope from make_scope().
	 * @return array
	 */
	private static function bulk_query( array $scope ) {
		$pending = array(
			'key'     => '_aevf_status',
			'compare' => 'NOT EXISTS',
		);
		if ( $scope['redo'] ) {
			$pending = array(
				'relation' => 'OR',
				array(
					'key'     => '_aevf_run',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_aevf_run',
					'value'   => $scope['run'],
					'compare' => '!=',
				),
			);
		}
		$args = array_merge(
			self::base_query(),
			array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					$pending,
					array(
						'key'     => '_aevf_disabled',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		if ( '' !== $scope['after'] ) {
			$args['date_query'] = array(
				array(
					'column' => 'post_date_gmt',
					'after'  => $scope['after'],
				),
			);
		}
		if ( 'latest' === $scope['type'] ) {
			$args['post__in'] = empty( $scope['ids'] ) ? array( 0 ) : $scope['ids'];
		}
		return $args;
	}

	/**
	 * Next posts to process: new posts first, then posts that lost a video, then the current bulk run.
	 *
	 * @param int  $limit   How many.
	 * @param bool $is_bulk Set to true when the IDs come from a bulk run.
	 * @return int[]
	 */
	public static function next_ids( $limit, &$is_bulk = false ) {
		$is_bulk = false;
		foreach ( array( 'queued', 'refill' ) as $status ) {
			$q = new WP_Query( array_merge( self::queued_query( array( $status ) ), array( 'posts_per_page' => $limit ) ) );
			if ( ! empty( $q->posts ) ) {
				return array_map( 'intval', $q->posts );
			}
		}
		if ( ! get_option( self::BULK_OPT ) ) {
			return array();
		}
		$is_bulk = true;
		$q       = new WP_Query( array_merge( self::bulk_query( self::scope() ), array( 'posts_per_page' => $limit ) ) );
		return array_map( 'intval', $q->posts );
	}

	/**
	 * Count the posts a query matches.
	 *
	 * @param array $args Query args.
	 * @return int
	 */
	private static function count_posts( array $args ) {
		$args['posts_per_page'] = 1;
		$args['no_found_rows']  = false;
		$q                      = new WP_Query( $args );
		return (int) $q->found_posts;
	}

	/**
	 * How many posts are still waiting (queued, refill, and the rest of a bulk run).
	 *
	 * @return int
	 */
	public static function remaining() {
		$count = self::count_posts( self::queued_query() );
		if ( get_option( self::BULK_OPT ) ) {
			$count += self::count_posts( self::bulk_query( self::scope() ) );
		}
		return $count;
	}

	/**
	 * What a bulk run would cost, without calling YouTube.
	 *
	 * One search covers most posts. Games, films and music can need a second one for the
	 * trailer or official video, and games a third for gameplay when there is more than one slot.
	 * Post lengths are read for up to SCAN_LIMIT posts; bigger runs are scaled up from those.
	 *
	 * @param array $in Bulk form choices, see make_scope().
	 * @return array posts, skipped, low, high (searches).
	 */
	public static function estimate( array $in ) {
		$scope = self::make_scope( $in );
		$args  = self::bulk_query( $scope );
		$posts = self::count_posts( $args );
		$q     = new WP_Query( array_merge( $args, array( 'posts_per_page' => self::SCAN_LIMIT ) ) );
		$ids   = array_map( 'intval', $q->posts );
		$need  = 0;
		$extra = 0;
		_prime_post_caches( $ids, false, true );
		foreach ( $ids as $id ) {
			$plan = self::plan( get_post( $id ), $scope['videos'] ? $scope['videos'] : (int) AEVF_Settings::get( 'videos_per_post' ), self::stored( $id ) );
			if ( $plan['need'] > 0 ) {
				++$need;
				$extra += $plan['need'] > 1 ? self::POST_COST : self::POST_COST - 1;
			}
		}
		$scale = $ids ? $posts / count( $ids ) : 0;
		$low   = (int) round( $need * $scale );
		return array(
			'posts'   => $posts,
			'skipped' => $posts - $low,
			'low'     => $low,
			'high'    => (int) round( $extra * $scale ),
		);
	}

	/**
	 * Count posts with a given status.
	 *
	 * @param string $status Status.
	 * @return int
	 */
	public static function count_status( $status ) {
		$q = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'meta_key'       => '_aevf_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $status, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * Work out how many videos a post still needs.
	 *
	 * @param WP_Post $post   Post.
	 * @param int     $per    Most videos the post may have.
	 * @param array   $stored Videos already picked for it.
	 * @return array target, existing (IDs in the content), stored (without those), need.
	 */
	private static function plan( $post, $per, array $stored ) {
		$existing = AEVF_Inserter::existing_ids( $post->post_content );
		$words    = self::word_count( $post->post_content );
		$target   = min( $per, (int) floor( $words / max( 1, (int) AEVF_Settings::get( 'words_per_video' ) ) ) );
		$stored   = array_values(
			array_filter(
				$stored,
				function ( $v ) use ( $existing ) {
					return ! in_array( $v['id'], $existing, true );
				}
			)
		);
		return array(
			'target'   => $target,
			'existing' => $existing,
			'stored'   => $stored,
			'need'     => max( 0, $target - count( $existing ) - count( $stored ) ),
		);
	}

	/**
	 * Pick videos for one post and store them.
	 *
	 * @param int      $post_id Post ID.
	 * @param bool     $fresh   Drop the current picks and start over.
	 * @param int|null $videos  Number of videos chosen in a bulk run (0 = the general setting), or null for the post's own number.
	 * @return array|WP_Error Summary.
	 */
	public static function process_post( $post_id, $fresh = false, $videos = null ) {
		$post = get_post( $post_id );
		if ( ! $post || ! AEVF_Settings::post_in_scope( $post ) ) {
			delete_post_meta( $post_id, '_aevf_status' );
			return array( 'status' => 'out_of_scope' );
		}

		if ( null === $videos ) {
			$per = AEVF_Settings::videos_for( $post_id );
		} else {
			$per = $videos ? $videos : (int) AEVF_Settings::get( 'videos_per_post' );
		}
		$all      = $fresh ? array() : self::stored( $post_id );
		$plan     = self::plan( $post, $per, $all );
		$existing = $plan['existing'];
		$stored   = $plan['stored'];
		$need     = $plan['need'];

		if ( $plan['target'] < 1 ) {
			return self::finish( $post_id, 'short', $all );
		}
		if ( count( $existing ) >= $plan['target'] ) {
			return self::finish( $post_id, 'existing', $stored );
		}
		if ( $need < 1 ) {
			return self::finish( $post_id, 'done', $stored );
		}

		$exclude = array_merge( $existing, wp_list_pluck( $stored, 'id' ), (array) get_post_meta( $post_id, '_aevf_excluded', true ) );
		$picked  = AEVF_Picker::pick( AEVF_Picker::topic_for( $post ), $need, array_filter( $exclude ) );
		if ( is_wp_error( $picked ) ) {
			return $picked;
		}

		$all = array_merge( $stored, $picked );
		return self::finish( $post_id, empty( $all ) ? 'none' : 'done', $all );
	}

	/**
	 * Save the result for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $status  Status.
	 * @param array  $videos  Videos.
	 * @return array
	 */
	private static function finish( $post_id, $status, array $videos ) {
		$before = wp_list_pluck( self::stored( $post_id ), 'id' );
		if ( empty( $videos ) ) {
			delete_post_meta( $post_id, '_aevf_videos' );
		} else {
			update_post_meta( $post_id, '_aevf_videos', array_values( $videos ) );
		}
		update_post_meta( $post_id, '_aevf_status', $status );
		update_post_meta( $post_id, '_aevf_checked', time() );
		delete_post_meta( $post_id, '_aevf_error' );
		if ( wp_list_pluck( $videos, 'id' ) !== $before ) {
			self::clear_cache( $post_id );
		}
		return array(
			'status' => $status,
			'videos' => count( $videos ),
		);
	}

	/**
	 * Stored videos for a post, validated.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function stored( $post_id ) {
		$videos = get_post_meta( $post_id, '_aevf_videos', true );
		if ( ! is_array( $videos ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$videos,
				function ( $v ) {
					return is_array( $v ) && isset( $v['id'] ) && AEVF_YouTube::valid_id( $v['id'] );
				}
			)
		);
	}

	/**
	 * Words in a post, language-neutral.
	 *
	 * @param string $content Post content.
	 * @return int
	 */
	public static function word_count( $content ) {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $content ) );
		return (int) preg_match_all( '/[\p{L}\p{N}]+/u', $text );
	}

	/**
	 * Daily cron: check videos picked over a week ago again, see review().
	 *
	 * @return array Summary.
	 */
	public static function recheck() {
		$q = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
				'orderby'        => 'meta_value_num',
				'meta_key'       => '_aevf_checked', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => '_aevf_checked',
						'value'   => time() - WEEK_IN_SECONDS,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => '_aevf_videos',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$result = self::review( $q->posts );
		if ( is_wp_error( $result ) ) {
			return array( 'error' => $result->get_error_message() );
		}

		// Posts where nothing was found get another try after 30 days.
		$stale = new WP_Query(
			array(
				'post_type'      => 'post',
				'fields'         => 'ids',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'   => '_aevf_status',
						'value' => 'none',
					),
					array(
						'key'     => '_aevf_checked',
						'value'   => time() - 30 * DAY_IN_SECONDS,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $stale->posts as $post_id ) {
			update_post_meta( $post_id, '_aevf_status', 'queued' );
		}

		update_option(
			'aevf_last_recheck',
			array(
				'time'    => time(),
				'checked' => $result['checked'],
				'removed' => $result['removed'],
			),
			false
		);
		return $result;
	}

	/**
	 * Check the videos of some posts again, without using any searches. Videos that are
	 * gone, blocked or do not fit the post are dropped and the post waits for new ones.
	 * Titles and view counts are refreshed, so stored YouTube data never goes stale.
	 *
	 * @param int[] $post_ids Post IDs.
	 * @return array|WP_Error checked, removed (videos).
	 */
	private static function review( array $post_ids ) {
		$posts = array();
		$ids   = array();
		foreach ( $post_ids as $post_id ) {
			$posts[ $post_id ] = self::stored( $post_id );
			$ids               = array_merge( $ids, wp_list_pluck( $posts[ $post_id ], 'id' ) );
		}
		$details = AEVF_YouTube::videos( $ids );
		if ( is_wp_error( $details ) ) {
			return $details;
		}

		$removed = 0;
		foreach ( $posts as $post_id => $videos ) {
			$topic = AEVF_Picker::topic_for( $post_id );
			$keep  = array();
			foreach ( $videos as $v ) {
				$now = isset( $details[ $v['id'] ] ) ? $details[ $v['id'] ] : null;
				if ( $now && AEVF_Picker::is_usable( $now ) && AEVF_Picker::fits( $now, $topic ) ) {
					$keep[] = AEVF_Picker::shape( $now, $topic );
				}
			}
			$gone     = count( $videos ) - count( $keep );
			$removed += $gone;
			self::finish( $post_id, $gone ? 'refill' : (string) get_post_meta( $post_id, '_aevf_status', true ), $keep );
		}
		return array( 'checked' => count( $ids ), 'removed' => $removed );
	}

	/**
	 * Check the videos of the next few chosen posts again.
	 *
	 * @param array $in    Bulk form choices, see make_scope().
	 * @param int   $since When this check started; posts checked after that are done.
	 * @return array|WP_Error since, posts, removed (videos), left (posts).
	 */
	public static function review_step( array $in, $since ) {
		$since                = $since ? $since : time();
		$args                 = self::handled_query( self::make_scope( $in ), '_aevf_videos' );
		$args['meta_query'][] = array(
			'key'     => '_aevf_checked',
			'value'   => $since,
			'compare' => '<',
			'type'    => 'NUMERIC',
		);
		$q      = new WP_Query( array_merge( $args, array( 'posts_per_page' => self::REVIEW_BATCH ) ) );
		$result = self::review( array_map( 'intval', $q->posts ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'since'   => $since,
			'posts'   => count( $q->posts ),
			'removed' => $result['removed'],
			'left'    => self::count_posts( $args ),
		);
	}

	/**
	 * Remove plugin videos from one post. Bulk runs may add videos again later.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remove_from_post( $post_id ) {
		$had = self::stored( $post_id );
		foreach ( self::RUN_META as $key ) {
			delete_post_meta( $post_id, $key );
		}
		if ( $had ) {
			self::clear_cache( $post_id );
		}
	}

	/**
	 * Drop a post from page caches, so visitors see its videos change straight away.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function clear_cache( $post_id ) {
		clean_post_cache( $post_id );
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hooks of the cache plugins.
		do_action( 'litespeed_purge_post', $post_id );
		do_action( 'cache_enabler_clear_page_cache_by_post', $post_id );
		// phpcs:enable
		foreach ( array( 'rocket_clean_post', 'w3tc_flush_post', 'wpsc_delete_post_cache', 'wpfc_clear_post_cache_by_id' ) as $clear ) {
			if ( function_exists( $clear ) ) {
				$clear( $post_id );
			}
		}
		/**
		 * Fires when the videos of a post change, for example to clear a CDN.
		 *
		 * @param int $post_id Post ID.
		 */
		do_action( 'aevf_videos_changed', $post_id );
	}

	/**
	 * Query args for posts in a scope that have a given piece of plugin data.
	 *
	 * @param array  $scope Scope from make_scope().
	 * @param string $key   Meta key that must exist.
	 * @return array
	 */
	private static function handled_query( array $scope, $key ) {
		$args               = self::bulk_query( $scope );
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'key'     => $key,
				'compare' => 'EXISTS',
			),
		);
		return $args;
	}

	/**
	 * How many posts in a scope have Embedwise videos.
	 *
	 * @param array $in Bulk form choices, see make_scope().
	 * @return int
	 */
	public static function count_removable( array $in ) {
		return self::count_posts( self::handled_query( self::make_scope( $in ), '_aevf_videos' ) );
	}

	/**
	 * Remove plugin videos from the next few chosen posts and stop any bulk run.
	 * Videos the author added to the content are never touched.
	 *
	 * @param array $in Bulk form choices, see make_scope().
	 * @return array removed, left.
	 */
	public static function remove_step( array $in ) {
		update_option( self::BULK_OPT, 0 );
		$args = self::handled_query( self::make_scope( $in ), '_aevf_status' );
		$q    = new WP_Query( array_merge( $args, array( 'posts_per_page' => self::REMOVE_BATCH ) ) );
		array_map( array( __CLASS__, 'remove_from_post' ), $q->posts );

		$left = self::count_posts( $args );
		if ( ! $left && ( ! isset( $in['type'] ) || 'all' === $in['type'] ) ) {
			// Drafts and posts outside the chosen categories.
			foreach ( self::RUN_META as $key ) {
				delete_post_meta_by_key( $key );
			}
		}
		return array(
			'removed' => count( $q->posts ),
			'left'    => $left,
		);
	}
}
