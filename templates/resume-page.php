<?php
/**
 * Standalone page for /continue-application/.
 *
 * @var array $context From Resume_Page::render().
 */

defined( 'ABSPATH' ) || exit;

$en_view = $context['view'];

$en_button = static function ( $action, $label ) use ( $context ) {
	?>
	<form method="post" action="<?php echo esc_url( $context['page_url'] ); ?>">
		<input type="hidden" name="en_action" value="<?php echo esc_attr( $action ); ?>">
		<input type="hidden" name="k" value="<?php echo esc_attr( $context['k'] ); ?>">
		<?php if ( 'continue' === $action ) : ?>
			<input type="hidden" name="m" value="<?php echo esc_attr( $context['m'] ); ?>">
		<?php endif; ?>
		<?php wp_nonce_field( 'en_resume_' . $action, '_en_nonce', false ); ?>
		<button type="submit" class="en-button"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
};

$en_titles = array(
	'available'   => 'Pick up where you left off',
	'check_email' => 'Check your email',
	'continue'    => 'Welcome back',
	'expired'     => 'That sign-in link has expired',
	'submitted'   => 'Application already submitted',
	'unavailable' => 'This application is no longer available',
	'slow_down'   => 'Please wait a moment',
	'error'       => 'Something went wrong',
);
$en_title = $en_titles[ $en_view ] ?? $en_titles['error'];
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<?php wp_site_icon(); ?>
	<title><?php echo esc_html( $en_title . ' | ' . $context['site_name'] ); ?></title>
	<style>
		:root { --bg: #f5f5f5; --card: #fff; --text: #222; --muted: #555; --accent: #580184; --accent-hover: #8b5fab; --accent-text: #fff; }
		* { box-sizing: border-box; }
		body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
		main { max-width: 520px; margin: 0 auto; padding: 48px 16px; }
		.en-site { margin: 0 0 24px; text-align: center; }
		.en-site img { display: inline-block; width: 220px; max-width: 100%; height: auto; }
		.en-card { background: var(--card); border-radius: 10px; padding: 32px 24px; box-shadow: 0 1px 3px rgba(0, 0, 0, .08); }
		h1 { font-size: 24px; line-height: 1.3; margin: 0 0 16px; color: var(--accent); }
		p { margin: 0 0 16px; color: var(--muted); }
		form { margin: 24px 0 0; }
		.en-button { display: inline-block; width: 100%; padding: 14px 20px; border: 0; border-radius: 6px; background: var(--accent); color: var(--accent-text); font: inherit; font-weight: 600; cursor: pointer; }
		.en-button:hover { background: var(--accent-hover); }
		.en-button:focus-visible { outline: 3px solid #8b5fab; outline-offset: 2px; }
		.en-small { font-size: 14px; }
		a { color: var(--accent); }
	</style>
</head>
<body>
<main>
	<p class="en-site"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">
		<?php if ( EN_Resume\Plugin::logo_url() ) : ?>
			<img src="<?php echo esc_url( EN_Resume\Plugin::logo_url() ); ?>" width="220" alt="<?php echo esc_attr( $context['site_name'] ); ?>">
		<?php else : ?>
			<?php echo esc_html( $context['site_name'] ); ?>
		<?php endif; ?>
	</a></p>
	<div class="en-card">
		<h1><?php echo esc_html( $en_title ); ?></h1>

		<?php if ( 'available' === $en_view ) : ?>
			<p>For your security, we'll email a sign-in link to <strong><?php echo esc_html( $context['masked'] ); ?></strong>.</p>
			<?php $en_button( 'send_link', 'Email me a sign-in link' ); ?>

		<?php elseif ( 'check_email' === $en_view ) : ?>
			<p>We've sent a sign-in link to <strong><?php echo esc_html( $context['masked'] ); ?></strong>. It expires in <?php echo (int) $context['minutes']; ?> minutes.</p>
			<p class="en-small">Didn't get it? Check your spam folder. If it still hasn't arrived after a few minutes, you can request another below.</p>
			<?php $en_button( 'send_link', 'Send another link' ); ?>

		<?php elseif ( 'continue' === $en_view ) : ?>
			<p>Continue your application on this device.</p>
			<?php $en_button( 'continue', 'Continue my application' ); ?>

		<?php elseif ( 'expired' === $en_view ) : ?>
			<p>Sign-in links expire after <?php echo (int) $context['minutes']; ?> minutes. Your application is still saved.</p>
			<?php $en_button( 'send_link', 'Email me a new sign-in link' ); ?>

		<?php elseif ( 'submitted' === $en_view ) : ?>
			<p>Thank you, we've received your application.</p>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Back to <?php echo esc_html( $context['site_name'] ); ?></a></p>

		<?php elseif ( 'unavailable' === $en_view ) : ?>
			<p>Saved applications are kept for <?php echo (int) $context['draft_days']; ?> days after the last change. You're welcome to start a new one.</p>
			<p><a class="en-button" style="text-align:center;text-decoration:none;" href="<?php echo esc_url( $context['start_url'] ); ?>">Start a new application</a></p>

		<?php elseif ( 'slow_down' === $en_view ) : ?>
			<p>There have been a lot of requests from your connection. Please wait a little while and try your link again.</p>

		<?php else : ?>
			<p>We couldn't open your application just now. Please try your link again, or contact us if it keeps happening.</p>
		<?php endif; ?>
	</div>
</main>
</body>
</html>
