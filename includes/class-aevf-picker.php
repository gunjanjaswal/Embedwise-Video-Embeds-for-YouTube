<?php
/**
 * Picks videos for a post: keywords from the title, a topic profile, then
 * one "official" slot followed by the most-watched relevant videos.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Picker {

	/**
	 * Dominant YouTube category of the current search, set by profile().
	 *
	 * @var string
	 */
	private static $dominant = '';

	/**
	 * Words dropped from titles before searching.
	 *
	 * @var string[]
	 */
	private static $stop = array(
		'a', 'an', 'the', 'and', 'or', 'but', 'of', 'to', 'in', 'on', 'at', 'for', 'with', 'from', 'by', 'about', 'into', 'over',
		'is', 'are', 'was', 'were', 'be', 'been', 'it', 'its', 'this', 'that', 'these', 'those', 'you', 'your', 'we', 'our', 'i', 'my',
		'what', 'why', 'how', 'when', 'where', 'who', 'which', 'here', 'there', 'everything', 'know', 'need', 'all', 'just', 'so',
		'do', 'does', 'did', 'can', 'will', 'should', 'could', 'would', 'get', 'got', 'has', 'have', 'had', 'more', 'most', 'very',
		'best', 'top', 'new', 'latest', 'ultimate', 'complete', 'guide', 'review', 'explained', 'things', 'ways', 'tips', 'vs',
	);

	/**
	 * Terms that rule a video out. Strict safe search does most of the work; this is a second net.
	 *
	 * @var string[]
	 */
	private static $blocked = array(
		'porn', 'porno', 'xxx', 'nsfw', 'nude', 'nudity', 'naked', 'sex', 'sexy', 'erotic', 'onlyfans', 'hentai', 'fetish',
		'stripper', 'striptease', 'lingerie', 'bikini haul', 'twerk', 'escort', 'camgirl', '18+', 'adult only',
		'uncensored', 'hot girls', 'boobs', 'milf', 'gore', 'beheading',
	);

	/**
	 * Search keywords for a post. A per-post override or an SEO focus keyword wins over the title.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function keywords_for( $post_id ) {
		$custom = trim( (string) get_post_meta( $post_id, '_aevf_keywords', true ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		foreach ( array( '_yoast_wpseo_focuskw', 'rank_math_focus_keyword' ) as $key ) {
			$focus = trim( (string) get_post_meta( $post_id, $key, true ) );
			if ( '' !== $focus ) {
				$focus = explode( ',', $focus );
				return trim( $focus[0] );
			}
		}
		return self::keywords_from_title( get_the_title( $post_id ) );
	}

	/**
	 * Strip a title down to its subject words.
	 *
	 * @param string $title Post title.
	 * @return string
	 */
	public static function keywords_from_title( $title ) {
		$title = html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' );
		$title = preg_replace( '/\s[|:\x{2013}\x{2014}-]\s.*$/u', '', $title ); // Drop " | Site name" style tails.
		$title = function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
		$title = preg_replace( "/[\x{2019}']s\b/u", '', $title );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
		$keep  = array();
		foreach ( $words as $w ) {
			if ( ! in_array( $w, self::$stop, true ) && ! preg_match( '/^(19|20)\d\d$/', $w ) ) {
				$keep[] = $w;
			}
		}
		if ( empty( $keep ) ) {
			$keep = array_slice( $words, 0, 6 );
		}
		return implode( ' ', array_slice( $keep, 0, 6 ) );
	}

	/**
	 * Choose videos for a post.
	 *
	 * @param string   $keywords Search terms.
	 * @param int      $count    How many to pick.
	 * @param string[] $exclude  Video IDs already in the post.
	 * @return array|WP_Error Picked videos (stored shape), may be fewer than $count.
	 */
	public static function pick( $keywords, $count, array $exclude = array() ) {
		$keywords = trim( (string) $keywords );
		if ( '' === $keywords || $count < 1 ) {
			return array();
		}

		$pool = self::fetch_pool( $keywords );
		if ( is_wp_error( $pool ) ) {
			return $pool;
		}
		$profile = self::profile( $pool );
		$picked  = array();

		// Slot 1: the official video (trailer, music video, or the top relevant result).
		$official = self::best( $pool, $keywords, array_merge( $exclude, array_keys( $picked ) ), self::official_words( $profile ) );
		if ( ! $official && 'general' !== $profile ) {
			$more = self::fetch_pool( $keywords . ' ' . self::official_query( $profile ) );
			if ( ! is_wp_error( $more ) ) {
				$pool    += $more;
				$official = self::best( $more, $keywords, $exclude, self::official_words( $profile ) );
			}
		}
		if ( ! $official ) {
			$official = self::first_relevant( $pool, $keywords, $exclude );
		}
		if ( $official ) {
			$picked[ $official['id'] ] = $official;
		}

		// Remaining slots: most-watched relevant videos. For games, gameplay from popular creators.
		if ( count( $picked ) < $count && 'gaming' === $profile ) {
			$gameplay = self::fetch_pool( $keywords . ' gameplay' );
			if ( ! is_wp_error( $gameplay ) ) {
				while ( count( $picked ) < $count ) {
					$next = self::best( $gameplay, $keywords, array_merge( $exclude, array_keys( $picked ) ), array() );
					if ( ! $next ) {
						break;
					}
					$picked[ $next['id'] ] = $next;
				}
				$pool += $gameplay;
			}
		}
		while ( count( $picked ) < $count ) {
			$next = self::best( $pool, $keywords, array_merge( $exclude, array_keys( $picked ) ), array() );
			if ( ! $next ) {
				break;
			}
			$picked[ $next['id'] ] = $next;
		}

		return array_values( $picked );
	}

	/**
	 * Search, then load details and keep only safe, embeddable, relevant videos.
	 *
	 * @param string $query Search terms.
	 * @return array|WP_Error Videos (stored shape) keyed by ID, in relevance order.
	 */
	private static function fetch_pool( $query ) {
		$ids = AEVF_YouTube::search( $query, 25 );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		if ( empty( $ids ) ) {
			return array();
		}
		$details = AEVF_YouTube::videos( $ids );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$pool = array();
		foreach ( $ids as $rank => $id ) {
			if ( isset( $details[ $id ] ) && self::is_usable( $details[ $id ] ) ) {
				$pool[ $id ] = self::shape( $details[ $id ], $rank );
			}
		}
		return $pool;
	}

	/**
	 * Safety and quality checks on one API video resource.
	 *
	 * @param array $v Video resource from videos.list.
	 * @return bool
	 */
	public static function is_usable( array $v ) {
		$status  = isset( $v['status'] ) ? $v['status'] : array();
		$snippet = isset( $v['snippet'] ) ? $v['snippet'] : array();
		$details = isset( $v['contentDetails'] ) ? $v['contentDetails'] : array();

		if ( empty( $status['embeddable'] ) || ( isset( $status['privacyStatus'] ) && 'public' !== $status['privacyStatus'] ) ) {
			return false;
		}
		if ( isset( $status['uploadStatus'] ) && 'processed' !== $status['uploadStatus'] ) {
			return false;
		}
		if ( isset( $details['contentRating']['ytRating'] ) && 'ytAgeRestricted' === $details['contentRating']['ytRating'] ) {
			return false;
		}
		if ( isset( $snippet['liveBroadcastContent'] ) && 'none' !== $snippet['liveBroadcastContent'] ) {
			return false;
		}
		$seconds = self::duration_seconds( isset( $details['duration'] ) ? $details['duration'] : '' );
		if ( $seconds < 60 || $seconds > 4 * HOUR_IN_SECONDS ) {
			return false; // Skips Shorts and very long streams.
		}

		$text = strtolower(
			( isset( $snippet['title'] ) ? $snippet['title'] : '' ) . ' ' .
			( isset( $snippet['description'] ) ? substr( (string) $snippet['description'], 0, 500 ) : '' ) . ' ' .
			implode( ' ', isset( $snippet['tags'] ) ? (array) $snippet['tags'] : array() )
		);
		foreach ( self::blocked_terms() as $term ) {
			if ( '' !== $term && preg_match( '/(^|[^a-z0-9])' . preg_quote( $term, '/' ) . '($|[^a-z0-9])/', $text ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Built-in blocked terms plus the site's own list.
	 *
	 * @return string[]
	 */
	public static function blocked_terms() {
		$extra = preg_split( '/[\r\n,]+/', strtolower( (string) AEVF_Settings::get( 'blocked_words' ) ) );
		return array_unique( array_filter( array_map( 'trim', array_merge( self::$blocked, (array) $extra ) ) ) );
	}

	/**
	 * Convert a video resource into what we store in post meta.
	 *
	 * @param array $v    Video resource.
	 * @param int   $rank Position in search results.
	 * @return array
	 */
	public static function shape( array $v, $rank = 0 ) {
		$s = isset( $v['snippet'] ) ? $v['snippet'] : array();
		return array(
			'id'       => (string) $v['id'],
			'title'    => isset( $s['title'] ) ? sanitize_text_field( $s['title'] ) : '',
			'channel'  => isset( $s['channelTitle'] ) ? sanitize_text_field( $s['channelTitle'] ) : '',
			'category' => isset( $s['categoryId'] ) ? (string) $s['categoryId'] : '',
			'views'    => isset( $v['statistics']['viewCount'] ) ? (int) $v['statistics']['viewCount'] : 0,
			'duration' => self::duration_seconds( isset( $v['contentDetails']['duration'] ) ? $v['contentDetails']['duration'] : '' ),
			'rank'     => (int) $rank,
		);
	}

	/**
	 * Topic profile from the dominant YouTube category of the top results.
	 *
	 * @param array $pool Videos keyed by ID.
	 * @return string gaming, music, film or general.
	 */
	public static function profile( array $pool ) {
		$counts = array();
		foreach ( array_slice( $pool, 0, 10 ) as $v ) {
			$counts[ $v['category'] ] = isset( $counts[ $v['category'] ] ) ? $counts[ $v['category'] ] + 1 : 1;
		}
		if ( empty( $counts ) ) {
			self::$dominant = '';
			return 'general';
		}
		arsort( $counts );
		$top            = (string) key( $counts );
		self::$dominant = $top;
		$map = array(
			'20' => 'gaming',
			'10' => 'music',
			'1'  => 'film',
			'30' => 'film',
			'44' => 'film',
		);
		return isset( $map[ $top ] ) ? $map[ $top ] : 'general';
	}

	/**
	 * Title words that mark the official video for a profile.
	 *
	 * @param string $profile Profile.
	 * @return string[] All words must appear.
	 */
	private static function official_words( $profile ) {
		switch ( $profile ) {
			case 'gaming':
			case 'film':
				// Studios rarely write "official"; the real trailer is the most-viewed one.
				return array( 'trailer' );
			default:
				return array( 'official' );
		}
	}

	/**
	 * Extra search words to find the official video.
	 *
	 * @param string $profile Profile.
	 * @return string
	 */
	private static function official_query( $profile ) {
		return 'music' === $profile ? 'official video' : 'official trailer';
	}

	/**
	 * Most-viewed relevant video, optionally requiring words in the title.
	 *
	 * @param array    $pool     Videos.
	 * @param string   $keywords Search terms.
	 * @param string[] $exclude  IDs to skip.
	 * @param string[] $require  Words that must be in the title.
	 * @return array|null
	 */
	private static function best( array $pool, $keywords, array $exclude, array $require ) {
		$best = null;
		foreach ( $pool as $id => $v ) {
			if ( in_array( $id, $exclude, true ) || ! self::on_topic( $v, $keywords ) ) {
				continue;
			}
			$title = strtolower( $v['title'] );
			foreach ( $require as $word ) {
				if ( false === strpos( $title, $word ) ) {
					continue 2;
				}
			}
			if ( null === $best || $v['views'] > $best['views'] ) {
				$best = $v;
			}
		}
		return $best;
	}

	/**
	 * Highest-ranked relevant video (search order).
	 *
	 * @param array    $pool     Videos.
	 * @param string   $keywords Search terms.
	 * @param string[] $exclude  IDs to skip.
	 * @return array|null
	 */
	private static function first_relevant( array $pool, $keywords, array $exclude ) {
		foreach ( $pool as $id => $v ) {
			if ( ! in_array( $id, $exclude, true ) && self::on_topic( $v, $keywords ) ) {
				return $v;
			}
		}
		return null;
	}

	/**
	 * On topic: the title matches the keywords, or YouTube ranked it in its top five
	 * and it is in the same YouTube category as most results. The second case covers
	 * other names ("Grand Theft Auto VI" for "GTA 6") without letting a viral video
	 * from another topic slip in.
	 *
	 * @param array  $v        Stored video.
	 * @param string $keywords Search terms.
	 * @return bool
	 */
	private static function on_topic( array $v, $keywords ) {
		if ( self::relevant( $v['title'], $keywords ) ) {
			return true;
		}
		return isset( $v['rank'] ) && (int) $v['rank'] < 5 && '' !== self::$dominant && self::$dominant === $v['category'];
	}

	/**
	 * At least half the keywords (and at least one) appear in the video title.
	 *
	 * @param string $title    Video title.
	 * @param string $keywords Search terms.
	 * @return bool
	 */
	public static function relevant( $title, $keywords ) {
		$title = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $title, 'UTF-8' ) : strtolower( (string) $title );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', strtolower( (string) $keywords ), -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $words ) ) {
			return false;
		}
		$hits = 0;
		foreach ( $words as $w ) {
			if ( preg_match( '/(^|[^\p{L}\p{N}])' . preg_quote( $w, '/' ) . '($|[^\p{L}\p{N}])/u', $title ) ) {
				++$hits;
			}
		}
		return $hits >= max( 1, (int) ceil( count( $words ) / 2 ) );
	}

	/**
	 * ISO 8601 duration (PT1H2M3S) to seconds.
	 *
	 * @param string $iso Duration.
	 * @return int
	 */
	public static function duration_seconds( $iso ) {
		if ( ! preg_match( '/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', (string) $iso, $m ) ) {
			return 0;
		}
		$m = array_pad( $m, 5, 0 );
		return (int) $m[1] * 86400 + (int) $m[2] * 3600 + (int) $m[3] * 60 + (int) $m[4];
	}
}
