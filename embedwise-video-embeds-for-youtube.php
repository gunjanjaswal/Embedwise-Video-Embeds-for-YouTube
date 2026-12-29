<?php
/**
 * Plugin Name:       Embedwise Video Embeds for YouTube
 * Plugin URI:        https://github.com/gunjanjaswal/Embedwise-Video-Embeds-for-YouTube
 * Description:       Finds relevant, safe YouTube videos for each post from its title and text and places them evenly through the article. Bulk add or remove, category targeting and daily checks for removed videos.
 * Version:           1.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Gunjan Jaswal
 * Author URI:        https://www.gunjanjaswal.me
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       embedwise-video-embeds-for-youtube
 *
 * @package AEVF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AEVF_VERSION', '1.2.0' );
define( 'AEVF_FILE', __FILE__ );
define( 'AEVF_DIR', plugin_dir_path( __FILE__ ) );
define( 'AEVF_URL', plugin_dir_url( __FILE__ ) );

require_once AEVF_DIR . 'includes/class-aevf-settings.php';
require_once AEVF_DIR . 'includes/class-aevf-youtube.php';
require_once AEVF_DIR . 'includes/class-aevf-topic.php';
require_once AEVF_DIR . 'includes/class-aevf-picker.php';
require_once AEVF_DIR . 'includes/class-aevf-inserter.php';
require_once AEVF_DIR . 'includes/class-aevf-processor.php';
require_once AEVF_DIR . 'includes/class-aevf-admin.php';

AEVF_Inserter::init();
AEVF_Processor::init();
if ( is_admin() ) {
	AEVF_Admin::init();
}

register_activation_hook( __FILE__, array( 'AEVF_Processor', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AEVF_Processor', 'deactivate' ) );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=aevf' ) ) . '">' . esc_html__( 'Settings', 'embedwise-video-embeds-for-youtube' ) . '</a>'
		);
		return $links;
	}
);
