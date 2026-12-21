<?php
namespace NiroRoadmap\Controller\Common;

defined( 'ABSPATH' ) || exit;

use WP_REST_Server;
use NiroRoadmap\API\Comment;
use NiroRoadmap\API\Option;
use NiroRoadmap\API\Task;
use NiroRoadmap\API\Stage;
use NiroRoadmap\API\Submission;
use NiroRoadmap\API\Subscription;
use NiroRoadmap\Traits\Hook;
use NiroRoadmap\Traits\Auth;
use NiroRoadmap\Traits\Rest;

class API {

	use Hook;
	use Auth;
	use Rest;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'rest_api_init', array( $this, 'register_endpoints' ) );
	}

	public function register_endpoints() {

		/**
		 * Tasks related APIs
		 */
		register_rest_route(
			$this->namespace,
			'/tasks/(?P<id>\d+)/move',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Task(), 'move' ),
				'args'                => array(
					'id'    => array(
						'description' => __( 'The `task` ID', 'niroroadmap' ),
						'required'    => true,
					),
					'stage' => array(
						'description' => __( 'The `stage` ID', 'niroroadmap' ),
						'required'    => true,
					),
				),
				'permission_callback' => array( $this, 'can_move_task' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Task(), 'get' ),
				'args'                => array(
					'id' => array(
						'description' => __( 'The `task` ID', 'niroroadmap' ),
						'required'    => true,
					),
				),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/(?P<id>\d+)/vote',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Task(), 'vote' ),
				'args'                => array(
					'id'   => array(
						'description' => __( 'The `task` ID', 'niroroadmap' ),
						'required'    => true,
					),
					'type' => array(
						'description' => __( 'The vote type- upvote or downvote', 'niroroadmap' ),
						'required'    => true,
						'type'        => 'string',
						'enum'        => array( 'upvote', 'downvote' ),
					),
				),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/(?P<id>\d+)/comments',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Comment(), 'get' ),
				'args'                => array(
					'id'       => array(
						'description' => __( 'The `task` ID', 'niroroadmap' ),
						'required'    => true,
					),
					'page'     => array(
						'description' => __( 'The page of comments', 'niroroadmap' ),
						'type'        => 'integer',
						'default'     => 1,
					),
					'per_page' => array(
						'description' => __( 'Top-level comments per page (1-50)', 'niroroadmap' ),
						'type'        => 'integer',
						'default'     => 20,
					),
				),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/(?P<id>\d+)/comments',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Comment(), 'create' ),
				'args'                => array(
					'id'      => array(
						'description' => __( 'The `task` ID', 'niroroadmap' ),
						'required'    => true,
					),
					'content' => array(
						'description' => __( 'The comment text (plain text)', 'niroroadmap' ),
						'required'    => true,
						'type'        => 'string',
					),
					'parent'  => array(
						'description' => __( 'The comment being replied to', 'niroroadmap' ),
						'type'        => 'integer',
					),
					'name'    => array(
						'description' => __( 'The commenter name (guests)', 'niroroadmap' ),
						'type'        => 'string',
					),
					'email'   => array(
						'description' => __( 'The commenter email (guests)', 'niroroadmap' ),
						'type'        => 'string',
					),
					'website' => array(
						'description' => __( 'Leave empty. Spam trap.', 'niroroadmap' ),
						'type'        => 'string',
					),
				),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/(?P<id>\d+)/subscribe',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( new Subscription(), 'create' ),
					'args'                => array(
						'id'      => array(
							'description' => __( 'The `task` ID', 'niroroadmap' ),
							'required'    => true,
						),
						'email'   => array(
							'description' => __( 'The subscriber email (guests)', 'niroroadmap' ),
							'type'        => 'string',
						),
						'consent' => array(
							'description' => __( 'Whether the guest agreed to receive emails', 'niroroadmap' ),
							'type'        => 'boolean',
						),
						'website' => array(
							'description' => __( 'Leave empty. Spam trap.', 'niroroadmap' ),
							'type'        => 'string',
						),
					),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( new Subscription(), 'delete' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'The `task` ID', 'niroroadmap' ),
							'required'    => true,
						),
					),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Submission(), 'create' ),
				'args'                => array(
					'title'       => array(
						'description' => __( 'The idea title', 'niroroadmap' ),
						'required'    => true,
						'type'        => 'string',
					),
					'description' => array(
						'description' => __( 'The idea description (plain text)', 'niroroadmap' ),
						'type'        => 'string',
					),
					'product'     => array(
						'description'       => __( 'The product (term ID)', 'niroroadmap' ),
						'type'              => 'integer',
						// "— Choose —" sends an empty string, which means no product.
						'validate_callback' => static function ( $value ) {
							return '' === $value || rest_is_integer( $value );
						},
						'sanitize_callback' => 'absint',
					),
					'name'        => array(
						'description' => __( 'The submitter name', 'niroroadmap' ),
						'type'        => 'string',
					),
					'email'       => array(
						'description' => __( 'The submitter email (kept private)', 'niroroadmap' ),
						'type'        => 'string',
					),
					'elapsed'     => array(
						'description' => __( 'Milliseconds the form was open. Sent by the form.', 'niroroadmap' ),
						'type'        => 'integer',
					),
					'website'     => array(
						'description' => __( 'Leave empty. Spam trap.', 'niroroadmap' ),
						'type'        => 'string',
					),
				),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Submission(), 'search' ),
				'args'                => array(
					'q' => array(
						'description' => __( 'The text to look for', 'niroroadmap' ),
						'required'    => true,
						'type'        => 'string',
					),
				),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$this->namespace,
			'/tasks/order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Task(), 'order' ),
				'args'                => array(
					'order' => array(
						'description' => __( 'The order', 'niroroadmap' ),
						'required'    => true,
					),
				),
				'permission_callback' => array( $this, 'can_order_tasks' ),
			)
		);

		/**
		 * Stage related APIs
		 */
		register_rest_route(
			$this->namespace,
			'/stages/order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Stage(), 'order' ),
				'args'                => array(
					'order' => array(
						'description' => __( 'The order', 'niroroadmap' ),
						'required'    => true,
					),
				),
				'permission_callback' => array( $this, 'can_order_stages' ),
			)
		);

		/**
		 * Options related APIs
		 */
		register_rest_route(
			$this->namespace,
			'/option',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Option(), 'get' ),
				'args'                => array(
					'key' => array(
						'description' => __( 'The option `key` name', 'niroroadmap' ),
						'required'    => true,
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/option',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Option(), 'update' ),
				'args'                => array(
					'key'   => array(
						'description' => __( 'The option `key` name', 'niroroadmap' ),
						'required'    => true,
					),
					'value' => array(
						'description' => __( 'The option `value`', 'niroroadmap' ),
						'required'    => true,
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/option',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( new Option(), 'delete' ),
				'args'                => array(
					'key' => array(
						'description' => __( 'The option `key` name', 'niroroadmap' ),
						'required'    => true,
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);
	}
}
