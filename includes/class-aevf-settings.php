<?php
/**
 * Settings storage and sanitizing.
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AEVF_Settings {

	const OPTION = 'aevf_settings';

	/**
	 * Defaults for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_key'          => '',
			'videos_per_post'  => 2,
			'words_per_video'  => 300,
			'categories'       => array(),
			'auto_new'         => 1,
			'lite_player'      => 1,
			'show_caption'     => 1,
			'daily_searches'   => 100,
			'reserve_searches' => 15,
			'blocked_words'    => '',
			'intl_news'        => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		// Version 1.0.0 stored quota units, 100 per search. 9,000 was its default.
		if ( isset( $saved['daily_budget'] ) && ! isset( $saved['daily_searches'] ) ) {
			$units                     = (int) $saved['daily_budget'];
			$saved['daily_searches']   = 9000 === $units ? 100 : max( 1, (int) floor( $units / 100 ) );
			$saved['reserve_searches'] = isset( $saved['new_reserve'] ) ? (int) floor( $saved['new_reserve'] / 100 ) : 15;
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize the settings form.
	 *
	 * @param mixed $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in    = is_array( $in ) ? $in : array();
		$saved = self::all();
		$out   = array();

		// The saved key is never printed into the form, so a blank field keeps it.
		$key            = isset( $in['api_key'] ) ? trim( sanitize_text_field( $in['api_key'] ) ) : '';
		$out['api_key'] = '' !== $key ? $key : (string) $saved['api_key'];
		if ( ! empty( $in['clear_api_key'] ) ) {
			$out['api_key'] = '';
		}

		$out['videos_per_post'] = min( 5, max( 1, absint( isset( $in['videos_per_post'] ) ? $in['videos_per_post'] : 2 ) ) );
		$out['words_per_video'] = min( 2000, max( 100, absint( isset( $in['words_per_video'] ) ? $in['words_per_video'] : 300 ) ) );
		$out['categories']      = array_values( array_filter( array_map( 'absint', isset( $in['categories'] ) ? (array) $in['categories'] : array() ) ) );
		$out['auto_new']        = empty( $in['auto_new'] ) ? 0 : 1;
		$out['lite_player']     = empty( $in['lite_player'] ) ? 0 : 1;
		$out['show_caption']    = empty( $in['show_caption'] ) ? 0 : 1;
		$out['daily_searches']   = min( 100000, max( 1, absint( isset( $in['daily_searches'] ) ? $in['daily_searches'] : 100 ) ) );
		$out['reserve_searches'] = min( $out['daily_searches'] - 1, absint( isset( $in['reserve_searches'] ) ? $in['reserve_searches'] : 15 ) );
		$out['blocked_words']   = isset( $in['blocked_words'] ) ? sanitize_textarea_field( $in['blocked_words'] ) : '';
		$out['intl_news']       = empty( $in['intl_news'] ) ? 0 : 1;

		return $out;
	}

	/**
	 * Videos for one post: the number chosen in a bulk run, or the general setting.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public static function videos_for( $post_id ) {
		$own = (int) get_post_meta( $post_id, '_aevf_per', true );
		return $own > 0 ? min( 5, $own ) : (int) self::get( 'videos_per_post' );
	}

	/**
	 * Whether a post is in scope: published post, allowed category, not switched off.
	 *
	 * @param int|WP_Post $post Post.
	 * @return bool
	 */
	public static function post_in_scope( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}
		if ( get_post_meta( $post->ID, '_aevf_disabled', true ) ) {
			return false;
		}
		$cats = (array) self::get( 'categories' );
		if ( ! empty( $cats ) && ! has_category( $cats, $post ) ) {
			return false;
		}
		return true;
	}
}
