<?php
/**
 * DSupp_Sender — اطلاعات «فرستنده»ی تامین‌کننده برای لیبل آدرس (v3.8.0)
 *
 * تامین‌کننده نام/تلفن/آدرس/کدپستی فرستنده را یک‌بار ثبت می‌کند و از تب سفارش‌ها لیبل آدرس می‌گیرد.
 * سربرگ لیبل (برند/نام/لوگوی فروشنده) همان می‌ماند؛ فقط بلوک «فرستنده» با اطلاعات تامین‌کننده جایگزین می‌شود.
 * لیبل تامین‌کننده بدون قیمت است و فقط اقلام همان تامین‌کننده را نشان می‌دهد. چاپ به هستهٔ دستیار نیاز دارد.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Sender {

	const META = '_dsupp_sender';

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'handle' ), 21 );
	}

	public static function available() {
		return class_exists( 'Dastyar_Admin' ) && method_exists( 'Dastyar_Admin', 'print_labels_external' );
	}

	public static function get( $tid ) {
		$d = get_term_meta( (int) $tid, self::META, true );
		$d = is_array( $d ) ? $d : array();
		return array(
			'name'     => (string) ( $d['name'] ?? '' ),
			'phone'    => (string) ( $d['phone'] ?? '' ),
			'address'  => (string) ( $d['address'] ?? '' ),
			'postcode' => (string) ( $d['postcode'] ?? '' ),
		);
	}

	public static function complete( $tid ) {
		$d = self::get( $tid );
		return '' !== $d['name'] && '' !== $d['phone'] && '' !== $d['address'];
	}

	/** ذخیره از پنل → کد پیام */
	public static function save( $tid, array $in ) {
		$name = DSupp::cut( sanitize_text_field( (string) ( $in['dsupp_s_name'] ?? '' ) ), 80 );
		$addr = DSupp::cut( sanitize_textarea_field( (string) ( $in['dsupp_s_addr'] ?? '' ) ), 300 );
		$ph   = preg_replace( '/[^0-9+]/', '', (string) DSupp::norm_num( (string) ( $in['dsupp_s_phone'] ?? '' ) ) );
		$pc   = preg_replace( '/[^0-9]/', '', (string) DSupp::norm_num( (string) ( $in['dsupp_s_post'] ?? '' ) ) );
		if ( mb_strlen( $name ) < 2 || mb_strlen( $addr ) < 8 || strlen( $ph ) < 7 || ( '' !== $pc && 10 !== strlen( $pc ) ) ) { return 'sender_bad'; }
		update_term_meta( (int) $tid, self::META, array( 'name' => $name, 'phone' => $ph, 'address' => $addr, 'postcode' => $pc ) );
		return 'sender_saved';
	}

	public static function render( $tid ) {
		$d = self::get( $tid );
		echo '<div class="dsp-ph"><div><h2>اطلاعات آدرس</h2></div></div>';
		echo '<div class="dsup-card dvp-card"><p class="dsup-muted">تکمیل این اطلاعات الزامی است و تا ثبت آن سایر بخش‌های پنل در دسترس نیست. این اطلاعات روی لیبل آدرس بسته‌هایی که شما ارسال می‌کنید، در بخش «فرستنده» چاپ می‌شود. برند و نام فروشگاه در سربرگ لیبل بدون تغییر می‌ماند.</p>';
		echo '<form method="post">';
		wp_nonce_field( 'dsupp_panel' );
		echo '<input type="hidden" name="dsupp_tab" value="sender"><input type="hidden" name="dsupp_action" value="sender_save">';
		echo '<label>نام فرستنده</label><input type="text" name="dsupp_s_name" value="' . esc_attr( $d['name'] ) . '" maxlength="80" required>';
		echo '<label>تلفن فرستنده</label><input type="text" name="dsupp_s_phone" class="dsup-ltr" value="' . esc_attr( $d['phone'] ) . '" required>';
		echo '<label>آدرس فرستنده</label><textarea name="dsupp_s_addr" rows="3" maxlength="300" required>' . esc_textarea( $d['address'] ) . '</textarea>';
		echo '<label>کدپستی (۱۰ رقم، اختیاری)</label><input type="text" name="dsupp_s_post" class="dsup-ltr" value="' . esc_attr( $d['postcode'] ) . '" maxlength="10">';
		echo '<p><button type="submit" class="dsup-btn">ذخیره</button></p></form></div>';
	}

	/** لینک چاپ لیبل برای یک سفارش (یا خالی اگر چاپ در دسترس نیست) */
	public static function button( $oid ) {
		if ( ! self::available() ) { return ''; }
		$u = add_query_arg( array( 'dsupp_label' => (int) $oid, '_dl' => wp_create_nonce( 'dsupp_label_' . (int) $oid ) ), remove_query_arg( array( 'dsupp_msg', 'dsupp_label', '_dl' ) ) );
		return '<a class="dsup-btn gray" target="_blank" rel="noopener" href="' . esc_url( $u ) . '">چاپ لیبل آدرس</a>';
	}

	/** (v3.11.0) چاپ گروهی لیبل سفارش‌های انتخاب‌شده */
	protected static function handle_bulk() {
		$tid = DSupp_Panel::current_tid();
		$non = isset( $_GET['_dl'] ) ? sanitize_key( wp_unslash( $_GET['_dl'] ) ) : ''; // phpcs:ignore
		if ( ! $tid || '' === $non || ! wp_verify_nonce( $non, 'dsupp_labels_bulk' ) ) { wp_die( 'نشست نامعتبر است؛ وارد پنل شوید و دوباره تلاش کنید.', '', array( 'response' => 403 ) ); }
		if ( ! self::complete( $tid ) ) {
			wp_safe_redirect( add_query_arg( array( 'dsupp_tab' => 'sender', 'dsupp_msg' => 'sender_need' ), remove_query_arg( array( 'dsupp_labels_go', '_dl', 'dsupp_ids' ) ) ) );
			exit;
		}
		$ids = isset( $_GET['dsupp_ids'] ) ? array_slice( array_unique( array_map( 'absint', (array) wp_unslash( $_GET['dsupp_ids'] ) ) ), 0, 100 ) : array(); // phpcs:ignore
		$ok = array(); $keep = array();
		foreach ( $ids as $oid ) {
			if ( ! $oid ) { continue; }
			list( $o, $subs ) = DSupp_Orders::order_for( $tid, $oid );
			if ( ! $o || 'cancelled' === ( $subs[ (int) $tid ]['status'] ?? '' ) ) { continue; }
			$ok[] = $oid;
			foreach ( array_keys( (array) ( $subs[ (int) $tid ]['items'] ?? array() ) ) as $iid ) { $keep[ (int) $iid ] = true; }
		}
		if ( ! $ok ) { wp_die( 'سفارشی برای چاپ انتخاب نشده است.', '', array( 'response' => 400 ) ); }
		Dastyar_Admin::print_labels_external( $ok, array(
			'sender'      => self::get( $tid ),
			'hide_prices' => true,
			'item_filter' => function ( $it ) use ( $keep ) { return isset( $keep[ $it->get_id() ] ); },
		) );
		exit;
	}

	public static function handle() {
		if ( ! empty( $_GET['dsupp_labels_go'] ) && ! is_admin() && self::available() ) { self::handle_bulk(); } // phpcs:ignore
		if ( empty( $_GET['dsupp_label'] ) || is_admin() || ! self::available() ) { return; } // phpcs:ignore
		$oid = absint( $_GET['dsupp_label'] ); // phpcs:ignore
		$tid = DSupp_Panel::current_tid();
		$non = isset( $_GET['_dl'] ) ? sanitize_key( wp_unslash( $_GET['_dl'] ) ) : ''; // phpcs:ignore
		if ( ! $tid || ! $oid || '' === $non || ! wp_verify_nonce( $non, 'dsupp_label_' . $oid ) ) { wp_die( 'نشست نامعتبر است؛ وارد پنل شوید و دوباره تلاش کنید.', '', array( 'response' => 403 ) ); }
		list( $o, $subs ) = DSupp_Orders::order_for( $tid, $oid );
		if ( ! $o ) { wp_die( 'سفارش یافت نشد.', '', array( 'response' => 404 ) ); }
		if ( ! self::complete( $tid ) ) {
			wp_safe_redirect( add_query_arg( array( 'dsupp_tab' => 'sender', 'dsupp_msg' => 'sender_need' ), remove_query_arg( array( 'dsupp_label', '_dl' ) ) ) );
			exit;
		}
		$items = (array) ( $subs[ (int) $tid ]['items'] ?? array() );
		Dastyar_Admin::print_labels_external( array( $oid ), array(
			'sender'      => self::get( $tid ),
			'hide_prices' => true,
			'item_filter' => function ( $it ) use ( $items ) { return array_key_exists( $it->get_id(), $items ); },
		) );
		exit;
	}
}
