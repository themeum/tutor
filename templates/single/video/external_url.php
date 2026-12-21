<?php
/**
 * Display Video HTML5
 *
 * @package Tutor\Templates
 * @subpackage Single\Video
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Tutor\Models\LessonModel;

$video_info = tutor_utils()->get_video_info();
$video_info = $video_info ? (array) $video_info : array();
$poster_url = LessonModel::get_video_poster_url();

do_action( 'tutor_lesson/single/before/video/external_url' );
?>

<?php if ( $video_info ) : ?>
	<div class="tutor-video-player">
		<div class="loading-spinner" aria-hidden="true"></div>
		<tutor-video-player>
			<video-skin>
				<video poster="<?php echo esc_url( $poster_url ); ?>" playsinline controls >
					<source src="<?php echo esc_url( tutor_utils()->array_get( 'source_external_url', $video_info ) ); ?>" type="<?php echo esc_attr( tutor_utils()->avalue_dot( 'type', $video_info ) ); ?>">
				</video>
				<?php do_action( 'tutor_video_player/inside_skin' ); ?>
			</video-skin>
		</tutor-video-player>
	</div>
<?php endif; ?>

<?php do_action( 'tutor_lesson/single/after/video/external_url' ); ?>
