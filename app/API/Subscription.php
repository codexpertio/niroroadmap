<?php
namespace NiroRoadmap\API;

defined( 'ABSPATH' ) || exit;

use WP_Post;
use WP_REST_Request;
use NiroRoadmap\Helper\Rate_Limit;
use NiroRoadmap\Helper\Voter;
use NiroRoadmap\Model\Notification;
use NiroRoadmap\Model\Roadmap;
use NiroRoadmap\Model\Subscriber;
use NiroRoadmap\Traits\Rest;

class Subscription {

	use Rest;

	/**
	 * The item behind a request, or a 404. Subscriptions turned off count as "not found" too.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Post
	 */
	private function get_item( $request ) {
		$item = Roadmap::get_public_item( $request->get_param( 'id' ) );

		if ( ! $item || ! Subscriber::enabled() ) {
			$this->response_error( array( 'message' => __( 'Updates are not available for this item.', 'niroroadmap' ) ), 404 );
		}

		return $item;
	}

	/**
	 * POST /tasks/{id}/subscribe
	 *
	 * Logged-in users are subscribed at once. Guests get a confirmation email, and the answer never
	 * says whether an address was already subscribed.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( $request ) {
		$item  = $this->get_item( $request );
		$check = __( 'Almost done! Check your inbox and confirm your email address.', 'niroroadmap' );

		// A bot fills the hidden field. Answer as if it worked, so it learns nothing, and store nothing.
		if ( '' !== trim( (string) $request->get_param( 'website' ) ) ) {
			$this->response_success(
				array(
					'message'    => $check,
					'subscribed' => false,
				)
			);
		}

		/**
		 * Filters how many subscribe requests one IP address may send, and over how many seconds.
		 *
		 * @param array $limit `array( requests, seconds )`. Default 10 per hour.
		 */
		$limit  = apply_filters( 'niroroadmap_subscribe_rate_limit', array( 10, HOUR_IN_SECONDS ) );
		$window = (int) $limit[1];

		if ( ! Rate_Limit::allow( 'subscribe', Voter::ip_hash(), (int) $limit[0], $window ) ) {
			$this->response_error( array( 'message' => __( 'Too many requests. Please try again later.', 'niroroadmap' ) ), 429 );
		}

		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			$row  = Subscriber::subscribe( $item->ID, $user->user_email, $user->ID, true );

			if ( is_wp_error( $row ) ) {
				$this->fail( $row, $window );
			}

			$this->response_success(
				array(
					'message'    => __( 'Done! We’ll email you when this item’s status changes.', 'niroroadmap' ),
					'subscribed' => true,
				)
			);
		}

		if ( ! rest_sanitize_boolean( $request->get_param( 'consent' ) ) ) {
			Rate_Limit::release( 'subscribe', Voter::ip_hash(), $window );
			$this->response_error( array( 'message' => __( 'Please agree to receive emails about this item.', 'niroroadmap' ) ), 400 );
		}

		$row = Subscriber::subscribe( $item->ID, (string) $request->get_param( 'email' ) );

		if ( is_wp_error( $row ) ) {
			$this->fail( $row, $window );
		}

		// Also limited per address, so nobody can fill someone else's inbox from many IP addresses.
		if ( ! $row->confirmed_at && Rate_Limit::allow( 'subscribe_email', hash_hmac( 'sha256', 'email|' . $row->email, wp_salt( 'auth' ) ), 3, HOUR_IN_SECONDS ) ) {
			Notification::send_confirmation( $row, $item );
		}

		$this->response_success(
			array(
				'message'    => $check,
				'subscribed' => false,
			)
		);
	}

	/**
	 * DELETE /tasks/{id}/subscribe
	 *
	 * For logged-in users; guests use the link in their emails.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete( $request ) {
		$item = $this->get_item( $request );

		if ( ! is_user_logged_in() ) {
			$this->response_error( array( 'message' => __( 'Please use the unsubscribe link in your email.', 'niroroadmap' ) ), 401 );
		}

		$row = Subscriber::for_user( $item->ID, get_current_user_id() );

		if ( $row ) {
			Subscriber::delete( $row->id );
		}

		$this->response_success(
			array(
				'message'    => __( 'You won’t get emails about this item any more.', 'niroroadmap' ),
				'subscribed' => false,
			)
		);
	}

	/**
	 * Answer with the model's error; nothing was stored, so the rate limit slot is given back.
	 */
	private function fail( $error, $window ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && ! empty( $data['status'] ) ? (int) $data['status'] : 400;

		if ( $status < 500 ) {
			Rate_Limit::release( 'subscribe', Voter::ip_hash(), $window );
		}

		$this->response_error( array( 'message' => wp_strip_all_tags( $error->get_error_message() ) ), $status );
	}
}
