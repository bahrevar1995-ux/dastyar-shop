<?php
/**
 * ساخت Order استاندارد WooCommerce از سفارش ارسالی سایت فروشنده.
 *
 * - سفارش با وضعیت «در انتظار پرداخت» (pending) ساخته می‌شود.
 * - قیمت اقلام = قیمت تامین‌کننده (مبلغی که فروشنده بدهکار است).
 * - هزینه حمل = طبق تعرفه WooCommerce سایت مرکزی (مناطق حمل‌ونقل) محاسبه می‌شود.
 * - مبلغ نهایی صورتحساب/کسر کیف پول = جمع کالاها + هزینه حمل مرکزی + هزینه‌های اضافه.
 * - تفکیک کالا/حمل/هزینه‌های اضافه در متا ثبت و در پنل نمایش داده می‌شود.
 * - (v1.13.16) هزینه‌های اضافه (مثل بسته‌بندی) از «دستیار شاپ ← وضعیت و تنظیمات»
 *   تعریف می‌شوند و مستقل از روش ارسال — حتی روی سفارش‌های پس‌کرایه — اعمال می‌شوند.
 *
 * (v1.13.15) — استثنای روش‌های «پس‌کرایه»: فروشنده در تنظیمات کانکتور خودش
 * می‌تواند instance_id هر روش ارسال دلخواه را «پس‌کرایه» علامت بزند (یعنی
 * هزینهٔ آن را خودِ مشتری موقع تحویل به مأمور پست/باربری می‌پردازد، نه از
 * طریق سایت فروشنده). وقتی چنین سفارشی sync می‌شود، مرکز دیگر هزینهٔ حمل را
 * از روی مناطق ارسال خودش بازمحاسبه و از کیف پول فروشنده کسر نمی‌کند.
 * عمداً این تشخیص بر اساس صفر بودن هزینهٔ ارسال نیست — چون یک روش با هزینهٔ
 * صفر می‌تواند کمپین «ارسال رایگان» موقت فروشنده هم باشد که در آن فروشنده
 * هنوز هزینهٔ واقعی حمل را به مرکز بدهکار است؛ فقط روش‌هایی که فروشنده صریحاً
 * پرچم پس‌کرایه‌شان را زده، از کسر کیف پول معاف می‌شوند. در غیر این صورت
 * (پیش‌پرداخت یا کمپین رایگان)، مرکز طبق قبل هزینهٔ واقعی را از روی مناطق
 * ارسال خودش محاسبه و کسر می‌کند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Order_Import {

	/**
	 * @param array $data      payload ارسالی Connector
	 * @param int   $vendor_id شناسه کاربر فروشنده در سایت مرکزی
	 * @return array|WP_Error
	 */
	public static function create( array $data, $vendor_id ) {
		$remote_id = (int) ( $data['remote_order_id'] ?? 0 );
		if ( ! $remote_id ) {
			return new WP_Error( 'dastyar_bad_payload', 'remote_order_id الزامی است.', array( 'status' => 400 ) );
		}
		if ( empty( $data['items'] ) || ! is_array( $data['items'] ) ) {
			return new WP_Error( 'dastyar_bad_payload', 'اقلام سفارش ارسال نشده است.', array( 'status' => 400 ) );
		}

		$remote_site = esc_url_raw( (string) ( $data['remote_site'] ?? Dastyar::instance()->vendors->site_url( $vendor_id ) ) );
		$ref         = $vendor_id . ':' . $remote_site . ':' . $remote_id;

		// Idempotency: جلوگیری از ثبت تکراری سفارش
		$existing = wc_get_orders( array(
			'meta_key'   => '_dastyar_remote_ref',
			'meta_value' => $ref,
			'limit'      => 1,
			'return'     => 'ids',
		) );
		if ( $existing ) {
			$order = wc_get_order( $existing[0] );
			return self::response( $order, true );
		}

		// v1.14.0 — توقف موقت: سفارش «جدید» پس از لحظه توقف پذیرفته نمی‌شود (سفارش‌های پیش از توقف ادامه دارند)
		$paused = Dastyar_Pause::guard_order( $data );
		if ( is_wp_error( $paused ) ) {
			return $paused;
		}

		// (v1.15.0) محصول تامین‌کننده‌ای که همکاری‌اش تعلیق/قطع شده سفارش جدید نمی‌پذیرد — پیش از ساخت سفارش بررسی می‌شود
		// تا سفارش ناقص/خالی روی مرکز ساخته نشود و فروشنده پیام شفاف بگیرد.
		$blocked = array();
		foreach ( $data['items'] as $chk ) {
			$chk_id = (int) ( $chk['variation_id'] ?? 0 ) ? (int) $chk['variation_id'] : (int) ( $chk['product_id'] ?? 0 );
			$chk_p  = $chk_id ? wc_get_product( $chk_id ) : null;
			if ( $chk_p && apply_filters( 'dastyar_order_item_blocked', false, $chk_p, $vendor_id ) ) {
				$blocked[] = $chk_p->get_name();
			}
		}
		// (v1.24.0) آخرین خط دفاع: سفارش اقلامِ «ناموجود» در مرکز پذیرفته نمی‌شود (سایت فروشنده ممکن است سینک نبوده باشد).
		// خاموش‌کردن: update_option('dastyar_reject_oos','no')
		if ( 'no' !== get_option( 'dastyar_reject_oos', 'yes' ) ) {
			foreach ( $data['items'] as $chk ) {
				$chk_id = (int) ( $chk['variation_id'] ?? 0 ) ? (int) $chk['variation_id'] : (int) ( $chk['product_id'] ?? 0 );
				$chk_p  = $chk_id ? wc_get_product( $chk_id ) : null;
				if ( ! $chk_p ) {
					continue;
				}
				$want = max( 1, (int) ( $chk['quantity'] ?? 1 ) );
				$oos  = 'outofstock' === (string) $chk_p->get_stock_status();
				if ( ! $oos && $chk_p->get_manage_stock() && null !== $chk_p->get_stock_quantity()
					&& (int) $chk_p->get_stock_quantity() < $want && ! $chk_p->backorders_allowed() ) {
					$oos = true;
				}
				if ( $oos ) {
					$blocked[] = $chk_p->get_name() . ' (ناموجود)';
				}
			}
		}
		if ( $blocked ) {
			return new WP_Error(
				'dastyar_item_unavailable',
				'این محصولات در حال حاضر قابل سفارش نیستند: ' . implode( '، ', array_unique( $blocked ) ),
				array( 'status' => 409 )
			);
		}

		$order = wc_create_order( array(
			'customer_id' => $vendor_id,
			'created_via' => 'dastyar-api',
		) );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		// آدرس مشتری نهایی (مشتری سایت فروشنده)
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$address = isset( $data[ $type ] ) && is_array( $data[ $type ] ) ? $data[ $type ] : array();
			$order->set_address( self::clean_address( $address ), $type );
		}

		// اقلام — بر اساس Product/Variation مرکزی با قیمت تامین‌کننده
		$missing    = array();
		$goods_cost = 0.0;
		$contents   = array(); // برای محاسبه حمل زون‌محور
		foreach ( $data['items'] as $item ) {
			$pid = (int) ( $item['product_id'] ?? 0 );
			$vid = (int) ( $item['variation_id'] ?? 0 );
			$qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );

			$product = $vid ? wc_get_product( $vid ) : wc_get_product( $pid );
			if ( ! $product ) {
				$missing[] = $vid ? $vid : $pid;
				continue;
			}

			// (v1.13.0) «انبار مجازی» — اگر فروشنده از قبل موجودی رزروشده دارد، اول از همان با
			// قیمت قفل‌شده مصرف می‌شود؛ فقط مازاد آن با قیمت زنده تامین حساب می‌شود.
			if ( class_exists( 'Dastyar_Virtual_Warehouse' ) ) {
				$line_cost = Dastyar_Virtual_Warehouse::cost_for_order_item( $vendor_id, $product, $qty );
			} else {
				$line_cost = Dastyar_Product_Export::supplier_price( $product, $vendor_id ) * $qty;
			}
			$unit        = $qty > 0 ? $line_cost / $qty : 0;
			$goods_cost += $line_cost;
			$contents[]  = array( 'data' => $product, 'quantity' => $qty );

			$order_item = new WC_Order_Item_Product();
			$order_item->set_product( $product );
			// (v1.13.24) تنوع محصول متغیر (مثل رنگ/سایز) روی قلم سفارش ثبت شود تا در جزئیات سفارش، برچسب آدرس،
			// صورتحساب و پنل انبار/عملیات به‌صورت «رنگ: قرمز» دیده شود (set_product به‌تنهایی این متاها را نمی‌نویسد).
			if ( $product instanceof WC_Product_Variation ) {
				$var_meta = array();
				foreach ( $product->get_variation_attributes() as $akey => $aval ) {
					if ( '' !== (string) $aval ) {
						$var_meta[ $akey ] = $aval;
					}
				}
				if ( $var_meta ) {
					$order_item->set_variation( $var_meta );
				}
			}
			$order_item->set_quantity( $qty );
			$order_item->set_subtotal( $unit * $qty );
			$order_item->set_total( $unit * $qty );
			if ( isset( $item['price'] ) ) {
				$order_item->add_meta_data( '_dastyar_vendor_sale_price', (float) $item['price'], true );
			}
			$order->add_item( $order_item );
		}

		if ( $missing ) {
			$order->add_order_note( 'اقلامی در سایت مرکزی یافت نشدند: ' . implode( ', ', $missing ) );
		}

		// --- هزینه حمل ---
		$destination_address = $order->get_address( 'shipping' );
		if ( '' === trim( (string) $destination_address['address_1'] ) ) {
			$destination_address = $order->get_address( 'billing' );
		}

		$vendor_lines = ! empty( $data['shipping_lines'] ) && is_array( $data['shipping_lines'] ) ? $data['shipping_lines'] : array();

		// (v1.13.18) اطلاعات روش ارسال برای نمایش در برچسب آدرس و جزئیات سفارش —
		// مستقل از منطق کسر کیف پول؛ فقط برای اطلاع‌رسانی به فروشنده/انباردار/پیک.
		$carrier_label   = '';

		{ // v1.33.0 — گزینهٔ «پس‌کرایه» حذف شد؛ هزینهٔ حمل همیشه طبق تعرفهٔ مرکز محاسبه می‌شود
			// --- هزینه حمل طبق تنظیمات WooCommerce مرکز (Shipping Zones) ---
			$ship_calc = self::central_shipping( $destination_address, $contents, $goods_cost );

			if ( null !== $ship_calc ) {
				$carrier_label = $ship_calc['title'];
				$ship = new WC_Order_Item_Shipping();
				$ship->set_method_title( $ship_calc['title'] );
				$ship->set_total( $ship_calc['cost'] );
				$ship->save();
				$order->add_item( $ship );
			} elseif ( $vendor_lines ) {
				// Fallback: اگر هیچ روش حمل مرکزی با مقصد مچ نشد، از اطلاعات ارسالی فروشنده استفاده می‌شود (رفتار قبلی)
				$titles = array();
				foreach ( $vendor_lines as $line ) {
					$title    = sanitize_text_field( (string) ( $line['method_title'] ?? 'ارسال' ) );
					$titles[] = $title;
					$ship     = new WC_Order_Item_Shipping();
					$ship->set_method_title( $title );
					$ship->set_total( (float) ( $line['total'] ?? 0 ) );
					$ship->save();
					$order->add_item( $ship );
				}
				$carrier_label = implode( '، ', array_filter( $titles ) );
				$order->add_order_note( 'هیچ روش حمل‌ونقل مرکزی با مقصد مچ نشد؛ هزینه حمل از سفارش فروشنده استفاده شد.' );
			}
		}

		// (v1.13.16) هزینه‌های اضافهٔ سفارش (مثل بسته‌بندی) — مستقل از روش ارسال،
		// حتی روی سفارش‌های «پس‌کرایه» بالا هم اعمال می‌شود.
		$extra_fees_total = class_exists( 'Dastyar_Extra_Fees' ) ? Dastyar_Extra_Fees::apply_to_order( $order ) : 0.0;

		if ( ! empty( $data['customer_note'] ) ) {
			$order->set_customer_note( sanitize_textarea_field( (string) $data['customer_note'] ) );
		}
		if ( ! empty( $data['currency'] ) ) {
			$order->set_currency( sanitize_text_field( (string) $data['currency'] ) );
		}

		$order->update_meta_data( '_dastyar_vendor_id', $vendor_id );
		$order->update_meta_data( '_dastyar_remote_ref', $ref );
		$order->update_meta_data( '_dastyar_remote_site', $remote_site );
		$order->update_meta_data( '_dastyar_remote_order_id', $remote_id );
		$order->update_meta_data( '_dastyar_remote_order_number', sanitize_text_field( (string) ( $data['remote_order_number'] ?? $remote_id ) ) );

		$order->calculate_totals();

		// تفکیک مبالغ برای نمایش در صورتحساب/کیف پول/لیبل
		$order->update_meta_data( '_dastyar_goods_total', $goods_cost );
		$order->update_meta_data( '_dastyar_shipping_total', (float) $order->get_shipping_total() );
		$order->update_meta_data( '_dastyar_extra_fees_total', $extra_fees_total );
		// (v1.13.18) روش ارسال — برای نمایش در برچسب آدرس و جزئیات سفارش
		$order->update_meta_data( '_dastyar_shipping_carrier_label', $carrier_label );

		$order->set_status( 'pending', 'سفارش از طریق دستیار ثبت شد.' );
		$order->save();

		// پرداخت از کیف پول در صورت موجودی کافی (مبلغ = کالا + حمل مرکزی)
		Dastyar::instance()->wallet->maybe_pay_order( $order, $vendor_id );

		do_action( 'dastyar_central_order_created', $order->get_id(), $vendor_id, $data );

		return self::response( $order, false );
	}

	/**
	 * محاسبه هزینه حمل از روی مناطق حمل‌ونقل WooCommerce مرکز.
	 *
	 * @return array{title:string,cost:float}|null  null یعنی هیچ روشی مچ نشد
	 */
	public static function central_shipping( array $address, array $contents, $goods_cost ) {
		if ( empty( $contents ) ) {
			return null;
		}

		$package = array(
			'destination' => array(
				'country'   => (string) ( $address['country'] ?? '' ),
				'state'     => (string) ( $address['state'] ?? '' ),
				'postcode'  => (string) ( $address['postcode'] ?? '' ),
				'city'      => (string) ( $address['city'] ?? '' ),
				'address'   => (string) ( $address['address_1'] ?? '' ),
				'address_1' => (string) ( $address['address_1'] ?? '' ),
				'address_2' => (string) ( $address['address_2'] ?? '' ),
			),
			'contents'        => $contents,
			'contents_cost'   => (float) $goods_cost,
			'applied_coupons' => array(),
			'user'            => array( 'ID' => 0 ),
			'cart_subtotal'   => (float) $goods_cost,
		);

		$zone = WC_Shipping_Zones::get_zone_matching_package( $package );
		if ( ! $zone ) {
			return null;
		}

		$rates = array();
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			foreach ( (array) $method->get_rates_for_package( $package ) as $rate_id => $rate ) {
				$rates[ $rate_id ] = $rate;
			}
		}
		$rates = apply_filters( 'dastyar_shipping_rates', $rates, $package );
		if ( ! $rates ) {
			return null;
		}

		// پیش‌فرض: ارزان‌ترین روش (قابل تغییر با فیلتر dastyar_pick_shipping_rate)
		uasort( $rates, function ( $a, $b ) {
			return (float) $a->get_cost() <=> (float) $b->get_cost();
		} );
		$rate = apply_filters( 'dastyar_pick_shipping_rate', reset( $rates ), $rates, $package );
		if ( ! $rate || ! $rate instanceof WC_Shipping_Rate ) {
			return null;
		}

		return array(
			'title' => $rate->get_label() ?: 'حمل و نقل',
			'cost'  => (float) $rate->get_cost(),
		);
	}

	protected static function clean_address( array $a ) {
		$fields = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );
		$out    = array();
		foreach ( $fields as $f ) {
			$out[ $f ] = isset( $a[ $f ] ) ? sanitize_text_field( (string) $a[ $f ] ) : '';
		}
		if ( '' === $out['country'] ) {
			$base = wc_get_base_location();
			$out['country'] = $base['country'];
		}
		return $out;
	}

	protected static function response( WC_Order $order, $duplicate ) {
		return array(
			'ok'             => true,
			'duplicate'      => $duplicate,
			'order_id'       => $order->get_id(),
			'number'         => $order->get_order_number(),
			'status'         => $order->get_status(),
			'goods_total'      => (float) $order->get_meta( '_dastyar_goods_total' ),
			'shipping_total'   => (float) $order->get_shipping_total(),
			'extra_fees_total' => (float) $order->get_meta( '_dastyar_extra_fees_total' ),
			'total'            => (float) $order->get_total(),
			'payment_url'    => $order->get_checkout_payment_url(),
		);
	}
}
