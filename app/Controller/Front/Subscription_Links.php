<?php
namespace NiroRoadmap\Controller\Front;

defined( 'ABSPATH' ) || exit;

use NiroRoadmap\Model\Notification;
use NiroRoadmap\Model\Subscriber;
use NiroRoadmap\Traits\Hook;

/**
 * The confirm and unsubscribe links in subscriber emails. A GET only shows a button, so mail scanners change nothing.
 */
class Subscription_Links {

	use Hook;

	const ACTIONS = array( 'confirm', 'unsubscribe', 'unsubscribe-all' );

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'template_redirect', array( $this, 'handle' ), 0 );
	}

	public function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The token from the email is the proof; guests have no nonce.
		$action = isset( $_GET['nr_subscription'] ) ? sanitize_key( wp_unslash( $_GET['nr_subscription'] ) ) : '';
		$id     = isset( $_GET['s'] ) ? absint( $_GET['s'] ) : 0;
		$token  = isset( $_GET['t'] ) ? sanitize_key( wp_unslash( $_GET['t'] ) ) : '';
		// phpcs:enable

		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return;
		}

		nocache_headers();

		$row = Subscriber::verify( $id, $token );

		if ( ! $row ) {
			$this->page( '<p>' . esc_html__( 'This link is no longer valid. You may have unsubscribed already, or the confirmation has expired.', 'niroroadmap' ) . '</p>' );
		}

		$item  = get_post( (int) $row->item_id );
		$title = $item ? $item->post_title : '';
		$post  = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );

		if ( ! $post ) {
			$this->page( $this->question( $action, $row, $title ) );
		}

		if ( 'confirm' === $action ) {
			Subscriber::confirm( $row );
			/* translators: %s: item title. */
			$message = sprintf( __( 'You’re subscribed. We’ll email you when "%s" changes status.', 'niroroadmap' ), $title );
		} elseif ( 'unsubscribe' === $action ) {
			Subscriber::delete( $row->id );
			/* translators: %s: item title. */
			$message = sprintf( __( 'You won’t get emails about "%s" any more.', 'niroroadmap' ), $title );
		} else {
			Subscriber::delete_email( $row->email );
			$message = __( 'You won’t get any roadmap emails from us any more.', 'niroroadmap' );
		}

		$back = $item ? '<p><a href="' . esc_url( Notification::item_url( $item ) ) . '">' . esc_html__( 'Go to the roadmap', 'niroroadmap' ) . '</a></p>' : '';

		$this->page( '<p>' . esc_html( $message ) . '</p>' . $back );
	}

	/**
	 * What a GET shows: the question and a button that posts back to the same link.
	 */
	private function question( $action, $row, $title ) {
		$questions = array(
			/* translators: %s: item title. */
			'confirm'         => array( sprintf( __( 'Confirm that you want an email when "%s" changes status.', 'niroroadmap' ), $title ), __( 'Confirm', 'niroroadmap' ) ),
			/* translators: %s: item title. */
			'unsubscribe'     => array( sprintf( __( 'Stop emails about "%s"?', 'niroroadmap' ), $title ), __( 'Unsubscribe', 'niroroadmap' ) ),
			/* translators: %s: email address. */
			'unsubscribe-all' => array( sprintf( __( 'Stop all roadmap emails to %s?', 'niroroadmap' ), $row->email ), __( 'Unsubscribe from all', 'niroroadmap' ) ),
		);

		return sprintf(
			'<p>%1$s</p><form method="post" action="%2$s"><p><button type="submit" class="button button-primary button-large">%3$s</button></p></form>',
			esc_html( $questions[ $action ][0] ),
			esc_url( Notification::link( $action, $row ) ),
			esc_html( $questions[ $action ][1] )
		);
	}

	/**
	 * A minimal page with a message, then stop.
	 */
	private function page( $html ) {
		wp_die(
			$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			esc_html__( 'Roadmap updates', 'niroroadmap' ),
			array(
				'response'  => 200,
				'back_link' => false,
			)
		);
	}
}
