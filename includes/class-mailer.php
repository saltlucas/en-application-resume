<?php
/**
 * The two emails: resume link and sign-in link.
 *
 * Copy is a draft for the client to approve. Override with the `en_resume_email` filter.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Mailer {


	/**
	 * @param string $email      Recipient.
	 * @param string $resume_key Plain resume key.
	 * @param array  $config     Form config.
	 *
	 * @return bool
	 */
	public static function send_resume_link( $email, $resume_key, $config ) {
		$url   = Plugin::page_url( array( 'k' => $resume_key ) );
		$label = $config['label'];
		$days  = Plugin::draft_days();

		$content = array(
			'subject'    => sprintf( 'Your %s is saved', $label ),
			'heading'    => 'Your application is saved',
			'paragraphs' => array(
				sprintf( 'Thanks for starting your %s. Your answers save automatically as you go, so you can stop at any time and come back later, on any device.', $label ),
				'Keep this email. When you\'re ready to continue, use the button below and we\'ll email you a sign-in link, so only you can open your application.',
				sprintf( 'Your progress is kept for %d days after your last change. If you had attached files, you\'ll need to attach them again when you finish.', $days ),
			),
			'button'     => 'Get my sign-in link',
			'url'        => $url,
			'footer'     => sprintf( 'If you didn\'t start an application with %s, you can ignore this email.', Plugin::site_name() ),
		);

		return self::send( $email, 'resume_link', $content, $config );
	}

	/**
	 * @param string $email      Recipient (the address stored on the row, never a typed one).
	 * @param string $resume_key Plain resume key.
	 * @param string $magic      Plain magic token.
	 * @param array  $config     Form config.
	 *
	 * @return bool
	 */
	public static function send_signin_link( $email, $resume_key, $magic, $config ) {
		$url     = Plugin::page_url( array( 'k' => $resume_key, 'm' => $magic ) );
		$minutes = (int) round( Plugin::MAGIC_TTL / 60 );

		$content = array(
			'subject'    => 'Continue your application',
			'heading'    => 'Continue your application',
			'paragraphs' => array(
				sprintf( 'Use the button below to sign in and continue your %s on this device.', $config['label'] ),
				sprintf( 'This link expires in %d minutes.', $minutes ),
			),
			'button'     => 'Continue my application',
			'url'        => $url,
			'footer'     => 'If you didn\'t ask for this link, you can ignore this email. Nobody can open your application without it.',
		);

		return self::send( $email, 'signin_link', $content, $config );
	}

	/**
	 * @param string $to
	 * @param string $type    resume_link|signin_link
	 * @param array  $content
	 *
	 * @return bool
	 */
	private static function send( $to, $type, array $content, array $config ) {
		/**
		 * Filters email content before sending.
		 *
		 * @param array  $content subject, heading, paragraphs[], button, url, footer.
		 * @param string $type    resume_link or signin_link.
		 * @param string $to      Recipient.
		 */
		$content = apply_filters( 'en_resume_email', $content, $type, $to );

		$html = self::html( $content );
		$text = self::text( $content );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( ! empty( $config['reply_to'] ) ) {
			$headers[] = 'Reply-To: ' . $config['reply_to'];
		}

		$set_alt_body = static function ( $phpmailer ) use ( $text ) {
			$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		};

		// WordPress turns characters like ™ into emoji images in emails, which some clients show as broken images.
		$emoji = has_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		if ( false !== $emoji ) {
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email', $emoji );
		}

		add_action( 'phpmailer_init', $set_alt_body );
		$sent = wp_mail( $to, $content['subject'], $html, $headers );
		remove_action( 'phpmailer_init', $set_alt_body );

		if ( false !== $emoji ) {
			add_filter( 'wp_mail', 'wp_staticize_emoji_for_email', $emoji );
		}

		if ( ! $sent ) {
			Plugin::log( "Failed to send {$type} email." );
		}

		return (bool) $sent;
	}

	private static function html( array $c ) {
		$paragraphs = '';
		foreach ( (array) $c['paragraphs'] as $p ) {
			$paragraphs .= '<p style="margin:0 0 16px;font-size:16px;line-height:1.5;color:#333;">' . esc_html( $p ) . '</p>';
		}

		return '<!doctype html><html><body style="margin:0;padding:0;background:#f5f5f5;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f5;padding:24px 12px;"><tr><td align="center">'
			. ( Plugin::logo_url() ? '<a href="' . esc_url( home_url( '/' ) ) . '" style="display:inline-block;margin:0 0 20px;"><img src="' . esc_url( Plugin::logo_url() ) . '" width="220" alt="' . esc_attr( Plugin::site_name() ) . '" style="display:block;width:220px;max-width:100%;height:auto;border:0;"></a>' : '' )
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;padding:32px;font-family:Arial,Helvetica,sans-serif;">'
			. '<tr><td>'
			. '<h1 style="margin:0 0 20px;font-size:22px;line-height:1.3;color:#580184;">' . esc_html( $c['heading'] ) . '</h1>'
			. $paragraphs
			. '<p style="margin:24px 0;"><a href="' . esc_url( $c['url'] ) . '" style="display:inline-block;background:#580184;color:#ffffff;text-decoration:none;font-size:16px;font-weight:bold;padding:12px 24px;border-radius:6px;">' . esc_html( $c['button'] ) . '</a></p>'
			. '<p style="margin:0 0 16px;font-size:13px;line-height:1.5;color:#666;">If the button doesn\'t work, copy this link into your browser:<br><span style="word-break:break-all;">' . esc_html( $c['url'] ) . '</span></p>'
			. '<p style="margin:24px 0 0;font-size:13px;line-height:1.5;color:#888;">' . esc_html( $c['footer'] ) . '</p>'
			. '</td></tr></table>'
			. '</td></tr></table>'
			. '</body></html>';
	}

	private static function text( array $c ) {
		$lines   = array( $c['heading'], '' );
		foreach ( (array) $c['paragraphs'] as $p ) {
			$lines[] = $p;
			$lines[] = '';
		}
		$lines[] = $c['button'] . ': ' . $c['url'];
		$lines[] = '';
		$lines[] = $c['footer'];

		return implode( "\n", $lines );
	}
}
