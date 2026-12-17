<?php
/**
 * MathJax Helper.
 *
 * @package Tutor\Helper
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.3.0
 */

namespace Tutor\Helpers;

use Tutor\Ecommerce\CartController;
use Tutor\Ecommerce\CheckoutController;
use Tutor\Models\CourseModel;

/**
 * Lets the MathJax-LaTeX plugin render LaTeX on Tutor pages. Tutor ships no MathJax of its own.
 *
 * The plugin's script is held back and only downloads once a page shows math. The
 * runtime (`assets/js/tutor-mathjax.js`) renders server-rendered and AJAX content;
 * React screens render their own text with the `Text` atom.
 *
 * @since 4.3.0
 */
class MathJaxHelper {

	/**
	 * Ask the MathJax-LaTeX plugin to print its script on every Tutor page: admin
	 * screens under a Tutor menu (`tutor`, or add-on parents like `tutor-pro`), and Tutor's frontend pages. Does nothing when the
	 * plugin is not active. Hooked on admin_enqueue_scripts and wp_enqueue_scripts.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public static function load_on_tutor_pages(): void {
		$is_tutor_page = is_admin() ? 0 === strpos( get_admin_page_parent(), 'tutor' ) : self::is_tutor_frontend_page();

		/**
		 * Whether Tutor renders LaTeX on the current page. Pages without math still download nothing.
		 *
		 * @since 4.3.0
		 *
		 * @param bool $is_tutor_page True on Tutor admin screens and Tutor frontend pages.
		 */
		if ( ! class_exists( 'MathJax_Latex' ) || ! apply_filters( 'tutor_mathjax_enabled', $is_tutor_page ) ) {
			return;
		}

		\MathJax_Latex::$add_script = true;

		add_filter( 'mathjax_config', array( __CLASS__, 'filter_config' ) );

		// Hold the script back: most pages show no math, and MathJax is several hundred KB to download and run.
		add_filter( 'script_loader_tag', array( __CLASS__, 'hold_back_script' ), 10, 2 );

		// The plugin prints on wp_footer, which admin pages never fire. Priority 11 runs after it registers `mathjax`.
		if ( is_admin() ) {
			add_action( 'admin_footer', array( 'MathJax_Latex', 'add_script' ) );
		}
		add_action( is_admin() ? 'admin_footer' : 'wp_footer', array( __CLASS__, 'enqueue_runtime' ), 11 );
	}

	/**
	 * Enqueue the runtime after the plugin's script. Without the `mathjax` handle
	 * (e.g. the plugin blocked its script), WordPress prints neither.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public static function enqueue_runtime(): void {
		wp_enqueue_script( 'tutor-mathjax', tutor()->url . 'assets/js/tutor-mathjax.js', array( 'mathjax' ), TUTOR_VERSION, true );
	}

	/**
	 * Tutor typesets itself (the runtime or Text), so turn off the plugin's whole-page
	 * scan, which would rewrite DOM that React owns. Also skip dropdowns: MathJax
	 * markup inside an <option> breaks it.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed $config The plugin's MathJax config.
	 *
	 * @return array
	 */
	public static function filter_config( $config ): array {
		$config = array_replace_recursive( (array) $config, array( 'startup' => array( 'typeset' => false ) ) );

		if ( ! isset( $config['options']['skipHtmlTags'] ) ) {
			$config['options']['skipHtmlTags'] = array( '[+]' => array( 'select', 'option' ) );
		}

		return $config;
	}

	/**
	 * Tutor's own frontend pages: courses, bundles and their content, the course archive, dashboard,
	 * learning area, cart, checkout and profiles.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	private static function is_tutor_frontend_page(): bool {
		$post_types = array_merge(
			array( tutor()->course_post_type, tutor()->bundle_post_type, tutor()->lesson_post_type, tutor()->quiz_post_type, tutor()->assignment_post_type ),
			(array) apply_filters( 'tutor_course_contents_post_types', array() )
		);

		$page_ids = array_filter(
			array(
				(int) tutor_utils()->get_option( 'course_archive_page' ),
				CartController::get_page_id(),
				CheckoutController::get_page_id(),
			),
			fn( $id ) => $id > 0
		);

		return is_singular( $post_types )
			|| is_post_type_archive( tutor()->course_post_type )
			|| is_tax( array( CourseModel::COURSE_CATEGORY, CourseModel::COURSE_TAG ) )
			|| ( $page_ids && is_page( $page_ids ) )
			|| tutor_utils()->is_dashboard_page()
			|| tutor_utils()->is_learning_area()
			|| (bool) get_query_var( 'tutor_profile_username' );
	}

	/**
	 * Replace the plugin's script tag with one that only records its URL, so it
	 * downloads nothing until math is found. The plugin's config script before it is kept.
	 *
	 * The URL goes in a read-only window property, not a DOM attribute: page content
	 * could carry a look-alike script element, but cannot redefine the property.
	 *
	 * @since 4.3.0
	 *
	 * @param string $tag    The script tags of the handle.
	 * @param string $handle The script handle.
	 *
	 * @return string
	 */
	public static function hold_back_script( $tag, $handle ) {
		if ( 'mathjax' !== $handle ) {
			return $tag;
		}

		return (string) preg_replace_callback(
			'#<script\b[^>]*\ssrc=(["\'])(.*?)\1[^>]*>\s*</script>#',
			function ( $matches ) {
				$src = html_entity_decode( $matches[2], ENT_QUOTES );

				return wp_get_inline_script_tag( 'Object.defineProperty(window,"tutorMathJaxSrc",{value:' . wp_json_encode( $src ) . '});' );
			},
			$tag
		);
	}
}
