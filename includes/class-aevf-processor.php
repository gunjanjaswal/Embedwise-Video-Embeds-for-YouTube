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
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Processor {

	const BULK_OPT     = 'aevf_bulk_running';
	const QUEUE_HOOK   = 'aevf_process_queue';
	const RECHECK_HOOK = 'aevf_recheck';
	const BATCH        = 5;
	const POST_COST    = 303; // Worst case per post: three searches plus details.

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
			'display'  => __( 'Every five minutes (VideoForge)', 'autoembed-videoforge-for-youtube' ),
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
			if ( null === $result || ( is_wp_error( $result ) && 'aevf_quota' === $result->get_error_code() ) ) {
				break;
			}
		}
	}

	/**
	 * Process the next post in line.
	 *
	 * @return array|WP_Error|null Result, error, or null when nothing is left.
	 */
	public static function process_next() {
		$is_bulk = false;
		$ids     = self::next_ids( 1, $is_bulk );
		if ( empty( $ids ) ) {
			if ( get_option( self::BULK_OPT ) ) {
				update_option( self::BULK_OPT, 0 );
			}
			return null;
		}
		// Old posts never use the units kept back for new posts, so a bulk run can't
		// starve today's new articles. Bulk work picks up again after the daily reset.
		$reserve = $is_bulk ? (int) AEVF_Settings::get( 'new_reserve' ) : 0;
		if ( $is_bulk && AEVF_YouTube::quota_left() < $reserve + self::POST_COST ) {
			return new WP_Error( 'aevf_quota', __( 'Today\'s bulk allowance is used up (the rest is kept for new posts). The bulk run continues after midnight Pacific Time.', 'autoembed-videoforge-for-youtube' ) );
		}
		if ( AEVF_YouTube::quota_left() < AEVF_YouTube::SEARCH_COST + AEVF_YouTube::VIDEOS_COST ) {
			return new WP_Error( 'aevf_quota', __( 'Daily YouTube quota used up. Processing continues after midnight Pacific Time.', 'autoembed-videoforge-for-youtube' ) );
		}
		$result = self::process_post( $ids[0] );
		if ( is_wp_error( $result ) && 'aevf_quota' !== $result->get_error_code() ) {
			update_post_meta( $ids[0], '_aevf_status', 'error' );
			update_post_meta( $ids[0], '_aevf_error', $result->get_error_message() );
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
			'suppress_filters'       => true,
		);
		$cats = (array) AEVF_Settings::get( 'categories' );
		if ( ! empty( $cats ) ) {
			$args['category__in'] = array_map( 'absint', $cats );
		}
		return $args;
	}

	/**
	 * Next posts to process: queued or refill first, then (bulk run only) posts never processed.
	 *
	 * @param int  $limit   How many.
	 * @param bool $is_bulk Set to true when the IDs are old, never-processed posts.
	 * @return int[]
	 */
	public static function next_ids( $limit, &$is_bulk = false ) {
		$is_bulk = false;
		$not_disabled = array(
			'key'     => '_aevf_disabled',
			'compare' => 'NOT EXISTS',
		);

		$q = new WP_Query(
			array_merge(
				self::base_query(),
				array(
					'posts_per_page' => $limit,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'AND',
						array(
							'key'     => '_aevf_status',
							'value'   => array( 'queued', 'refill' ),
							'compare' => 'IN',
						),
						$not_disabled,
					),
				)
			)
		);
		if ( ! empty( $q->posts ) || ! get_option( self::BULK_OPT ) ) {
			return array_map( 'intval', $q->posts );
		}
		$is_bulk = true;

		$q = new WP_Query(
			array_merge(
				self::base_query(),
				array(
					'posts_per_page' => $limit,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'AND',
						array(
							'key'     => '_aevf_status',
							'compare' => 'NOT EXISTS',
						),
						$not_disabled,
					),
				)
			)
		);
		return array_map( 'intval', $q->posts );
	}

	/**
	 * How many posts are still waiting (queued, refill, and unprocessed during a bulk run).
	 *
	 * @return int
	 */
	public static function remaining() {
		$count = 0;
		foreach ( array( array( 'queued', 'refill' ) ) as $values ) {
			$q      = new WP_Query(
				array_merge(
					self::base_query(),
					array(
						'posts_per_page' => 1,
						'no_found_rows'  => false,
						'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
							array(
								'key'     => '_aevf_status',
								'value'   => $values,
								'compare' => 'IN',
							),
						),
					)
				)
			);
			$count += (int) $q->found_posts;
		}
		if ( get_option( self::BULK_OPT ) ) {
			$q      = new WP_Query(
				array_merge(
					self::base_query(),
					array(
						'posts_per_page' => 1,
						'no_found_rows'  => false,
						'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
							'relation' => 'AND',
							array(
								'key'     => '_aevf_status',
								'compare' => 'NOT EXISTS',
							),
							array(
								'key'     => '_aevf_disabled',
								'compare' => 'NOT EXISTS',
							),
						),
					)
				)
			);
			$count += (int) $q->found_posts;
		}
		return $count;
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
	 * Pick videos for one post and store them.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $fresh   Drop the current picks and start over.
	 * @return array|WP_Error Summary.
	 */
	public static function process_post( $post_id, $fresh = false ) {
		$post = get_post( $post_id );
		if ( ! $post || ! AEVF_Settings::post_in_scope( $post ) ) {
			delete_post_meta( $post_id, '_aevf_status' );
			return array( 'status' => 'out_of_scope' );
		}

		$stored = $fresh ? array() : self::stored( $post_id );
		$per    = (int) AEVF_Settings::get( 'videos_per_post' );
		$wpv    = (int) AEVF_Settings::get( 'words_per_video' );

		$existing = AEVF_Inserter::existing_ids( $post->post_content );
		$words    = self::word_count( $post->post_content );
		$target   = min( $per, (int) floor( $words / max( 1, $wpv ) ) );

		if ( $target < 1 ) {
			return self::finish( $post_id, 'short', $stored );
		}
		$stored = array_values(
			array_filter(
				$stored,
				function ( $v ) use ( $existing ) {
					return ! in_array( $v['id'], $existing, true );
				}
			)
		);
		$need = $target - count( $existing ) - count( $stored );
		if ( count( $existing ) >= $target ) {
			return self::finish( $post_id, 'existing', $stored );
		}
		if ( $need < 1 ) {
			return self::finish( $post_id, 'done', $stored );
		}

		$exclude = array_merge( $existing, wp_list_pluck( $stored, 'id' ), (array) get_post_meta( $post_id, '_aevf_excluded', true ) );
		$picked  = AEVF_Picker::pick( AEVF_Picker::keywords_for( $post_id ), $need, array_filter( $exclude ) );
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
		if ( empty( $videos ) ) {
			delete_post_meta( $post_id, '_aevf_videos' );
		} else {
			update_post_meta( $post_id, '_aevf_videos', array_values( $videos ) );
		}
		update_post_meta( $post_id, '_aevf_status', $status );
		update_post_meta( $post_id, '_aevf_checked', time() );
		delete_post_meta( $post_id, '_aevf_error' );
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
	 * Daily cron: recheck videos picked over a week ago. Removed, private, blocked or
	 * age-restricted videos are dropped and the post is queued for a replacement.
	 * Titles and view counts are refreshed, so stored YouTube data never goes stale.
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

		$posts = array();
		$ids   = array();
		foreach ( $q->posts as $post_id ) {
			$posts[ $post_id ] = self::stored( $post_id );
			$ids               = array_merge( $ids, wp_list_pluck( $posts[ $post_id ], 'id' ) );
		}
		if ( empty( $ids ) ) {
			return array( 'checked' => 0, 'removed' => 0 );
		}

		$details = AEVF_YouTube::videos( $ids );
		if ( is_wp_error( $details ) ) {
			return array( 'error' => $details->get_error_message() );
		}

		$removed = 0;
		foreach ( $posts as $post_id => $videos ) {
			$keep = array();
			foreach ( $videos as $v ) {
				if ( isset( $details[ $v['id'] ] ) && AEVF_Picker::is_usable( $details[ $v['id'] ] ) ) {
					$keep[] = array_merge( $v, AEVF_Picker::shape( $details[ $v['id'] ], isset( $v['rank'] ) ? $v['rank'] : 0 ) );
				} else {
					++$removed;
				}
			}
			if ( count( $keep ) < count( $videos ) ) {
				update_post_meta( $post_id, '_aevf_status', 'refill' );
			}
			if ( empty( $keep ) ) {
				delete_post_meta( $post_id, '_aevf_videos' );
			} else {
				update_post_meta( $post_id, '_aevf_videos', $keep );
			}
			update_post_meta( $post_id, '_aevf_checked', time() );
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
				'checked' => count( $ids ),
				'removed' => $removed,
			),
			false
		);
		return array( 'checked' => count( $ids ), 'removed' => $removed );
	}

	/**
	 * Remove plugin videos from one post. Bulk runs may add videos again later.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remove_from_post( $post_id ) {
		foreach ( array( '_aevf_videos', '_aevf_status', '_aevf_checked', '_aevf_error' ) as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}

	/**
	 * Remove plugin videos from every post and stop any bulk run.
	 */
	public static function remove_all() {
		update_option( self::BULK_OPT, 0 );
		foreach ( array( '_aevf_videos', '_aevf_status', '_aevf_checked', '_aevf_error' ) as $key ) {
			delete_post_meta_by_key( $key );
		}
	}
}
