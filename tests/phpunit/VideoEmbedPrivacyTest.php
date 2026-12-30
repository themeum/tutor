<?php namespace TutorTest;

class VideoEmbedPrivacyTest extends \WP_UnitTestCase {

	/**
	 * Render a video template for a lesson and return the iframe src.
	 *
	 * @param string $source      video source.
	 * @param string $url         video url.
	 * @param string $option_name player option name.
	 * @param bool   $use_plyr    whether the Tutor player is enabled.
	 *
	 * @return string
	 */
	private function get_iframe_src( $source, $url, $option_name, $use_plyr ) {
		$post_id = $this->factory()->post->create( array( 'post_type' => tutor()->lesson_post_type ) );
		update_post_meta(
			$post_id,
			'_video',
			array(
				'source'            => $source,
				"source_{$source}" => $url,
			)
		);

		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );
		tutor_utils()->update_option( $option_name, $use_plyr );

		ob_start();
		tutor_load_template( "single.video.{$source}" );
		$html = ob_get_clean();

		$this->assertSame( 1, preg_match( '/<iframe src="([^"]+)"/', $html, $match ), $html );
		$this->assertSame( $use_plyr, false !== strpos( $html, 'tutorPlayer' ) );

		return html_entity_decode( $match[1] );
	}

	/**
	 * Both player modes.
	 *
	 * @return array
	 */
	public function player_modes() {
		return array(
			'native player' => array( false ),
			'tutor player'  => array( true ),
		);
	}

	/**
	 * @dataProvider player_modes
	 */
	public function test_youtube_uses_nocookie_host( $use_plyr ) {
		$src = $this->get_iframe_src( 'youtube', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'disable_default_player_youtube', $use_plyr );

		$this->assertStringStartsWith( 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $src );
	}

	/**
	 * @dataProvider player_modes
	 */
	public function test_vimeo_sends_dnt_and_keeps_private_hash( $use_plyr ) {
		$src = $this->get_iframe_src( 'vimeo', 'https://vimeo.com/76979871/abc123def4', 'disable_default_player_vimeo', $use_plyr );
		wp_parse_str( wp_parse_url( $src, PHP_URL_QUERY ), $query );

		$this->assertStringStartsWith( 'https://player.vimeo.com/video/76979871?', $src );
		$this->assertSame( '1', $query['dnt'] );
		$this->assertSame( 'abc123def4', $query['h'] );
	}
}
