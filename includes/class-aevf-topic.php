<?php
/**
 * Works out what a post is about, and how well a video fits it.
 *
 * Every word of the title gets a weight: more when the article keeps using it,
 * less when it turns up in many of the site's other titles. On a site about
 * phones "phone" says little about one post, while "foldable" says a lot.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Topic {

	const COMMON_KEY = 'aevf_common_words';
	const MIN_SCORE  = 0.5;
	const COMMON     = 0.05; // In more than 1 of 20 titles: context, not the subject.

	/**
	 * Words that never say what a post is about.
	 *
	 * @var string[]
	 */
	private static $stop = array(
		'a', 'an', 'the', 'and', 'or', 'but', 'of', 'to', 'in', 'on', 'at', 'for', 'with', 'from', 'by', 'about', 'into', 'over', 'as', 'up', 'out', 'off',
		'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'it', 'its', 'this', 'that', 'these', 'those', 'you', 'your', 'we', 'our', 'us', 'i', 'my', 'me',
		'he', 'she', 'his', 'her', 'they', 'them', 'their', 'one', 'two', 'if', 'then', 'than', 'too', 'also', 'not', 'no', 'yes', 'only', 'between', 'after', 'before', 'beyond', 'behind', 'under', 'through', 'while', 'without', 'vs', 'via', 'per',
		'what', 'why', 'how', 'when', 'where', 'who', 'which', 'whose', 'here', 'there', 'everything', 'anything', 'something', 'nothing', 'know', 'need', 'all', 'just', 'so', 'even', 'still', 'ever', 'never', 'now', 'may', 'might', 'must', 'much', 'many', 'some', 'any', 'every', 'each', 'other', 'another', 'same', 'such', 'own', 'again', 'rather', 'themselves', 'itself', 'yourself', 'myself',
		'do', 'does', 'did', 'done', 'doing', 'can', 'will', 'should', 'could', 'would', 'get', 'gets', 'getting', 'got', 'has', 'have', 'had', 'having', 'more', 'most', 'less', 'very', 'really', 'actually', 'quite', 'don', 'doesn', 'didn', 'isn', 'aren', 'wasn', 'won', 'can', 'couldn', 'hasn', 'haven', 'll', 've', 're', 's', 't', 'd', 'm',
		'make', 'makes', 'making', 'made', 'take', 'takes', 'taking', 'go', 'goes', 'going', 'come', 'comes', 'coming', 'give', 'gives', 'keep', 'keeps', 'let', 'use', 'uses', 'using', 'used', 'want', 'wants', 'look', 'looks', 'looking', 'say', 'says', 'see', 'seen', 'think', 'mean', 'means', 'like',
		'become', 'becomes', 'becoming', 'change', 'changes', 'changing', 'changed', 'turn', 'turns', 'turning', 'bring', 'brings', 'find', 'finds', 'finding', 'found', 'discover', 'discovers', 'reveal', 'reveals', 'learn', 'show', 'shows', 'rise', 'rising', 'grow', 'growing', 'move', 'moves', 'moving', 'start', 'starts', 'matter', 'matters', 'expect', 'ready', 'real', 'big', 'bigger', 'biggest', 'good', 'better', 'great', 'long', 'high', 'full', 'free',
		'best', 'top', 'new', 'latest', 'next', 'last', 'first', 'ultimate', 'complete', 'guide', 'review', 'explained', 'report', 'exclusive', 'official', 'video', 'thing', 'things', 'way', 'ways', 'tip', 'tips', 'fact', 'facts', 'reason', 'reasons', 'story', 'trend', 'trends', 'part', 'today', 'year', 'years', 'day', 'days', 'time', 'world', 'people', 'viral',
	);

	/**
	 * What a post is about.
	 *
	 * @param string $title   Post title, or the search keywords typed for the post.
	 * @param string $content Post content.
	 * @param string $tags    Names of the post's tags. Title words that are also tags count more.
	 * @param bool   $custom  The author typed these keywords, so all of them count.
	 * @return array subject (term => weight, heaviest first), context (terms), words (term => word as written), pairs (words used together), year, latin.
	 */
	public static function build( $title, $content = '', $tags = '', $custom = false ) {
		$title   = wp_strip_all_tags( (string) $title );
		$plain   = wp_strip_all_tags( strip_shortcodes( (string) $content ) );
		$text    = self::terms( $plain );
		$body    = array_count_values( $text );
		$text    = ' ' . implode( ' ', $text ) . ' ';
		$last    = '';
		$short   = preg_replace( '/(\p{L})[\p{L}\p{N}]*[^\p{L}\p{N}]*/u', '$1', implode( ' ', self::words( get_bloginfo( 'name' ) ) ) ); // "bbc": the site's own initials.
		$pairs   = array();
		$tags    = array_flip( self::terms( $tags ) );
		$common  = $custom ? array() : self::common();
		$subject = array();
		$context = array();
		$words   = array();

		foreach ( self::words( $title ) as $word ) {
			$term = self::stem( $word );
			if ( $last && substr_count( $text, " $last $term " ) > 2 ) {
				$pairs[ $last ] = $term; // "social media", "side hustle": the article keeps using both together.
				$pairs         += array( $term => $last );
			}
			$last = $term;
			if ( isset( $words[ $term ] ) || preg_match( '/^\d+$/', $word ) || $word === $short || in_array( $word, self::$stop, true ) ) {
				continue;
			}
			$words[ $term ] = $word;
			if ( isset( $common[ $term ] ) && $common[ $term ] > self::COMMON ) {
				$context[] = $term;
			} else {
				$times            = isset( $body[ $term ] ) ? $body[ $term ] : 0;
				$subject[ $term ] = $custom || ! $body ? 1 : 0.4 + min( 1.6, log( 1 + $times, 2 ) * 0.4 );
				$subject[ $term ] *= isset( $tags[ $term ] ) ? 1.25 : 1;
				$subject[ $term ] *= ! $custom && self::is_name( $word, $plain ) ? 1.7 : 1;
			}
		}
		if ( ! $subject ) {
			// Only everyday words: use them all, they are the best there is.
			foreach ( $context ? array_intersect_key( $words, array_flip( $context ) ) : self::words( $title ) as $word ) {
				$subject[ self::stem( $word ) ] = 1;
				$words[ self::stem( $word ) ]   = $word;
			}
			$context = array();
		}
		arsort( $subject );
		return array(
			'subject' => $subject,
			'context' => $context,
			'words'   => $words,
			'pairs'   => $pairs,
			'year'    => self::years( $title ) ? self::years( $title )[0] : '',
			'latin'   => ! self::other_script( $title ),
		);
	}

	/**
	 * Search words for a topic: the heaviest title words and one word of context, in the order they were written, and the year.
	 *
	 * @param array $topic Result of build().
	 * @param int   $count How many subject words to use.
	 * @return string
	 */
	public static function query( array $topic, $count = 4 ) {
		$keep = array_slice( $topic['subject'], 0, $count, true );
		$main = key( $keep );
		if ( isset( $topic['pairs'][ $main ] ) ) {
			$keep[ $topic['pairs'][ $main ] ] = 1;
		}
		if ( $topic['context'] ) {
			$keep[ $topic['context'][0] ] = 1;
		}
		return trim( implode( ' ', array_intersect_key( $topic['words'], $keep ) ) . ' ' . $topic['year'] );
	}

	/**
	 * Whether the article treats a word as a name (a brand, game or product): it uses
	 * it several times and always with a capital letter.
	 *
	 * @param string $word Word in lower case.
	 * @param string $text Article text.
	 * @return bool
	 */
	private static function is_name( $word, $text ) {
		$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( strtok( $word, ' ' ), '/' ) . '(?![\p{L}\p{N}])/u';
		return preg_match_all( $pattern . 'i', $text ) > 2 && ! preg_match( $pattern, $text );
	}

	/**
	 * Years named in a title.
	 *
	 * @param string $title Title.
	 * @return string[]
	 */
	private static function years( $title ) {
		preg_match_all( '/(?<![\d,.])(?:19|20)\d\d(?![\d,])/', $title, $m );
		return $m[0];
	}

	/**
	 * How well a video fits, from 0 to about 1.
	 *
	 * The title has to carry the subject: two of its words, one that is most of it, or a main
	 * one with some context. The description and tags only add to that, because uploaders fill them with popular words.
	 *
	 * @param array  $topic Result of build().
	 * @param string $title Video title.
	 * @param string $extra Video description and tags.
	 * @return float
	 */
	public static function score( array $topic, $title, $extra = '' ) {
		if ( $topic['latin'] && self::other_script( $title ) ) {
			return 0;
		}
		$years = self::years( $title );
		if ( '' !== $topic['year'] && $years && ! in_array( $topic['year'], $years, true ) ) {
			return 0; // "Best phones of 2023" in a post about 2026.
		}
		$subject = array_slice( $topic['subject'], 0, 4, true );
		$total   = array_sum( $subject );
		$in      = array_flip( self::terms( $title ) );
		$also    = array_flip( self::terms( $extra ) );
		$main    = array_map( 'strval', array_keys( array_filter( $subject, function ( $w ) use ( $subject ) {
			return $w >= 0.75 * max( $subject );
		} ) ) );
		$score   = 0;
		$hits    = array();
		$backed  = 0;
		foreach ( $topic['subject'] as $term => $w ) {
			$term = (string) $term;
			if ( isset( $in[ $term ] ) || self::initials( $term, $title ) ) {
				$hits[] = $term;
				$score += isset( $subject[ $term ] ) ? $w : $w / 2;
			} elseif ( isset( $subject[ $term ], $also[ $term ] ) ) {
				++$backed;
				$score += $w * 0.35;
			}
		}
		if ( ! $hits || ! $total ) {
			return 0;
		}
		$score  /= $total;
		$context = array_intersect_key( array_flip( $topic['context'] ), $in );
		if ( array_intersect( $main, $hits ) && ( $context || $backed > 1 ) ) {
			$score = max( $score, self::MIN_SCORE + $score / 5 );
		} elseif ( count( $hits ) < 2 && $topic['subject'][ $hits[0] ] / $total < 0.5 ) {
			return 0;
		}
		$score += $context ? 0.1 : 0;
		return $score;
	}

	/**
	 * Whether a title spells a short name out: "Grand Theft Auto VI" for "GTA 6".
	 *
	 * @param string $term  Term.
	 * @param string $title Video title.
	 * @return bool
	 */
	private static function initials( $term, $title ) {
		if ( ! preg_match( '/^([a-z]{3,5})(\d?)$/', $term, $m ) ) {
			return false;
		}
		$roman   = array( '', 'i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix' );
		$pattern = '/(?<![a-z])' . implode( '[a-z]+[^a-z]+', str_split( $m[1] ) ) . '[a-z]+' . ( '' === $m[2] ? '' : '[^a-z0-9]+(' . $m[2] . '|' . $roman[ (int) $m[2] ] . ')' ) . '(?![a-z0-9])/i';
		return (bool) preg_match( $pattern, $title );
	}

	/**
	 * Share of the site's recent titles each word appears in, for words in several of them.
	 *
	 * @return array term => share (0-1).
	 */
	private static function common() {
		$common = get_transient( self::COMMON_KEY );
		if ( is_array( $common ) ) {
			return $common;
		}
		$ids = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'numberposts' => 300,
				'fields'      => 'ids',
			)
		);
		$common = array();
		if ( count( $ids ) >= 20 ) {
			$seen = array();
			foreach ( $ids as $id ) {
				$seen = array_merge( $seen, array_unique( self::terms( get_post_field( 'post_title', $id ) ) ) );
			}
			foreach ( array_count_values( $seen ) as $term => $n ) {
				if ( $n > 2 ) {
					$common[ $term ] = $n / count( $ids );
				}
			}
		}
		set_transient( self::COMMON_KEY, $common, DAY_IN_SECONDS );
		return $common;
	}

	/**
	 * Words of a text in lower case, without possessive endings.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = preg_replace( "/[\x{2019}']s\b/u", '', $text );
		// "gen z", "gta 6" and "iphone 17" are one word each.
		$text = preg_replace_callback(
			'/([\p{L}\p{N}]*\p{L}[\p{L}\p{N}]*)[ -]([xyz]|\d{1,2})(?![\p{L}\p{N}])/u',
			function ( $m ) {
				return in_array( $m[1], self::$stop, true ) ? $m[0] : $m[1] . '_' . $m[2];
			},
			(string) $text
		);
		$text = preg_replace( '/\bgen(eration)?[ -](alpha|beta)\b/', 'gen_$2', (string) $text );
		return str_replace( '_', ' ', (array) preg_split( '/[^\p{L}\p{M}\p{N}_]+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) );
	}

	/**
	 * Words of a text, shortened so "beauty trends" and "trend" match.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function terms( $text ) {
		return array_map( 'strval', array_map( array( __CLASS__, 'stem' ), self::words( $text ) ) );
	}

	/**
	 * Drop common English endings.
	 *
	 * @param string $word Word.
	 * @return string
	 */
	private static function stem( $word ) {
		$word = str_replace( ' ', '', $word );
		if ( strlen( $word ) > 3 && preg_match( '/^[a-z]+$/', $word ) ) {
			$word = preg_replace( '/(?<=[a-z]{3})(ies|ing|ed|es|s|e|y)$/', '', preg_replace( '/(?<!s)s$/', '', $word ) );
		}
		return $word;
	}

	/**
	 * Whether a good part of a text is written in a non-Latin script.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function other_script( $text ) {
		$all = preg_match_all( '/\p{L}/u', (string) $text );
		return $all && ( $all - preg_match_all( '/\p{Latin}/u', (string) $text ) ) / $all > 0.3;
	}
}
