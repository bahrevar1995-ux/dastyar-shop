<?php
/**
 * DastyarC_Syncjob — «سینک قیمت و موجودی» دستی با نوار پیشرفت و اجرا در پس‌زمینه (v1.13.3)
 *
 * - کار در گام‌های کوتاه AJAX انجام می‌شود (هر گام: ۲۵ محصول قیمت یا ۱۰۰ محصول موجودی) تا هیچ درخواستی
 *   تایم‌اوت نشود؛ وضعیت کار در option ذخیره می‌شود و هر صفحه‌ی پیشخوان که باز شود، ادامه‌ی کار را پیش می‌برد.
 *   پس فروشنده می‌تواند حین سینک به بخش‌های دیگر سایت برود.
 * - پاپ‌آپ: نوار لود + درصد + دکمه «اجرا در پس‌زمینه»؛ پس از آن درصد در نوار بالای پیشخوان، کنار «دستیار فعال» می‌ماند
 *   و با تکمیل، آیکون ✔ نشان داده می‌شود.
 * - هشدار: اگر بیش از ۴۸ ساعت از آخرین سینک بگذرد (یا آخرین سینک با خطا تمام شده باشد) در نوار بالا و صفحه دستیار هشدار می‌دهد.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DastyarC_Syncjob {

	const OPT        = 'dastyarc_syncjob';
	const LOCK       = 'dastyarc_syncjob_lock';
	const STALE_SECS = 172800; // ۴۸ ساعت
	const AUTO_SECS  = 43200; // v1.23.0 — سینک خودکار پس‌زمینه: هر ۱۲ ساعت (از آخرین سینک کامل)
	const RETRY_SECS = 3600;  // پس از تلاش ناموفق/نیمه‌کاره، حداقل یک ساعت تا تلاش خودکار بعدی
	const PRICE_PER  = 25;
	const REPAIR_PER = 4;
	const STOCK_PER  = 100;

	public function __construct() {
		add_action( 'wp_ajax_dastyarc_syncjob', array( $this, 'ajax' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 91 );
		add_action( 'admin_head', array( $this, 'css' ) );
		add_action( 'admin_footer', array( $this, 'assets' ) );
	}

	/* ------------------------------------------------------------------ وضعیت */

	public static function state() {
		$s = get_option( self::OPT );
		return wp_parse_args( is_array( $s ) ? $s : array(), array(
			'phase' => 'idle', 'percent' => 0, 'page' => 1, 'price_total' => 0, 'price_synced' => 0,
			'stock_map' => array(), 'stock_pos' => 0, 'stock_changed' => 0, 'stock_on' => true,
			'started' => 0, 'updated' => 0, 'finished' => 0, 'error' => '',
			'repair_ids' => array(), 'repair_pos' => 0, 'repair_done' => 0, 'repair_failed' => 0,
		) );
	}

	protected static function save( array $s ) {
		$s['updated'] = time();
		update_option( self::OPT, $s, false );
	}

	public static function running( array $s = null ) {
		$s = $s ?: self::state();
		return in_array( $s['phase'], array( 'prices', 'repair', 'stock' ), true );
	}

	/** زمان آخرین سینک موفق (هر نوع: کامل دستی، موجودی ۱۵ دقیقه‌ای، یا محصولات تغییرکرده) */
	public static function last_sync_ts() {
		return max(
			(int) get_option( 'dastyarc_last_full_sync', 0 ),
			(int) get_option( 'dastyarc_last_stock_sync', 0 ),
			(int) get_option( 'dastyarc_last_sync', 0 )
		);
	}

	/**
	 * (v1.23.0) آیا همین ورود به پیشخوان باید سینک خودکار پس‌زمینه را شروع کند؟
	 * شرط: ≥ ۱۲ ساعت از آخرین سینک کامل (دستی یا خودکار) گذشته باشد، کاری در حال اجرا نباشد،
	 * و در یک ساعت گذشته تلاش خودکاری نشده باشد. دو ورود پشت‌سرهم → ورود دوم سینک نمی‌زند.
	 * (سینک سبک ۱۵ دقیقه‌ای موجودی عمداً حساب نمی‌شود، وگرنه هرگز موعدش نمی‌رسید.)
	 */
	public static function auto_due() {
		if ( ! DastyarC_Client::configured() || self::running() ) {
			return false;
		}
		$now  = time();
		$last = (int) get_option( 'dastyarc_last_full_sync', 0 );
		if ( $last && ( $now - $last ) < self::AUTO_SECS ) {
			return false;
		}
		$try = (int) get_option( 'dastyarc_auto_sync_try', 0 );
		if ( $try && ( $now - $try ) < self::RETRY_SECS ) {
			return false;
		}
		if ( ! apply_filters( 'dastyarc_auto_sync_enabled', true ) ) {
			return false;
		}
		update_option( 'dastyarc_auto_sync_try', $now, false ); // قفل: تب‌ها/صفحه‌های هم‌زمان دوباره شروع نکنند
		return true;
	}

	public static function is_stale() {
		if ( ! DastyarC_Client::configured() ) {
			return false;
		}
		$ts = self::last_sync_ts();
		return ! $ts || ( time() - $ts ) > self::STALE_SECS;
	}

	public static function payload() {
		$s      = self::state();
		$ts     = self::last_sync_ts();
		$labels = array(
			'prices' => 'در حال بازخوانی قیمت‌ها از مرکز…',
			'repair' => 'در حال به‌روزرسانی ساختار محصولات (ویژگی‌ها و تنوع‌ها)…',
			'stock'  => 'در حال به‌روزرسانی موجودی…',
			'done'   => 'سینک قیمت و موجودی کامل شد',
			'error'  => 'سینک با خطا متوقف شد',
			'idle'   => 'آماده',
		);
		return array(
			'running'       => self::running( $s ),
			'phase'         => $s['phase'],
			'percent'       => (int) $s['percent'],
			'label'         => $labels[ $s['phase'] ] ?? '',
			'error'         => (string) $s['error'],
			'price_synced'  => (int) $s['price_synced'],
			'stock_changed' => (int) $s['stock_changed'],
			'repair_done'   => (int) $s['repair_done'],
			'repair_failed' => (int) $s['repair_failed'],
			'finished_ago'  => $s['finished'] ? time() - (int) $s['finished'] : null,
			'stale'         => self::is_stale(),
			'last_label'    => $ts ? DastyarC_Jalali::dt( $ts ) : 'هرگز',
			'hours'         => $ts ? (int) floor( ( time() - $ts ) / HOUR_IN_SECONDS ) : null,
		);
	}

	/* ------------------------------------------------------------------ منطق کار */

	protected function start() {
		$s = self::state();
		if ( self::running( $s ) ) {
			return;
		}
		if ( ! DastyarC_Client::configured() ) {
			self::save( array_merge( $s, array( 'phase' => 'error', 'error' => 'اتصال به مرکز پیکربندی نشده است.' ) ) );
			return;
		}
		self::save( array(
			'phase' => 'prices', 'percent' => 0, 'page' => 1, 'price_total' => 0, 'price_synced' => 0,
			'stock_map' => array(), 'stock_pos' => 0, 'stock_changed' => 0,
			'repair_ids' => array(), 'repair_pos' => 0, 'repair_done' => 0, 'repair_failed' => 0,
			'stock_on' => 'yes' === get_option( 'dastyarc_stock_sync', 'yes' ),
			'started' => time(), 'finished' => 0, 'error' => '',
		) );
	}

	protected function fail( array $s, $msg ) {
		$s['phase'] = 'error';
		$s['error'] = (string) $msg;
		$s['stock_map'] = array();
		$s['repair_ids'] = array();
		self::save( $s );
		DastyarC::log( 'Sync job failed: ' . $msg, 'error' );
	}

	protected function finish( array $s ) {
		$s['phase']     = 'done';
		$s['percent']   = 100;
		$s['finished']  = time();
		$s['error']     = '';
		$s['stock_map'] = array();
		$s['repair_ids'] = array();
		self::save( $s );
		update_option( 'dastyarc_last_full_sync', time() );
		if ( $s['stock_on'] ) {
			update_option( 'dastyarc_last_stock_sync', time() );
		}
		delete_transient( 'dastyarc_dash_orders' );
		DastyarC::log( sprintf( 'Sync job done: %d price(s), %d stock change(s), %d structure rebuilt, %d failed', $s['price_synced'], $s['stock_changed'], $s['repair_done'], $s['repair_failed'] ) );
	}

	/** یک گام کار؛ قفل ۶۰ ثانیه‌ای تا چند تب هم‌زمان کار تکراری نکنند */
	protected function step() {
		$s = self::state();
		if ( ! self::running( $s ) ) {
			return false;
		}
		if ( get_transient( self::LOCK ) ) {
			return true; // درایور دیگری در حال کار است
		}
		set_transient( self::LOCK, 1, 60 );
		@set_time_limit( 55 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$sync = DastyarC::instance()->sync;
		if ( 'prices' === $s['phase'] ) {
			$r = $sync->price_page( (int) $s['page'], self::PRICE_PER );
			if ( is_wp_error( $r ) ) {
				delete_transient( self::LOCK );
				$this->fail( $s, $r->get_error_message() );
				return false;
			}
			$s['price_synced'] += (int) $r['synced'];
			$s['price_total']   = (int) $r['total'];
			$seen               = (int) $s['page'] * self::PRICE_PER;
			$frac               = $s['price_total'] ? min( 1, $seen / $s['price_total'] ) : 0.5;
			$last_page          = $r['count'] < self::PRICE_PER || ( $s['price_total'] && $seen >= $s['price_total'] ) || $s['page'] >= 400;
			$weight             = $s['stock_on'] ? 40 : 70;
			$s['percent']       = (int) min( $last_page ? $weight : $weight - 1, round( $weight * $frac ) );
			if ( $last_page ) {
				// (v1.14.1) محصولاتی که هنوز با ساختار جدید ساخته نشده‌اند (مثلاً متغیرِ «ساده‌شده») مستقیم از مرکز بازسازی می‌شوند
				$s['repair_ids'] = $sync->repair_ids();
				$s['repair_pos'] = 0;
				if ( $s['repair_ids'] ) {
					$s['phase']   = 'repair';
					$s['percent'] = $weight;
				} else {
					$this->after_repair( $s, $sync );
					return false;
				}
			} else {
				$s['page']++;
			}
			self::save( $s );
		} elseif ( 'repair' === $s['phase'] ) {
			$ids   = (array) $s['repair_ids'];
			$chunk = array_slice( $ids, (int) $s['repair_pos'], self::REPAIR_PER );
			foreach ( $chunk as $rid ) {
				$res = $sync->repair_one( (int) $rid );
				if ( is_wp_error( $res ) ) {
					$s['repair_failed']++;
				} else {
					$s['repair_done']++;
				}
			}
			$s['repair_pos'] += self::REPAIR_PER;
			$from = $s['stock_on'] ? 40 : 70;
			$to   = $s['stock_on'] ? 60 : 100;
			if ( $s['repair_pos'] >= count( $ids ) ) {
				$this->after_repair( $s, $sync );
				return false;
			}
			$s['percent'] = (int) min( $to - 1, $from + round( ( $to - $from ) * $s['repair_pos'] / max( 1, count( $ids ) ) ) );
			self::save( $s );
		} elseif ( 'stock' === $s['phase'] ) {
			$map   = (array) $s['stock_map'];
			$ids   = array_keys( $map );
			$chunk = array_slice( $ids, (int) $s['stock_pos'], self::STOCK_PER );
			$n     = $sync->stock_chunk( array_map( 'intval', $chunk ), $map );
			if ( is_wp_error( $n ) ) {
				delete_transient( self::LOCK );
				$this->fail( $s, $n->get_error_message() );
				return false;
			}
			$s['stock_changed'] += (int) $n;
			$s['stock_pos']     += self::STOCK_PER;
			if ( $s['stock_pos'] >= count( $ids ) ) {
				delete_transient( self::LOCK );
				$this->finish( $s );
				return false;
			}
			$s['percent'] = (int) min( 99, 60 + round( 40 * $s['stock_pos'] / max( 1, count( $ids ) ) ) );
			self::save( $s );
		}
		delete_transient( self::LOCK );
		return true;
	}

	/** پایان مرحله قیمت/بازسازی ← رفتن به موجودی یا پایان (قفل را آزاد می‌کند) */
	protected function after_repair( array $s, $sync ) {
		$s['repair_ids'] = array();
		if ( $s['stock_on'] ) {
			$s['phase']     = 'stock';
			$s['stock_map'] = $sync->remote_map();
			$s['stock_pos'] = 0;
			$s['percent']   = 60;
			if ( $s['stock_map'] ) {
				self::save( $s );
				delete_transient( self::LOCK );
				return;
			}
		}
		delete_transient( self::LOCK );
		$this->finish( $s );
	}

	public function ajax() {
		check_ajax_referer( 'dastyarc_syncjob', '_wpnonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$op = sanitize_key( (string) ( $_POST['op'] ?? 'status' ) );
		if ( 'start' === $op ) {
			$this->start();
		} elseif ( 'step' === $op ) {
			$this->step();
		}
		wp_send_json_success( self::payload() );
	}

	/* ------------------------------------------------------------------ نوار بالای پیشخوان */

	public function admin_bar( $bar ) {
		if ( ! is_object( $bar ) || ! method_exists( $bar, 'add_node' ) || ! current_user_can( 'manage_woocommerce' ) || ! DastyarC_Client::configured() ) {
			return;
		}
		$p   = self::payload();
		$svg = '<svg viewBox="0 0 24 24" fill="none" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 1-15.5 6.2"/><path d="M3 12A9 9 0 0 1 18.5 5.8"/><path d="M18.5 2v4h-4"/><path d="M5.5 22v-4h4"/></svg>';
		// آیکن سینک همیشه در هدر می‌ماند؛ نوار/درصد فقط هنگام اجرا و تیک فقط یک‌بار پس از پایان در همان صفحه
		$bar->add_node( array(
			'id'     => 'dastyarc-sync-progress',
			'parent' => 'top-secondary',
			'title'  => '<span class="dastyarc-sp' . ( $p['running'] ? ' run' : '' ) . '" id="dastyarc-sp"><span class="ico">' . $svg . '</span><span class="tick">✔</span><span class="bar"><b style="width:' . (int) $p['percent'] . '%"></b></span><em>' . esc_html( DastyarC_Jalali::fa( (string) $p['percent'] ) ) . '٪</em></span>',
			'href'   => '#dastyarc-sync',
			'meta'   => array( 'title' => 'سینک قیمت و موجودی — آخرین سینک: ' . $p['last_label'] ),
		) );
		$err   = 'error' === $p['phase'];
		$stale = $p['stale'] && ! $p['running'];
		$bar->add_node( array(
			'id'     => 'dastyarc-sync-alert',
			'parent' => 'top-secondary',
			'title'  => '<span class="dastyarc-sa' . ( ( $err || $stale ) ? '' : ' hide' ) . '" id="dastyarc-sa">' . ( $err ? '● سینک نیاز به بررسی دارد' : '● زمان سینک قیمت و موجودی رسیده' ) . '</span>',
			'href'   => '#dastyarc-sync',
			'meta'   => array( 'class' => ( $err || $stale ) ? '' : 'dastyarc-li-hide', 'title' => $err ? (string) $p['error'] : ( $p['hours'] === null ? 'هنوز سینکی انجام نشده است' : sprintf( '%s ساعت از آخرین سینک گذشته است', DastyarC_Jalali::fa( (string) $p['hours'] ) ) ) ),
		) );
	}

	public function css() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<style>
		#wpadminbar .dastyarc-sp{display:inline-flex;align-items:center;gap:7px;line-height:1;direction:rtl}
		#wpadminbar .dastyarc-sa.hide{display:none}
		#wpadminbar .dastyarc-li-hide{display:none !important}
		#wpadminbar .dastyarc-sp .ico{display:inline-flex;width:22px;height:22px;border-radius:50%;background:rgba(47,206,150,.16);align-items:center;justify-content:center;transition:background .2s}
		#wpadminbar .dastyarc-sp:hover .ico{background:rgba(47,206,150,.3)}
		#wpadminbar .dastyarc-sp .ico svg{width:13px;height:13px;stroke:#8fe8c4}
		#wpadminbar .dastyarc-sp.run .ico svg{animation:dastyarSpin 1.1s linear infinite}
		@keyframes dastyarSpin{to{transform:rotate(360deg)}}
		#wpadminbar .dastyarc-sp .bar,#wpadminbar .dastyarc-sp em{display:none}
		#wpadminbar .dastyarc-sp.run .bar{display:inline-block}
		#wpadminbar .dastyarc-sp.run em{display:inline}
		#wpadminbar .dastyarc-sp .bar{width:64px;height:7px;border-radius:99px;background:rgba(255,255,255,.18);overflow:hidden}
		#wpadminbar .dastyarc-sp .bar b{display:block;height:100%;background:linear-gradient(135deg,#17a16d,#2fce96);border-radius:99px;transition:width .3s}
		#wpadminbar .dastyarc-sp em{font-style:normal;font-size:11px;font-weight:700;color:#8fe8c4}
		#wpadminbar .dastyarc-sp .tick{display:none;width:22px;height:22px;border-radius:50%;background:#2fce96;color:#fff;font-size:12px;align-items:center;justify-content:center}
		#wpadminbar .dastyarc-sp.ok .ico{display:none}
		#wpadminbar .dastyarc-sp.ok .tick{display:inline-flex;animation:dastyarTick .6s cubic-bezier(.2,1.4,.4,1) both,dastyarRing 1.2s ease-out .2s 2}
		@keyframes dastyarTick{0%{transform:scale(0) rotate(-90deg);opacity:0}100%{transform:scale(1) rotate(0);opacity:1}}
		@keyframes dastyarRing{0%{box-shadow:0 0 0 0 rgba(47,206,150,.6)}100%{box-shadow:0 0 0 10px rgba(47,206,150,0)}}
		#wpadminbar .dastyarc-sa{font-size:11.5px;font-weight:800;color:#9ec5ff}
		#wpadminbar .dastyarc-sa.err{color:#c4b5fd}
		</style>
		<?php
	}

	/* ------------------------------------------------------------------ پاپ‌آپ + درایور JS (همه صفحات پیشخوان) */

	public function assets() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! DastyarC_Client::configured() ) {
			return;
		}
		$cfg = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'dastyarc_syncjob' ),
			'state' => self::payload(),
			'auto'  => self::auto_due(),
		);
		?>
		<style>
		.dcxs-ov{position:fixed;inset:0;z-index:1000000;background:rgba(24,30,44,.5);backdrop-filter:blur(3px);display:none;align-items:center;justify-content:center;font-family:'Vazirmatn',Tahoma,sans-serif;direction:rtl}
		.dcxs-ov.open{display:flex}
		.dcxs-box{width:min(380px,92vw);background:#fff;border-radius:26px;box-shadow:0 30px 70px -18px rgba(24,30,44,.55);overflow:hidden;color:#1f2233;text-align:center;animation:dcxsIn .28s cubic-bezier(.2,1.2,.4,1) both}
		@keyframes dcxsIn{0%{transform:translateY(14px) scale(.96);opacity:0}100%{transform:none;opacity:1}}
		.dcxs-hero{position:relative;height:170px;background:linear-gradient(145deg,#139a68,#2fce96);display:flex;align-items:center;justify-content:center;overflow:hidden;transition:background .3s}
		.dcxs-box[data-mode=err] .dcxs-hero{background:linear-gradient(145deg,#5b4fc7,#8f82ef)}
		.dcxs-orb{position:absolute;border-radius:50%;background:rgba(255,255,255,.14)}
		.dcxs-orb.o1{width:190px;height:190px;top:-80px;right:-60px}
		.dcxs-orb.o2{width:130px;height:130px;bottom:-60px;left:-30px;background:rgba(255,255,255,.1)}
		.dcxs-orb.o3{width:46px;height:46px;top:26px;left:42px;background:rgba(255,255,255,.18)}
		.dcxs-vis{position:relative;width:104px;height:104px;display:flex;align-items:center;justify-content:center}
		.dcxs-ring{position:absolute;inset:0;width:100%;height:100%;transform:rotate(-90deg);display:none}
		.dcxs-ring circle{fill:none;stroke-width:7;stroke-linecap:round}
		.dcxs-ring .bg{stroke:rgba(255,255,255,.28)}
		.dcxs-ring .fg{stroke:#fff;transition:stroke-dashoffset .35s}
		.dcxs-pct{display:none;position:relative;font-size:26px;font-weight:800;color:#fff;letter-spacing:-.5px}
		.dcxs-ic{display:none;width:88px;height:88px;border-radius:50%;background:#fff;align-items:center;justify-content:center;box-shadow:0 10px 26px -8px rgba(0,0,0,.28)}
		.dcxs-ic svg{width:38px;height:38px;stroke:#17a16d}
		.dcxs-ic.ic-ok{font-size:40px;font-weight:800;color:#17a16d;animation:dastyarTick .6s cubic-bezier(.2,1.4,.4,1) both}
		.dcxs-ic.ic-err{font-size:40px;font-weight:800;color:#5b4fc7}
		.dcxs-box[data-mode=run] .dcxs-ring,.dcxs-box[data-mode=run] .dcxs-pct{display:block}
		.dcxs-box[data-mode=idle] .ic-sync{display:flex}
		.dcxs-box[data-mode=ok] .ic-ok{display:flex}
		.dcxs-box[data-mode=err] .ic-err{display:flex}
		.dcxs-bd{padding:20px 24px 6px}
		.dcxs-title{font-size:16px;font-weight:800;line-height:1.8}
		.dcxs-sub{font-size:12.5px;color:#7a8194;line-height:1.9;margin-top:2px}
		.dcxs-err{display:none;margin-top:10px;background:#f3f0ff;color:#5b4fc7;border-radius:14px;padding:8px 12px;font-size:12px}
		.dcxs-ft{padding:16px 24px 24px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
		.dcxs-btn{min-width:118px;border:1.5px solid #dfe6e2;background:#fff;color:#1f2233;cursor:pointer;font-family:inherit;font-weight:800;font-size:12.5px;border-radius:999px;padding:9px 20px;line-height:1.6;transition:transform .15s,box-shadow .15s,background .15s}
		.dcxs-btn:hover{background:#f4f8f6;transform:translateY(-1px)}
		.dcxs-btn.prime{background:linear-gradient(135deg,#17a16d,#2fce96);color:#fff;border-color:transparent;box-shadow:0 10px 22px -10px rgba(23,161,109,.8)}
		.dcxs-btn.prime:hover{background:linear-gradient(135deg,#149565,#27c28c)}
		.dcxs-btn[hidden]{display:none}
		@keyframes dastyarTick{0%{transform:scale(0) rotate(-90deg);opacity:0}100%{transform:scale(1) rotate(0);opacity:1}}
		</style>
		<div class="dcxs-ov" id="dcxs-modal" role="dialog" aria-modal="true">
			<div class="dcxs-box" id="dcxs-box" data-mode="idle">
				<div class="dcxs-hero">
					<span class="dcxs-orb o1"></span><span class="dcxs-orb o2"></span><span class="dcxs-orb o3"></span>
					<div class="dcxs-vis">
						<svg class="dcxs-ring" viewBox="0 0 100 100" aria-hidden="true"><circle class="bg" cx="50" cy="50" r="44"/><circle class="fg" id="dcxs-ring" cx="50" cy="50" r="44" stroke-dasharray="276.46" stroke-dashoffset="276.46"/></svg>
						<span class="dcxs-pct" id="dcxs-pct">۰٪</span>
						<span class="dcxs-ic ic-sync"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 1-15.5 6.2"/><path d="M3 12A9 9 0 0 1 18.5 5.8"/><path d="M18.5 2v4h-4"/><path d="M5.5 22v-4h4"/></svg></span>
						<span class="dcxs-ic ic-ok">✔</span>
						<span class="dcxs-ic ic-err">!</span>
					</div>
				</div>
				<div class="dcxs-bd">
					<div class="dcxs-title" id="dcxs-title">سینک قیمت و موجودی</div>
					<div class="dcxs-sub" id="dcxs-last"></div>
					<div class="dcxs-err" id="dcxs-err"></div>
				</div>
				<div class="dcxs-ft">
					<button type="button" class="dcxs-btn prime" id="dcxs-start">سینک مجدد</button>
					<button type="button" class="dcxs-btn" id="dcxs-bg" hidden>اجرا در پس‌زمینه</button>
					<button type="button" class="dcxs-btn" id="dcxs-close">بستن</button>
				</div>
			</div>
		</div>
		<script>
		jQuery(function($){
			var cfg = <?php echo wp_json_encode( $cfg ); ?>, st = cfg.state, busy = false, celebrating = false, justDone = false;
			var $m = $('#dcxs-modal');
			function fa(s){ return String(s).replace(/\d/g, function(d){ return '۰۱۲۳۴۵۶۷۸۹'.charAt(d); }); }
			var prevRunning = !!st.running;
			function render(s){
				st = s;
				var mode = s.running ? 'run' : ( s.phase === 'error' ? 'err' : ( justDone ? 'ok' : 'idle' ) );
				$('#dcxs-box').attr('data-mode', mode);
				$('#dcxs-pct').text(fa(s.percent) + '٪');
				$('#dcxs-ring').css('stroke-dashoffset', 276.46 * (1 - Math.max(0, Math.min(100, s.percent)) / 100));
				var never = !s.last_label || s.last_label === 'هرگز';
				var titles = { run: 'در حال سینک قیمت و موجودی', ok: 'سینک با موفقیت انجام شد', err: 'سینک نیاز به بررسی دارد', idle: 'سینک قیمت و موجودی' };
				$('#dcxs-title').text(titles[mode]);
				var sub;
				if (mode === 'run') { sub = s.label; }
				else if (mode === 'err') { sub = never ? '' : 'آخرین سینک موفق: ' + s.last_label; }
				else { sub = never ? 'هنوز سینکی انجام نشده است' : 'آخرین سینک: ' + s.last_label; }
				if (mode !== 'run' && s.repair_failed) { sub += ' — ' + fa(s.repair_failed) + ' محصول نیاز به بررسی دارد'; }
				$('#dcxs-last').text(sub);
				$('#dcxs-err').toggle(s.phase === 'error' && !!s.error).text(s.error || '');
				$('#dcxs-start').prop('hidden', s.running).text(s.phase === 'error' ? 'تلاش دوباره' : ( never ? 'شروع سینک' : 'سینک مجدد' ));
				$('#dcxs-bg').prop('hidden', !s.running);
				// هدر: آیکن سینک همیشه هست؛ نوار/درصد فقط هنگام اجرا؛ تیک فقط یک‌بار و با انیمیشن پس از پایان در همین صفحه
				var $sp = $('#dastyarc-sp');
				$sp.find('.bar b').css('width', s.percent + '%');
				$sp.find('em').text(fa(s.percent) + '٪');
				if (prevRunning && !s.running && s.phase === 'done' && !celebrating) {
					celebrating = true;
					justDone = true;
					$sp.removeClass('run').addClass('ok');
					$('#dcxs-box').attr('data-mode', 'ok');
					$('#dcxs-title').text(titles.ok);
					$('#dcxs-last').text('آخرین سینک: ' + s.last_label);
					setTimeout(function(){ $sp.removeClass('ok'); celebrating = false; if (!$m.hasClass('open')) { justDone = false; } }, 3600);
				} else if (!celebrating) {
					$sp.toggleClass('run', !!s.running).removeClass('ok');
				}
				prevRunning = s.running;
				var $sa = $('#dastyarc-sa');
				var alarm = s.phase === 'error' || (s.stale && !s.running);
				$('#wp-admin-bar-dastyarc-sync-alert').toggleClass('dastyarc-li-hide', !alarm);
				$sa.toggleClass('hide', !alarm).toggleClass('err', s.phase === 'error').text(s.phase === 'error' ? '● سینک نیاز به بررسی دارد' : '● زمان سینک قیمت و موجودی رسیده');
			}
			function call(op){ return $.post(cfg.ajax, {action:'dastyarc_syncjob', op:op, _wpnonce:cfg.nonce}); }
			function loop(){
				if (busy) { return; }
				busy = true;
				call('step').done(function(r){
					busy = false;
					if (r && r.success) { render(r.data); if (r.data.running) { setTimeout(loop, 250); } }
				}).fail(function(){ busy = false; if (st.running) { setTimeout(loop, 4000); } });
			}
			function open(){ render(st); $m.addClass('open'); }
			function close(){ $m.removeClass('open'); if (!celebrating) { justDone = false; } }
			$(document).on('click', '[data-dcxs-open]', function(e){ e.preventDefault(); open(); });
			$(document).on('click', '#wp-admin-bar-dastyarc-sync-progress a, #wp-admin-bar-dastyarc-sync-alert a', function(e){ e.preventDefault(); open(); });
			$('#dcxs-close, #dcxs-bg').on('click', close);
			$m.on('click', function(e){ if (e.target === this) { close(); } });
			$(document).on('keydown', function(e){ if (e.key === 'Escape') { close(); } });
			$('#dcxs-start').on('click', function(){
				call('start').done(function(r){ if (r && r.success) { render(r.data); loop(); } });
			});
			render(st);
			if (st.running) { loop(); }
			else if (cfg.auto) { // سینک خودکار ۱۲ ساعته — بی‌صدا در پس‌زمینه (فقط آیکن/درصد هدر)
				call('start').done(function(r){ if (r && r.success) { render(r.data); if (r.data.running) { loop(); } } });
			}
			if (/[?&]dastyarc_sync=open/.test(location.search)) { open(); }
		});
		</script>
		<?php
	}
}
