<?php
/**
 * Course embed tests.
 *
 * @package TutorTest
 * @since 4.3.0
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

		// Reset wp-embed state, so enqueued scripts do not leak between tests.
		wp_dequeue_script( 'wp-embed' );
		if ( isset( wp_scripts()->registered['wp-embed'] ) ) {
			unset( wp_scripts()->registered['wp-embed']->extra['after'] );
		}

		// Post type was registered with plain permalinks, register it again for pretty permalinks.
		( new \TUTOR\Post_types() )->register_course_post_types();
		flush_rewrite_rules( false );
	}

	/**
	 * Build the iframe markup WordPress produces for a local oEmbed.
	 *
	 * @param string $url    embed url.
	 * @param string $format core markup format, legacy (before WP 7) or current.
	 *
	 * @return string
	 */
	private function core_embed_html( string $url, string $format = 'current' ): string {
		$blockquote = '<blockquote class="wp-embedded-content" data-secret="abc123"><a href="' . esc_url( $url ) . '">Course</a></blockquote>';

		if ( 'legacy' === $format ) {
			return $blockquote . '<iframe class="wp-embedded-content" sandbox="allow-scripts" security="restricted" style="position: absolute; clip: rect(1px, 1px, 1px, 1px);" title="Course" src="' . esc_url( $url ) . 'embed/#?secret=abc123" data-secret="abc123" width="600" height="338" frameborder="0" marginwidth="0" marginheight="0" scrolling="no"></iframe>';
		}

		return $blockquote . '<iframe class="wp-embedded-content" sandbox="allow-scripts" security="restricted" style="position: absolute; visibility: hidden;" data-secret="abc123" frameborder="0" height="338" marginheight="0" marginwidth="0" scrolling="no" src="' . esc_url( $url ) . 'embed/#?secret=abc123" title="Course" width="600"></iframe>';
	}

	/**
	 * Core markup formats.
	 *
	 * @return array
	 */
	public function core_markup_formats(): array {
		return array(
			'WP 7+ markup'  => array( 'current' ),
			'legacy markup' => array( 'legacy' ),
		);
	}

	/**
	 * Course embed is visible, gets a restrictive sandbox and keeps other attributes.
	 *
	 * @dataProvider core_markup_formats
	 *
	 * @param string $format core markup format.
	 *
	 * @return void
	 */
	public function test_course_embed_sandbox_and_attributes( string $format ) {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
			)
		);
		$url       = get_permalink( $course_id );

		$html = Course_Embed::oembed_iframe_overrides( $this->core_embed_html( $url, $format ), $url, array() );

		$this->assertStringContainsString( 'sandbox="' . Course_Embed::IFRAME_SANDBOX . '"', $html );
		$this->assertStringNotContainsString( 'allow-same-origin', $html );
		$this->assertStringNotContainsString( 'allow-forms', $html );
		$this->assertDoesNotMatchRegularExpression( '/allow-top-navigation(?!-by-user-activation)/', $html );
		$this->assertStringNotContainsString( 'clip: rect', $html );
		$this->assertStringNotContainsString( 'visibility: hidden', $html, 'Core hiding style must be removed' );
		$this->assertStringContainsString( 'style="position: static; height: 620px;"', $html );
		$this->assertSame( 1, substr_count( $html, 'sandbox=' ) );
		$this->assertSame( 1, preg_match_all( '/<iframe[^>]*\sstyle=/', $html ) );

		$this->assertStringContainsString( 'height="620"', $html );
		$this->assertStringContainsString( 'data-secret="abc123"', $html, 'Attributes after height must be kept' );
		$this->assertStringContainsString( 'scrolling="no"', $html );
		$this->assertStringContainsString( 'marginheight="0"', $html );
		$this->assertStringContainsString( 'width="600"', $html );
		$this->assertSame( 1, preg_match_all( '/\sheight=/', $html ) );
		$this->assertStringContainsString( '<blockquote class="wp-embedded-content" style="display:none"', $html );
		$this->assertStringContainsString( 'class="wp-embedded-content ' . Course_Embed::IFRAME_CLASS . '"', $html );
	}

	/**
	 * Course embed enqueues core host script with the height keeper, once.
	 *
	 * @return void
	 */
	public function test_course_embed_enqueues_host_resize_script() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
			)
		);
		$url       = get_permalink( $course_id );

		Course_Embed::oembed_iframe_overrides( $this->core_embed_html( $url ), $url, array() );
		Course_Embed::oembed_iframe_overrides( $this->core_embed_html( $url ), $url, array() );

		$this->assertTrue( wp_script_is( 'wp-embed', 'enqueued' ) );

		$inline = (array) wp_scripts()->get_data( 'wp-embed', 'after' );
		$keeper = array_filter(
			$inline,
			function ( $script ) {
				return false !== strpos( (string) $script, 'iframe.' . Course_Embed::IFRAME_CLASS );
			}
		);
		$this->assertCount( 1, $keeper, 'Height keeper must be added once' );
	}

	/**
	 * Core embed script is printed only on course embed requests.
	 *
	 * @return void
	 */
	public function test_embed_resize_script_only_on_course_embed() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
			)
		);

		$this->go_to( get_permalink( $course_id ) );
		ob_start();
		Course_Embed::print_embed_resize_script();
		$this->assertSame( '', ob_get_clean(), 'Regular course page must not get the embed script' );

		$this->go_to( trailingslashit( get_permalink( $course_id ) ) . 'embed/' );
		$this->assertTrue( is_embed() );
		ob_start();
		Course_Embed::print_embed_resize_script();
		$output = ob_get_clean();
		$this->assertStringContainsString( '<script', $output );
		$this->assertStringContainsString( 'wp-embed-template', $output );
		$this->assertStringContainsString( 'id="tutor-course-embed-resize"', $output );
	}

	/**
	 * Course embed block figure gets the reset style, other embeds are untouched.
	 *
	 * @return void
	 */
	public function test_embed_block_figure_reset_only_for_courses() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
			)
		);
		$post_id   = $this->factory()->post->create( array( 'post_status' => 'publish' ) );
		$figure    = '<figure class="wp-block-embed is-type-wp-embed"><div class="wp-block-embed__wrapper">%s</div></figure>';

		$course_url  = get_permalink( $course_id );
		$course_html = sprintf( $figure, $course_url );
		$filtered    = Course_Embed::filter_embed_block( $course_html, array( 'attrs' => array( 'url' => $course_url ) ) );

		$this->assertStringContainsString( 'class="wp-block-embed is-type-wp-embed ' . Course_Embed::FIGURE_CLASS . '"', $filtered );
		$this->assertStringContainsString( 'style="' . Course_Embed::FIGURE_STYLE . '"', $filtered );
		$this->assertSame( 1, substr_count( $filtered, 'style=' ) );
		$this->assertStringContainsString( '<div class="wp-block-embed__wrapper">', $filtered );

		$post_url  = get_permalink( $post_id );
		$post_html = sprintf( $figure, $post_url );
		$this->assertSame( $post_html, Course_Embed::filter_embed_block( $post_html, array( 'attrs' => array( 'url' => $post_url ) ) ) );
		$this->assertSame( $course_html, Course_Embed::filter_embed_block( $course_html, array( 'attrs' => array() ) ) );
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
		$this->assertFalse( wp_script_is( 'wp-embed', 'enqueued' ) );
	}
}
