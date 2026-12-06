<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * [kyc_form]  full multi-step form
 * [kyc_status] small badge with the current level
 */
final class Shortcode {

	public static function init(): void {
		add_shortcode( 'kyc_form', array( __CLASS__, 'form' ) );
		add_shortcode( 'kyc_status', array( __CLASS__, 'badge' ) );
	}

	public static function badge(): string {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$lv = Service::level( get_current_user_id() );
		return '<span class="wpkyc-badge">' . esc_html( Lang::t( 'ui.level' ) ) . ': ' . (int) $lv . '</span>';
	}

	public static function form(): string {
		if ( ! is_user_logged_in() ) {
			return '<p class="wpkyc-note">' . esc_html( Lang::t( 'ui.login_required' ) ) . '</p>';
		}
		wp_enqueue_style( 'wpkyc', WPKYC_URL . 'assets/kyc.css', array(), WPKYC_VERSION );
		wp_enqueue_script( 'wpkyc', WPKYC_URL . 'assets/kyc.js', array(), WPKYC_VERSION, true );
		wp_localize_script(
			'wpkyc',
			'WPKYC',
			array(
				'rest'  => esc_url_raw( rest_url( 'wpkyc/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);

		$st   = Service::status( get_current_user_id() );
		$html = '<div class="wpkyc" dir="' . ( Lang::is_fa() ? 'rtl' : 'ltr' ) . '" style="' . esc_attr( Settings::ui_style() ) . '">';
		$html .= '<p class="wpkyc-level">' . esc_html( Lang::t( 'ui.level' ) ) . ': <b>' . (int) $st['level'] . '</b></p>';

		foreach ( Steps::all() as $code => $def ) {
			$s = $st['steps'][ $code ];
			if ( empty( $s['active'] ) ) {
				continue; // no level uses this step
			}
			$status = $s['status'];
			$html  .= '<section class="wpkyc-step wpkyc-' . esc_attr( $status ) . '" data-step="' . esc_attr( $code ) . '">';
			$html  .= '<h3>' . esc_html( Lang::t( 'step.' . $code ) ) . ' <span class="wpkyc-pill">' . esc_html( Lang::t( 'status.' . $status ) ) . '</span></h3>';
			$help = Settings::step_help( $code );
			if ( '' !== $help && 'approved' !== $status ) {
				$html .= '<p class="wpkyc-help">' . nl2br( esc_html( $help ) ) . '</p>';
			}
			if ( 'rejected' === $status && $s['reason'] ) {
				$html .= '<p class="wpkyc-reason">' . esc_html( Lang::t( 'ui.reason' ) ) . ': ' . esc_html( $s['reason'] ) . '</p>';
			}
			if ( 'approved' === $status ) {
				$html .= '</section>';
				continue;
			}
			if ( $s['locked'] ) {
				$html .= '<p class="wpkyc-note">' . esc_html( Lang::t( 'ui.locked' ) ) . '</p></section>';
				continue;
			}
			if ( 'needs_review' === $status ) {
				$html .= '</section>';
				continue;
			}
			$html .= '<form class="wpkyc-form" enctype="multipart/form-data">';
			if ( 'data' === $def['type'] ) {
				foreach ( $def['fields'] as $f => $type ) {
					if ( 'mobile' === $f && '' !== $st['mobile'] ) {
						// The number comes from the account: shown, not editable; the server ignores anything sent.
						$html .= '<p class="wpkyc-fixed">' . esc_html( Lang::t( 'field.mobile_account' ) ) . ': <b dir="ltr">' . esc_html( $st['mobile'] ) . '</b></p>';
						continue;
					}
					$html .= '<label>' . esc_html( Lang::t( 'field.' . $f ) ) . '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $f ) . '" required autocomplete="off" dir="ltr"></label>';
				}
			} else {
				foreach ( $def['files'] as $f => $kind ) {
					$accept = 'video' === $kind ? 'video/mp4,video/webm' : 'image/jpeg,image/png';
					$html  .= '<label>' . esc_html( Lang::t( 'field.' . $f ) ) . '<input type="file" name="' . esc_attr( $f ) . '" accept="' . esc_attr( $accept ) . '" required></label>';
				}
			}
			$html .= '<button type="submit">' . esc_html( Lang::t( 'rejected' === $status ? 'ui.resubmit' : 'ui.submit' ) ) . '</button><p class="wpkyc-msg" role="status"></p></form></section>';
		}
		return $html . '</div>';
	}
}
