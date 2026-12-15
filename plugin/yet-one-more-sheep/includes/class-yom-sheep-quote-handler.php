<?php
/**
 * Native Free quote form (BL-011) plus extension hooks (BL-010).
 *
 * @package YomSheep
 */

namespace YomSheep;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX quote submission. Pure helpers are safe to call from CLI tests.
 */
class Quote_Handler {

	const RATE_MAX    = 5;
	const RATE_WINDOW = 600;
	const NOTE_MAX    = 500;

	/**
	 * Register public and logged-in AJAX actions.
	 */
	public static function boot() {
		add_action( 'wp_ajax_yom_sheep_submit_quote', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_yom_sheep_submit_quote', array( __CLASS__, 'handle' ) );
	}

	/**
	 * @param mixed $website Honeypot value.
	 * @return bool
	 */
	public static function honeypot_filled( $website ) {
		return trim( (string) $website ) !== '';
	}

	/**
	 * @param int $hits Requests already recorded in the window.
	 * @return bool
	 */
	public static function rate_limit_blocked( $hits ) {
		return (int) $hits >= self::RATE_MAX;
	}

	/**
	 * @param string $ip Client address.
	 * @return string
	 */
	public static function rate_limit_key( $ip ) {
		return 'yom_sheep_rl_' . md5( (string) $ip );
	}

	/**
	 * Strip CR/LF and encoded newlines so a value cannot inject mail headers.
	 *
	 * @param mixed $value Raw header fragment.
	 * @return string
	 */
	public static function strip_header_breaks( $value ) {
		$value = (string) $value;
		return str_replace( array( "\r", "\n", '%0a', '%0d', '%0A', '%0D' ), '', $value );
	}

	/**
	 * @param mixed $email Candidate.
	 * @return string Empty when the address is not usable.
	 */
	public static function sanitize_customer_email( $email ) {
		$raw = self::strip_header_breaks( $email );
		if ( function_exists( 'sanitize_email' ) ) {
			$raw = sanitize_email( $raw );
		}
		if ( function_exists( 'is_email' ) ) {
			return is_email( $raw ) ? (string) $raw : '';
		}
		return ( false !== filter_var( $raw, FILTER_VALIDATE_EMAIL ) ) ? $raw : '';
	}

	/**
	 * @param string $name  Required name.
	 * @param string $email Required email.
	 * @param string $phone Optional phone.
	 * @param string $note  Optional note.
	 * @return array{ok: bool, error: string, customer: array{name: string, email: string, phone: string, note: string}}
	 */
	public static function validate_customer( $name, $email, $phone, $note ) {
		$name  = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $name ) : trim( (string) $name );
		$phone = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $phone ) : trim( (string) $phone );
		$note  = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $note ) : trim( (string) $note );
		if ( function_exists( 'mb_substr' ) ) {
			$note = mb_substr( $note, 0, self::NOTE_MAX );
		} else {
			$note = substr( $note, 0, self::NOTE_MAX );
		}
		$email = self::sanitize_customer_email( $email );
		if ( $name === '' ) {
			return array(
				'ok'       => false,
				'error'    => 'name',
				'customer' => array(),
			);
		}
		if ( $email === '' ) {
			return array(
				'ok'       => false,
				'error'    => 'email',
				'customer' => array(),
			);
		}
		return array(
			'ok'       => true,
			'error'    => '',
			'customer' => array(
				'name'  => self::strip_header_breaks( $name ),
				'email' => $email,
				'phone' => self::strip_header_breaks( $phone ),
				'note'  => $note,
			),
		);
	}

	/**
	 * Native AJAX is only for a published catalog with quotes enabled on the native provider.
	 *
	 * @param array $catalog Catalog from Quote_Mail::catalog_for_dataset().
	 * @return bool
	 */
	public static function native_quote_allowed( array $catalog ) {
		$quote = isset( $catalog['quote'] ) && is_array( $catalog['quote'] ) ? $catalog['quote'] : array();
		return '1' === ( $quote['enable'] ?? '0' ) && 'native' === ( $quote['provider'] ?? 'native' );
	}

	/**
	 * Handle the AJAX request.
	 */
	public static function handle() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yom_sheep_quote_nonce' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'The quote form expired. Reload the page and try again.', 'yet-one-more-sheep' ) ),
				403
			);
		}

		$website = isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '';
		if ( self::honeypot_filled( $website ) ) {
			wp_send_json_success(
				array( 'message' => __( 'Thanks. Your quote request was received.', 'yet-one-more-sheep' ) )
			);
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! preg_match( '/^[0-9a-fA-F:.]+$/', $ip ) ) {
			$ip = '0';
		}
		$key  = self::rate_limit_key( $ip );
		$hits = (int) get_transient( $key );
		if ( self::rate_limit_blocked( $hits ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Too many quote requests. Please wait a few minutes and try again.', 'yet-one-more-sheep' ) ),
				429
			);
		}
		set_transient( $key, $hits + 1, self::RATE_WINDOW );

		$customer = self::validate_customer(
			isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '',
			isset( $_POST['customer_email'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_email'] ) ) : '',
			isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : '',
			isset( $_POST['customer_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['customer_note'] ) ) : ''
		);
		if ( ! $customer['ok'] ) {
			wp_send_json_error(
				array( 'message' => __( 'Enter your name and a valid email address.', 'yet-one-more-sheep' ) ),
				400
			);
		}

		$payload = isset( $_POST['payload'] ) ? sanitize_text_field( wp_unslash( $_POST['payload'] ) ) : '';
		$decoded = json_decode( is_string( $payload ) ? $payload : '', true );
		if ( ! is_array( $decoded ) && is_string( $payload ) ) {
			$decoded = json_decode( stripslashes( $payload ), true );
		}
		$dataset_id = is_array( $decoded ) ? absint( $decoded['dataset_id'] ?? 0 ) : 0;
		$catalog    = Quote_Mail::catalog_for_dataset( $dataset_id );
		if ( null === $catalog || ! self::native_quote_allowed( $catalog ) ) {
			wp_send_json_error(
				array( 'message' => __( 'That catalog is not available for quotes.', 'yet-one-more-sheep' ) ),
				400
			);
		}

		$labels  = Quote_Mail::mail_labels();
		$rebuilt = Quote_Rebuilder::mail_text( $catalog['rows'], $catalog['map'], $payload, $catalog['max'], $labels );
		if ( $rebuilt === Quote_Rebuilder::refusal( $labels ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Add at least one catalog item before requesting a quote.', 'yet-one-more-sheep' ) ),
				400
			);
		}

		$quote     = $catalog['quote'];
		$recipient = isset( $quote['recipient_email'] ) ? (string) $quote['recipient_email'] : '';
		if ( $recipient === '' || ! is_email( $recipient ) ) {
			$recipient = sanitize_email( (string) get_option( 'admin_email' ) );
		}
		$recipient = (string) apply_filters( 'yom_sheep_quote_mail_recipient', $recipient, $dataset_id, $customer['customer'] );
		$recipient = self::sanitize_customer_email( $recipient );
		if ( $recipient === '' ) {
			wp_send_json_error(
				array( 'message' => __( 'Quote email is not configured.', 'yet-one-more-sheep' ) ),
				500
			);
		}

		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = isset( $quote['email_subject'] ) ? (string) $quote['email_subject'] : 'New Quote Request — {site_name}';
		$subject = str_replace( '{site_name}', $site, $subject );
		$subject = (string) apply_filters( 'yom_sheep_quote_mail_subject', $subject, $dataset_id, $customer['customer'] );
		$subject = self::strip_header_breaks( $subject );

		$body  = __( 'Customer Name:', 'yet-one-more-sheep' ) . ' ' . $customer['customer']['name'] . "\n";
		$body .= __( 'Email:', 'yet-one-more-sheep' ) . ' ' . $customer['customer']['email'] . "\n";
		$body .= __( 'Phone:', 'yet-one-more-sheep' ) . ' ' . $customer['customer']['phone'] . "\n";
		$body .= __( 'Note:', 'yet-one-more-sheep' ) . ' ' . self::one_line( $customer['customer']['note'] ) . "\n\n";
		$body .= $rebuilt;
		$body  = (string) apply_filters( 'yom_sheep_quote_mail_body', $body, $dataset_id, $customer['customer'], $rebuilt );

		$reply   = self::strip_header_breaks( $customer['customer']['email'] );
		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			'Reply-To: ' . $reply,
		);
		$sent = wp_mail( $recipient, $subject, $body, $headers );

		do_action( 'yom_sheep_quote_submitted', $dataset_id, $customer['customer'], $rebuilt, (bool) $sent );

		if ( ! $sent ) {
			wp_send_json_error(
				array( 'message' => __( 'The quote could not be sent. Please try again.', 'yet-one-more-sheep' ) ),
				500
			);
		}

		wp_send_json_success(
			array( 'message' => __( 'Thanks. Your quote request was sent.', 'yet-one-more-sheep' ) )
		);
	}

	/**
	 * @param string $value Note text.
	 * @return string
	 */
	private static function one_line( $value ) {
		$value = str_replace( array( "\r\n", "\r", "\n", "\t" ), ' ', (string) $value );
		return trim( $value );
	}
}
