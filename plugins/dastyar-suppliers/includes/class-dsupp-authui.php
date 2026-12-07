<?php
/**
 * DSupp_AuthUI — صفحهٔ تمام‌صفحهٔ ورود / ثبت‌نام تامین‌کننده (v3.2.0)
 *
 *  - تمام‌صفحه (روکش ثابت روی هدر/فوتر قالب)، پیش‌فرض «ورود»، سوییچ ورود ⇄ ثبت‌نام بدون بارگذاری مجدد
 *  - ثبت‌نام ۴ مرحله‌ای (هویت ← تماس و نشانی ← فعالیت ← حساب) با اعتبارسنجی هر مرحله در مرورگر
 *    و اعتبارسنجی نهایی سمت سرور (تنها مرجع)؛ بدون JavaScript همهٔ مراحل پشت‌سرهم دیده می‌شوند
 *  - گرافیک هماهنگ با قالب دستیار: سبز #17a16d، سرمه‌ای #242536، فونت Vazirmatn
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_AuthUI {

	protected static function steps() {
		return array( DSupp_Texts::t( 'step1' ), DSupp_Texts::t( 'step2' ), DSupp_Texts::t( 'step3' ), DSupp_Texts::t( 'step4' ) );
	}

	/** خطای سرور ← مرحله‌ای که باید باز شود */
	protected static function step_of_error( $err ) {
		$m = array(
			'su_name' => 0, 'su_contact' => 0, 'su_nid' => 0, 'su_birth' => 0,
			'su_mobile' => 1, 'su_mobile_dup' => 1, 'su_city' => 1,
			'su_about' => 2,
		);
		return isset( $m[ $err ] ) ? $m[ $err ] : 3;
	}

	protected static function nonce_fields( $action ) {
		$ref = isset( $_SERVER['REQUEST_URI'] ) ? esc_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore
		return '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '"><input type="hidden" name="_wp_http_referer" value="' . esc_attr( $ref ) . '">';
	}

	protected static function logo_html() {
		$name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'دستیار شاپ';
		$img  = '';
		if ( function_exists( 'get_theme_mod' ) && function_exists( 'wp_get_attachment_image_url' ) ) {
			$id = (int) get_theme_mod( 'custom_logo' );
			if ( $id ) { $img = (string) wp_get_attachment_image_url( $id, 'medium' ); }
		}
		if ( $img ) {
			return '<img class="dsa-logo-img" src="' . esc_url( $img ) . '" alt="' . esc_attr( $name ) . '">';
		}
		return '<span class="dsa-logo-mark" aria-hidden="true">د</span><span class="dsa-logo-name">' . esc_html( $name ) . '</span>';
	}

	/* ------------------------------------------------------------------
	 * ورودی اصلی
	 * ---------------------------------------------------------------- */

	public static function render( $msgs_html ) {
		$auid = DSupp_Signup::current_uid();
		self::css();
		echo '<div class="dsa" id="dsa" dir="rtl">';
		self::brand_panel();
		echo '<main class="dsa-main"><div class="dsa-wrap">';
		echo '<header class="dsa-top"><a class="dsa-logo" href="' . esc_url( home_url( '/' ) ) . '">' . self::logo_html() . '</a><a class="dsa-back" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( DSupp_Texts::t( 'back_link' ) ) . '</a></header>';
		if ( $auid ) {
			self::status( $auid, $msgs_html );
		} else {
			self::tabs_view( $msgs_html );
		}
		echo '</div></main></div>';
		self::js();
	}

	protected static function brand_panel() {
		echo '<aside class="dsa-brand" aria-hidden="false"><div class="dsa-glow g1"></div><div class="dsa-glow g2"></div><div class="dsa-dots"></div>';
		echo '<div class="dsa-brand-in">';
		echo '<span class="dsa-chip">' . esc_html( DSupp_Texts::t( 'brand_chip' ) ) . '</span>';
		echo '<h2>' . esc_html( DSupp_Texts::t( 'brand_title' ) ) . '</h2>';
		echo '<p>' . esc_html( DSupp_Texts::t( 'brand_desc' ) ) . '</p>';
		echo '<ul class="dsa-points">';
		foreach ( DSupp_Texts::lines( 'brand_points' ) as $t ) {
			echo '<li><i aria-hidden="true">✓</i><span>' . esc_html( $t ) . '</span></li>';
		}
		echo '</ul>';
		echo '<div class="dsa-mock" aria-hidden="true">';
		echo '<div class="mk m1"><b>' . esc_html( DSupp_Texts::t( 'mock1_t' ) ) . '</b><span class="st run">' . esc_html( DSupp_Texts::t( 'mock1_s' ) ) . '</span></div>';
		echo '<div class="mk m2"><b>' . esc_html( DSupp_Texts::t( 'mock2_t' ) ) . '</b><span class="st post">' . esc_html( DSupp_Texts::t( 'mock2_s' ) ) . '</span></div>';
		echo '<div class="mk m3"><b>' . esc_html( DSupp_Texts::t( 'mock3_t' ) ) . '</b><span class="st done">' . esc_html( DSupp_Texts::t( 'mock3_s' ) ) . '</span></div>';
		echo '</div>';
		echo '</div></aside>';
	}

	/* ------------------------------------------------------------------
	 * ورود / ثبت‌نام
	 * ---------------------------------------------------------------- */

	protected static function tabs_view( $msgs_html ) {
		$open   = DSupp_Signup::is_open();
		$reg    = $open && ( DSupp_Signup::wants_register() || '' !== DSupp_Signup::$err );
		$login_u = remove_query_arg( array( 'dsupp_view', 'dsupp_msg' ) );
		$reg_u   = add_query_arg( 'dsupp_view', 'register', $login_u );

		if ( $open ) {
			echo '<nav class="dsa-switch" role="tablist" aria-label="ورود یا ثبت‌نام">';
			echo '<a href="' . esc_url( $login_u ) . '" role="tab" data-dsa-tab="login" aria-selected="' . ( $reg ? 'false' : 'true' ) . '" class="' . ( $reg ? '' : 'on' ) . '">' . esc_html( DSupp_Texts::t( 'tab_login' ) ) . '</a>';
			echo '<a href="' . esc_url( $reg_u ) . '" role="tab" data-dsa-tab="register" aria-selected="' . ( $reg ? 'true' : 'false' ) . '" class="' . ( $reg ? 'on' : '' ) . '">' . esc_html( DSupp_Texts::t( 'tab_register' ) ) . '</a>';
			echo '</nav>';
		}

		// --- ورود ---
		echo '<section class="dsa-pane" data-dsa-pane="login"' . ( $reg ? ' hidden' : '' ) . '>';
		echo '<h1>' . esc_html( DSupp_Texts::t( 'login_title' ) ) . '</h1><p class="dsa-sub">' . esc_html( DSupp_Texts::t( 'login_sub' ) ) . '</p>';
		echo $msgs_html; // phpcs:ignore WordPress.Security.EscapedOutput -- خروجی render_msgs (از قبل escape شده)
		self::login_forms();
		echo '<p class="dsa-note">' . esc_html( DSupp_Texts::t( 'login_note' ) ) . '</p>';
		if ( $open ) {
			echo '<p class="dsa-alt">' . esc_html( DSupp_Texts::t( 'login_alt' ) ) . ' <a href="' . esc_url( $reg_u ) . '" data-dsa-tab="register">' . esc_html( DSupp_Texts::t( 'login_alt_l' ) ) . '</a></p>';
		}
		echo '</section>';

		// --- ثبت‌نام ---
		if ( $open ) {
			echo '<section class="dsa-pane" data-dsa-pane="register"' . ( $reg ? '' : ' hidden' ) . '>';
			echo '<h1>' . esc_html( DSupp_Texts::t( 'reg_title' ) ) . '</h1><p class="dsa-sub">' . esc_html( DSupp_Texts::t( 'reg_sub' ) ) . '</p>';
			self::wizard( 'new' );
			echo '<p class="dsa-alt">' . esc_html( DSupp_Texts::t( 'reg_alt' ) ) . ' <a href="' . esc_url( $login_u ) . '" data-dsa-tab="login">' . esc_html( DSupp_Texts::t( 'reg_alt_l' ) ) . '</a></p>';
			echo '</section>';
		} else {
			echo '<p class="dsa-note">' . esc_html( DSupp_Texts::t( 'reg_closed' ) ) . '</p>';
		}
	}

	/** فرم‌های ورود: گذرواژه و/یا کد پیامکی (v3.4.0) */
	protected static function login_forms() {
		$pw   = DSupp_OTP::pw_on();
		$otp  = DSupp_OTP::otp_on();
		$tfa  = DSupp_OTP::tfa_on();
		$pend = ( $otp || $tfa ) ? DSupp_OTP::pending_mobile() : '';
		$mk   = isset( $_GET['dsupp_msg'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_msg'] ) ) : ''; // phpcs:ignore
		$want = ( '' !== $pend || 0 === strpos( $mk, 'otp_' ) || ( isset( $_GET['dsupp_lm'] ) && 'otp' === $_GET['dsupp_lm'] ) ); // phpcs:ignore
		$cur  = ( $pw && $otp ) ? ( $want ? 'otp' : 'pw' ) : ( $otp ? 'otp' : 'pw' );
		$base = remove_query_arg( array( 'dsupp_msg', 'dsupp_lm' ) );

		// دومرحله‌ای: بعد از گذرواژه فقط مرحلهٔ کد دیده می‌شود
		if ( $tfa && '' !== $pend ) {
			self::otp_step2( $pend );
			return;
		}
		if ( $pw && $otp ) {
			echo '<nav class="dsa-lsw" aria-label="روش ورود">';
			echo '<a href="' . esc_url( $base ) . '" data-dsa-lm="pw" class="' . ( 'pw' === $cur ? 'on' : '' ) . '">' . esc_html( DSupp_Texts::t( 'lm_pw' ) ) . '</a>';
			echo '<a href="' . esc_url( add_query_arg( 'dsupp_lm', 'otp', $base ) ) . '" data-dsa-lm="otp" class="' . ( 'otp' === $cur ? 'on' : '' ) . '">' . esc_html( DSupp_Texts::t( 'lm_otp' ) ) . '</a>';
			echo '</nav>';
		}
		if ( $pw ) {
			echo '<div data-dsa-lmp="pw"' . ( 'pw' === $cur ? '' : ' hidden' ) . '>';
			echo '<form method="post" class="dsa-form" novalidate>';
			echo self::nonce_fields( 'dsupp_login' ); // phpcs:ignore
			echo '<input type="hidden" name="dsupp_action" value="login">';
			echo self::field( 'dsupp_user', DSupp_Texts::t( 'lbl_user' ), 'text', array( 'ltr' => true, 'autocomplete' => 'username', 'required' => true, 'name' => 'dsupp_user' ) ); // phpcs:ignore
			echo self::field( 'dsupp_pass', DSupp_Texts::t( 'lbl_pass' ), 'password', array( 'ltr' => true, 'autocomplete' => 'current-password', 'required' => true, 'name' => 'dsupp_pass', 'toggle' => true ) ); // phpcs:ignore
			echo '<button type="submit" class="dsa-btn">' . esc_html( DSupp_Texts::t( 'login_btn' ) ) . '</button>';
			echo '</form></div>';
		}
		if ( $otp ) {
			echo '<div data-dsa-lmp="otp"' . ( 'otp' === $cur ? '' : ' hidden' ) . '>';
			if ( '' !== $pend ) {
				self::otp_step2( $pend );
			} else {
				echo '<p class="dsa-sub" style="margin-top:0">' . esc_html( DSupp_Texts::t( 'otp_sub' ) ) . '</p>';
				echo '<form method="post" class="dsa-form" novalidate>';
				echo self::nonce_fields( 'dsupp_otp' ); // phpcs:ignore
				echo '<input type="hidden" name="dsupp_action" value="otp_send">';
				echo self::field( 'dsupp_mobile', DSupp_Texts::t( 'lbl_mobile' ), 'tel', array( 'ltr' => true, 'autocomplete' => 'tel', 'inputmode' => 'numeric', 'required' => true, 'name' => 'dsupp_mobile', 'placeholder' => '09xxxxxxxxx' ) ); // phpcs:ignore
				echo '<button type="submit" class="dsa-btn">' . esc_html( DSupp_Texts::t( 'otp_send' ) ) . '</button>';
				echo '</form>';
			}
			echo '</div>';
		}
	}

	/** مرحلهٔ دوم: وارد کردن کد */
	protected static function otp_step2( $mobile ) {
		echo '<p class="dsa-sub" style="margin-top:0">' . esc_html( str_replace( '{m}', $mobile, DSupp_Texts::t( 'otp_sent_x' ) ) ) . '</p>';
		$shown = isset( $_GET['dsupp_msg'] ) && 'otp_sent' === sanitize_key( wp_unslash( $_GET['dsupp_msg'] ) ); // phpcs:ignore
		if ( ! $shown ) { // v3.8.0 — با رفرش صفحه هم ثانیه‌شمار دیده شود (در حالت عادی داخل پیام بالای فرم است)
			echo '<p class="dsa-sub" style="margin:0 0 10px">' . DSupp_OTP::countdown_html( DSupp_OTP::pending_left() ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<form method="post" class="dsa-form" novalidate>';
		echo self::nonce_fields( 'dsupp_otp' ); // phpcs:ignore
		echo '<input type="hidden" name="dsupp_action" value="otp_verify"><input type="hidden" name="dsupp_mobile" value="' . esc_attr( $mobile ) . '">';
		echo self::field( 'dsupp_code', DSupp_Texts::t( 'lbl_code' ), 'text', array( 'ltr' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'maxlength' => 5, 'required' => true, 'name' => 'dsupp_code', 'placeholder' => '•••••' ) ); // phpcs:ignore
		echo '<button type="submit" class="dsa-btn">' . esc_html( DSupp_Texts::t( 'otp_verify' ) ) . '</button>';
		echo '</form>';
		echo '<form method="post" class="dsa-form" style="margin-top:10px">' . self::nonce_fields( 'dsupp_otp' ) . '<input type="hidden" name="dsupp_action" value="otp_reset"><button type="submit" class="dsa-btn ghost">' . esc_html( DSupp_Texts::t( 'otp_change' ) ) . '</button></form>'; // phpcs:ignore
	}

	/* ------------------------------------------------------------------
	 * وضعیت درخواست (متقاضیِ واردشده)
	 * ---------------------------------------------------------------- */

	protected static function status( $uid, $msgs_html ) {
		$a = DSupp_Signup::get_app( $uid );
		$logout = '<form method="post" class="dsa-logout"><input type="hidden" name="dsupp_action" value="logout"><button type="submit" class="dsa-btn ghost">' . esc_html( DSupp_Texts::t( 'btn_logout' ) ) . '</button></form>';
		echo '<section class="dsa-pane">';
		echo $msgs_html; // phpcs:ignore WordPress.Security.EscapedOutput
		if ( ! $a ) {
			echo '<h1>' . esc_html( DSupp_Texts::t( 'st_none_t' ) ) . '</h1><p class="dsa-sub">' . esc_html( DSupp_Texts::t( 'st_none_x' ) ) . '</p>' . $logout . '</section>'; // phpcs:ignore
			return;
		}
		$rejected = 'rejected' === $a['status'];
		echo '<div class="dsa-state ' . ( $rejected ? 'bad' : 'wait' ) . '" aria-hidden="true">' . ( $rejected ? '!' : '⏳' ) . '</div>';
		echo '<h1>' . ( $rejected ? esc_html( DSupp_Texts::t( 'st_rej_t' ) ) : esc_html( DSupp_Texts::t( 'st_pend_t' ) ) ) . '</h1>';
		echo '<ol class="dsa-time">';
		echo '<li class="done"><i>✓</i><span>' . esc_html( DSupp_Texts::t( 'tl1' ) ) . '<small>' . esc_html( DSupp::jdate( 'Y/m/d H:i', (int) $a['submitted'] ) ) . '</small></span></li>';
		echo '<li class="' . ( $rejected ? 'bad' : 'cur' ) . '"><i>' . ( $rejected ? '!' : '•' ) . '</i><span>' . esc_html( DSupp_Texts::t( 'tl2' ) ) . '<small>' . ( $rejected ? esc_html( DSupp_Texts::t( 'tl2_bad' ) ) : esc_html( DSupp_Texts::t( 'tl2_wait' ) ) ) . '</small></span></li>';
		echo '<li><i>3</i><span>' . esc_html( DSupp_Texts::t( 'tl3' ) ) . '<small>' . esc_html( DSupp_Texts::t( 'tl3_sub' ) ) . '</small></span></li>';
		echo '</ol>';
		if ( ! $rejected ) {
			echo '<p class="dsa-sub">' . esc_html( DSupp_Texts::t( 'st_pend_x' ) ) . '</p>';
			echo '<div class="dsa-sum"><div><b>' . esc_html( DSupp_Texts::t( 'sum_name' ) ) . '</b><span>' . esc_html( $a['name'] ) . '</span></div><div><b>' . esc_html( DSupp_Texts::t( 'sum_mobile' ) ) . '</b><span class="ltr">' . esc_html( $a['mobile'] ) . '</span></div></div>';
			echo $logout; // phpcs:ignore
		} else {
			echo '<div class="dsa-reason"><b>' . esc_html( DSupp_Texts::t( 'st_reason' ) ) . '</b><p>' . esc_html( (string) ( $a['note'] ?? '' ) ) . '</p></div>';
			echo '<p class="dsa-sub">' . esc_html( DSupp_Texts::t( 'st_resub' ) ) . '</p>';
			if ( empty( DSupp_Signup::$old ) ) {
				DSupp_Signup::$old = array( 'su_type' => $a['type'], 'su_name' => $a['name'], 'su_contact' => $a['contact'], 'su_nid' => $a['nid'], 'su_birth' => $a['birth'] ?? '', 'su_mobile' => $a['mobile'], 'su_city' => $a['city'], 'su_addr' => $a['address'], 'su_about' => $a['about'], 'su_link' => $a['link'] );
			}
			self::wizard( 'edit' );
			echo $logout; // phpcs:ignore
		}
		echo '</section>';
	}

	/* ------------------------------------------------------------------
	 * فیلد
	 * ---------------------------------------------------------------- */

	protected static function field( $id, $label, $type, array $o = array() ) {
		$name  = $o['name'] ?? $id;
		$val   = $o['value'] ?? '';
		$attrs = '';
		foreach ( array( 'autocomplete', 'inputmode', 'maxlength', 'minlength', 'placeholder' ) as $k ) {
			if ( isset( $o[ $k ] ) ) { $attrs .= ' ' . $k . '="' . esc_attr( (string) $o[ $k ] ) . '"'; }
		}
		if ( ! empty( $o['required'] ) ) { $attrs .= ' required'; }
		if ( ! empty( $o['rules'] ) ) { $attrs .= ' data-r="' . esc_attr( $o['rules'] ) . '"'; }
		if ( ! empty( $o['match'] ) ) { $attrs .= ' data-match="' . esc_attr( $o['match'] ) . '"'; }
		$cls  = ! empty( $o['ltr'] ) ? ' class="ltr"' : '';
		$h    = '<div class="dsa-f"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( ! empty( $o['opt'] ) ? ' <small>' . esc_html( DSupp_Texts::t( 'opt_tag' ) ) . '</small>' : '' ) . '</label><div class="dsa-in">';
		if ( 'textarea' === $type ) {
			$h .= '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="' . (int) ( $o['rows'] ?? 3 ) . '"' . $attrs . '>' . esc_textarea( (string) $val ) . '</textarea>';
		} else {
			$h .= '<input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="' . esc_attr( $type ) . '" value="' . esc_attr( (string) $val ) . '"' . $cls . $attrs . '>';
			if ( ! empty( $o['toggle'] ) ) {
				$h .= '<button type="button" class="dsa-eye" data-eye="' . esc_attr( $id ) . '" aria-label="نمایش/پنهان‌کردن گذرواژه">👁</button>';
			}
		}
		$h .= '</div>';
		if ( ! empty( $o['strength'] ) ) { $h .= '<div class="dsa-meter" data-meter="' . esc_attr( $id ) . '"><i></i><i></i><i></i><i></i><span></span></div>'; }
		if ( ! empty( $o['hint'] ) ) { $h .= '<small class="dsa-hint">' . esc_html( $o['hint'] ) . '</small>'; }
		return $h . '<em class="dsa-err" role="alert"></em></div>';
	}

	/* ------------------------------------------------------------------
	 * ویزارد
	 * ---------------------------------------------------------------- */

	protected static function wizard( $mode ) {
		$edit  = 'edit' === $mode;
		$steps = $edit ? array_slice( self::steps(), 0, 3 ) : self::steps();
		$start = ( '' !== DSupp_Signup::$err ) ? min( count( $steps ) - 1, self::step_of_error( DSupp_Signup::$err ) ) : 0;
		$old   = function ( $k, $d = '' ) { return DSupp_Signup::old( $k, $d ); };

		echo '<form method="post" class="dsa-form dsa-wiz" novalidate data-start="' . (int) $start . '" autocomplete="off">';
		echo self::nonce_fields( $edit ? 'dsupp_panel' : 'dsupp_signup' ); // phpcs:ignore
		echo '<input type="hidden" name="dsupp_action" value="' . ( $edit ? 'app_resubmit' : 'signup' ) . '">';
		if ( ! $edit ) { echo '<div class="dsa-hp" aria-hidden="true"><input type="text" name="su_hp" tabindex="-1" autocomplete="off"></div>'; }

		// نوار مراحل
		echo '<ol class="dsa-steps" aria-label="مراحل ثبت‌نام">';
		foreach ( $steps as $i => $t ) {
			echo '<li data-s="' . (int) $i . '"><i>' . ( $i + 1 ) . '</i><span>' . esc_html( $t ) . '</span></li>';
		}
		echo '</ol><div class="dsa-bar" aria-hidden="true"><b></b></div>';

		if ( '' !== DSupp_Signup::$err ) {
			$map = DSupp_Signup::errors_map();
			echo '<div class="dsa-alert" role="alert">' . esc_html( $map[ DSupp_Signup::$err ] ?? 'خطا در ثبت درخواست.' ) . '</div>';
		}

		// مرحله ۱ — هویت
		$type = $old( 'su_type', 'real' );
		echo '<fieldset class="dsa-step" data-step="0"><legend class="dsa-sr">' . esc_html( $steps[0] ) . '</legend>';
		echo '<div class="dsa-f"><label>' . esc_html( DSupp_Texts::t( 'lbl_type' ) ) . '</label><div class="dsa-seg">';
		echo '<label class="dsa-opt"><input type="radio" name="su_type" value="real"' . checked( $type, 'real', false ) . '><span><b>' . esc_html( DSupp_Texts::t( 'type_real' ) ) . '</b><small>' . esc_html( DSupp_Texts::t( 'type_real_s' ) ) . '</small></span></label>';
		echo '<label class="dsa-opt"><input type="radio" name="su_type" value="legal"' . checked( $type, 'legal', false ) . '><span><b>' . esc_html( DSupp_Texts::t( 'type_legal' ) ) . '</b><small>' . esc_html( DSupp_Texts::t( 'type_legal_s' ) ) . '</small></span></label>';
		echo '</div></div>';
		echo self::field( 'su_name', DSupp_Texts::t( 'lbl_name' ), 'text', array( 'value' => $old( 'su_name' ), 'required' => true, 'maxlength' => 80, 'rules' => 'req min2', 'autocomplete' => 'organization' ) ); // phpcs:ignore
		echo self::field( 'su_contact', DSupp_Texts::t( 'lbl_contact' ), 'text', array( 'value' => $old( 'su_contact' ), 'required' => true, 'maxlength' => 60, 'rules' => 'req min3', 'autocomplete' => 'name' ) ); // phpcs:ignore
		echo self::field( 'su_nid', DSupp_Texts::t( 'lbl_nid_real' ), 'text', array( 'value' => $old( 'su_nid' ), 'required' => true, 'ltr' => true, 'inputmode' => 'numeric', 'maxlength' => 11, 'rules' => 'req nid', 'hint' => DSupp_Texts::t( 'hint_nid' ) ) ); // phpcs:ignore
		echo self::field( 'su_birth', DSupp_Texts::t( 'lbl_birth' ), 'text', array( 'value' => $old( 'su_birth' ), 'required' => true, 'ltr' => true, 'inputmode' => 'numeric', 'maxlength' => 10, 'placeholder' => '1370/05/21', 'rules' => 'req bdate', 'autocomplete' => 'bday' ) ); // phpcs:ignore
		echo '</fieldset>';

		// مرحله ۲ — تماس و نشانی
		echo '<fieldset class="dsa-step" data-step="1"><legend class="dsa-sr">' . esc_html( $steps[1] ) . '</legend>';
		echo self::field( 'su_mobile', DSupp_Texts::t( 'lbl_mobile' ), 'text', array( 'value' => $old( 'su_mobile' ), 'required' => true, 'ltr' => true, 'inputmode' => 'numeric', 'maxlength' => 14, 'placeholder' => '09123456789', 'rules' => 'req mobile', 'autocomplete' => 'tel', 'hint' => DSupp_Texts::t( 'hint_mobile' ) ) ); // phpcs:ignore
		echo self::field( 'su_city', DSupp_Texts::t( 'lbl_city' ), 'text', array( 'value' => $old( 'su_city' ), 'required' => true, 'maxlength' => 60, 'rules' => 'req min2', 'autocomplete' => 'address-level2' ) ); // phpcs:ignore
		echo self::field( 'su_addr', DSupp_Texts::t( 'lbl_addr' ), 'textarea', array( 'value' => $old( 'su_addr' ), 'required' => true, 'maxlength' => 400, 'rows' => 3, 'rules' => 'req min8' ) ); // phpcs:ignore
		echo '</fieldset>';

		// مرحله ۳ — فعالیت
		echo '<fieldset class="dsa-step" data-step="2"><legend class="dsa-sr">' . esc_html( $steps[2] ) . '</legend>';
		echo self::field( 'su_about', DSupp_Texts::t( 'lbl_about' ), 'textarea', array( 'value' => $old( 'su_about' ), 'required' => true, 'maxlength' => 1000, 'rows' => 4, 'rules' => 'req min10', 'hint' => DSupp_Texts::t( 'hint_about' ) ) ); // phpcs:ignore
		echo self::field( 'su_link', DSupp_Texts::t( 'lbl_link' ), 'url', array( 'value' => $old( 'su_link' ), 'ltr' => true, 'opt' => true, 'rules' => 'url', 'placeholder' => 'https://' ) ); // phpcs:ignore
		echo '</fieldset>';

		// مرحله ۴ — حساب
		if ( ! $edit ) {
			echo '<fieldset class="dsa-step" data-step="3"><legend class="dsa-sr">' . esc_html( self::steps()[3] ) . '</legend>';
			echo self::field( 'su_user', DSupp_Texts::t( 'lbl_user_new' ), 'text', array( 'value' => $old( 'su_user' ), 'required' => true, 'ltr' => true, 'maxlength' => 30, 'rules' => 'req user', 'autocomplete' => 'username', 'hint' => DSupp_Texts::t( 'hint_user' ) ) ); // phpcs:ignore
			echo self::field( 'su_email', DSupp_Texts::t( 'lbl_email' ), 'email', array( 'value' => $old( 'su_email' ), 'required' => true, 'ltr' => true, 'rules' => 'req email', 'autocomplete' => 'email' ) ); // phpcs:ignore
			echo self::field( 'su_pass', DSupp_Texts::t( 'lbl_pass_new' ), 'password', array( 'required' => true, 'ltr' => true, 'minlength' => 8, 'rules' => 'req pass', 'autocomplete' => 'new-password', 'toggle' => true, 'strength' => true ) ); // phpcs:ignore
			echo self::field( 'su_pass2', DSupp_Texts::t( 'lbl_pass2' ), 'password', array( 'required' => true, 'ltr' => true, 'rules' => 'req match', 'match' => 'su_pass', 'autocomplete' => 'new-password' ) ); // phpcs:ignore
			if ( DSupp_Panel::terms_required() ) {
				$url = esc_url( (string) get_option( DSupp_Panel::OPT_TERMS_URL, '' ) );
				echo '<div class="dsa-f"><label class="dsa-check"><input type="checkbox" name="su_agree" value="1" id="su_agree" data-r="chk"><span><a href="' . $url . '" target="_blank" rel="noopener">' . esc_html( DSupp_Texts::t( 'terms_link' ) ) . '</a> ' . esc_html( DSupp_Texts::t( 'terms_rest' ) ) . '</span></label><em class="dsa-err" role="alert"></em></div>';
			}
			echo '</fieldset>';
		}

		// دکمه‌ها
		echo '<div class="dsa-nav"><button type="button" class="dsa-btn ghost" data-back>' . esc_html( DSupp_Texts::t( 'btn_back' ) ) . '</button><button type="button" class="dsa-btn" data-next>' . esc_html( DSupp_Texts::t( 'btn_next' ) ) . '</button>';
		echo '<button type="submit" class="dsa-btn" data-submit>' . esc_html( DSupp_Texts::t( $edit ? 'btn_resubmit' : 'btn_submit' ) ) . '</button></div>';
		echo '</form>';
	}

	/* ------------------------------------------------------------------
	 * استایل
	 * ---------------------------------------------------------------- */

	protected static function css() {
		echo '<style id="dsa-css">' . <<<'CSS'
.dsa,.dsa *{box-sizing:border-box}
.dsa{--g:#17a16d;--gd:#12875c;--mint:#2fce96;--navy:#242536;--line:#e8eaf2;--bg:#f6f8fb;--tx:#2b2c3a;--mu:#6b6e84;--er:#c0392b;position:fixed;inset:0;z-index:2147483000;display:grid;grid-template-columns:minmax(0,1.02fr) minmax(0,1fr);background:#fff;color:var(--tx);font-family:"Vazirmatn","IRANSans",Tahoma,sans-serif;line-height:1.8;overflow:hidden}
.dsa a{color:var(--gd);text-decoration:none;font-weight:700}.dsa a:hover{text-decoration:underline}
.dsa-main{position:relative;overflow-y:auto;overflow-x:hidden;overflow-x:clip;background:#fff;-webkit-overflow-scrolling:touch}
.dsa-wrap{min-height:100%;max-width:480px;margin:0 auto;padding:22px 24px 40px;display:flex;flex-direction:column}
.dsa-top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:clamp(18px,5vh,44px)}
.dsa-logo{display:inline-flex;align-items:center;gap:9px;color:var(--navy)!important;text-decoration:none!important}
.dsa-logo-mark{display:grid;place-items:center;width:36px;height:36px;border-radius:11px;background:linear-gradient(135deg,var(--g),var(--mint));color:#fff;font-weight:900;font-size:18px;box-shadow:0 6px 16px rgba(23,161,109,.3)}
.dsa-logo-name{font-weight:900;font-size:16px}.dsa-logo-img{max-height:38px;width:auto}
.dsa-back{font-size:12.5px;color:var(--mu)!important;font-weight:600!important}
.dsa-switch{display:grid;grid-template-columns:1fr 1fr;gap:4px;background:var(--bg);border:1px solid var(--line);border-radius:14px;padding:4px;margin-bottom:26px}
.dsa-switch a{display:block;text-align:center;padding:10px 8px;border-radius:11px;color:var(--mu)!important;font-weight:800;font-size:14px;text-decoration:none!important;transition:background .2s,color .2s,box-shadow .2s}
.dsa-switch a.on{background:#fff;color:var(--navy)!important;box-shadow:0 2px 10px rgba(36,37,54,.1)}
.dsa-pane[hidden]{display:none}
.dsa-pane{animation:dsaIn .35s ease both}
@keyframes dsaIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
.dsa h1{margin:0 0 6px;font-size:clamp(21px,3.2vw,26px);font-weight:900;color:var(--navy);line-height:1.5}
.dsa-sub{margin:0 0 20px;color:var(--mu);font-size:13.5px}
.dsa-f{margin-bottom:15px}
.dsa-f>label{display:block;font-weight:700;font-size:13px;margin-bottom:6px;color:var(--navy)}
.dsa-f>label small{color:var(--mu);font-weight:500}
.dsa-in{position:relative}
.dsa input[type=text],.dsa input[type=password],.dsa input[type=email],.dsa input[type=url],.dsa input[type=tel],.dsa textarea{width:100%;border:1.5px solid var(--line);background:#fff;border-radius:12px;padding:12px 14px;font:inherit;font-size:14.5px;color:var(--tx);transition:border-color .15s,box-shadow .15s;outline:0}
.dsa textarea{resize:vertical;min-height:84px}
.dsa input:focus,.dsa textarea:focus{border-color:var(--g);box-shadow:0 0 0 4px rgba(23,161,109,.14)}
.dsa .ltr{direction:ltr;text-align:left}
.dsa-f.bad input,.dsa-f.bad textarea{border-color:var(--er);box-shadow:0 0 0 4px rgba(192,57,43,.1)}
.dsa-err{display:none;font-style:normal;color:var(--er);font-size:12px;margin-top:5px;font-weight:600}
.dsa-f.bad .dsa-err{display:block}
.dsa-hint{display:block;color:var(--mu);font-size:11.5px;margin-top:5px}
.dsa-f.bad .dsa-hint{display:none}
.dsa-eye{position:absolute;left:8px;top:50%;transform:translateY(-50%);border:0;background:none;cursor:pointer;font-size:16px;opacity:.55;padding:6px}
.dsa-eye:hover{opacity:1}
.dsa-in input[type=password]{padding-left:42px}
.dsa-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;border:0;border-radius:13px;padding:13px 20px;font:inherit;font-weight:800;font-size:14.5px;cursor:pointer;color:#fff;background:linear-gradient(135deg,var(--g),var(--gd));box-shadow:0 8px 20px rgba(23,161,109,.28);transition:transform .15s,box-shadow .2s,opacity .2s}
.dsa-btn:hover{transform:translateY(-1px);box-shadow:0 12px 26px rgba(23,161,109,.34)}
.dsa-btn:disabled{opacity:.6;cursor:wait;transform:none}
.dsa-btn.ghost{background:#fff;color:var(--navy);border:1.5px solid var(--line);box-shadow:none}
.dsa-btn.ghost:hover{border-color:var(--g);box-shadow:none}
.dsa-lsw{display:grid;grid-template-columns:1fr 1fr;gap:4px;background:var(--bg);border:1px solid var(--line);border-radius:12px;padding:3px;margin:0 0 18px}
.dsa-lsw a{display:block;text-align:center;padding:8px;border-radius:9px;color:var(--mu)!important;font-weight:700;font-size:13px;text-decoration:none!important}
.dsa-lsw a.on{background:#fff;color:var(--navy)!important;box-shadow:0 1px 8px rgba(36,37,54,.1)}
.dsa-note{margin:18px 0 0;color:var(--mu);font-size:12.5px}
.dsa-alt{margin:22px 0 0;padding-top:18px;border-top:1px solid var(--line);text-align:center;font-size:13.5px;color:var(--mu)}
.dsa-alert{background:#fdecec;border:1px solid #f4c7c3;color:#9c2b20;border-radius:12px;padding:10px 14px;font-size:13px;font-weight:700;margin-bottom:16px}
.dsa .dsup-msg{border-radius:12px;padding:10px 14px;font-size:13px;font-weight:700;margin-bottom:16px;background:#e8f7f0;border:1px solid #bfe8d6;color:#0f6b49}
.dsa .dsup-msg.err{background:#fdecec;border-color:#f4c7c3;color:#9c2b20}
.dsa-hp{position:absolute;top:0;left:0;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none}
.dsa-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
/* ویزارد */
.dsa-steps{list-style:none;margin:0 0 10px;padding:0;display:flex;justify-content:space-between;gap:6px}
.dsa-wiz:not(.js) .dsa-steps,.dsa-wiz:not(.js) .dsa-bar{display:none}
.dsa-steps li{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;text-align:center;font-size:11.5px;color:var(--mu);font-weight:700}
.dsa-steps i{display:grid;place-items:center;width:28px;height:28px;border-radius:50%;background:var(--bg);border:1.5px solid var(--line);font-style:normal;font-size:12.5px;font-weight:800;transition:all .25s}
.dsa-steps li.cur{color:var(--navy)}.dsa-steps li.cur i{background:var(--g);border-color:var(--g);color:#fff;box-shadow:0 0 0 4px rgba(23,161,109,.18)}
.dsa-steps li.done i{background:#e6f6f0;border-color:#bfe8d6;color:var(--gd)}
.dsa-bar{height:4px;border-radius:99px;background:var(--line);margin-bottom:22px;overflow:hidden}
.dsa-bar b{display:block;height:100%;width:25%;background:linear-gradient(90deg,var(--g),var(--mint));border-radius:99px;transition:width .35s ease}
.dsa-wiz.js .dsa-step{display:none;border:0;margin:0;padding:0;min-width:0}
.dsa-wiz.js .dsa-step.on{display:block;animation:dsaIn .3s ease both}
.dsa-wiz:not(.js) .dsa-step{border:0;border-top:1px solid var(--line);margin:0 0 6px;padding:14px 0 0}
.dsa-wiz:not(.js) [data-next],.dsa-wiz:not(.js) [data-back]{display:none}
.dsa-nav{display:flex;gap:10px;margin-top:8px}
.dsa-nav .dsa-btn{width:auto;flex:1}
.dsa-nav [data-back]{flex:0 0 38%}
.dsa-wiz.js [data-submit]{display:none}
.dsa-wiz.js.last [data-submit]{display:inline-flex}.dsa-wiz.js.last [data-next]{display:none}
.dsa-wiz.js.first [data-back]{display:none}
.dsa-seg{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.dsa-opt{cursor:pointer;margin:0!important}
.dsa-opt input{position:absolute;opacity:0;pointer-events:none}
.dsa-opt span{display:block;border:1.5px solid var(--line);border-radius:13px;padding:11px 12px;transition:all .15s;background:#fff}
.dsa-opt b{display:block;font-size:13.5px;color:var(--navy)}.dsa-opt small{color:var(--mu);font-size:11.5px}
.dsa-opt input:checked+span{border-color:var(--g);background:#f1fbf6;box-shadow:0 0 0 4px rgba(23,161,109,.12)}
.dsa-opt input:focus-visible+span{outline:2px solid var(--g);outline-offset:2px}
.dsa-check{display:flex;gap:10px;align-items:flex-start;font-weight:500!important;font-size:12.8px!important;color:var(--tx)!important;cursor:pointer;line-height:1.9}
.dsa-check input{margin-top:6px;accent-color:var(--g);width:17px;height:17px;flex:0 0 auto}
.dsa-meter{display:flex;align-items:center;gap:5px;margin-top:8px}
.dsa-meter i{flex:1;height:4px;border-radius:99px;background:var(--line);transition:background .2s}
.dsa-meter span{font-size:11.5px;color:var(--mu);min-width:48px;text-align:end}
.dsa-meter[data-lv="1"] i:nth-child(-n+1){background:#e74c3c}.dsa-meter[data-lv="2"] i:nth-child(-n+2){background:#f0a020}.dsa-meter[data-lv="3"] i:nth-child(-n+3){background:#7bc043}.dsa-meter[data-lv="4"] i:nth-child(-n+4){background:var(--g)}
/* وضعیت */
.dsa-state{width:64px;height:64px;border-radius:20px;display:grid;place-items:center;font-size:28px;font-weight:900;margin-bottom:16px}
.dsa-state.wait{background:#fff3d6;color:#8a6d00}.dsa-state.bad{background:#fdecec;color:var(--er)}
.dsa-time{list-style:none;margin:16px 0 20px;padding:0;display:grid;gap:0}
.dsa-time li{display:flex;gap:12px;align-items:flex-start;padding-bottom:16px;position:relative;color:var(--mu)}
.dsa-time li:not(:last-child)::before{content:"";position:absolute;inset-inline-start:13px;top:30px;bottom:2px;width:2px;background:var(--line)}
.dsa-time i{flex:0 0 28px;height:28px;border-radius:50%;display:grid;place-items:center;background:var(--bg);border:1.5px solid var(--line);font-style:normal;font-size:12px;font-weight:800}
.dsa-time li.done i{background:var(--g);border-color:var(--g);color:#fff}
.dsa-time li.cur i{background:#fff3d6;border-color:#f0c96a;color:#8a6d00}.dsa-time li.bad i{background:#fdecec;border-color:#f4c7c3;color:var(--er)}
.dsa-time span{font-weight:800;color:var(--navy);font-size:13.5px}.dsa-time small{display:block;font-weight:500;color:var(--mu);font-size:12px}
.dsa-sum{display:grid;gap:8px;background:var(--bg);border:1px solid var(--line);border-radius:14px;padding:12px 14px;margin-bottom:18px}
.dsa-sum div{display:flex;justify-content:space-between;gap:10px;font-size:13px}.dsa-sum b{color:var(--mu);font-weight:600}
.dsa-reason{background:#fdecec;border:1px solid #f4c7c3;border-radius:14px;padding:12px 14px;margin-bottom:12px}
.dsa-reason b{color:#9c2b20;font-size:12.5px}.dsa-reason p{margin:2px 0 0;font-size:13.5px;color:#5c1f19}
.dsa-logout{margin-top:14px}
/* پنل برند */
.dsa-brand{position:relative;overflow:hidden;background:linear-gradient(155deg,#242536 0%,#1b1c2a 60%,#14352a 130%);color:#fff;display:flex;align-items:center}
.dsa-glow{position:absolute;border-radius:50%;filter:blur(70px);opacity:.55}
.dsa-glow.g1{width:420px;height:420px;background:var(--g);inset-block-start:-120px;inset-inline-end:-100px}
.dsa-glow.g2{width:340px;height:340px;background:var(--mint);inset-block-end:-140px;inset-inline-start:-90px;opacity:.28}
.dsa-dots{position:absolute;inset:0;background-image:radial-gradient(rgba(255,255,255,.13) 1px,transparent 1.4px);background-size:22px 22px;mask-image:linear-gradient(180deg,#000,transparent 85%);-webkit-mask-image:linear-gradient(180deg,#000,transparent 85%)}
.dsa-brand-in{position:relative;z-index:1;padding:clamp(28px,5vw,64px);max-width:560px;margin:0 auto}
.dsa-chip{display:inline-block;background:rgba(47,206,150,.16);border:1px solid rgba(47,206,150,.4);color:#8ff0c9;border-radius:99px;padding:3px 14px;font-size:12px;font-weight:800;margin-bottom:18px}
.dsa-brand h2{margin:0 0 14px;font-size:clamp(24px,3vw,34px);line-height:1.55;font-weight:900;color:#fff}
.dsa-brand p{margin:0 0 22px;color:rgba(255,255,255,.72);font-size:14.5px}
.dsa-points{list-style:none;margin:0 0 30px;padding:0;display:grid;gap:11px}
.dsa-points li{display:flex;gap:11px;align-items:flex-start;font-size:13.5px;color:rgba(255,255,255,.88)}
.dsa-points i{flex:0 0 22px;height:22px;border-radius:50%;background:rgba(47,206,150,.2);color:#8ff0c9;display:grid;place-items:center;font-style:normal;font-size:12px;font-weight:900;margin-top:2px}
.dsa-mock{display:grid;gap:10px;max-width:340px}
.dsa-mock .mk{display:flex;justify-content:space-between;align-items:center;gap:10px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(6px);border-radius:14px;padding:11px 14px;font-size:12.5px}
.dsa-mock .m2{margin-inline-start:22px}.dsa-mock .m3{margin-inline-start:44px}
.dsa-mock .st{font-size:11px;font-weight:800;border-radius:99px;padding:2px 10px}
.dsa-mock .run{background:#dfe6ff;color:#31408f}.dsa-mock .post{background:#fff3d6;color:#8a6d00}.dsa-mock .done{background:#d6f5e8;color:#0f6b49}
@media (max-width:900px){
.dsa{grid-template-columns:1fr;grid-template-rows:auto 1fr}
.dsa-brand{display:none}
.dsa-wrap{padding:16px 18px 32px}
.dsa-steps span{display:none}.dsa-steps li.cur span{display:block}
}
@media (prefers-reduced-motion:reduce){.dsa *{animation:none!important;transition:none!important}}
CSS
		. '</style>';
	}

	/* ------------------------------------------------------------------
	 * اسکریپت (بهبود تدریجی: بدون JS فرم‌ها همچنان کار می‌کنند)
	 * ---------------------------------------------------------------- */

	protected static function js() {
		$msg = DSupp_Texts::js_map();
		$msg['lbl_nid_real']  = DSupp_Texts::t( 'lbl_nid_real' );
		$msg['lbl_nid_legal'] = DSupp_Texts::t( 'lbl_nid_legal' );
		$msg['sending']       = DSupp_Texts::t( 'btn_sending' );
		$msg['s1'] = DSupp_Texts::t( 'str_1' ); $msg['s2'] = DSupp_Texts::t( 'str_2' ); $msg['s3'] = DSupp_Texts::t( 'str_3' ); $msg['s4'] = DSupp_Texts::t( 'str_4' );
		$msg['ph_real'] = DSupp_Texts::t( 'ph_nid_real' ); $msg['ph_legal'] = DSupp_Texts::t( 'ph_nid_legal' );
		echo '<script id="dsa-js">window.DSA_MSG=' . wp_json_encode( $msg ) . ';' . <<<'JS'
(function(){
var root=document.getElementById('dsa');if(!root)return;
var M=window.DSA_MSG||{};
var DIG='۰۱۲۳۴۵۶۷۸۹',ARD='٠١٢٣٤٥٦٧٨٩';
function norm(s){return String(s).replace(/[۰-۹٠-٩]/g,function(c){var i=DIG.indexOf(c);return i>-1?i:ARD.indexOf(c);});}
function nat(c){if(!/^\d{10}$/.test(c)||/^(\d)\1{9}$/.test(c))return false;var s=0;for(var i=0;i<9;i++)s+=(+c[i])*(10-i);var r=s%11,k=+c[9];return r<2?k===r:k===11-r;}
function $(s,c){return (c||root).querySelector(s);}function $$(s,c){return Array.prototype.slice.call((c||root).querySelectorAll(s));}

/* سوییچ ورود ⇄ ثبت‌نام */
var tabs=$$('[data-dsa-tab]'),panes=$$('[data-dsa-pane]');
function show(name,push){
 panes.forEach(function(p){p.hidden=p.getAttribute('data-dsa-pane')!==name;});
 $$('.dsa-switch a').forEach(function(a){var on=a.getAttribute('data-dsa-tab')===name;a.classList.toggle('on',on);a.setAttribute('aria-selected',on?'true':'false');});
 if(push&&history.replaceState){var u=new URL(location.href);if(name==='register')u.searchParams.set('dsupp_view','register');else u.searchParams.delete('dsupp_view');u.searchParams.delete('dsupp_msg');history.replaceState(null,'',u.toString());}
 var m=$('.dsa-main');if(m)m.scrollTop=0;
 var f=$('[data-dsa-pane="'+name+'"] input:not([type=hidden]):not([type=radio])');if(f&&window.innerWidth>900)setTimeout(function(){f.focus();},60);
}
tabs.forEach(function(a){a.addEventListener('click',function(e){e.preventDefault();show(a.getAttribute('data-dsa-tab'),true);});});

/* روش ورود: گذرواژه ⇄ کد پیامکی */
$$('[data-dsa-lm]').forEach(function(a){a.addEventListener('click',function(e){e.preventDefault();var k=a.getAttribute('data-dsa-lm');$$('[data-dsa-lmp]').forEach(function(p){p.hidden=p.getAttribute('data-dsa-lmp')!==k;});$$('[data-dsa-lm]').forEach(function(x){x.classList.toggle('on',x===a);});var f=$('[data-dsa-lmp="'+k+'"] input:not([type=hidden])');if(f&&window.innerWidth>900)setTimeout(function(){f.focus();},50);});});

/* نمایش/پنهان گذرواژه */
$$('[data-eye]').forEach(function(b){b.addEventListener('click',function(){var i=document.getElementById(b.getAttribute('data-eye'));i.type=i.type==='password'?'text':'password';});});

/* ورودی‌های عددی: ارقام فارسی/عربی → لاتین */
['su_nid','su_mobile','dsupp_mobile','dsupp_code'].forEach(function(id){var i=document.getElementById(id);if(i)i.addEventListener('input',function(){var v=norm(i.value);if(v!==i.value)i.value=v;});});

/* قدرت گذرواژه */
var pw=document.getElementById('su_pass'),mt=$('[data-meter]');
if(pw&&mt){pw.addEventListener('input',function(){var v=pw.value,s=0;if(v.length>=8)s++;if(v.length>=12)s++;if(/[A-Za-z]/.test(v)&&/\d/.test(v))s++;if(/[^A-Za-z0-9]/.test(v)||(/[a-z]/.test(v)&&/[A-Z]/.test(v)))s++;if(!v)s=0;mt.setAttribute('data-lv',s);mt.lastElementChild.textContent=['',M.s1,M.s2,M.s3,M.s4][s];});}

/* ویزارد */
var wiz=$('.dsa-wiz');
if(wiz){
 wiz.classList.add('js');
 var steps=$$('.dsa-step',wiz),chips=$$('.dsa-steps li',wiz),bar=$('.dsa-bar b',wiz),cur=0,n=steps.length;
 var nidL=$('label[for=su_nid]',wiz),nidI=document.getElementById('su_nid');
 function typeSync(){var t=(wiz.querySelector('input[name=su_type]:checked')||{}).value;if(t==='legal'){nidL.textContent=M.lbl_nid_legal||'';nidI.maxLength=11;nidI.placeholder=M.ph_legal||'';}else{nidL.textContent=M.lbl_nid_real||'';nidI.maxLength=10;nidI.placeholder=M.ph_real||'';}}
 $$('input[name=su_type]',wiz).forEach(function(r){r.addEventListener('change',typeSync);});typeSync();
 function go(i){cur=Math.max(0,Math.min(n-1,i));steps.forEach(function(s,k){s.classList.toggle('on',k===cur);});chips.forEach(function(c,k){c.classList.toggle('cur',k===cur);c.classList.toggle('done',k<cur);});if(bar)bar.style.width=((cur+1)/n*100)+'%';wiz.classList.toggle('first',cur===0);wiz.classList.toggle('last',cur===n-1);var m=$('.dsa-main');if(m)m.scrollTop=0;var f=$('input:not([type=hidden]):not([type=radio]):not([type=checkbox]),textarea',steps[cur]);if(f&&window.innerWidth>900&&arguments[1]!==false)setTimeout(function(){f.focus();},80);}
 function err(f,msg){var box=f.closest('.dsa-f');if(!box)return;box.classList.toggle('bad',!!msg);var e=$('.dsa-err',box);if(e)e.textContent=msg||'';}
 function check(f){
  var rules=(f.getAttribute('data-r')||'').split(' '),v=f.type==='checkbox'?(f.checked?'1':''):norm(f.value).trim(),m='';
  if(f.type!=='checkbox'&&f.id&&/^(su_nid|su_mobile|su_birth)$/.test(f.id))f.value=v;
  for(var i=0;i<rules.length&&!m;i++){var r=rules[i];
   if(r==='req'&&!v)m=M.req;
   else if(r==='chk'&&!v)m=M.chk;
   else if(v){
    var mm=/^min(\d+)$/.exec(r);
    if(mm&&v.length<+mm[1])m=(M.min||'').replace('{n}',mm[1]);
    else if(r==='mobile'&&!/^(0|\+?98|0098)?9\d{9}$/.test(v.replace(/[\s-]/g,'')))m=M.mobile;
    else if(r==='nid'){var t=(wiz.querySelector('input[name=su_type]:checked')||{}).value;if(t==='legal'?!/^\d{11}$/.test(v):!nat(v))m=t==='legal'?M.nid_legal:M.nid_real;}
    else if(r==='bdate'){var bm=/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/.exec(v);if(!bm||+bm[1]<1300||+bm[1]>1499||+bm[2]<1||+bm[2]>12||+bm[3]<1||+bm[3]>31)m=M.birth;}
    else if(r==='email'&&!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v))m=M.email;
    else if(r==='user'&&!/^[A-Za-z0-9_.\-]{4,30}$/.test(v))m=M.user;
    else if(r==='pass'&&v.length<8)m=M.pass;
    else if(r==='match'&&v!==document.getElementById(f.getAttribute('data-match')).value)m=M.match;
    else if(r==='url'&&!/^https?:\/\/.+\..+/i.test(v))m=M.url;
   }
  }
  err(f,m);return !m;
 }
 function validate(i){var ok=true,first=null;$$('[data-r]',steps[i]).forEach(function(f){if(!check(f)){ok=false;if(!first)first=f;}});if(first)first.focus();return ok;}
 $$('[data-r]',wiz).forEach(function(f){f.addEventListener('blur',function(){if(f.value||f.type==='checkbox')check(f);});f.addEventListener('input',function(){if(f.closest('.dsa-f').classList.contains('bad'))check(f);});});
 $('[data-next]',wiz).addEventListener('click',function(){if(validate(cur))go(cur+1);});
 $('[data-back]',wiz).addEventListener('click',function(){go(cur-1);});
 wiz.addEventListener('keydown',function(e){if(e.key==='Enter'&&e.target.tagName!=='TEXTAREA'&&cur<n-1){e.preventDefault();if(validate(cur))go(cur+1);}});
 wiz.addEventListener('submit',function(e){for(var i=0;i<n;i++){if(!validate(i)){e.preventDefault();go(i,false);return;}}var b=$('[data-submit]',wiz);b.disabled=true;b.textContent=M.sending||'…';});
 go(parseInt(wiz.getAttribute('data-start')||'0',10),false);
}
/* ورود: جلوگیری از ارسال دوباره */
$$('.dsa-form:not(.dsa-wiz)').forEach(function(f){f.addEventListener('submit',function(){var b=$('button[type=submit]',f);if(b){b.disabled=true;}});});
})();
JS
		. '</script>';
	}
}
