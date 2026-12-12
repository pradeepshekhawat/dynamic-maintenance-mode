<?php
/**
 * Maintenance page template.
 *
 * Copy this file to `your-theme/dmmrd/maintenance.php` to override it. All data is in `$view`
 * (see DMMRD_Frontend::build_view()).
 *
 * @package DynamicMaintenanceMode
 *
 * @var array $view
 */

defined( 'ABSPATH' ) || exit;

$dmmrd_style_handles = $view['social'] ? array( 'dashicons', 'dmmrd-maintenance' ) : array( 'dmmrd-maintenance' );
$dmmrd_has_script    = wp_script_is( 'dmmrd-maintenance', 'registered' );

if ( $view['use_wp_head'] ) {
	// The page content comes from a WordPress page, so let the theme and blocks print their styles.
	add_filter(
		'pre_get_document_title',
		function () use ( $view ) {
			return $view['title'];
		},
		99
	);
	if ( $view['noindex'] ) {
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php if ( ! $view['use_wp_head'] ) : ?>
		<title><?php echo esc_html( $view['title'] ); ?></title>
		<?php if ( $view['noindex'] ) : ?>
			<meta name="robots" content="noindex, nofollow">
		<?php endif; ?>
		<?php if ( $view['favicon'] ) : ?>
			<link rel="icon" href="<?php echo esc_url( $view['favicon'] ); ?>">
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( '' !== $view['description'] ) : ?>
		<meta name="description" content="<?php echo esc_attr( $view['description'] ); ?>">
	<?php endif; ?>
	<?php
	if ( $view['use_wp_head'] ) {
		wp_head();
	} else {
		wp_print_styles( $dmmrd_style_handles );
	}
	?>
</head>
<body class="<?php echo esc_attr( $view['body_class'] ); ?>">
<?php if ( 'image' === $view['settings']['bg_type'] && $view['settings']['overlay'] ) : ?>
	<div class="dmmrd-overlay" aria-hidden="true"></div>
<?php endif; ?>

<?php if ( $view['preview'] ) : ?>
	<div class="dmmrd-preview-bar" role="status">
		<?php
		if ( $view['emergency'] ) {
			esc_html_e( 'Preview: this is what visitors see when the site has a fatal error.', 'dynamic-maintenance-mode' );
		} else {
			esc_html_e( 'Preview: this is how visitors see the maintenance page.', 'dynamic-maintenance-mode' );
		}
		?>
	</div>
<?php endif; ?>

<main class="dmmrd-wrap">
	<div class="dmmrd-card">
		<?php if ( 'split' === $view['layout'] ) : ?>
			<div class="dmmrd-media">
				<?php if ( $view['image'] ) : ?>
					<img src="<?php echo esc_url( $view['image'] ); ?>" alt="">
				<?php else : ?>
					<svg class="dmmrd-icon dmmrd-icon-large" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M22.7 19l-9.1-9.1c.9-2.3.4-5-1.5-6.9-2-2-5-2.4-7.4-1.3L9 6 6 9 1.6 4.7C.4 7.1.9 10.1 2.9 12.1c1.9 1.9 4.6 2.4 6.9 1.5l9.1 9.1c.4.4 1 .4 1.4 0l2.3-2.3c.5-.4.5-1.1.1-1.4z"/></svg>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="dmmrd-body">
			<?php if ( $view['logo'] ) : ?>
				<div class="dmmrd-logo">
					<img src="<?php echo esc_url( $view['logo'] ); ?>" alt="<?php echo esc_attr( $view['site_name'] ); ?>">
				</div>
			<?php endif; ?>

			<?php if ( 'split' !== $view['layout'] ) : ?>
				<?php if ( $view['image'] ) : ?>
					<img class="dmmrd-image" src="<?php echo esc_url( $view['image'] ); ?>" alt="">
				<?php elseif ( ! $view['logo'] && '' === $view['page_content'] ) : ?>
					<svg class="dmmrd-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M22.7 19l-9.1-9.1c.9-2.3.4-5-1.5-6.9-2-2-5-2.4-7.4-1.3L9 6 6 9 1.6 4.7C.4 7.1.9 10.1 2.9 12.1c1.9 1.9 4.6 2.4 6.9 1.5l9.1 9.1c.4.4 1 .4 1.4 0l2.3-2.3c.5-.4.5-1.1.1-1.4z"/></svg>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( '' !== $view['page_content'] ) : ?>
				<div class="dmmrd-message dmmrd-page-content">
					<?php echo $view['page_content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of the_content filter for a published page. ?>
				</div>
			<?php else : ?>
				<h1 class="dmmrd-heading"><?php echo esc_html( $view['heading'] ); ?></h1>
				<div class="dmmrd-message"><?php echo wp_kses_post( $view['message'] ); ?></div>
			<?php endif; ?>

			<?php if ( $view['countdown'] ) : ?>
				<div class="dmmrd-countdown" data-target="<?php echo esc_attr( $view['countdown']['target'] ); ?>" data-reload="<?php echo $view['countdown']['reload'] && ! $view['preview'] ? '1' : '0'; ?>">
					<p class="dmmrd-countdown-label"><?php echo esc_html( $view['countdown']['label'] ); ?></p>
					<p class="dmmrd-countdown-date"><?php echo esc_html( $view['countdown']['date'] ); ?></p>
					<div class="dmmrd-countdown-units" aria-hidden="true">
						<span class="dmmrd-unit"><b data-unit="d">0</b><small><?php esc_html_e( 'Days', 'dynamic-maintenance-mode' ); ?></small></span>
						<span class="dmmrd-unit"><b data-unit="h">00</b><small><?php esc_html_e( 'Hours', 'dynamic-maintenance-mode' ); ?></small></span>
						<span class="dmmrd-unit"><b data-unit="m">00</b><small><?php esc_html_e( 'Minutes', 'dynamic-maintenance-mode' ); ?></small></span>
						<span class="dmmrd-unit"><b data-unit="s">00</b><small><?php esc_html_e( 'Seconds', 'dynamic-maintenance-mode' ); ?></small></span>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $view['signup'] ) : ?>
				<form class="dmmrd-signup<?php echo 'ok' === $view['signup']['status'] ? ' is-done' : ''; ?>" method="post" action="<?php echo esc_url( $view['signup']['action'] ); ?>">
					<p class="dmmrd-signup-title"><?php echo esc_html( $view['signup']['heading'] ); ?></p>
					<input type="hidden" name="action" value="dmmrd_subscribe">
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $view['signup']['back'] ); ?>">
					<?php wp_nonce_field( DMMRD_Subscribers::NONCE, 'dmmrd_nonce', false ); ?>
					<div class="dmmrd-hp" aria-hidden="true">
						<label><?php esc_html_e( 'Leave this field empty', 'dynamic-maintenance-mode' ); ?>
							<input type="text" name="dmmrd_website" value="" tabindex="-1" autocomplete="off">
						</label>
					</div>
					<div class="dmmrd-signup-row">
						<label class="dmmrd-sr-only" for="dmmrd-email"><?php esc_html_e( 'Email address', 'dynamic-maintenance-mode' ); ?></label>
						<input type="email" id="dmmrd-email" name="email" required autocomplete="email" placeholder="<?php esc_attr_e( 'you@example.com', 'dynamic-maintenance-mode' ); ?>">
						<button type="submit"><?php echo esc_html( $view['signup']['button'] ); ?></button>
					</div>
					<?php if ( '' !== $view['signup']['consent'] ) : ?>
						<label class="dmmrd-consent">
							<input type="checkbox" name="dmmrd_consent" value="1" required>
							<span><?php echo esc_html( $view['signup']['consent'] ); ?></span>
						</label>
					<?php endif; ?>
					<p class="dmmrd-signup-msg<?php echo 'ok' === $view['signup']['status'] ? ' is-success' : ( 'error' === $view['signup']['status'] ? ' is-error' : '' ); ?>" role="status" aria-live="polite"><?php echo esc_html( $view['signup']['notice'] ); ?></p>
				</form>
			<?php endif; ?>

			<?php if ( $view['social'] ) : ?>
				<ul class="dmmrd-social">
					<?php foreach ( $view['social'] as $dmmrd_link ) : ?>
						<li>
							<a href="<?php echo esc_url( $dmmrd_link['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $dmmrd_link['label'] ); ?>" title="<?php echo esc_attr( $dmmrd_link['label'] ); ?>">
								<span class="dashicons <?php echo esc_attr( $dmmrd_link['icon'] ); ?>" aria-hidden="true"></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
</main>

<footer class="dmmrd-footer">
	&copy; <?php echo esc_html( wp_date( 'Y' ) . ' ' . $view['site_name'] ); ?>
</footer>

<?php
if ( $view['use_wp_head'] ) {
	wp_footer();
} elseif ( $dmmrd_has_script ) {
	wp_print_scripts( array( 'dmmrd-maintenance' ) );
}
?>
</body>
</html>
