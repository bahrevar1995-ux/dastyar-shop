<?php
/**
 * Dastyar_Price_Automation — «اتوماسیون قیمت» (v1.12.4)
 *
 * قیمت‌گذاری محصولات بر اساس نرخ روز «درهم امارات» (AED):
 * برای هر محصول/وارییشنی که «اتوماسیون قیمت» روی آن فعال و «قیمت به درهم» ثبت شده باشد،
 * «قیمت خرید» (و قیمت نمایشی سایت مرکز) از فرمول زیر محاسبه و به‌روز می‌شود:
 *
 *     قیمت (تومان) = قیمت به درهم × نرخ روز درهم (تومان)
 *
 * مثال کاربر: قیمت محصول ۱۰ درهم — با تغییر نرخ از ۵۰ تومان به ۶۰ تومان،
 * قیمت محصول در سایت مرکز از ۵۰۰ تومان به ۶۰۰ تومان تغییر می‌کند.
 *
 * (v1.13.22) این عدد از این پس «قیمت خرید» (بهای تمام‌شده) در نظر گرفته می‌شود، نه
 * قیمت نهایی فروشنده — «قیمت تامین» واقعی هر فروشنده از همین قیمت + «فرمول
 * قیمت‌گذاری» او (Dastyar_Pricing_Formulas) محاسبه می‌شود.
 *
 * دو لایه:
 *  - apply_to_product()  → محاسبه و نوشتن فوری روی یک محصول/وارییشن مشخص (هنگام ذخیره محصول یا بازمحاسبه دستی).
 *  - recalc_all()        → لوپ روی همه محصولات/وارییشن‌های دارای «اتوماسیون قیمت»، هنگام تغییر نرخ روز درهم.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Price_Automation {

	const META_ENABLED = '_dastyar_price_automation';
	const META_AED     = '_dastyar_price_aed';

	/**
	 * نرخ روز درهم امارات (تومان) — تنظیم‌شده در صفحه «وضعیت» → «اتوماسیون قیمت».
	 */
	public static function rate() {
		return (float) get_option( 'dastyar_aed_rate', 0 );
	}

	/**
	 * (v1.16.0) محصول تامین‌کننده؟ — قیمت این محصولات همیشه «تومانی» است (تامین‌کننده تومان می‌دهد و
	 * مرکز درصد اضافه می‌کند)؛ اتوماسیون درهمی فقط برای محصولات مستقلِ مرکز است.
	 */
	public static function is_supplier_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		$id = $product->get_id();
		if ( $product->is_type( 'variation' ) ) {
			$id = $product->get_parent_id();
		}
		return $id && (int) get_post_meta( $id, '_dsupp_supplier_id', true ) > 0;
	}

	/**
	 * محاسبه قیمت تومانی از روی «قیمت به درهم» یک محصول/وارییشن مشخص، بدون نیاز به نرخ سراسری
	 * (برای مواردی که نرخ به‌صورت آرگومان جداگانه در دسترس است — مثلاً پیش‌نمایش لحظه‌ای).
	 */
	public static function compute_price( $aed_price, $rate = null ) {
		$rate = null === $rate ? self::rate() : (float) $rate;
		$aed_price = (float) $aed_price;
		if ( $aed_price <= 0 || $rate <= 0 ) {
			return 0.0;
		}
		return round( $aed_price * $rate );
	}

	/**
	 * محاسبه و نوشتن قیمت روی یک محصول یا وارییشن مشخص (WC_Product|WC_Product_Variation)،
	 * بر اساس متای «قیمت به درهم» ثبت‌شده روی همان آیتم + نرخ روز سراسری.
	 * قیمت روی «قیمت تامین‌کننده» (فیلد اختصاصی دستیار) و همچنین قیمت اصلی/نمایشی محصول
	 * در سایت مرکز نوشته می‌شود تا هم صورتحساب فروشنده و هم قیمت نمایشی مرکز هم‌زمان به‌روز بمانند.
	 *
	 * @param WC_Product $product
	 * @return bool true اگر قیمتی محاسبه و نوشته شد.
	 */
	public static function apply_to_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		if ( self::is_supplier_product( $product ) ) {
			return false; // (v1.16.0) محصول تامین‌کننده: تومانی، نه درهمی
		}

		$aed = $product->get_meta( self::META_AED, true );
		if ( '' === $aed || null === $aed ) {
			return false;
		}

		$price = self::compute_price( $aed );
		if ( $price <= 0 ) {
			return false;
		}

		// قیمت تامین‌کننده (اعلامی به فروشندگان) — همیشه از فرمول محاسبه می‌شود.
		$product->update_meta_data( '_dastyar_supplier_price', wc_format_decimal( $price ) );

		// قیمت نمایشی/فروش محصول در سایت مرکز — طبق درخواست کاربر باید هم‌زمان تغییر کند.
		$product->set_regular_price( (string) $price );
		if ( '' === $product->get_sale_price( 'edit' ) ) {
			$product->set_price( (string) $price );
		}

		$product->save();

		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product->get_id() );
		}

		return true;
	}

	/**
	 * بازمحاسبه همه محصولات ساده + وارییشن‌هایی که «اتوماسیون قیمت» روی آن‌ها فعال است.
	 * فراخوانی‌شده بلافاصله پس از ذخیره نرخ روز درهم در تنظیمات دستیار.
	 *
	 * @return int تعداد آیتم‌های به‌روزشده.
	 */
	public static function recalc_all() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}

		if ( self::rate() <= 0 ) {
			return 0;
		}

		$updated = 0;

		// محصولات ساده/متغیر با اتوماسیون فعال روی خودشان
		$product_ids = get_posts( array(
			'post_type'      => array( 'product', 'product_variation' ),
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => self::META_ENABLED,
					'value' => 'yes',
				),
			),
		) );

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}
			if ( self::apply_to_product( $product ) ) {
				++$updated;
			}
		}

		return $updated;
	}
}
