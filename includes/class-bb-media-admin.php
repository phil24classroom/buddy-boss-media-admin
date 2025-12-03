<?php
/**
 * Admin functionality for BuddyBoss Media Admin.
 *
 * @package BB_Media_Admin
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 *
 * @since 1.0.0
 */
class BB_Media_Admin_Admin {

	/**
	 * Instance of this class.
	 *
	 * @since 1.0.0
	 * @var BB_Media_Admin_Admin
	 */
	private static $instance = null;

	/**
	 * Get instance of this class.
	 *
	 * @since 1.0.0
	 * @return BB_Media_Admin_Admin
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
		// Only initialize if we're in admin.
		if ( ! is_admin() ) {
			return;
		}
		
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 */
	private function init_hooks() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_init', array( $this, 'process_bulk_actions' ) );
	}

	/**
	 * Add admin menu page under Tools.
	 *
	 * @since 1.0.0
	 */
	public function add_admin_menu() {
		// Always add the menu item, even if BuddyBoss isn't loaded yet.
		// The page will show an error if BuddyBoss isn't available.
		add_management_page(
			__( 'BuddyBoss Media', 'bb-media-admin' ),
			__( 'BuddyBoss Media', 'bb-media-admin' ),
			'manage_options',
			'bb-media-admin',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Process bulk actions early, before any output.
	 *
	 * @since 1.0.0
	 */
	public function process_bulk_actions() {
		// Only process on our admin page.
		if ( ! isset( $_GET['page'] ) || 'bb-media-admin' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		// Check if this is a POST request (bulk action).
		// WordPress list tables use 'action' for top bulk actions and 'action2' for bottom bulk actions.
		$action = isset( $_POST['action'] ) && '-1' !== $_POST['action'] ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action2 = isset( $_POST['action2'] ) && '-1' !== $_POST['action2'] ? sanitize_text_field( wp_unslash( $_POST['action2'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		
		if ( empty( $action ) && empty( $action2 ) ) {
			return;
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Load list table class.
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$list_table_file = plugin_dir_path( __FILE__ ) . 'class-bb-media-list-table.php';
		if ( ! file_exists( $list_table_file ) ) {
			return;
		}

		require_once $list_table_file;

		if ( ! class_exists( 'BB_Media_List_Table' ) ) {
			return;
		}

		// Create list table instance and process bulk action.
		$list_table = new BB_Media_List_Table();
		$list_table->process_bulk_action();
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_scripts( $hook_suffix ) {
		if ( 'tools_page_bb-media-admin' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'bb-media-admin',
			plugin_dir_url( dirname( __FILE__ ) ) . 'admin/css/admin.css',
			array(),
			'1.0.0'
		);
	}

	/**
	 * Render admin page.
	 *
	 * @since 1.0.0
	 */
	public function render_admin_page() {
		global $wpdb;
		
		// Check permissions first.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'bb-media-admin' ) );
		}

		// Check if BuddyBoss is available.
		if ( ! function_exists( 'bp_core_get_table_prefix' ) ) {
			wp_die( 
				'<div class="wrap"><h1>' . esc_html__( 'BuddyBoss Media Admin', 'bb-media-admin' ) . '</h1>' .
				'<div class="notice notice-error"><p>' . 
				esc_html__( 'BuddyBoss Platform plugin is not active or not fully loaded. Please ensure BuddyBoss Platform is installed and activated.', 'bb-media-admin' ) . 
				'</p></div></div>'
			);
		}

		// Load list table class.
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$list_table_file = plugin_dir_path( __FILE__ ) . 'class-bb-media-list-table.php';
		if ( ! file_exists( $list_table_file ) ) {
			wp_die( 
				'<div class="wrap"><h1>' . esc_html__( 'BuddyBoss Media Admin', 'bb-media-admin' ) . '</h1>' .
				'<div class="notice notice-error"><p>' . 
				esc_html__( 'List table class file not found.', 'bb-media-admin' ) . 
				'</p></div></div>'
			);
		}
		
		require_once $list_table_file;
		
		if ( ! class_exists( 'BB_Media_List_Table' ) ) {
			wp_die( 
				'<div class="wrap"><h1>' . esc_html__( 'BuddyBoss Media Admin', 'bb-media-admin' ) . '</h1>' .
				'<div class="notice notice-error"><p>' . 
				esc_html__( 'List table class not found.', 'bb-media-admin' ) . 
				'</p></div></div>'
			);
		}

		try {
			$list_table = new BB_Media_List_Table();
			$list_table->prepare_items();
		} catch ( Exception $e ) {
			wp_die( 
				'<div class="wrap"><h1>' . esc_html__( 'BuddyBoss Media Admin', 'bb-media-admin' ) . '</h1>' .
				'<div class="notice notice-error"><p><strong>' . esc_html__( 'Error:', 'bb-media-admin' ) . '</strong> ' . 
				esc_html( $e->getMessage() ) . '</p></div></div>'
			);
		}

		// Check if file size sorting is active to show notice.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'date_created'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_file_size_sort = 'file_size' === $orderby;

		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php
			// Display success/error messages from redirect.
			if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$deleted_count = absint( $_GET['deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				printf(
					'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %d: number of deleted items */
							_n(
								'%d media item deleted successfully.',
								'%d media items deleted successfully.',
								$deleted_count,
								'bb-media-admin'
							),
							$deleted_count
						)
					)
				);
			}

			if ( isset( $_GET['errors'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$error_count = absint( $_GET['errors'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				printf(
					'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %d: number of failed deletions */
							_n(
								'Failed to delete %d media item.',
								'Failed to delete %d media items.',
								$error_count,
								'bb-media-admin'
							),
							$error_count
						)
					)
				);
			}
			?>

			<?php if ( $is_file_size_sort ) : ?>
				<div class="notice notice-info">
					<p>
						<?php
						esc_html_e(
							'File size sorting is limited to the first 500 matching items for performance reasons.',
							'bb-media-admin'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="" id="bb-media-admin-form">
				<?php wp_nonce_field( 'bulk-media', '_wpnonce' ); ?>
				<input type="hidden" name="page" value="<?php echo esc_attr( isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : 'bb-media-admin' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>" />
				
				<?php
				// Preserve GET parameters as hidden fields for filters and pagination.
				$preserved_params = array( 's', 'media_type_filter', 'content_type_filter', 'm', 'paged', 'orderby', 'order' );
				foreach ( $preserved_params as $param ) {
					if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						printf(
							'<input type="hidden" name="%s" value="%s" />',
							esc_attr( $param ),
							esc_attr( sanitize_text_field( wp_unslash( $_GET[ $param ] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						);
					}
				}
				?>
				
				<?php
				$list_table->search_box( __( 'Search Media', 'bb-media-admin' ), 'bb-media-search' );
				$list_table->display();
				?>
			</form>
			
			<script type="text/javascript">
			(function() {
				var form = document.getElementById('bb-media-admin-form');
				if (!form) return;
				
				// Handle filter button - change form to GET.
				var filterButton = form.querySelector('input[name="filter_action"]');
				if (filterButton) {
					filterButton.addEventListener('click', function() {
						form.method = 'get';
						// Remove nonce field for GET requests.
						var nonceField = form.querySelector('input[name="_wpnonce"]');
						if (nonceField) {
							nonceField.remove();
						}
					});
				}
				
				form.addEventListener('submit', function(e) {
					// If filter button was clicked, form method is already GET, so let it submit.
					if (form.method === 'get') {
						return;
					}
					
					var actionSelect = form.querySelector('select[name="action"]');
					var actionSelect2 = form.querySelector('select[name="action2"]');
					var selectedAction = '';
					
					// Check which action dropdown has a value.
					if (actionSelect && actionSelect.value && actionSelect.value !== '-1') {
						selectedAction = actionSelect.value;
					} else if (actionSelect2 && actionSelect2.value && actionSelect2.value !== '-1') {
						selectedAction = actionSelect2.value;
					}
					
					// Check if any checkboxes are selected.
					var checkboxes = form.querySelectorAll('input[name="media[]"]:checked');
					
					// If delete action is selected and items are checked, show confirmation.
					if (selectedAction === 'delete' && checkboxes.length > 0) {
						var message = '<?php echo esc_js( __( 'Are you sure you want to permanently delete the selected media items?', 'bb-media-admin' ) ); ?>';
						if (!confirm(message)) {
							e.preventDefault();
							return false;
						}
					}
				});
			})();
			</script>
		</div>
		<?php
	}

	/**
	 * Render statistics.
	 *
	 * @since 1.0.0
	 */
	private function render_statistics() {
		global $wpdb;

		$bp_prefix = function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix;
		$media_table = $bp_prefix . 'bp_media';

		// Get total video count.
		$total_videos = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT m.id) FROM {$media_table} m
				INNER JOIN {$wpdb->posts} p ON m.attachment_id = p.ID
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
				WHERE m.type = %s
				AND pm.meta_value LIKE %s",
				'_wp_attached_file',
				'video',
				'%bb_videos/%'
			)
		);

		?>
		<div class="bb-media-admin-stats">
			<p>
				<strong><?php esc_html_e( 'Total Videos:', 'bb-media-admin' ); ?></strong>
				<?php echo esc_html( number_format_i18n( $total_videos ) ); ?>
			</p>
		</div>
		<?php
	}
}

