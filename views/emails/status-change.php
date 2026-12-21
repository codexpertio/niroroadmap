<?php
/**
 * Status change email. Override it with niroroadmap/emails/status-change.php in your theme.
 *
 * @var array $args  Email data: `item_title`, `item_url`, `old_status` (may be empty), `new_status`.
 * @var bool  $plain Plain text instead of HTML.
 */

defined( 'ABSPATH' ) || exit;

if ( $args['old_status'] ) {
	/* translators: 1: item title, 2: previous status, 3: new status. */
	$niroroadmap_line = sprintf( __( '"%1$s" moved from %2$s to %3$s.', 'niroroadmap' ), $args['item_title'], $args['old_status'], $args['new_status'] );
} else {
	/* translators: 1: item title, 2: new status. */
	$niroroadmap_line = sprintf( __( '"%1$s" is now %2$s.', 'niroroadmap' ), $args['item_title'], $args['new_status'] );
}

if ( $plain ) :
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text email body.
	echo $niroroadmap_line . "\n\n" . __( 'See the roadmap:', 'niroroadmap' ) . ' ' . $args['item_url'];
	// phpcs:enable
	return;
endif;

$niroroadmap_accent = sanitize_hex_color( niroroadmap_get_setting( 'accent_color' ) );
$niroroadmap_accent = $niroroadmap_accent ? $niroroadmap_accent : '#2563eb';
?>
<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;"><?php echo esc_html( $args['item_title'] ); ?></h1>
<p style="margin:0 0 24px;">
	<?php if ( $args['old_status'] ) : ?>
		<?php
		printf(
			/* translators: 1: previous status, 2: new status. */
			esc_html__( 'Moved from %1$s to %2$s.', 'niroroadmap' ),
			'<strong>' . esc_html( $args['old_status'] ) . '</strong>',
			'<strong>' . esc_html( $args['new_status'] ) . '</strong>'
		);
		?>
	<?php else : ?>
		<?php
		printf(
			/* translators: %s: new status. */
			esc_html__( 'Now %s.', 'niroroadmap' ),
			'<strong>' . esc_html( $args['new_status'] ) . '</strong>'
		);
		?>
	<?php endif; ?>
</p>
<p style="margin:0;">
	<a href="<?php echo esc_url( $args['item_url'] ); ?>" style="display:inline-block;padding:12px 20px;border-radius:8px;background:<?php echo esc_attr( $niroroadmap_accent ); ?>;color:#ffffff;font-weight:600;text-decoration:none;"><?php esc_html_e( 'See the roadmap', 'niroroadmap' ); ?></a>
</p>
