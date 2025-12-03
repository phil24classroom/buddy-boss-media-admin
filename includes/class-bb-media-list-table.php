<?php
/**
 * List table for displaying BuddyBoss media.
 *
 * @package BB_Media_Admin
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media list table class.
 *
 * @since 1.0.0
 */
class BB_Media_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => __( 'Media', 'bb-media-admin' ),
				'plural'   => __( 'Media', 'bb-media-admin' ),
				'ajax'     => false,
			)
		);
	}

	/**
	 * Get columns.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'         => '<input type="checkbox" />',
			'title'      => __( 'Title', 'bb-media-admin' ),
			'media_type' => __( 'Media Type', 'bb-media-admin' ),
			'uploader'   => __( 'Uploader', 'bb-media-admin' ),
			'linked_to'  => __( 'Linked To', 'bb-media-admin' ),
			'post_type'  => __( 'Post Type', 'bb-media-admin' ),
			'date'       => __( 'Upload Date', 'bb-media-admin' ),
			'file_size'  => __( 'File Size', 'bb-media-admin' ),
		);

		return $columns;
	}

	/**
	 * Get sortable columns.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'title'     => array( 'title', false ),
			'uploader'  => array( 'user_id', false ),
			'date'      => array( 'date_created', true ),
			'file_size' => array( 'file_size', false ),
		);
	}

	/**
	 * Get bulk actions.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	protected function get_bulk_actions() {
		$actions = array(
			'delete' => __( 'Delete', 'bb-media-admin' ),
		);
		return $actions;
	}

	/**
	 * Process bulk actions.
	 *
	 * @since 1.0.0
	 */
	public function process_bulk_action() {
		global $wpdb;

		// Check if this is a bulk action request.
		$action = $this->current_action();
		if ( 'delete' !== $action ) {
			return;
		}

		// Verify nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'bulk-media' ) ) {
			// Invalid nonce - redirect with error.
			$redirect_url = add_query_arg( array( 'page' => 'bb-media-admin', 'errors' => 1 ), admin_url( 'tools.php' ) );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		// Check user capabilities.
		if ( ! current_user_can( 'manage_options' ) ) {
			// No permission - redirect.
			$redirect_url = add_query_arg( array( 'page' => 'bb-media-admin' ), admin_url( 'tools.php' ) );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		// Get selected media items.
		if ( ! isset( $_POST['media'] ) || ! is_array( $_POST['media'] ) ) {
			// No items selected - redirect.
			$redirect_url = add_query_arg( array( 'page' => 'bb-media-admin' ), admin_url( 'tools.php' ) );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		$media_ids = array_map( 'absint', wp_unslash( $_POST['media'] ) );
		$media_ids = array_filter( $media_ids );

		if ( empty( $media_ids ) ) {
			// No valid items - redirect.
			$redirect_url = add_query_arg( array( 'page' => 'bb-media-admin' ), admin_url( 'tools.php' ) );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		$deleted_count = 0;
		$error_count   = 0;
		$redirect_url  = admin_url( 'tools.php?page=bb-media-admin' );

		try {
			// Get table prefix.
			$bp_prefix = function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix;
			$media_table   = $bp_prefix . 'bp_media';
			$video_table   = $bp_prefix . 'bp_video';
			$document_table = $bp_prefix . 'bp_document';

			// Check if video table exists.
		$video_table_exists = false;
		if ( function_exists( 'buddypress' ) ) {
			$bp = buddypress();
			if ( isset( $bp->video ) && isset( $bp->video->table_name ) ) {
				if ( $bp->video->table_name === $video_table ) {
					$wpdb->suppress_errors( true );
					$test_result = $wpdb->get_var( "SELECT 1 FROM {$video_table} LIMIT 1" );
					$wpdb->suppress_errors( false );
					$video_table_exists = ( false !== $test_result && null !== $test_result );
				}
			}
		}

		if ( ! $video_table_exists ) {
			$wpdb->suppress_errors( true );
			$old_show_errors = $wpdb->show_errors;
			$wpdb->show_errors = false;
			$test_result = @$wpdb->get_var( "SELECT 1 FROM {$video_table} LIMIT 1" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$wpdb->show_errors = $old_show_errors;
			$wpdb->suppress_errors( false );
			$video_table_exists = ( false !== $test_result && null !== $test_result && empty( $wpdb->last_error ) );
		}

		// Process each media item.
		foreach ( $media_ids as $media_id ) {
			$deleted = false;

			// Try to determine media type and delete using appropriate method.
			// First, check if it's a video.
			if ( $video_table_exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$video = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$video_table} WHERE id = %d",
						$media_id
					)
				);

				if ( $video ) {
					// Use BuddyBoss function if available.
					if ( function_exists( 'bp_video_delete' ) ) {
						$deleted = bp_video_delete( array( 'id' => $media_id ) );
					} else {
						// Fallback: direct deletion.
						$attachment_id = ! empty( $video->attachment_id ) ? $video->attachment_id : 0;
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->delete( $video_table, array( 'id' => $media_id ), array( '%d' ) );
						if ( $attachment_id ) {
							wp_delete_attachment( $attachment_id, true );
						}
						$deleted = true;
					}
				}
			}

			// If not a video, check if it's a document.
			if ( ! $deleted ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$document = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$document_table} WHERE id = %d",
						$media_id
					)
				);

				if ( $document ) {
					// Use BuddyBoss function if available.
					if ( function_exists( 'bp_document_delete' ) ) {
						$deleted = bp_document_delete( array( 'id' => $media_id ) );
					} else {
						// Fallback: direct deletion.
						$attachment_id = ! empty( $document->attachment_id ) ? $document->attachment_id : 0;
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->delete( $document_table, array( 'id' => $media_id ), array( '%d' ) );
						if ( $attachment_id ) {
							wp_delete_attachment( $attachment_id, true );
						}
						$deleted = true;
					}
				}
			}

			// If not a video or document, check if it's a photo/media.
			if ( ! $deleted ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$media = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$media_table} WHERE id = %d",
						$media_id
					)
				);

				if ( $media ) {
					// Use BuddyBoss function if available.
					if ( function_exists( 'bp_media_delete' ) ) {
						$deleted = bp_media_delete( array( 'id' => $media_id ) );
					} else {
						// Fallback: direct deletion.
						$attachment_id = ! empty( $media->attachment_id ) ? $media->attachment_id : 0;
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->delete( $media_table, array( 'id' => $media_id ), array( '%d' ) );
						if ( $attachment_id ) {
							wp_delete_attachment( $attachment_id, true );
						}
						$deleted = true;
					}
				}
			}

			if ( $deleted ) {
				$deleted_count++;
			} else {
				$error_count++;
			}
		}

			// Build redirect URL with preserved parameters.
			// Preserve GET parameters (check POST first since form submits via POST, then fall back to GET).
			$preserved_params = array( 's', 'media_type_filter', 'content_type_filter', 'm', 'paged', 'orderby', 'order' );
			$query_args = array();
			
			foreach ( $preserved_params as $param ) {
				// Check POST first (from hidden fields), then GET.
				if ( isset( $_POST[ $param ] ) && '' !== $_POST[ $param ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$query_args[ $param ] = sanitize_text_field( wp_unslash( $_POST[ $param ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				} elseif ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$query_args[ $param ] = sanitize_text_field( wp_unslash( $_GET[ $param ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				}
			}
			
			// Add success/error messages to URL.
			if ( $deleted_count > 0 ) {
				$query_args['deleted'] = $deleted_count;
			}
			if ( $error_count > 0 ) {
				$query_args['errors'] = $error_count;
			}
			
			if ( ! empty( $query_args ) ) {
				$redirect_url = add_query_arg( $query_args, $redirect_url );
			}
			
		} catch ( Exception $e ) {
			// If there was an error, still redirect but with error message.
			$query_args = array();
			if ( $deleted_count > 0 ) {
				$query_args['deleted'] = $deleted_count;
			}
			$query_args['errors'] = $error_count + 1;
			$redirect_url = add_query_arg( $query_args, $redirect_url );
		}
		
		// Redirect to prevent form resubmission.
		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Column default.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item        Media item.
	 * @param string $column_name Column name.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		// Return empty string for unknown columns.
		return '';
	}
	
	/**
	 * Override get_column_info to ensure our columns are used.
	 *
	 * @since 1.0.0
	 *
	 * @return array Column info array.
	 */
	protected function get_column_info() {
		// If already cached, return it.
		if ( isset( $this->_column_headers ) && is_array( $this->_column_headers ) ) {
			if ( 4 === count( $this->_column_headers ) ) {
				return $this->_column_headers;
			}
			$column_headers = array( array(), array(), array(), $this->get_primary_column_name() );
			foreach ( $this->_column_headers as $key => $value ) {
				$column_headers[ $key ] = $value;
			}
			$this->_column_headers = $column_headers;
			return $this->_column_headers;
		}

		// Get columns from our method, not from screen.
		$columns = $this->get_columns();
		
		// Get hidden columns from screen if available.
		$hidden = array();
		if ( isset( $this->screen ) && is_a( $this->screen, 'WP_Screen' ) ) {
			$hidden = get_hidden_columns( $this->screen );
		}

		// Get sortable columns.
		$sortable_columns = $this->get_sortable_columns();
		$_sortable = array();
		if ( isset( $this->screen ) && is_a( $this->screen, 'WP_Screen' ) ) {
			$_sortable = apply_filters( "manage_{$this->screen->id}_sortable_columns", $sortable_columns );
		} else {
			$_sortable = $sortable_columns;
		}

		$sortable = array();
		foreach ( $_sortable as $id => $data ) {
			if ( empty( $data ) ) {
				continue;
			}
			$data = (array) $data;
			if ( ! isset( $data[1] ) ) {
				$data[1] = false;
			}
			if ( ! isset( $data[2] ) ) {
				$data[2] = '';
			}
			if ( ! isset( $data[3] ) ) {
				$data[3] = false;
			}
			if ( ! isset( $data[4] ) ) {
				$data[4] = false;
			}
			$sortable[ $id ] = $data;
		}

		$primary               = $this->get_primary_column_name();
		$this->_column_headers = array( $columns, $hidden, $sortable, $primary );

		return $this->_column_headers;
	}


	/**
	 * Column checkbox.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Media item.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="media[]" value="%s" />',
			esc_attr( $item->id )
		);
	}

	/**
	 * Column title.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Video item.
	 * @return string
	 */
	protected function column_title( $item ) {
		$title = ! empty( $item->title ) ? $item->title : __( '(no title)', 'bb-media-admin' );
		$url   = wp_get_attachment_url( $item->attachment_id );

		$actions = array();
		if ( $url ) {
			// Check if this is a video by checking if the file is in the bb_videos folder.
			$attached_file = get_post_meta( $item->attachment_id, '_wp_attached_file', true );
			$is_video = false !== strpos( $attached_file, 'bb_videos/' );
			
			$button_text = $is_video ? __( 'Download', 'bb-media-admin' ) : __( 'View', 'bb-media-admin' );
			$actions['view'] = sprintf(
				'<a href="%s" target="_blank">%s</a>',
				esc_url( $url ),
				esc_html( $button_text )
			);
		}

		$edit_url = admin_url( 'post.php?post=' . absint( $item->attachment_id ) . '&action=edit' );
		$actions['edit'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $edit_url ),
			esc_html__( 'Edit', 'bb-media-admin' )
		);

		return sprintf(
			'<strong>%s</strong>%s',
			esc_html( $title ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Column uploader.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Video item.
	 * @return string
	 */
	protected function column_uploader( $item ) {
		$user = get_userdata( $item->user_id );
		if ( ! $user ) {
			return __( 'Unknown', 'bb-media-admin' );
		}

		$edit_url = admin_url( 'user-edit.php?user_id=' . absint( $item->user_id ) );
		return sprintf(
			'<a href="%s">%s</a>',
			esc_url( $edit_url ),
			esc_html( $user->display_name )
		);
	}

	/**
	 * Column linked to.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Video item.
	 * @return string
	 */
	protected function column_linked_to( $item ) {
		$links = array();

		// Activity link.
		if ( ! empty( $item->activity_id ) && function_exists( 'bp_activity_get_permalink' ) ) {
			$activity = $this->get_activity( $item->activity_id );
			if ( $activity ) {
				$activity_url = bp_activity_get_permalink( $item->activity_id );
				
				// Check if this is a group activity
				$is_group_activity = false;
				$group_name = '';
				$group_permalink = '';
				
				if ( ! empty( $activity->component ) && 'groups' === $activity->component ) {
					$is_group_activity = true;
					
					// Get group information
					if ( function_exists( 'groups_get_group' ) && ! empty( $activity->item_id ) ) {
						$group = groups_get_group( $activity->item_id );
						if ( ! empty( $group->id ) ) {
							if ( function_exists( 'bp_get_group_name' ) ) {
								$group_name = bp_get_group_name( $group );
							} else {
								$group_name = ! empty( $group->name ) ? $group->name : '';
							}
							
							if ( function_exists( 'bp_get_group_permalink' ) ) {
								$group_permalink = bp_get_group_permalink( $group );
							}
						}
					}
				}
				
				if ( $activity_url ) {
					if ( $is_group_activity && ! empty( $group_name ) ) {
						// Display as Group Activity with group name
						$activity_label = sprintf(
							'%s #%d (%s)',
							esc_html__( 'Group Activity', 'bb-media-admin' ),
							absint( $item->activity_id ),
							esc_html( $group_name )
						);
						
						$links[] = sprintf(
							'<a href="%s" target="_blank">%s</a>',
							esc_url( $activity_url ),
							$activity_label
						);
					} else {
						// Regular activity
						$links[] = sprintf(
							'<a href="%s" target="_blank">%s #%d</a>',
							esc_url( $activity_url ),
							esc_html__( 'Activity', 'bb-media-admin' ),
							absint( $item->activity_id )
						);
					}
				} else {
					if ( $is_group_activity && ! empty( $group_name ) ) {
						$links[] = sprintf(
							'%s #%d (%s)',
							esc_html__( 'Group Activity', 'bb-media-admin' ),
							absint( $item->activity_id ),
							esc_html( $group_name )
						);
					} else {
						$links[] = sprintf(
							'%s #%d',
							esc_html__( 'Activity', 'bb-media-admin' ),
							absint( $item->activity_id )
						);
					}
				}
			}
		}

		// Message link.
		if ( ! empty( $item->message_id ) ) {
			$message = $this->get_message( $item->message_id );
			if ( $message ) {
				$links[] = sprintf(
					'%s #%d',
					esc_html__( 'Message', 'bb-media-admin' ),
					absint( $item->message_id )
				);
			}
		}

		// Forum post links.
		$media_type = isset( $item->media_type ) ? $item->media_type : 'video';
		$forum_posts = $this->get_forum_posts( $item->id, $media_type );
		foreach ( $forum_posts as $post ) {
			$post_type_label = $this->format_post_type( $post->post_type );
			$post_url        = get_permalink( $post->ID );
			$links[] = sprintf(
				'<a href="%s" target="_blank">%s #%d</a>',
				esc_url( $post_url ),
				esc_html( $post_type_label ),
				absint( $post->ID )
			);
		}

		if ( empty( $links ) ) {
			return '<span class="bb-media-not-linked">' . esc_html__( 'Not linked', 'bb-media-admin' ) . '</span>';
		}

		return implode( '<br />', $links );
	}

	/**
	 * Column media type.
	 *
	 * @since 1.1.0
	 *
	 * @param object $item Media item.
	 * @return string
	 */
	protected function column_media_type( $item ) {
		$media_type = isset( $item->media_type ) ? $item->media_type : 'video';
		$labels = array(
			'photo'    => __( 'Photo', 'bb-media-admin' ),
			'video'    => __( 'Video', 'bb-media-admin' ),
			'document' => __( 'Document', 'bb-media-admin' ),
		);
		return isset( $labels[ $media_type ] ) ? esc_html( $labels[ $media_type ] ) : esc_html( ucfirst( $media_type ) );
	}

	/**
	 * Column post type.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Video item.
	 * @return string
	 */
	protected function column_post_type( $item ) {
		$types = array();

		if ( ! empty( $item->activity_id ) ) {
			$activity = $this->get_activity( $item->activity_id );
			if ( $activity ) {
				// Check if this is a group activity
				if ( ! empty( $activity->component ) && 'groups' === $activity->component ) {
					$types[] = __( 'Group Activity', 'bb-media-admin' );
				} else {
					$types[] = __( 'Activity', 'bb-media-admin' );
				}
			} else {
				$types[] = __( 'Activity', 'bb-media-admin' );
			}
		}

		if ( ! empty( $item->message_id ) ) {
			$types[] = __( 'Message', 'bb-media-admin' );
		}

		$media_type = isset( $item->media_type ) ? $item->media_type : 'video';
		$forum_posts = $this->get_forum_posts( $item->id, $media_type );
		if ( ! empty( $forum_posts ) ) {
			$types[] = __( 'Forum', 'bb-media-admin' );
		}

		if ( empty( $types ) ) {
			return '<span class="bb-media-not-linked">' . esc_html__( 'None', 'bb-media-admin' ) . '</span>';
		}

		return esc_html( implode( ', ', array_unique( $types ) ) );
	}

	/**
	 * Column date.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Video item.
	 * @return string
	 */
	protected function column_date( $item ) {
		if ( empty( $item->date_created ) ) {
			return '';
		}

		$date = mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item->date_created );
		return esc_html( $date );
	}

	/**
	 * Column file size.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Video item.
	 * @return string
	 */
	protected function column_file_size( $item ) {
		$size = $this->get_file_size_bytes( $item );
		if ( false === $size ) {
			return __( 'N/A', 'bb-media-admin' );
		}
		return size_format( $size );
	}

	/**
	 * Get file size in bytes for an item.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item Video item.
	 * @return int|false File size in bytes, or false if not available.
	 */
	private function get_file_size_bytes( $item ) {
		// Try post meta cache first (most efficient).
		$cached_size = get_post_meta( $item->attachment_id, '_wp_attachment_filesize', true );
		if ( is_numeric( $cached_size ) && $cached_size > 0 ) {
			return (int) $cached_size;
		}

		// Try to get from attachment metadata (more efficient than filesystem).
		$metadata = wp_get_attachment_metadata( $item->attachment_id );
		if ( isset( $metadata['filesize'] ) && is_numeric( $metadata['filesize'] ) ) {
			// Cache it for next time.
			update_post_meta( $item->attachment_id, '_wp_attachment_filesize', (int) $metadata['filesize'] );
			return (int) $metadata['filesize'];
		}

		// Fallback to filesystem check.
		$file_path = get_attached_file( $item->attachment_id );
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return false;
		}

		$size = filesize( $file_path );
		if ( false !== $size ) {
			// Cache it for next time.
			update_post_meta( $item->attachment_id, '_wp_attachment_filesize', (int) $size );
			return (int) $size;
		}

		return false;
	}

	/**
	 * Prepare items.
	 *
	 * @since 1.0.0
	 */
	public function prepare_items() {
		global $wpdb;

		$per_page     = $this->get_items_per_page( 'bb_medias_per_page', 20 );
		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;

		// Get table prefix.
		$bp_prefix = function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix;
		$media_table = $bp_prefix . 'bp_media';
		$video_table = $bp_prefix . 'bp_video';
		$document_table = $bp_prefix . 'bp_document';
		$activity_table = $bp_prefix . 'bp_activity';

		// Check if video table exists (some installations store videos in bp_media with type='video').
		// Use BuddyBoss API if available, otherwise test the table directly.
		$video_table_exists = false;
		if ( function_exists( 'buddypress' ) ) {
			$bp = buddypress();
			if ( isset( $bp->video ) && isset( $bp->video->table_name ) ) {
				// BuddyBoss is configured - check if table name matches expected.
				if ( $bp->video->table_name === $video_table ) {
					// Test if table actually exists.
					$wpdb->suppress_errors( true );
					$test_result = $wpdb->get_var( "SELECT 1 FROM {$video_table} LIMIT 1" );
					$wpdb->suppress_errors( false );
					$video_table_exists = ( false !== $test_result && null !== $test_result );
				}
			}
		}
		
		// If BuddyBoss API check didn't work, try direct table check.
		if ( ! $video_table_exists ) {
			$wpdb->suppress_errors( true );
			$old_show_errors = $wpdb->show_errors;
			$wpdb->show_errors = false;
			$test_result = @$wpdb->get_var( "SELECT 1 FROM {$video_table} LIMIT 1" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$wpdb->show_errors = $old_show_errors;
			$wpdb->suppress_errors( false );
			$video_table_exists = ( false !== $test_result && null !== $test_result && empty( $wpdb->last_error ) );
		}

		// Get filters.
		$media_type_filter = isset( $_GET['media_type_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['media_type_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$allowed_media_types = array( 'photo', 'video', 'document' );
		if ( ! in_array( $media_type_filter, $allowed_media_types, true ) ) {
			$media_type_filter = '';
		}

		$content_type_filter = isset( $_GET['content_type_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['content_type_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$allowed_filters = array( 'activity', 'group_activity', 'message' );
		if ( ! in_array( $content_type_filter, $allowed_filters, true ) ) {
			$content_type_filter = '';
		}

		// Determine if we need activity table JOIN.
		$needs_activity_join = in_array( $content_type_filter, array( 'activity', 'group_activity' ), true );

		// Build WHERE conditions for each table type.
		$where_conditions = array();
		$where_values = array();

		// Search.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search_like = '';
		if ( $search ) {
			$search_like = '%' . $wpdb->esc_like( $search ) . '%';
		}

		// Date filter (format: YYYYMM, e.g., "202401" for January 2024).
		$date_filter = isset( $_GET['m'] ) ? (int) $_GET['m'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$year = 0;
		$month = 0;
		if ( $date_filter > 0 ) {
			// Parse YYYYMM format.
			$year  = (int) substr( (string) $date_filter, 0, 4 );
			$month = (int) substr( (string) $date_filter, 4, 2 );

			// Validate year and month.
			if ( $year < 1970 || $year > 2100 || $month < 1 || $month > 12 ) {
				$year = 0;
				$month = 0;
			}
		}

		// Build UNION query parts for each media type.
		$union_parts = array();
		$union_values = array();

		// Helper function to build WHERE conditions and values.
		$build_where_conditions = function( $table_alias, $where_values ) use ( $search, $search_like, $year, $month, $content_type_filter, $needs_activity_join ) {
			$conditions = array();
			$values = array();

			if ( $search ) {
				$conditions[] = "({$table_alias}.title LIKE %s OR u.display_name LIKE %s)";
				$values[] = $search_like;
				$values[] = $search_like;
			}

			if ( $year > 0 && $month > 0 ) {
				$conditions[] = "YEAR({$table_alias}.date_created) = %d";
				$conditions[] = "MONTH({$table_alias}.date_created) = %d";
				$values[] = $year;
				$values[] = $month;
			}

			// Apply content type filter.
			if ( 'activity' === $content_type_filter ) {
				$conditions[] = "{$table_alias}.activity_id > 0";
				if ( $needs_activity_join ) {
					$conditions[] = "(a.id IS NOT NULL AND (a.component IS NULL OR a.component != 'groups'))";
				}
			} elseif ( 'group_activity' === $content_type_filter ) {
				$conditions[] = "{$table_alias}.activity_id > 0";
				if ( $needs_activity_join ) {
					$conditions[] = "a.id IS NOT NULL";
					$conditions[] = "a.component = 'groups'";
				}
			} elseif ( 'message' === $content_type_filter ) {
				$conditions[] = "{$table_alias}.message_id > 0";
			}

			return array( $conditions, $values );
		};

		// Photos query (from bp_media table).
		if ( empty( $media_type_filter ) || 'photo' === $media_type_filter ) {
			$photo_where = array( "m.type = 'photo'", "pm.meta_value LIKE %s" );
			$photo_values = array( '%bb_medias/%' );

			list( $additional_conditions, $additional_values ) = $build_where_conditions( 'm', array() );
			$photo_where = array_merge( $photo_where, $additional_conditions );
			$photo_values = array_merge( $photo_values, $additional_values );

			$photo_join = "LEFT JOIN {$wpdb->users} u ON m.user_id = u.ID";
			if ( $needs_activity_join ) {
				$photo_join .= " LEFT JOIN {$activity_table} a ON m.activity_id = a.id";
			}

			$photo_query = "SELECT m.id, m.blog_id, m.attachment_id, m.user_id, m.title, m.description, m.album_id, m.group_id, m.activity_id, m.message_id, m.privacy, m.menu_order, m.date_created, m.status, m.type, u.display_name, 'photo' AS media_type
				FROM {$media_table} m
				INNER JOIN {$wpdb->posts} p ON m.attachment_id = p.ID
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attached_file'
				{$photo_join}
				WHERE " . implode( ' AND ', $photo_where );

			if ( ! empty( $photo_values ) ) {
				$photo_query = $wpdb->prepare( $photo_query, $photo_values );
			}

			$union_parts[] = $photo_query;
		}

		// Videos query (from bp_video table or bp_media table with type='video').
		if ( empty( $media_type_filter ) || 'video' === $media_type_filter ) {
			$video_where = array();
			$video_values = array();

			if ( $video_table_exists ) {
				// Videos are in separate bp_video table.
				$video_where[] = "pm.meta_value LIKE %s";
				$video_values[] = '%bb_videos/%';

				list( $additional_conditions, $additional_values ) = $build_where_conditions( 'v', array() );
				$video_where = array_merge( $video_where, $additional_conditions );
				$video_values = array_merge( $video_values, $additional_values );

				$video_join = "LEFT JOIN {$wpdb->users} u ON v.user_id = u.ID";
				if ( $needs_activity_join ) {
					$video_join .= " LEFT JOIN {$activity_table} a ON v.activity_id = a.id";
				}

				$video_query = "SELECT v.id, v.blog_id, v.attachment_id, v.user_id, v.title, v.description, v.album_id, v.group_id, v.activity_id, v.message_id, v.privacy, v.menu_order, v.date_created, v.status, NULL AS type, u.display_name, 'video' AS media_type
					FROM {$video_table} v
					INNER JOIN {$wpdb->posts} p ON v.attachment_id = p.ID
					INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attached_file'
					{$video_join}
					WHERE " . implode( ' AND ', $video_where );
			} else {
				// Videos are in bp_media table with type='video'.
				$video_where[] = "m.type = 'video'";
				$video_where[] = "pm.meta_value LIKE %s";
				$video_values[] = '%bb_videos/%';

				list( $additional_conditions, $additional_values ) = $build_where_conditions( 'm', array() );
				$video_where = array_merge( $video_where, $additional_conditions );
				$video_values = array_merge( $video_values, $additional_values );

				$video_join = "LEFT JOIN {$wpdb->users} u ON m.user_id = u.ID";
				if ( $needs_activity_join ) {
					$video_join .= " LEFT JOIN {$activity_table} a ON m.activity_id = a.id";
				}

				$video_query = "SELECT m.id, m.blog_id, m.attachment_id, m.user_id, m.title, m.description, m.album_id, m.group_id, m.activity_id, m.message_id, m.privacy, m.menu_order, m.date_created, m.status, m.type, u.display_name, 'video' AS media_type
					FROM {$media_table} m
					INNER JOIN {$wpdb->posts} p ON m.attachment_id = p.ID
					INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attached_file'
					{$video_join}
					WHERE " . implode( ' AND ', $video_where );
			}

			if ( ! empty( $video_values ) ) {
				$video_query = $wpdb->prepare( $video_query, $video_values );
			}

			$union_parts[] = $video_query;
		}

		// Documents query (from bp_document table).
		if ( empty( $media_type_filter ) || 'document' === $media_type_filter ) {
			$doc_where = array( "pm.meta_value LIKE %s" );
			$doc_values = array( '%bb_documents/%' );

			list( $additional_conditions, $additional_values ) = $build_where_conditions( 'd', array() );
			$doc_where = array_merge( $doc_where, $additional_conditions );
			$doc_values = array_merge( $doc_values, $additional_values );

			$doc_join = "LEFT JOIN {$wpdb->users} u ON d.user_id = u.ID";
			if ( $needs_activity_join ) {
				$doc_join .= " LEFT JOIN {$activity_table} a ON d.activity_id = a.id";
			}

			$doc_query = "SELECT d.id, d.blog_id, d.attachment_id, d.user_id, d.title, d.description, NULL AS album_id, d.group_id, d.activity_id, d.message_id, d.privacy, d.menu_order, d.date_created, d.status, NULL AS type, u.display_name, 'document' AS media_type
				FROM {$document_table} d
				INNER JOIN {$wpdb->posts} p ON d.attachment_id = p.ID
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attached_file'
				{$doc_join}
				WHERE " . implode( ' AND ', $doc_where );

			if ( ! empty( $doc_values ) ) {
				$doc_query = $wpdb->prepare( $doc_query, $doc_values );
			}

			$union_parts[] = $doc_query;
		}

		// If no union parts, return empty results.
		if ( empty( $union_parts ) ) {
			$this->items = array();
			$this->set_pagination_args(
				array(
					'total_items' => 0,
					'per_page'    => $per_page,
					'total_pages'  => 0,
				)
			);
			return;
		}

		// Build UNION query (already prepared, no parentheses needed for SQLite).
		$union_query = implode( ' UNION ALL ', $union_parts );

		// Order by.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'date_created'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$allowed_orderby = array( 'title', 'user_id', 'date_created', 'file_size' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'date_created';
		}

		$allowed_order = array( 'ASC', 'DESC' );
		if ( ! in_array( strtoupper( $order ), $allowed_order, true ) ) {
			$order = 'DESC';
		}

		// Get total count (wrap in subquery for SQLite compatibility).
		$count_query = "SELECT COUNT(*) FROM ({$union_query}) AS combined";
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_items = $wpdb->get_var( $count_query );
		
		// Handle null result (SQLite compatibility).
		if ( null === $total_items || false === $total_items ) {
			$total_items = 0;
		}
		
		// Ensure total_items is an integer.
		$total_items = (int) $total_items;

		// Handle file_size sorting differently (requires filesystem access).
		if ( 'file_size' === $orderby ) {
			// Limit to first 500 items for performance (prevents memory issues with thousands of files).
			$file_size_limit = 500;
			$all_items_query = "SELECT * FROM ({$union_query}) AS combined LIMIT {$file_size_limit}";
			
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$all_items = $wpdb->get_results( $all_items_query, OBJECT );

			if ( ! is_array( $all_items ) ) {
				$all_items = array();
			}

			// Calculate file sizes and add to items.
			foreach ( $all_items as $item ) {
				$item->file_size_bytes = $this->get_file_size_bytes( $item );
				// Use 0 for items without file size so they sort last.
				if ( false === $item->file_size_bytes ) {
					$item->file_size_bytes = 0;
				}
			}

			// Sort by file size.
			usort(
				$all_items,
				function( $a, $b ) use ( $order ) {
					$size_a = isset( $a->file_size_bytes ) ? $a->file_size_bytes : 0;
					$size_b = isset( $b->file_size_bytes ) ? $b->file_size_bytes : 0;

					if ( 'ASC' === strtoupper( $order ) ) {
						return $size_a <=> $size_b;
					} else {
						return $size_b <=> $size_a;
					}
				}
			);

			// Update total_items to reflect the 500-item limit for file size sorting.
			$total_items = min( $file_size_limit, $total_items );

			// Apply pagination.
			$items = array_slice( $all_items, $offset, $per_page );
		} else {
			// Standard database sorting for other columns.
			$orderby_column = sanitize_sql_orderby( "combined.{$orderby} {$order}" );
			if ( ! $orderby_column ) {
				$orderby_column = 'combined.date_created DESC';
			}
			$orderby_clause = "ORDER BY {$orderby_column}";

			// Get items with pagination.
			$query = "SELECT * FROM ({$union_query}) AS combined
				{$orderby_clause}
				LIMIT %d OFFSET %d";
			
			$prepared_query = $wpdb->prepare( $query, $per_page, $offset );
			
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$items = $wpdb->get_results( $prepared_query, OBJECT );
		}

		// Ensure items is an array.
		if ( ! is_array( $items ) ) {
			$items = array();
		}

		// Re-index array to ensure numeric keys (WP_List_Table requirement).
		$items = array_values( $items );

		// Set items - this is critical for WP_List_Table to display them.
		$this->items = $items;

		// Set pagination.
		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages'  => ceil( $total_items / $per_page ),
			)
		);
	}

	/**
	 * Override has_items to ensure it works correctly.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public function has_items() {
		return ! empty( $this->items ) && is_array( $this->items ) && count( $this->items ) > 0;
	}

	/**
	 * Get activity.
	 *
	 * @since 1.0.0
	 *
	 * @param int $activity_id Activity ID.
	 * @return object|null
	 */
	private function get_activity( $activity_id ) {
		global $wpdb;

		$bp_prefix = function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix;
		$activity_table = $bp_prefix . 'bp_activity';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$activity_table} WHERE id = %d",
				$activity_id
			)
		);
	}

	/**
	 * Get message.
	 *
	 * @since 1.0.0
	 *
	 * @param int $message_id Message ID.
	 * @return object|null
	 */
	private function get_message( $message_id ) {
		global $wpdb;

		$bp_prefix = function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix;
		$messages_table = $bp_prefix . 'bp_messages_messages';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$messages_table} WHERE id = %d",
				$message_id
			)
		);
	}

	/**
	 * Get forum posts linked to media item.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $media_id   Media ID.
	 * @param string $media_type Media type (photo, video, document).
	 * @return array
	 */
	private function get_forum_posts( $media_id, $media_type = 'video' ) {
		$forum_post_types = array();
		if ( function_exists( 'bbp_get_forum_post_type' ) ) {
			$forum_post_types[] = bbp_get_forum_post_type();
		}
		if ( function_exists( 'bbp_get_topic_post_type' ) ) {
			$forum_post_types[] = bbp_get_topic_post_type();
		}
		if ( function_exists( 'bbp_get_reply_post_type' ) ) {
			$forum_post_types[] = bbp_get_reply_post_type();
		}

		if ( empty( $forum_post_types ) ) {
			return array();
		}

		// Determine meta key based on media type.
		$meta_key = 'bp_video_ids';
		if ( 'document' === $media_type ) {
			$meta_key = 'bp_document_ids';
		} elseif ( 'photo' === $media_type ) {
			$meta_key = 'bp_media_ids';
		}

		$posts = get_posts(
			array(
				'post_type'      => $forum_post_types,
				'posts_per_page' => 10,
				'meta_query'     => array(
					array(
						'key'     => $meta_key,
						'value'   => (string) $media_id,
						'compare' => 'LIKE',
					),
				),
			)
		);

		// Filter to ensure media ID is actually in the comma-separated list.
		$filtered_posts = array();
		foreach ( $posts as $post ) {
			$media_ids = get_post_meta( $post->ID, $meta_key, true );
			if ( ! empty( $media_ids ) ) {
				$media_ids_array = explode( ',', $media_ids );
				if ( in_array( (string) $media_id, $media_ids_array, true ) ) {
					$filtered_posts[] = $post;
				}
			}
		}

		return $filtered_posts;
	}

	/**
	 * Format post type label.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	private function format_post_type( $post_type ) {
		$labels = array(
			'forum' => __( 'Forum', 'bb-media-admin' ),
			'topic' => __( 'Topic', 'bb-media-admin' ),
			'reply' => __( 'Reply', 'bb-media-admin' ),
		);

		return isset( $labels[ $post_type ] ) ? $labels[ $post_type ] : ucfirst( $post_type );
	}

	/**
	 * Message to display when there are no items.
	 *
	 * @since 1.0.0
	 */
	public function no_items() {
		esc_html_e( 'No media found.', 'bb-media-admin' );
	}

	/**
	 * Display months dropdown for date filtering.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Post type (not used, but required for parent class compatibility).
	 */
	protected function months_dropdown( $post_type = '' ) {
		global $wpdb, $wp_locale;

		// Get table prefix.
		$bp_prefix = function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix;
		$media_table = $bp_prefix . 'bp_media';
		$video_table = $bp_prefix . 'bp_video';
		$document_table = $bp_prefix . 'bp_document';

		// Query distinct year/month combinations from all media types using UNION.
		$photo_query = $wpdb->prepare(
			"SELECT DISTINCT YEAR( m.date_created ) AS year, MONTH( m.date_created ) AS month
			FROM {$media_table} m
			INNER JOIN {$wpdb->posts} p ON m.attachment_id = p.ID
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
			WHERE m.type = %s
			AND pm.meta_value LIKE %s
			AND m.date_created IS NOT NULL",
			'_wp_attached_file',
			'photo',
			'%bb_medias/%'
		);

		$video_query = $wpdb->prepare(
			"SELECT DISTINCT YEAR( v.date_created ) AS year, MONTH( v.date_created ) AS month
			FROM {$video_table} v
			INNER JOIN {$wpdb->posts} p ON v.attachment_id = p.ID
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
			WHERE pm.meta_value LIKE %s
			AND v.date_created IS NOT NULL",
			'_wp_attached_file',
			'%bb_videos/%'
		);

		$document_query = $wpdb->prepare(
			"SELECT DISTINCT YEAR( d.date_created ) AS year, MONTH( d.date_created ) AS month
			FROM {$document_table} d
			INNER JOIN {$wpdb->posts} p ON d.attachment_id = p.ID
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
			WHERE pm.meta_value LIKE %s
			AND d.date_created IS NOT NULL",
			'_wp_attached_file',
			'%bb_documents/%'
		);

		// Build UNION query without parentheses (SQLite compatibility).
		$union_parts_months = array();
		if ( ! empty( $photo_query ) ) {
			$union_parts_months[] = $photo_query;
		}
		
		// Check if video table exists for months query too.
		$video_table_exists_months = false;
		$wpdb->suppress_errors( true );
		$test_query_months = $wpdb->query( "SELECT 1 FROM {$video_table} LIMIT 1" );
		$wpdb->suppress_errors( false );
		if ( false !== $test_query_months ) {
			$video_table_exists_months = true;
		}
		
		if ( $video_table_exists_months && ! empty( $video_query ) ) {
			$union_parts_months[] = $video_query;
		} else {
			// Videos in bp_media table.
			$video_query_media = $wpdb->prepare(
				"SELECT DISTINCT YEAR( m.date_created ) AS year, MONTH( m.date_created ) AS month
				FROM {$media_table} m
				INNER JOIN {$wpdb->posts} p ON m.attachment_id = p.ID
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
				WHERE m.type = %s
				AND pm.meta_value LIKE %s
				AND m.date_created IS NOT NULL",
				'_wp_attached_file',
				'video',
				'%bb_videos/%'
			);
			if ( ! empty( $video_query_media ) ) {
				$union_parts_months[] = $video_query_media;
			}
		}
		
		if ( ! empty( $document_query ) ) {
			$union_parts_months[] = $document_query;
		}

		if ( empty( $union_parts_months ) ) {
			$months = array();
		} else {
			$union_query = implode( ' UNION ', $union_parts_months );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$months = $wpdb->get_results( $union_query );
		}

		// Sort months by year and month descending.
		if ( is_array( $months ) ) {
			usort(
				$months,
				function( $a, $b ) {
					if ( $a->year === $b->year ) {
						return $b->month <=> $a->month;
					}
					return $b->year <=> $a->year;
				}
			);
		}

		$month_count = count( $months );

		if ( ! $month_count || ( 1 === $month_count && 0 === (int) $months[0]->month ) ) {
			return;
		}

		$selected_month = isset( $_GET['m'] ) ? (int) $_GET['m'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<label for="filter-by-date" class="screen-reader-text">
			<?php esc_html_e( 'Filter by date', 'bb-media-admin' ); ?>
		</label>
		<select name="m" id="filter-by-date">
			<option value="0" <?php selected( $selected_month, 0 ); ?>>
				<?php esc_html_e( 'All dates', 'bb-media-admin' ); ?>
			</option>
			<?php
			foreach ( $months as $arc_row ) {
				if ( 0 === (int) $arc_row->year ) {
					continue;
				}

				$month = zeroise( $arc_row->month, 2 );
				$year  = $arc_row->year;
				$value = $year . $month;

				printf(
					"<option %s value='%s'>%s</option>\n",
					selected( $selected_month, (int) $value, false ),
					esc_attr( $value ),
					/* translators: 1: Month name, 2: 4-digit year. */
					esc_html( sprintf( __( '%1$s %2$d', 'bb-media-admin' ), $wp_locale->get_month( $month ), $year ) )
				);
			}
			?>
		</select>
		<?php
	}

	/**
	 * Display extra table navigation filters.
	 *
	 * @since 1.0.0
	 *
	 * @param string $which The location of the navigation: Either 'top' or 'bottom'.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		// Get current filter values.
		$media_type_filter = isset( $_GET['media_type_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['media_type_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current_filter = isset( $_GET['content_type_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['content_type_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		?>
		<div class="alignleft actions">
			<label for="media_type_filter" class="screen-reader-text">
				<?php esc_html_e( 'Filter by media type', 'bb-media-admin' ); ?>
			</label>
			<select name="media_type_filter" id="media_type_filter">
				<option value="" <?php selected( $media_type_filter, '' ); ?>>
					<?php esc_html_e( 'All Media Types', 'bb-media-admin' ); ?>
				</option>
				<option value="photo" <?php selected( $media_type_filter, 'photo' ); ?>>
					<?php esc_html_e( 'Photo', 'bb-media-admin' ); ?>
				</option>
				<option value="video" <?php selected( $media_type_filter, 'video' ); ?>>
					<?php esc_html_e( 'Video', 'bb-media-admin' ); ?>
				</option>
				<option value="document" <?php selected( $media_type_filter, 'document' ); ?>>
					<?php esc_html_e( 'Document', 'bb-media-admin' ); ?>
				</option>
			</select>
			
			<label for="content_type_filter" class="screen-reader-text">
				<?php esc_html_e( 'Filter by post type', 'bb-media-admin' ); ?>
			</label>
			<select name="content_type_filter" id="content_type_filter">
				<option value="" <?php selected( $current_filter, '' ); ?>>
					<?php esc_html_e( 'All Post Types', 'bb-media-admin' ); ?>
				</option>
				<option value="activity" <?php selected( $current_filter, 'activity' ); ?>>
					<?php esc_html_e( 'Activity', 'bb-media-admin' ); ?>
				</option>
				<option value="group_activity" <?php selected( $current_filter, 'group_activity' ); ?>>
					<?php esc_html_e( 'Group Activity', 'bb-media-admin' ); ?>
				</option>
				<option value="message" <?php selected( $current_filter, 'message' ); ?>>
					<?php esc_html_e( 'Message', 'bb-media-admin' ); ?>
				</option>
			</select>
			
			<?php $this->months_dropdown(); ?>
			
			<?php submit_button( __( 'Filter', 'bb-media-admin' ), '', 'filter_action', false, array( 'id' => 'content-type-query-submit' ) ); ?>
		</div>
		<?php
	}
}

