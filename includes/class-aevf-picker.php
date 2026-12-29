<?php
/**
 * Picks videos for a post: search for its topic, keep the videos that fit, then
 * one "official" slot followed by the best matches.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Picker {

	/**
	 * International news channels in English, by channel ID so lookalikes do not pass.
	 *
	 * @var string[]
	 */
	private static $news_channels = array(
		'UC16niRr50-MSBwiO3YDb3RA', // BBC News.
		'UCQXHTFnQYFTqN0MqmNh9EIA', // BBC World Service.
		'UChqUTb7kYRX8-EiaN3XFrSQ', // Reuters.
		'UC52X5wxOL_s5yw0dQk7NtgA', // Associated Press.
		'UCupvZG-5ko_eiXAupbDfxWw', // CNN.
		'UCvJJ_dzjViJCoLf5uKUTwoA', // CNBC.
		'UCrp_UI8XtuYfpiqluWLD7Lw', // CNBC Television.
		'UCNye-wNBqNL5ZzHSJj3l8Bg', // Al Jazeera English.
		'UCknLrEdhRCp1aegoMqRaCZg', // DW News.
		'UCW39zufHfsuGgpLviKh297Q', // DW Documentary.
		'UCQfwfsi5VrQ8yKZ-UWmAEFg', // FRANCE 24 English.
		'UCSrZ3UV4jOidv8ppoVuvW9Q', // Euronews.
		'UCoMdktPbSTixAyNGwb-UYkQ', // Sky News.
		'UCTrQ7HXWRRxr7OsOtodr2_w', // Channel 4 News.
		'UCFQgi22Ht00CpaOQLtvZx2A', // ITV News.
		'UCIRYBXDze5krPDzAEOxFGVA', // Guardian News.
		'UCHpw8xwDNhU9gdohEcJu4aA', // The Guardian.
		'UCshwRhftzkiov5wKR7M_LsQ', // The Independent.
		'UC0p5jTq6Xx_DosDFxVXnWaQ', // The Economist.
		'UCoUxsWakJucWg46KW5RsvPw', // Financial Times.
		'UCIALMKvObZNtJ6AmdCLP7Lg', // Bloomberg Television.
		'UCUMZ7gohGI9HcU9VNsr2FJQ', // Bloomberg Originals.
		'UCeY0bbntWzzVIaj2z3QigXg', // NBC News.
		'UCBi2mrWuNuyYy4gbM6fU18Q', // ABC News (US).
		'UC8p1vwvWtl6T73JiExfWs1g', // CBS News.
		'UCsN32BtMd0IoByjJRNF12cw', // 60 Minutes.
		'UC6ZFN9Tx6xh-skXCuRHCDpQ', // PBS NewsHour.
		'UCJnS2EsPfv46u1JR8cnD0NA', // NPR.
		'UCHd62-u_v4DvJ8TCFtpi4GA', // Washington Post.
		'UCK7tptUDHh-RYDsdxO1-5QQ', // The Wall Street Journal.
		'UCqnbDFdCpuN8CMEg0VuEBqA', // The New York Times.
		'UC8Su5vZCXWRag13H53zWVwA', // TIME.
		'UCmh7afBz-uWwOSSNTqUBAhg', // Forbes.
		'UCcyq283he07B7_KUX07mmtA', // Business Insider.
		'UCLXo7UDZvByw2ixzpQCufnA', // Vox.
		'UCuFFtHWoLl5fauMMD5Ww2jA', // CBC News.
		'UChLtXXpo4Ge1ReTEboVvTDg', // Global News.
		'UCVgO39Bk5sMo66-6o6Spn6Q', // ABC News (Australia).
		'UC83jt4dlz1Gjl58fzQrrKZg', // CNA.
		'UC_Lnb8ZHqqgLbp-7hltuT9w', // CNA Insider.
		'UCSPEjw8F2nQDtmUKPFNF7_A', // NHK WORLD-JAPAN.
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
	 * What to search for and match against. Keywords typed for the post or an SEO
	 * focus keyword win over the title.
	 *
	 * @param int|WP_Post $post Post.
	 * @return array Topic from AEVF_Topic::build(), plus query.
	 */
	public static function topic_for( $post ) {
		$post   = get_post( $post );
		$custom = trim( (string) get_post_meta( $post->ID, '_aevf_keywords', true ) );
		foreach ( array( '_yoast_wpseo_focuskw', 'rank_math_focus_keyword' ) as $key ) {
			if ( '' === $custom ) {
				$focus  = explode( ',', (string) get_post_meta( $post->ID, $key, true ) );
				$custom = trim( $focus[0] );
			}
		}
		if ( '' !== $custom ) {
			return array( 'query' => $custom ) + AEVF_Topic::build( $custom, '', '', true );
		}
		return self::title_topic( $post );
	}

	/**
	 * Topic taken from the title and content alone.
	 *
	 * @param WP_Post $post Post.
	 * @return array Topic from AEVF_Topic::build(), plus query and broad (a shorter query).
	 */
	public static function title_topic( $post ) {
		$tags  = wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) );
		$topic = AEVF_Topic::build( $post->post_title, $post->post_content, is_array( $tags ) ? implode( ' ', $tags ) : '' );
		return array(
			'query' => AEVF_Topic::query( $topic ),
			'broad' => AEVF_Topic::query( $topic, 1 ),
		) + $topic;
	}

	/**
	 * Choose videos for a post.
	 *
	 * @param array    $topic   Result of topic_for().
	 * @param int      $count   How many to pick.
	 * @param string[] $exclude Video IDs already in the post.
	 * @return array|WP_Error Picked videos (stored shape), may be fewer than $count.
	 */
	public static function pick( array $topic, $count, array $exclude = array() ) {
		if ( '' === $topic['query'] || $count < 1 ) {
			return array();
		}

		$pool = self::fetch_pool( $topic['query'], $topic );
		if ( ! $pool && isset( $topic['broad'] ) && $topic['broad'] !== $topic['query'] ) {
			$pool = self::fetch_pool( $topic['broad'], $topic ); // Nothing fits: ask for the main word only.
		}
		if ( is_wp_error( $pool ) || ! $pool ) {
			return $pool;
		}
		$profile = self::profile( $pool );
		$picked  = array();

		// Slot 1: the official video (trailer or music video), when the post is about one.
		$official = self::official( $pool, $exclude, $profile );
		if ( ! $official && 'general' !== $profile ) {
			$more = self::fetch_pool( $topic['query'] . ' ' . self::official_query( $profile ), $topic );
			if ( ! is_wp_error( $more ) ) {
				$pool    += $more;
				$official = self::official( $more, $exclude, $profile );
			}
		}
		if ( $official ) {
			$picked[ $official['id'] ] = $official;
		}

		// For games, fill up with gameplay from popular creators.
		if ( count( $picked ) < $count && 'gaming' === $profile ) {
			$gameplay = self::fetch_pool( $topic['query'] . ' gameplay', $topic );
			if ( ! is_wp_error( $gameplay ) ) {
				$picked = self::fill( $picked, $gameplay, $count, $exclude );
			}
		}
		return array_values( self::fill( $picked, $pool, $count, $exclude ) );
	}

	/**
	 * Search, then load details and keep only safe, embeddable videos that fit the topic.
	 *
	 * @param string $query Search terms.
	 * @param array  $topic Topic.
	 * @return array|WP_Error Videos (stored shape) keyed by ID, in relevance order.
	 */
	private static function fetch_pool( $query, array $topic ) {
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
		foreach ( $ids as $id ) {
			if ( isset( $details[ $id ] ) && self::is_usable( $details[ $id ] ) && self::fits( $details[ $id ], $topic ) ) {
				$pool[ $id ] = self::shape( $details[ $id ], $topic );
			}
		}
		return $pool;
	}

	/**
	 * How well a video resource matches a topic.
	 *
	 * @param array $v     Video resource.
	 * @param array $topic Topic.
	 * @return float
	 */
	private static function score( array $v, array $topic ) {
		$s = isset( $v['snippet'] ) ? $v['snippet'] : array();
		return AEVF_Topic::score(
			$topic,
			isset( $s['title'] ) ? $s['title'] : '',
			( isset( $s['description'] ) ? substr( (string) $s['description'], 0, 600 ) : '' ) . ' ' . implode( ' ', isset( $s['tags'] ) ? (array) $s['tags'] : array() )
		);
	}

	/**
	 * Whether a video is about the topic.
	 *
	 * @param array $v     Video resource.
	 * @param array $topic Topic.
	 * @return bool
	 */
	public static function fits( array $v, array $topic ) {
		return self::score( $v, $topic ) >= AEVF_Topic::MIN_SCORE;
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
			return false; // Skips very short clips and very long streams.
		}

		$text = strtolower(
			( isset( $snippet['title'] ) ? $snippet['title'] : '' ) . ' ' .
			( isset( $snippet['description'] ) ? substr( (string) $snippet['description'], 0, 500 ) : '' ) . ' ' .
			implode( ' ', isset( $snippet['tags'] ) ? (array) $snippet['tags'] : array() )
		);
		if ( $seconds <= 3 * MINUTE_IN_SECONDS && preg_match( '/#[a-z]*shorts?\b/', $text ) ) {
			return false; // Shorts can run for up to three minutes.
		}
		if ( AEVF_Settings::get( 'intl_news' ) && ! self::is_allowed_news( $snippet ) ) {
			return false;
		}
		foreach ( self::blocked_terms() as $term ) {
			if ( '' !== $term && preg_match( '/(^|[^a-z0-9])' . preg_quote( $term, '/' ) . '($|[^a-z0-9])/', $text ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * For sites that only want international news in English: false for a news video
	 * from any other channel. Videos that are not news always pass.
	 *
	 * @param array $snippet Video snippet.
	 * @return bool
	 */
	private static function is_allowed_news( array $snippet ) {
		$channel = isset( $snippet['channelTitle'] ) ? $snippet['channelTitle'] : '';
		$is_news = isset( $snippet['categoryId'] ) && '25' === (string) $snippet['categoryId'];
		if ( ! $is_news && ! preg_match( '/news|khabar|samachar|aaj ?tak/i', $channel ) ) {
			return true;
		}
		$audio = isset( $snippet['defaultAudioLanguage'] ) ? strtolower( $snippet['defaultAudioLanguage'] ) : 'en';
		/**
		 * Filters the channels that may be used for news when only international news in English is allowed.
		 *
		 * @param string[] $channels YouTube channel IDs.
		 */
		$allowed = (array) apply_filters( 'aevf_news_channels', self::$news_channels );
		return 0 === strpos( $audio, 'en' ) && isset( $snippet['channelId'] ) && in_array( $snippet['channelId'], $allowed, true );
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
	 * @param array $v     Video resource.
	 * @param array $topic Topic the video was matched against.
	 * @return array
	 */
	public static function shape( array $v, array $topic ) {
		$s = isset( $v['snippet'] ) ? $v['snippet'] : array();
		return array(
			'id'       => (string) $v['id'],
			'title'    => isset( $s['title'] ) ? sanitize_text_field( $s['title'] ) : '',
			'channel'  => isset( $s['channelTitle'] ) ? sanitize_text_field( $s['channelTitle'] ) : '',
			'category' => isset( $s['categoryId'] ) ? (string) $s['categoryId'] : '',
			'views'    => isset( $v['statistics']['viewCount'] ) ? (int) $v['statistics']['viewCount'] : 0,
			'duration' => self::duration_seconds( isset( $v['contentDetails']['duration'] ) ? $v['contentDetails']['duration'] : '' ),
			'score'    => round( self::score( $v, $topic ), 2 ),
			'thumb'    => isset( $s['thumbnails']['standard'] ) ? 'sddefault' : 'hqdefault',
		);
	}

	/**
	 * Kind of topic, from the most common YouTube category of the best matches.
	 *
	 * @param array $pool Videos keyed by ID.
	 * @return string gaming, music, film or general.
	 */
	public static function profile( array $pool ) {
		$counts = array();
		foreach ( array_slice( $pool, 0, 10 ) as $v ) {
			$counts[ $v['category'] ] = isset( $counts[ $v['category'] ] ) ? $counts[ $v['category'] ] + 1 : 1;
		}
		arsort( $counts );
		$top = (string) key( $counts );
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
	 * Extra search words to find the official video.
	 *
	 * @param string $profile Profile.
	 * @return string
	 */
	private static function official_query( $profile ) {
		return 'music' === $profile ? 'official video' : 'official trailer';
	}

	/**
	 * The official video: the most-watched match with "trailer" (games, films) or
	 * "official" in its title. Studios rarely write "official" on a trailer.
	 *
	 * @param array    $pool    Videos.
	 * @param string[] $exclude IDs to skip.
	 * @param string   $profile Profile.
	 * @return array|null
	 */
	private static function official( array $pool, array $exclude, $profile ) {
		$word = in_array( $profile, array( 'gaming', 'film' ), true ) ? 'trailer' : 'official';
		$best = null;
		foreach ( $pool as $id => $v ) {
			if ( false !== stripos( $v['title'], $word ) && ! in_array( $id, $exclude, true ) && ( null === $best || $v['views'] > $best['views'] ) ) {
				$best = $v;
			}
		}
		return $best;
	}

	/**
	 * Add the best remaining videos until there are enough. How well a video fits
	 * counts most; views decide between videos that fit about equally well. Videos
	 * that fit much worse than the best one are left out, even if that means fewer.
	 *
	 * @param array    $picked  Videos picked so far, keyed by ID.
	 * @param array    $pool    Videos to choose from.
	 * @param int      $count   How many are wanted in total.
	 * @param string[] $exclude IDs to skip.
	 * @return array
	 */
	private static function fill( array $picked, array $pool, $count, array $exclude ) {
		$least = 0.75 * max( array_merge( array( 0 ), wp_list_pluck( $pool, 'score' ) ) );
		$pool  = array_filter(
			array_diff_key( $pool, $picked, array_flip( $exclude ) ),
			function ( $v ) use ( $least ) {
				return $v['score'] >= $least;
			}
		);
		uasort(
			$pool,
			function ( $a, $b ) {
				return $b['score'] + log10( 1 + $b['views'] ) / 25 <=> $a['score'] + log10( 1 + $a['views'] ) / 25;
			}
		);
		return $picked + array_slice( $pool, 0, max( 0, $count - count( $picked ) ), true );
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
