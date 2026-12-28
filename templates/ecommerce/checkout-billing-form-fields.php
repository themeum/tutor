<?php
/**
 * Billing form fields child template
 *
 * @package Tutor\Templates
 * @subpackage Dashboard\Settings
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 3.0.0
 */

use Tutor\Ecommerce\BillingController;
use Tutor\Ecommerce\Settings;

$billing_controller = new BillingController( false );
$billing_info       = $billing_controller->get_billing_info();

$billing_first_name = $billing_info->billing_first_name ?? tutor_utils()->input_old( 'billing_first_name', '' );
$billing_last_name  = $billing_info->billing_last_name ?? tutor_utils()->input_old( 'billing_last_name', '' );
$billing_email      = $billing_info->billing_email ?? tutor_utils()->input_old( 'billing_email', '' );
$billing_phone      = $billing_info->billing_phone ?? tutor_utils()->input_old( 'billing_phone', '' );
$billing_zip_code   = $billing_info->billing_zip_code ?? tutor_utils()->input_old( 'billing_zip_code', '' );
$billing_address    = $billing_info->billing_address ?? tutor_utils()->input_old( 'billing_address', '' );
$billing_country    = $billing_info->billing_country ?? tutor_utils()->input_old( 'billing_country', '' );
$billing_state      = $billing_info->billing_state ?? tutor_utils()->input_old( 'billing_state', '' );
$billing_city       = $billing_info->billing_city ?? tutor_utils()->input_old( 'billing_city', '' );

$country_info = tutor_get_country_info_by_name( $billing_country );
$states       = $country_info && isset( $country_info['states'] ) ? $country_info['states'] : array();

$required_attr = function ( $field ) {
	return Settings::is_billing_field_required( $field ) ? 'required' : '';
};
?>

<div class="tutor-row <?php echo isset( $is_checkout_page ) ? 'tutor-g-0' : ''; ?>">
	<div class="tutor-col-12 tutor-col-sm-6 tutor-col-md-12 tutor-col-lg-6">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'First Name', 'tutor' ); ?>
			</label>
			<input class="tutor-form-control" type="text" name="billing_first_name" placeholder="<?php esc_attr_e( 'First Name', 'tutor' ); ?>" value="<?php echo tutor_esc_attr_no_shortcodes( $billing_first_name ); ?>" required <?php BillingController::render_pattern_attrs( 'billing_first_name' ); ?>>
		</div>
	</div>

	<div class="tutor-col-12 tutor-col-sm-6 tutor-col-md-12 tutor-col-lg-6">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'Last Name', 'tutor' ); ?>
			</label>
			<input class="tutor-form-control" type="text" name="billing_last_name" placeholder="<?php esc_attr_e( 'Last Name', 'tutor' ); ?>" value="<?php echo tutor_esc_attr_no_shortcodes( $billing_last_name ); ?>" required <?php BillingController::render_pattern_attrs( 'billing_last_name' ); ?>>
		</div>
	</div>

	<div class="tutor-col-12">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'Email Address', 'tutor' ); ?>
			</label>
			<input class="tutor-form-control" type="email" name="billing_email" placeholder="<?php esc_attr_e( 'Email Address', 'tutor' ); ?>" value="<?php echo tutor_esc_attr_no_shortcodes( $billing_email ); ?>" required>
		</div>
	</div>
	<div class="tutor-col-12 tutor-position-relative">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'Country', 'tutor' ); ?>
			</label>
			<select name="billing_country" class="tutor-form-control" <?php echo esc_attr( $required_attr( 'billing_country' ) ); ?>>
				<option value=""><?php esc_html_e( 'Select Country', 'tutor' ); ?></option>
				<?php
				$countries = array_column( tutor_get_country_list(), 'name' );
				foreach ( $countries as $name ) :
					?>
					<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $billing_country, $name ); ?>>
						<?php echo esc_html( $name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="tutor-col-12 tutor-col-sm-6 tutor-col-md-12 tutor-col-lg-6 tutor-position-relative">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'State', 'tutor' ); ?>
			</label>
			<select name="billing_state" class="tutor-form-control">
				<?php if ( empty( $states ) ) : ?>
				<option value=""><?php esc_html_e( 'N/A', 'tutor' ); ?></option>
				<?php endif; ?>
				<?php if ( $billing_country && ( $states ) ) : ?>
				<option value=""><?php esc_html_e( 'Select State', 'tutor' ); ?></option>
				<?php endif; ?>
				<?php
				foreach ( $states as $state ) :
					?>
					<option value="<?php echo esc_attr( $state['name'] ); ?>" <?php selected( $billing_state, $state['name'] ); ?>>
						<?php echo esc_html( $state['name'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="tutor-col-12 tutor-col-sm-6 tutor-col-md-12 tutor-col-lg-6">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'City', 'tutor' ); ?>
			</label>
			<input class="tutor-form-control" type="text" name="billing_city" placeholder="<?php esc_attr_e( 'City', 'tutor' ); ?>" value="<?php echo tutor_esc_attr_no_shortcodes( $billing_city ); ?>" <?php BillingController::render_pattern_attrs( 'billing_city' ); ?> <?php echo esc_attr( $required_attr( 'billing_city' ) ); ?>>
		</div>
	</div>

	<div class="tutor-col-12 tutor-col-sm-6 tutor-col-md-12 tutor-col-lg-6">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'Postcode / ZIP', 'tutor' ); ?>
			</label>
			<input class="tutor-form-control" type="text" name="billing_zip_code" placeholder="<?php esc_attr_e( 'Postcode / ZIP', 'tutor' ); ?>" value="<?php echo tutor_esc_attr_no_shortcodes( $billing_zip_code ); ?>" <?php BillingController::render_pattern_attrs( 'billing_zip_code' ); ?> <?php echo esc_attr( $required_attr( 'billing_zip_code' ) ); ?>>
		</div>
	</div>

	<div class="tutor-col-12 tutor-col-sm-6 tutor-col-md-12 tutor-col-lg-6">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'Phone', 'tutor' ); ?>
			</label>
			<input class="tutor-form-control" type="text" name="billing_phone" placeholder="<?php esc_attr_e( 'Phone', 'tutor' ); ?>" value="<?php echo tutor_esc_attr_no_shortcodes( $billing_phone ); ?>" <?php BillingController::render_pattern_attrs( 'billing_phone' ); ?> <?php echo esc_attr( $required_attr( 'billing_phone' ) ); ?>>
		</div>
	</div>

	<div class="tutor-col-12">
		<div class="tutor-mb-16">
			<label class="tutor-form-label tutor-color-secondary">
				<?php esc_html_e( 'Address', 'tutor' ); ?>
			</label>
			<input class="tutor-form-control" type="text" name="billing_address" placeholder="<?php esc_attr_e( 'Address', 'tutor' ); ?>" value="<?php echo tutor_esc_attr_no_shortcodes( $billing_address ); ?>" <?php BillingController::render_pattern_attrs( 'billing_address' ); ?> <?php echo esc_attr( $required_attr( 'billing_address' ) ); ?>>
		</div>
	</div>
</div>
