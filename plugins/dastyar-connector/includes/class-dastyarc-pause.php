<?php
/**
 * DastyarC_Pause — حالت «توقف موقت» دستیار در سایت فروشنده (v1.15.0)
 *
 * مرکز وضعیت توقف را همراه پینگ می‌دهد (state: active | notice | paused + زمان‌ها + پیام).
 *  - notice : بنر اطلاعیه با تاریخ توقف/شروع مجدد در پیشخوان فروشنده.
 *  - paused : محصولات دستیار هنگام «نمایش» ناموجود هستند (فیلتر خواندنی؛ هیچ داده‌ای در دیتابیس تغییر یا حذف
 *             نمی‌شود، پس بازگشت فوری و بی‌خطر است). محصولات جداشده از دراپ‌شیپینگ (انبار خود فروشنده) دست‌نخورده‌اند.
 *  - بازگشت: با پایان توقف، فیلتر خودکار برداشته می‌شود، موجودی بازخوانی می‌شود و سفارش‌هایی که در زمان توقف
 *            ارسال نشده بودند به مرکز فرستاده می‌شوند.
 * حالت مؤثر با ساعت محلی هم از روی آخرین داده محاسبه می‌شود؛ اگر اتصال به مرکز قطع شود، شروع/پایان توقف سر وقت اعمال می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Pause {

	const OPT = 'dastyarc_pause';

	/** @var string|null کش درون‌ریکوئستی حالت مؤثر */
	protected static $eff = null;
	/** @var array کش «محصول دستیارِ متصل است؟» */
	protected static $is_d = array();

	public function __construct() {
		add_filter( 'woocommerce_product_get_stock_status', array( $this, 'filter_status' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_stock_status', array( $this, 'filter_status' ), 99, 2 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'dastyarc_stock_tick', array( __CLASS__, 'refresh' ), 5 ); // هر ۱۵ دقیقه، قبل از سینک موجودی
		add_action( 'dastyarc_pause_resume', array( __CLASS__, 'resume_work' ) );
	}

	/* ---------------------------------------------------------------- وضعیت */

	public static function data() {
		$d = get_option( self::OPT, array() );
		return is_array( $d ) ? $d : array();
	}

	/** active | notice | paused */
	public static function effective() {
		if ( null !== self::$eff ) {
			return self::$eff;
		}
		$p = self::data();
		$s = 'active';
		if ( $p && 'active' !== ( $p['state'] ?? 'active' ) ) {
			$now = time();
			if ( ! empty( $p['resume_at'] ) && $now >= (int) $p['resume_at'] ) {
				$s = 'active';
			} elseif ( ! empty( $p['pause_at'] ) && $now < (int) $p['pause_at'] ) {
				$s = 'notice';
			} else {
				$s = 'paused';
			}
		}
		self::$eff = $s;
		return $s;
	}

	public static function is_paused() {
		return 'paused' === self::effective();
	}

	/** ذخیره پاسخ مرکز (بخش pause پینگ) و اجرای بازگشت در صورت پایان توقف */
	public static function store( $pause ) {
		$prev = self::effective();
		$new  = is_array( $pause ) && ! empty( $pause['state'] ) ? $pause : array( 'state' => 'active' );
		$new['checked'] = time();
		update_option( self::OPT, $new, true );
		self::$eff = null;
		$now_state = self::effective();
		if ( 'paused' === $prev && 'paused' !== $now_state ) {
			self::schedule_resume();
		}
		return $now_state;
	}

	/** پینگ سبک به مرکز برای دریافت وضعیت (کرون ۱۵ دقیقه‌ای) */
	public static function refresh() {
		if ( ! DastyarC_Client::configured() ) {
			return;
		}
		$r = DastyarC_Client::ping();
		if ( is_wp_error( $r ) ) {
			// اتصال قطع است؛ از آخرین داده + ساعت محلی استفاده می‌شود. فقط اگر مدت‌ها قبل «paused» بوده و زمان پایان گذشته، بازگشت را آغاز کن.
			if ( 'paused' === get_option( 'dastyarc_pause_applied_state', '' ) && 'paused' !== self::effective() ) {
				self::schedule_resume();
			}
			update_option( 'dastyarc_pause_applied_state', self::effective(), false );
			return;
		}
		self::store( $r['pause'] ?? array() );
		update_option( 'dastyarc_pause_applied_state', self::effective(), false );
	}

	protected static function schedule_resume() {
		if ( ! wp_next_scheduled( 'dastyarc_pause_resume' ) ) {
			wp_schedule_single_event( time() + 10, 'dastyarc_pause_resume' );
		}
	}

	/** بعد از پایان توقف: موجودی بازخوانی + ارسال سفارش‌هایی که در زمان توقف نرفته بودند */
	public static function resume_work() {
		if ( ! DastyarC_Client::configured() ) {
			return;
		}
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		DastyarC::instance()->sync->sync_stock( true );
		DastyarC::log( 'Pause ended: stock refreshed, resending held orders' );
		$orders = wc_get_orders( array(
			'limit'      => 50,
			'return'     => 'objects',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array( 'key' => '_dastyarc_paused_pending', 'value' => '1' ),
			),
		) );
		foreach ( (array) $orders as $order ) {
			if ( ! $order instanceof WC_Order || $order->get_meta( '_dastyarc_sent' ) ) {
				continue;
			}
			$res = DastyarC_Orders::send( $order );
			if ( true === $res ) {
				$order->delete_meta_data( '_dastyarc_paused_pending' );
				$order->save();
			}
		}
	}

	/* ---------------------------------------------------------------- ناموجودسازی هنگام نمایش */

	protected static function is_dastyar_product( $product ) {
		$id = (int) $product->get_id();
		if ( isset( self::$is_d[ $id ] ) ) {
			return self::$is_d[ $id ];
		}
		$pid = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : $id;
		$yes = $pid && get_post_meta( $pid, '_dastyar_remote_id', true ) && ! get_post_meta( $pid, '_dastyarc_detached', true );
		self::$is_d[ $id ] = (bool) $yes;
		return self::$is_d[ $id ];
	}

	public function filter_status( $status, $product ) {
		if ( ! self::is_paused() || ! $product instanceof WC_Product ) {
			return $status;
		}
		return self::is_dastyar_product( $product ) ? 'outofstock' : $status;
	}

	/* ---------------------------------------------------------------- بنر پیشخوان */

	public function notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! DastyarC_Client::configured() ) {
			return;
		}
		$st = self::effective();
		if ( 'active' === $st ) {
			return;
		}
		$p   = self::data();
		$pz  = ! empty( $p['pause_label'] ) ? (string) $p['pause_label'] : '';
		$rs  = ! empty( $p['resume_label'] ) ? (string) $p['resume_label'] : '';
		$msg = ! empty( $p['message'] ) ? (string) $p['message'] : '';
		if ( 'notice' === $st ) {
			$title = 'اطلاعیه: توقف موقت دستیار شاپ' . ( $pz ? ' از ' . $pz : '' );
			$body  = 'فعالیت دستیار شاپ به‌صورت موقت متوقف می‌شود' . ( $rs ? ' و در ' . $rs . ' دوباره شروع می‌شود' : '' ) . '. محصولات و اطلاعات فروشگاه شما حذف نمی‌شوند. از زمان توقف، محصولات دستیار «ناموجود» نمایش داده می‌شوند و سفارش جدید به مرکز ارسال نمی‌شود؛ سفارش‌های ثبت‌شده پیش از آن تا تحویل ادامه دارند. اگر محصول مهمی دارید، می‌توانید آن را از دراپ‌شیپینگ خارج کنید و با موجودی خودتان بفروشید.';
		} else {
			$title = 'دستیار شاپ موقتاً متوقف است';
			$body  = 'محصولات دستیار فعلاً «ناموجود» نمایش داده می‌شوند و سفارش جدید به مرکز ارسال نمی‌شود' . ( $rs ? ' (شروع مجدد: ' . $rs . ')' : '' ) . '. اطلاعات فروشگاه شما سالم است و بعد از شروع مجدد قیمت و موجودی خودکار به‌روز می‌شود. محصولات جداشده از دراپ‌شیپینگ از این توقف تأثیر نمی‌گیرند.';
		}
		?>
		<style>
		.dastyarc-pz{display:flex;gap:12px;align-items:flex-start;background:#f3f0ff;border:1px solid #d9d2ff;border-right:5px solid #6d5fd6;border-radius:16px;padding:12px 16px;margin:14px 20px 8px 0;max-width:980px;direction:rtl;font-size:13px;line-height:1.9;color:#2b2f45}
		.dastyarc-pz i{flex:none;width:34px;height:34px;border-radius:50%;background:#6d5fd6;color:#fff;font-style:normal;display:flex;align-items:center;justify-content:center;font-size:15px}
		.dastyarc-pz b{display:block;font-size:14px;color:#4b3fb5}
		.dastyarc-pz .m{margin-top:4px;background:#fff;border-radius:10px;padding:6px 10px}
		</style>
		<div class="dastyarc-pz">
			<i>⏸</i>
			<div>
				<b><?php echo esc_html( $title ); ?></b>
				<?php echo esc_html( $body ); ?>
				<?php if ( $msg ) : ?>
					<div class="m"><?php echo nl2br( esc_html( $msg ) ); ?></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
