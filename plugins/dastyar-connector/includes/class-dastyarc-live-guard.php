<?php
/**
 * DastyarC_Live_Guard (v1.22.0) — «بررسی زنده» موجودی و قیمت در لحظهٔ سفارش مشتری.
 *
 * مشکل: اگر محصولی در مرکز ناموجود/گران‌تر شده ولی سینک سایت فروشنده عقب باشد، مشتری با قیمت یا موجودی کهنه
 * سفارش می‌دهد (سفارش ناموجود یا ارزان‌تر از بهای روز تأمین).
 *
 * راه‌حل: هنگام افزودن به سبد، نمایش سبد/تسویه و پیش از ثبت سفارش، فقط برای اقلام دستیار، موجودی و قیمت تأمین «روز»
 * از مرکز خوانده می‌شود (کش ۴۵ ثانیه‌ای):
 *   - ناموجود/ناکافی/غیرمنتشر ← قلم از سبد حذف و با پیام روشن جلوی ثبت سفارش گرفته می‌شود؛ موجودی محلی هم اصلاح می‌شود.
 *   - قیمت: افزایش قیمت تأمین همیشه اعمال می‌شود (مگر «قفل قیمت» محصول)، کاهش فقط در حالت «اعمال خودکار قیمت».
 *     هنگام ثبت سفارش، مشتری مبلغ به‌روز را می‌بیند و باید دوباره تأیید کند.
 *   - اگر اتصال به مرکز برقرار نباشد، فروش متوقف نمی‌شود (fail-open) و فقط لاگ می‌شود.
 * قفل موجودی/قیمت محصول (تصمیم صریح فروشنده) رعایت می‌شود. خاموش‌کردن: تنظیمات ← «بررسی زنده».
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Live_Guard {

	const TTL = 45;

	public function __construct() {
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'on_add' ), 20, 4 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'on_cart' ), 5 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'on_checkout' ), 20, 2 );
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'on_store_api' ), 20, 1 );
	}

	public static function enabled() {
		return 'no' !== get_option( 'dastyarc_live_guard', 'yes' ) && class_exists( 'DastyarC_Client' ) && DastyarC_Client::configured();
	}

	/** شناسهٔ مرکزی محصول/تنوع یک قلم، یا null اگر قلم دستیار نیست / جداشده است */
	protected static function remote_of( $product_id, $variation_id ) {
		$product_id   = (int) $product_id;
		$variation_id = (int) $variation_id;
		if ( ! $product_id || get_post_meta( $product_id, '_dastyarc_detached', true ) ) {
			return null;
		}
		$rid  = 0;
		$rvar = 0;
		if ( $variation_id ) {
			$rid  = (int) get_post_meta( $variation_id, '_dastyar_remote_product_id', true );
			$rvar = (int) get_post_meta( $variation_id, '_dastyar_remote_var_id', true );
		}
		if ( ! $rid ) {
			$rid = (int) get_post_meta( $product_id, '_dastyar_remote_id', true );
		}
		return $rid ? array( 'rid' => $rid, 'rvar' => $rvar ) : null;
	}

	/**
	 * خواندن وضعیت زندهٔ چند محصول مرکزی؛ هر شناسه با کش کوتاه.
	 * @return array|null remote_id => payload|false(حذف/مخفی) ؛ null = خطای اتصال (fail-open)
	 */
	protected static function fetch( array $rids, $fresh = false ) {
		$rids = array_values( array_unique( array_filter( array_map( 'absint', $rids ) ) ) );
		$out  = array();
		$need = array();
		foreach ( $rids as $rid ) {
			$c = $fresh ? false : get_transient( 'dastyarc_lv_' . $rid );
			if ( false === $c ) {
				$need[] = $rid;
			} else {
				$out[ $rid ] = is_array( $c ) ? $c : false;
			}
		}
		if ( $need ) {
			$res = DastyarC_Client::stock_live( $need );
			if ( is_wp_error( $res ) ) {
				if ( false === get_transient( 'dastyarc_lv_err' ) ) {
					set_transient( 'dastyarc_lv_err', 1, 300 );
					DastyarC::log( 'Live guard unreachable (fail-open): ' . $res->get_error_message(), 'error' );
				}
				return null;
			}
			$got = array();
			foreach ( (array) ( $res['data'] ?? array() ) as $item ) {
				if ( is_array( $item ) && ! empty( $item['id'] ) ) {
					$got[ (int) $item['id'] ] = $item;
				}
			}
			foreach ( $need as $rid ) {
				$out[ $rid ] = $got[ $rid ] ?? false;
				set_transient( 'dastyarc_lv_' . $rid, $got[ $rid ] ?? 0, (int) apply_filters( 'dastyarc_live_guard_ttl', self::TTL ) );
			}
		}
		return $out;
	}

	/**
	 * ارزیابی یک قلم.
	 * @return array [ok(bool), reason(string), price(float|null: قیمت فروش جدید), supplier(float|null)]
	 */
	protected static function check( $product_id, $variation_id, $qty, $data ) {
		$res = array( 'ok' => true, 'reason' => '', 'price' => null, 'supplier' => null );
		$lock_stock = (bool) get_post_meta( $product_id, '_dastyarc_lock_stock', true );
		if ( false === $data ) {
			if ( ! $lock_stock ) {
				$res['ok']     = false;
				$res['reason'] = 'غیرفعال یا حذف‌شده در مرکز';
			}
			return $res;
		}
		$rinfo = self::remote_of( $product_id, $variation_id );
		$node  = $data;
		if ( $rinfo && $rinfo['rvar'] ) {
			foreach ( (array) ( $data['variations'] ?? array() ) as $v ) {
				if ( (int) ( $v['id'] ?? 0 ) === (int) $rinfo['rvar'] ) {
					$node = $v;
					break;
				}
			}
		}
		if ( ! $lock_stock ) {
			if ( isset( $data['status'] ) && 'publish' !== (string) $data['status'] ) {
				$res['ok'] = false;
				$res['reason'] = 'غیرفعال در مرکز';
			} else {
				$st = (string) ( $node['stock_status'] ?? 'instock' );
				if ( 'outofstock' === $st ) {
					$res['ok'] = false;
					$res['reason'] = 'ناموجود شده است';
				} elseif ( 'onbackorder' !== $st && ! empty( $node['manage_stock'] ) && isset( $node['stock_quantity'] ) && null !== $node['stock_quantity'] && (int) $node['stock_quantity'] < (int) $qty ) {
					$res['ok'] = false;
					$res['reason'] = 'موجودی کافی نیست (موجودی فعلی: ' . (int) $node['stock_quantity'] . ')';
				}
			}
		}
		$sp = isset( $node['supplier_price'] ) ? (float) $node['supplier_price'] : ( isset( $data['supplier_price'] ) ? (float) $data['supplier_price'] : 0.0 );
		if ( $sp > 0 ) {
			$res['supplier'] = $sp;
		}
		return $res;
	}

	/**
	 * اعمال قیمت روز روی محصول/تنوع محلی (طبق قواعد افزایش/کاهش/قفل).
	 * @return float|null قیمت فروش جدید اگر تغییر کرد
	 */
	protected static function apply_price( $product_id, $variation_id, $supplier ) {
		if ( ! $supplier || $supplier <= 0 ) {
			return null;
		}
		$pid_lock = (int) $product_id;
		if ( get_post_meta( $pid_lock, '_dastyarc_lock_price', true ) || ( $variation_id && get_post_meta( (int) $variation_id, '_dastyarc_lock_price', true ) ) ) {
			return null;
		}
		$target = wc_get_product( $variation_id ? (int) $variation_id : (int) $product_id );
		if ( ! $target ) {
			return null;
		}
		$new = (float) DastyarC_Price::calculate( $supplier, (int) $product_id );
		$cur = (float) $target->get_price();
		if ( $new <= 0 || abs( $new - $cur ) < 0.0001 ) {
			update_post_meta( $target->get_id(), '_dastyar_supplier_price', $supplier );
			return null;
		}
		if ( $new < $cur && 'manual' === get_option( 'dastyarc_price_apply_mode', 'auto' ) ) {
			return null; // کاهش قیمت در حالت دستی منتظر تأیید فروشنده می‌ماند؛ افزایش همیشه فوری اعمال می‌شود
		}
		$target->set_regular_price( $new );
		$target->set_price( $new );
		$target->save();
		update_post_meta( $target->get_id(), '_dastyar_supplier_price', $supplier );
		if ( $variation_id ) {
			WC_Product_Variable::sync( (int) $product_id );
		}
		wc_delete_product_transients( (int) $product_id );
		return $new;
	}

	/** پردازش یک قلم؛ خروجی: [ok, reason, new_price] */
	protected static function process( $product_id, $variation_id, $qty, $data ) {
		$r = self::check( (int) $product_id, (int) $variation_id, (int) $qty, $data );
		if ( ! $r['ok'] ) {
			// موجودی محلی را هم هم‌سو کن تا ویترین بلافاصله «ناموجود» نشان دهد
			if ( is_array( $data ) && class_exists( 'DastyarC_Importer' ) ) {
				DastyarC_Importer::apply_stock_only( (int) $product_id, $data );
			}
			return array( false, $r['reason'], null );
		}
		$np = self::apply_price( (int) $product_id, (int) $variation_id, $r['supplier'] );
		if ( is_array( $data ) && class_exists( 'DastyarC_Importer' ) ) {
			DastyarC_Importer::apply_stock_only( (int) $product_id, $data );
		}
		return array( true, '', $np );
	}

	/* ------------------------------ هوک‌ها ------------------------------ */

	public function on_add( $passed, $product_id, $qty = 1, $variation_id = 0 ) {
		if ( ! $passed || ! self::enabled() ) {
			return $passed;
		}
		$ri = self::remote_of( $product_id, $variation_id );
		if ( ! $ri ) {
			return $passed;
		}
		$map = self::fetch( array( $ri['rid'] ) );
		if ( null === $map ) {
			return $passed;
		}
		list( $ok, $why ) = self::process( $product_id, $variation_id, max( 1, (int) $qty ), $map[ $ri['rid'] ] );
		if ( ! $ok ) {
			wc_add_notice( sprintf( 'متأسفیم؛ «%s» %s و به سبد اضافه نشد.', wp_strip_all_tags( get_the_title( $product_id ) ), $why ), 'error' );
			return false;
		}
		return $passed;
	}

	/** بررسی کل سبد. $mode: 'cart' (پیام + حذف) | 'collect' (فقط جمع‌آوری مشکلات) */
	protected static function scan_cart( $fresh = false ) {
		$problems = array();
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $problems;
		}
		$lines = array();
		$rids  = array();
		foreach ( WC()->cart->get_cart() as $key => $ci ) {
			$ri = self::remote_of( (int) ( $ci['product_id'] ?? 0 ), (int) ( $ci['variation_id'] ?? 0 ) );
			if ( ! $ri ) {
				continue;
			}
			$lines[ $key ] = array( $ci, $ri );
			$rids[]        = $ri['rid'];
		}
		if ( ! $lines ) {
			return $problems;
		}
		$map = self::fetch( $rids, $fresh );
		if ( null === $map ) {
			return $problems; // fail-open
		}
		foreach ( $lines as $key => $pair ) {
			list( $ci, $ri ) = $pair;
			$pid = (int) $ci['product_id'];
			$vid = (int) ( $ci['variation_id'] ?? 0 );
			list( $ok, $why, $np ) = self::process( $pid, $vid, (int) $ci['quantity'], $map[ $ri['rid'] ] ?? false );
			$name = wp_strip_all_tags( get_the_title( $vid ? $vid : $pid ) );
			if ( ! $ok ) {
				$problems[] = array( 'type' => 'oos', 'key' => $key, 'name' => $name, 'why' => $why );
			} elseif ( null !== $np ) {
				if ( isset( WC()->cart->cart_contents[ $key ]['data'] ) && is_object( WC()->cart->cart_contents[ $key ]['data'] ) ) {
					WC()->cart->cart_contents[ $key ]['data']->set_price( $np );
				}
				$problems[] = array( 'type' => 'price', 'key' => $key, 'name' => $name, 'price' => $np );
			}
		}
		return $problems;
	}

	public function on_cart() {
		if ( ! self::enabled() ) {
			return;
		}
		$changed = false;
		foreach ( self::scan_cart( false ) as $p ) {
			if ( 'oos' === $p['type'] ) {
				WC()->cart->remove_cart_item( $p['key'] );
				wc_add_notice( sprintf( 'متأسفیم؛ «%s» %s و از سبد شما حذف شد.', $p['name'], $p['why'] ), 'error' );
				$changed = true;
			} else {
				wc_add_notice( sprintf( 'قیمت «%s» به‌روز شد؛ مبلغ جدید: %s', $p['name'], wp_strip_all_tags( wc_price( $p['price'] ) ) ), 'notice' );
				$changed = true;
			}
		}
		if ( $changed ) {
			WC()->cart->calculate_totals();
		}
	}

	public function on_checkout( $data, $errors ) {
		if ( ! self::enabled() || ! is_object( $errors ) ) {
			return;
		}
		foreach ( self::scan_cart( true ) as $p ) {
			if ( 'oos' === $p['type'] ) {
				$errors->add( 'dastyarc_oos', sprintf( 'متأسفیم؛ «%s» %s. لطفاً آن را از سبد حذف کنید.', $p['name'], $p['why'] ) );
			} else {
				$errors->add( 'dastyarc_price', sprintf( 'قیمت «%s» هم‌اکنون به %s به‌روز شد. لطفاً مبلغ جدید را بررسی و دوباره «ثبت سفارش» را بزنید.', $p['name'], wp_strip_all_tags( wc_price( $p['price'] ) ) ) );
			}
		}
	}

	/** تسویه‌حساب بلاک ووکامرس (Store API) */
	public function on_store_api( $errors ) {
		if ( ! self::enabled() || ! is_object( $errors ) ) {
			return;
		}
		foreach ( self::scan_cart( false ) as $p ) {
			if ( 'oos' === $p['type'] ) {
				$errors->add( 'dastyarc_oos', sprintf( 'متأسفیم؛ «%s» %s. لطفاً آن را از سبد حذف کنید.', $p['name'], $p['why'] ) );
			} else {
				$errors->add( 'dastyarc_price', sprintf( 'قیمت «%s» به %s به‌روز شد؛ لطفاً دوباره بررسی کنید.', $p['name'], wp_strip_all_tags( wc_price( $p['price'] ) ) ) );
			}
		}
	}
}
