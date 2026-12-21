<?php
namespace NiroRoadmap\Model;

defined( 'ABSPATH' ) || exit;

use WP_Comment;
use WP_Post;

/**
 * Emails to subscribers: the confirmation, a status change and a team comment.
 */
class Notification {

	const STATUS_HOOK = 'niroroadmap_notify_status';

	const COMMENT_HOOK = 'niroroadmap_notify_comment';

	const COMMENT_META = '_niroroadmap_notified';

	/**
	 * Seconds between a status change and its emails, so a mistaken move can be undone first.
	 */
	public static function delay() {
		/**
		 * Filters how long after a status change its emails are sent.
		 *
		 * @param int $seconds Default 300.
		 */
		return max( 0, (int) apply_filters( 'niroroadmap_notification_delay', 5 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Emails sent per cron run.
	 */
	public static function batch_size() {
		/**
		 * Filters how many subscriber emails one cron run sends.
		 *
		 * @param int $size Default 50.
		 */
		return max( 1, (int) apply_filters( 'niroroadmap_notification_batch_size', 50 ) );
	}

	/**
	 * Queue the emails for a status change: one event per item, however many changes come in.
	 *
	 * @param int $item_id Item ID.
	 */
	public static function queue_status( $item_id ) {
		$args = array( (int) $item_id );

		if ( ! Subscriber::enabled() || wp_next_scheduled( self::STATUS_HOOK, $args ) || ! Subscriber::count( $item_id ) ) {
			return;
		}

		wp_schedule_single_event( time() + self::delay(), self::STATUS_HOOK, $args );
	}

	/**
	 * Send one batch of status emails for an item, and queue the next batch when there is more.
	 *
	 * @param int $item_id Item ID.
	 * @return int Emails sent.
	 */
	public static function send_status( $item_id ) {
		$item = Roadmap::get_public_item( $item_id );
		$log  = Status_Log::for_item( $item_id, 'DESC', 1 );

		if ( ! Subscriber::enabled() || ! $item || ! $log ) {
			return 0;
		}

		$log_id  = (int) $log[0]->id;
		$current = self::current_status( $item->ID );
		$history = Status_Log::for_item( $item->ID, 'ASC', 1000 );
		$rows    = Subscriber::due( $item->ID, $log_id, self::batch_size() );
		$sent    = 0;

		foreach ( $rows as $row ) {
			if ( ! Subscriber::claim( $row->id, $log_id ) ) {
				continue;
			}

			$was = self::status_before( $history, (int) $row->last_log );

			// Moved and moved back before the emails went out: nothing to tell.
			if ( '' === $current || $was === $current ) {
				continue;
			}

			$sent += (int) self::mail(
				'status-change',
				$row,
				$item,
				array(
					'old_status' => $was,
					'new_status' => $current,
				)
			);
		}

		if ( count( $rows ) >= self::batch_size() ) {
			wp_schedule_single_event( time(), self::STATUS_HOOK, array( (int) $item->ID ) );
		}

		return $sent;
	}

	/**
	 * Queue the emails for an approved comment by the team, once per comment.
	 *
	 * @param WP_Comment $comment Comment.
	 */
	public static function queue_comment( $comment ) {
		if ( ! $comment instanceof WP_Comment || ! self::comments_on() || ! self::is_team_comment( $comment ) || ! Roadmap::get_public_item( $comment->comment_post_ID ) ) {
			return;
		}

		if ( ! add_comment_meta( $comment->comment_ID, self::COMMENT_META, time(), true ) ) {
			return;
		}

		wp_schedule_single_event( time(), self::COMMENT_HOOK, array( (int) $comment->comment_ID, 0 ) );
	}

	/**
	 * Send one batch of comment emails, and queue the next batch when there is more.
	 *
	 * @param int $comment_id Comment ID.
	 * @param int $after      Subscription ID the previous batch ended on.
	 * @return int Emails sent.
	 */
	public static function send_comment( $comment_id, $after = 0 ) {
		$comment = get_comment( $comment_id );
		$item    = $comment ? Roadmap::get_public_item( $comment->comment_post_ID ) : null;

		if ( ! $item || ! self::comments_on() || ! self::is_team_comment( $comment ) ) {
			return 0;
		}

		$rows = Subscriber::confirmed_after( $item->ID, $after, self::batch_size() );
		$sent = 0;

		foreach ( $rows as $row ) {
			if ( strtolower( $comment->comment_author_email ) === $row->email || (int) $comment->user_id === (int) $row->user_id ) {
				continue;
			}

			$sent += (int) self::mail( 'team-comment', $row, $item, array( 'comment' => $comment ) );
		}

		if ( count( $rows ) >= self::batch_size() ) {
			wp_schedule_single_event( time(), self::COMMENT_HOOK, array( (int) $comment->comment_ID, (int) end( $rows )->id ) );
		}

		return $sent;
	}

	/**
	 * Ask a guest to confirm their address.
	 *
	 * @param object  $row  Subscription.
	 * @param WP_Post $item Item.
	 * @return bool
	 */
	public static function send_confirmation( $row, $item ) {
		return self::mail( 'confirm', $row, $item );
	}

	/**
	 * A link from an email: `confirm`, `unsubscribe` or `unsubscribe-all`.
	 *
	 * @param string $action Action.
	 * @param object $row    Subscription.
	 * @return string
	 */
	public static function link( $action, $row ) {
		return add_query_arg(
			array(
				'nr_subscription' => $action,
				's'               => (int) $row->id,
				't'               => $row->token,
			),
			home_url( '/' )
		);
	}

	/**
	 * Where an email sends people to see the item: the Roadmap page, else the home page.
	 *
	 * @param WP_Post $item Item.
	 * @return string
	 */
	public static function item_url( $item ) {
		$page = (int) niroroadmap_get_setting( 'roadmap_page' );
		$url  = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : home_url( '/' );

		/**
		 * Filters the link to an item in subscriber emails.
		 *
		 * @param string  $url  Default the Roadmap page.
		 * @param WP_Post $item The item.
		 */
		return (string) apply_filters( 'niroroadmap_notification_item_url', $url, $item );
	}

	/**
	 * Render and send one email.
	 *
	 * @param string  $type `confirm`, `status-change` or `team-comment`.
	 * @param object  $row  Subscription.
	 * @param WP_Post $item Item.
	 * @param array   $args Extra template data.
	 * @return bool Whether it was sent.
	 */
	public static function mail( $type, $row, $item, $args = array() ) {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$args += array(
			'type'                => $type,
			'site_name'           => $site,
			'item_title'          => $item->post_title,
			'item_url'            => self::item_url( $item ),
			'confirm_url'         => self::link( 'confirm', $row ),
			'unsubscribe_url'     => self::link( 'unsubscribe', $row ),
			'unsubscribe_all_url' => self::link( 'unsubscribe-all', $row ),
		);

		$subjects = array(
			/* translators: 1: site name, 2: item title. */
			'confirm'       => __( '[%1$s] Please confirm updates about "%2$s"', 'niroroadmap' ),
			/* translators: 1: site name, 2: item title, 3: new status. */
			'status-change' => __( '[%1$s] "%2$s" is now %3$s', 'niroroadmap' ),
			/* translators: 1: site name, 2: item title. */
			'team-comment'  => __( '[%1$s] The team commented on "%2$s"', 'niroroadmap' ),
		);

		$email = array(
			'to'      => $row->email,
			'subject' => sprintf( $subjects[ $type ], $site, $item->post_title, $args['new_status'] ?? '' ),
			'html'    => self::render( $type, $args, false ),
			'text'    => self::render( $type, $args, true ),
			'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
		);

		if ( 'confirm' !== $type ) {
			$email['headers'][] = 'List-Unsubscribe: <' . esc_url_raw( $args['unsubscribe_url'] ) . '>';
			$email['headers'][] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}

		/**
		 * Filters a subscriber email before it is sent. Return false to not send it.
		 *
		 * @param array|false $email `to`, `subject`, `html`, `text`, `headers`.
		 * @param string      $type  `confirm`, `status-change` or `team-comment`.
		 * @param object      $row   The subscription.
		 * @param WP_Post     $item  The item.
		 */
		$email = apply_filters( 'niroroadmap_notification_email', $email, $type, $row, $item );

		if ( ! is_array( $email ) || empty( $email['to'] ) ) {
			return false;
		}

		$from_name  = (string) niroroadmap_get_setting( 'notify_from_name' );
		$from_email = (string) niroroadmap_get_setting( 'notify_from_email' );

		$name = static function () use ( $from_name, $site ) {
			return '' !== $from_name ? $from_name : $site;
		};
		$from = static function ( $default ) use ( $from_email ) {
			return is_email( $from_email ) ? $from_email : $default;
		};
		$alt  = static function ( $mailer ) use ( $email ) {
			$mailer->AltBody = (string) ( $email['text'] ?? '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		};

		add_filter( 'wp_mail_from_name', $name );
		add_filter( 'wp_mail_from', $from );
		add_action( 'phpmailer_init', $alt );

		$sent = wp_mail( $email['to'], $email['subject'], $email['html'], $email['headers'] );

		remove_filter( 'wp_mail_from_name', $name );
		remove_filter( 'wp_mail_from', $from );
		remove_action( 'phpmailer_init', $alt );

		return (bool) $sent;
	}

	/**
	 * An email as HTML or plain text: the type's template inside the layout.
	 *
	 * @param string $type  Template name.
	 * @param array  $args  Template data.
	 * @param bool   $plain Plain text instead of HTML.
	 * @return string
	 */
	public static function render( $type, $args, $plain ) {
		$args['content'] = self::template( $type, $args, $plain );

		return self::template( 'layout', $args, $plain );
	}

	/**
	 * Render one template; a theme overrides it with `niroroadmap/emails/{name}.php`.
	 */
	private static function template( $name, $args, $plain ) {
		$path = locate_template( 'niroroadmap/emails/' . $name . '.php' );
		$path = $path ? $path : NIROROADMAP_PLUGIN_DIR . 'views/emails/' . $name . '.php';

		/**
		 * Filters the template file of a subscriber email.
		 *
		 * @param string $path  Template file.
		 * @param string $name  `layout`, `confirm`, `status-change` or `team-comment`.
		 * @param bool   $plain Whether the plain-text version is rendered.
		 */
		$path = (string) apply_filters( 'niroroadmap_email_template', $path, $name, $plain );

		if ( ! is_readable( $path ) ) {
			return '';
		}

		ob_start();
		include $path;

		return trim( (string) ob_get_clean() );
	}

	private static function comments_on() {
		return Subscriber::enabled() && niroroadmap_get_setting( 'notify_comments' ) && Comment::enabled();
	}

	/**
	 * An approved comment by someone shown with the "Team" badge.
	 */
	private static function is_team_comment( $comment ) {
		return '1' === (string) $comment->comment_approved
			&& in_array( $comment->comment_type, array( '', 'comment' ), true )
			&& $comment->user_id
			&& user_can( (int) $comment->user_id, 'edit_posts' );
	}

	/**
	 * The name of the status an item has now, or ''.
	 */
	private static function current_status( $item_id ) {
		$terms = get_the_terms( $item_id, 'niroroadmap_status' );

		return is_array( $terms ) && $terms ? $terms[0]->name : '';
	}

	/**
	 * The status an item had before the first change after a log row, or '' when it had none.
	 *
	 * @param object[] $history Status log rows, oldest first.
	 * @param int      $after   Log row the subscriber was last told about.
	 * @return string
	 */
	private static function status_before( $history, $after ) {
		foreach ( $history as $row ) {
			if ( (int) $row->id > $after ) {
				$term = $row->from_term ? get_term( (int) $row->from_term, 'niroroadmap_status' ) : null;

				return $term && ! is_wp_error( $term ) ? $term->name : $row->from_name;
			}
		}

		return '';
	}
}
