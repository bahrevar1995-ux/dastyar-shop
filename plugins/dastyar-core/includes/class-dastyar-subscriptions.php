<?php
/**
 * Dastyar_Subscriptions — موتور مشترک اشتراک/پلن (v1.13.0)
 *
 * پایه مشترک برای دو ویژگی:
 *  - «فروشگاه اختصاصی» (type = storefront)
 *  - «بسته‌های پیشنهادی نیروی انسانی» (type = admin_dedicated | product_support)
 *
 * هر پلن دارای قیمت + مدت (روز) است. فعال‌سازی از کیف پول فروشنده کسر می‌کند (پلن‌های رایگان
 * قیمت صفر دارند ولی همچنان تاریخ انقضا می‌گیرند) و یک رکورد در جدول dastyar_subscriptions
 * می‌سازد. یک کرون روزانه، اشتراک‌های رو‌به‌اتمام را یادآوری و منقضی‌شده‌ها را غیرفعال می‌کند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Subscriptions {

	const OPTION_PLANS = 'dastyar_sub_plans';
	const CRON_HOOK     = 'dastyar_subscriptions_daily';

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'maybe_seed_plans' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_daily' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 600, 'daily', self::CRON_HOOK );
		}
	}

	/* ------------------------------------------------------------------
	 * پلن‌های پیش‌فرض (ساختار در کد، قیمت/مدت/فعال‌بودن از تنظیمات مدیر قابل‌ویرایش)
	 * ---------------------------------------------------------------- */

	public static function default_plans() {
		return array(
			'storefront'      => array(
				'label' => 'فروشگاه اختصاصی',
				'icon'  => 'shop',
				'color' => '#17a16d',
				'features' => array(),
				'builtin'  => true,
				'protected'=> true, // (v1.13.2) حذف نمی‌شود — به ویژگی «فروشگاه اختصاصی» متصل است
				'enabled'  => 'yes',
				'plans' => array(
					'free30'    => array( 'label' => 'رایگان ۳۰ روزه', 'price' => 0, 'days' => 30, 'product_limit' => 20, 'enabled' => 'yes' ),
					'monthly'   => array( 'label' => 'ماهانه', 'price' => 120000, 'days' => 30, 'product_limit' => 150, 'enabled' => 'yes' ),
					'quarterly' => array( 'label' => 'فصلی (۳ ماهه)', 'price' => 306000, 'days' => 90, 'product_limit' => 0, 'enabled' => 'yes' ),
				),
			),
		);
	}

	/** آیکن‌های مجاز برای کارت بسته (SVG خطی، stroke=currentColor) */
	public static function icons() {
		$o = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
		$c = '</svg>';
		return array(
			'user'   => $o . '<circle cx="12" cy="8" r="4"/><path d="M4.5 21c1.4-3.6 4.3-5.2 7.5-5.2s6.1 1.6 7.5 5.2"/>' . $c,
			'shop'   => $o . '<path d="M3.5 9L5 4h14l1.5 5"/><path d="M5 11.5V19a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-7.5"/><path d="M9.5 20v-5h5v5"/>' . $c,
			'tag'    => $o . '<path d="M20.5 12.5L12.5 20.5a1.5 1.5 0 0 1-2.1 0L3.5 13.6a1.5 1.5 0 0 1 0-2.1L11.5 3.5H18a2.5 2.5 0 0 1 2.5 2.5v6.5z"/><circle cx="16" cy="8" r="1.4" fill="currentColor" stroke="none"/>' . $c,
			'zap'    => $o . '<path d="M13 2L4 14h6l-1 8 9-12h-6z"/>' . $c,
			'shield' => $o . '<path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/>' . $c,
			'star'   => $o . '<path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.1 5.9-.8z"/>' . $c,
			'truck'  => $o . '<rect x="2" y="7" width="12" height="10" rx="1.4"/><path d="M14 10.5h3.5L20 13.5V17h-6"/><circle cx="6.5" cy="18.2" r="1.6"/><circle cx="16.5" cy="18.2" r="1.6"/>' . $c,
			'gift'   => $o . '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>' . $c,
		);
	}

	public static function icon_html( $key ) {
		$i = self::icons();
		return isset( $i[ $key ] ) ? $i[ $key ] : $i['star'];
	}

	public static function maybe_seed_plans() {
		if ( false === get_option( self::OPTION_PLANS, false ) ) {
			add_option( self::OPTION_PLANS, self::default_plans() );
		}
	}

	public static function all_plans() {
		$stored = get_option( self::OPTION_PLANS, array() );
		if ( ! is_array( $stored ) || ! $stored ) {
			return self::default_plans();
		}
		// (v1.13.2) بک‌فیل متای کارت (آیکن/رنگ/ویژگی‌ها/فعال‌بودن) برای سایت‌هایی که آپشن قدیمی‌تر دارند
		$defaults = self::default_plans();
		foreach ( $stored as $type => &$group ) {
			$fallback = $defaults[ $type ] ?? array();
			$group['label']     = $group['label'] ?? ( $fallback['label'] ?? $type );
			$group['icon']      = $group['icon'] ?? ( $fallback['icon'] ?? 'star' );
			$group['color']     = $group['color'] ?? ( $fallback['color'] ?? '#17a16d' );
			$group['features']  = isset( $group['features'] ) && is_array( $group['features'] ) ? $group['features'] : ( $fallback['features'] ?? array() );
			$group['builtin']   = $group['builtin'] ?? ( $fallback['builtin'] ?? false );
			$group['protected'] = $group['protected'] ?? ( $fallback['protected'] ?? false );
			$group['enabled']   = $group['enabled'] ?? 'yes';
			$group['plans']     = isset( $group['plans'] ) && is_array( $group['plans'] ) ? $group['plans'] : array();
		}
		unset( $group );
		return $stored;
	}

	/** همه گروه‌های «بسته پیشنهادی» به‌جز فروشگاه اختصاصی (که رابط اختصاصی خودش را دارد) */
	public static function service_groups() {
		$all = self::all_plans();
		unset( $all['storefront'] );
		return $all;
	}

	public static function plans_for( $type ) {
		$all = self::all_plans();
		return isset( $all[ $type ]['plans'] ) ? (array) $all[ $type ]['plans'] : array();
	}

	public static function plan( $type, $key ) {
		$plans = self::plans_for( $type );
		return isset( $plans[ $key ] ) ? $plans[ $key ] : null;
	}

	/** ذخیره قیمت/مدت/فعال‌بودن پلن‌ها + متای کارت (نام/آیکن/رنگ/ویژگی‌ها/فعال‌بودن گروه) از صفحه تنظیمات مدیر */
	public static function save_plans_from_post( array $post ) {
		$all      = self::all_plans();
		$icon_ok  = array_keys( self::icons() );
		foreach ( $all as $type => &$group ) {
			// (v1.13.2) متای کارت — فقط برای گروه‌های غیر «فروشگاه اختصاصی» معنا دارد
			if ( 'storefront' !== $type ) {
				$gf = "grp_{$type}";
				if ( isset( $post[ $gf . '_label' ] ) ) {
					$group['label'] = sanitize_text_field( wp_unslash( $post[ $gf . '_label' ] ) ) ?: $group['label'];
				}
				if ( isset( $post[ $gf . '_icon' ] ) && in_array( wp_unslash( $post[ $gf . '_icon' ] ), $icon_ok, true ) ) {
					$group['icon'] = sanitize_key( wp_unslash( $post[ $gf . '_icon' ] ) );
				}
				if ( isset( $post[ $gf . '_color' ] ) ) {
					$group['color'] = sanitize_hex_color( wp_unslash( $post[ $gf . '_color' ] ) ) ?: $group['color'];
				}
				if ( isset( $post[ $gf . '_features' ] ) ) {
					$lines = preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $post[ $gf . '_features' ] ) );
					$group['features'] = array_values( array_filter( array_map( 'sanitize_text_field', $lines ) ) );
				}
				$group['enabled'] = ! empty( $post[ $gf . '_enabled' ] ) ? 'yes' : 'no';
			}
			foreach ( $group['plans'] as $key => &$plan ) {
				$field = "sub_{$type}_{$key}";
				if ( isset( $post[ $field . '_price' ] ) ) {
					$plan['price'] = (float) wc_format_decimal( wp_unslash( $post[ $field . '_price' ] ) );
				}
				if ( isset( $post[ $field . '_days' ] ) ) {
					$plan['days'] = max( 1, (int) $post[ $field . '_days' ] );
				}
				if ( isset( $post[ $field . '_label' ] ) ) {
					$plan['label'] = sanitize_text_field( wp_unslash( $post[ $field . '_label' ] ) ) ?: $plan['label'];
				}
				$plan['enabled'] = ! empty( $post[ $field . '_enabled' ] ) ? 'yes' : 'no';
			}
			unset( $plan );
		}
		unset( $group );
		update_option( self::OPTION_PLANS, $all );
	}

	/** (v1.13.2) ساخت یک «بسته پیشنهادی» کاملاً جدید — با یک نرخ/مدت اولیه */
	public static function add_group( $label, $icon, $color, array $features, $price, $days ) {
		$label = sanitize_text_field( $label );
		if ( '' === $label ) {
			return new WP_Error( 'dastyar_sub_label', 'نام بسته الزامی است.' );
		}
		$all  = self::all_plans();
		$slug = sanitize_key( remove_accents( $label ) );
		$slug = $slug ?: 'package';
		$type = $slug;
		$i    = 1;
		while ( isset( $all[ $type ] ) ) {
			$type = $slug . '-' . ( ++$i );
		}
		$icons = array_keys( self::icons() );
		$all[ $type ] = array(
			'label'     => $label,
			'icon'      => in_array( $icon, $icons, true ) ? $icon : 'star',
			'color'     => sanitize_hex_color( $color ) ?: '#17a16d',
			'features'  => array_values( array_filter( array_map( 'sanitize_text_field', $features ) ) ),
			'builtin'   => false,
			'protected' => false,
			'enabled'   => 'yes',
			'plans'     => array(
				'default' => array(
					'label'   => 'استاندارد',
					'price'   => max( 0, (float) $price ),
					'days'    => max( 1, (int) $days ),
					'enabled' => 'yes',
				),
			),
		);
		update_option( self::OPTION_PLANS, $all );
		return $type;
	}

	/** حذف یک بسته (گروه) — بسته‌های «protected» مثل فروشگاه اختصاصی حذف نمی‌شوند */
	public static function delete_group( $type ) {
		$all = self::all_plans();
		if ( ! isset( $all[ $type ] ) ) {
			return new WP_Error( 'dastyar_sub_notfound', 'بسته یافت نشد.' );
		}
		if ( ! empty( $all[ $type ]['protected'] ) ) {
			return new WP_Error( 'dastyar_sub_protected', 'این بسته قابل حذف نیست؛ می‌توانید آن را غیرفعال کنید.' );
		}
		unset( $all[ $type ] );
		update_option( self::OPTION_PLANS, $all );
		return true;
	}

	/** افزودن یک گزینه قیمت/مدت جدید (مثلاً «۱۲ ماهه») به یک بسته موجود */
	public static function add_tier( $type, $label, $price, $days ) {
		$all = self::all_plans();
		if ( ! isset( $all[ $type ] ) ) {
			return new WP_Error( 'dastyar_sub_notfound', 'بسته یافت نشد.' );
		}
		$label = sanitize_text_field( $label ) ?: ( max( 1, (int) $days ) . ' روزه' );
		$key   = sanitize_key( remove_accents( $label ) ) ?: 'tier';
		$i     = 1;
		$base  = $key;
		while ( isset( $all[ $type ]['plans'][ $key ] ) ) {
			$key = $base . '-' . ( ++$i );
		}
		$all[ $type ]['plans'][ $key ] = array(
			'label'   => $label,
			'price'   => max( 0, (float) $price ),
			'days'    => max( 1, (int) $days ),
			'enabled' => 'yes',
		);
		update_option( self::OPTION_PLANS, $all );
		return $key;
	}

	/** حذف یک گزینه قیمت/مدت از یک بسته */
	public static function delete_tier( $type, $key ) {
		$all = self::all_plans();
		if ( ! isset( $all[ $type ]['plans'][ $key ] ) ) {
			return new WP_Error( 'dastyar_sub_notfound', 'گزینه یافت نشد.' );
		}
		unset( $all[ $type ]['plans'][ $key ] );
		update_option( self::OPTION_PLANS, $all );
		return true;
	}

	/* ------------------------------------------------------------------
	 * فعال‌سازی / تمدید / وضعیت
	 * ---------------------------------------------------------------- */

	/** @return int|WP_Error شناسه اشتراک یا خطا */
	public static function activate( $user_id, $type, $plan_key ) {
		$plan = self::plan( $type, $plan_key );
		if ( ! $plan || 'yes' !== ( $plan['enabled'] ?? 'yes' ) ) {
			return new WP_Error( 'dastyar_sub_plan', 'پلن انتخابی معتبر نیست.' );
		}
		$price = (float) $plan['price'];
		if ( $price > 0 ) {
			$new_balance = Dastyar::instance()->wallet->debit( $user_id, $price, 0, 'فعال‌سازی اشتراک: ' . $plan['label'] );
			if ( false === $new_balance ) {
				return new WP_Error( 'dastyar_sub_wallet', 'موجودی کیف پول برای فعال‌سازی این پلن کافی نیست.' );
			}
		}
		global $wpdb;
		$days = max( 1, (int) $plan['days'] );
		$now  = current_time( 'mysql' );
		$exp  = date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + $days * DAY_IN_SECONDS );

		// یک اشتراک فعال از همین نوع، برای همین فروشنده باید غیرفعال شود (جایگزین می‌شود)
		$wpdb->update(
			$wpdb->prefix . 'dastyar_subscriptions',
			array( 'status' => 'replaced' ),
			array( 'user_id' => (int) $user_id, 'type' => $type, 'status' => 'active' ),
			array( '%s' ),
			array( '%d', '%s', '%s' )
		);

		$wpdb->insert(
			$wpdb->prefix . 'dastyar_subscriptions',
			array(
				'user_id'    => (int) $user_id,
				'type'       => $type,
				'plan_key'   => $plan_key,
				'price'      => $price,
				'started_at' => $now,
				'expires_at' => $exp,
				'status'     => 'active',
				'created_at' => $now,
			),
			array( '%d', '%s', '%s', '%f', '%s', '%s', '%s', '%s' )
		);
		$sub_id = (int) $wpdb->insert_id;
		do_action( 'dastyar_subscription_activated', $sub_id, $user_id, $type, $plan_key );
		return $sub_id;
	}

	/** تمدید یک اشتراک فعال/تازه‌منقضی با همان پلن قبلی — از تاریخ فعلی انقضا (یا امروز، هرکدام دیرتر) جمع می‌شود */
	public static function renew( $subscription_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dastyar_subscriptions WHERE id = %d", $subscription_id ) );
		if ( ! $row ) {
			return new WP_Error( 'dastyar_sub_notfound', 'اشتراک یافت نشد.' );
		}
		$plan = self::plan( $row->type, $row->plan_key );
		if ( ! $plan ) {
			return new WP_Error( 'dastyar_sub_plan', 'پلن این اشتراک دیگر موجود نیست.' );
		}
		$price = (float) $plan['price'];
		if ( $price > 0 ) {
			$new_balance = Dastyar::instance()->wallet->debit( (int) $row->user_id, $price, 0, 'تمدید اشتراک: ' . $plan['label'] );
			if ( false === $new_balance ) {
				return new WP_Error( 'dastyar_sub_wallet', 'موجودی کیف پول برای تمدید کافی نیست.' );
			}
		}
		$base = max( current_time( 'timestamp' ), strtotime( $row->expires_at ) );
		$exp  = date( 'Y-m-d H:i:s', $base + max( 1, (int) $plan['days'] ) * DAY_IN_SECONDS );
		$wpdb->update(
			$wpdb->prefix . 'dastyar_subscriptions',
			array( 'expires_at' => $exp, 'status' => 'active' ),
			array( 'id' => (int) $subscription_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		do_action( 'dastyar_subscription_renewed', (int) $subscription_id, (int) $row->user_id, $row->type );
		return true;
	}

	/** آخرین اشتراک فعال (و منقضی‌نشده) یک فروشنده از یک نوع خاص */
	public static function get_active( $user_id, $type ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}dastyar_subscriptions WHERE user_id = %d AND type = %s AND status = 'active' AND expires_at > %s ORDER BY id DESC LIMIT 1",
			(int) $user_id, $type, current_time( 'mysql' )
		) );
	}

	public static function is_active( $user_id, $type ) {
		return null !== self::get_active( $user_id, $type );
	}

	public static function history( $user_id, $type = '', $limit = 20 ) {
		global $wpdb;
		if ( $type ) {
			return $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}dastyar_subscriptions WHERE user_id = %d AND type = %s ORDER BY id DESC LIMIT %d",
				(int) $user_id, $type, (int) $limit
			) );
		}
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}dastyar_subscriptions WHERE user_id = %d ORDER BY id DESC LIMIT %d",
			(int) $user_id, (int) $limit
		) );
	}

	/* ------------------------------------------------------------------
	 * کرون روزانه — یادآوری ۳ روز مانده + انقضای رسمی
	 * ---------------------------------------------------------------- */

	public static function run_daily() {
		global $wpdb;
		$now = current_time( 'mysql' );

		// یادآوری ۳ روز قبل از انقضا (یک‌بار، با فلگ روی رکورد)
		$soon = date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 3 * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}dastyar_subscriptions WHERE status = 'active' AND expires_at <= %s AND expires_at > %s AND reminded_at IS NULL",
			$soon, $now
		) );
		foreach ( $rows as $row ) {
			$wpdb->update(
				$wpdb->prefix . 'dastyar_subscriptions',
				array( 'reminded_at' => $now ),
				array( 'id' => (int) $row->id ),
				array( '%s' ),
				array( '%d' )
			);
			do_action( 'dastyar_subscription_expiring_soon', $row );
			if ( class_exists( 'Dastyar_Sms' ) && Dastyar_Sms::ready() ) {
				$user = get_userdata( (int) $row->user_id );
				$phone = $user ? Dastyar_Sms::normalize_local( (string) get_user_meta( $user->ID, 'billing_phone', true ) ) : '';
				if ( $phone && '' !== trim( (string) Dastyar_Sms::get( 'pattern_sub_expiry', '' ) ) ) {
					Dastyar_Sms::send_pattern( $phone, (string) Dastyar_Sms::get( 'pattern_sub_expiry', '' ), array( 'days' => 3 ), (string) Dastyar_Sms::get( 'vars_sub_expiry', 'days=%days%' ) );
				}
			}
		}

		// انقضای رسمی
		$expired = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}dastyar_subscriptions WHERE status = 'active' AND expires_at <= %s",
			$now
		) );
		foreach ( $expired as $row ) {
			$wpdb->update(
				$wpdb->prefix . 'dastyar_subscriptions',
				array( 'status' => 'expired' ),
				array( 'id' => (int) $row->id ),
				array( '%s' ),
				array( '%d' )
			);
			do_action( 'dastyar_subscription_expired', $row );
		}
	}
}
