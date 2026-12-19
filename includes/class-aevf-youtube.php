<?php
/**
 * YouTube Data API v3 client with quota tracking and a search cache.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_YouTube {

	const API       = 'https://www.googleapis.com/youtube/v3/';
	const QUOTA_OPT = 'aevf_quota';

	/**
	 * Last error message, if any.
	 *
	 * @var string
	 */
	public static $last_error = '';

	/**
	 * Search for embeddable, safe videos. Results are cached for a week per query.
	 *
	 * @param string $query Search terms.
	 * @param int    $max   Max results (1-50).
	 * @return array|WP_Error List of video IDs.
	 */
	public static function search( $query, $max = 25 ) {
		$query = trim( $query );
		$cache = 'aevf_s_' . md5( strtolower( $query ) . '|' . $max . '|' . self::language() );
		$hit   = get_transient( $cache );
		if ( is_array( $hit ) ) {
			return $hit;
		}

		$args = array(
			'part'              => 'id',
			'type'              => 'video',
			'q'                 => $query,
			'maxResults'        => min( 50, max( 1, (int) $max ) ),
			'safeSearch'        => 'strict',
			'videoEmbeddable'   => 'true',
			'videoSyndicated'   => 'true',
			'relevanceLanguage' => self::language(),
		);
		$data = self::request( 'search', $args );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$ids = array();
		foreach ( isset( $data['items'] ) ? (array) $data['items'] : array() as $item ) {
			if ( isset( $item['id']['videoId'] ) && self::valid_id( $item['id']['videoId'] ) ) {
				$ids[] = $item['id']['videoId'];
			}
		}
		set_transient( $cache, $ids, WEEK_IN_SECONDS );
		return $ids;
	}

	/**
	 * Full details for up to 50 videos per call. Missing IDs (deleted or private) are simply absent.
	 *
	 * @param string[] $ids Video IDs.
	 * @return array|WP_Error Video details keyed by ID.
	 */
	public static function videos( array $ids ) {
		$ids = array_values( array_unique( array_filter( $ids, array( __CLASS__, 'valid_id' ) ) ) );
		$out = array();
		foreach ( array_chunk( $ids, 50 ) as $chunk ) {
			$data = self::request(
				'videos',
				array(
					'part' => 'snippet,contentDetails,status,statistics',
					'id'   => implode( ',', $chunk ),
				)
			);
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			foreach ( isset( $data['items'] ) ? (array) $data['items'] : array() as $item ) {
				if ( isset( $item['id'] ) ) {
					$out[ $item['id'] ] = $item;
				}
			}
		}
		return $out;
	}

	/**
	 * Call the API, counting searches. Google gives searches their own small daily
	 * quota; looking up video details comes out of a separate pool of 10,000 a day.
	 *
	 * @param string $endpoint search or videos.
	 * @param array  $args     Query args.
	 * @return array|WP_Error
	 */
	private static function request( $endpoint, array $args ) {
		$is_search = 'search' === $endpoint;
		$key = (string) AEVF_Settings::get( 'api_key' );
		if ( '' === $key ) {
			return self::error( 'aevf_no_key', __( 'Add a YouTube Data API key in Settings first.', 'embedwise-video-embeds-for-youtube' ) );
		}
		if ( $is_search ) {
			if ( self::quota_left() < 1 ) {
				return self::error( 'aevf_quota', __( 'Today\'s free YouTube searches are used up. Processing continues after the daily refill.', 'embedwise-video-embeds-for-youtube' ) );
			}
			self::set_usage( self::usage() + 1 );
		}
		$args['key'] = $key;
		$response    = wp_safe_remote_get(
			add_query_arg( array_map( 'rawurlencode', $args ), self::API . $endpoint ),
			array(
				'timeout' => 15,
				'headers' => array( 'Referer' => home_url( '/' ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::error( 'aevf_http', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$reason  = isset( $data['error']['errors'][0]['reason'] ) ? (string) $data['error']['errors'][0]['reason'] : '';
			$message = isset( $data['error']['message'] ) ? wp_strip_all_tags( (string) $data['error']['message'] ) : 'HTTP ' . $code;
			if ( in_array( $reason, array( 'quotaExceeded', 'dailyLimitExceeded' ), true ) ) {
				if ( $is_search ) {
					self::set_usage( max( self::usage(), self::budget() ) );
				}
				return self::error( 'aevf_quota', __( 'YouTube says the daily quota is used up. Processing continues after the daily refill.', 'embedwise-video-embeds-for-youtube' ) );
			}
			if ( 'rateLimitExceeded' === $reason ) {
				return self::error( 'aevf_quota', __( 'YouTube is limiting requests right now. Embedwise tries again in a few minutes.', 'embedwise-video-embeds-for-youtube' ) );
			}
			return self::error( 'aevf_api', $message );
		}
		self::$last_error = '';
		return $data;
	}

	/**
	 * Record an error and return it.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function error( $code, $message ) {
		self::$last_error = $message;
		update_option( 'aevf_last_error', array( 'time' => time(), 'message' => $message ), false );
		return new WP_Error( $code, $message );
	}

	/**
	 * YouTube quota resets at midnight Pacific Time.
	 *
	 * @return string Y-m-d in Pacific Time.
	 */
	public static function quota_day() {
		$now = new DateTime( 'now', new DateTimeZone( 'America/Los_Angeles' ) );
		return $now->format( 'Y-m-d' );
	}

	/**
	 * When the quota refills next: the coming midnight Pacific Time.
	 *
	 * @return int Unix timestamp.
	 */
	public static function reset_time() {
		$next = new DateTime( 'tomorrow', new DateTimeZone( 'America/Los_Angeles' ) );
		return $next->getTimestamp();
	}

	/**
	 * Searches used today.
	 *
	 * @return int
	 */
	public static function usage() {
		$q = get_option( self::QUOTA_OPT, array() );
		if ( ! is_array( $q ) || ! isset( $q['day'] ) || self::quota_day() !== $q['day'] ) {
			return 0;
		}
		if ( isset( $q['searches'] ) ) {
			return (int) $q['searches'];
		}
		return isset( $q['used'] ) ? (int) floor( $q['used'] / 100 ) : 0; // Version 1.0.0 counted 100 units per search.
	}

	/**
	 * Store today's search count.
	 *
	 * @param int $searches Searches used today.
	 */
	private static function set_usage( $searches ) {
		update_option(
			self::QUOTA_OPT,
			array(
				'day'      => self::quota_day(),
				'searches' => (int) $searches,
			),
			false
		);
	}

	/**
	 * Daily search limit from settings.
	 *
	 * @return int
	 */
	public static function budget() {
		return (int) AEVF_Settings::get( 'daily_searches' );
	}

	/**
	 * Searches left today.
	 *
	 * @return int
	 */
	public static function quota_left() {
		return max( 0, self::budget() - self::usage() );
	}

	/**
	 * Searches left today for bulk runs, after keeping some back for new posts.
	 *
	 * @return int
	 */
	public static function bulk_left() {
		return max( 0, self::quota_left() - (int) AEVF_Settings::get( 'reserve_searches' ) );
	}

	/**
	 * Two-letter language from the site locale, used to rank results.
	 *
	 * @return string
	 */
	public static function language() {
		$lang = strtolower( substr( (string) get_locale(), 0, 2 ) );
		return preg_match( '/^[a-z]{2}$/', $lang ) ? $lang : 'en';
	}

	/**
	 * YouTube video IDs are 11 characters from [A-Za-z0-9_-].
	 *
	 * @param mixed $id Candidate.
	 * @return bool
	 */
	public static function valid_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[A-Za-z0-9_-]{11}$/', $id );
	}
}
