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

use Tutor\Core\Input;
use TUTOR\Announcements;
use TUTOR\Course_List;
use TUTOR\Question_Answers_List;
use TUTOR\Quiz_Attempts_List;

/**
 * Lets the MathJax-LaTeX plugin render LaTeX on Tutor pages. Tutor ships no MathJax of its own.
 *
 * @since 4.3.0
 */
class MathJaxHelper {

	/**
	 * Load MathJax on Tutor admin pages that show course content.
	 * Add a page with the `tutor_mathjax_admin_pages` filter; pages without math download nothing.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public static function load_on_admin_pages(): void {
		/**
		 * Admin page slugs (`?page=`) where LaTeX renders.
		 *
		 * @since 4.3.0
		 *
		 * @param string[] $pages Page slugs.
		 */
		$pages = (array) apply_filters(
			'tutor_mathjax_admin_pages',
			array(
				Course_List::COURSE_LIST_PAGE,
				Announcements::ANNOUNCEMENT_PAGE,
				Quiz_Attempts_List::QUIZ_ATTEMPT_PAGE,
				Question_Answers_List::QUESTION_ANSWER_PAGE,
			)
		);

		if ( in_array( Input::get( 'page', '' ), $pages, true ) ) {
			self::load();
		}
	}

	/**
	 * Ask the MathJax-LaTeX plugin to print its script on the current page.
	 * Call it before the footer runs. Does nothing when the plugin is not active.
	 *
	 * @since 4.3.0
	 *
	 * @param bool $typeset false skips the plugin's whole-page scan, for pages where
	 *                      React owns the text and typesets it itself.
	 *
	 * @return void
	 */
	public static function load( bool $typeset = true ): void {
		if ( ! class_exists( 'MathJax_Latex' ) ) {
			return;
		}

		\MathJax_Latex::$add_script = true;

		if ( ! $typeset ) {
			add_filter(
				'mathjax_config',
				function ( $config ) {
					return array_replace_recursive( (array) $config, array( 'startup' => array( 'typeset' => false ) ) );
				}
			);
		}

		// The plugin prints on wp_footer, which admin pages never fire.
		if ( is_admin() && ! has_action( 'admin_footer', array( 'MathJax_Latex', 'add_script' ) ) ) {
			add_action( 'admin_footer', array( 'MathJax_Latex', 'add_script' ) );
		}

		// Hold the script back: most pages show no math, and MathJax is several hundred KB to download and run.
		add_filter( 'script_loader_tag', array( __CLASS__, 'hold_back_script' ), 10, 2 );

		if ( $typeset ) {
			add_action( 'admin_print_footer_scripts', array( __CLASS__, 'print_loader' ), 20 );
			add_action( 'wp_print_footer_scripts', array( __CLASS__, 'print_loader' ), 20 );
		}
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

	/**
	 * Load the held-back script on a server-rendered page only when its text has math.
	 * Same pattern as the Text atom; innerText skips script text, which holds the pattern itself.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public static function print_loader(): void {
		wp_print_inline_script_tag(
			'(function(){var u=window.tutorMathJaxSrc;'
			. "if(typeof u!=='string'||!/\\$[^$\\s](?:[^$]*[^$\\s])?\\$(?!\\d)|\\\\\\(|\\\\\\[|\\\\begin\\{/.test(document.body.innerText))return;"
			. "var m=document.createElement('script');m.src=u;m.async=true;document.head.appendChild(m);})();"
		);
	}
}
