<?php
namespace NiroRoadmap\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings: one option array (`niroroadmap_settings`) described by a single schema.
 *
 * The schema drives the defaults, the typed getter, the server-side sanitizing and the admin
 * form, so a setting can't exist in one place and be forgotten in another.
 */
class Settings {

	const OPTION = 'niroroadmap_settings';

	const DEFAULT_ACCENT = '#2563eb';

	/**
	 * Settings tabs.
	 *
	 * @return array<string,string> Tab slug => label.
	 */
	public static function tabs() {
		return array(
			'general'    => __( 'General', 'niroroadmap' ),
			'voting'     => __( 'Voting', 'niroroadmap' ),
			'comments'   => __( 'Comments', 'niroroadmap' ),
			'submissions' => __( 'Submissions', 'niroroadmap' ),
			'notifications' => __( 'Notifications', 'niroroadmap' ),
			'toolbar'    => __( 'Toolbar', 'niroroadmap' ),
			'views'      => __( 'Views', 'niroroadmap' ),
			'appearance' => __( 'Appearance', 'niroroadmap' ),
			'advanced'   => __( 'Advanced', 'niroroadmap' ),
		);
	}

	/**
	 * The settings schema.
	 *
	 * Keys per field: `tab`, `type` (checkbox|select|color|number|textarea|email|text), `label`,
	 * `description`, `default` (value or Closure), `options` (array or Closure, selects only),
	 * `cast` (`int` for selects holding IDs), `min` / `max` (numbers only), `placeholder` (email, text).
	 *
	 * @return array<string,array>
	 */
	public static function fields() {
		static $fields = null;

		if ( null !== $fields ) {
			return $fields;
		}

		$fields = array(
			'roadmap_page'        => array(
				'tab'         => 'general',
				'type'        => 'select',
				'cast'        => 'int',
				'label'       => __( 'Roadmap page', 'niroroadmap' ),
				'description' => __( 'The page that shows your roadmap. NiroRoadmap created one when you activated the plugin. A board appears on any page that has the Roadmap block or the [niroroadmap] shortcode, so you can also use your own page.', 'niroroadmap' ),
				// Installs from before the Settings page stored this in a hidden option.
				'default'     => function () {
					return (int) get_option( 'niroroadmap_page_id' );
				},
				'options'     => function () {
					$options = array( 0 => __( '— None —', 'niroroadmap' ) );

					foreach ( get_pages( array( 'post_status' => 'publish,private,draft' ) ) as $page ) {
						$options[ $page->ID ] = $page->post_title ? $page->post_title : sprintf( /* translators: %d: page ID. */ __( '(no title) #%d', 'niroroadmap' ), $page->ID );
					}

					return $options;
				},
			),
			'default_product'     => array(
				'tab'         => 'general',
				'type'        => 'select',
				'cast'        => 'int',
				'label'       => __( 'Default product', 'niroroadmap' ),
				'description' => __( 'The product shown on the board when the shortcode or block does not name one. Choose All products to show every item. Products are managed under NiroRoadmap → Products.', 'niroroadmap' ),
				'default'     => 0,
				'options'     => function () {
					$options = array( 0 => __( 'All products', 'niroroadmap' ) );
					$terms   = get_terms(
						array(
							'taxonomy'   => 'niroroadmap_product',
							'hide_empty' => false,
						)
					);

					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) {
							$options[ $term->term_id ] = $term->name;
						}
					}

					return $options;
				},
			),
			'stage_links'         => array(
				'tab'         => 'general',
				'type'        => 'checkbox',
				'label'       => __( 'Link status names to their archive page', 'niroroadmap' ),
				'description' => __( 'Turns each column title into a link to a page listing the items with that status. Off by default; the board itself looks the same either way.', 'niroroadmap' ),
				'default'     => false,
			),
			'show_vote_counts'    => array(
				'tab'         => 'general',
				'type'        => 'checkbox',
				'label'       => __( 'Show vote counts', 'niroroadmap' ),
				'description' => __( 'Shows the number of votes on each card and in the item popup. When off, counts are also left out of the public API and the "Most votes" sort is not offered. Voting still works. You can also hide the counts of a single item from its Roadmap details box.', 'niroroadmap' ),
				'default'     => true,
			),
			'show_tags'           => array(
				'tab'         => 'general',
				'type'        => 'checkbox',
				'label'       => __( 'Show tags', 'niroroadmap' ),
				'description' => __( 'Shows an item\'s tags on its card and in its popup. When off, the tag filter in the toolbar is not offered either.', 'niroroadmap' ),
				'default'     => true,
			),
			'show_target'         => array(
				'tab'         => 'general',
				'type'        => 'checkbox',
				'label'       => __( 'Show an item\'s target date or quarter in its popup', 'niroroadmap' ),
				'description' => __( 'The target is set on each item. It also appears in the List and Timeline views, and the Timeline is only offered when this is on. Release date, version and link are always shown when filled in.', 'niroroadmap' ),
				'default'     => false,
			),
			'show_history'        => array(
				'tab'         => 'general',
				'type'        => 'checkbox',
				'label'       => __( 'Show an item\'s status timeline in its popup', 'niroroadmap' ),
				'description' => __( 'For example "Under Review → Planned (Oct 2) → In Progress (Oct 20)". Shows dates only, never who moved it.', 'niroroadmap' ),
				'default'     => false,
			),
			'show_downvote'       => array(
				'tab'         => 'general',
				'type'        => 'checkbox',
				'label'       => __( 'Show the downvote button', 'niroroadmap' ),
				'description' => __( 'When off, downvotes are also rejected by the server.', 'niroroadmap' ),
				'default'     => true,
			),
			'vote_who'            => array(
				'tab'         => 'voting',
				'type'        => 'select',
				'label'       => __( 'Who can vote', 'niroroadmap' ),
				'description' => __( 'Everyone: no account needed, and each visitor gets one vote per item. Logged-in users only: votes from visitors who are not logged in are rejected by the server.', 'niroroadmap' ),
				'default'     => 'everyone',
				'options'     => function () {
					return array(
						'everyone'  => __( 'Everyone', 'niroroadmap' ),
						'logged_in' => __( 'Logged-in users only', 'niroroadmap' ),
					);
				},
			),
			'allow_vote_change'   => array(
				'tab'         => 'voting',
				'type'        => 'checkbox',
				'label'       => __( 'Let voters change their vote', 'niroroadmap' ),
				'description' => __( 'When off, a vote is final. Each visitor gets one vote per item.', 'niroroadmap' ),
				'default'     => false,
			),
			'show_downvotes_to'   => array(
				'tab'         => 'voting',
				'type'        => 'select',
				'label'       => __( 'Show downvote counts to', 'niroroadmap' ),
				'description' => __( 'Only affects the downvote count, not the button. With "Administrators only", visitors can still downvote but never see the number. Has no effect when the downvote button or vote counts are turned off (General tab).', 'niroroadmap' ),
				'default'     => 'everyone',
				'options'     => function () {
					return array(
						'everyone' => __( 'Everyone', 'niroroadmap' ),
						'admins'   => __( 'Administrators only', 'niroroadmap' ),
					);
				},
			),
			'comments_enabled'    => array(
				'tab'         => 'comments',
				'type'        => 'checkbox',
				'label'       => __( 'Let visitors comment on items', 'niroroadmap' ),
				'description' => __( 'Comments appear in the item popup and are moderated like any WordPress comment (Settings → Discussion, Comments screen, spam plugins). To close one item, use its "Discussion" box on the edit screen.', 'niroroadmap' ),
				'default'     => false,
			),
			'comments_login'      => array(
				'tab'         => 'comments',
				'type'        => 'checkbox',
				'label'       => __( 'Require login to comment', 'niroroadmap' ),
				'description' => __( 'Also on when Settings → Discussion requires registered users.', 'niroroadmap' ),
				'default'     => false,
			),
			'comments_order'      => array(
				'tab'         => 'comments',
				'type'        => 'select',
				'label'       => __( 'Comment order', 'niroroadmap' ),
				'description' => __( 'The order of comments in an item\'s popup. Replies stay under the comment they answer.', 'niroroadmap' ),
				'default'     => 'oldest',
				'options'     => function () {
					return array(
						'oldest' => __( 'Oldest first', 'niroroadmap' ),
						'newest' => __( 'Newest first', 'niroroadmap' ),
					);
				},
			),
			'comments_auto_close' => array(
				'tab'         => 'comments',
				'type'        => 'checkbox',
				'label'       => __( 'Close comments when an item is moved to Completed', 'niroroadmap' ),
				'description' => __( 'Comments are not reopened if the item is moved back.', 'niroroadmap' ),
				'default'     => false,
			),
			'submissions_enabled' => array(
				'tab'         => 'submissions',
				'type'        => 'checkbox',
				'label'       => __( 'Show a "Suggest an idea" button on boards', 'niroroadmap' ),
				'description' => __( 'The default for every board. Override it per board with [niroroadmap submissions="yes"] or [niroroadmap submissions="no"], or with the block\'s sidebar option. Ideas are stored as Pending and stay hidden until you publish them.', 'niroroadmap' ),
				'default'     => false,
			),
			'submissions_login'   => array(
				'tab'         => 'submissions',
				'type'        => 'checkbox',
				'label'       => __( 'Only logged-in users can suggest ideas', 'niroroadmap' ),
				'description' => __( 'When off, anyone can suggest an idea, with spam protection (a hidden field, a minimum fill-in time and a rate limit). When on, visitors who are not logged in are asked to log in first.', 'niroroadmap' ),
				'default'     => false,
			),
			'submissions_identity' => array(
				'tab'         => 'submissions',
				'type'        => 'select',
				'label'       => __( 'Ask visitors for their name and email', 'niroroadmap' ),
				'description' => __( 'Logged-in users are never asked. The email is kept private: it is never shown on the board or in the public API.', 'niroroadmap' ),
				'default'     => 'optional',
				'options'     => function () {
					return array(
						'off'      => __( 'Don\'t ask', 'niroroadmap' ),
						'optional' => __( 'Ask, but optional', 'niroroadmap' ),
						'required' => __( 'Ask, and require both', 'niroroadmap' ),
					);
				},
			),
			'submissions_status'  => array(
				'tab'         => 'submissions',
				'type'        => 'select',
				'cast'        => 'int',
				'label'       => __( 'Status for new ideas', 'niroroadmap' ),
				'description' => __( 'Applied when an idea is submitted, so it lands in the right column once you publish it.', 'niroroadmap' ),
				'default'     => function () {
					$term = get_term_by( 'slug', 'under-review', 'niroroadmap_status' );

					return $term ? (int) $term->term_id : 0;
				},
				'options'     => function () {
					$options = array( 0 => __( '— None (unassigned) —', 'niroroadmap' ) );
					$terms   = get_terms(
						array(
							'taxonomy'   => 'niroroadmap_status',
							'hide_empty' => false,
						)
					);

					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) {
							$options[ $term->term_id ] = $term->name;
						}
					}

					return $options;
				},
			),
			'submissions_auto_vote' => array(
				'tab'         => 'submissions',
				'type'        => 'checkbox',
				'label'       => __( 'Count the submitter\'s own upvote', 'niroroadmap' ),
				'description' => __( 'Skipped when voting needs a login and the submitter isn\'t logged in.', 'niroroadmap' ),
				'default'     => true,
			),
			'submissions_notify'  => array(
				'tab'         => 'submissions',
				'type'        => 'checkbox',
				'label'       => __( 'Email me when an idea is submitted', 'niroroadmap' ),
				'description' => __( 'Sends an email with the idea and, if the visitor gave them, their name and email address. Choose where it goes in the next setting.', 'niroroadmap' ),
				'default'     => true,
			),
			'submissions_email'   => array(
				'tab'         => 'submissions',
				'type'        => 'email',
				'label'       => __( 'Send those emails to', 'niroroadmap' ),
				'description' => __( 'Leave empty to use the site\'s admin email address.', 'niroroadmap' ),
				'default'     => '',
			),
			'notify_enabled'      => array(
				'tab'         => 'notifications',
				'type'        => 'checkbox',
				'label'       => __( 'Let visitors subscribe to an item', 'niroroadmap' ),
				'description' => __( 'Adds a "Notify me" box to the item popup. Visitors confirm their address from an email first; then they get an email when the item moves to another status. Every email has an unsubscribe link. When off, nothing is offered and nothing is sent.', 'niroroadmap' ),
				'default'     => false,
			),
			'notify_comments'     => array(
				'tab'         => 'notifications',
				'type'        => 'checkbox',
				'label'       => __( 'Also email subscribers when your team comments', 'niroroadmap' ),
				'description' => __( 'Sent for approved comments by users who can edit posts (shown with a "Team" badge). Needs comments to be turned on.', 'niroroadmap' ),
				'default'     => false,
			),
			'notify_from_name'    => array(
				'tab'         => 'notifications',
				'type'        => 'text',
				'label'       => __( 'From name', 'niroroadmap' ),
				'description' => __( 'The sender name on these emails. Leave empty to use the site title.', 'niroroadmap' ),
				'default'     => '',
				'placeholder' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
			'notify_from_email'   => array(
				'tab'         => 'notifications',
				'type'        => 'email',
				'label'       => __( 'From address', 'niroroadmap' ),
				'description' => __( 'The sender address on these emails. Leave empty to use the WordPress default. Use an address on your own domain so the emails are not marked as spam.', 'niroroadmap' ),
				'default'     => '',
				'placeholder' => '',
			),
			'toolbar_enabled'     => array(
				'tab'         => 'toolbar',
				'type'        => 'checkbox',
				'label'       => __( 'Show a search, sort and filter toolbar above boards', 'niroroadmap' ),
				'description' => __( 'The default for every board. Override it per board with [niroroadmap toolbar="yes"] or [niroroadmap toolbar="no"], or with the block\'s sidebar. A board without a toolbar loads no extra script or styles.', 'niroroadmap' ),
				'default'     => false,
			),
			'toolbar_sort'        => array(
				'tab'         => 'toolbar',
				'type'        => 'select',
				'label'       => __( 'Initial sort', 'niroroadmap' ),
				'description' => __( 'Sorting applies inside each column. "Most votes" needs vote counts to be shown, and "Most commented" needs comments turned on; otherwise the board falls back to manual order. Editors can\'t drag cards while a sort or filter is active.', 'niroroadmap' ),
				'default'     => 'manual',
				'options'     => function () {
					return \NiroRoadmap\Model\Toolbar::sort_labels();
				},
			),
			'toolbar_filter_search' => array(
				'tab'         => 'toolbar',
				'type'        => 'checkbox',
				'label'       => __( 'Offer a search box', 'niroroadmap' ),
				'description' => __( 'Lets visitors type to find items by title. Matching words are highlighted.', 'niroroadmap' ),
				'default'     => true,
			),
			'toolbar_filter_tag'  => array(
				'tab'         => 'toolbar',
				'type'        => 'checkbox',
				'label'       => __( 'Offer a tag filter', 'niroroadmap' ),
				'description' => __( 'Not shown when tags are hidden on the board.', 'niroroadmap' ),
				'default'     => true,
			),
			'toolbar_filter_product' => array(
				'tab'         => 'toolbar',
				'type'        => 'checkbox',
				'label'       => __( 'Offer a product filter', 'niroroadmap' ),
				'description' => __( 'Only when the board has items from more than one product and isn\'t limited to one.', 'niroroadmap' ),
				'default'     => true,
			),
			'view_default'        => array(
				'tab'         => 'views',
				'type'        => 'select',
				'label'       => __( 'Default view', 'niroroadmap' ),
				'description' => __( 'The view a board opens in. Override it per board with [niroroadmap view="list"], or with the block\'s sidebar. The timeline needs "Show an item\'s target date or quarter" (General tab) to be on; without it the board falls back to the Board.', 'niroroadmap' ),
				'default'     => 'board',
				'options'     => function () {
					return \NiroRoadmap\Model\Views::view_labels();
				},
			),
			'view_switcher'       => array(
				'tab'         => 'views',
				'type'        => 'checkbox',
				'label'       => __( 'Let visitors switch between Board, List and Timeline', 'niroroadmap' ),
				'description' => __( 'The default for every board. Override it per board with [niroroadmap switcher="yes"] or [niroroadmap switcher="no"]. The visitor\'s last choice is remembered, and the address (?nr_view=timeline) can be shared. A board without a switcher only puts its own view in the page.', 'niroroadmap' ),
				'default'     => false,
			),
			'view_mobile_list'    => array(
				'tab'         => 'views',
				'type'        => 'checkbox',
				'label'       => __( 'Open boards as a list on narrow screens', 'niroroadmap' ),
				'description' => __( 'Recommended: a list is easier to read on a phone than many columns. A visitor who picked a view themselves keeps it.', 'niroroadmap' ),
				'default'     => false,
			),
			'view_timeline_group' => array(
				'tab'         => 'views',
				'type'        => 'select',
				'label'       => __( 'Group the timeline', 'niroroadmap' ),
				'description' => __( 'Override it per board with [niroroadmap group="month"]. Items without a target are listed last, under "Later / Unscheduled".', 'niroroadmap' ),
				'default'     => 'quarter',
				'options'     => function () {
					return \NiroRoadmap\Model\Views::group_labels();
				},
			),
			'board_per_column'    => array(
				'tab'         => 'views',
				'type'        => 'number',
				'label'       => __( 'Max items per column', 'niroroadmap' ),
				'description' => __( 'How many items each Board column shows before a "Load more" button. The number at the top of a column always counts every item. Override it per board with [niroroadmap per_column="20"], or with the block\'s sidebar. Use 0 to show every item.', 'niroroadmap' ),
				'default'     => 10,
				'min'         => 0,
				'max'         => 500,
			),
			'color_scheme'        => array(
				'tab'         => 'appearance',
				'type'        => 'select',
				'label'       => __( 'Color scheme', 'niroroadmap' ),
				'description' => __( '"Auto" follows the visitor\'s device setting.', 'niroroadmap' ),
				'default'     => 'light',
				'options'     => function () {
					return array(
						'light' => __( 'Light', 'niroroadmap' ),
						'dark'  => __( 'Dark', 'niroroadmap' ),
						'auto'  => __( 'Auto', 'niroroadmap' ),
					);
				},
			),
			'accent_color'        => array(
				'tab'         => 'appearance',
				'type'        => 'color',
				'label'       => __( 'Accent color', 'niroroadmap' ),
				'description' => __( 'Used for buttons, active votes, links and highlights on the board. Column colors are set per status under NiroRoadmap → Statuses.', 'niroroadmap' ),
				'default'     => self::DEFAULT_ACCENT,
			),
			'card_radius'         => array(
				'tab'         => 'appearance',
				'type'        => 'number',
				'label'       => __( 'Corner radius (px)', 'niroroadmap' ),
				'description' => __( 'How rounded the corners of cards and the popup are, in pixels. Between 0 (square) and 32. The default is 12.', 'niroroadmap' ),
				'default'     => 12,
				'min'         => 0,
				'max'         => 32,
			),
			'custom_css'          => array(
				'tab'         => 'appearance',
				'type'        => 'textarea',
				'label'       => __( 'Custom CSS', 'niroroadmap' ),
				'description' => __( 'Extra CSS for the board, loaded only on pages that show the roadmap. HTML tags are removed. To restyle the board, override the CSS variables such as --nr-accent and --nr-radius on .nr-kanban-columns.', 'niroroadmap' ),
				'default'     => '',
			),
			'delete_on_uninstall' => array(
				'tab'         => 'advanced',
				'type'        => 'checkbox',
				'label'       => __( 'Delete all data when the plugin is uninstalled', 'niroroadmap' ),
				'description' => __( 'Removes roadmap items (with their votes, comments and subscribers), statuses, products, tags and these settings. The Roadmap page is kept. When off, everything is kept.', 'niroroadmap' ),
				'default'     => false,
			),
		);

		return $fields;
	}

	/**
	 * Default value of a setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed Null for an unknown key.
	 */
	public static function default_for( $key ) {
		$fields = self::fields();

		if ( ! isset( $fields[ $key ] ) ) {
			return null;
		}

		$default = $fields[ $key ]['default'];

		return $default instanceof \Closure ? self::cast( $fields[ $key ], $default() ) : $default;
	}

	/**
	 * Get a setting.
	 *
	 * The `niroroadmap_setting_{$key}` filter has the last word, so code can still override
	 * whatever the site owner picked.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Returned for a key that isn't in the schema.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$fields = self::fields();

		if ( ! isset( $fields[ $key ] ) ) {
			return $default;
		}

		$saved = get_option( self::OPTION, array() );
		$value = is_array( $saved ) && array_key_exists( $key, $saved ) ? $saved[ $key ] : self::default_for( $key );
		$value = self::cast( $fields[ $key ], $value );

		/**
		 * Filters a setting value.
		 *
		 * @param mixed  $value The setting value.
		 * @param string $key   The setting key.
		 */
		return apply_filters( "niroroadmap_setting_{$key}", $value, $key );
	}

	/**
	 * Save one setting, bypassing the form (used internally, e.g. by the installer).
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value New value. Must already be valid.
	 */
	public static function update( $key, $value ) {
		if ( ! isset( self::fields()[ $key ] ) ) {
			return;
		}

		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$saved[ $key ] = $value;

		update_option( self::OPTION, $saved );
	}

	/**
	 * Cast a stored value to the type its field promises.
	 */
	private static function cast( $field, $value ) {
		if ( 'checkbox' === $field['type'] ) {
			return (bool) $value;
		}

		if ( 'number' === $field['type'] || 'int' === ( $field['cast'] ?? '' ) ) {
			return (int) $value;
		}

		return (string) $value;
	}

	/**
	 * Validate and sanitize a submitted settings form.
	 *
	 * Every field that is present gets validated, so the result is safe to store whatever the
	 * input was. A field that fails is rejected: it keeps its saved value and reports an error.
	 * Fields that are absent keep their saved value too, except unchecked checkboxes of the
	 * submitted tab (a browser sends nothing for those).
	 *
	 * WordPress can run this callback twice for one save (the first time the option is stored),
	 * the second time on the already-clean result, so it has to give the same answer on its own
	 * output.
	 *
	 * @param mixed $input The submitted `niroroadmap_settings` array.
	 * @return array The option value to store.
	 */
	public static function sanitize( $input ) {
		// The settings-error functions live in an admin include. On the settings page they're
		// already loaded; anywhere else (WP-CLI, tests, a plugin saving a setting) they're not.
		if ( ! function_exists( 'add_settings_error' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}

		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$input   = is_array( $input ) ? $input : array();
		$tab     = isset( $input['_tab'] ) && is_string( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		$clean  = $current;
		$errors = 0;

		foreach ( self::fields() as $key => $field ) {
			if ( 'checkbox' === $field['type'] ) {
				if ( $field['tab'] === $tab || array_key_exists( $key, $input ) ) {
					$clean[ $key ] = ! empty( $input[ $key ] );
				}
				continue;
			}

			if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
				continue;
			}

			$value = self::sanitize_field( $field, (string) $input[ $key ] );

			if ( null === $value ) {
				++$errors;
				add_settings_error(
					self::OPTION,
					"niroroadmap_invalid_{$key}",
					/* translators: %s: setting label. */
					sprintf( __( 'Invalid value for "%s". It was not changed.', 'niroroadmap' ), $field['label'] ),
					'error'
				);
				continue;
			}

			$clean[ $key ] = $value;
		}

		// On the second pass nothing is invalid any more, so don't announce success next to the first pass's errors.
		if ( ! $errors && ! wp_list_filter( get_settings_errors( self::OPTION ), array( 'type' => 'error' ) ) ) {
			add_settings_error( self::OPTION, 'niroroadmap_saved', __( 'Settings saved.', 'niroroadmap' ), 'success' );
		}

		return $clean;
	}

	/**
	 * Sanitize one non-checkbox value.
	 *
	 * @return mixed The clean value, or null if it's invalid.
	 */
	private static function sanitize_field( $field, $value ) {
		switch ( $field['type'] ) {
			case 'select':
				$options = $field['options']();

				foreach ( array_keys( $options ) as $option ) {
					if ( (string) $option === $value ) {
						return 'int' === ( $field['cast'] ?? '' ) ? (int) $option : (string) $option;
					}
				}

				return null;

			case 'color':
				$color = sanitize_hex_color( $value );

				return $color ? $color : null;

			case 'email':
				// Empty is valid: it means "use the admin email".
				$email = '' === trim( $value ) ? '' : sanitize_email( $value );

				return '' === $email || is_email( $email ) ? $email : null;

			case 'number':
				if ( ! preg_match( '/^\d+$/', $value ) ) {
					return null;
				}

				$number = (int) $value;

				return $number >= $field['min'] && $number <= $field['max'] ? $number : null;

			case 'textarea':
				return trim( wp_strip_all_tags( $value ) );

			case 'text':
				return mb_substr( trim( sanitize_text_field( $value ) ), 0, 100 );
		}

		return null;
	}

	/**
	 * CSS that applies the Appearance settings, to be added after the public stylesheet.
	 *
	 * @return string
	 */
	public static function inline_css() {
		$accent = sanitize_hex_color( self::get( 'accent_color' ) );
		$accent = $accent ? $accent : self::DEFAULT_ACCENT;
		$radius = max( 0, min( 32, (int) self::get( 'card_radius' ) ) );
		$scheme = self::get( 'color_scheme' );
		$root   = '.nr-board,.nr-kanban-columns,.nr-modal-overlay';
		$dark   = $root . '{--nr-bg:#111827;--nr-card:#1f2937;--nr-border:#374151;--nr-text:#f3f4f6;--nr-muted:#9ca3af}';

		$css = $root . '{--nr-accent:' . $accent . ';--nr-radius:' . $radius . 'px}';

		if ( 'dark' === $scheme ) {
			$css .= $dark;
		} elseif ( 'auto' === $scheme ) {
			$css .= '@media (prefers-color-scheme:dark){' . $dark . '}';
		}

		return $css . "\n" . self::get( 'custom_css' );
	}
}
