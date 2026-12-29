<?php
/**
 * Places stored videos inside the post content at display time.
 * Nothing is written into post_content, so removing videos is instant and clean.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Inserter {

	/**
	 * Hook into the content and front-end assets.
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'load_now' ), 10, 2 );
	}

	/**
	 * Register the player assets; they are enqueued only on posts that show videos.
	 */
	public static function register_assets() {
		wp_register_style( 'aevf-front', AEVF_URL . 'assets/css/front.css', array(), AEVF_VERSION );
		wp_register_script( 'aevf-front', AEVF_URL . 'assets/js/front.js', array(), AEVF_VERSION, true );
	}

	/**
	 * Ask speed plugins not to hold the player script back, or the first click does nothing.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function load_now( $tag, $handle ) {
		return 'aevf-front' === $handle ? str_replace( '<script ', '<script data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket ', $tag ) : $tag;
	}

	/**
	 * the_content filter.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		if ( is_admin() || is_feed() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post_id = get_the_ID();
		if ( ! $post_id || ! AEVF_Settings::post_in_scope( $post_id ) ) {
			return $content;
		}
		$videos = get_post_meta( $post_id, '_aevf_videos', true );
		if ( empty( $videos ) || ! is_array( $videos ) ) {
			return $content;
		}

		$html = self::insert( $content, $videos, AEVF_Settings::videos_for( $post_id ), (int) AEVF_Settings::get( 'words_per_video' ) );
		if ( $html !== $content ) {
			wp_enqueue_style( 'aevf-front' );
			if ( AEVF_Settings::get( 'lite_player' ) ) {
				wp_enqueue_script( 'aevf-front' );
			}
		}
		return $html;
	}

	/**
	 * Insert videos evenly between top-level paragraphs.
	 *
	 * Videos already in the content (added by hand) count toward the limit and are never repeated.
	 * Short articles get fewer videos: one per $words_per_video words.
	 *
	 * @param string $content         Rendered content.
	 * @param array  $videos          Stored videos.
	 * @param int    $per_post        Max videos per post (including ones already there).
	 * @param int    $words_per_video Words needed per video.
	 * @return string
	 */
	public static function insert( $content, array $videos, $per_post, $words_per_video ) {
		$existing = self::existing_ids( $content );
		$words    = AEVF_Processor::word_count( $content );
		$by_size  = (int) floor( $words / max( 1, $words_per_video ) );
		$allowed  = min( $per_post, max( 0, $by_size ) ) - count( $existing );

		$queue = array();
		foreach ( $videos as $v ) {
			if ( isset( $v['id'] ) && AEVF_YouTube::valid_id( $v['id'] ) && ! in_array( $v['id'], $existing, true ) && ! isset( $queue[ $v['id'] ] ) ) {
				$queue[ $v['id'] ] = $v;
			}
		}
		$queue = array_slice( array_values( $queue ), 0, max( 0, $allowed ) );
		if ( empty( $queue ) ) {
			return $content;
		}

		$breaks = self::paragraph_breaks( $content );
		$count  = count( $breaks );
		if ( $count < 2 ) {
			return $content; // Too few paragraphs to place a video between them.
		}
		$queue = array_slice( $queue, 0, $count - 1 );
		$n     = count( $queue );

		// Spread evenly: after paragraph round(count * i / (n + 1)), never after the last one.
		$inserts = array();
		$used    = array();
		foreach ( $queue as $i => $video ) {
			$slot = (int) round( $count * ( $i + 1 ) / ( $n + 1 ) ) - 1;
			$slot = min( $count - 2, max( 0, $slot ) );
			while ( isset( $used[ $slot ] ) && $slot < $count - 2 ) {
				++$slot;
			}
			if ( isset( $used[ $slot ] ) ) {
				continue;
			}
			$used[ $slot ]                = true;
			$inserts[ $breaks[ $slot ] ] = self::render( $video );
		}

		krsort( $inserts );
		foreach ( $inserts as $pos => $html ) {
			$content = substr( $content, 0, $pos ) . "\n" . $html . "\n" . substr( $content, $pos );
		}
		return $content;
	}

	/**
	 * Byte offsets just after each top-level </p>, ignoring paragraphs inside
	 * lists, tables, quotes, figures and other containers.
	 *
	 * @param string $content HTML.
	 * @return int[]
	 */
	public static function paragraph_breaks( $content ) {
		$containers = 'blockquote|table|ul|ol|figure|details|pre|aside|nav|form|iframe|video|audio';
		$depth      = 0;
		$breaks     = array();
		if ( ! preg_match_all( '#<(/?)(' . $containers . '|p)\b[^>]*>#i', $content, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return $breaks;
		}
		foreach ( $m as $tag ) {
			$closing = '/' === $tag[1][0];
			$name    = strtolower( $tag[2][0] );
			if ( 'p' === $name ) {
				if ( $closing && 0 === $depth ) {
					$breaks[] = $tag[0][1] + strlen( $tag[0][0] );
				}
				continue;
			}
			$depth = $closing ? max( 0, $depth - 1 ) : $depth + 1;
		}
		return $breaks;
	}

	/**
	 * YouTube video IDs already present in the content (links, embeds, Shorts, nocookie).
	 *
	 * @param string $content HTML.
	 * @return string[]
	 */
	public static function existing_ids( $content ) {
		$pattern = '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^"\'\s<>]*?&(?:amp;)?)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~i';
		preg_match_all( $pattern, (string) $content, $m );
		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * Markup for one video. The lite player shows the thumbnail and loads YouTube on click.
	 *
	 * @param array $video Stored video.
	 * @return string
	 */
	public static function render( array $video ) {
		$id      = $video['id'];
		$title   = isset( $video['title'] ) ? $video['title'] : '';
		$channel = isset( $video['channel'] ) ? $video['channel'] : '';
		$watch   = 'https://www.youtube.com/watch?v=' . rawurlencode( $id );
		$embed   = 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $id ) . '?rel=0';

		if ( AEVF_Settings::get( 'lite_player' ) ) {
			$player = sprintf(
				'<button type="button" class="aevf-lite" data-aevf-id="%1$s" data-aevf-title="%2$s" aria-label="%3$s"><img src="%4$s" alt="" loading="lazy" decoding="async" width="480" height="360"><span class="aevf-play" aria-hidden="true"></span></button><noscript><a href="%5$s">%6$s</a></noscript>',
				esc_attr( $id ),
				esc_attr( $title ),
				/* translators: %s: video title */
				esc_attr( sprintf( __( 'Play video: %s', 'embedwise-video-embeds-for-youtube' ), $title ) ),
				esc_url( 'https://i.ytimg.com/vi/' . rawurlencode( $id ) . '/' . ( isset( $video['thumb'] ) && 'sddefault' === $video['thumb'] ? 'sddefault' : 'hqdefault' ) . '.jpg' ),
				esc_url( $watch ),
				esc_html( $title )
			);
		} else {
			$player = sprintf(
				'<iframe src="%1$s" title="%2$s" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>',
				esc_url( $embed ),
				esc_attr( $title )
			);
		}

		$caption = '';
		if ( AEVF_Settings::get( 'show_caption' ) && '' !== $title ) {
			$caption = '<figcaption><a href="' . esc_url( $watch ) . '" target="_blank" rel="noopener">' . esc_html( $title ) . '</a>' . ( '' !== $channel ? ' <span class="aevf-channel">' . esc_html( $channel ) . '</span>' : '' ) . '</figcaption>';
		}

		return '<figure class="aevf-video"><div class="aevf-frame">' . $player . '</div>' . $caption . '</figure>';
	}
}
