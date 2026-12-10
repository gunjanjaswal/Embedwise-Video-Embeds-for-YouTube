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
			'api_key'         => '',
			'videos_per_post' => 2,
			'words_per_video' => 300,
			'categories'      => array(),
			'auto_new'        => 1,
			'lite_player'     => 1,
			'show_caption'    => 1,
			'daily_budget'    => 9000,
			'new_reserve'     => 1500,
			'blocked_words'   => '',
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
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
		$out['daily_budget']    = min( 1000000, max( 200, absint( isset( $in['daily_budget'] ) ? $in['daily_budget'] : 9000 ) ) );
		$out['new_reserve']     = min( $out['daily_budget'], absint( isset( $in['new_reserve'] ) ? $in['new_reserve'] : 1500 ) );
		$out['blocked_words']   = isset( $in['blocked_words'] ) ? sanitize_textarea_field( $in['blocked_words'] ) : '';

		return $out;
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
