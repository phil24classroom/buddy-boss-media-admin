<?php
/**
 * Plugin Name: BuddyBoss Media Admin
 * Description: Admin tool to view all BuddyBoss media (photos, videos, and documents) uploaded to their respective folders, showing where they are linked and who uploaded them.
 * Version:     1.0.0
 * Author:      Philip Haas
 * Text Domain: bb-media-admin
 * Domain Path: /languages
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 *
 * @package BB_Media_Admin
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 *
 * @since 1.0.0
 */
class BB_Media_Admin {

	/**
	 * Plugin version.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const VERSION = '1.0.0';

	/**
	 * Plugin directory path.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $plugin_dir;

	/**
	 * Plugin directory URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $plugin_url;

	/**
	 * Instance of this class.
	 *
	 * @since 1.0.0
	 * @var BB_Media_Admin
	 */
	private static $instance = null;

	/**
	 * Get instance of this class.
	 *
	 * @since 1.0.0
	 * @return BB_Media_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->plugin_dir = plugin_dir_path( __FILE__ );
		$this->plugin_url = plugin_dir_url( __FILE__ );

		$this->init();
	}

	/**
	 * Initialize the plugin.
	 *
	 * @since 1.0.0
	 */
	private function init() {
		// Load admin functionality immediately if in admin.
		// We'll check for BuddyBoss dependency when the page loads.
		if ( is_admin() ) {
			$this->load_admin();
		}
		
		// Check for BuddyBoss dependency on admin_init.
		add_action( 'admin_init', array( $this, 'check_dependencies' ) );
		
		// Fix SQLite compatibility issues with BuddyBoss queries.
		$this->fix_sqlite_compatibility();
	}

	/**
	 * Check if BuddyBoss plugin is active.
	 *
	 * @since 1.0.0
	 */
	public function check_dependencies() {
		// Don't deactivate - just show a notice.
		// The page will show an error if BuddyBoss isn't available.
		if ( ! class_exists( 'BuddyPress' ) && ! function_exists( 'buddypress' ) ) {
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
		}
	}

	/**
	 * Display dependency notice.
	 *
	 * @since 1.0.0
	 */
	public function dependency_notice() {
		?>
		<div class="notice notice-error">
			<p>
				<?php
				esc_html_e(
					'BuddyBoss Media Admin requires the BuddyBoss Platform plugin to be installed and active.',
					'bb-media-admin'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Load admin functionality.
	 *
	 * @since 1.0.0
	 */
	private function load_admin() {
		require_once $this->plugin_dir . 'includes/class-bb-media-admin.php';
		BB_Media_Admin_Admin::get_instance();
	}

	/**
	 * Fix SQLite compatibility issues with BuddyBoss Platform queries.
	 *
	 * BuddyBoss uses MySQL-specific GROUP_CONCAT syntax that doesn't translate
	 * well to SQLite. This filter fixes those queries at runtime.
	 *
	 * @since 1.0.0
	 */
	private function fix_sqlite_compatibility() {
		add_filter( 'query', array( $this, 'fix_buddyboss_group_concat_query' ), 10, 1 );
	}

	/**
	 * Fix GROUP_CONCAT queries with ORDER BY for SQLite compatibility.
	 *
	 * @param string $query The SQL query.
	 * @return string The modified query.
	 */
	public function fix_buddyboss_group_concat_query( $query ) {
		// Check if this is the problematic BuddyBoss query pattern
		// Pattern: GROUP_CONCAT(xm.meta_key ORDER BY xf.id) or GROUP_CONCAT(xm.meta_value ORDER BY xf.id)
		// SQLite doesn't support ORDER BY inside GROUP_CONCAT, so we remove it
		if ( preg_match( '/GROUP_CONCAT\s*\([^)]+\s+ORDER\s+BY\s+[^)]+\s*\)/i', $query ) ) {
			// Remove ORDER BY clause from inside GROUP_CONCAT
			// Capture the column name (e.g., xm.meta_key or xm.meta_value)
			// and remove the ORDER BY xf.id part
			// Handle various whitespace patterns
			$query = preg_replace(
				'/GROUP_CONCAT\s*\(\s*([a-zA-Z0-9_.]+)\s+ORDER\s+BY\s+[a-zA-Z0-9_.]+\s*\)/i',
				'GROUP_CONCAT($1)',
				$query
			);
		}
		
		return $query;
	}
}

/**
 * Initialize the plugin.
 *
 * @since 1.0.0
 */
function bb_media_admin_init() {
	// Only initialize once.
	static $initialized = false;
	if ( $initialized ) {
		return BB_Media_Admin::get_instance();
	}
	
	$initialized = true;
	return BB_Media_Admin::get_instance();
}

// Initialize the plugin on plugins_loaded with standard priority.
// The plugin will check for BuddyBoss when needed.
add_action( 'plugins_loaded', 'bb_media_admin_init' );

