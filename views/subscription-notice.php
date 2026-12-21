<?php
/**
 * Banner above the board for the links in subscriber emails.
 *
 * @var array $args `type` (question|success|error), `message`; a question also has `button` and `action`.
 */

defined( 'ABSPATH' ) || exit;

$niroroadmap_type   = $args['type'] ?? 'success';
$niroroadmap_accent = sanitize_hex_color( niroroadmap_get_setting( 'accent_color' ) );
$niroroadmap_style  = sprintf(
	'--nr-accent:%1$s;--nr-radius:%2$dpx',
	$niroroadmap_accent ? $niroroadmap_accent : '#2563eb',
	max( 0, min( 32, (int) niroroadmap_get_setting( 'card_radius' ) ) )
);
?>
<div class="nr-sub-notice nr-sub-notice-<?php echo esc_attr( $niroroadmap_type ); ?>" style="<?php echo esc_attr( $niroroadmap_style ); ?>" role="<?php echo 'error' === $niroroadmap_type ? 'alert' : 'status'; ?>">
	<span class="nr-sub-notice-icon" aria-hidden="true">
		<?php if ( 'success' === $niroroadmap_type ) : ?>
			<svg viewBox="0 0 20 20"><path d="M8 13.6 4.4 10l-1.4 1.4L8 16.4l9-9-1.4-1.4z" fill="currentColor"/></svg>
		<?php elseif ( 'error' === $niroroadmap_type ) : ?>
			<svg viewBox="0 0 20 20"><path d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16zm1 12H9v-2h2zm0-4H9V6h2z" fill="currentColor"/></svg>
		<?php else : ?>
			<svg viewBox="0 0 20 20"><path d="M3 5h14v10H3zm1.4 1L10 10l5.6-4z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
		<?php endif; ?>
	</span>
	<div class="nr-sub-notice-body">
		<p class="nr-sub-notice-title">
			<?php
			if ( 'question' === $niroroadmap_type ) {
				esc_html_e( 'Roadmap updates', 'niroroadmap' );
			} elseif ( 'success' === $niroroadmap_type ) {
				esc_html_e( 'All set', 'niroroadmap' );
			} else {
				esc_html_e( 'Link expired', 'niroroadmap' );
			}
			?>
		</p>
		<p class="nr-sub-notice-text"><?php echo esc_html( $args['message'] ); ?></p>
		<?php if ( 'question' === $niroroadmap_type ) : ?>
			<form method="post" action="<?php echo esc_url( $args['action'] ); ?>">
				<button type="submit" class="nr-sub-notice-btn"><?php echo esc_html( $args['button'] ); ?></button>
			</form>
		<?php endif; ?>
	</div>
</div>
