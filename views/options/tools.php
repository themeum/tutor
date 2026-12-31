<?php
/**
 * Options generator
 *
 * @package Tutor\Views
 * @subpackage Tutor\Options
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

use Tutor\Core\Input;

defined( 'ABSPATH' ) || exit;

/**
 * Template variables provided by Tools_V2::load_tools_page().
 *
 * @var \Tutor\Tools_V2 $this
 * @var array          $tools_fields
 * @var string         $active_tab
 */

$current_page = Input::get( 'page', '' );
?>
<div class="tutor-admin-wrap">
	<div class="tutor-admin-header tutor-px-24 is-sticky" style="z-index: 9;">
		<div class="tutor-d-lg-flex tutor-align-lg-center tutor-px-12 tutor-py-4">
			<span class="tutor-fs-5 tutor-fw-medium tutor-mr-16"><?php esc_html_e( 'Tools', 'tutor' ); ?></span>
		</div>
	</div>

	<div class="tutor-admin-container">
		<div class="tutor-row tutor-gx-lg-0 tutor-mb-24">
			<div class="tutor-col-12 tutor-col-sm-auto tutor-col-lg-2 tutor-py-16">
				<ul class="tutor-option-tabs tutor-nav tutor-nav-pills tutor-nav-v tutor-position-sticky" style="top: 110px;" data-page="<?php echo esc_attr( $current_page ); ?>">
					<?php
					foreach ( $tools_fields as $key => $section ) {
						$active_class = $active_tab === $key ? ' is-active' : '';
						$page_url     = add_query_arg( 'sub_page', esc_attr( $section['slug'] ), admin_url( 'admin.php?page=tutor-tools' ) );
						$is_svg_icon  = isset( $section['icon'] ) && false !== strpos( $section['icon'], '.svg' );
						?>
							<li class="tutor-nav-item">
								<a class="tutor-nav-link<?php echo esc_attr( $active_class ); ?>" href="<?php echo esc_url( $page_url ); ?>">
									<?php if ( $is_svg_icon ) : ?>
										<span class="tutor-nav-svg-icon" aria-hidden="true">
											<img
												src="<?php echo esc_url( tutor()->icon_dir . $section['icon'] ); ?>"
												width="32"
												height="32"
												alt=""
											/>
										</span>
									<?php else : ?>
										<span class="<?php echo esc_attr( $section['icon'] ); ?>" aria-hidden="true"></span>
									<?php endif; ?>
									<span class="tutor-ml-12 tutor-d-sm-none tutor-d-lg-block"><?php echo esc_html( $section['label'] ); ?></span>
								</a>
							</li>
						<?php
					}
					?>
				</ul>
			</div>

			<div class="tutor-col-lg-1 tutor-text-center tutor-d-none tutor-d-lg-block">
				<div class="tutor-vr tutor-mx-32 tutor-d-inline-block"></div>
			</div>

			<div class="tutor-col-12 tutor-col-sm-10 tutor-col-lg-9 tutor-mt-24">
				<div class="tutor-option-tab-pages">
					<?php
					foreach ( $tools_fields as $key => $section ) {
						$active_class = $active_tab === $key ? ' is-active' : '';
						?>
							<div id="<?php echo esc_attr( $key ); ?>" class="tutor-option-nav-page<?php echo esc_attr( $active_class ); ?>">
							<?php
							if ( isset( $section['template'] ) && ! empty( $section['template'] ) ) {
								echo $this->template( $section ); //phpcs:ignore -- contain safe data
							}
							?>
							</div>
						<?php
					}
					?>
				</div>
			</div>
		</div>
	</div>

	<?php
	//phpcs:ignore -- contain safe data
	echo $this->view_template( 'common/modal-confirm.php', array() ); ?>
</div>


