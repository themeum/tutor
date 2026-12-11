<?php
/**
 * Manage course embed
 *
 * @package Tutor
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 2.1.0
 */

namespace TUTOR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Course embed class
 *
 * @since 2.1.0
 */
class Course_Embed {

	/**
	 * Register hooks
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function __construct() {
		add_filter( 'tutor_get_template_path', __CLASS__ . '::filter_template_path', 100, 2 );
		add_filter( 'embed_oembed_html', __CLASS__ . '::oembed_iframe_overrides', 10, 3 );
		add_action( 'wp_head', __CLASS__ . '::print_embed_resize_script' );
	}

	/**
	 * Iframe sandbox tokens for course embeds.
	 *
	 * `allow-same-origin` is never combined with `allow-scripts`, as that lets the
	 * framed document lift its own sandbox. Top navigation needs a user click.
	 *
	 * @since 4.3.0
	 *
	 * @var string
	 */
	const IFRAME_SANDBOX = 'allow-scripts allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation';

	/**
	 * Iframe height for course embeds.
	 *
	 * @since 4.3.0
	 *
	 * @var int
	 */
	const IFRAME_HEIGHT = 620;

	/**
	 * Class added to course embed iframes on the embedding page.
	 *
	 * @since 4.3.0
	 *
	 * @var string
	 */
	const IFRAME_CLASS = 'tutor-course-embed';

	/**
	 * Filter oembed data
	 *
	 * @since 2.1.0
	 * @since 4.3.0 Restrictive sandbox, visible iframe on any core markup and auto height.
	 *
	 * @param string $html  html content to filter.
	 * @param string $url  post embed url.
	 * @param array  $attr attrs.
	 *
	 * @return string customized html content
	 */
	public static function oembed_iframe_overrides( $html, $url, $attr ) {

		$post_id = url_to_postid( $url );
		if ( ! $post_id || tutor()->course_post_type !== get_post_type( $post_id ) ) {
			return $html;
		}

		if ( false === strpos( $html, '<iframe' ) ) {
			return $html;
		}

		// Update the iframe tag attributes, independent of the attribute order core outputs.
		$html = preg_replace_callback( '/<iframe\b[^>]*>/i', array( __CLASS__, 'override_iframe_tag' ), $html );

		$html = str_replace(
			'<blockquote class="wp-embedded-content"',
			'<blockquote class="wp-embedded-content" style="display:none" ',
			$html
		);

		self::enqueue_host_resize_script();

		return $html;
	}

	/**
	 * Keep core's auto height on course embed iframes.
	 *
	 * Core's wp-embed script sets the iframe height attribute from the embedded
	 * page's height message and removes the inline style. Theme CSS that stretches
	 * embed iframes absolutely would then collapse the iframe, so the new height
	 * is applied as inline style after core handles the message.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	private static function enqueue_host_resize_script(): void {
		wp_enqueue_script( 'wp-embed' );

		$selector = 'iframe.' . self::IFRAME_CLASS;
		foreach ( (array) wp_scripts()->get_data( 'wp-embed', 'after' ) as $inline_script ) {
			if ( false !== strpos( (string) $inline_script, $selector ) ) {
				return;
			}
		}

		$script = "( function () {
	window.addEventListener( 'message', function ( event ) {
		setTimeout( function () {
			var iframes = document.querySelectorAll( '" . $selector . "' ), i;
			for ( i = 0; i < iframes.length; i++ ) {
				if ( event.source === iframes[ i ].contentWindow ) {
					iframes[ i ].style.position = 'static';
					iframes[ i ].style.height = parseInt( iframes[ i ].height, 10 ) + 'px';
				}
			}
		}, 0 );
	} );
} )();";

		wp_add_inline_script( 'wp-embed', $script );
	}

	/**
	 * Print core's embed script in the course embed page.
	 *
	 * The course embed template calls wp_head() but not the embed footer, so the
	 * script that sends the page height (and link clicks) to the embedding page
	 * is printed here for course embed requests only. The template has no doctype,
	 * so the body would fill the frame in quirks mode; the style makes the body
	 * fit the course card, so the measured height is the card height.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public static function print_embed_resize_script(): void {
		if ( ! self::is_embed_course() ) {
			return;
		}

		echo '<style id="tutor-course-embed-resize">body{height:auto;min-height:0;margin:0;display:flow-root}.tutor-course-card{height:auto}</style>' . "\n";
		print_embed_scripts();
	}

	/**
	 * Override course embed iframe tag attributes.
	 *
	 * Replaces the inline style core uses to hide the iframe until the embedded
	 * page sends a resize message (the course embed template does not send it),
	 * and sets the course sandbox, class and initial height. The inline position
	 * and height keep the iframe visible when theme CSS stretches embed iframes
	 * absolutely, until core resizes it to the embedded page's height.
	 *
	 * @since 4.3.0
	 *
	 * @param array $matches regex matches, index 0 is the iframe opening tag.
	 *
	 * @return string
	 */
	private static function override_iframe_tag( array $matches ): string {
		$tag = (string) preg_replace( '/\s(?:style|sandbox|height)="[^"]*"/i', '', $matches[0] );

		if ( preg_match( '/\sclass="[^"]*"/i', $tag ) ) {
			$tag = (string) preg_replace( '/\sclass="([^"]*)"/i', ' class="$1 ' . self::IFRAME_CLASS . '"', $tag, 1 );
		} else {
			$tag = (string) preg_replace( '/^<iframe\b/i', '<iframe class="' . self::IFRAME_CLASS . '"', $tag, 1 );
		}

		$height = absint( self::IFRAME_HEIGHT );

		return (string) preg_replace(
			'/^<iframe\b/i',
			'<iframe sandbox="' . esc_attr( self::IFRAME_SANDBOX ) . '" height="' . $height . '" style="' . esc_attr( "position: static; height: {$height}px;" ) . '"',
			$tag,
			1
		);
	}

	/**
	 * Filter template
	 *
	 * @since 2.1.0
	 *
	 * @param string $template_location default template location.
	 * @param string $template template name.
	 *
	 * @return string
	 */
	public static function filter_template_path( $template_location, $template ) {
		$post_id = get_the_ID();
		if ( get_post_type( $post_id ) === tutor()->course_post_type && function_exists( 'is_embed' ) && is_embed() ) {
			if ( 'single-course' === $template ) {
				$template_location = tutor()->path . 'templates/course-embed.php';
			}
		}
		return $template_location;
	}

	/**
	 * Check if current course is embedded
	 *
	 * @since 2.1.0
	 * @return boolean
	 */
	public static function is_embed_course() {
		$post_id = get_the_ID();
		if ( get_post_type( $post_id ) === tutor()->course_post_type && function_exists( 'is_embed' ) && is_embed() ) {
			return true;
		}
		return false;
	}
}
