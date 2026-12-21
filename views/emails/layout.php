<?php
/**
 * Subscriber email layout. Override it with niroroadmap/emails/layout.php in your theme.
 *
 * @var array $args  Email data; `content` is the body, already escaped for HTML.
 * @var bool  $plain Plain text instead of HTML.
 */

defined( 'ABSPATH' ) || exit;

$niroroadmap_footer = 'confirm' !== $args['type'];

if ( $plain ) :
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text email body.
	echo $args['content'] . "\n\n-- \n" . $args['site_name'] . "\n";

	if ( $niroroadmap_footer ) {
		echo "\n" . __( 'Stop emails about this item:', 'niroroadmap' ) . ' ' . $args['unsubscribe_url'] . "\n";
		echo __( 'Stop all roadmap emails:', 'niroroadmap' ) . ' ' . $args['unsubscribe_all_url'] . "\n";
	}
	// phpcs:enable
	return;
endif;

$niroroadmap_font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $args['item_title'] ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;">
	<tr>
		<td align="center">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;">
				<tr>
					<td style="padding:32px;font-family:<?php echo esc_attr( $niroroadmap_font ); ?>;font-size:16px;line-height:1.5;color:#111827;">
						<p style="margin:0 0 24px;font-size:14px;color:#6b7280;"><?php echo esc_html( $args['site_name'] ); ?></p>
						<?php echo $args['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The type template escapes its own output. ?>
					</td>
				</tr>
			</table>
			<?php if ( $niroroadmap_footer ) : ?>
				<p style="max-width:560px;margin:16px auto 0;font-family:<?php echo esc_attr( $niroroadmap_font ); ?>;font-size:12px;line-height:1.5;color:#6b7280;text-align:center;">
					<?php esc_html_e( 'You get this email because you asked for updates about this item.', 'niroroadmap' ); ?><br>
					<a href="<?php echo esc_url( $args['unsubscribe_url'] ); ?>" style="color:#6b7280;"><?php esc_html_e( 'Unsubscribe from this item', 'niroroadmap' ); ?></a>
					&middot;
					<a href="<?php echo esc_url( $args['unsubscribe_all_url'] ); ?>" style="color:#6b7280;"><?php esc_html_e( 'Unsubscribe from all', 'niroroadmap' ); ?></a>
				</p>
			<?php endif; ?>
		</td>
	</tr>
</table>
</body>
</html>
