<?php
/**
 * Social profile link security tests.
 *
 * @package TutorTest
 * @since 4.2.5
 */

namespace TutorTest;

use WP_UnitTestCase;
use TUTOR\Student;

foreach ( array( 'droip', 'kirki' ) as $tutor_builder ) {
	$tutor_generator_file = dirname( __DIR__, 2 ) . "/includes/{$tutor_builder}/backend/ElementGenerator/SocialLinkGenerator.php";
	if ( file_exists( $tutor_generator_file ) ) {
		require_once $tutor_generator_file;
	}
}
unset( $tutor_builder, $tutor_generator_file );

/**
 * Regression tests for stored XSS through social profile links.
 */
class SocialProfileSecurityTest extends WP_UnitTestCase {

	/**
	 * Subscriber user ID.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->user_id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $this->user_id );
	}

	/**
	 * Tear down fixtures.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$_POST    = array();
		$_REQUEST = array();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Call the save social profile handler and capture the JSON response.
	 *
	 * @param array $post POST data.
	 *
	 * @return array|null
	 */
	private function save_social_profile( array $post ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = wp_slash( $post );
		$_POST[ tutor()->nonce ]   = wp_create_nonce( tutor()->nonce_action );
		$_REQUEST                  = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- test request setup.

		add_filter( 'wp_doing_ajax', '__return_true' );
		$die_handler = function () {
			throw new \WPDieException( 'ajax_die' );
		};
		$handler_cb  = function () use ( $die_handler ) {
			return $die_handler;
		};
		add_filter( 'wp_die_ajax_handler', $handler_cb );

		ob_start();
		try {
			( new Student() )->tutor_social_profile();
		} catch ( \WPDieException $e ) {
			unset( $e );
		}
		$output = ob_get_clean();

		remove_filter( 'wp_die_ajax_handler', $handler_cb );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		return json_decode( $output, true );
	}

	/**
	 * Build a social link generator for a builder.
	 *
	 * @param string $builder droip or kirki.
	 * @param int    $user_id user id.
	 *
	 * @return object
	 */
	private function make_generator( string $builder, int $user_id ) {
		if ( 'droip' === $builder ) {
			$generator = new class() {
				use \TutorLMSDroip\ElementGenerator\SocialLinkGenerator;

				/**
				 * Element data.
				 *
				 * @var array
				 */
				public $element;

				/**
				 * Element attributes.
				 *
				 * @var string
				 */
				public $attributes = 'data-ele="x"';

				/**
				 * Render options.
				 *
				 * @var array
				 */
				public $options;

				/**
				 * Child markup.
				 *
				 * @return string
				 */
				public function generate_child_elements() {
					return 'icon';
				}

				/**
				 * Render markup.
				 *
				 * @return string
				 */
				public function render() {
					return $this->generate_social_link_markup();
				}
			};
		} else {
			$generator = new class() {
				use \TutorLMSKirki\ElementGenerator\SocialLinkGenerator;

				/**
				 * Element data.
				 *
				 * @var array
				 */
				public $element;

				/**
				 * Element attributes.
				 *
				 * @var string
				 */
				public $attributes = 'data-ele="x"';

				/**
				 * Render options.
				 *
				 * @var array
				 */
				public $options;

				/**
				 * Child markup.
				 *
				 * @return string
				 */
				public function generate_child_elements() {
					return 'icon';
				}

				/**
				 * Render markup.
				 *
				 * @return string
				 */
				public function render() {
					return $this->generate_social_link_markup();
				}
			};
		}

		$generator->element = array( 'properties' => array( 'settings' => array( 'social_link_type' => 'facebook' ) ) );
		$generator->options = array( 'user' => array( 'ID' => $user_id ) );

		return $generator;
	}

	/**
	 * Attribute breakout values never reach usermeta with spaces or quotes.
	 *
	 * Site specific fields reject them; the website field stores them encoded.
	 *
	 * @return void
	 */
	public function test_attribute_breakout_is_neutralised_on_save() {
		$response = $this->save_social_profile(
			array(
				'_tutor_profile_facebook' => 'https://facebook.com/x onmouseover=alert(1)',
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertSame( '', get_user_meta( $this->user_id, '_tutor_profile_facebook', true ) );

		$response = $this->save_social_profile(
			array(
				'_tutor_profile_website' => 'https://example.com/x&quot; onfocus=&quot;alert(1)',
			)
		);
		$this->assertTrue( $response['success'] );
		$stored = get_user_meta( $this->user_id, '_tutor_profile_website', true );
		$this->assertNotSame( '', $stored, 'Website link must be stored' );
		$this->assertStringNotContainsString( ' ', $stored );
		$this->assertStringNotContainsString( '"', $stored );
	}

	/**
	 * A site specific field only accepts links to that site.
	 *
	 * @return void
	 */
	public function test_link_must_match_field_site() {
		update_user_meta( $this->user_id, '_tutor_profile_github', 'https://github.com/me' );

		$response = $this->save_social_profile(
			array(
				'_tutor_profile_facebook' => 'https://evil.example',
				'_tutor_profile_github'   => '',
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'Facebook', $response['data']['message'] );
		$this->assertSame( '', get_user_meta( $this->user_id, '_tutor_profile_facebook', true ) );
		$this->assertSame( 'https://github.com/me', get_user_meta( $this->user_id, '_tutor_profile_github', true ), 'Nothing is saved when one link is invalid' );

		$response = $this->save_social_profile(
			array(
				'_tutor_profile_website' => 'https://evil.example',
				'_tutor_profile_github'  => 'https://www.github.com/me/',
			)
		);
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'https://evil.example', get_user_meta( $this->user_id, '_tutor_profile_website', true ) );
		$this->assertSame( 'https://www.github.com/me/', get_user_meta( $this->user_id, '_tutor_profile_github', true ) );
	}

	/**
	 * The pattern check is skipped when a filter removes the pattern.
	 *
	 * @return void
	 */
	public function test_pattern_removed_by_filter_allows_any_http_url() {
		$filter = function ( $icons ) {
			unset( $icons['_tutor_profile_facebook']['pattern'] );
			return $icons;
		};
		add_filter( 'tutor_user_social_icons', $filter );

		$response = $this->save_social_profile( array( '_tutor_profile_facebook' => 'https://example.org/me' ) );

		remove_filter( 'tutor_user_social_icons', $filter );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'https://example.org/me', get_user_meta( $this->user_id, '_tutor_profile_facebook', true ) );

		add_filter( 'tutor_user_social_icons', $filter );
		$response = $this->save_social_profile( array( '_tutor_profile_facebook' => 'javascript:alert(1)' ) );
		remove_filter( 'tutor_user_social_icons', $filter );

		$this->assertFalse( $response['success'], 'Scheme check still applies without a pattern' );
	}

	/**
	 * An invalid filtered pattern does not block saving or raise a PHP warning.
	 *
	 * @return void
	 */
	public function test_invalid_filtered_pattern_does_not_block_save() {
		$filter = function ( $icons ) {
			$icons['_tutor_profile_facebook']['pattern'] = '([unclosed';
			return $icons;
		};
		add_filter( 'tutor_user_social_icons', $filter );

		$warnings = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- records warnings raised by the handler under test.
			static function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_WARNING
		);

		try {
			$response = $this->save_social_profile( array( '_tutor_profile_facebook' => 'https://facebook.com/tutor' ) );
		} finally {
			restore_error_handler();
			remove_filter( 'tutor_user_social_icons', $filter );
		}

		$this->assertSame( array(), $warnings, 'An invalid pattern must not raise a PHP warning' );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'https://facebook.com/tutor', get_user_meta( $this->user_id, '_tutor_profile_facebook', true ) );
	}

	/**
	 * Script URLs, including entity encoded ones, are rejected and nothing is saved.
	 *
	 * @return void
	 */
	public function test_script_urls_are_rejected() {
		update_user_meta( $this->user_id, '_tutor_profile_github', 'https://github.com/me' );

		$payloads = array( 'javascript:alert(1)', '&#106;avascript:alert(1)', 'data:text/html,<script>alert(1)</script>' );
		foreach ( $payloads as $payload ) {
			$response = $this->save_social_profile(
				array(
					'_tutor_profile_facebook' => $payload,
					'_tutor_profile_github'   => '',
				)
			);

			$this->assertFalse( $response['success'], "Payload must be rejected: {$payload}" );
			$this->assertSame( '', get_user_meta( $this->user_id, '_tutor_profile_facebook', true ) );
			$this->assertSame( 'https://github.com/me', get_user_meta( $this->user_id, '_tutor_profile_github', true ), 'Nothing is saved when one link is invalid' );
		}
	}

	/**
	 * Valid links are saved and empty links are removed.
	 *
	 * @return void
	 */
	public function test_valid_links_saved_and_empty_removed() {
		update_user_meta( $this->user_id, '_tutor_profile_github', 'https://github.com/old' );

		$response = $this->save_social_profile(
			array(
				'_tutor_profile_facebook' => 'https://facebook.com/tutor.lms',
				'_tutor_profile_website'  => 'https://example.com/?a=1&b=2',
				'_tutor_profile_github'   => '',
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'https://facebook.com/tutor.lms', get_user_meta( $this->user_id, '_tutor_profile_facebook', true ) );
		$this->assertSame( 'https://example.com/?a=1&b=2', get_user_meta( $this->user_id, '_tutor_profile_website', true ) );
		$this->assertSame( '', get_user_meta( $this->user_id, '_tutor_profile_github', true ) );
	}

	/**
	 * Droip and Kirki generators quote and escape links stored before the fix.
	 *
	 * @return void
	 */
	public function test_builder_generators_escape_stored_links() {
		if ( ! trait_exists( '\\TutorLMSDroip\\ElementGenerator\\SocialLinkGenerator' ) || ! trait_exists( '\\TutorLMSKirki\\ElementGenerator\\SocialLinkGenerator' ) ) {
			$this->markTestSkipped( 'Droip/Kirki integration sources are not present in this checkout.' );
		}

		foreach ( array( 'droip', 'kirki' ) as $builder ) {
			update_user_meta( $this->user_id, '_tutor_profile_facebook', 'https://facebook.com/x onmouseover=alert(1)' );
			$markup = $this->make_generator( $builder, $this->user_id )->render();
			$this->assertMatchesRegularExpression( '/^<a data-ele="x" href="[^" ]*" target="">icon<\/a>$/', $markup, $builder );

			update_user_meta( $this->user_id, '_tutor_profile_facebook', 'javascript:alert(1)' );
			$markup = $this->make_generator( $builder, $this->user_id )->render();
			$this->assertStringNotContainsString( 'javascript', $markup, $builder );

			update_user_meta( $this->user_id, '_tutor_profile_facebook', 'https://facebook.com/tutor' );
			$markup = $this->make_generator( $builder, $this->user_id )->render();
			$this->assertStringContainsString( 'href="https://facebook.com/tutor"', $markup, $builder );
		}
	}
}
