<?php
namespace NiroRoadmap\Controller\Common;

defined( 'ABSPATH' ) || exit;

use WP_Post;
use NiroRoadmap\Model\Notification;
use NiroRoadmap\Model\Subscriber;
use NiroRoadmap\Traits\Hook;

/**
 * Queues subscriber emails, runs their cron jobs and covers subscribers in the personal data tools.
 */
class Notifications {

	use Hook;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		// After Status_History (priority 10) has logged the change.
		$this->action( 'set_object_terms', array( $this, 'queue_status' ), 20, 4 );
		$this->action( 'wp_insert_comment', array( $this, 'queue_new_comment' ), 10, 2 );
		$this->action( 'transition_comment_status', array( $this, 'queue_approved_comment' ), 10, 3 );
		$this->action( Notification::STATUS_HOOK, array( Notification::class, 'send_status' ) );
		$this->action( Notification::COMMENT_HOOK, array( Notification::class, 'send_comment' ), 10, 2 );
		$this->action( 'deleted_post', array( $this, 'delete_subscribers' ), 10, 2 );
		$this->filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		$this->filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	public function queue_status( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( 'niroroadmap_status' === $taxonomy && 'niroroadmap_item' === get_post_type( $object_id ) ) {
			Notification::queue_status( $object_id );
		}
	}

	public function queue_new_comment( $id, $comment ) {
		Notification::queue_comment( $comment );
	}

	public function queue_approved_comment( $new_status, $old_status, $comment ) {
		if ( 'approved' === $new_status ) {
			Notification::queue_comment( $comment );
		}
	}

	/**
	 * Drop the subscribers of an item that was deleted for good.
	 */
	public function delete_subscribers( $post_id, $post ) {
		if ( $post instanceof WP_Post && 'niroroadmap_item' === $post->post_type ) {
			Subscriber::delete_for_item( $post_id );
		}
	}

	public function add_exporter( $exporters ) {
		$exporters['niroroadmap-subscriptions'] = array(
			'exporter_friendly_name' => __( 'NiroRoadmap subscriptions', 'niroroadmap' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	public function add_eraser( $erasers ) {
		$erasers['niroroadmap-subscriptions'] = array(
			'eraser_friendly_name' => __( 'NiroRoadmap subscriptions', 'niroroadmap' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Personal data exporter: every item the address is subscribed to.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public function export( $email ) {
		$data = array();

		foreach ( Subscriber::for_email( $email ) as $row ) {
			$item   = get_post( (int) $row->item_id );
			$data[] = array(
				'group_id'    => 'niroroadmap-subscriptions',
				'group_label' => __( 'Roadmap subscriptions', 'niroroadmap' ),
				'item_id'     => 'niroroadmap-subscription-' . (int) $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Item', 'niroroadmap' ),
						'value' => $item ? $item->post_title : '#' . (int) $row->item_id,
					),
					array(
						'name'  => __( 'Email', 'niroroadmap' ),
						'value' => $row->email,
					),
					array(
						'name'  => __( 'Subscribed', 'niroroadmap' ),
						'value' => get_date_from_gmt( $row->created_at ),
					),
					array(
						'name'  => __( 'Confirmed', 'niroroadmap' ),
						'value' => $row->confirmed_at ? get_date_from_gmt( $row->confirmed_at ) : __( 'Not confirmed', 'niroroadmap' ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Personal data eraser: removes every subscription of the address.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public function erase( $email ) {
		return array(
			'items_removed'  => Subscriber::delete_email( $email ) > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
