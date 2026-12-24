<?php
/**
 * Manage Coupon
 *
 * @package Tutor\Ecommerce
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 3.0.0
 */

namespace Tutor\Ecommerce;

use TUTOR\Backend_Page_Trait;
use TUTOR\BaseController;
use TUTOR\Course;
use Tutor\Helpers\DateTimeHelper;
use Tutor\Helpers\HttpHelper;
use Tutor\Helpers\ValidationHelper;
use Tutor\Core\Input;
use Tutor\Models\CouponModel;
use Tutor\Models\CourseModel;
use Tutor\Models\OrderModel;
use Tutor\Traits\JsonResponse;
use TutorPro\CourseBundle\Models\BundleModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * CouponController class
 *
 * @since 3.0.0
 */
class CouponController extends BaseController {

	/**
	 * Page slug
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'tutor_coupons';

	/**
	 * Coupon model
	 *
	 * @since 3.0.0
	 *
	 * @var CouponModel
	 */
	public $model;

	/**
	 * Checkout controller instance.
	 *
	 * @since 3.6.0
	 *
	 * @var CheckoutController
	 */
	private $checkout_ctrl;

	/**
	 * Trait for utilities
	 *
	 * @var $page_title
	 */
	use Backend_Page_Trait;

	/**
	 * Trait for sending JSON response
	 */
	use JsonResponse;

	/**
	 * Bulk Action
	 *
	 * @var $bulk_action
	 */
	public $bulk_action = true;

	/**
	 * Constructor.
	 *
	 * Initializes the Coupons class, sets the page title, and optionally registers
	 * hooks for handling AJAX requests related to coupon data, bulk actions, coupon status updates,
	 * and coupon deletions.
	 *
	 * @param bool $register_hooks Whether to register hooks for handling requests. Default is true.
	 *
	 * @since 3.0.0
	 *
	 * @return void
	 */
	public function __construct( $register_hooks = true ) {
		$this->model         = new CouponModel();
		$this->checkout_ctrl = new CheckoutController( false );

		if ( $register_hooks ) {
			// Register hooks here.
			add_action( 'wp_ajax_tutor_coupon_bulk_action', array( $this, 'bulk_action_handler' ) );
			add_action( 'wp_ajax_tutor_coupon_permanent_delete', array( $this, 'coupon_permanent_delete' ) );
			/**
			 * Handle AJAX request for getting coupon related data by coupon ID.
			 *
			 * @since 3.0.0
			 */
			add_action( 'wp_ajax_tutor_coupon_details', array( $this, 'ajax_coupon_details' ) );
			/**
			 * Handle AJAX request for getting courses for coupon.
			 *
			 * @since 3.0.0
			 */
			add_action( 'wp_ajax_tutor_get_coupon_applies_to', array( $this, 'get_coupon_applies_to' ) );

			add_action( 'wp_ajax_tutor_coupon_create', array( $this, 'ajax_create_coupon' ) );
			add_action( 'wp_ajax_tutor_coupon_update', array( $this, 'ajax_update_coupon' ) );
			add_action( 'wp_ajax_tutor_coupon_applies_to_list', array( $this, 'ajax_coupon_applies_to_list' ) );
			add_action( 'wp_ajax_tutor_apply_coupon', array( $this, 'ajax_apply_coupon' ) );
		}
	}

	/**
	 * Page title fallback
	 *
	 * @since 3.5.0
	 *
	 * @param string $name Property name.
	 *
	 * @return string
	 */
	public function __get( $name ) {
		if ( 'page_title' === $name ) {
			return esc_html__( 'Coupons', 'tutor' );
		}
	}


	/**
	 * Get coupon model object
	 *
	 * @since 3.0.0
	 *
	 * @return CouponModel
	 */
	public function get_model() {
		return $this->model;
	}

	/**
	 * Check if applies to items exist and are valid
	 *
	 * @since 3.5.0
	 *
	 * @param array $data The data to validate.
	 *
	 * @return bool Whether applies to items exist and are valid
	 */
	private function has_applies_to_items( $data ) {
		return isset( $data['applies_to_items'] ) && is_array( $data['applies_to_items'] ) && count( $data['applies_to_items'] );
	}

	/**
	 * Validate applies to item
	 *
	 * @since 3.5.0
	 *
	 * @param array $data The data to validate.
	 *
	 * @return void send wp_json response when validation fails
	 */
	public function validate_applies_to_item( $data ) {
		$is_specific_applies_to = $this->model->is_specific_applies_to( $data['applies_to'] );

		if ( $is_specific_applies_to && ! $this->has_applies_to_items( $data ) ) {
			$this->json_response(
				__( 'Add items first', 'tutor' ),
				null,
				HttpHelper::STATUS_UNPROCESSABLE_ENTITY
			);
		}
	}

	/**
	 * Handle ajax request for creating coupon
	 *
	 * @since 3.0.0
	 *
	 * @return void send wp_json response
	 */
	public function ajax_create_coupon() {
		tutor_utils()->check_nonce();
		tutor_utils()->check_current_user_capability();

		$result = $this->create_coupon_record( $_POST ); //phpcs:ignore WordPress.Security.NonceVerification.Missing -- sanitized in create_coupon_record
		if ( is_wp_error( $result ) ) {
			$this->json_error_response( $result );
		}

		$this->json_response( __( 'Coupon created successfully!', 'tutor' ) );
	}

	/**
	 * Validate and create a coupon.
	 *
	 * Shared by the admin AJAX handler and the MCP create-coupon ability.
	 * Does not send a response, so it is safe to call from non-AJAX code.
	 *
	 * @since 4.3.0
	 *
	 * @param array $data Raw or sanitized coupon data. May include applies_to_items.
	 *
	 * @return int|\WP_Error New coupon id, or WP_Error carrying the response status and data.
	 */
	public function create_coupon_record( array $data ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $this->error_response( tutor_utils()->error_message(), null, HttpHelper::STATUS_FORBIDDEN );
		}

		$data = $this->get_allowed_fields( Input::sanitize_array( $data ), true );

		if ( $this->model::TYPE_AUTOMATIC === $data['coupon_type'] ) {
			$data['coupon_code'] = time();
		}

		$validation = $this->validate( $data );
		if ( ! $validation->success ) {
			return $this->error_response( tutor_utils()->error_message( 'validation_error' ), $validation->errors );
		}

		if ( ! $this->is_applies_to_valid( $data ) ) {
			return $this->error_response( __( 'Add items first', 'tutor' ) );
		}

		$date_error = $this->validate_date_range( $data );
		if ( $date_error ) {
			return $date_error;
		}

		if ( $this->model->get_coupon( array( 'coupon_code' => $data['coupon_code'] ) ) ) {
			return $this->error_response( __( 'Coupon code already exists!', 'tutor' ) );
		}

		$applies_to_items       = $data['applies_to_items'] ?? array();
		$data['created_by']     = get_current_user_id();
		$data['created_at_gmt'] = current_time( 'mysql', true );
		$data['updated_at_gmt'] = current_time( 'mysql', true );
		unset( $data['applies_to_items'] );

		try {
			$coupon_id = $this->model->create_coupon( $data );
			if ( ! $coupon_id ) {
				return $this->error_response( __( 'Failed to create!', 'tutor' ), null, HttpHelper::STATUS_INTERNAL_SERVER_ERROR );
			}

			if ( is_array( $applies_to_items ) && count( $applies_to_items ) ) {
				$this->model->insert_applies_to( $data['applies_to'], $applies_to_items, $data['coupon_code'] );
			}

			return (int) $coupon_id;
		} catch ( \Throwable $th ) {
			return $this->error_response( tutor_utils()->error_message( 'server_error' ), $th->getMessage(), HttpHelper::STATUS_INTERNAL_SERVER_ERROR );
		}
	}

	/**
	 * Handle ajax request for updating coupon
	 *
	 * @since 3.0.0
	 *
	 * @return void send wp_json response
	 */
	public function ajax_update_coupon() {
		tutor_utils()->check_nonce();
		tutor_utils()->check_current_user_capability();

		$data = $_POST; //phpcs:ignore WordPress.Security.NonceVerification.Missing -- sanitized in update_coupon_record

		// The admin form clears the expiry when the field is left empty.
		if ( ! isset( $data['expire_date_gmt'] ) ) {
			$data['expire_date_gmt'] = null;
		}

		$result = $this->update_coupon_record( Input::post( 'id', 0, Input::TYPE_INT ), $data );
		if ( is_wp_error( $result ) ) {
			$this->json_error_response( $result );
		}

		$this->json_response( __( 'Coupon updated successfully!', 'tutor' ) );
	}

	/**
	 * Validate and update a coupon.
	 *
	 * Shared by the admin AJAX handler and the MCP update-coupon ability.
	 * Only keys present in $data are written, so a caller must pass a field
	 * explicitly (e.g. expire_date_gmt as null) to clear it. The applies-to
	 * rows are only re-synced when applies_to or applies_to_items is present.
	 * Does not send a response, so it is safe to call from non-AJAX code.
	 *
	 * @since 4.3.0
	 *
	 * @param int   $coupon_id Coupon id.
	 * @param array $data Raw or sanitized coupon data. May include applies_to_items.
	 *
	 * @return int|\WP_Error Coupon id on success, or WP_Error carrying the response status and data.
	 */
	public function update_coupon_record( int $coupon_id, array $data ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $this->error_response( tutor_utils()->error_message(), null, HttpHelper::STATUS_FORBIDDEN );
		}

		$data                   = $this->get_allowed_fields( Input::sanitize_array( $data ), false );
		$data['coupon_id']      = $coupon_id;
		$data['updated_at_gmt'] = current_time( 'mysql', true );

		$validation = $this->validate( $data );
		if ( ! $validation->success ) {
			return $this->error_response( tutor_utils()->error_message( 'validation_error' ), $validation->errors );
		}

		if ( ! $this->is_applies_to_valid( $data ) ) {
			return $this->error_response( __( 'Add items first', 'tutor' ) );
		}

		$date_error = $this->validate_date_range( $data, $coupon_id );
		if ( $date_error ) {
			return $date_error;
		}

		unset( $data['coupon_id'] );
		unset( $data['coupon_type'] );

		$data['updated_by'] = get_current_user_id();

		try {
			if ( ! $this->model->update_coupon( $coupon_id, $data ) ) {
				return $this->error_response( __( 'Failed to update!', 'tutor' ), null, HttpHelper::STATUS_INTERNAL_SERVER_ERROR );
			}

			if ( array_key_exists( 'applies_to', $data ) || array_key_exists( 'applies_to_items', $data ) ) {
				$coupon_data = $this->model->get_coupon( array( 'id' => $coupon_id ) );
				if ( $coupon_data ) {
					$this->model->delete_applies_to( $coupon_data->coupon_code );

					if ( $this->has_applies_to_items( $data ) ) {
						$this->model->insert_applies_to( $data['applies_to'], $data['applies_to_items'], $coupon_data->coupon_code );
					}
				}
			}

			return $coupon_id;
		} catch ( \Throwable $th ) {
			return $this->error_response( tutor_utils()->error_message( 'server_error' ), $th->getMessage(), HttpHelper::STATUS_INTERNAL_SERVER_ERROR );
		}
	}

	/**
	 * Whether the applies_to selection has its items when it needs them.
	 *
	 * @since 4.3.0
	 *
	 * @param array $data Coupon data.
	 *
	 * @return bool
	 */
	private function is_applies_to_valid( array $data ): bool {
		if ( ! isset( $data['applies_to'] ) ) {
			return true;
		}

		return ! $this->model->is_specific_applies_to( $data['applies_to'] ) || $this->has_applies_to_items( $data );
	}

	/**
	 * Build a WP_Error that carries the JSON response status and data.
	 *
	 * @since 4.3.0
	 *
	 * @param string $message     Response message.
	 * @param mixed  $data        Response data.
	 * @param int    $status_code HTTP status code.
	 *
	 * @return \WP_Error
	 */
	private function error_response( string $message, $data = null, int $status_code = HttpHelper::STATUS_UNPROCESSABLE_ENTITY ): \WP_Error {
		return new \WP_Error(
			'tutor_coupon_error',
			$message,
			array(
				'status' => $status_code,
				'data'   => $data,
			)
		);
	}

	/**
	 * Validate the coupon expire date format and that it is not before the start date.
	 *
	 * On update, a date missing from $data is read from the stored coupon so a
	 * start-only or expire-only change is still checked against the other side.
	 * An empty expire date means the coupon never expires.
	 *
	 * @since 4.3.0
	 *
	 * @param array $data      Sanitized coupon data.
	 * @param int   $coupon_id Optional. Existing coupon id when updating. Default 0.
	 *
	 * @return \WP_Error|null WP_Error on invalid dates, null when valid.
	 */
	private function validate_date_range( array $data, int $coupon_id = 0 ) {
		if ( ! array_key_exists( 'start_date_gmt', $data ) && ! array_key_exists( 'expire_date_gmt', $data ) ) {
			return null;
		}

		$start_date  = $data['start_date_gmt'] ?? null;
		$expire_date = $data['expire_date_gmt'] ?? null;

		if ( ! empty( $expire_date ) && ! ValidationHelper::is_valid_date( $expire_date, DateTimeHelper::FORMAT_MYSQL ) ) {
			return $this->error_response(
				tutor_utils()->error_message( 'validation_error' ),
				array( 'expire_date_gmt' => array( __( 'Expire Date Gmt invalid date format', 'tutor' ) ) )
			);
		}

		if ( $coupon_id && ( ! array_key_exists( 'start_date_gmt', $data ) || ! array_key_exists( 'expire_date_gmt', $data ) ) ) {
			$existing = $this->model->get_coupon( array( 'id' => $coupon_id ) );
			if ( ! array_key_exists( 'start_date_gmt', $data ) ) {
				$start_date = $existing->start_date_gmt ?? null;
			}
			if ( ! array_key_exists( 'expire_date_gmt', $data ) ) {
				$expire_date = $existing->expire_date_gmt ?? null;
			}
		}

		if ( empty( $start_date ) || empty( $expire_date ) ) {
			return null;
		}

		if ( strtotime( $expire_date ) < strtotime( $start_date ) ) {
			return $this->error_response( __( 'End date cannot be prior to the start date.', 'tutor' ) );
		}

		return null;
	}

	/**
	 * Get list of coupon applies to on which coupon
	 * will be applicable
	 *
	 * @since 3.0.0
	 *
	 * @return void send wp_json response
	 */
	public function ajax_coupon_applies_to_list() {
		tutor_utils()->check_nonce();
		tutor_utils()->check_current_user_capability();

		$applies_to  = Input::post( 'applies_to' );
		$limit       = Input::post( 'limit', 10, Input::TYPE_INT );
		$offset      = Input::post( 'offset', 0, Input::TYPE_INT );
		$search_term = '';

		$filter = json_decode( wp_unslash( $_POST['filter'] ) ); //phpcs:ignore --sanitized already
		if ( ! empty( $filter ) && property_exists( $filter, 'search' ) ) {
			$search_term = Input::sanitize( $filter->search );
		}

		if ( $this->model->is_specific_applies_to( $applies_to ) ) {
			try {
				$list = $this->get_application_list( $applies_to, $limit, $offset, $search_term );
				if ( $list ) {
					$this->json_response(
						__( 'Coupon application list retrieved successfully!', 'tutor' ),
						$list
					);
				} else {
					$this->json_response(
						tutor_utils()->error_message( 'not_found' ),
						null,
						HttpHelper::STATUS_NOT_FOUND
					);
				}
			} catch ( \Throwable $th ) {
				$this->json_response(
					tutor_utils()->error_message( 'server_error' ),
					$th->getMessage(),
					HttpHelper::STATUS_INTERNAL_SERVER_ERROR
				);
			}
		} else {
			$this->json_response(
				tutor_utils()->error_message( 'invalid_req' ),
				null,
				HttpHelper::STATUS_UNPROCESSABLE_ENTITY
			);
		}
	}

	/**
	 * Prepare bulk actions that will show on dropdown options
	 *
	 * @return array
	 * @since 3.0.0
	 */
	public function prepare_bulk_actions(): array {
		$actions = array(
			$this->bulk_action_default(),
			$this->bulk_action_active(),
			$this->bulk_action_inactive(),
		);

		$active_tab = Input::get( 'data', '' );

		if ( 'trash' === $active_tab ) {
			array_push( $actions, $this->bulk_action_delete() );
		} else {
			array_push( $actions, $this->bulk_action_trash() );
		}

		return apply_filters( 'tutor_coupon_bulk_actions', $actions );
	}

	/**
	 * Get coupon page url
	 *
	 * @since 3.0.0
	 *
	 * @param boolean $is_admin Whether to get admin or frontend url.
	 *
	 * @return string
	 */
	public static function get_coupon_page_url( bool $is_admin = true ) {
		if ( $is_admin ) {
			return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		} else {
			return tutor_utils()->get_tutor_dashboard_url() . '/coupons';
		}
	}

	/**
	 * Available tabs that will visible on the right side of page navbar
	 *
	 * @return array
	 *
	 * @since 3.0.0
	 */
	public function tabs_key_value(): array {
		$url = apply_filters( 'tutor_data_tab_base_url', get_pagenum_link() );

		$date          = Input::get( 'date', '' );
		$coupon_status = Input::get( 'coupon-status', '' );
		$applies_to    = Input::get( 'applies_to', '' );
		$search        = Input::get( 'search', '' );
		$where         = array();
		$status_filter = array();

		if ( ! empty( $date ) ) {
			$where['DATE(created_at_gmt) = %s'] = array( 'RAW', array( tutor_get_formated_date( 'Y-m-d', $date ) ) );
		}

		if ( ! empty( $coupon_status ) ) {
			$where['coupon_status'] = $coupon_status;
		}

		if ( ! empty( $applies_to ) ) {
			$where['applies_to'] = $applies_to;
		}

		if ( ! tutor_utils()->is_addon_enabled( 'subscription' ) && empty( $applies_to ) ) {
			$where['applies_to'] = $this->model->get_course_bundle_applies_to( true );
		}

		$coupon_status = $this->model->get_coupon_status();

		$tabs = array();

		$tabs [] = array(
			'key'   => '',
			'title' => __( 'All', 'tutor' ),
			'value' => $this->model->get_coupon_count( $where, $search ),
			'url'   => $url . '&data=all',
		);

		$gm_date = DateTimeHelper::now()->to_date_time_string();

		foreach ( $coupon_status as $key => $value ) {
			$status_filter = $where;

			/**
			 * Map expired and scheduled filters to active coupon status for querying.
			 */
			$status_filter['coupon_status'] = in_array(
				$key,
				array( CouponModel::STATUS_EXPIRED, CouponModel::STATUS_SCHEDULED ),
				true
			) ? CouponModel::STATUS_ACTIVE : $key;

			switch ( $key ) {
				case CouponModel::STATUS_EXPIRED:
					$raw_query                   = '( start_date_gmt < %s AND expire_date_gmt < %s )';
					$status_filter[ $raw_query ] = array(
						'RAW',
						array( $gm_date, $gm_date ),
					);
					break;

				case CouponModel::STATUS_SCHEDULED:
					$status_filter['start_date_gmt'] = array(
						'>',
						$gm_date,
					);
					break;

				case CouponModel::STATUS_ACTIVE:
					$status_filter['start_date_gmt'] = array(
						'<=',
						$gm_date,
					);

					$status_filter['( expire_date_gmt IS NULL OR expire_date_gmt >= %s )'] = array(
						'RAW',
						array( $gm_date ),
					);
					break;
			}

			$tabs[] = array(
				'key'   => $key,
				'title' => $value,
				'value' => $this->model->get_coupon_count( $status_filter, $search ),
				'url'   => $url . '&data=' . $key,
			);
		}

		return apply_filters( 'tutor_coupon_tabs', $tabs );
	}

	/**
	 * Get coupons
	 *
	 * @since 3.0.0
	 *
	 * @param integer    $limit List limit.
	 * @param integer    $offset List offset.
	 * @param array|null $filters Optional filters: data, date, search, coupon-status, applies_to, order.
	 *                            When null, filters are read from the current request.
	 *
	 * @return array
	 */
	public function get_coupons( $limit = 10, $offset = 0, ?array $filters = null ) {
		if ( null === $filters ) {
			$filters = array(
				'data'          => Input::get( 'data', 'all' ),
				'date'          => Input::get( 'date', '' ),
				'search'        => Input::get( 'search', '' ),
				'coupon-status' => Input::get( 'coupon-status' ),
				'applies_to'    => Input::get( 'applies_to' ),
				'order'         => Input::get( 'order', 'DESC' ),
			);
		}

		$active_tab    = $filters['data'] ?? 'all';
		$date          = $filters['date'] ?? '';
		$search_term   = $filters['search'] ?? '';
		$coupon_status = $filters['coupon-status'] ?? null;
		$applies_to    = $filters['applies_to'] ?? null;
		$list_order    = $filters['order'] ?? 'DESC';

		$where_clause = array();

		if ( $date ) {
			$where_clause['DATE(created_at_gmt) = %s'] = array( 'RAW', array( tutor_get_formated_date( 'Y-m-d', $date ) ) );
		}

		if ( $coupon_status ) {
			$where_clause['coupon_status'] = $coupon_status;
		}

		$gm_date = DateTimeHelper::now()->to_date_time_string();

		$available_statuses = array_keys( $this->model->get_coupon_status() );

		if ( 'all' !== $active_tab && in_array( $active_tab, $available_statuses, true ) ) {

			/**
			 * Map expired and scheduled filters to active coupon status for querying.
			 */
			$where_clause['coupon_status'] = in_array(
				$active_tab,
				array( CouponModel::STATUS_EXPIRED, CouponModel::STATUS_SCHEDULED ),
				true
			) ? CouponModel::STATUS_ACTIVE : $active_tab;

			switch ( $active_tab ) {
				case CouponModel::STATUS_EXPIRED:
					$raw_query                  = '( start_date_gmt < %s AND expire_date_gmt < %s )';
					$where_clause[ $raw_query ] = array(
						'RAW',
						array( $gm_date, $gm_date ),
					);
					break;

				case CouponModel::STATUS_SCHEDULED:
					$where_clause['start_date_gmt'] = array(
						'>',
						$gm_date,
					);
					break;

				case CouponModel::STATUS_ACTIVE:
					$where_clause['start_date_gmt'] = array(
						'<=',
						$gm_date,
					);

					$where_clause['( expire_date_gmt IS NULL OR expire_date_gmt >= %s )'] = array(
						'RAW',
						array( $gm_date ),
					);
					break;
			}
		}

		if ( $applies_to ) {
			$where_clause['applies_to'] = $applies_to;
		}

		$list_order_by = 'id';

		if ( ! tutor_utils()->is_addon_enabled( 'subscription' ) && ! $applies_to ) {
			$where_clause['applies_to'] = $this->model->get_course_bundle_applies_to( true );
		}

		return $this->model->get_coupons( $where_clause, $search_term, $limit, $offset, $list_order_by, $list_order );
	}

	/**
	 * Handle bulk action AJAX request.
	 *
	 * Bulk actions: active, inactive, trash, delete
	 *
	 * @since 3.0.0
	 *
	 * @return void send wp_json response
	 */
	public function bulk_action_handler() {
		tutor_utils()->checking_nonce();
		tutor_utils()->check_current_user_capability();

		// Get and sanitize input data.
		$request     = Input::sanitize_array( $_POST ); //phpcs:ignore --sanitized already
		$bulk_action = $request['bulk-action'];

		$bulk_ids = isset( $request['bulk-ids'] ) ? array_map( 'intval', explode( ',', $request['bulk-ids'] ) ) : array();

		if ( empty( $bulk_ids ) ) {
			wp_send_json_error( __( 'No items selected for the bulk action.', 'tutor' ) );
		}

		$allowed_bulk_actions = array_keys( $this->model->get_coupon_status() );
		array_push( $allowed_bulk_actions, 'delete' );

		if ( ! in_array( $bulk_action, $allowed_bulk_actions, true ) ) {
			wp_send_json_error( __( 'Invalid bulk action.', 'tutor' ) );
		}

		do_action( 'tutor_before_coupon_bulk_action', $bulk_action, $bulk_ids );

		$response = false;
		if ( 'delete' === $bulk_action ) {
			$response = $this->model->delete_coupon( $bulk_ids );
		} else {
			$data     = array(
				'coupon_status' => $bulk_action,
			);
			$response = $this->model->update_coupon( $bulk_ids, $data );
		}

		do_action( 'tutor_after_coupon_bulk_action', $bulk_action, $bulk_ids );

		if ( $response ) {
			wp_send_json_success( __( 'Coupon updated successfully.', 'tutor' ) );
		} else {
			wp_send_json_error( __( 'Failed to update coupon.', 'tutor' ) );
		}
	}

	/**
	 * Handle coupon permanent delete
	 *
	 * @since 3.0.0
	 *
	 * @return void send wp_json response
	 */
	public function coupon_permanent_delete() {
		tutor_utils()->checking_nonce();

		tutor_utils()->check_current_user_capability();

		// Get and sanitize input data.
		$id = Input::post( 'id', 0, Input::TYPE_INT );
		if ( ! $id ) {
			wp_send_json_error( __( 'Invalid coupon ID', 'tutor' ) );
		}

		do_action( 'tutor_before_coupon_permanent_delete', $id );

		$response = $this->model->delete_coupon( $id );
		if ( $response ) {
			do_action( 'tutor_after_coupon_permanent_delete', $id );

			wp_send_json_success( __( 'Coupon delete successfully.', 'tutor' ) );
		} else {
			wp_send_json_error( __( 'Failed to delete coupon.', 'tutor' ) );
		}
	}

	/**
	 * Ajax handler to retrieve coupon details.
	 *
	 * @since 3.0.0
	 *
	 * @return void Sends a JSON response with the coupon data or an error message.
	 */
	public function ajax_coupon_details() {
		if ( ! tutor_utils()->is_nonce_verified() ) {
			$this->json_response( tutor_utils()->error_message( 'nonce' ), null, HttpHelper::STATUS_BAD_REQUEST );
		}

		tutor_utils()->check_current_user_capability();

		$coupon_id = Input::post( 'id' );

		if ( empty( $coupon_id ) ) {
			$this->json_response(
				__( 'Coupon code is required', 'tutor' ),
				null,
				HttpHelper::STATUS_BAD_REQUEST
			);
		}

		$coupon_data = $this->model->get_coupon( array( 'id' => $coupon_id ) );

		if ( ! $coupon_data ) {
			$this->json_response(
				__( 'Coupon not found', 'tutor' ),
				null,
				HttpHelper::STATUS_NOT_FOUND
			);
		}

		$applications = $this->model->get_formatted_coupon_applications( $coupon_data );

		// Set applies to items.
		$coupon_data->applies_to_items = apply_filters( 'tutor_coupon_details_applies_to_items_response', $applications, $coupon_data );

		// Set coupon usage.
		$coupon_data->coupon_usage = $this->model->get_coupon_usage_count( $coupon_data->coupon_code );

		// Set created & updated by.
		$coupon_data->coupon_created_by = tutor_utils()->display_name( $coupon_data->created_by );
		$coupon_data->coupon_update_by  = tutor_utils()->display_name( $coupon_data->updated_by );

		$coupon_data->start_date_readable  = empty( $coupon_data->start_date_gmt ) ? '' : DateTimeHelper::get_gmt_to_user_timezone_date( $coupon_data->start_date_gmt );
		$coupon_data->expire_date_readable = empty( $coupon_data->expire_date_gmt ) ? '' : DateTimeHelper::get_gmt_to_user_timezone_date( $coupon_data->expire_date_gmt );
		$coupon_data->created_at_readable  = DateTimeHelper::get_gmt_to_user_timezone_date( $coupon_data->created_at_gmt );
		$coupon_data->updated_at_readable  = empty( $coupon_data->updated_at_gmt ) ? '' : DateTimeHelper::get_gmt_to_user_timezone_date( $coupon_data->updated_at_gmt );

		$this->json_response(
			__( 'Coupon retrieved successfully', 'tutor' ),
			$coupon_data
		);
	}

	/**
	 * Get application if applies to a specific category or bundle.
	 *
	 * @since 3.0.0
	 *
	 * @param string $applies_to Applies to.
	 * @param int    $limit      Number of items to fetch.
	 * @param int    $offset     Offset for fetching items.
	 * @param int    $search_term Search term.
	 *
	 * @return array
	 */
	public function get_application_list( string $applies_to, int $limit = 10, int $offset = 0, $search_term = '' ) {

		$response = array(
			'total_items' => 0,
			'results'     => array(),
		);

		if ( $this->model::APPLIES_TO_SPECIFIC_COURSES === $applies_to ) {
			$args = array(
				'post_type'      => tutor()->course_post_type,
				'posts_per_page' => $limit,
				'offset'         => $offset,
			);

			// Add search.
			if ( $search_term ) {
				$args['s'] = $search_term;
			}

			$courses = ( new CourseModel() )->get_paid_courses( $args );

			$response['total_items'] = is_a( $courses, 'WP_Query' ) ? $courses->found_posts : 0;

			if ( is_a( $courses, 'WP_Query' ) && $courses->have_posts() ) {
				$courses = $courses->get_posts();
				foreach ( $courses as $course ) {
					$response['results'][] = Course::get_mini_info( $course );
				}
			}
		} elseif ( $this->model::APPLIES_TO_SPECIFIC_BUNDLES === $applies_to && tutor_utils()->is_addon_enabled( 'tutor-pro/addons/course-bundle/course-bundle.php' ) ) {
			$args = array(
				'post_type'      => 'course-bundle',
				'posts_per_page' => $limit,
				'offset'         => $offset,
			);

			// Add search.
			if ( $search_term ) {
				$args['s'] = $search_term;
			}

			$bundles = ( new CourseModel() )->get_paid_courses( $args );

			$response['total_items'] = is_a( $bundles, 'WP_Query' ) ? $bundles->found_posts : 0;

			if ( is_a( $bundles, 'WP_Query' ) && $bundles->have_posts() ) {
				$bundles = $bundles->get_posts();
				foreach ( $bundles as $bundle ) {
					$response['results'][] = Course::get_mini_info( $bundle );
				}
			}
		} elseif ( $this->model::APPLIES_TO_SPECIFIC_CATEGORY === $applies_to ) {
			$args = array(
				'number'     => $limit,
				'offset'     => $offset,
				'hide_empty' => true,
			);

			$total_arg = array(
				'fields'     => 'ids',
				'taxonomy'   => CourseModel::COURSE_CATEGORY,
				'hide_empty' => true,
			);

			// Add search.
			if ( $search_term ) {
				$args['search']      = $search_term;
				$total_arg['search'] = $search_term;
			}

			$terms = tutor_utils()->get_course_categories( 0, $args );
			$total = get_terms( $total_arg );

			$response['total_items'] = is_array( $total ) ? count( $total ) : 0;

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$thumb_id = get_term_meta( $term->term_id, 'thumbnail_id', true );

					$response['results'][] = array(
						'id'            => $term->term_id,
						'title'         => tutor_decode_unicode_sequences( $term->name ),
						'image'         => $thumb_id ? wp_get_attachment_thumb_url( $thumb_id ) : tutor()->url . 'assets/images/placeholder.svg',
						'total_courses' => (int) $term->count,
					);
				}
			}
		}

		return $response;
	}

	/**
	 * Ajax handler for applying coupon
	 *
	 * @since 3.0.0
	 *
	 * @return void send wp_json response
	 */
	public function ajax_apply_coupon() {
		tutor_utils()->check_nonce();

		if ( ! Settings::is_coupon_usage_enabled() ) {
			$this->json_response(
				__( 'Coupon usage is disabled', 'tutor' ),
				null,
				HttpHelper::STATUS_BAD_REQUEST
			);
		}

		$object_ids = Input::post( 'object_ids' ); // Course/bundle ids.
		$object_ids = array_filter( explode( ',', $object_ids ), 'is_numeric' );

		if ( empty( $object_ids ) ) {
			$this->json_response(
				tutor_utils()->error_message( 'invalid_req' ),
				null,
				HttpHelper::STATUS_BAD_REQUEST
			);
		}

		try {
			$coupon_code = Input::post( 'coupon_code' );
			$plan        = Input::post( 'plan', 0, Input::TYPE_INT );
			$order_type  = $plan ? OrderModel::TYPE_SUBSCRIPTION : OrderModel::TYPE_SINGLE_ORDER;

			$checkout_data = $this->checkout_ctrl->prepare_checkout_items( $object_ids, $order_type, $coupon_code );

			if ( $checkout_data->is_coupon_applied ) {
				$this->json_response(
					__( 'Coupon applied successfully', 'tutor' ),
					$checkout_data
				);
			} else {
				global $tutor_coupon_apply_err_msg;
				$this->json_response(
					$tutor_coupon_apply_err_msg,
					null,
					HttpHelper::STATUS_BAD_REQUEST
				);
			}
		} catch ( \Throwable $th ) {
			$this->json_response(
				$th->getMessage(),
				null,
				HttpHelper::STATUS_INTERNAL_SERVER_ERROR
			);
		}
	}

	/**
	 * Manage coupon usage
	 *
	 * Store usage upon order completion
	 *
	 * @since 3.0.0
	 * @since 4.2.0 Promote reserved usage or insert consumed usage.
	 *
	 * @param int $order_id Order id.
	 *
	 * @return void
	 */
	public function store_coupon_usage( $order_id ) {
		$order_model = ( new OrderModel() );

		$order = $order_model->get_order_by_id( $order_id );
		if ( $order ) {
			if ( $order->coupon_amount > 0 && $order_model::ORDER_COMPLETED === $order->order_status ) {
				// Promote existing reservation.
				$promoted = $this->model->promote_coupon_usage( $order_id );

				// Fallback if no reservation existed (e.g. legacy or direct order).
				if ( ! $promoted || 0 === $this->model->get_order_usage_count( $order_id ) ) {
					$data = array(
						'coupon_code'    => $order->coupon_code,
						'user_id'        => $order->user_id,
						'order_id'       => $order_id,
						'status'         => CouponModel::STATUS_CONSUMED,
						'expires_at_gmt' => null,
						'created_at_gmt' => current_time( 'mysql', true ),
					);

					try {
						$this->model->store_coupon_usage( $data );
					} catch ( \Throwable $th ) {
						tutor_log( $th );
					}
				}
			}
		}
	}

	/**
	 * Reserve coupon usage for an order
	 *
	 * @since 4.2.0
	 *
	 * @param int    $order_id Order id.
	 * @param string $coupon_code Coupon code.
	 * @param int    $user_id User id.
	 * @param int    $ttl_minutes Expiry in minutes. Default 30.
	 *
	 * @return bool
	 */
	public function reserve_coupon_usage( int $order_id, string $coupon_code, int $user_id, int $ttl_minutes = 30 ): bool {
		return $this->model->reserve_coupon_usage( $order_id, $coupon_code, $user_id, $ttl_minutes );
	}

	/**
	 * Cancel coupon usage for an order
	 *
	 * @since 4.2.0
	 *
	 * @param int $order_id Order id.
	 *
	 * @return bool
	 */
	public function cancel_coupon_usage( int $order_id ): bool {
		return $this->model->cancel_coupon_usage( $order_id );
	}

	/**
	 * Validate input data based on predefined rules.
	 *
	 * @since 3.0.0
	 *
	 * @param array $data The data array to validate.
	 *
	 * @return object The validation result. It returns validation object.
	 */
	protected function validate( array $data ) {

		$validation_rules = array(
			'coupon_id'            => 'numeric',
			'coupon_status'        => 'required|match_string:' . implode( ',', array_keys( CouponModel::get_coupon_status() ) ),
			'coupon_type'          => 'required',
			'coupon_code'          => 'required',
			'coupon_title'         => 'required',
			'discount_type'        => 'required|match_string:' . CouponModel::DISCOUNT_TYPE_PERCENTAGE . ',' . CouponModel::DISCOUNT_TYPE_FLAT,
			'discount_amount'      => 'required|numeric',
			'applies_to'           => 'required',
			'total_usage_limit'    => 'numeric',
			'per_user_usage_limit' => 'numeric',
			'start_date_gmt'       => 'required|date_format:Y-m-d H:i:s',
		);

		// Skip validation rules for not available fields in data.
		foreach ( $validation_rules as $key => $value ) {
			if ( ! array_key_exists( $key, $data ) ) {
				unset( $validation_rules[ $key ] );
			}
		}

		$validation = ValidationHelper::validate( $validation_rules, $data );
		if ( array_key_exists( 'discount_amount', $data ) && is_numeric( $data['discount_amount'] ) && (float) $data['discount_amount'] <= 0 ) {
			$validation->success                     = false;
			$validation->errors['discount_amount'][] = __( 'Discount amount must be greater than 0', 'tutor' );
		}

		if ( array_key_exists( 'discount_amount', $data ) || array_key_exists( 'discount_type', $data ) ) {
			$discount_type   = $data['discount_type'] ?? null;
			$discount_amount = $data['discount_amount'] ?? null;

			if ( ( null === $discount_type || null === $discount_amount ) && ! empty( $data['coupon_id'] ) ) {
				$existing = $this->model->get_coupon( array( 'id' => (int) $data['coupon_id'] ) );
				if ( $existing ) {
					$discount_type   = $discount_type ?? $existing->discount_type;
					$discount_amount = $discount_amount ?? $existing->discount_amount;
				}
			}

			if ( CouponModel::DISCOUNT_TYPE_PERCENTAGE === $discount_type && is_numeric( $discount_amount ) && (float) $discount_amount > 100 ) {
				$validation->success                     = false;
				$validation->errors['discount_amount'][] = __( 'Percentage discount amount cannot exceed 100', 'tutor' );
			}
		}

		return $validation;
	}

	/**
	 * Get the display status for a coupon.
	 *
	 * @since 4.0.0
	 *
	 * @param object $coupon Coupon object.
	 *
	 * @return string Coupon display status.
	 */
	public function get_coupon_display_status( $coupon ) {

		if ( CouponModel::STATUS_ACTIVE === $coupon->coupon_status && $this->model->is_scheduled( $coupon ) ) {
			return CouponModel::STATUS_SCHEDULED;
		}

		if ( CouponModel::STATUS_ACTIVE === $coupon->coupon_status && ! $this->model->has_coupon_validity( $coupon ) ) {
			return CouponModel::STATUS_EXPIRED;
		}

		return $coupon->coupon_status;
	}
}
