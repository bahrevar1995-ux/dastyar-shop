<?php
/**
 * Dastyar_Virtual_Warehouse — «انبار مجازی» (v1.13.0)
 *
 * فروشنده از قبل تعدادی از یک محصول را با قیمت تامینِ همان روز می‌خرد (از کیف پولش کسر می‌شود)
 * و قیمت واحد برایش قفل می‌شود. وقتی سفارشی از سایت خودش برای همان محصول ثبت شود، به‌جای کسر
 * دوباره از کیف پول با نرخ روز، ابتدا از همین موجودی رزروشده مصرف می‌شود.
 *
 * محل اتصال: Dastyar_Order_Import::create() — به‌جای supplier_price() خام، از
 * self::cost_for_order_item() استفاده می‌کند که اول موجودی رزروشده را مصرف می‌کند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Virtual_Warehouse {

	/** (v1.13.2) دکمه «افزودن به انبار اختصاصی» در صفحه محصول — تا فروشنده مجبور به وارد کردن شناسه محصول نباشد */
	public function __construct() {
		add_action( 'woocommerce_single_product_summary', array( $this, 'product_button' ), 35 );
	}

	/** بخش «انبار مجازی» برای این فروشنده فعال است؟ (سوییچ پیشخوان ← دستیار شاپ ← پنل فروشنده) */
	public static function feature_enabled() {
		return ! class_exists( 'Dastyar_Panel_Settings' ) || Dastyar_Panel_Settings::yes( 'sec_warehouse' );
	}

	/** دکمه + پنجرهٔ «افزودن به انبار اختصاصی» زیر دکمه افزودن‌به‌سبد — فقط برای فروشنده‌های واردشده */
	public function product_button() {
		$uid = get_current_user_id();
		if ( ! $uid || ! class_exists( 'Dastyar' ) || ! Dastyar::instance()->vendors->is_vendor( $uid ) || ! self::feature_enabled() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$pid  = $product->get_id();
		$unit = Dastyar_Product_Export::supplier_price( $product, $uid );
		printf(
			'<p class="dastyar-wh-addbtn"><button type="button" class="dhm-btn dhm-btn-ghost" data-dastyar-wh-open="%1$d">%2$s افزودن به انبار اختصاصی</button></p>',
			(int) $pid,
			'<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;margin-inline-end:4px"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>'
		);
		?>
		<div class="dastyar-wh-modal" id="dastyar-wh-modal-<?php echo (int) $pid; ?>" style="display:none">
			<div class="dastyar-wh-modal-box">
				<button type="button" class="dastyar-wh-close" data-dastyar-wh-close>×</button>
				<h3>افزودن «<?php echo esc_html( $product->get_name() ); ?>» به انبار اختصاصی</h3>
				<p class="dastyar-wh-hint">با خرید از الان، قیمت تامین امروز (<?php echo wp_kses_post( wc_price( $unit ) ); ?> واحد) برای این تعداد قفل می‌شود و از کیف پول شما کسر می‌گردد؛ سفارش‌های بعدی همین محصول از این موجودی و با همین قیمت پرداخت می‌شوند.</p>
				<form method="post">
					<?php wp_nonce_field( 'dastyar_warehouse_reserve' ); ?>
					<input type="hidden" name="dastyar_action" value="warehouse_reserve">
					<input type="hidden" name="product_id" value="<?php echo (int) $pid; ?>">
					<p><label>تعداد<br><input type="number" name="qty" min="1" value="10" required style="width:110px"></label></p>
					<p><button type="submit" class="dhm-btn dhm-btn-primary">پرداخت و افزودن به انبار</button></p>
				</form>
			</div>
		</div>
		<style>
			.dastyar-wh-modal{position:fixed;inset:0;background:rgba(20,22,40,.55);z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px}
			.dastyar-wh-modal-box{background:#fff;border-radius:14px;padding:22px;max-width:380px;width:100%;position:relative}
			.dastyar-wh-modal-box h3{margin:0 0 10px;font-size:15px}
			.dastyar-wh-hint{font-size:12.5px;color:#6b6e84;line-height:1.9;margin-bottom:14px}
			.dastyar-wh-close{position:absolute;top:10px;left:10px;background:none;border:0;font-size:22px;line-height:1;cursor:pointer;color:#8a8d9d}
			html.dhm-dark .dastyar-wh-modal-box{background:#1b1e3c;color:#e7e9f5}
			html.dhm-dark .dastyar-wh-hint{color:#a7abc9}
		</style>
		<script>
		document.addEventListener('click', function(e){
			var open = e.target.closest && e.target.closest('[data-dastyar-wh-open]');
			if (open) {
				var m = document.getElementById('dastyar-wh-modal-' + open.getAttribute('data-dastyar-wh-open'));
				if (m) { m.style.display = 'flex'; }
			}
			if (e.target.closest && e.target.closest('[data-dastyar-wh-close]')) {
				var box = e.target.closest('.dastyar-wh-modal');
				if (box) { box.style.display = 'none'; }
			}
			if (e.target.classList && e.target.classList.contains('dastyar-wh-modal')) {
				e.target.style.display = 'none';
			}
		});
		</script>
		<?php
	}

	/**
	 * رزرو (پیش‌خرید) تعداد مشخصی از یک محصول برای یک فروشنده، با قیمت تامینِ لحظه خرید.
	 * از موجودی واقعی محصول هم (در صورت مدیریت موجودی) کم می‌شود تا فروشنده‌های دیگر همان واحدها
	 * را دوباره رزرو نکنند.
	 *
	 * @return int|WP_Error شناسه رکورد رزرو یا خطا
	 */
	public static function reserve( $vendor_id, $product_id, $qty ) {
		$qty = max( 1, (int) $qty );
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'dastyar_wh_product', 'محصول یافت نشد.' );
		}
		if ( $product->get_manage_stock() ) {
			$avail = (int) $product->get_stock_quantity();
			if ( $avail < $qty ) {
				return new WP_Error( 'dastyar_wh_stock', 'موجودی واقعی مرکز برای این تعداد کافی نیست (موجودی فعلی: ' . $avail . ').' );
			}
		}

		$unit  = Dastyar_Product_Export::supplier_price( $product, $vendor_id );
		$total = $unit * $qty;
		if ( $total <= 0 ) {
			return new WP_Error( 'dastyar_wh_price', 'قیمت تامین این محصول نامعتبر است.' );
		}

		$new_balance = Dastyar::instance()->wallet->debit( $vendor_id, $total, 0, 'خرید انبار مجازی: ' . $product->get_name() . ' × ' . $qty );
		if ( false === $new_balance ) {
			return new WP_Error( 'dastyar_wh_wallet', 'موجودی کیف پول کافی نیست (مبلغ لازم: ' . wc_format_decimal( $total, 0 ) . ').' );
		}

		if ( $product->get_manage_stock() ) {
			wc_update_product_stock( $product, $qty, 'decrease' );
		}

		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'dastyar_vendor_stock',
			array(
				'vendor_id'     => (int) $vendor_id,
				'product_id'    => (int) $product_id,
				'qty_total'     => $qty,
				'qty_remaining' => $qty,
				'unit_price'    => $unit,
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%f', '%s' )
		);
		do_action( 'dastyar_warehouse_reserved', $vendor_id, $product_id, $qty, $unit );
		return (int) $wpdb->insert_id;
	}

	/** ردیف‌های رزرو یک فروشنده برای یک محصول، قدیمی‌ترین اول (FIFO) */
	protected static function rows_for( $vendor_id, $product_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}dastyar_vendor_stock WHERE vendor_id=%d AND product_id=%d AND qty_remaining > 0 ORDER BY id ASC",
			(int) $vendor_id, (int) $product_id
		) );
	}

	/** همه ردیف‌های انبار مجازی یک فروشنده (برای داشبورد) */
	public static function all_for_vendor( $vendor_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}dastyar_vendor_stock WHERE vendor_id=%d ORDER BY id DESC",
			(int) $vendor_id
		) );
	}

	/**
	 * هزینهٔ یک قلم سفارش برای فروشنده: ابتدا از موجودی رزروشده (قیمت قفل‌شده) مصرف می‌کند،
	 * باقیِ تعداد را با قیمت زنده تامین (supplier_price) حساب می‌کند. کسر کیف پول اینجا انجام
	 * نمی‌شود — فقط هزینه محاسبه و موجودی رزرو مصرف می‌شود؛ کسر واقعی هنوز طبق روال قبلی توسط
	 * Dastyar_Wallet::maybe_pay_order() روی کل سفارش انجام می‌شود.
	 *
	 * @return float هزینه کل برای $qty عدد
	 */
	public static function cost_for_order_item( $vendor_id, $product, $qty ) {
		$qty       = max( 1, (int) $qty );
		$remaining = $qty;
		$total     = 0.0;
		global $wpdb;

		foreach ( self::rows_for( $vendor_id, $product->get_id() ) as $row ) {
			if ( $remaining <= 0 ) {
				break;
			}
			$take = min( $remaining, (int) $row->qty_remaining );
			if ( $take <= 0 ) {
				continue;
			}
			$total += $take * (float) $row->unit_price;
			$new_remaining = (int) $row->qty_remaining - $take;
			$wpdb->update(
				$wpdb->prefix . 'dastyar_vendor_stock',
				array( 'qty_remaining' => $new_remaining ),
				array( 'id' => (int) $row->id ),
				array( '%d' ),
				array( '%d' )
			);
			$remaining -= $take;
			do_action( 'dastyar_warehouse_consumed', $vendor_id, $product->get_id(), $take, $row->unit_price );
		}

		if ( $remaining > 0 ) {
			$total += $remaining * Dastyar_Product_Export::supplier_price( $product, $vendor_id );
		}

		return $total;
	}

	/** آمار خلاصه برای داشبورد فروشنده */
	public static function summary( $vendor_id ) {
		$rows      = self::all_for_vendor( $vendor_id );
		$total_qty = 0;
		$total_val = 0.0;
		foreach ( $rows as $row ) {
			$total_qty += (int) $row->qty_remaining;
			$total_val += (int) $row->qty_remaining * (float) $row->unit_price;
		}
		return array( 'rows' => $rows, 'total_qty' => $total_qty, 'total_value' => $total_val );
	}
}
