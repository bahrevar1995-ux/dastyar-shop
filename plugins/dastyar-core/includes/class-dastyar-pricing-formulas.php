<?php
/**
 * Dastyar_Pricing_Formulas — «فرمول قیمت‌گذاری» (v1.13.22)
 *
 * قیمت محاسبه‌شده از «اتوماسیون قیمت» (بر مبنای نرخ درهم) از این پس «قیمت خرید»
 * (بهای تمام‌شده) در نظر گرفته می‌شود؛ «قیمت تامین» واقعی هر فروشنده از روی همین
 * قیمت خرید + یک فرمول قیمت‌گذاری (درصدی یا مبلغ ثابت) محاسبه می‌شود.
 *
 * سه سطح فرمول با این اولویت:
 *   ۱) فرمول اختصاصی خودِ فروشنده (یک یا چند فروشندهٔ خاص)
 *   ۲) فرمول گرید فروشنده (رده‌بندی موجود — Dastyar_Tiers)
 *   ۳) فرمول سراسری (پیش‌فرض برای همهٔ فروشنده‌ها)
 * اگر هیچ‌کدام تنظیم نشده باشد، حاشیه سود صفر است و نتیجه دقیقاً همان قیمت خرید
 * است — یعنی تا وقتی مدیر این بخش را تنظیم نکند، رفتار قیمت‌گذاری بدون تغییر می‌ماند.
 *
 * ذخیره‌سازی:
 *  - فرمول سراسری: آپشن dastyar_pricing_formula_default → {type, value}
 *  - فرمول‌های گرید: آپشن dastyar_pricing_formula_tiers   → { tier_id: {type, value} }
 *  - فرمول اختصاصی فروشنده: متای کاربر _dastyar_pricing_formula → {type, value}
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Pricing_Formulas {

	const OPTION_DEFAULT = 'dastyar_pricing_formula_default';
	const OPTION_TIERS    = 'dastyar_pricing_formula_tiers';
	const META_VENDOR      = '_dastyar_pricing_formula';

	const TYPES = array(
		'percent' => '٪ درصدی (حاشیه سود روی قیمت خرید)',
		'fixed'   => 'مبلغ ثابت (تومان، افزوده به قیمت خرید)',
	);

	/* ------------------------------------------------------------------
	 * خواندن/نرمال‌سازی فرمول‌ها
	 * ------------------------------------------------------------------ */

	public static function normalize( $f ) {
		if ( ! is_array( $f ) ) {
			return array( 'type' => 'percent', 'value' => 0.0 );
		}
		$type  = in_array( $f['type'] ?? '', array( 'percent', 'fixed' ), true ) ? $f['type'] : 'percent';
		$value = isset( $f['value'] ) ? (float) $f['value'] : 0.0;
		return array( 'type' => $type, 'value' => $value );
	}

	public static function default_formula() {
		return self::normalize( get_option( self::OPTION_DEFAULT, array() ) );
	}

	public static function tier_formulas() {
		$all = get_option( self::OPTION_TIERS, array() );
		return is_array( $all ) ? $all : array();
	}

	public static function tier_formula( $tier_id ) {
		$all     = self::tier_formulas();
		$tier_id = (string) $tier_id;
		return isset( $all[ $tier_id ] ) ? self::normalize( $all[ $tier_id ] ) : null;
	}

	public static function vendor_formula( $vendor_id ) {
		$raw = get_user_meta( (int) $vendor_id, self::META_VENDOR, true );
		if ( '' === $raw || ! is_array( $raw ) ) {
			return null;
		}
		return self::normalize( $raw );
	}

	/** همهٔ فروشندگانی که فرمول اختصاصی دارند → [ vendor_id => formula ] */
	public static function vendors_with_formula() {
		$ids = get_users( array(
			'role'     => 'dastyar_vendor',
			'meta_key' => self::META_VENDOR, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'fields'   => 'ids',
		) );
		$out = array();
		foreach ( $ids as $uid ) {
			$f = self::vendor_formula( $uid );
			if ( $f ) {
				$out[ (int) $uid ] = $f;
			}
		}
		return $out;
	}

	/**
	 * فرمول مؤثر برای یک فروشنده — اولویت: اختصاصی خودش ← گرید او ← سراسری.
	 * @return array {type, value, source: vendor|tier|default, tier_id?}
	 */
	public static function resolve( $vendor_id ) {
		$vendor_id = (int) $vendor_id;
		if ( $vendor_id ) {
			$v = self::vendor_formula( $vendor_id );
			if ( $v ) {
				$v['source'] = 'vendor';
				return $v;
			}
			if ( class_exists( 'Dastyar_Tiers' ) ) {
				$tid = Dastyar_Tiers::tier_id_of( $vendor_id );
				if ( '' !== $tid ) {
					$t = self::tier_formula( $tid );
					if ( $t ) {
						$t['source']  = 'tier';
						$t['tier_id'] = $tid;
						return $t;
					}
				}
			}
		}
		$d           = self::default_formula();
		$d['source'] = 'default';
		return $d;
	}

	/** اعمال یک فرمول مشخص روی قیمت خرید */
	public static function compute( $cost, array $formula ) {
		$cost = (float) $cost;
		if ( $cost <= 0 ) {
			return 0.0;
		}
		$value = (float) ( $formula['value'] ?? 0 );
		$price = ( 'fixed' === ( $formula['type'] ?? '' ) ) ? ( $cost + $value ) : ( $cost * ( 1 + ( $value / 100 ) ) );
		return max( 0.0, round( $price ) );
	}

	/** قیمت تامین نهایی یک فروشنده از روی قیمت خرید */
	public static function apply( $cost, $vendor_id ) {
		return self::compute( $cost, self::resolve( $vendor_id ) );
	}

	/* ------------------------------------------------------------------
	 * ذخیره‌سازی از فرم‌های ادمین
	 * ------------------------------------------------------------------ */

	public static function save_default() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'dastyar_pf_default' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$raw   = (array) ( $_POST['pf'] ?? array() );
		$type  = sanitize_key( (string) ( $raw['type'] ?? 'percent' ) );
		$value = (float) ( $raw['value'] ?? 0 );
		update_option( self::OPTION_DEFAULT, self::normalize( array( 'type' => $type, 'value' => $value ) ), false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'dastyar-pricing-formulas', 'pf_saved' => 'default' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save_tiers() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'dastyar_pf_tiers' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$tiers = class_exists( 'Dastyar_Tiers' ) ? Dastyar_Tiers::all() : array();
		$out   = array();
		foreach ( $tiers as $t ) {
			$tid = $t['id'];
			if ( empty( $_POST['pf_tier_on'][ $tid ] ) ) {
				continue;
			}
			$type  = sanitize_key( (string) ( $_POST['pf_tier_type'][ $tid ] ?? 'percent' ) );
			$value = (float) ( $_POST['pf_tier_value'][ $tid ] ?? 0 );
			$out[ $tid ] = self::normalize( array( 'type' => $type, 'value' => $value ) );
		}
		update_option( self::OPTION_TIERS, $out, false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'dastyar-pricing-formulas', 'pf_saved' => 'tiers' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save_vendor() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'dastyar_pf_vendor' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$uid = (int) ( $_POST['pf_vendor_id'] ?? 0 );
		if ( ! $uid || ! class_exists( 'Dastyar' ) || ! Dastyar::instance()->vendors->is_vendor( $uid ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'dastyar-pricing-formulas', 'pf_error' => 'vendor' ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$raw   = (array) ( $_POST['pf'] ?? array() );
		$type  = sanitize_key( (string) ( $raw['type'] ?? 'percent' ) );
		$value = (float) ( $raw['value'] ?? 0 );
		update_user_meta( $uid, self::META_VENDOR, self::normalize( array( 'type' => $type, 'value' => $value ) ) );
		wp_safe_redirect( add_query_arg( array( 'page' => 'dastyar-pricing-formulas', 'pf_saved' => 'vendor' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function delete_vendor() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'dastyar_pf_vendor_del' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$uid = (int) ( $_GET['uid'] ?? 0 );
		if ( $uid ) {
			delete_user_meta( $uid, self::META_VENDOR );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'dastyar-pricing-formulas', 'pf_saved' => 'vendor_removed' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------
	 * رندر صفحهٔ مدیریت
	 * ------------------------------------------------------------------ */

	protected static function formula_label( array $f ) {
		if ( 'fixed' === ( $f['type'] ?? '' ) ) {
			return ( $f['value'] >= 0 ? '+' : '' ) . number_format_i18n( $f['value'] ) . ' تومان';
		}
		return ( $f['value'] >= 0 ? '+' : '' ) . number_format_i18n( $f['value'], 1 ) . '٪';
	}

	protected static function type_value_inputs( $name_prefix, array $f, $id_prefix ) {
		printf(
			'<select name="%1$s[type]" id="%2$s-type" class="dastyar-pf-select">',
			esc_attr( $name_prefix ),
			esc_attr( $id_prefix )
		);
		foreach ( self::TYPES as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $f['type'], $k, false ), esc_html( $label ) );
		}
		echo '</select> ';
		printf(
			'<input type="number" step="0.1" name="%1$s[value]" id="%2$s-value" value="%3$s" class="dastyar-pf-value" placeholder="مثلاً 20">',
			esc_attr( $name_prefix ),
			esc_attr( $id_prefix ),
			esc_attr( (string) $f['value'] )
		);
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}

		$saved = sanitize_key( wp_unslash( $_GET['pf_saved'] ?? '' ) );
		$error = sanitize_key( wp_unslash( $_GET['pf_error'] ?? '' ) );
		$msgs  = array(
			'default'        => 'فرمول سراسری ذخیره شد.',
			'tiers'          => 'فرمول‌های گرید ذخیره شد.',
			'vendor'         => 'فرمول اختصاصی فروشنده ذخیره شد.',
			'vendor_removed' => 'فرمول اختصاصی فروشنده حذف شد و او دوباره طبق گرید/فرمول سراسری محاسبه می‌شود.',
		);

		echo '<div class="wrap dastyar-pf-wrap" dir="rtl">';

		echo '<div class="dastyar-pf-hero">';
		echo '<h1>🧮 فرمول قیمت‌گذاری</h1>';
		echo '<p>قیمت محاسبه‌شده از «اتوماسیون قیمت» (بر مبنای نرخ درهم) الان به‌عنوان <strong>قیمت خرید</strong> در نظر گرفته می‌شود. «قیمت تامین» واقعی هر فروشنده از روی همین قیمت خرید + فرمول زیر محاسبه می‌شود؛ اولویت: فرمول اختصاصی خود فروشنده ← فرمول گرید او ← فرمول سراسری.</p>';
		echo '</div>';

		if ( $saved && isset( $msgs[ $saved ] ) ) {
			printf( '<div class="notice notice-success is-dismissible" style="max-width:980px"><p>✔ %s</p></div>', esc_html( $msgs[ $saved ] ) );
		}
		if ( 'vendor' === $error ) {
			echo '<div class="notice notice-error is-dismissible" style="max-width:980px"><p>کاربر انتخاب‌شده فروشنده نیست.</p></div>';
		}

		self::render_default_card();
		self::render_tiers_card();
		self::render_vendor_card();

		echo '</div>';

		self::inline_assets();
	}

	protected static function render_default_card() {
		$f = self::default_formula();
		echo '<div class="dastyar-pf-card">';
		echo '<h2>۱) فرمول سراسری <small>پیش‌فرض برای همهٔ فروشنده‌ها</small></h2>';
		echo '<p class="description">هر فروشنده‌ای که فرمول اختصاصی یا فرمول گرید نداشته باشد، قیمت تامینش طبق همین فرمول محاسبه می‌شود.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dastyar-pf-form">';
		wp_nonce_field( 'dastyar_pf_default' );
		echo '<input type="hidden" name="action" value="dastyar_pf_save_default">';
		self::type_value_inputs( 'pf', $f, 'pf-default' );
		echo '<button type="submit" class="button button-primary dastyar-pf-btn">ذخیره فرمول سراسری</button>';
		printf( '<span class="dastyar-pf-current">فرمول فعلی: <strong>%s</strong></span>', esc_html( self::formula_label( $f ) ) );
		echo '</form></div>';
	}

	protected static function render_tiers_card() {
		$tiers = class_exists( 'Dastyar_Tiers' ) ? Dastyar_Tiers::all() : array();

		echo '<div class="dastyar-pf-card">';
		echo '<h2>۲) فرمول‌های اختصاصی گریدها <small>رده‌بندی فروشندگان</small></h2>';

		if ( ! $tiers ) {
			printf(
				'<p class="description">هنوز هیچ گریدی تعریف نشده — از <a href="%s">وضعیت و تنظیمات ← رده‌بندی فروشندگان</a> ابتدا گرید بسازید، سپس اینجا برای هر گرید فرمول اختصاصی تعیین کنید.</p></div>',
				esc_url( admin_url( 'admin.php?page=dastyar-status' ) )
			);
			return;
		}

		echo '<p class="description">برای هر گرید که تیک «فعال» بخورد، فروشندهٔ عضو آن گرید (به‌جای فرمول سراسری) از فرمول همان گرید استفاده می‌کند.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dastyar-pf-form">';
		wp_nonce_field( 'dastyar_pf_tiers' );
		echo '<input type="hidden" name="action" value="dastyar_pf_save_tiers">';

		echo '<table class="dastyar-pf-table"><thead><tr>'
			. '<th style="width:60px">فعال</th><th>گرید</th><th style="width:110px">فروشندگان</th><th>فرمول</th>'
			. '</tr></thead><tbody>';
		foreach ( $tiers as $t ) {
			$existing = self::tier_formula( $t['id'] );
			$on       = null !== $existing;
			$f        = $existing ?: array( 'type' => 'percent', 'value' => 0.0 );
			printf( '<tr><td style="text-align:center"><input type="checkbox" name="pf_tier_on[%1$s]" value="1"%2$s></td>', esc_attr( $t['id'] ), checked( $on, true, false ) );
			printf( '<td><strong>%s</strong></td>', esc_html( $t['name'] ) );
			printf( '<td>%s نفر</td>', esc_html( number_format_i18n( Dastyar_Tiers::count_vendors( $t['id'] ) ) ) );
			echo '<td>';
			printf( '<select name="pf_tier_type[%1$s]" class="dastyar-pf-select">', esc_attr( $t['id'] ) );
			foreach ( self::TYPES as $k => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $f['type'], $k, false ), esc_html( $label ) );
			}
			echo '</select> ';
			printf(
				'<input type="number" step="0.1" name="pf_tier_value[%1$s]" value="%2$s" class="dastyar-pf-value" placeholder="مثلاً 20">',
				esc_attr( $t['id'] ),
				esc_attr( (string) $f['value'] )
			);
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<button type="submit" class="button button-primary dastyar-pf-btn">ذخیره فرمول‌های گرید</button>';
		echo '</form></div>';
	}

	protected static function render_vendor_card() {
		$vendors = class_exists( 'Dastyar' ) ? get_users( array( 'role' => 'dastyar_vendor' ) ) : array();
		$overrides = self::vendors_with_formula();

		echo '<div class="dastyar-pf-card">';
		echo '<h2>۳) فرمول‌های اختصاصی فروشنده‌ها <small>یک یا چند فروشندهٔ خاص</small></h2>';
		echo '<p class="description">اینجا برای یک فروشندهٔ مشخص فرمول جداگانه تعیین کنید — اولویتش از فرمول گرید و فرمول سراسری بالاتر است.</p>';

		if ( $vendors ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dastyar-pf-form dastyar-pf-form-vendor">';
			wp_nonce_field( 'dastyar_pf_vendor' );
			echo '<input type="hidden" name="action" value="dastyar_pf_save_vendor">';
			echo '<select name="pf_vendor_id" required class="dastyar-pf-select">';
			echo '<option value="">— انتخاب فروشنده —</option>';
			foreach ( $vendors as $v ) {
				$shop = get_user_meta( $v->ID, '_dastyar_shop_name', true );
				printf(
					'<option value="%d">%s%s</option>',
					(int) $v->ID,
					esc_html( $v->display_name ),
					$shop ? ' (' . esc_html( $shop ) . ')' : ''
				);
			}
			echo '</select> ';
			self::type_value_inputs( 'pf', array( 'type' => 'percent', 'value' => 0.0 ), 'pf-vendor' );
			echo '<button type="submit" class="button button-primary dastyar-pf-btn">ذخیره فرمول این فروشنده</button>';
			echo '</form>';
		} else {
			echo '<p class="description">هنوز هیچ فروشنده‌ای در سایت ثبت نشده.</p>';
		}

		if ( $overrides ) {
			echo '<table class="dastyar-pf-table" style="margin-top:14px"><thead><tr><th>فروشنده</th><th>فرمول</th><th style="width:80px"></th></tr></thead><tbody>';
			foreach ( $overrides as $uid => $f ) {
				$user = get_userdata( $uid );
				if ( ! $user ) {
					continue;
				}
				$del = wp_nonce_url( add_query_arg( array( 'action' => 'dastyar_pf_delete_vendor', 'uid' => $uid ), admin_url( 'admin-post.php' ) ), 'dastyar_pf_vendor_del' );
				printf( '<tr><td>%s</td><td><span class="dastyar-pf-badge">%s</span></td><td><a href="%s" class="dastyar-pf-remove" onclick="return confirm(\'حذف فرمول اختصاصی این فروشنده؟\')">حذف</a></td></tr>',
					esc_html( $user->display_name ),
					esc_html( self::formula_label( $f ) ),
					esc_url( $del )
				);
			}
			echo '</tbody></table>';
		}

		echo '</div>';
	}

	protected static function inline_assets() {
		?>
		<style>
			.dastyar-pf-wrap { max-width: 1100px; }
			.dastyar-pf-hero {
				background: linear-gradient(135deg,#17a16d,#0f7a52);
				color: #fff;
				border-radius: 16px;
				padding: 20px 24px;
				margin: 14px 0 20px;
				box-shadow: 0 5px 18px rgba(23,161,109,.18);
			}
			.dastyar-pf-hero h1 { color: #fff; margin: 0 0 6px; font-size: 21px; }
			.dastyar-pf-hero p { margin: 0; opacity: .92; font-size: 13px; max-width: 820px; }
			.dastyar-pf-card {
				background: #fff;
				border: 1.5px solid #e3ebe7;
				border-radius: 16px;
				padding: 18px 22px;
				margin-bottom: 18px;
				box-shadow: 0 5px 18px rgba(23,161,109,.06);
			}
			.dastyar-pf-card h2 { margin: 0 0 4px; font-size: 16px; }
			.dastyar-pf-card h2 small { font-weight: 400; color: #8a97a3; font-size: 12px; margin-inline-start: 6px; }
			.dastyar-pf-card .description { margin: 0 0 14px; }
			.dastyar-pf-form { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
			.dastyar-pf-form-vendor { padding-bottom: 14px; border-bottom: 1px solid #eef3f0; margin-bottom: 4px; }
			.dastyar-pf-select { border: 1.5px solid #cdeee0; border-radius: 10px; padding: 7px 10px; background: #fff; }
			.dastyar-pf-value { border: 1.5px solid #cdeee0; border-radius: 10px; padding: 7px 10px; width: 110px; direction: ltr; }
			.dastyar-pf-btn.button-primary { background: #17a16d; border-color: #17a16d; border-radius: 10px; font-weight: 700; }
			.dastyar-pf-current { color: #6b7280; font-size: 12.5px; margin-inline-start: 6px; }
			.dastyar-pf-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13px; background: #fff; border: 1px solid #d9ece2; border-radius: 12px; overflow: hidden; }
			.dastyar-pf-table thead th { background: #f0f8f4; color: #0f5132; font-weight: 700; padding: 8px; }
			.dastyar-pf-table td { padding: 8px; border-top: 1px solid #eef3f0; vertical-align: middle; }
			.dastyar-pf-badge { display: inline-block; background: #e5f5ee; border: 1px solid #a9dcc4; color: #0f5132; border-radius: 10px; padding: 2px 10px; font-size: 11.5px; font-weight: 700; }
			.dastyar-pf-remove { color: #c0392b; text-decoration: none; font-size: 12.5px; }
			.dastyar-pf-remove:hover { text-decoration: underline; }
		</style>
		<?php
	}
}
