<?php
/**
 * Course embed tests.
 *
 * @package TutorTest
 * @since 4.2.5
 */

namespace TutorTest;

use WP_UnitTestCase;
use TUTOR\Course_Embed;

/**
 * Regression tests for course oEmbed iframe overrides.
 */
class CourseEmbedTest extends WP_UnitTestCase {

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->set_permalink_structure( '/%postname%/' );

		// Post type was registered with plain permalinks, register it again for pretty permalinks.
		( new \TUTOR\Post_types() )->register_course_post_types();
		flush_rewrite_rules( false );
	}

	/**
	 * Build the iframe markup WordPress produces for a local oEmbed.
	 *
	 * @param string $url embed url.
	 *
	 * @return string
	 */
	private function core_embed_html( string $url ): string {
		return '<blockquote class="wp-embedded-content" data-secret="abc123"><a href="' . esc_url( $url ) . '">Course</a></blockquote>'
			. '<iframe class="wp-embedded-content" sandbox="allow-scripts" security="restricted" style="position: absolute; clip: rect(1px, 1px, 1px, 1px);" title="Course" src="' . esc_url( $url ) . 'embed/#?secret=abc123" data-secret="abc123" width="600" height="338" frameborder="0" marginwidth="0" marginheight="0" scrolling="no"></iframe>';
	}

	/**
	 * Course embed gets a restrictive sandbox and keeps other attributes.
	 *
	 * @return void
	 */
	public function test_course_embed_sandbox_and_attributes() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
			)
		);
		$url       = get_permalink( $course_id );

		$html = Course_Embed::oembed_iframe_overrides( $this->core_embed_html( $url ), $url, array() );

		$this->assertStringContainsString( 'sandbox="' . Course_Embed::IFRAME_SANDBOX . '"', $html );
		$this->assertStringNotContainsString( 'allow-same-origin', $html );
		$this->assertStringNotContainsString( 'allow-forms', $html );
		$this->assertDoesNotMatchRegularExpression( '/allow-top-navigation(?!-by-user-activation)/', $html );
		$this->assertStringNotContainsString( 'clip: rect', $html );

		$this->assertStringContainsString( 'height="620"', $html );
		$this->assertStringContainsString( 'data-secret="abc123"', $html, 'Attributes after height must be kept' );
		$this->assertStringContainsString( 'scrolling="no"', $html );
		$this->assertStringContainsString( 'width="600"', $html );
		$this->assertSame( 1, preg_match_all( '/\sheight=/', $html ) );
		$this->assertStringContainsString( '<blockquote class="wp-embedded-content" style="display:none"', $html );
	}

	/**
	 * Non course embeds are left untouched.
	 *
	 * @return void
	 */
	public function test_non_course_embed_is_untouched() {
		$post_id = $this->factory()->post->create( array( 'post_status' => 'publish' ) );
		$url     = get_permalink( $post_id );
		$html    = $this->core_embed_html( $url );

		$this->assertSame( $html, Course_Embed::oembed_iframe_overrides( $html, $url, array() ) );
	}
}
