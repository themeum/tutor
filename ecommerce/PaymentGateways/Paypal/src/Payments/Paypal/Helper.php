<?php

namespace Ollyo\PaymentHub\Payments\Paypal;

use Ollyo\PaymentHub\Core\Support\Path;
use Ollyo\PaymentHub\Contracts\Config\RepositoryContract;
use Tutor\PaymentGateways\Exceptions\HttpRequestException;
use Tutor\PaymentGateways\Utils;

/**
 * Paypal Helper Class
 *
 * Builds PayPal request data and formats PayPal error responses.
 *
 * @since 3.0.0
 */
final class Helper {

	/**
	 * Signature headers PayPal sends with every webhook event delivery.
	 *
	 * @since 4.3.0
	 *
	 * @var array
	 */
	const WEBHOOK_SIGNATURE_HEADERS = array(
		'HTTP_PAYPAL_AUTH_ALGO',
		'HTTP_PAYPAL_CERT_URL',
		'HTTP_PAYPAL_TRANSMISSION_ID',
		'HTTP_PAYPAL_TRANSMISSION_SIG',
		'HTTP_PAYPAL_TRANSMISSION_TIME',
	);

	/**
	 * Registrable domain every PayPal certificate URL must resolve to.
	 *
	 * @since 4.3.0
	 *
	 * @var string
	 */
	const CERT_URL_DOMAIN = 'paypal.com';

	/**
	 * Retrieves and formats items from the provided data.
	 *
	 * @param  object $data The data object containing item details.
	 * @return array        An array of formatted items.
	 * @since  3.0.0
	 * @since  4.2.0 Uses Utils::isTotalAmountZero() instead of System::isTotalAmountZero().
	 */
	public static function getItems( &$data ): array {
		$currency       = $data->currency->code;
		$data->subtotal = 0;

		$items = array_map(
			function ( $item ) use ( $currency, $data ) {

				$price = is_null( $item['discounted_price'] ) ? $item['regular_price'] : $item['discounted_price'];
				$price = number_format( $price, 2, '.', '' );

				$data->subtotal += $price * (int) $item['quantity'];

				return array(
					'name'        => $item['item_name'],
					'quantity'    => (string) $item['quantity'],
					'image_url'   => isset( $item['image'] ) && $item['image'] ? Path::clean( $item['image'] ) : null,
					'unit_amount' => array(
						'currency_code' => $currency,
						'value'         => $price,
					),
				);
			},
			(array) $data->items
		);

		$minChargeApplicable = Utils::isTotalAmountZero( $data );

		if ( $minChargeApplicable ) {
			$items[] = array(
				'name'        => 'Minimum Charge',
				'description' => 'Minimum charge to process the payment',
				'quantity'    => '1',
				'unit_amount' => array(
					'currency_code' => $currency,
					'value'         => '0.01',
				),
			);

			$data->total_price += 0.01;
			$data->subtotal    += 0.01;
		}

		return $items;
	}

	/**
	 * Creates the amount data array for a payment request.
	 *
	 * This method constructs and returns an array containing the currency code, total price, and item breakdown
	 * for a payment request. It also includes optional fields for shipping, tax, and discount if they are present in the input data.
	 *
	 * @param  object $data   The input data containing the currency, total price, subtotal, and optional fields.
	 * @return array            The formatted amount data including currency code, total price, and breakdown.
	 * @since  3.0.0
	 */
	public static function createAmountData( $data ): array {
		$returnData = array(
			'currency_code' => $data->currency->code,
			'value'         => number_format( $data->total_price, 2, '.', '' ),
		);

		$extraCharges = array(
			'shipping_charge' => 'shipping',
			'tax'             => 'tax_total',
			'coupon_discount' => 'discount',
			'subtotal'        => 'item_total',
		);

		array_walk(
			$extraCharges,
			function ( $value, $key ) use ( $data, &$returnData ) {

				if ( isset( $data->$key ) && ! empty( $data->$key ) ) {
					$returnData['breakdown'][ $value ] = array(
						'currency_code' => $data->currency->code,
						'value'         => number_format( $data->$key, 2, '.', '' ),
					);
				}
			}
		);

		return $returnData;
	}

	/**
	 * Creates an amount array for recurring payments.
	 *
	 * @param  object $data    The data array containing currency and amount information.
	 * @return array            Returns an array with currency code and amount value.
	 * @since  3.0.0
	 */
	public static function createAmountForRecurring( $data ): array {
		return array(
			'currency_code' => $data->currency->code,
			'value'         => number_format( $data->total_amount, 2, '.', '' ),
		);
	}

	/**
	 * Configures the payment source for one-time payments.
	 *
	 * @param  array              $returnData Reference to the data array to be modified with payment source details.
	 * @param RepositoryContract $config Configuration repository instance providing URLs and payment settings.
	 * @return void
	 * @since  3.0.0
	 */
	public static function getPaymentSourceForOneTime( &$returnData, RepositoryContract $config ): void {
		$returnData['payment_source']['paypal'] = array(

			'experience_context' => array(
				'user_action'               => 'PAY_NOW',
				'payment_method_preference' => 'UNRESTRICTED',
				'return_url'                => $config->get( 'success_url' ),
				'cancel_url'                => $config->get( 'cancel_url' ),
			),
		);

		if ( $config->get( 'save_payment_method' ) ) {
			$returnData['payment_source']['paypal']['attributes']['vault'] = array(

				'store_in_vault' => 'ON_SUCCESS',
				'usage_type'     => 'MERCHANT',
			);
		}
	}


	/**
	 * Build and assign the PayPal payment source for a recurring payment.
	 *
	 * @since 3.9.0
	 *
	 * @param array  $returnData       Reference to the data array that will be updated
	 *                                 with the constructed payment source information.
	 * @param object $previous_payload The previous PayPal payload.
	 *
	 * @return void
	 */
	public static function getPaymentSourceForRecurring( &$returnData, $previous_payload ): void {

		$payment_source = isset( $previous_payload->payment_source ) ? self::built_payment_source_from_vault( $previous_payload ) : self::built_payment_source_from_order_details( $previous_payload );

		if ( $payment_source ) {
			$returnData['payment_source'] = $payment_source;
		}
	}

	/**
	 * Handles the error response from an HTTP request and formats a user-friendly error message.
	 *
	 * This method extracts error details from the response body and constructs a comprehensive
	 * error message. It processes different parts of the error response, including issues,
	 * details, and general error messages, and combines them into a single message string.
	 *
	 * @param  HttpRequestException $errorResponse The error response from the HTTP request.
	 * @return string|null                          The formatted error message.
	 * @since  3.0.0
	 * @since  4.2.0 Accepts HttpRequestException instead of Guzzle's RequestException.
	 */
	public static function handleErrorResponse( $errorResponse ): ?string {
		$message = '';

		if ( ! is_null( $errorResponse->get_response() ) ) {

			$errorBody = json_decode( $errorResponse->get_response()->get_body() );

			if ( ! empty( $errorBody->issues ) ) {
				$message .= self::processIssues( $errorBody->issues );
			}

			if ( ! empty( $errorBody->details ) ) {
				$message .= self::processIssues( $errorBody->details );
			}

			if ( ! empty( $errorBody->error ) && ! empty( $errorBody->error_description ) ) {
				$message .= "{$errorBody->error} : {$errorBody->error_description}. ";
			}

			if ( ! empty( $errorBody->message ) ) {
				$message .= "{$errorBody->name} : {$errorBody->message}. ";
			}

			return $message;
		}

		return null;
	}

	/**
	 * Processes a list of issues from an error response and formats them into a single message string.
	 *
	 * This method iterates over the provided issues, extracting relevant information such as
	 * the issue type, description, and associated fields. It constructs a detailed message string
	 * containing all the extracted information.
	 *
	 * @param  array $issues The list of issues from the error response.
	 * @return string         The formatted message string containing details of all issues.
	 * @since  3.0.0
	 */
	private static function processIssues( $issues ): string {

		$final_message = array_reduce(
			$issues,
			function ( $message, $issue ) {

				if ( ! empty( $issue->issue ) ) {
					$message .= "Issue: {$issue->issue}. ";
				}

				if ( ! empty( $issue->description ) ) {
					$message .= "Description: {$issue->description}. ";
				}

				if ( ! empty( $issue->fields ) ) {
					foreach ( $issue->fields as $field ) {
						if ( ! empty( $field->field ) ) {
							$message .= "Field: {$field->field}. ";
						}
					}
				}

				return $message;
			},
			''
		);

		return $final_message;
	}

	/**
	 * Creates the shipping information array for a payment request.
	 *
	 * This method constructs and returns an array containing the shipping type, receiver's full name,
	 * and address for a payment request.
	 *
	 * @param  object $shipping The shipping data containing the receiver's name and address.
	 * @return array        The formatted shipping information including type, name, and address.
	 * @since  3.0.0
	 * @since  4.2.0 Uses Utils::splitAddress() instead of System::splitAddress().
	 */
	public static function getShippingInfo( $shipping ): array {
		[$address1, $address2] = Utils::splitAddress( $shipping, 300 );

		return array(
			'type'    => 'SHIPPING',
			'name'    => array( 'full_name' => $shipping->name ),
			'address' => array(
				'address_line_1' => $address1,
				'address_line_2' => $address2,
				'admin_area_2'   => $shipping->city,
				'admin_area_1'   => $shipping->region,
				'postal_code'    => $shipping->postal_code,
				'country_code'   => $shipping->country->alpha_2,
			),
		);
	}

	/**
	 * Retrieves the URL from an array of links that matches a specified condition.
	 *
	 * This method filters the provided links array to find the link that matches the given
	 * condition. If a matching link is found, it returns the href property of that link.
	 *
	 * @param  array  $links     The array of links to search through.
	 * @param  string $condition The condition to match against the rel property of the links.
	 * @return string            The URL if a matching link is found, otherwise null.
	 * @since  3.0.0
	 */
	public static function getUrl( $links, $condition ): ?string {
		$matches = array_filter(
			$links,
			function ( $link ) use ( $condition ) {
				return $link->rel === $condition;
			}
		);

		if ( ! $matches ) {
			return null;
		}

		$url = reset( $matches )->href;

		if ( ! self::isPaypalApiUrl( $url ) ) {
			throw new HttpRequestException( 'Refused to send an authenticated PayPal request to a non-PayPal URL.' );
		}

		return $url;
	}

	/**
	 * Checks if the required PayPal webhook variables are present in the server request.
	 *
	 * @param array $server_variables The server variables containing PayPal headers.
	 *
	 * @return bool Returns true if all required variables are present and well formed, false otherwise.
	 * @since  3.0.0
	 * @since  4.3.0 Rejects empty headers and certificate URLs that are not on a PayPal domain.
	 */
	public static function checkWebhookVariables( $server_variables ): bool {
		if ( ! is_array( $server_variables ) ) {
			return false;
		}

		foreach ( self::WEBHOOK_SIGNATURE_HEADERS as $header ) {
			if ( empty( $server_variables[ $header ] ) || ! is_string( $server_variables[ $header ] ) ) {
				return false;
			}
		}

		return self::isPaypalCertUrl( $server_variables['HTTP_PAYPAL_CERT_URL'] );
	}

	/**
	 * Build a PayPal payment source array using stored vault details.
	 *
	 * @since 3.9.0.
	 *
	 * @param object $previous_payload The previous PayPal payload containing
	 *                                 a reference to the vault details link.
	 *
	 * @return array|null The formatted PayPal payment source array, or null if not found.
	 */
	private static function built_payment_source_from_vault( $previous_payload ): ?array {

		$vault_url     = self::getUrl( $previous_payload->payment_source->paypal->attributes->vault->links, 'self' );
		$vault_details = Api::get_vault_details( $vault_url );

		if ( ! $vault_details ) {
			return null;
		}

		$paypal_source    = $vault_details->payment_source->paypal;
		$shipping_address = $paypal_source->shipping->address;

		return array(
			'paypal' => array(
				'attributes'         => array(
					'customer' => array(
						'id' => $vault_details->customer->id,
					),
				),
				'vault_id'           => $vault_details->id,
				'email_address'      => $paypal_source->email_address,
				'name'               => array(
					'given_name' => $paypal_source->name->given_name,
					'surname'    => $paypal_source->name->surname,
				),
				'experience_context' => array(
					'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
				),
				'address'            => self::format_address( $shipping_address ),
			),
		);
	}

	/**
	 * Format a shipping address object into an associative array.
	 *
	 * @since 3.9.0
	 *
	 * @param object $shipping_address The PayPal shipping address object.
	 *
	 * @return array The formatted address as an associative array.
	 */
	private static function format_address( $shipping_address ): array {

		return array(
			'address_line_1' => $shipping_address->address_line_1,
			'address_line_2' => $shipping_address->address_line_2,
			'admin_area_1'   => $shipping_address->admin_area_1 ?? '',
			'admin_area_2'   => $shipping_address->admin_area_2 ?? '',
			'postal_code'    => $shipping_address->postal_code,
			'country_code'   => $shipping_address->country_code,
		);
	}

	/**
	 * Build a PayPal payment source array using order details.
	 *
	 * @since 3.9.0
	 *
	 * @param object $previous_payload The previous PayPal payload containing
	 *                                 a reference to the order details link.
	 *
	 * @return array|null The formatted PayPal payment source array, or null if not found.
	 */
	private static function built_payment_source_from_order_details( $previous_payload ): ?array {

		$order_details_url = self::getUrl( $previous_payload->resource->links, 'up' );
		$order_details     = Api::get_order_details( $order_details_url );

		if ( ! $order_details ) {
			return null;
		}

		$paypal_source    = $order_details->payment_source->paypal;
		$shipping_address = $order_details->purchase_units[0]->shipping->address;

		return array(
			'paypal' => array(
				'attributes'         => array(
					'customer' => array(
						'id' => $paypal_source->attributes->vault->customer->id,
					),
				),
				'vault_id'           => $paypal_source->attributes->vault->id,
				'email_address'      => $paypal_source->email_address,
				'name'               => array(
					'given_name' => $paypal_source->name->given_name,
					'surname'    => $paypal_source->name->surname,
				),
				'experience_context' => array(
					'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
				),
				'address'            => self::format_address( $shipping_address ),
			),
		);
	}

	/**
	 * Determines whether a certificate URL points at a PayPal domain over HTTPS.
	 *
	 * @since 4.3.0
	 *
	 * @param string $cert_url The PAYPAL-CERT-URL header value.
	 *
	 * @return bool True when the URL is HTTPS and its host is paypal.com or a subdomain of it.
	 */
	private static function isPaypalCertUrl( string $cert_url ): bool {
		return self::isUrlWithinDomain( $cert_url, self::CERT_URL_DOMAIN );
	}

	/**
	 * Determines whether a URL is an HTTPS URL on the given domain or a subdomain of it.
	 *
	 * @since 4.3.0
	 *
	 * @param string $url    The URL to check.
	 * @param string $domain The domain the URL must sit on, e.g. paypal.com.
	 *
	 * @return bool True when the URL is HTTPS and its host is the domain or below it.
	 */
	private static function isUrlWithinDomain( string $url, string $domain ): bool {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );

		if ( 'https' !== $scheme || ! is_string( $host ) || '' === $host || '' === $domain ) {
			return false;
		}

		$host   = strtolower( rtrim( $host, '.' ) );
		$domain = strtolower( $domain );
		$suffix = '.' . $domain;

		return $domain === $host
			|| substr( $host, -strlen( $suffix ) ) === $suffix;
	}

	/**
	 * Determines whether a URL may receive an authenticated PayPal API request.
	 *
	 * @since 4.3.0
	 *
	 * @param string|null $url     The URL to check, typically from Helper::getUrl().
	 *
	 * @return bool True when the URL is safe to send an authenticated request to.
	 */
	public static function isPaypalApiUrl( $url ): bool {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return false;
		}

		// CERT_URL_DOMAIN is PayPal's own domain; the token must never leave it.
		return self::isUrlWithinDomain( $url, self::CERT_URL_DOMAIN );
	}

	/**
	 * Determines whether a webhook request body looks like a PayPal event.
	 *
	 * @since 4.3.0
	 *
	 * @param string $stream The raw request body.
	 *
	 * @return bool True when the body is a JSON object with a non-empty id and event_type.
	 */
	public static function isWebhookEventPayload( $stream ): bool {
		if ( ! is_string( $stream ) || '' === trim( $stream ) ) {
			return false;
		}

		$event = json_decode( $stream );

		return is_object( $event ) && ! empty( $event->id ) && ! empty( $event->event_type );
	}
}
