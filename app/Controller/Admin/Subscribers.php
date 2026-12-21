<?php
namespace NiroRoadmap\Controller\Admin;

defined( 'ABSPATH' ) || exit;

use WP_Post;
use NiroRoadmap\Model\Subscriber;
use NiroRoadmap\Traits\Hook;

/**
 * Item subscribers in the admin: a count column, a box listing them, delete and CSV export.
 */
class Subscribers {

	use Hook;

	/**
	 * Most subscribers listed in the box; the export has them all.
	 */
	const BOX_LIMIT = 50;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->filter( 'manage_niroroadmap_item_posts_columns', array( $this, 'add_column' ), 30 );
		$this->action( 'manage_niroroadmap_item_posts_custom_column', array( $this, 'show_column' ), 10, 2 );
		$this->action( 'add_meta_boxes_niroroadmap_item', array( $this, 'add_box' ) );
		$this->action( 'admin_post_niroroadmap_delete_subscriber', array( $this, 'delete' ) );
		$this->action( 'admin_post_niroroadmap_export_subscribers', array( $this, 'export' ) );
	}

	public function add_column( $columns ) {
		if ( Subscriber::enabled() ) {
			$columns['niroroadmap_subscribers'] = __( 'Subscribers', 'niroroadmap' );
		}

		return $columns;
	}

	public function show_column( $column, $post_id ) {
		if ( 'niroroadmap_subscribers' === $column ) {
			echo esc_html( number_format_i18n( Subscriber::count( $post_id ) ) );
		}
	}

	/**
	 * Addresses are personal data: only administrators see them.
	 */
	public function add_box() {
		if ( Subscriber::enabled() && current_user_can( 'manage_options' ) ) {
			add_meta_box( 'niroroadmap_subscribers', __( 'Subscribers', 'niroroadmap' ), array( $this, 'render_box' ), 'niroroadmap_item', 'side', 'default' );
		}
	}

	/**
	 * @param WP_Post $post Item.
	 */
	public function render_box( $post ) {
		$rows = Subscriber::for_item( $post->ID );

		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nobody has subscribed yet.', 'niroroadmap' ) . '</p>';
			return;
		}

		printf(
			'<p>%s</p><ul style="margin:0">',
			esc_html(
				sprintf(
					/* translators: 1: confirmed subscribers, 2: all subscribers. */
					__( '%1$d confirmed of %2$d.', 'niroroadmap' ),
					Subscriber::count( $post->ID ),
					count( $rows )
				)
			)
		);

		foreach ( array_slice( $rows, 0, self::BOX_LIMIT ) as $row ) {
			$delete = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'niroroadmap_delete_subscriber',
						'id'     => (int) $row->id,
					),
					admin_url( 'admin-post.php' )
				),
				'niroroadmap_delete_subscriber_' . (int) $row->id
			);

			printf(
				'<li style="margin:0 0 8px;word-break:break-all">%1$s<br><span class="description">%2$s</span> &middot; <a href="%3$s" class="submitdelete">%4$s</a></li>',
				esc_html( $row->email ),
				esc_html( $row->confirmed_at ? __( 'Confirmed', 'niroroadmap' ) : __( 'Not confirmed', 'niroroadmap' ) ),
				esc_url( $delete ),
				esc_html__( 'Delete', 'niroroadmap' )
			);
		}

		echo '</ul>';

		$export = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'niroroadmap_export_subscribers',
					'item'   => (int) $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'niroroadmap_export_subscribers_' . (int) $post->ID
		);

		echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export CSV', 'niroroadmap' ) . '</a></p>';
	}

	public function delete() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'niroroadmap_delete_subscriber_' . $id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'niroroadmap' ), '', array( 'response' => 403 ) );
		}

		$row = Subscriber::find( $id );

		if ( $row ) {
			Subscriber::delete( $id );
		}

		wp_safe_redirect( $row ? get_edit_post_link( (int) $row->item_id, 'url' ) : admin_url( 'edit.php?post_type=niroroadmap_item' ) );
		exit;
	}

	public function export() {
		$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;

		check_admin_referer( 'niroroadmap_export_subscribers_' . $item_id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'niroroadmap' ), '', array( 'response' => 403 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="niroroadmap-subscribers-' . $item_id . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams the download.

		fputcsv( $out, array( 'email', 'confirmed', 'confirmed_at', 'created_at', 'user_id' ), ',', '"', '' );

		foreach ( Subscriber::for_item( $item_id ) as $row ) {
			// A cell starting with = + - @ would run as a formula in a spreadsheet.
			$email = preg_match( '/^[=+\-@]/', $row->email ) ? "'" . $row->email : $row->email;

			fputcsv( $out, array( $email, $row->confirmed_at ? 'yes' : 'no', (string) $row->confirmed_at, $row->created_at, (int) $row->user_id ), ',', '"', '' );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streams the download.
		exit;
	}
}
