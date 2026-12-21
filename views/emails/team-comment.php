<?php
/**
 * Team comment email. Override it with niroroadmap/emails/team-comment.php in your theme.
 *
 * @var array $args  Email data: `item_title`, `item_url`, `comment` (WP_Comment).
 * @var bool  $plain Plain text instead of HTML.
 */

defined( 'ABSPATH' ) || exit;

$niroroadmap_author = $args['comment']->comment_author ? $args['comment']->comment_author : __( 'The team', 'niroroadmap' );
$niroroadmap_text   = trim( wp_strip_all_tags( $args['comment']->comment_content ) );

if ( $plain ) :
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text email body.
	/* translators: 1: commenter name, 2: item title. */
	echo sprintf( __( '%1$s from the team commented on "%2$s":', 'niroroadmap' ), $niroroadmap_author, $args['item_title'] ) . "\n\n";
	echo $niroroadmap_text . "\n\n" . __( 'Read the discussion:', 'niroroadmap' ) . ' ' . $args['item_url'];
	// phpcs:enable
	return;
endif;

$niroroadmap_accent = sanitize_hex_color( niroroadmap_get_setting( 'accent_color' ) );
$niroroadmap_accent = $niroroadmap_accent ? $niroroadmap_accent : '#2563eb';
?>
<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;"><?php echo esc_html( $args['item_title'] ); ?></h1>
<p style="margin:0 0 12px;">
	<?php
	/* translators: %s: commenter name. */
	echo esc_html( sprintf( __( '%s from the team commented:', 'niroroadmap' ), $niroroadmap_author ) );
	?>
</p>
<blockquote style="margin:0 0 24px;padding:12px 16px;border-left:4px solid <?php echo esc_attr( $niroroadmap_accent ); ?>;background:#f9fafb;"><?php echo nl2br( esc_html( $niroroadmap_text ) ); ?></blockquote>
<p style="margin:0;">
	<a href="<?php echo esc_url( $args['item_url'] ); ?>" style="display:inline-block;padding:12px 20px;border-radius:8px;background:<?php echo esc_attr( $niroroadmap_accent ); ?>;color:#ffffff;font-weight:600;text-decoration:none;"><?php esc_html_e( 'Read the discussion', 'niroroadmap' ); ?></a>
</p>
