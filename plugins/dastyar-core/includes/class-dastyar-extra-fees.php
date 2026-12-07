<?php
/**
 * (v1.13.16) هزینه‌های اضافهٔ سفارش — مثل «هزینه بسته‌بندی».
 *
 * برخلاف هزینهٔ حمل، این هزینه‌ها به‌طور یکسان و مستقل از روش ارسال (حتی
 * سفارش‌های «پس‌کرایه») روی هر سفارشی که وارد سایت مرکز می‌شود اعمال و از
 * کیف پول فروشنده کسر می‌شوند. تعریف‌شان در «دستیار شاپ ← وضعیت و تنظیمات»
 * توسط مدیر مرکز انجام می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Extra_Fees {

	const OPTION = 'dastyar_extra_fees';

	/** همهٔ ردیف‌های تعریف‌شده (فعال و غیرفعال) — برای نمایش در فرم تنظیمات */
	public static function all() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * فقط ردیف‌های فعال با مبلغ مثبت — همان‌هایی که باید روی هر سفارش اعمال شوند.
	 * @return array<int, array{label:string, amount:float}>
	 */
	public static function active() {
		$out = array();
		foreach ( self::all() as $row ) {
			$amount = (float) ( $row['amount'] ?? 0 );
			if ( ! empty( $row['active'] ) && $amount > 0 ) {
				$out[] = array(
					'label'  => (string) ( $row['label'] ?? 'هزینه اضافه' ),
					'amount' => $amount,
				);
			}
		}
		return $out;
	}

	/** افزودن همهٔ هزینه‌های فعال به‌عنوان آیتم «Fee» روی یک سفارش — خروجی: جمع مبلغ افزوده‌شده */
	public static function apply_to_order( WC_Order $order ) {
		$total = 0.0;
		foreach ( self::active() as $fee ) {
			$item = new WC_Order_Item_Fee();
			$item->set_name( $fee['label'] );
			$item->set_total( $fee['amount'] );
			$item->save();
			$order->add_item( $item );
			$total += $fee['amount'];
		}
		return $total;
	}
}
