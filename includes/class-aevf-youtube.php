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

	const API         = 'https://www.googleapis.com/youtube/v3/';
	const QUOTA_OPT   = 'aevf_quota';
	const SEARCH_COST = 100;
	const VIDEOS_COST = 1;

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
		$data = self::request( 'search', $args, self::SEARCH_COST );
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
				),
				self::VIDEOS_COST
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
	 * Call the API, counting quota. Stops early once today's budget is spent.
	 *
	 * @param string $endpoint search or videos.
	 * @param array  $args     Query args.
	 * @param int    $cost     Quota units.
	 * @return array|WP_Error
	 */
	private static function request( $endpoint, array $args, $cost ) {
		$key = (string) AEVF_Settings::get( 'api_key' );
		if ( '' === $key ) {
			return self::error( 'aevf_no_key', __( 'Add a YouTube Data API key in Settings first.', 'videoforge-automatic-embeds-for-youtube' ) );
		}
		if ( self::quota_left() < $cost ) {
			return self::error( 'aevf_quota', __( 'Daily YouTube quota used up. Processing continues after midnight Pacific Time.', 'videoforge-automatic-embeds-for-youtube' ) );
		}

		self::add_usage( $cost );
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
			if ( in_array( $reason, array( 'quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded' ), true ) ) {
				self::add_usage( self::budget() );
				return self::error( 'aevf_quota', __( 'YouTube says the daily quota is used up. Processing continues after midnight Pacific Time.', 'videoforge-automatic-embeds-for-youtube' ) );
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
	 * Units used today.
	 *
	 * @return int
	 */
	public static function usage() {
		$q = get_option( self::QUOTA_OPT, array() );
		return ( is_array( $q ) && isset( $q['day'], $q['used'] ) && self::quota_day() === $q['day'] ) ? (int) $q['used'] : 0;
	}

	/**
	 * Add units to today's usage.
	 *
	 * @param int $units Units.
	 */
	private static function add_usage( $units ) {
		update_option(
			self::QUOTA_OPT,
			array(
				'day'  => self::quota_day(),
				'used' => self::usage() + (int) $units,
			),
			false
		);
	}

	/**
	 * Daily budget from settings.
	 *
	 * @return int
	 */
	public static function budget() {
		return (int) AEVF_Settings::get( 'daily_budget' );
	}

	/**
	 * Units left today.
	 *
	 * @return int
	 */
	public static function quota_left() {
		return max( 0, self::budget() - self::usage() );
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
