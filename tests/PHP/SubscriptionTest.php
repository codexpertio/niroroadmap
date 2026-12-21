<?php
use NiroRoadmap\Model\Notification;
use NiroRoadmap\Model\Status_Log;
use NiroRoadmap\Model\Subscriber;
use PHPUnit\Framework\TestCase;

/**
 * Item subscriptions: double opt-in, one email per change, batches, unsubscribe and privacy tools.
 */
class SubscriptionTest extends TestCase {

	private $item_ids = array();

	private $term_ids = array();

	private $user_ids = array();

	private $mails = array();

	private $overrides = array();

	private $files = array();

	protected function setUp(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		wp_set_current_user( 0 );
		Status_Log::maybe_create_table();
		Subscriber::maybe_create_table();

		// Never send real mail; keep what would have been sent.
		add_filter(
			'pre_wp_mail',
			function ( $short, $atts ) {
				$this->mails[] = $atts;

				return true;
			},
			10,
			2
		);

		$this->set( 'notify_enabled', true );
		$this->set( 'notify_comments', false );
		$this->set( 'notify_from_name', '' );
		$this->set( 'notify_from_email', '' );
		$this->set( 'comments_enabled', true );
	}

	protected function tearDown(): void {
		foreach ( $this->item_ids as $id ) {
			wp_clear_scheduled_hook( Notification::STATUS_HOOK, array( $id ) );
			wp_delete_post( $id, true );
		}
		foreach ( $this->term_ids as $term_id ) {
			wp_delete_term( $term_id, 'niroroadmap_status' );
		}
		foreach ( $this->user_ids as $user_id ) {
			wp_delete_user( $user_id );
		}
		foreach ( $this->overrides as $hook => $callback ) {
			remove_filter( $hook, $callback );
		}
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'niroroadmap_notification_batch_size' );
		remove_all_filters( 'niroroadmap_notification_email' );
		remove_all_filters( 'niroroadmap_email_template' );
		wp_set_current_user( 0 );
	}

	/**
	 * Pin a setting for the duration of a test.
	 */
	private function set( $key, $value ) {
		$hook = "niroroadmap_setting_{$key}";

		if ( isset( $this->overrides[ $hook ] ) ) {
			remove_filter( $hook, $this->overrides[ $hook ] );
		}

		$this->overrides[ $hook ] = static function () use ( $value ) {
			return $value;
		};
		add_filter( $hook, $this->overrides[ $hook ] );
	}

	private function status( $name ) {
		$term = wp_insert_term( $name . ' ' . wp_generate_password( 6, false ), 'niroroadmap_status' );

		$this->term_ids[] = $term['term_id'];

		return (int) $term['term_id'];
	}

	private function item( $status, $post_status = 'publish' ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'niroroadmap_item',
				'post_status' => $post_status,
				'post_title'  => 'Dark mode',
			)
		);

		$this->item_ids[] = $id;
		wp_set_object_terms( $id, array( $status ), 'niroroadmap_status' );

		return $id;
	}

	private function move( $id, $status ) {
		wp_set_object_terms( $id, array( $status ), 'niroroadmap_status' );
	}

	private function confirmed( $id, $email ) {
		$row = Subscriber::subscribe( $id, $email );
		Subscriber::confirm( $row );

		return Subscriber::find( $row->id );
	}

	private function recipients() {
		return array_map(
			static function ( $mail ) {
				return is_array( $mail['to'] ) ? implode( ',', $mail['to'] ) : $mail['to'];
			},
			$this->mails
		);
	}

	public function test_guest_starts_unconfirmed_and_only_the_right_token_works() {
		$id  = $this->item( $this->status( 'Planned' ) );
		$row = Subscriber::subscribe( $id, 'Ada@Example.com' );

		$this->assertNull( $row->confirmed_at );
		$this->assertSame( 'ada@example.com', $row->email );
		$this->assertNull( Subscriber::verify( $row->id, str_repeat( '0', 32 ) ) );
		$this->assertNull( Subscriber::verify( $row->id, '' ) );
		$this->assertNotNull( Subscriber::verify( $row->id, $row->token ) );
	}

	public function test_subscribing_twice_keeps_one_row() {
		$id    = $this->item( $this->status( 'Planned' ) );
		$first = Subscriber::subscribe( $id, 'ada@example.com' );
		$again = Subscriber::subscribe( $id, 'ADA@example.com' );

		$this->assertSame( $first->id, $again->id );
		$this->assertCount( 1, Subscriber::for_item( $id ) );
	}

	public function test_invalid_email_is_refused() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->assertInstanceOf( WP_Error::class, Subscriber::subscribe( $id, 'not-an-email' ) );
		$this->assertSame( array(), Subscriber::for_item( $id ) );
	}

	public function test_logged_in_user_is_confirmed_at_once() {
		$id      = $this->item( $this->status( 'Planned' ) );
		$user_id = wp_insert_user(
			array(
				'user_login' => 'nr_sub_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'user_email' => 'nr_sub_' . wp_generate_password( 6, false ) . '@example.com',
			)
		);

		$this->user_ids[] = $user_id;
		$user             = get_userdata( $user_id );
		$row              = Subscriber::subscribe( $id, $user->user_email, $user_id, true );

		$this->assertNotNull( $row->confirmed_at );
		$this->assertSame( (int) $row->id, (int) Subscriber::for_user( $id, $user_id )->id );
	}

	public function test_confirmation_email_carries_the_confirm_link() {
		$id  = $this->item( $this->status( 'Planned' ) );
		$row = Subscriber::subscribe( $id, 'ada@example.com' );

		$this->assertTrue( Notification::send_confirmation( $row, get_post( $id ) ) );
		$this->assertSame( array( 'ada@example.com' ), $this->recipients() );
		$this->assertStringContainsString( 'nr_subscription=confirm', $this->mails[0]['message'] );
		$this->assertStringContainsString( $row->token, $this->mails[0]['message'] );
	}

	public function test_status_change_mails_confirmed_subscribers_once() {
		$planned = $this->status( 'Planned' );
		$id      = $this->item( $planned );

		$this->confirmed( $id, 'ada@example.com' );
		Subscriber::subscribe( $id, 'unconfirmed@example.com' );

		$this->move( $id, $this->status( 'Shipped' ) );

		$this->assertSame( 1, Notification::send_status( $id ) );
		$this->assertSame( array( 'ada@example.com' ), $this->recipients() );
		$this->assertStringContainsString( 'nr_subscription=unsubscribe', $this->mails[0]['message'] );
		$this->assertContains( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $this->mails[0]['headers'] );

		// The same change is never mailed twice.
		$this->assertSame( 0, Notification::send_status( $id ) );
		$this->assertCount( 1, $this->mails );
	}

	public function test_changes_before_subscribing_are_not_mailed() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->move( $id, $this->status( 'Shipped' ) );
		$this->confirmed( $id, 'ada@example.com' );

		$this->assertSame( 0, Notification::send_status( $id ) );
	}

	public function test_a_move_undone_before_sending_mails_nothing() {
		$planned = $this->status( 'Planned' );
		$id      = $this->item( $planned );

		$this->confirmed( $id, 'ada@example.com' );
		$this->move( $id, $this->status( 'Shipped' ) );
		$this->move( $id, $planned );

		$this->assertSame( 0, Notification::send_status( $id ) );
		$this->assertSame( 0, Notification::send_status( $id ) );
	}

	public function test_email_names_the_old_and_new_status() {
		$planned = $this->status( 'Planned' );
		$shipped = $this->status( 'Shipped' );
		$id      = $this->item( $planned );

		$this->confirmed( $id, 'ada@example.com' );
		$this->move( $id, $this->status( 'Building' ) );
		$this->move( $id, $shipped );

		Notification::send_status( $id );

		$this->assertStringContainsString( get_term( $planned )->name, $this->mails[0]['message'] );
		$this->assertStringContainsString( get_term( $shipped )->name, $this->mails[0]['message'] );
		$this->assertStringContainsString( get_term( $shipped )->name, $this->mails[0]['subject'] );
	}

	public function test_private_and_draft_items_are_not_mailed() {
		$id = $this->item( $this->status( 'Planned' ), 'draft' );

		$this->confirmed( $id, 'ada@example.com' );
		$this->move( $id, $this->status( 'Shipped' ) );

		$this->assertSame( 0, Notification::send_status( $id ) );
	}

	public function test_large_lists_are_sent_in_batches() {
		add_filter(
			'niroroadmap_notification_batch_size',
			static function () {
				return 2;
			}
		);

		$id = $this->item( $this->status( 'Planned' ) );

		foreach ( array( 'a', 'b', 'c' ) as $name ) {
			$this->confirmed( $id, "{$name}@example.com" );
		}

		$this->move( $id, $this->status( 'Shipped' ) );
		wp_clear_scheduled_hook( Notification::STATUS_HOOK, array( $id ) );

		$this->assertSame( 2, Notification::send_status( $id ) );
		$this->assertNotFalse( wp_next_scheduled( Notification::STATUS_HOOK, array( $id ) ) );
		$this->assertSame( 1, Notification::send_status( $id ) );
		$this->assertSame( array( 'a@example.com', 'b@example.com', 'c@example.com' ), $this->recipients() );
	}

	public function test_a_change_is_queued_once_per_item() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->confirmed( $id, 'ada@example.com' );
		$this->move( $id, $this->status( 'Building' ) );
		$first = wp_next_scheduled( Notification::STATUS_HOOK, array( $id ) );
		$this->move( $id, $this->status( 'Shipped' ) );

		$this->assertNotFalse( $first );
		$this->assertSame( $first, wp_next_scheduled( Notification::STATUS_HOOK, array( $id ) ) );
		$this->assertSame( 1, $this->scheduled( $id ) );
	}

	public function test_nothing_is_queued_or_sent_when_turned_off() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->confirmed( $id, 'ada@example.com' );
		$this->set( 'notify_enabled', false );
		$this->move( $id, $this->status( 'Shipped' ) );

		$this->assertFalse( wp_next_scheduled( Notification::STATUS_HOOK, array( $id ) ) );
		$this->assertSame( 0, Notification::send_status( $id ) );
	}

	public function test_items_without_subscribers_queue_nothing() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->move( $id, $this->status( 'Shipped' ) );

		$this->assertFalse( wp_next_scheduled( Notification::STATUS_HOOK, array( $id ) ) );
	}

	public function test_unsubscribe_and_unsubscribe_all() {
		$one = $this->item( $this->status( 'Planned' ) );
		$two = $this->item( $this->status( 'Planned' ) );
		$row = $this->confirmed( $one, 'ada@example.com' );

		$this->confirmed( $two, 'ada@example.com' );
		$this->confirmed( $two, 'bob@example.com' );

		$this->assertTrue( Subscriber::delete( $row->id ) );
		$this->assertSame( 0, Subscriber::count( $one ) );
		$this->assertSame( 1, Subscriber::delete_email( 'ADA@example.com' ) );
		$this->assertSame( array( 'bob@example.com' ), wp_list_pluck( Subscriber::for_item( $two ), 'email' ) );
	}

	public function test_deleting_an_item_deletes_its_subscribers() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->confirmed( $id, 'ada@example.com' );
		wp_delete_post( $id, true );

		$this->assertSame( array(), Subscriber::for_email( 'ada@example.com' ) );
	}

	public function test_personal_data_exporter_and_eraser() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->confirmed( $id, 'ada@example.com' );

		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );

		$this->assertArrayHasKey( 'niroroadmap-subscriptions', $exporters );
		$this->assertArrayHasKey( 'niroroadmap-subscriptions', $erasers );

		$export = call_user_func( $exporters['niroroadmap-subscriptions']['callback'], 'ada@example.com', 1 );
		$this->assertCount( 1, $export['data'] );
		$this->assertSame( 'Dark mode', $export['data'][0]['data'][0]['value'] );

		$erase = call_user_func( $erasers['niroroadmap-subscriptions']['callback'], 'ada@example.com', 1 );
		$this->assertTrue( $erase['items_removed'] );
		$this->assertSame( array(), Subscriber::for_email( 'ada@example.com' ) );
	}

	public function test_email_can_be_filtered_or_cancelled() {
		$id = $this->item( $this->status( 'Planned' ) );

		$this->confirmed( $id, 'ada@example.com' );
		add_filter( 'niroroadmap_notification_email', '__return_false' );
		$this->move( $id, $this->status( 'Shipped' ) );

		$this->assertSame( 0, Notification::send_status( $id ) );
		$this->assertSame( array(), $this->mails );
	}

	public function test_template_can_be_replaced() {
		$file          = wp_tempnam( 'nr-email' );
		$this->files[] = $file;
		file_put_contents( $file, '<?php echo "CUSTOM " . ( $plain ? "TEXT" : "HTML" );' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

		add_filter(
			'niroroadmap_email_template',
			static function ( $path, $name ) use ( $file ) {
				return 'status-change' === $name ? $file : $path;
			},
			10,
			2
		);

		$args = array(
			'type'                => 'status-change',
			'site_name'           => 'Site',
			'item_title'          => 'Dark mode',
			'item_url'            => 'https://example.com/roadmap/',
			'unsubscribe_url'     => 'https://example.com/?u',
			'unsubscribe_all_url' => 'https://example.com/?all',
			'old_status'          => 'Planned',
			'new_status'          => 'Shipped',
		);

		$this->assertStringContainsString( 'CUSTOM HTML', Notification::render( 'status-change', $args, false ) );
		$this->assertStringContainsString( 'CUSTOM TEXT', Notification::render( 'status-change', $args, true ) );
	}

	public function test_plain_text_version_has_no_markup() {
		$args = array(
			'type'                => 'status-change',
			'site_name'           => 'Site & Co',
			'item_title'          => 'Fish & chips',
			'item_url'            => 'https://example.com/roadmap/',
			'unsubscribe_url'     => 'https://example.com/?u',
			'unsubscribe_all_url' => 'https://example.com/?all',
			'old_status'          => 'Planned',
			'new_status'          => 'Shipped',
		);

		$text = Notification::render( 'status-change', $args, true );

		$this->assertStringNotContainsString( '<', $text );
		$this->assertStringContainsString( 'Fish & chips', $text );
		$this->assertStringContainsString( 'https://example.com/?all', $text );
	}

	public function test_team_comments_mail_subscribers_but_not_the_commenter() {
		$this->set( 'notify_comments', true );

		$id       = $this->item( $this->status( 'Planned' ) );
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'nr_team_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'user_email' => 'team_' . wp_generate_password( 6, false ) . '@example.com',
				'role'       => 'editor',
			)
		);

		$this->user_ids[] = $admin_id;
		$admin            = get_userdata( $admin_id );

		$this->confirmed( $id, 'ada@example.com' );
		$this->confirmed( $id, $admin->user_email );

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => $id,
				'comment_content'      => 'Shipping next week.',
				'comment_approved'     => 1,
				'user_id'              => $admin_id,
				'comment_author'       => $admin->display_name,
				'comment_author_email' => $admin->user_email,
			)
		);

		$this->assertNotFalse( wp_next_scheduled( Notification::COMMENT_HOOK, array( $comment_id, 0 ) ) );
		wp_clear_scheduled_hook( Notification::COMMENT_HOOK, array( $comment_id, 0 ) );

		$this->assertSame( 1, Notification::send_comment( $comment_id ) );
		$this->assertSame( array( 'ada@example.com' ), $this->recipients() );
		$this->assertStringContainsString( 'Shipping next week.', $this->mails[0]['message'] );

		// Approving it again doesn't queue it again.
		wp_set_comment_status( $comment_id, 'hold' );
		wp_set_comment_status( $comment_id, 'approve' );
		$this->assertFalse( wp_next_scheduled( Notification::COMMENT_HOOK, array( $comment_id, 0 ) ) );
	}

	public function test_visitor_comments_queue_nothing() {
		$this->set( 'notify_comments', true );

		$id = $this->item( $this->status( 'Planned' ) );
		$this->confirmed( $id, 'ada@example.com' );

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => $id,
				'comment_content'      => 'Me too!',
				'comment_approved'     => 1,
				'comment_author'       => 'Visitor',
				'comment_author_email' => 'visitor@example.com',
			)
		);

		$this->assertFalse( wp_next_scheduled( Notification::COMMENT_HOOK, array( $comment_id, 0 ) ) );
		$this->assertSame( 0, Notification::send_comment( $comment_id ) );
	}

	/**
	 * Scheduled status events for an item.
	 */
	private function scheduled( $id ) {
		$count = 0;

		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks[ Notification::STATUS_HOOK ] ?? array() as $event ) {
				$count += array( $id ) === $event['args'] ? 1 : 0;
			}
		}

		return $count;
	}
}
