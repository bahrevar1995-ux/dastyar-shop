<?php
/**
 * Dastyar_Quick_Nav — «جستجوی سریع» بین همه صفحات تنظیمات خانواده دستیار (v1.13.3)
 *
 * با گسترش سایت، صفحات تنظیمات بین چند منو و زیرمنو پخش شده‌اند. این کلاس یک جعبه
 * جستجوی شناور (میانبر Ctrl+K / دکمه گوشه صفحه) در تمام صفحه‌های پیشخوان اضافه می‌کند
 * که با تایپ چند حرف از اسم بخش، مستقیم به همان صفحه می‌برد — بدون نیاز به دونه‌دونه
 * گشتن بین منوها. کاملاً سمت کلاینت (بدون AJAX)، فهرست از پیش در PHP ساخته می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Quick_Nav {

	public function __construct() {
		add_action( 'admin_footer', array( $this, 'render' ) );
	}

	/** فهرست همه صفحات قابل‌جستجو — دسته‌بندی‌شده تا در نتایج هم گروهشان دیده شود */
	protected function items() {
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$orders_url = $hpos ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order';

		$items = array(
			// ---------- دستیار شاپ — هسته ----------
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'عودت و مرجوعی', 'url' => 'admin.php?page=dastyar-rma', 'کلید' => 'rma مرجوعی عودت بازگشت' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'مرجوعی‌های قدیمی', 'url' => 'admin.php?page=dastyar-refunds-legacy', 'کلید' => 'refund legacy قدیمی' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'فروشندگان', 'url' => 'admin.php?page=dastyar-vendors', 'کلید' => 'vendor فروشنده تایید' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'پیشنهادهای محصول', 'url' => 'admin.php?page=dastyar-suggestions', 'کلید' => 'suggestion پیشنهاد محصول جدید' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'بسته‌ها و اشتراک‌ها', 'url' => 'admin.php?page=dastyar-subscriptions', 'کلید' => 'subscription plan پلن اشتراک بسته سرویس' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'خدمات و بسته‌ها', 'url' => 'admin.php?page=dastyar-services', 'کلید' => 'service package خدمات بسته چت زنده ترب مشاوره آپشن درخواست' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'پیامک', 'url' => 'admin.php?page=dastyar-sms', 'کلید' => 'sms otp پیامک کد' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'لاگ API', 'url' => 'admin.php?page=dastyar-logs', 'کلید' => 'log api لاگ' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'وب‌هوک‌ها', 'url' => 'admin.php?page=dastyar-webhooks', 'کلید' => 'webhook وبهوک' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'وضعیت و تنظیمات', 'url' => 'admin.php?page=dastyar-status', 'کلید' => 'status settings وضعیت تنظیمات کلی' ),
			// ---------- تامین‌کنندگان ----------
			array( 'گروه' => 'تامین‌کنندگان', 'عنوان' => 'قیمت‌گذاری تامین‌کننده', 'url' => 'admin.php?page=dsupp-pricing', 'کلید' => 'supplier price قیمت تامین' ),
			array( 'گروه' => 'تامین‌کنندگان', 'عنوان' => 'در انتظار تأیید (تامین)', 'url' => 'admin.php?page=dsupp-pending', 'کلید' => 'supplier pending تایید محصول' ),
			array( 'گروه' => 'تامین‌کنندگان', 'عنوان' => 'مرجوعی به تامین‌کننده', 'url' => 'admin.php?page=dsupp-returns', 'کلید' => 'supplier return مرجوعی' ),
			array( 'گروه' => 'تامین‌کنندگان', 'عنوان' => 'واریزی‌ها (تامین)', 'url' => 'admin.php?page=dsupp-payments', 'کلید' => 'supplier payment واریز پرداخت' ),
			array( 'گروه' => 'تامین‌کنندگان', 'عنوان' => 'کاربران تامین‌کننده', 'url' => 'admin.php?page=dsupp-users', 'کلید' => 'supplier user کاربر' ),
			// ---------- کنسول مرکز ----------
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'داشبورد کنسول', 'url' => 'admin.php?page=da-dash', 'کلید' => 'dashboard داشبورد کنسول' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'مشتری‌ها', 'url' => 'admin.php?page=da-customers', 'کلید' => 'customer مشتری برچسب رتبه' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'کیف پول', 'url' => 'admin.php?page=da-wallet', 'کلید' => 'wallet کیف پول شارژ اعتبار' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'گزارش‌ها', 'url' => 'admin.php?page=da-reports', 'کلید' => 'report گزارش نمودار csv' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'عملیات سفارش', 'url' => 'admin.php?page=da-orders', 'کلید' => 'order عملیات سفارش پیگیری چاپ' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'مالی و تسویه', 'url' => 'admin.php?page=da-finance', 'کلید' => 'finance مالی تسویه دفتر' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'سلامت پلتفرم', 'url' => 'admin.php?page=da-health', 'کلید' => 'health سلامت' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'ابزارها', 'url' => 'admin.php?page=da-tools', 'کلید' => 'tools ابزار' ),
			array( 'گروه' => 'کنسول مرکز', 'عنوان' => 'تنظیمات کنسول (کلید ماژول‌ها)', 'url' => 'admin.php?page=da-settings', 'کلید' => 'module ماژول فعال غیرفعال کنسول' ),
			// ---------- پنل فروشنده / کاتالوگ / پشتیبان ----------
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'پنل فروشنده (تنظیمات)', 'url' => 'admin.php?page=dvp_panel', 'کلید' => 'panel پنل فروشنده ورود لاگین' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'کاتالوگ', 'url' => 'admin.php?page=dct_catalog', 'کلید' => 'catalog کاتالوگ' ),
			array( 'گروه' => 'دستیار شاپ', 'عنوان' => 'پشتیبان‌گیری', 'url' => 'admin.php?page=dastyar-backup', 'کلید' => 'backup پشتیبان بکاپ' ),
			// ---------- میانبر ووکامرس ----------
			array( 'گروه' => 'ووکامرس', 'عنوان' => 'محصولات', 'url' => 'edit.php?post_type=product', 'کلید' => 'product محصول' ),
			array( 'گروه' => 'ووکامرس', 'عنوان' => 'سفارش‌ها', 'url' => $orders_url, 'کلید' => 'order سفارش' ),
			array( 'گروه' => 'ووکامرس', 'عنوان' => 'کوپن‌ها', 'url' => 'edit.php?post_type=shop_coupon', 'کلید' => 'coupon کوپن تخفیف' ),
			array( 'گروه' => 'ووکامرس', 'عنوان' => 'تنظیمات ووکامرس', 'url' => 'admin.php?page=wc-settings', 'کلید' => 'woocommerce settings تنظیمات' ),
		);

		/**
		 * افزونه‌ها/تم می‌توانند آیتم دلخواه به جعبه جستجوی سریع اضافه کنند.
		 * هر آیتم: [ 'گروه' => ..., 'عنوان' => ..., 'url' => admin.php?page=..., 'کلید' => 'کلمات کلیدی جستجو' ]
		 */
		return apply_filters( 'dastyar_quick_nav_items', $items );
	}

	public function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$data = array();
		foreach ( $this->items() as $it ) {
			$data[] = array(
				'g' => $it['گروه'],
				't' => $it['عنوان'],
				'u' => admin_url( $it['url'] ),
				'k' => $it['کلید'] ?? '',
			);
		}
		$json = wp_json_encode( $data );
		?>
		<div id="dqn-root" dir="rtl">
			<button id="dqn-fab" type="button" title="جستجوی سریع دستیار (Ctrl+K)">🔎</button>
			<div id="dqn-overlay" hidden>
				<div id="dqn-box" role="dialog" aria-modal="true">
					<div id="dqn-inputwrap">
						<input id="dqn-input" type="text" placeholder="جستجوی بخش، تنظیمات یا صفحه… (مثلاً «کیف پول» یا «پیامک»)" autocomplete="off">
						<button id="dqn-close" type="button" title="بستن" aria-label="بستن">✕</button>
					</div>
					<div id="dqn-list"></div>
					<div id="dqn-hint">↑↓ برای جابه‌جایی · Enter برای رفتن · Esc یا ✕ برای بستن</div>
				</div>
			</div>
		</div>
		<style>
			#dqn-fab{position:fixed;left:20px;bottom:20px;z-index:99998;width:48px;height:48px;border-radius:50%;border:none;background:#242536;color:#fff;font-size:20px;box-shadow:0 8px 22px rgba(0,0,0,.25);cursor:pointer}
			#dqn-fab:hover{background:#17a16d}
			#dqn-overlay{position:fixed;inset:0;background:rgba(20,21,35,.55);z-index:99999;display:none;align-items:flex-start;justify-content:center;padding-top:12vh}
			#dqn-overlay.dqn-open{display:flex}
			#dqn-box{width:min(560px,92vw);background:#fff;border-radius:14px;box-shadow:0 20px 60px rgba(0,0,0,.35);overflow:hidden;font-family:"Vazirmatn","IRANSans",Tahoma,sans-serif}
			#dqn-inputwrap{display:flex;align-items:center;border-bottom:1px solid #e8eaf2}
			#dqn-input{flex:1;min-width:0;box-sizing:border-box;border:none;padding:16px 18px;font-size:15px;outline:none;text-align:right}
			#dqn-close{flex:none;border:none;background:transparent;color:#9296a8;font-size:16px;cursor:pointer;padding:8px 14px;line-height:1}
			#dqn-close:hover{color:#dc2626}
			#dqn-list{max-height:52vh;overflow:auto}
			.dqn-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 18px;cursor:pointer;border-bottom:1px solid #f3f4f8}
			.dqn-item:last-child{border-bottom:none}
			.dqn-item.dqn-active,.dqn-item:hover{background:#f0fbf6}
			.dqn-t{font-weight:700;font-size:13.5px;color:#242536}
			.dqn-g{font-size:11px;color:#8b8fa3;background:#f2f3f8;border-radius:20px;padding:2px 10px;flex:none}
			#dqn-hint{padding:8px 18px;font-size:11px;color:#9296a8;background:#fafafe;border-top:1px solid #f3f4f8}
			#dqn-empty{padding:20px 18px;font-size:13px;color:#9296a8;text-align:center}
			html.dhm-dark #dqn-box,body.dastyar-dark #dqn-box{background:#1b1e3c}
		</style>
		<script>
		(function(){
			var DQN_ITEMS = <?php echo $json; ?>;
			var root = document.getElementById('dqn-root');
			var fab = document.getElementById('dqn-fab');
			var overlay = document.getElementById('dqn-overlay');
			var input = document.getElementById('dqn-input');
			var list = document.getElementById('dqn-list');
			var active = -1;
			var current = [];

			function norm(s){ return (s||'').toString().toLowerCase(); }

			function render(q){
				q = norm(q).trim();
				var res = !q ? DQN_ITEMS.slice(0, 12) : DQN_ITEMS.filter(function(it){
					return norm(it.t + ' ' + it.g + ' ' + it.k).indexOf(q) !== -1;
				});
				current = res;
				active = res.length ? 0 : -1;
				list.innerHTML = '';
				if (!res.length){
					var empty = document.createElement('div');
					empty.id = 'dqn-empty';
					empty.textContent = 'چیزی پیدا نشد.';
					list.appendChild(empty);
					return;
				}
				res.forEach(function(it, i){
					var row = document.createElement('div');
					row.className = 'dqn-item' + (i === active ? ' dqn-active' : '');
					row.innerHTML = '<span class="dqn-t"></span><span class="dqn-g"></span>';
					row.querySelector('.dqn-t').textContent = it.t;
					row.querySelector('.dqn-g').textContent = it.g;
					row.addEventListener('click', function(){ window.location.href = it.u; });
					row.addEventListener('mouseenter', function(){ setActive(i); });
					list.appendChild(row);
				});
			}

			function setActive(i){
				active = i;
				Array.prototype.forEach.call(list.children, function(el, idx){
					el.classList.toggle('dqn-active', idx === i);
				});
				var el = list.children[i];
				if (el && el.scrollIntoView) { el.scrollIntoView({ block: 'nearest' }); }
			}

			function isOpen(){
				return overlay.classList.contains('dqn-open');
			}
			function open(){
				overlay.hidden = false;
				overlay.classList.add('dqn-open');
				input.value = '';
				render('');
				setTimeout(function(){ input.focus(); }, 0);
			}
			function close(){
				overlay.classList.remove('dqn-open');
				overlay.hidden = true;
			}

			// وضعیت اولیه: همیشه بسته — صرفاً کلاس/ویژگی hidden برای اطمینان مضاعف هم‌گام می‌شوند
			close();

			var closeBtn = document.getElementById('dqn-close');

			fab.addEventListener('click', open);
			closeBtn.addEventListener('click', close);
			overlay.addEventListener('mousedown', function(e){ if (e.target === overlay) { close(); } });

			input.addEventListener('input', function(){ render(input.value); });
			input.addEventListener('keydown', function(e){
				if (e.key === 'Escape') { close(); }
				else if (e.key === 'ArrowDown') { e.preventDefault(); if (current.length) { setActive((active + 1) % current.length); } }
				else if (e.key === 'ArrowUp') { e.preventDefault(); if (current.length) { setActive((active - 1 + current.length) % current.length); } }
				else if (e.key === 'Enter') { e.preventDefault(); if (active > -1 && current[active]) { window.location.href = current[active].u; } }
			});

			document.addEventListener('keydown', function(e){
				var mod = e.ctrlKey || e.metaKey;
				if (mod && (e.key === 'k' || e.key === 'K')) {
					e.preventDefault();
					if (isOpen()) { close(); } else { open(); }
				} else if (isOpen() && e.key === 'Escape') {
					close();
				}
			});
		})();
		</script>
		<?php
	}
}
