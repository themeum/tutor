<?php
/**
 * Social profile link security tests.
 *
 * @package TutorTest
 * @since 4.3.0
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
	 * Attribute breakout values are stored without spaces.
	 *
	 * @return void
	 */
	public function test_attribute_breakout_is_neutralised_on_save() {
		$response = $this->save_social_profile(
			array(
				'_tutor_profile_facebook' => 'https://facebook.com/x onmouseover=alert(1)',
				'_tutor_profile_twitter'  => 'https://x.com/x&quot; onfocus=&quot;alert(1)',
			)
		);

		$this->assertTrue( $response['success'] );
		foreach ( array( '_tutor_profile_facebook', '_tutor_profile_twitter' ) as $key ) {
			$stored = get_user_meta( $this->user_id, $key, true );
			$this->assertNotSame( '', $stored, "{$key} must be stored" );
			$this->assertStringNotContainsString( ' ', $stored );
			$this->assertStringNotContainsString( '"', $stored );
		}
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
