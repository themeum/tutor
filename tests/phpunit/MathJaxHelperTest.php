<?php
/**
 * MathJaxHelper Class Unit Test
 *
 * @package Tutor\Test
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.3.0
 */

namespace TutorTest;

use Tutor\Helpers\MathJaxHelper;

/**
 * MathJaxHelperTest Class
 *
 * Prints the plugin's script the way WordPress does, so a change in WordPress's
 * tag markup that breaks the rewrite fails here.
 * Run test by: vendor/bin/phpunit --filter=MathJaxHelperTest
 *
 * @since 4.3.0
 */
class MathJaxHelperTest extends \WP_UnitTestCase {

	/**
	 * Remove the script and filter between tests.
	 *
	 * @return void
	 */
	public function tear_down() {
		wp_deregister_script( 'mathjax' );
		remove_filter( 'script_loader_tag', array( MathJaxHelper::class, 'hold_back_script' ), 10 );
		parent::tear_down();
	}

	/**
	 * The plugin's script tag becomes a read-only URL property; its config script stays.
	 *
	 * @return void
	 */
	public function test_hold_back_script_replaces_src_with_read_only_property() {
		// Registered like MathJax-LaTeX does: async, footer, config printed before it.
		wp_register_script(
			'mathjax',
			'https://cdn.example.com/mathjax/tex-chtml.js?a=1&b=2',
			array(),
			'4.0',
			array(
				'strategy'  => 'async',
				'in_footer' => true,
			)
		);
		wp_add_inline_script( 'mathjax', 'window.MathJax = {"loader":{"load":["ui/safe"]}};', 'before' );
		add_filter( 'script_loader_tag', array( MathJaxHelper::class, 'hold_back_script' ), 10, 2 );

		ob_start();
		wp_scripts()->do_items( 'mathjax' );
		$html = ob_get_clean();

		$this->assertStringNotContainsString( 'src=', $html );
		$this->assertStringContainsString( 'window.MathJax = {"loader":{"load":["ui/safe"]}};', $html );
		$this->assertStringContainsString(
			'Object.defineProperty(window,"tutorMathJaxSrc",{value:"https:\/\/cdn.example.com\/mathjax\/tex-chtml.js?a=1&b=2&ver=4.0"});',
			$html
		);
	}

	/**
	 * The plugin's whole-page scan is off, and dropdowns are skipped unless the site set its own list.
	 *
	 * @return void
	 */
	public function test_filter_config_turns_off_page_scan_and_skips_dropdowns() {
		$config = MathJaxHelper::filter_config( array( 'loader' => array( 'load' => array( 'ui/safe' ) ) ) );

		$this->assertFalse( $config['startup']['typeset'] );
		$this->assertSame( array( '[+]' => array( 'select', 'option' ) ), $config['options']['skipHtmlTags'] );
		$this->assertSame( array( 'ui/safe' ), $config['loader']['load'] );

		$own = MathJaxHelper::filter_config( array( 'options' => array( 'skipHtmlTags' => array( 'pre' ) ) ) );
		$this->assertSame( array( 'pre' ), $own['options']['skipHtmlTags'] );
	}

	/**
	 * Other scripts are left alone.
	 *
	 * @return void
	 */
	public function test_hold_back_script_ignores_other_handles() {
		$tag = '<script src="https://example.com/other.js" id="other-js"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- test input, never printed.

		$this->assertSame( $tag, MathJaxHelper::hold_back_script( $tag, 'other' ) );
	}
}
