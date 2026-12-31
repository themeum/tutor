<?php
/**
 * Manage Checkout
 *
 * @package Tutor\Ecommerce
 * @author Themeum
 * @link https://themeum.com
 * @since 3.0.0
 */

namespace Tutor\Ecommerce;

defined( 'ABSPATH' ) || exit;

use Tutor\Core\DB;
use Tutor\GDPR\Controllers\LegalConsent;
use Tutor\Core\Input;
use TUTOR\Course;
use Tutor\Models\CartModel;
use Tutor\Models\OrderModel;
use Tutor\Models\CouponModel;
use Tutor\Models\CourseModel;
use Tutor\Models\BillingModel;
use Tutor\Traits\JsonResponse;
use Tutor\Helpers\ValidationHelper;
use Tutor\Models\EnrollmentModel;
use WP_Error;

/**
 * Checkout Controller class
 *
 * @since 3.0.0
 */
class CheckoutController {

	use JsonResponse;

	/**
	 * Page slug for checkout page
	 *
	 * @since 3.0.0
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'checkout';

	/**
	 * Page slug for checkout page
	 *
	 * @since 3.0.0
	 *
	 * @var string
	 */
	const PAGE_ID_OPTION_NAME = 'tutor_checkout_page_id';

	/**
	 * Pay now error transient key
	 *
	 * @since 3.0.0
	 *
	 * @var string
	 */
	const PAY_NOW_ERROR_TRANSIENT_KEY = 'tutor_pay_now_errors_';

	/**
	 * Pay now alert transient key
	 *
	 * @since 3.0.0
	 *
	 * @var string
	 */
	const PAY_NOW_ALERT_MSG_TRANSIENT_KEY = 'tutor_pay_now_alert_msg_';

	/**
	 * Coupon model instance.
	 *
	 * @since 3.0.0
	 *
	 * @var CouponModel
	 */
	public $coupon_model;

	/**
	 * Billing model instance.
	 *
	 * @since 4.2.5
	 *
	 * @var BillingModel
	 */
	public $billing_model;

	/**
	 * Existing incomplete order data if order_id is provided and valid.
	 *
	 * @since 4.2.5
	 *
	 * @var object|null
	 */
	protected $order_data = null;

	/**
	 * Validated legal consent fields.
	 *
	 * @since 4.2.5
	 *
	 * @var array
	 */
	protected $validated_consent = array();

	/**
	 * Instance of order controller.
	 *
	 * @since 3.5.0
	 *
	 * @var OrderController
	 */
	public $order_ctrl;

	/**
	 * Constructor.
	 *
	 * Initializes the Checkout class, sets the page title, and optionally registers
	 * hooks for handling AJAX requests related to cart data, bulk actions, cart updates,
	 * and cart deletions.
	 *
	 * @param bool $register_hooks Whether to register hooks for handling requests. Default is true.
	 *
	 * @since 3.0.0
	 *
	 * @return void
	 */
	public function __construct( $register_hooks = true ) {
		$this->billing_model = new BillingModel();
		$this->coupon_model  = new CouponModel();
		$this->order_ctrl    = new OrderController( false );

		if ( $register_hooks ) {
			add_action( 'tutor_action_tutor_pay_now', array( $this, 'pay_now' ) );
			add_action( 'tutor_action_tutor_pay_incomplete_order', array( $this, 'pay_incomplete_order' ) );
			add_action( 'template_redirect', array( $this, 'restrict_checkout_page' ) );
			add_action( 'wp_ajax_tutor_get_checkout_html', array( $this, 'ajax_get_checkout_html' ) );
			add_action( 'tutor_before_checkout_order_details', array( $this, 'add_warning_alert' ) );

			add_filter( 'tutor_can_purchase_course', array( $this, 'filter_can_purchase_course' ), 10, 2 );
		}
	}

	/**
	 * Get cart page url
	 *
	 * @since 3.0.0
	 *
	 * @return string
	 */
	public static function get_page_url() {
		return get_post_permalink( self::get_page_id() );
	}

	/**
	 * Get cart page ID
	 *
	 * @since 3.0.0
	 *
	 * @return string
	 */
	public static function get_page_id() {
		return (int) tutor_utils()->get_option( self::PAGE_ID_OPTION_NAME );
	}

	/**
	 * Create checkout page
	 *
	 * @since 3.0.0
	 *
	 * @return void
	 */
	public static function create_checkout_page() {
		$page_id = self::get_page_id();
		if ( ! $page_id ) {
			$args = array(
				'post_title'   => ucfirst( self::PAGE_SLUG ),
				'post_content' => '',
				'post_type'    => 'page',
				'post_status'  => 'publish',
			);

			$page_id = wp_insert_post( $args );
			tutor_utils()->update_option( self::PAGE_ID_OPTION_NAME, $page_id );
		}
	}

	/**
	 * Get checkout HTML
	 *
	 * @since 3.0.0
	 *
	 * @return void
	 */
	public function ajax_get_checkout_html() {
		tutor_utils()->check_nonce();

		ob_start();
		tutor_load_template( 'ecommerce/checkout-details' );
		$content = ob_get_clean();

		$this->json_response(
			__( 'Success', 'tutor' ),
			$content
		);
	}

	/**
	 * Add warning alert to checkout details.
	 *
	 * @since 3.5.0
	 *
	 * @param array $course_list course list.
	 *
	 * @return void
	 */
	public function add_warning_alert( $course_list ) {
		/**
		 * Scenario: Guest checkout and buy now option enabled.
		 * Display a warning alert if the user attempts to purchase a course they are already enrolled in.
		 */
		$course_id = (int) Input::sanitize_request_data( 'course_id', 0 );
		if ( Settings::is_buy_now_enabled() && $course_id && EnrollmentModel::is_enrolled( $course_id, get_current_user_id() ) ) {
			add_filter( 'tutor_checkout_enable_pay_now_btn', '__return_false' );
			?>
			<div class="tutor-alert tutor-warning tutor-d-flex tutor-gap-1">
				<span><?php esc_html_e( 'You\'re already enrolled in this course.', 'tutor' ); ?></span>
				<a href="<?php echo esc_url( get_the_permalink( $course_id ) ); ?>"><?php esc_html_e( 'Start learning!', 'tutor' ); ?></a>
			</div>
			<?php
		}

		/**
		 * Scenario: user login from the checkout page with courses in the cart.
		 * Display a warning alert if the user tries to purchase a course they are already enrolled in.
		 */
		if ( ! Settings::is_buy_now_enabled() && is_array( $course_list ) && count( $course_list ) ) {
			$enrolled_courses = array();
			foreach ( $course_list as $course ) {
				if ( EnrollmentModel::is_enrolled( $course->ID, get_current_user_id() ) ) {
					$enrolled_courses[] = $course;
				}
			}

			if ( count( $enrolled_courses ) ) {
				add_filter( 'tutor_checkout_enable_pay_now_btn', '__return_false' );
				?>
				<div class="tutor-alert tutor-warning">
					<div>
						<p class="tutor-mb-8">
						<?php
						if ( count( $enrolled_courses ) > 1 ) {
							esc_html_e( 'You are already enrolled in the following courses. Please remove those from your cart and continue.', 'tutor' );
						} else {
							esc_html_e( 'You are already enrolled in the following course. Please remove that from your cart and continue.', 'tutor' );
						}
						?>
						<a class="tutor-text-decoration-none tutor-color-primary" href="<?php echo esc_url( CartController::get_page_url() ); ?>"><?php esc_html_e( 'View Cart', 'tutor' ); ?></a>
						</p>
						<ul>
						<?php foreach ( $enrolled_courses as $course ) : ?>
							<li><a class="tutor-text-decoration-none tutor-color-primary" href="<?php echo esc_url( get_the_permalink( $course->ID ) ); ?>"><?php echo esc_html( $course->post_title ); ?></a></li>
						<?php endforeach; ?>
						</ul>
					</div>
				</div>
				<?php
			}
		}
	}

	/**
	 * Check coupon is applied on checkout item.
	 *
	 * @param array $item checkout item.
	 *
	 * @return boolean applied or not.
	 */
	private function is_coupon_applied_on_item( array $item ) {
		return isset( $item['is_coupon_applied'] ) && (bool) $item['is_coupon_applied'];
	}

	/**
	 * Prepare items
	 *
	 * @since 3.0.0
	 *
	 * @param array       $item_ids items.
	 * @param string      $order_type order type.
	 * @param object|null $coupon coupon.
	 *
	 * @return array
	 */
	private function prepare_items( $item_ids, $order_type = OrderModel::TYPE_SINGLE_ORDER, $coupon = null ) {
		$items     = array();
		$plan_info = null;

		foreach ( $item_ids as $item_id ) {

			if ( OrderModel::TYPE_SINGLE_ORDER === $order_type ) {
				if ( ! CourseModel::is_course_accessible( $item_id ) ) {
					continue;
				}
				$item_name    = get_the_title( $item_id );
				$course_price = tutor_utils()->get_raw_course_price( $item_id );

				$regular_price = $course_price->regular_price;
				$sale_price    = $course_price->sale_price;

				$item = array(
					'item_id'           => (int) $item_id,
					'item_name'         => $item_name,
					'regular_price'     => $regular_price,
					'sale_price'        => $sale_price ? $sale_price : null,
					'is_coupon_applied' => false,
					'coupon_code'       => null,
					'tax_collection'    => CourseModel::is_tax_enabled_for_single_purchase( $item_id ),
				);
			}

			if ( OrderModel::TYPE_SUBSCRIPTION === $order_type ) {
				$item = apply_filters( 'tutor_checkout_subscription_item', array(), $item_id, $coupon );
			}

			$is_coupon_applicable = false;
			if ( Settings::is_coupon_usage_enabled() && is_object( $coupon ) ) {
				$is_coupon_applicable = $this->coupon_model->is_coupon_applicable( $coupon, $item_id, $order_type );
				if ( $is_coupon_applicable ) {
					$item['is_coupon_applied'] = $is_coupon_applicable;
					$item['coupon_code']       = $coupon->coupon_code;
					$item['sale_price']        = null;
				}
			}

			$items[] = $item;
		}

		return array( $items, $plan_info );
	}

	/**
	 * Calculate discount.
	 *
	 * @since 3.0.0
	 * @since 3.6.0 refactor and inaccurate flat discount distribution.
	 *
	 * @param array  $items item array.
	 * @param string $discount_type discount type. like percentage or fixed.
	 * @param float  $discount_value value of discount.
	 *
	 * @return array
	 */
	public function calculate_discount( $items, $discount_type, $discount_value ) {
		$final                              = array();
		$coupon_applied_items               = array();
		$total_regular_price_coupon_applied = 0;

		foreach ( $items as $item ) {
			if ( $this->is_coupon_applied_on_item( $item ) ) {
				$coupon_applied_items[]              = $item;
				$total_regular_price_coupon_applied += $item['regular_price'];
			} else {
				$item['discount_amount'] = 0;
				$final[]                 = $item;
			}
		}

		// For flat discount calculation.
		$cumulative_discount  = 0;
		$coupon_applied_count = count( $coupon_applied_items );

		foreach ( $coupon_applied_items as $index => $item ) {
			$regular_price = $item['regular_price'];

			if ( 'percentage' === $discount_type ) {
				// Limit percentage value between 0 and 100.
				$percentage   = max( 0, min( 100, (float) $discount_value ) );
				$raw_discount = $regular_price * ( $percentage / 100 );
				$discount     = round( $raw_discount, 2 );

				// Prevent discount from exceeding the item price.
				$discount = min( $discount, $regular_price );

				$discount_price = round( $regular_price - $discount, 2 );

				$item['discount_amount'] = $discount;
				$item['discount_price']  = $discount_price;

			} elseif ( 'flat' === $discount_type && $total_regular_price_coupon_applied > 0 ) {
				/**
				 * Apply a proportional fixed discount
				 * based on the total applied coupon item regular price.
				 */
				$proportion = $regular_price / $total_regular_price_coupon_applied;
				$discount   = $discount_value * $proportion;

				/**
				 * On last item, fix rounding error.
				 *
				 * Example: $100 discount spread over 3 items
				 * could result in $33.33 + $33.33 + $33.33 = $99.99, losing 1 cent.
				 */
				if ( $index === $coupon_applied_count - 1 ) {
					$discount = $discount_value - $cumulative_discount;
				}

				// Prevent discount from exceeding the item price.
				$discount       = min( $discount, $regular_price );
				$discount_price = $regular_price - $discount;

				$item['discount_amount'] = round( $discount, 2 );
				$item['discount_price']  = round( $discount_price, 2 );
				$cumulative_discount    += round( $discount, 2 );
			}

			$final[] = $item;
		}

		return $final;
	}

	/**
	 * Prepare checkout item with applying coupon if required.
	 *
	 * @since 3.0.0
	 *
	 * @since 3.3.0 is_coupon_applicable check added
	 *
	 * @param int|array $item_ids Required, course ids or plan id.
	 * @param string    $order_type order type.
	 * @param string    $coupon_code coupon code.
	 *
	 * @return object
	 */
	public function prepare_checkout_items( $item_ids, $order_type = OrderModel::TYPE_SINGLE_ORDER, $coupon_code = null ) {
		$item_ids = is_array( $item_ids ) ? $item_ids : array( $item_ids );
		$item_ids = array_unique( array_map( 'intval', $item_ids ) );
		if ( OrderModel::TYPE_SINGLE_ORDER === $order_type ) {
			$item_ids = array_values( array_filter( $item_ids, array( CourseModel::class, 'is_course_accessible' ) ) );
		}

		$response = array();
		$user_id  = get_current_user_id();

		$coupon_type       = empty( $coupon_code ) ? 'automatic' : 'manual';
		$is_coupon_applied = false;
		$coupon_title      = '';

		$total_price     = 0;
		$subtotal_price  = 0;
		$coupon_discount = 0;
		$sale_discount   = 0;

		$tax_exempt_price  = 0;
		$tax_exempt_amount = 0;

		$coupon                  = null;
		$is_coupon_applied       = false;
		$is_meet_min_requirement = false;
		$selected_coupon         = null;

		if ( Settings::is_coupon_usage_enabled() && '-1' !== $coupon_code ) {
			$selected_coupon = $this->coupon_model->get_coupon_details_for_checkout( $coupon_code );
			if ( ! $selected_coupon ) {
				$this->coupon_model->set_apply_coupon_error( $this->coupon_model->get_coupon_failed_error_msg( 'not_found' ) );
			}
		}

		$is_valid = is_object( $selected_coupon ) && $this->coupon_model->is_coupon_valid( $selected_coupon, 0, 0, $item_ids );
		if ( $is_valid ) {
			$is_meet_min_requirement = $this->coupon_model->is_coupon_requirement_meet( $item_ids, $selected_coupon, $order_type );
			if ( $is_meet_min_requirement ) {
				$coupon = $selected_coupon;
			}
		}

		list( $items, $plan_info ) = $this->prepare_items( $item_ids, $order_type, $coupon );

		// Iterate with each item and check if coupon is applicable @since 3.3.0.
		$is_coupon_applicable = false;
		if ( $coupon ) {
			foreach ( $items as $item ) {
				if ( ! $is_coupon_applicable ) {
					$is_coupon_applicable = $this->coupon_model->is_coupon_applicable( $coupon, $item['item_id'], $order_type );
				}
			}
			if ( $is_coupon_applicable ) {
				$is_coupon_applied = true;
			}
		}

		if ( $is_coupon_applied ) {
			$items        = $this->calculate_discount( $items, $coupon->discount_type, $coupon->discount_amount );
			$coupon_title = $coupon->coupon_title;
		}

		$should_calculate_tax = Tax::should_calculate_tax();
		$tax_included         = Tax::is_tax_included_in_price();
		$tax_rate             = Tax::get_user_tax_rate();

		// Keep calculated price for each item.
		foreach ( $items as $item ) {
			$discount_amount        = isset( $item['discount_amount'] ) ? $item['discount_amount'] : 0;
			$has_discount_amount    = $discount_amount > 0;
			$item['discount_price'] = $has_discount_amount ? max( 0, $item['discount_price'] ) : null;

			$display_price         = isset( $item['sale_price'] ) ? $item['sale_price'] : $item['regular_price'];
			$display_price         = $has_discount_amount ? $item['discount_price'] : $display_price;
			$item['display_price'] = $display_price;

			$item['tax_amount']          = 0;
			$item['tax_amount_readable'] = '';

			if ( $should_calculate_tax ) {
				$tax_amount = Tax::calculate_tax( $display_price, $tax_rate );
				// translators: %1$s: tax amount %2$s: included text or empty string.
				$tax_amount_readable = sprintf( __( 'Tax: %1$s%2$s', 'tutor' ), tutor_get_formatted_price( $tax_amount ), $tax_included ? __( ' included', 'tutor' ) : '' );

				$item['tax_amount']          = $tax_amount;
				$item['tax_amount_readable'] = $tax_amount_readable;
			}

			$sale_discount_amount         = isset( $item['sale_price'] ) ? $item['regular_price'] - $item['sale_price'] : 0;
			$item['sale_discount_amount'] = $sale_discount_amount;

			$response['items'][] = (object) $item;

			$subtotal_price  += $item['regular_price'];
			$coupon_discount += $discount_amount;
			$sale_discount   += $sale_discount_amount;

			$additional_items = $item['additional_items'] ?? array();
			foreach ( $additional_items as $additional_item ) {
				$subtotal_price += $additional_item['regular_price'] ?? 0;
			}

			if ( isset( $item['tax_collection'] ) && false === $item['tax_collection'] ) {
				$tax_exempt_price += $display_price;
				$tax_exempt_price += array_sum( array_column( $additional_items, 'regular_price' ) );
			}
		}

		$total_price = $subtotal_price - ( $coupon_discount + $sale_discount );
		$tax_amount  = 0;

		if ( $should_calculate_tax ) {
			$tax_amount        = Tax::calculate_tax( $total_price, $tax_rate );
			$tax_exempt_amount = Tax::calculate_tax( $tax_exempt_price, $tax_rate );
			$tax_amount        = $tax_amount - $tax_exempt_amount;
		}

		$total_price_without_tax = $total_price;
		if ( ! Tax::is_tax_included_in_price() ) {
			$total_price += $tax_amount;
		}

		// Total price should not negative.
		$total_price = max( 0, $total_price );

		$response['plan_info'] = $plan_info;

		$response['total_items']       = tutor_utils()->count( $items );
		$response['coupon_type']       = $coupon_type;
		$response['coupon_code']       = $is_coupon_applied ? $coupon->coupon_code : null;
		$response['coupon_title']      = $coupon_title;
		$response['is_coupon_applied'] = $is_coupon_applied;

		$response['subtotal_price']          = $subtotal_price;
		$response['coupon_discount']         = $coupon_discount;
		$response['sale_discount']           = $sale_discount;
		$response['tax_rate']                = $tax_rate;
		$response['total_price_without_tax'] = $total_price_without_tax;
		$response['tax_exempt_amount']       = $tax_exempt_amount;
		$response['tax_amount']              = $tax_amount;
		$response['total_price']             = $total_price;
		$response['order_type']              = $order_type;

		$response['formatted_total_price_without_tax'] = tutor_get_formatted_price( $total_price_without_tax );
		$response['formatted_total_price']             = tutor_get_formatted_price( $total_price );

		return (object) $response;
	}

	/**
	 * Resolve checkout user id
	 *
	 * @since 4.2.5
	 *
	 * @return int
	 */
	private function resolve_checkout_user_id() {
		$is_guest_checkout_enabled = apply_filters( 'tutor_is_guest_checkout_enabled', false );
		$current_user_id           = get_current_user_id();

		if ( ! $current_user_id ) {
			if ( ! $is_guest_checkout_enabled ) {
				wp_die( esc_html( tutor_utils()->error_message( 'invalid_req' ) ) );
			}

			// Generate a temporary identifier for the guest user.
			$current_user_id = wp_rand();
			add_filter( 'tutor_checkout_user_id', fn() => $current_user_id );
		}

		return $current_user_id;
	}

	/**
	 * Validate pay now request.
	 *
	 * @since 3.0.0
	 * @since 4.2.5 Added consent, incomplete order, and cart items validation.
	 *
	 * @param array $request         The request data array.
	 * @param int   $current_user_id Current user ID.
	 *
	 * @return array|true If validation fails return error messages array else validation passed return true.
	 */
	protected function validate_pay_now_request( array $request, int $current_user_id = 0 ) {
		// Reset on new validation request.
		$errors                  = array();
		$this->order_data        = null;
		$this->validated_consent = array();

		$order_types_str  = implode( ',', array( OrderModel::TYPE_SINGLE_ORDER, OrderModel::TYPE_SUBSCRIPTION, OrderModel::TYPE_RENEWAL ) );
		$validation_rules = array_merge(
			array(
				'object_ids'     => 'required|regex:/^[0-9]+(,[0-9]+)*$/',
				'order_type'     => "required|match_string:{$order_types_str}",
				'payment_method' => 'required',
				'payment_type'   => 'if_input|match_string:automate,manual'
			),
			$this->billing_model->get_validation_rules()
		);

		$validation = ValidationHelper::validate( $validation_rules, $request );

		if ( $validation->success ) {
			// Validate the billing country and state to prevent tax reduction abuse.
			$errors = array_merge(
				$errors,
				$this->billing_model->validate_billing_location(
					$request['billing_country'],
					$request['billing_state']
				)
			);

			// Validate cart items.
			$object_ids = $this->parse_object_ids( $request['object_ids'] );
			$cart_check = $this->validate_cart_items( $object_ids, $request['order_type'] );

			$errors = array_merge( $errors, true === $cart_check ? array() : (array) $cart_check );
		} else {
			$errors = array_merge( array(), ...array_values( array_map( fn( $error ) => (array) $error, $validation->errors ) ) );
		}

		// Validate incomplete order if user is not guest.
		$order_id = Input::get( 'order_id', 0, Input::TYPE_INT );
		if ( $current_user_id > 0 && $order_id ) {
			$order_data = OrderModel::get_valid_incomplete_order( $order_id, $current_user_id, true );
			if ( ! $order_data || OrderModel::TYPE_SINGLE_ORDER !== $order_data->order_type ) {
				$errors[] = __( 'Invalid order', 'tutor' );
			} else {
				$this->order_data = $order_data;
			}
		}

		// Validate consent, If it's configured for checkout.
		$validate_consent = LegalConsent::validate_consent( LegalConsent::DISPLAY_ON_CHECKOUT, $request );
		if ( is_wp_error( $validate_consent ) ) {
			$errors[] = $validate_consent->get_error_message();
		} else {
			$this->validated_consent = (array) $validate_consent;
		}

		return empty( $errors ) ? true : $errors;
	}

	/**
	 * Keep only the allowed keys from an array.
	 *
	 * @since 4.2.5
	 *
	 * @param array $data          The source array.
	 * @param array $allowed_keys  The keys to retain.
	 *
	 * @return array
	 */
	protected function filter_allowed_keys( $data, $allowed_keys ) {
		return array_intersect_key( $data, array_flip( $allowed_keys ) );
	}

	/**
	 * Get allowed order fields.
	 *
	 * @since 4.2.5
	 *
	 * @return array
	 */
	protected function get_allowed_order_fields() {
		return array(
			'object_ids',
			'coupon_code',
			'payment_method',
			'payment_type',
			'order_type',
		);
	}

	/**
	 * Save billing info.
	 *
	 * @since 4.2.5
	 *
	 * @param int   $user_id The user ID.
	 * @param array $fields  The billing fields.
	 *
	 * @return array An array of error messages.
	 */
	protected function save_billing_info( $user_id, $fields ) {
		$billing_info  = $this->billing_model->get_info( $user_id );

		if ( $billing_info ) {
			$update_billing = $this->billing_model->update( $fields, array( 'user_id' => $user_id ) );
			if ( ! $update_billing ) {
				return new WP_Error(
					'billing_info_update_failed',
					__( 'Billing information update failed!', 'tutor' )
				);
			}
		} else {
			// Save billing info.
			$fields['user_id'] = $user_id;

			$save = $this->billing_model->insert( $fields );
			if ( ! $save ) {
				return new WP_Error(
					'billing_info_save_failed',
					__( 'Billing info save failed!', 'tutor' )
				);
			}
		}

		return true;
	}

	/**
	 * Filter whether a course can be purchased as a single order.
	 *
	 * @since 4.2.5
	 *
	 * @param bool|WP_Error $can_purchase Result of earlier checks.
	 * @param int           $course_id    Course ID.
	 *
	 * @return bool|WP_Error True/false from earlier checks, or WP_Error when single purchase isn't allowed.
	 */
	public function filter_can_purchase_course( $can_purchase, $course_id ) {
		// Respect an earlier failure instead of overwriting its reason.
		if ( true !== $can_purchase ) {
			return $can_purchase;
		}

		if ( ! Course::is_single_purchase_allowed( $course_id ) ) {
			return new WP_Error(
				'course_single_purchase_disabled',
				sprintf(
					/* translators: %s: course title. */
					__( '"%s" is not available for single purchase.', 'tutor' ),
					get_the_title( $course_id )
				)
			);
		}

		$maximum_students = (int) tutor_utils()->get_course_settings( $course_id, 'maximum_students' );

		// A student who already has an enrollment (completed or pending) does not need a new seat.
		if ( ! $maximum_students || EnrollmentModel::is_enrolled( $course_id, 0, false ) ) {
			return $can_purchase;
		}

		if ( tutor_utils()->is_course_fully_booked( $course_id ) ) {
			return new WP_Error(
				'course_fully_booked',
				sprintf(
					/* translators: %s: course title. */
					__( '"%s" is fully booked and is no longer available for purchase.', 'tutor' ),
					get_the_title( $course_id )
				)
			);
		}

		// Other students who are still paying also take a seat.
		if ( ( new OrderModel() )->count_taken_seats( (int) $course_id, get_current_user_id() ) >= $maximum_students ) {
			return new WP_Error(
				'course_seats_on_hold',
				sprintf(
					/* translators: %s: course title. */
					__( '"%s" has no seats available right now. Please try again later.', 'tutor' ),
					get_the_title( $course_id )
				)
			);
		}

		return $can_purchase;
	}

	/**
	 * Validate cart items
	 *
	 * @since 4.2.5
	 *
	 * @param array  $object_ids The object IDs.
	 * @param string $order_type The order type.
	 *
	 * @return true|string[] True if valid, otherwise a list of error messages.
	 */
	public function validate_cart_items( array $object_ids, string $order_type ) {
		if ( empty( $object_ids ) ) {
			return array( __( 'Invalid cart items', 'tutor' ) );
		}

		$errors = array();
		$check  = function ( $result ) use ( &$errors ) {
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
			}
		};

		switch ( $order_type ) {
			case OrderModel::TYPE_SINGLE_ORDER:
				foreach ( $object_ids as $object_id ) {
					$can_purchase = apply_filters( 'tutor_can_purchase_course', true, $object_id );
					$check( $can_purchase );
				}
				break;

			case OrderModel::TYPE_SUBSCRIPTION:
				$plan_id      = absint( $object_ids[0] ?? 0 );
				$can_purchase = apply_filters( 'tutor_can_purchase_plan', true, $plan_id );
				$check( $can_purchase );
				break;

			default:
				return array( __( 'Invalid order type', 'tutor' ) );
		}

		return empty( $errors ) ? true : $errors;
	}

	/**
	 * Build the transient key used to store checkout errors for a user.
	 *
	 * @since 4.2.5
	 *
	 * @param int $user_id User ID.
	 *
	 * @return string
	 */
	protected static function prepare_checkout_error_key( int $user_id ): string {
		return self::PAY_NOW_ERROR_TRANSIENT_KEY . $user_id;
	}

	/**
	 * Set checkout errors in transient.
	 *
	 * @since 4.2.5
	 *
	 * @param array $errors The errors array.
	 * @param int   $user_id The user ID.
	 *
	 * @return void
	 */
	protected static function set_checkout_errors( array $errors, int $user_id ): void {
		set_transient( self::prepare_checkout_error_key( $user_id ), $errors, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Get checkout errors from transient.
	 *
	 * @since 4.2.5
	 *
	 * @param int $user_id The user ID.
	 *
	 * @return array
	 */
	public static function get_checkout_errors( int $user_id ): array {
		$key    = self::prepare_checkout_error_key( $user_id );
		$errors = get_transient( $key );

		if ( false === $errors ) {
			return array();
		}

		delete_transient( $key );

		return (array) $errors;
	}

	/**
	 * Build the transient key used to store checkout alert message for a user.
	 *
	 * @since 4.2.5
	 *
	 * @param int $user_id User ID.
	 *
	 * @return string
	 */
	protected static function prepare_checkout_alert_key( int $user_id ):string {
		return self::PAY_NOW_ALERT_MSG_TRANSIENT_KEY . $user_id;
	}

	/**
	 * Set checkout alert message in transient.
	 *
	 * @since 4.2.5
	 *
	 * @param string $type Alert type.
	 * @param string $message Alert message.
	 * @param int    $user_id The user ID.
	 *
	 * @return void
	 */
	protected static function set_checkout_alert( string $type, string $message, int $user_id ): void {
		$data = array(
			'alert'   => $type,
			'message' => $message,
		);
		set_transient( self::prepare_checkout_alert_key( $user_id ), $data, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Get checkout alert message from transient.
	 *
	 * @since 4.2.5
	 *
	 * @param int $user_id The user ID.
	 *
	 * @return array
	 */
	public static function get_checkout_alert( int $user_id ): array {
		$key   = self::prepare_checkout_alert_key( $user_id );
		$alert = get_transient( $key );

		if ( false === $alert ) {
			return array();
		}

		delete_transient( $key );

		return (array) $alert;
	}

	/**
	 * Parse object IDs.
	 *
	 * @since 4.2.5
	 *
	 * @param string $object_ids The object IDs.
	 *
	 * @return array
	 */
	protected function parse_object_ids( string $object_ids ): array {
		return array_unique( array_filter( array_map( 'absint', explode( ',', $object_ids ) ) ) );
	}

	/**
	 * Handle the checkout form submission.
	 *
	 * Creates a pending order, prepares the payment data, and proceeds to the payment gateway.
	 *
	 * @since 3.0.0
	 *
	 * @return void
	 */
	public function pay_now() {
		$errors = array();

		$current_user_id = $this->resolve_checkout_user_id();
		$is_guest_user   = ! is_user_logged_in();

		if ( ! tutor_utils()->is_nonce_verified() ) {
			self::set_checkout_alert( 'danger', tutor_utils()->error_message( 'nonce' ), $current_user_id );
			return;
		}

		$request   = Input::sanitize_array( $_POST ); //phpcs:ignore --sanitized.
		$validated = $this->validate_pay_now_request( $request, $current_user_id );

		if ( true !== $validated ) {
			$this->set_checkout_errors( (array) $validated, $current_user_id );
			return;
		}

		$order_fields   = $this->filter_allowed_keys( $request, $this->get_allowed_order_fields() );
		$object_ids     = $this->parse_object_ids( $request['object_ids'] );
		$coupon_code    = isset( $order_fields['coupon_code'] ) ? $order_fields['coupon_code'] : '';
		$payment_method = $order_fields['payment_method'];
		$payment_type   = 'free' === strtolower( $payment_method ) ? 'manual' : $order_fields['payment_type'];
		$order_type     = $order_fields['order_type'];

		$checkout_data = $this->prepare_checkout_items( $object_ids, $order_type, $coupon_code );

		if ( ! isset( $checkout_data->items ) || ! tutor_utils()->count( $checkout_data->items ) ) {
			$errors[] = __( 'No items found for purchase', 'tutor' );
		}

		if ( $checkout_data->total_price > 0 && 'free' === $payment_method ) {
			$errors[] = __( 'Select a payment method', 'tutor' );
		}

		if ( ! empty( $errors ) ) {
			$this->set_checkout_errors( $errors, $current_user_id );
			return;
		}

		$order_data = $this->place_order(
			$current_user_id,
			$checkout_data,
			$order_type,
			$payment_method,
			$is_guest_user,
			$this->order_data,
			$request
		);

		if ( is_wp_error( $order_data ) ) {
			$this->set_checkout_errors( array( $order_data->get_error_message() ), $current_user_id );
			return;
		}

		do_action( 'tutor_after_checkout_consent', $order_data['user_id'], $this->validated_consent );

		$this->process_payment( $order_data, $payment_method, $payment_type, $order_type );
	}

	/**
	 * Place order by creating or updating order and reserving coupon.
	 *
	 * @since 4.2.5
	 *
	 * @param int    $current_user_id         Current user ID.
	 * @param object $checkout_data           Prepared checkout data.
	 * @param string $order_type              Order type.
	 * @param string $payment_method          Payment method.
	 * @param bool   $is_guest_user           Whether user is guest.
	 * @param mixed  $order_data              Existing incomplete order data (if any).
	 * @param array  $request                 Request data.
	 *
	 * @return array|WP_Error Placed order data array, or WP_Error on failure.
	 */
	protected function place_order( $current_user_id, $checkout_data, string $order_type, string $payment_method, bool $is_guest_user = false, $order_data = null, $request = array() ) {
		$items = array();
		foreach ( $checkout_data->items as $item ) {
			$items[] = array(
				'item_id'        => $item->item_id,
				'regular_price'  => $item->regular_price,
				'sale_price'     => $item->sale_price,
				'discount_price' => $item->discount_price,
				'coupon_code'    => $item->is_coupon_applied ? $item->coupon_code : null,
			);
		}

		$args = apply_filters(
			'tutor_order_create_args',
			array(
				'payment_method'  => $payment_method,
				'coupon_amount'   => $checkout_data->coupon_discount,
				'discount_amount' => $checkout_data->sale_discount,
			)
		);

		$billing_fillable_fields = $this->filter_allowed_keys( $request, $this->billing_model->get_fillable_fields() );

		if ( $is_guest_user ) {
			$guest_user = apply_filters( 'tutor_guest_user_id', $current_user_id, $order_data, $billing_fillable_fields );
			if ( is_wp_error( $guest_user ) ) {
				// Delete the billing info if user registration failed.
				DB::table( 'tutor_customers' )->where( 'user_id', $current_user_id )->delete();

				add_filter( 'tutor_checkout_user_id', fn () => $current_user_id );

				// translators: wp error message.
				$error_msg = sprintf( esc_html_x( 'Order placement failed. %s', 'guest checkout', 'tutor' ), $guest_user->get_error_message() );
				return new WP_Error( 'guest_registration_failed', $error_msg );
			}

			$current_user_id = $guest_user;
		}

		$coupon_code = isset( $checkout_data->coupon_code ) ? $checkout_data->coupon_code : '';

		$order_model = new OrderModel();
		$is_locked   = false;

		try {
			$save_billing_info = $this->save_billing_info( $current_user_id, $billing_fillable_fields );
			if ( is_wp_error( $save_billing_info ) ) {
				return new WP_Error( 'save_billing_info_failed', $save_billing_info->get_error_message() );
			}

			// Check the seats again and place the order under a lock, so two students cannot take the same seat.
			$object_ids = array_column( $items, 'item_id' );
			if ( OrderModel::TYPE_SINGLE_ORDER === $order_type && $order_model->has_student_limit( $object_ids ) ) {
				$is_locked = $order_model->lock_seats();
				if ( ! $is_locked ) {
					return new WP_Error( 'seat_lock_failed', __( 'Another order is being placed. Please try again.', 'tutor' ) );
				}

				$validated = $this->validate_cart_items( $object_ids, $order_type );
				if ( true !== $validated ) {
					return new WP_Error( 'course_not_available', implode( ' ', $validated ) );
				}
			}

			if ( ! empty( $order_data ) ) {
				$order_id   = $order_data->id;
				$order_data = $this->order_ctrl->update_order(
					$order_id,
					$current_user_id,
					$items,
					OrderModel::PAYMENT_UNPAID,
					$order_type,
					$coupon_code,
					$args,
					true
				);
			} else {
				$order_data = $this->order_ctrl->create_order(
					$current_user_id,
					$items,
					OrderModel::PAYMENT_UNPAID,
					$order_type,
					$coupon_code,
					$args,
					false
				);
			}
		} catch ( \Throwable $th ) {
			return new WP_Error( 'order_placement_failed', $th->getMessage() );
		} finally {
			if ( $is_locked ) {
				$order_model->unlock_seats();
			}
		}

		if ( empty( $order_data ) ) {
			return new WP_Error( 'order_placement_failed', __( 'Failed to place order!', 'tutor' ) );
		}

		$placed_order_id = (int) is_array( $order_data ) && isset( $order_data['id'] ) ? $order_data['id'] : 0;
		$applied_coupon  = is_array( $order_data ) && isset( $order_data['coupon_code'] ) ? $order_data['coupon_code'] : $coupon_code;
		if ( $placed_order_id && ! empty( $applied_coupon ) && $this->coupon_model->is_reservation_required( $applied_coupon ) ) {
			$reserved = $this->coupon_model->reserve_coupon_usage( $placed_order_id, $applied_coupon, (int) $current_user_id, 30 );
			if ( ! $reserved ) {
				// Mark order cancelled and return error so student can re-try.
				$order_model = new OrderModel();
				$order_model->update_order( $placed_order_id, array( 'order_status' => OrderModel::ORDER_CANCELLED ) );
				$err_msg = __( 'This coupon is no longer available, its usage limit has been reached, or an order already exists for this course.', 'tutor' );
				return new WP_Error( 'coupon_reservation_failed', $err_msg );
			}
		}

		return $order_data;
	}

	/**
	 * Process payment for the placed order.
	 *
	 * @since 4.2.5
	 *
	 * @param array  $order_data     Order data.
	 * @param string $payment_method Payment method.
	 * @param string $payment_type   Payment type (automate|manual).
	 * @param string $order_type     Order type.
	 *
	 * @return void
	 */
	protected function process_payment( array $order_data, string $payment_method, string $payment_type, string $order_type ) {
		if ( 'automate' === $payment_type ) {
			try {
				$payment_data = self::prepare_payment_data( $order_data );
				$this->proceed_to_payment( $payment_data, $payment_method, $order_type );
			} catch ( \Throwable $th ) {
				tutor_log( $th );
				tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_data['id'], $th->getMessage() );
			}
		} else {
			// Set alert message session.
			$this->set_pay_now_alert_msg( $order_data );
			tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_SUCCESS, $order_data['id'] );
		}
	}

	/**
	 * Prepare payment data
	 *
	 * @since 3.0.0
	 *
	 * @param array $order Order object.
	 *
	 * @return mixed
	 */
	public static function prepare_payment_data( array $order ) {
		$site_name     = get_bloginfo( 'name' );
		$order_id      = $order['id'];
		$order_user_id = $order['user_id'];
		$user_data     = get_userdata( $order_user_id );

		$items          = array();
		$subtotal_price = $order['subtotal_price'];
		$total_price    = $order['total_price'];
		$grand_total    = $total_price;
		$order_type     = $order['order_type'];

		$currency_code   = tutor_utils()->get_option( OptionKeys::CURRENCY_CODE, 'USD' );
		$currency_symbol = tutor_get_currency_symbol_by_code( $currency_code );
		$currency_info   = tutor_get_currencies_info_by_code( $currency_code );

		$billing_info = ( new BillingModel() )->get_info( $order_user_id );

		$country_info = tutor_get_country_info_by_name( $billing_info->billing_country );

		$country = (object) array(
			'name'         => $country_info['name'],
			'numeric_code' => $country_info['numeric_code'],
			'alpha_2'      => $country_info['alpha_2'],
			'alpha_3'      => $country_info['alpha_3'],
			'phone_code'   => $country_info['phone_code'],
		);

		$billing_name = $billing_info ? trim( $billing_info->billing_first_name . ' ' . $billing_info->billing_last_name ) : $user_data->display_name;

		$shipping_and_billing = array(
			'name'         => $billing_name,
			'address1'     => $billing_info->billing_address ?? '',
			'address2'     => $billing_info->billing_address ?? '',
			'city'         => $billing_info->billing_city ?? '',
			'state'        => $billing_info->billing_state ?? '',
			'region'       => '',
			'postal_code'  => $billing_info->billing_zip_code ?? '',
			'country'      => $country,
			'phone_number' => $billing_info->billing_phone ?? '',
			'email'        => $billing_info->billing_email ?? '',
		);

		$customer_info = $shipping_and_billing;

		foreach ( $order['items'] as $item ) {
			$item    = (object) $item;
			$item_id = $item->item_id ?? $item->id;

			if ( OrderModel::TYPE_SINGLE_ORDER === $order_type ) {
				$items[] = array(
					'item_id'          => $item_id,
					'item_name'        => get_the_title( $item_id ),
					'regular_price'    => $item->sale_price > 0 ? $item->sale_price : $item->regular_price,
					'quantity'         => 1,
					'discounted_price' => is_null( $item->discount_price ) || '' === $item->discount_price ? null : $item->discount_price,
				);
			}

			if ( in_array( $order_type, array( OrderModel::TYPE_SUBSCRIPTION, OrderModel::TYPE_RENEWAL ), true ) ) {
				$subscription_items = apply_filters( 'tutor_checkout_subscription_payment_items', array(), $item, $order_id );
				foreach ( $subscription_items as $subscription_item ) {
					$items[] = $subscription_item;
				}
			}
		}

		if ( isset( $order['tax_amount'] ) && ! Tax::is_tax_included_in_price() ) {
			$grand_total += $order['tax_amount'];

			/* translators: %s: tax rate */
			$tax_item = sprintf( __( 'Tax (%s)', 'tutor' ), $order['tax_rate'] . '%' );
			$items[]  = array(
				'item_id'          => 'tax',
				'item_name'        => $tax_item,
				'regular_price'    => $order['tax_amount'],
				'quantity'         => 1,
				'discounted_price' => null,
			);
		}

		return (object) array(
			'items'              => (object) $items,
			'subtotal'           => floatval( $subtotal_price ),
			'total_price'        => floatval( $total_price ),
			'order_id'           => $order_id,
			'order_user_id'      => $order_user_id,
			'store_name'         => $site_name,
			'order_description'  => 'Tutor Order',
			'tax'                => 0,
			'currency'           => (object) array(
				'code'         => $currency_code,
				'symbol'       => $currency_symbol,
				'name'         => $currency_info['name'] ?? '',
				'locale'       => $currency_info['locale'] ?? '',
				'numeric_code' => $currency_info['numeric_code'] ?? '',
			),
			'country'            => $country,
			'shipping_charge'    => 0,
			'coupon_discount'    => 0,
			'shipping_address'   => (object) $shipping_and_billing,
			'billing_address'    => (object) $shipping_and_billing,
			'decimal_separator'  => tutor_utils()->get_option( OptionKeys::DECIMAL_SEPARATOR, '.' ),
			'thousand_separator' => tutor_utils()->get_option( OptionKeys::THOUSAND_SEPARATOR, '.' ),
			'customer'           => (object) $customer_info,
		);
	}

	/**
	 * Prepare payment data
	 *
	 * @since 3.0.0
	 *
	 * @param int $order_id Order id.
	 *
	 * @throws \Exception Throw exception if order not found.
	 *
	 * @return mixed
	 */
	public static function prepare_recurring_payment_data( int $order_id ) {
		$order_data = ( new OrderModel() )->get_order_by_id( $order_id );
		if ( ! $order_data ) {
			throw new \Exception( esc_html( __( 'Order not found!', 'tutor' ) ) );
		}

		$amount = $order_data->total_price;

		$order_user_id = $order_data->student->id;
		$user_data     = get_userdata( $order_user_id );

		$currency_code   = tutor_utils()->get_option( OptionKeys::CURRENCY_CODE, 'USD' );
		$currency_symbol = tutor_get_currency_symbol_by_code( $currency_code );
		$currency_info   = tutor_get_currencies_info_by_code( $currency_code );

		$billing_info = ( new BillingModel() )->get_info( $order_user_id );

		$country_info = tutor_get_country_info_by_name( $billing_info->billing_country );

		$country = (object) array(
			'name'         => $country_info['name'],
			'numeric_code' => $country_info['numeric_code'],
			'alpha_2'      => $country_info['alpha_2'],
			'alpha_3'      => $country_info['alpha_3'],
			'phone_code'   => $country_info['phone_code'],
		);

		$billing_name = $billing_info ? trim( $billing_info->billing_first_name . ' ' . $billing_info->billing_last_name ) : $user_data->display_name;

		$shipping_and_billing = array(
			'name'         => $billing_name,
			'address1'     => $billing_info->billing_address ?? '',
			'address2'     => $billing_info->billing_address ?? '',
			'city'         => $billing_info->billing_city ?? '',
			'state'        => $billing_info->billing_state ?? '',
			'region'       => '',
			'postal_code'  => $billing_info->billing_zip_code ?? '',
			'country'      => $country,
			'phone_number' => $billing_info->billing_phone ?? '',
			'email'        => $billing_info->billing_email ?? '',
		);

		$customer_info = $shipping_and_billing;

		return (object) array(
			'type'             => 'recurring',
			'previous_payload' => $order_data->payment_payloads,
			'total_amount'     => floatval( $amount ),
			'sub_total_amount' => floatval( $amount ),
			'currency'         => (object) array(
				'code'         => $currency_code,
				'symbol'       => $currency_symbol,
				'name'         => $currency_info['name'] ?? '',
				'locale'       => $currency_info['locale'] ?? '',
				'numeric_code' => $currency_info['numeric_code'] ?? '',
			),
			'order_id'         => $order_id,
			'order_user_id'    => $order_user_id,
			'customer'         => (object) $customer_info,
			'shipping_address' => (object) $shipping_and_billing,
		);
	}

	/**
	 * Proceed to payment
	 *
	 * @since 3.0.0
	 *
	 * @param mixed  $payment_data Payment data for making order.
	 * @param string $payment_method Payment method name.
	 * @param string $order_type Order type.
	 *
	 * @throws \Throwable Throw throwable if error occur.
	 * @throws \Exception Throw exception if payment gateway is invalid.
	 *
	 * @return void
	 */
	public function proceed_to_payment( $payment_data, $payment_method, $order_type ) {
		$payment_gateways = apply_filters( 'tutor_gateways_with_class', Ecommerce::payment_gateways_with_ref(), $payment_method );

		$payment_gateway_class = isset( $payment_gateways[ $payment_method ] )
								? $payment_gateways[ $payment_method ]['gateway_class']
								: null;

		if ( $payment_gateway_class ) {
			try {

				add_filter(
					'tutor_ecommerce_webhook_url',
					function ( $url ) use ( $payment_method ) {
						$url = add_query_arg( array( 'payment_method' => $payment_method ), $url );
						return $url;
					}
				);

				add_filter(
					'tutor_ecommerce_payment_success_url_args',
					function ( $args ) use ( $payment_data ) {
						$args['order_id'] = $payment_data->order_id;
						return $args;
					}
				);
				add_filter(
					'tutor_ecommerce_payment_cancelled_url_args',
					function ( $args ) use ( $payment_data ) {
						$args['order_id'] = $payment_data->order_id;
						return $args;
					}
				);

				$gateway_instance = Ecommerce::get_payment_gateway_object( $payment_gateway_class );
				$gateway_instance->setup_payment_and_redirect( $payment_data );
			} catch ( \Throwable $th ) {
				throw $th;
			}
		} else {
			throw new \Exception( 'Invalid payment gateway class' );
		}
	}

	/**
	 * Restrict checkout page
	 *
	 * @return void
	 */
	public function restrict_checkout_page() {
		$page_id = self::get_page_id();
		if ( ! $page_id || ! is_page( $page_id ) ) {
			return;
		}

		$course_id = Input::get( 'course_id', 0, Input::TYPE_INT );

		if ( $course_id ) {
			$can_buy    = apply_filters( 'tutor_can_purchase_course', true, $course_id );
			$course_url = get_post_permalink( $course_id );
			if ( is_wp_error( $can_buy ) ) {
				wp_safe_redirect( tutor_utils()->get_nocache_url( $course_url ) );
				exit;
			}
		}

		$cart_page_url = CartController::get_page_url();

		if ( ! is_user_logged_in() && ! apply_filters( 'tutor_is_guest_checkout_enabled', false ) ) {
			wp_safe_redirect( $cart_page_url );
			exit;
		}

		$user_id        = tutils()->get_user_id();
		$cart_model     = new CartModel();
		$has_cart_item  = $cart_model->has_item_in_cart( $user_id );
		$buy_now        = Settings::is_buy_now_enabled();
		$plan_id        = Input::get( 'plan', 0, Input::TYPE_INT );
		$order_id       = Input::get( 'order_id', 0, Input::TYPE_INT );
		$checkout_error = get_transient( self::PAY_NOW_ERROR_TRANSIENT_KEY . $user_id );

		if ( ! $has_cart_item && ! $buy_now && ! $plan_id && ! $order_id && ! tutor_utils()->count( $checkout_error ) ) {
			wp_safe_redirect( $cart_page_url );
			exit;
		}
	}

	/**
	 * Set alert message on the session based on
	 * order data
	 *
	 * @since 3.0.0
	 *
	 * @param mixed $order_data Order data or null. If order
	 * data is falsy then failed message will be set.
	 *
	 * @return void
	 */
	private function set_pay_now_alert_msg( $order_data ) {
		$user_id = $order_data ? $order_data['user_id'] : get_current_user_id();
		if ( empty( $order_data ) ) {
			self::set_checkout_alert( 'danger', __( 'Failed to place order!', 'tutor' ), $user_id );
		} else {
			self::set_checkout_alert( 'success', __( 'Your order has been placed successfully!', 'tutor' ), $user_id );
		}
	}

	/**
	 * Pay for the incomplete order
	 *
	 * Redirect to the payment gateway to complete the order
	 * After completing the process it will redirect user to
	 * order placement page
	 *
	 * @since 3.0.0
	 *
	 * @return void
	 */
	public function pay_incomplete_order() {

		// Authentication check.
		if ( ! is_user_logged_in() ) {
			tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, 0, __( 'Please log in first', 'tutor' ) );
		}

		$order_id       = Input::post( 'order_id', 0, Input::TYPE_INT );
		$payment_method = Input::post( 'payment_method', '' );
		$request        = Input::sanitize_array( $_POST ); //phpcs:ignore -- $POST sanitized

		$billing_model           = new BillingModel();
		$billing_fillable_fields = array_intersect_key( $request, array_flip( $billing_model->get_fillable_fields() ) );

		if ( ! tutor_utils()->is_nonce_verified() ) {
			tutor_utils()->redirect_to( tutor_utils()->tutor_dashboard_url( 'purchase_history' ), tutor_utils()->error_message( 'nonce' ), 'error' );
			exit;
		}

		if ( $order_id ) {
			$order_model = new OrderModel();
			$order_data  = $order_model->get_order_by_id( $order_id );
			if ( $order_data && get_current_user_id() === (int) $order_data->user_id ) {
				try {

					// Revalidate courses before payment, except those the student is already enrolled in (e.g. manual enrollment).
					if ( $order_model->is_single_order( $order_data ) ) {
						$object_ids = array_filter(
							array_column( $order_data->items, 'id' ),
							fn( $object_id ) => ! EnrollmentModel::is_enrolled( $object_id, (int) $order_data->user_id, false )
						);
						$validated  = empty( $object_ids ) ? true : $this->validate_cart_items( $object_ids, $order_data->order_type );

						if ( true !== $validated ) {
							tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_data->id, implode( ' ', $validated ) );
							return;
						}
					}

					if ( ! empty( $payment_method ) && OrderModel::PAYMENT_METHOD_MANUAL === $order_data->payment_method ) {
						$billing_info = $billing_model->get_info( $order_data->user_id );
						if ( $billing_info ) {
							$update_billing = $billing_model->update( wp_slash( $billing_fillable_fields ), array( 'user_id' => $order_data->user_id ) );

							if ( ! $update_billing ) {
								tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_data->id, __( 'Billing information update failed!', 'tutor' ) );
							}
						} else {
							// Save billing info.
							$billing_fillable_fields['user_id'] = $order_data->user_id;

							$save = $billing_model->insert( $billing_fillable_fields );

							if ( ! $save ) {
								tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_data->id, __( 'Billing info save failed!', 'tutor' ) );
							}
						}

						$update_order_data                   = $order_model->get_recalculated_order_tax_data( $order_id );
						$update_order_data['payment_method'] = $payment_method;

						$updated = $order_model->update_order( $order_data->id, $update_order_data );

						if ( $updated ) {
							$order_data = $order_model->get_order_by_id( $order_id );
						}
					}

					// Revalidate coupon before proceeding to payment.
					if ( ! empty( $order_data->coupon_code ) ) {
						$coupon = $this->coupon_model->get_coupon_by_code( $order_data->coupon_code );
						if ( ! $coupon || ! $this->coupon_model->is_coupon_valid( $coupon, (int) $order_data->user_id, (int) $order_id ) ) {
							$err_msg = __( 'The coupon applied to this order is no longer valid or its usage limit has been reached.', 'tutor' );
							tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_data->id, $err_msg );
							return;
						}

						// Renew reservation hold for this payment attempt.
						$reserved = $this->coupon_model->reserve_coupon_usage( (int) $order_id, $order_data->coupon_code, (int) $order_data->user_id, 30 );
						if ( ! $reserved ) {
							$err_msg = __( 'The coupon applied to this order is no longer available.', 'tutor' );
							tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_data->id, $err_msg );
							return;
						}
					}

					// $payment_data = $this->prepare_payment_data( (array) $order_data, $payment_method ? $payment_method : $order_data->payment_method, $order_data->order_type );
					$payment_data = $this->prepare_payment_data( (array) $order_data );
					$this->proceed_to_payment( $payment_data, $payment_method ? $payment_method : $order_data->payment_method, $order_data->order_type );
				} catch ( \Throwable $th ) {
					tutor_log( $th );
					tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_data->id, $th->getMessage() );
				}
			} else {
				$error_msg = __( 'Order not found!', 'tutor' );
				tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_id, $error_msg );
			}
		} else {
			$error_msg = __( 'Invalid order ID!', 'tutor' );
			tutor_redirect_after_payment( OrderModel::ORDER_PLACEMENT_FAILED, $order_id, $error_msg );
		}
	}


	/**
	 * Retrieve course data for a given set of order items.
	 *
	 * @since 3.9.0
	 *
	 * @param array $order_items Array of order item objects.
	 * @return array{
	 *     courses: array{
	 *         total_count: int,
	 *         results: \WP_Post[]
	 *     }
	 * }
	 */
	public function get_courses_data_by_order_items( $order_items ): array {

		$results = array();

		foreach ( $order_items as $item ) {

			$course = get_post( $item->id );

			if ( $course instanceof \WP_Post ) {
				$results[] = $course;
			}
		}

		return array(
			'courses' => array(
				'total_count' => count( $results ),
				'results'     => $results,
			),
		);
	}
}
