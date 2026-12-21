<?php
namespace NiroRoadmap\Controller\Front;

defined( 'ABSPATH' ) || exit;

use NiroRoadmap\Helper\Utility;
use NiroRoadmap\Model\Notification;
use NiroRoadmap\Model\Subscriber;
use NiroRoadmap\Traits\Hook;

/**
 * The confirm and unsubscribe links in subscriber emails. A GET only shows a button, so mail scanners change nothing.
 */
class Subscription_Links {

	use Hook;

	const ACTIONS = array( 'confirm', 'unsubscribe', 'unsubscribe-all' );

	const DONE = 'nr_subscription_done';

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'template_redirect', array( $this, 'handle' ), 0 );
		$this->filter( 'the_content', array( $this, 'add_notice' ), 20 );
	}

	/**
	 * Act on a POST, send a GET to the Roadmap page, where add_notice() shows the question.
	 */
	public function handle() {
		$action = $this->param( 'nr_subscription' );
		$done   = $this->param( self::DONE );
		$page   = $this->roadmap_page();

		if ( '' !== $done ) {
			$this->no_cache();
			return;
		}

		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return;
		}

		$this->no_cache();

		$row  = Subscriber::verify( absint( $this->param( 'nr_id' ) ), $this->param( 'nr_token' ) );
		$post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );

		if ( $post ) {
			$result = $row ? $this->act( $action, $row ) : 'invalid';

			if ( ! $page ) {
				$this->page( '<p>' . esc_html( $this->message( $result, $row ? (int) $row->item_id : 0 ) ) . '</p>' );
			}

			$args = array( self::DONE => $result );

			if ( $row ) {
				$args['nr_item'] = (int) $row->item_id;
			}

			wp_safe_redirect( add_query_arg( $args, get_permalink( $page ) ) );
			exit;
		}

		if ( ! $page ) {
			$this->page( $row ? $this->question( $action, $row ) : '<p>' . esc_html( $this->message( 'invalid' ) ) . '</p>' );
		}

		if ( ! is_page( $page ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'nr_subscription' => $action,
						'nr_id'           => absint( $this->param( 'nr_id' ) ),
						'nr_token'        => $this->param( 'nr_token' ),
					),
					get_permalink( $page )
				)
			);
			exit;
		}
	}

	/**
	 * Put the question or the result above the board on the Roadmap page.
	 *
	 * @param string $content Page content.
	 * @return string
	 */
	public function add_notice( $content ) {
		static $shown = false;

		$page = $this->roadmap_page();

		if ( $shown || ! $page || ! is_page( $page ) || (int) get_the_ID() !== $page ) {
			return $content;
		}

		$done   = $this->param( self::DONE );
		$action = $this->param( 'nr_subscription' );
		$args   = null;

		if ( '' !== $done ) {
			$ok   = in_array( $done, self::ACTIONS, true );
			$args = array(
				'type'    => $ok ? 'success' : 'error',
				'message' => $this->message( $ok ? $done : 'invalid', absint( $this->param( 'nr_item' ) ) ),
			);
		} elseif ( in_array( $action, self::ACTIONS, true ) ) {
			$row  = Subscriber::verify( absint( $this->param( 'nr_id' ) ), $this->param( 'nr_token' ) );
			$args = $row ? $this->question_args( $action, $row ) : array(
				'type'    => 'error',
				'message' => $this->message( 'invalid' ),
			);
		}

		if ( ! $args ) {
			return $content;
		}

		$shown = true;

		return Utility::get_template( 'subscription-notice.php', $args ) . $content;
	}

	/**
	 * Do what the link asks.
	 *
	 * @return string The action done.
	 */
	private function act( $action, $row ) {
		if ( 'confirm' === $action ) {
			Subscriber::confirm( $row );
		} elseif ( 'unsubscribe' === $action ) {
			Subscriber::delete( $row->id );
		} else {
			Subscriber::delete_email( $row->email );
		}

		return $action;
	}

	/**
	 * The text shown after an action, or for a link that no longer works.
	 */
	private function message( $result, $item_id = 0 ) {
		$item  = $item_id ? get_post( $item_id ) : null;
		$title = $item && 'niroroadmap_item' === $item->post_type ? $item->post_title : '';

		if ( 'confirm' === $result ) {
			/* translators: %s: item title. */
			return sprintf( __( 'You’re subscribed. We’ll email you when "%s" changes status.', 'niroroadmap' ), $title );
		}

		if ( 'unsubscribe' === $result ) {
			/* translators: %s: item title. */
			return sprintf( __( 'You won’t get emails about "%s" any more.', 'niroroadmap' ), $title );
		}

		if ( 'unsubscribe-all' === $result ) {
			return __( 'You won’t get any roadmap emails from us any more.', 'niroroadmap' );
		}

		return __( 'This link is no longer valid. You may have unsubscribed already, or the confirmation has expired.', 'niroroadmap' );
	}

	/**
	 * Template data for the question a GET shows: the text, the button and where it posts.
	 */
	private function question_args( $action, $row ) {
		$item  = get_post( (int) $row->item_id );
		$title = $item ? $item->post_title : '';

		$questions = array(
			/* translators: %s: item title. */
			'confirm'         => array( sprintf( __( 'Confirm that you want an email when "%s" changes status.', 'niroroadmap' ), $title ), __( 'Confirm', 'niroroadmap' ) ),
			/* translators: %s: item title. */
			'unsubscribe'     => array( sprintf( __( 'Stop emails about "%s"?', 'niroroadmap' ), $title ), __( 'Unsubscribe', 'niroroadmap' ) ),
			/* translators: %s: email address. */
			'unsubscribe-all' => array( sprintf( __( 'Stop all roadmap emails to %s?', 'niroroadmap' ), $row->email ), __( 'Unsubscribe from all', 'niroroadmap' ) ),
		);

		return array(
			'type'    => 'question',
			'message' => $questions[ $action ][0],
			'button'  => $questions[ $action ][1],
			'action'  => Notification::link( $action, $row ),
		);
	}

	/**
	 * The fallback question page when there is no Roadmap page to show it on.
	 */
	private function question( $action, $row ) {
		$args = $this->question_args( $action, $row );

		return sprintf(
			'<p>%1$s</p><form method="post" action="%2$s"><p><button type="submit" class="button button-primary button-large">%3$s</button></p></form>',
			esc_html( $args['message'] ),
			esc_url( $args['action'] ),
			esc_html( $args['button'] )
		);
	}

	/**
	 * The published Roadmap page, or 0.
	 */
	private function roadmap_page() {
		$page = (int) niroroadmap_get_setting( 'roadmap_page' );

		return $page && 'publish' === get_post_status( $page ) ? $page : 0;
	}

	/**
	 * A query arg, as a key. The token from the email is the proof; guests have no nonce.
	 */
	private function param( $key ) {
		return isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * A page holding a token or a result must never be stored by a page cache.
	 */
	private function no_cache() {
		nocache_headers();

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Read by page cache plugins.
		}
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
