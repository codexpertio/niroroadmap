<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$show_downvote    = $args['show_downvote'] ?? true;
$comments_enabled = $args['comments_enabled'] ?? false;
$notify_enabled   = $args['notify_enabled'] ?? false;
$submissions_enabled = $args['submissions_enabled'] ?? false;
$submission_product  = $args['submission_product'] ?? 0;
$toolbar             = $args['toolbar'] ?? array();
$toolbar_on          = ! empty( $toolbar['enabled'] );
$board_id            = $args['board_id'] ?? 'nr-board';
$views               = $args['views'];

// The script that swaps views is only needed when more than one is in the page.
$views_on = $views['switcher'] || count( $views['render'] ) > 1;

?>
<div class="nr-board<?php echo $toolbar_on ? ' nr-has-toolbar' : ''; ?>"<?php echo $toolbar_on ? ' data-nr-toolbar data-nr-default-sort="' . esc_attr( $toolbar['sort'] ) . '"' : ''; ?><?php echo $views_on ? ' data-nr-views data-nr-default-view="' . esc_attr( $views['default'] ) . '"' . ( $views['mobile'] ? ' data-nr-mobile-view="' . esc_attr( $views['mobile'] ) . '"' : '' ) . ( $views['switcher'] ? ' data-nr-switcher' : '' ) : ''; ?>>
<?php if ( ( $submissions_enabled || $views['switcher'] ) && ! $toolbar_on ) : ?>
	<?php // With a toolbar, the switcher and the button sit in its row instead. ?>
	<div class="nr-board-toolbar">
		<?php if ( $views['switcher'] ) : ?>
			<?php echo \NiroRoadmap\Helper\Utility::get_template( 'shortcodes/switcher.php', $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its own output. ?>
		<?php endif; ?>
		<?php if ( $submissions_enabled ) : ?>
			<button type="button" class="nr-suggest-btn" aria-haspopup="dialog" data-product="<?php echo esc_attr( $submission_product ); ?>">
				<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 3a1 1 0 0 1 1 1v5h5a1 1 0 1 1 0 2h-5v5a1 1 0 1 1-2 0v-5H4a1 1 0 1 1 0-2h5V4a1 1 0 0 1 1-1z" fill="currentColor"/></svg>
				<?php esc_html_e( 'Suggest an idea', 'niroroadmap' ); ?>
			</button>
		<?php endif; ?>
	</div>
<?php endif; ?>

<?php if ( $toolbar_on ) : ?>
	<?php echo \NiroRoadmap\Helper\Utility::get_template( 'shortcodes/toolbar.php', $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its own output. ?>
<?php endif; ?>

<?php
// Each view is its own template, built from the same items. The ones the board doesn't offer aren't rendered.
foreach ( $views['render'] as $view ) {
	echo \NiroRoadmap\Helper\Utility::get_template( "shortcodes/{$view}.php", $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its own output.
}
?>
</div><!-- .nr-board -->

<?php if ( ! did_action( 'niroroadmap_modal_rendered' ) ) : ?>
<?php do_action( 'niroroadmap_modal_rendered' ); ?>
<div class="nr-modal-overlay" id="nr-modal-overlay" style="display: none;">
	<div class="nr-modal" id="nr-modal" role="dialog" aria-modal="true" aria-labelledby="nr-modal-title">
		<button type="button" class="nr-close-modal" id="nr-close-modal" aria-label="<?php esc_attr_e( 'Close', 'niroroadmap' ); ?>">&times;</button>

		<div id="nr-modal-content">
			<input type="hidden" id="nr-modal-id">

			<div class="nr-modal-cover" id="nr-modal-cover" hidden></div>

			<div class="nr-modal-labels">
				<div class="nr-modal-stage" id="nr-modal-stage"><span class="nr-stage-dot" aria-hidden="true"></span><span id="nr-modal-stage-name"></span></div>
				<ul class="nr-tags" id="nr-modal-tags"></ul>
			</div>
			<h2 id="nr-modal-title"></h2>

			<div class="nr-vote-buttons">
				<button type="button" id="nr-upvote" data-type="upvote" class="nr-vote-btn">
					<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 4l6 8H4z" fill="currentColor"/></svg>
					<?php esc_html_e( 'Upvote', 'niroroadmap' ); ?>
					<span class="nr-vote-count" id="nr-upvote-count">0</span>
				</button>
				<?php if ( $show_downvote ) : ?>
					<button type="button" id="nr-downvote" data-type="downvote" class="nr-vote-btn">
						<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 16L4 8h12z" fill="currentColor"/></svg>
						<?php esc_html_e( 'Downvote', 'niroroadmap' ); ?>
						<span class="nr-vote-count" id="nr-downvote-count">0</span>
					</button>
				<?php endif; ?>
			</div>
			<p class="nr-vote-notice" id="nr-vote-notice" role="status" aria-live="polite"></p>

			<div id="nr-modal-description" class="nr-modal-description"></div>

			<dl class="nr-modal-facts" id="nr-modal-facts" hidden></dl>

			<section class="nr-modal-history" id="nr-modal-history" aria-labelledby="nr-modal-history-title" hidden>
				<h3 id="nr-modal-history-title"><?php esc_html_e( 'Status timeline', 'niroroadmap' ); ?></h3>
				<ol id="nr-modal-history-list"></ol>
			</section>

			<?php if ( $notify_enabled ) : ?>
				<section class="nr-subscribe" id="nr-subscribe" aria-labelledby="nr-subscribe-title">
					<h3 id="nr-subscribe-title"><?php esc_html_e( 'Get updates', 'niroroadmap' ); ?></h3>
					<p class="nr-subscribe-offer" id="nr-subscribe-offer" hidden><?php esc_html_e( 'Want an update when this ships?', 'niroroadmap' ); ?></p>
					<p class="nr-subscribe-intro"><?php esc_html_e( 'We’ll email you when this item’s status changes.', 'niroroadmap' ); ?></p>

					<?php // Logged-in visitors get a one-click toggle; guests confirm their address by email. ?>
					<button type="button" class="nr-subscribe-toggle" id="nr-subscribe-toggle" aria-pressed="false" hidden><?php esc_html_e( 'Notify me', 'niroroadmap' ); ?></button>

					<form class="nr-subscribe-form" id="nr-subscribe-form" novalidate hidden>
						<div class="nr-field">
							<label for="nr-subscribe-email"><?php esc_html_e( 'Email', 'niroroadmap' ); ?> <span class="nr-required" aria-hidden="true">*</span></label>
							<input type="email" name="email" id="nr-subscribe-email" autocomplete="email" maxlength="100" required>
						</div>
						<label class="nr-subscribe-consent" for="nr-subscribe-consent">
							<input type="checkbox" name="consent" id="nr-subscribe-consent" value="1" required>
							<?php esc_html_e( 'Email me about this item. I can unsubscribe at any time.', 'niroroadmap' ); ?>
						</label>

						<?php // Spam trap: hidden from people, tempting to bots. ?>
						<div class="nr-hp" aria-hidden="true">
							<label for="nr-subscribe-website"><?php esc_html_e( 'Website', 'niroroadmap' ); ?></label>
							<input type="text" name="website" id="nr-subscribe-website" tabindex="-1" autocomplete="off">
						</div>

						<button type="submit" class="nr-subscribe-submit" id="nr-subscribe-submit"><?php esc_html_e( 'Notify me', 'niroroadmap' ); ?></button>
					</form>
					<p class="nr-subscribe-message" id="nr-subscribe-message" role="status" aria-live="polite"></p>
				</section>
			<?php endif; ?>

			<?php if ( $comments_enabled ) : ?>
				<section class="nr-comments" id="nr-comments" aria-labelledby="nr-comments-title" hidden>
					<h3 class="nr-comments-title" id="nr-comments-title"><?php esc_html_e( 'Comments', 'niroroadmap' ); ?> <span class="nr-comments-count" id="nr-comments-count"></span></h3>

					<p class="nr-sr-only" id="nr-comments-live" role="status" aria-live="polite"></p>
					<p class="nr-comments-note" id="nr-comments-note"></p>

					<ol class="nr-comments-list" id="nr-comments-list" aria-labelledby="nr-comments-title"></ol>
					<button type="button" class="nr-comments-more" id="nr-comments-more" hidden><?php esc_html_e( 'Load more comments', 'niroroadmap' ); ?></button>

					<form class="nr-comment-form" id="nr-comment-form" novalidate hidden>
						<p class="nr-replying" id="nr-replying" hidden>
							<span id="nr-replying-to"></span>
							<button type="button" class="nr-link-btn" id="nr-reply-cancel"><?php esc_html_e( 'Cancel', 'niroroadmap' ); ?></button>
						</p>
						<input type="hidden" name="parent" id="nr-comment-parent" value="0">

						<div class="nr-field nr-guest-field">
							<label for="nr-comment-name"><?php esc_html_e( 'Name', 'niroroadmap' ); ?> <span class="nr-required" id="nr-name-required" aria-hidden="true">*</span></label>
							<input type="text" name="name" id="nr-comment-name" autocomplete="name" maxlength="245">
						</div>
						<div class="nr-field nr-guest-field">
							<label for="nr-comment-email"><?php esc_html_e( 'Email', 'niroroadmap' ); ?> <span class="nr-required" id="nr-email-required" aria-hidden="true">*</span></label>
							<input type="email" name="email" id="nr-comment-email" autocomplete="email" maxlength="100" aria-describedby="nr-email-hint">
							<small id="nr-email-hint"><?php esc_html_e( 'Never shown publicly.', 'niroroadmap' ); ?></small>
						</div>
						<div class="nr-field">
							<label for="nr-comment-text"><?php esc_html_e( 'Your comment', 'niroroadmap' ); ?> <span class="nr-required" aria-hidden="true">*</span></label>
							<textarea name="content" id="nr-comment-text" rows="4" required aria-describedby="nr-comment-error"></textarea>
						</div>

						<?php // Spam trap: hidden from people, tempting to bots. ?>
						<div class="nr-hp" aria-hidden="true">
							<label for="nr-comment-website"><?php esc_html_e( 'Website', 'niroroadmap' ); ?></label>
							<input type="text" name="website" id="nr-comment-website" tabindex="-1" autocomplete="off">
						</div>

						<p class="nr-comment-error" id="nr-comment-error" role="alert"></p>
						<button type="submit" class="nr-comment-submit" id="nr-comment-submit"><?php esc_html_e( 'Post comment', 'niroroadmap' ); ?></button>
					</form>
				</section>
			<?php endif; ?>
		</div>
	</div>
</div>
<?php endif; ?>

<?php if ( $submissions_enabled && ! did_action( 'niroroadmap_suggest_rendered' ) ) : ?>
<?php do_action( 'niroroadmap_suggest_rendered' ); ?>
<?php echo \NiroRoadmap\Helper\Utility::get_template( 'shortcodes/suggest.php' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its own output. ?>
<?php endif; ?>
