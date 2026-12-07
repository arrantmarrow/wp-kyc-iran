<?php
namespace WPKYC;

defined( 'ABSPATH' ) || exit;

/**
 * [kyc_form]   level-by-level verification wizard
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

	private static function icon( string $name ): string {
		$paths = array(
			'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
			'alert' => '<path d="M12 7v6"/><path d="M12 16.8v.2"/><circle cx="12" cy="12" r="8.5"/>',
			'lock'  => '<rect x="5.5" y="10.5" width="13" height="9" rx="2"/><path d="M8.5 10.5V8a3.5 3.5 0 017 0v2.5"/>',
			'up'    => '<path d="M12 16V5"/><path d="M7.5 9.5L12 5l4.5 4.5"/><path d="M5 19h14"/>',
		);
		return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/** Header of the page: title + current level + clickable level stepper. */
	private static function stepper( array $levels, int $cur, int $target, bool $all_done ): string {
		$html = '<nav class="wpkyc-stepper" aria-label="' . esc_attr( Lang::t( 'ui.title' ) ) . '"><ol>';
		foreach ( $levels as $lv ) {
			$id    = (int) $lv['id'];
			$state = $id <= $cur ? 'done' : ( ! $all_done && $id === $target ? 'current' : 'todo' );
			$html .= '<li class="wpkyc-lv is-' . $state . '"><button type="button" data-level="' . $id . '"' . ( 'todo' === $state ? ' disabled' : '' ) . ( 'current' === $state ? ' aria-current="step"' : '' ) . '>';
			$html .= '<span class="wpkyc-lv-dot">' . ( 'done' === $state ? self::icon( 'check' ) : Lang::num( (int) $id ) ) . '</span>';
			$html .= '<span class="wpkyc-lv-name">' . esc_html( (string) $lv['name'] ) . '</span></button></li>';
		}
		return $html . '</ol></nav>';
	}

	private static function fields( string $code, array $def, array $st ): string {
		$html = '';
		if ( 'data' === $def['type'] ) {
			foreach ( $def['fields'] as $f => $type ) {
				if ( 'mobile' === $f && '' !== $st['mobile'] ) {
					// The number comes from the account: shown, not editable; the server ignores anything sent.
					$html .= '<div class="wpkyc-fixed"><span>' . esc_html( Lang::t( 'field.mobile_account' ) ) . '</span><b dir="ltr">' . esc_html( $st['mobile'] ) . '</b></div>';
					continue;
				}
				$html .= '<label class="wpkyc-field"><span>' . esc_html( Lang::t( 'field.' . $f ) ) . '</span><input type="' . esc_attr( $type ) . '" name="' . esc_attr( $f ) . '" required autocomplete="off" dir="ltr"' . ( 'tel' === $type ? ' inputmode="numeric"' : '' ) . '></label>';
			}
			if ( 'mobile_national' === $code && Otp::needed_for_user( get_current_user_id() ) ) {
				$html .= '<div class="wpkyc-field wpkyc-otp"><span>' . esc_html( Lang::t( 'ui.otp_label' ) ) . '</span><div class="wpkyc-otp-row"><input type="text" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required dir="ltr" placeholder="------"><button type="button" class="wpkyc-btn-ghost" data-otp-send>' . esc_html( Lang::t( 'ui.send_code' ) ) . '</button></div></div>';
			}
			return $html;
		}
		foreach ( $def['files'] as $f => $kind ) {
			$accept = 'video' === $kind ? 'video/mp4,video/webm' : 'image/jpeg,image/png';
			$html  .= '<div class="wpkyc-field"><span>' . esc_html( Lang::t( 'field.' . $f ) ) . '</span><label class="wpkyc-drop" data-kind="' . esc_attr( $kind ) . '">';
			$html  .= '<input type="file" name="' . esc_attr( $f ) . '" accept="' . esc_attr( $accept ) . '" required>';
			$html  .= '<span class="wpkyc-drop-ico">' . self::icon( 'up' ) . '</span><span class="wpkyc-drop-text">' . esc_html( Lang::t( 'ui.choose_file' ) ) . '</span><img class="wpkyc-drop-prev" alt="" hidden></label></div>';
		}
		return $html;
	}

	private static function step_card( string $code, array $def, array $s, int $pos, bool $open, array $st ): string {
		$status = $s['status'];
		$locked = ! empty( $s['locked'] );
		$class  = 'wpkyc-step is-' . $status . ( $locked ? ' is-locked' : '' ) . ( $open ? ' is-open' : '' );
		$icon   = Lang::num( $pos );
		if ( 'approved' === $status ) {
			$icon = self::icon( 'check' );
		} elseif ( 'needs_review' === $status ) {
			$icon = self::icon( 'clock' );
		} elseif ( 'rejected' === $status ) {
			$icon = self::icon( 'alert' );
		} elseif ( $locked ) {
			$icon = self::icon( 'lock' );
		}
		$html  = '<article class="' . esc_attr( $class ) . '" data-step="' . esc_attr( $code ) . '">';
		$html .= '<header class="wpkyc-step-head"><span class="wpkyc-ico">' . $icon . '</span><h3>' . esc_html( Lang::t( 'step.' . $code ) ) . '</h3><span class="wpkyc-pill">' . esc_html( Lang::t( 'status.' . $status ) ) . '</span></header>';
		if ( 'approved' === $status ) {
			return $html . '</article>';
		}
		$html .= '<div class="wpkyc-step-body">';
		if ( $locked ) {
			return $html . '<p class="wpkyc-note">' . esc_html( Lang::t( 'ui.locked' ) ) . '</p></div></article>';
		}
		$help = Settings::step_help( $code );
		if ( '' !== $help ) {
			$html .= '<p class="wpkyc-help">' . nl2br( esc_html( $help ) ) . '</p>';
		}
		if ( 'rejected' === $status && $s['reason'] ) {
			$html .= '<p class="wpkyc-reason"><b>' . esc_html( Lang::t( 'ui.reason' ) ) . ':</b> ' . esc_html( $s['reason'] ) . '</p>';
		}
		if ( 'needs_review' === $status ) {
			return $html . '<p class="wpkyc-wait">' . esc_html( Lang::t( 'ui.waiting' ) ) . '</p></div></article>';
		}
		$html .= '<form class="wpkyc-form" enctype="multipart/form-data">' . self::fields( $code, $def, $st );
		$html .= '<button type="submit" class="wpkyc-btn">' . esc_html( Lang::t( 'rejected' === $status ? 'ui.resubmit' : 'ui.submit' ) ) . '</button><p class="wpkyc-msg" role="status"></p></form></div></article>';
		return $html;
	}

	public static function form(): string {
		if ( ! is_user_logged_in() ) {
			return '<div class="wpkyc"><p class="wpkyc-note">' . esc_html( Lang::t( 'ui.login_required' ) ) . '</p></div>';
		}
		wp_enqueue_style( 'wpkyc', WPKYC_URL . 'assets/kyc.css', array(), WPKYC_VERSION );
		wp_enqueue_script( 'wpkyc', WPKYC_URL . 'assets/kyc.js', array(), WPKYC_VERSION, true );
		wp_localize_script(
			'wpkyc',
			'WPKYC',
			array(
				'rest'  => esc_url_raw( rest_url( 'wpkyc/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'sent'  => Lang::t( 'ui.code_sent' ),
				'fail'  => Lang::t( 'err.upload' ),
				'big'   => Lang::t( 'err.file_type' ),
			)
		);

		$st     = Service::status( get_current_user_id() );
		$cur    = (int) $st['level'];
		$levels = $st['levels'];
		usort(
			$levels,
			function ( $a, $b ) {
				return (int) $a['id'] <=> (int) $b['id'];
			}
		);
		$target   = 0;
		$last     = $levels ? (int) end( $levels )['id'] : 0;
		foreach ( $levels as $lv ) {
			if ( (int) $lv['id'] > $cur ) {
				$target = (int) $lv['id'];
				break;
			}
		}
		$all_done = 0 === $target && $levels;
		$target   = $target ? $target : $last;
		$defs     = Steps::all();

		// WooCommerce sends users here with a message ("level 2 needed for payment"); show it.
		$notice = '';
		if ( function_exists( 'wc_print_notices' ) ) {
			ob_start();
			wc_print_notices();
			$notice = (string) ob_get_clean();
		}
		$html  = $notice . '<div class="wpkyc" dir="' . ( Lang::is_fa() ? 'rtl' : 'ltr' ) . '" style="' . esc_attr( Settings::ui_style() ) . '">';
		$html .= '<div class="wpkyc-card"><div class="wpkyc-top"><h2>' . esc_html( Lang::t( 'ui.title' ) ) . '</h2><span class="wpkyc-chip">' . esc_html( Lang::t( 'ui.level' ) ) . ': <b>' . esc_html( Lang::num( $cur ) ) . '</b></span></div>';
		$html .= self::stepper( $levels, $cur, $target, (bool) $all_done );
		if ( $all_done ) {
			$html .= '<p class="wpkyc-banner is-ok">' . self::icon( 'check' ) . esc_html( Lang::t( 'ui.all_done' ) ) . '</p>';
		}
		foreach ( $levels as $lv ) {
			$codes = array_values( array_filter( array_keys( $defs ), function ( $c ) use ( $lv, $st ) {
				return in_array( $c, (array) $lv['steps'], true ) && ! empty( $st['steps'][ $c ]['active'] );
			} ) );
			$done  = 0;
			$open  = '';
			foreach ( $codes as $c ) {
				$s = $st['steps'][ $c ];
				if ( 'approved' === $s['status'] ) {
					++$done;
				} elseif ( '' === $open && empty( $s['locked'] ) && in_array( $s['status'], array( 'none', 'rejected' ), true ) ) {
					$open = $c; // the one step the user should do now
				}
			}
			$total = count( $codes );
			$pct   = $total ? (int) round( 100 * $done / $total ) : 0;
			$html .= '<section class="wpkyc-panel" data-level="' . (int) $lv['id'] . '"' . ( (int) $lv['id'] === $target ? '' : ' hidden' ) . '>';
			$html .= '<div class="wpkyc-progress"><div class="wpkyc-progress-text"><b>' . esc_html( (string) $lv['name'] ) . '</b><span>' . esc_html( Lang::num( sprintf( Lang::t( 'ui.steps_done' ), $done, $total ) ) ) . '</span></div><div class="wpkyc-bar"><i style="width:' . $pct . '%"></i></div></div>';
			$pos = 0;
			foreach ( $codes as $c ) {
				++$pos;
				$html .= self::step_card( $c, $defs[ $c ], $st['steps'][ $c ], $pos, $c === $open, $st );
			}
			$html .= '</section>';
		}
		return $html . '</div></div>';
	}

	/** Static sample for the Appearance screen (same markup and classes as the real form). */
	public static function preview(): string {
		$html  = '<div class="wpkyc" dir="' . ( Lang::is_fa() ? 'rtl' : 'ltr' ) . '" style="' . esc_attr( Settings::ui_style() ) . '"><div class="wpkyc-card">';
		$html .= '<div class="wpkyc-top"><h2>' . esc_html( Lang::t( 'ui.title' ) ) . '</h2><span class="wpkyc-chip">' . esc_html( Lang::t( 'ui.level' ) ) . ': <b>' . esc_html( Lang::num( 1 ) ) . '</b></span></div>';
		$html .= '<nav class="wpkyc-stepper"><ol><li class="wpkyc-lv is-done"><button type="button"><span class="wpkyc-lv-dot">' . self::icon( 'check' ) . '</span><span class="wpkyc-lv-name">' . esc_html( Lang::num( sprintf( Lang::t( 'ui.level_n' ), 1 ) ) ) . '</span></button></li>';
		$html .= '<li class="wpkyc-lv is-current"><button type="button"><span class="wpkyc-lv-dot">' . esc_html( Lang::num( 2 ) ) . '</span><span class="wpkyc-lv-name">' . esc_html( Lang::num( sprintf( Lang::t( 'ui.level_n' ), 2 ) ) ) . '</span></button></li>';
		$html .= '<li class="wpkyc-lv is-todo"><button type="button" disabled><span class="wpkyc-lv-dot">' . esc_html( Lang::num( 3 ) ) . '</span><span class="wpkyc-lv-name">' . esc_html( Lang::num( sprintf( Lang::t( 'ui.level_n' ), 3 ) ) ) . '</span></button></li></ol></nav>';
		$html .= '<section class="wpkyc-panel"><div class="wpkyc-progress"><div class="wpkyc-progress-text"><b>' . esc_html( Lang::num( sprintf( Lang::t( 'ui.level_n' ), 2 ) ) ) . '</b><span>' . esc_html( Lang::num( sprintf( Lang::t( 'ui.steps_done' ), 1, 3 ) ) ) . '</span></div><div class="wpkyc-bar"><i style="width:33%"></i></div></div>';
		$html .= '<article class="wpkyc-step is-approved"><header class="wpkyc-step-head"><span class="wpkyc-ico">' . self::icon( 'check' ) . '</span><h3>' . esc_html( Lang::t( 'step.mobile_national' ) ) . '</h3><span class="wpkyc-pill">' . esc_html( Lang::t( 'status.approved' ) ) . '</span></header></article>';
		$html .= '<article class="wpkyc-step is-none is-open"><header class="wpkyc-step-head"><span class="wpkyc-ico">' . esc_html( Lang::num( 2 ) ) . '</span><h3>' . esc_html( Lang::t( 'step.card' ) ) . '</h3><span class="wpkyc-pill">' . esc_html( Lang::t( 'status.none' ) ) . '</span></header><div class="wpkyc-step-body"><p class="wpkyc-help">' . esc_html( Lang::t( 'help.card' ) ) . '</p><form class="wpkyc-form" onsubmit="return false"><label class="wpkyc-field"><span>' . esc_html( Lang::t( 'field.card_number' ) ) . '</span><input type="text" dir="ltr"></label><button class="wpkyc-btn">' . esc_html( Lang::t( 'ui.submit' ) ) . '</button></form></div></article>';
		$html .= '<article class="wpkyc-step is-locked"><header class="wpkyc-step-head"><span class="wpkyc-ico">' . self::icon( 'lock' ) . '</span><h3>' . esc_html( Lang::t( 'step.id_card_photo' ) ) . '</h3><span class="wpkyc-pill">' . esc_html( Lang::t( 'status.none' ) ) . '</span></header></article>';
		return $html . '</section></div></div>';
	}
}
