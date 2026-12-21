<?php
/**
 * Double opt-in email. Override it with niroroadmap/emails/confirm.php in your theme.
 *
 * @var array $args  Email data: `item_title`, `confirm_url`, `site_name`.
 * @var bool  $plain Plain text instead of HTML.
 */

defined( 'ABSPATH' ) || exit;

if ( $plain ) :
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text email body.
	/* translators: %s: item title. */
	echo sprintf( __( 'Please confirm that you want an email when "%s" changes status:', 'niroroadmap' ), $args['item_title'] ) . "\n\n";
	echo $args['confirm_url'] . "\n\n";
	echo __( 'If you didn’t ask for this, ignore this email and you won’t hear from us.', 'niroroadmap' );
	// phpcs:enable
	return;
endif;

$niroroadmap_accent = sanitize_hex_color( niroroadmap_get_setting( 'accent_color' ) );
$niroroadmap_accent = $niroroadmap_accent ? $niroroadmap_accent : '#2563eb';
?>
<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;"><?php esc_html_e( 'Confirm your subscription', 'niroroadmap' ); ?></h1>
<p style="margin:0 0 24px;">
	<?php
	/* translators: %s: item title. */
	echo esc_html( sprintf( __( 'Please confirm that you want an email when "%s" changes status.', 'niroroadmap' ), $args['item_title'] ) );
	?>
</p>
<p style="margin:0 0 24px;">
	<a href="<?php echo esc_url( $args['confirm_url'] ); ?>" style="display:inline-block;padding:12px 20px;border-radius:8px;background:<?php echo esc_attr( $niroroadmap_accent ); ?>;color:#ffffff;font-weight:600;text-decoration:none;"><?php esc_html_e( 'Yes, keep me posted', 'niroroadmap' ); ?></a>
</p>
<p style="margin:0;font-size:14px;color:#6b7280;"><?php esc_html_e( 'If you didn’t ask for this, ignore this email and you won’t hear from us.', 'niroroadmap' ); ?></p>
