<?php
/**
 * DastyarC_Support_UI — تنظیمات ظاهری حباب‌های پشتیبانی + نظارت بر گفتگوها (v1.18.0)
 *
 *  - تب «حباب‌های پشتیبانی»: جایگاه (چپ/راست، فاصله از پایین و کنار — جدا برای دسکتاپ و موبایل)،
 *    رنگ و آیکن برای حباب گفتگو و حباب تماس (هرکدام مستقل).
 *  - تب «گفتگوهای پشتیبانی»: فهرست و متن گفتگوها (فقط‌خواندنی) برای نظارت فروشنده بر پشتیبان.
 *    داده از مرکز خوانده می‌شود؛ مدت نگهداری را مرکز تعیین می‌کند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Support_UI {

	const OPT = 'dastyarc_support_ui';

	public function __construct() {
		add_action( 'admin_post_dastyarc_support_ui_save', array( $this, 'save' ) );
		add_action( 'wp_ajax_dastyarc_chats', array( $this, 'ajax_chats' ) );
	}

	/* -------------------------------------------------------------- آیکن‌ها */

	/** آیکن‌های آماده (مسیرهای SVG با stroke) */
	public static function icons() {
		return array(
			'chat'    => array( 'گفتگو', '<path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>' ),
			'bubbles' => array( 'دو حباب', '<path d="M14 9a2 2 0 0 1-2 2H7l-4 3V4a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2z" transform="translate(2 1)"/><path d="M18 9h1a2 2 0 0 1 2 2v10l-4-3h-6a2 2 0 0 1-2-2v-1"/>' ),
			'headset' => array( 'هدست', '<path d="M3 14v-2a9 9 0 0 1 18 0v2"/><path d="M21 15a2 2 0 0 1-2 2h-1v-5h1a2 2 0 0 1 2 2zM3 15a2 2 0 0 0 2 2h1v-5H5a2 2 0 0 0-2 2z"/><path d="M18 17v1a3 3 0 0 1-3 3h-2"/>' ),
			'help'    => array( 'راهنما', '<circle cx="12" cy="12" r="9.5"/><path d="M9.2 9.2a3 3 0 1 1 4.2 2.7c-.9.5-1.4 1-1.4 2"/><circle cx="12" cy="17.2" r=".6" fill="currentColor"/>' ),
			'phone'   => array( 'تلفن', '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.2a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>' ),
			'ring'    => array( 'تلفن زنگ‌خور', '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.2a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/><path d="M15 3.5a6 6 0 0 1 5.5 5.5M15 7a2.5 2.5 0 0 1 2 2"/>' ),
			'call'    => array( 'گوشی', '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>' ),
		);
	}

	public static function svg( $key, $fallback = 'chat' ) {
		$all = self::icons();
		$ic  = $all[ $key ] ?? $all[ $fallback ];
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ic[1] . '</svg>';
	}

	/* -------------------------------------------------------------- تنظیمات */

	public static function defaults() {
		return array(
			'chat'  => array( 'side' => 'left', 'dx' => 20, 'dy' => 20, 'mdx' => 12, 'mdy' => 14, 'color' => '#17a16d', 'icon' => 'chat', 'img' => '' ),
			'phone' => array( 'side' => 'left', 'dx' => 20, 'dy' => 20, 'mdx' => 12, 'mdy' => 14, 'color' => '#1f5fff', 'icon' => 'phone', 'img' => '' ),
		);
	}

	/** انواع صفحه برای قانون نمایش */
	public static function page_types() {
		return array(
			'home'     => 'صفحه‌ی اصلی',
			'shop'     => 'صفحه‌ی فروشگاه (آرشیو محصولات)',
			'taxonomy' => 'دسته‌بندی و برچسب محصولات',
			'product'  => 'صفحه‌ی تک‌محصول (همه‌ی محصولات)',
			'dproduct' => 'صفحه‌ی تک‌محصول — فقط محصولات دستیار شاپ',
			'cart'     => 'سبد خرید',
			'checkout' => 'تسویه حساب',
			'account'  => 'حساب کاربری',
			'blog'     => 'وبلاگ (نوشته‌ها و آرشیوها)',
			'pages'    => 'برگه‌های ساده (تماس، درباره ما و …)',
		);
	}

	protected static function type_match( $t ) {
		switch ( $t ) {
			case 'home':
				return is_front_page();
			case 'shop':
				return function_exists( 'is_shop' ) && is_shop();
			case 'taxonomy':
				return function_exists( 'is_product_taxonomy' ) && is_product_taxonomy();
			case 'product':
				return function_exists( 'is_product' ) && is_product();
			case 'dproduct':
				if ( ! function_exists( 'is_product' ) || ! is_product() ) {
					return false;
				}
				$id = (int) get_queried_object_id();
				return $id && get_post_meta( $id, '_dastyar_remote_id', true ) && ! get_post_meta( $id, '_dastyarc_detached', true );
			case 'cart':
				return function_exists( 'is_cart' ) && is_cart();
			case 'checkout':
				return function_exists( 'is_checkout' ) && is_checkout();
			case 'account':
				return function_exists( 'is_account_page' ) && is_account_page();
			case 'blog':
				return is_home() || is_singular( 'post' ) || is_category() || is_tag() || is_date() || is_author();
			case 'pages':
				return is_page() && ! is_front_page() && ! ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) );
		}
		return false;
	}

	/** آیا حباب‌ها باید در صفحه‌ی فعلی نمایش داده شوند؟ */
	public static function visible_here() {
		// v1.22.2 — حباب‌ها فقط در صفحهٔ تک‌محصولِ محصولات دستیار شاپ نمایش داده می‌شوند (قانون «نمایش در کدام صفحات» حذف شد)
		return (bool) self::type_match( 'dproduct' );
	}

	public static function get() {
		$d = self::defaults();
		$o = get_option( self::OPT, array() );
		$o = is_array( $o ) ? $o : array();
		$d['vis'] = array_merge( array( 'mode' => 'all', 'types' => array(), 'urls' => '' ), (array) ( $o['vis'] ?? array() ) );
		foreach ( array( 'chat', 'phone' ) as $k ) {
			$d[ $k ] = array_merge( $d[ $k ], (array) ( $o[ $k ] ?? array() ) );
		}
		return $d;
	}

	protected static function clean( $in, $def ) {
		$in    = (array) $in;
		$icons = self::icons();
		$px    = function ( $k ) use ( $in, $def ) {
			return max( 0, min( 400, (int) ( $in[ $k ] ?? $def[ $k ] ) ) );
		};
		$col = (string) ( $in['color'] ?? '' );
		return array(
			'side'  => 'right' === ( $in['side'] ?? '' ) ? 'right' : 'left',
			'dx'    => $px( 'dx' ), 'dy' => $px( 'dy' ), 'mdx' => $px( 'mdx' ), 'mdy' => $px( 'mdy' ),
			'color' => preg_match( '/^#[0-9a-fA-F]{6}$/', $col ) ? $col : $def['color'],
			'icon'  => isset( $icons[ $in['icon'] ?? '' ] ) ? (string) $in['icon'] : $def['icon'],
			'img'   => esc_url_raw( (string) ( $in['img'] ?? '' ) ),
		);
	}

	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'dastyarc_support_ui_save' );
		$d = self::defaults();
		update_option( self::OPT, array(
			'chat'  => self::clean( wp_unslash( $_POST['chat'] ?? array() ), $d['chat'] ),
			'phone' => self::clean( wp_unslash( $_POST['phone'] ?? array() ), $d['phone'] ),
		), false );
		wp_safe_redirect( DastyarC_Admin::hub_url( 'rooms', array( 'bsaved' => 1 ) ) );
		exit;
	}

	/* -------------------------------------------------- صفحه‌ی تنظیم حباب‌ها */

	public static function render_dialog() {
		wp_enqueue_media();
		$ui   = self::get();
		echo '<dialog class="dcsu-dlg" id="dcsuDlg"><div class="dcsu-h"><b>تنظیمات حباب گفتگو و تماس تلفنی</b><button type="button" class="dcsu-x" data-dcsu-close aria-label="بستن">&times;</button></div><div class="dcsu-b">';
		echo '<div class="dcsu">';
		echo '<style>.dcsu{max-width:980px;direction:rtl}.dcsu h2{margin:0 0 4px}.dcsu .box{background:#fff;border:1px solid #e6e8ef;border-radius:14px;padding:16px 18px;margin:0 0 16px}.dcsu .g{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px}.dcsu label.f{display:flex;flex-direction:column;gap:4px;font-size:12.5px;font-weight:700;color:#4b4e62}.dcsu input[type=number],.dcsu select,.dcsu input[type=text]{width:100%;padding:7px 9px;border:1px solid #dcdcde;border-radius:8px}.dcsu .ic{display:flex;flex-wrap:wrap;gap:8px}.dcsu .ic label{cursor:pointer}.dcsu .ic input{position:absolute;opacity:0}.dcsu .ic span{display:flex;flex-direction:column;align-items:center;gap:3px;width:70px;padding:9px 4px;border:2px solid #e6e8ef;border-radius:12px;font-size:11px;color:#4b4e62}.dcsu .ic svg{width:26px;height:26px}.dcsu .ic input:checked+span{border-color:var(--c,#17a16d);background:#f0faf5}.dcsu h4{margin:14px 0 8px;font-size:13px;color:#242536}.dcsu .hint{color:#8a8d9d;font-size:12.5px;line-height:1.9;margin:0 0 10px}.dcsu .pv{display:inline-flex;width:52px;height:52px;border-radius:50%;align-items:center;justify-content:center;color:#fff;vertical-align:middle;margin-inline-start:10px}.dcsu .pv svg{width:26px;height:26px}.dcsu .pv img{width:60%;height:60%;object-fit:contain}</style>';
		if ( ! empty( $_GET['bsaved'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success inline"><p>ذخیره شد. تغییرات بلافاصله روی سایت اعمال می‌شود (در صورت استفاده از کش صفحه، یک‌بار کش را پاک کنید).</p></div>';
		}
		$cfg = DastyarC_Support::config( ! empty( $_GET['refresh'] ) ); // phpcs:ignore
		$err = (string) get_option( DastyarC_Support::OPT . '_err', '' );
		echo '<div class="box"><h3 style="margin:0 0 8px">وضعیت فعلی از مرکز</h3>';
		if ( ! is_array( $cfg ) ) {
			echo '<p style="color:#a52828;margin:0">دریافت وضعیت از مرکز ممکن نیست' . ( '' !== $err ? ' — ' . esc_html( $err ) : '' ) . '. تا برقراری ارتباط، حباب‌ها نمایش داده نمی‌شوند.</p>';
		} else {
			$yn = function ( $b ) {
				return $b ? '<b style="color:#0f5132">فعال</b>' : '<b style="color:#a52828">غیرفعال</b>';
			};
			$u = function ( $t ) {
				return $t ? DastyarC_Jalali::dt( (int) $t, 'Y/m/d H:i' ) : '—';
			};
			echo '<ul style="margin:0;line-height:2">';
			echo '<li>چت آنلاین: ' . $yn( ! empty( $cfg['chat']['active'] ) ) . ' — تا ' . esc_html( $u( $cfg['chat']['until'] ?? 0 ) ) . '</li>'; // phpcs:ignore
			echo '<li>تماس تلفنی: ' . $yn( ! empty( $cfg['phone']['active'] ) ) . ( ! empty( $cfg['phone']['active'] ) ? '' : ' <span class="hint">(اگر بسته‌ی تلفنی را خریده‌اید ولی غیرفعال است، در مرکز برای آن بسته «قابلیت ویژه = تماس تلفنی» و «شماره پشتیبان» باید ثبت شده باشد)</span>' ) . '</li>'; // phpcs:ignore
			echo '<li>ساعت کاری: ' . ( ! empty( $cfg['sched']['on'] ) ? ( ! empty( $cfg['sched']['open'] ) ? 'اکنون در ساعت پاسخگویی' : 'اکنون استراحت' ) : 'همیشه فعال' ) . '</li></ul>';
		}
		echo '<p style="margin:8px 0 0"><a class="button" href="' . esc_url( DastyarC_Admin::hub_url( 'rooms', array( 'refresh' => 1, 'bubbles' => 1 ) ) ) . '">↻ دریافت دوباره از مرکز</a></p></div>';
		echo '<p class="hint">ظاهر و جایگاه حباب «گفتگوی آنلاین» و حباب «تماس تلفنی» روی سایت شما. این حباب‌ها فقط در صفحهٔ تک‌محصولِ محصولات دستیار شاپ نمایش داده می‌شوند، نه در همهٔ صفحات سایت. فونت پنجره‌ی گفتگو به‌طور خودکار از قالب سایت شما گرفته می‌شود. وقتی هر دو بسته فعال باشند، فقط حباب گفتگو نمایش داده می‌شود و دکمه‌ی «تماس تلفنی با پشتیبان» پایین پنجره‌ی گفتگو قرار می‌گیرد؛ در این حالت تنظیمات حباب گفتگو اعمال می‌شود.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dastyarc_support_ui_save' );
		echo '<input type="hidden" name="action" value="dastyarc_support_ui_save">';
		foreach ( array( 'chat' => 'حباب گفتگوی آنلاین', 'phone' => 'حباب تماس تلفنی' ) as $k => $title ) {
			$v = $ui[ $k ];
			echo '<div class="box" style="--c:' . esc_attr( $v['color'] ) . '"><h3 style="margin:0 0 8px">' . esc_html( $title ) . ' <span class="pv" id="pv_' . esc_attr( $k ) . '" style="background:' . esc_attr( $v['color'] ) . '">' . ( $v['img'] ? '<img src="' . esc_url( $v['img'] ) . '" alt="">' : self::svg( $v['icon'] ) ) . '</span></h3>'; // phpcs:ignore
			echo '<div class="g">';
			printf( '<label class="f">سمت صفحه<select name="%1$s[side]"><option value="left"%2$s>چپ</option><option value="right"%3$s>راست</option></select></label>', esc_attr( $k ), selected( $v['side'], 'left', false ), selected( $v['side'], 'right', false ) );
			printf( '<label class="f">رنگ حباب<input type="color" name="%1$s[color]" value="%2$s" data-pv="%1$s" style="width:100%%;height:36px;padding:2px"></label>', esc_attr( $k ), esc_attr( $v['color'] ) );
			echo '</div><h4>دسکتاپ (پیکسل)</h4><div class="g">';
			printf( '<label class="f">فاصله از پایین<input type="number" min="0" max="400" name="%s[dy]" value="%d"></label>', esc_attr( $k ), (int) $v['dy'] );
			printf( '<label class="f">فاصله از کنار<input type="number" min="0" max="400" name="%s[dx]" value="%d"></label>', esc_attr( $k ), (int) $v['dx'] );
			echo '</div><h4>موبایل (پیکسل — صفحه‌های تا ۶۰۰ پیکسل)</h4><div class="g">';
			printf( '<label class="f">فاصله از پایین<input type="number" min="0" max="400" name="%s[mdy]" value="%d"></label>', esc_attr( $k ), (int) $v['mdy'] );
			printf( '<label class="f">فاصله از کنار<input type="number" min="0" max="400" name="%s[mdx]" value="%d"></label>', esc_attr( $k ), (int) $v['mdx'] );
			echo '</div><h4>آیکن حباب</h4><div class="ic">';
			$list = 'chat' === $k ? array( 'chat', 'bubbles', 'headset', 'help' ) : array( 'phone', 'ring', 'call', 'headset' );
			foreach ( $list as $ik ) {
				printf( '<label><input type="radio" name="%1$s[icon]" value="%2$s"%3$s data-svg="%5$s"><span>%4$s%6$s</span></label>', esc_attr( $k ), esc_attr( $ik ), checked( $v['icon'], $ik, false ), self::svg( $ik ), esc_attr( self::svg( $ik ) ), esc_html( self::icons()[ $ik ][0] ) ); // phpcs:ignore
			}
			echo '</div>';
			printf( '<h4>آیکن اختصاصی (اختیاری)</h4><p class="hint" style="margin:0 0 6px">یک تصویر PNG/SVG با پس‌زمینه‌ی شفاف انتخاب کنید؛ جایگزین آیکن‌های بالا می‌شود. خالی = آیکن آماده.</p><div style="display:flex;gap:8px;max-width:520px"><input type="text" name="%1$s[img]" id="img_%1$s" value="%2$s" dir="ltr" placeholder="https://…"><button type="button" class="button" data-pick="%1$s">انتخاب از کتابخانه</button><button type="button" class="button" data-clear="%1$s">حذف</button></div>', esc_attr( $k ), esc_attr( $v['img'] ) );
			echo '</div>';
		}
		submit_button( 'ذخیره تنظیمات' );
		echo '</form>';
		?>
<script>
jQuery(function($){
 function pv(k){var box=$('#pv_'+k),c=$('input[name="'+k+'[color]"]').val(),img=$('#img_'+k).val(),sv=$('input[name="'+k+'[icon]"]:checked').attr('data-svg');
  box.css('background',c);box.html(img?'<img src="'+img.replace(/"/g,'')+'" alt="">':sv);box.closest('.box').css('--c',c)}
 $('.dcsu').on('input change','input',function(){var n=$(this).attr('name')||'';var m=n.match(/^(chat|phone)\[/);if(m)pv(m[1]);if(this.id&&this.id.indexOf('img_')===0)pv(this.id.slice(4))});
 $('[data-pick]').on('click',function(e){e.preventDefault();var k=$(this).data('pick'),f=wp.media({title:'آیکن حباب',library:{type:'image'},multiple:false});f.on('select',function(){$('#img_'+k).val(f.state().get('selection').first().toJSON().url).trigger('change');pv(k)});f.open()});
 $('[data-clear]').on('click',function(){var k=$(this).data('clear');$('#img_'+k).val('');pv(k)});
});
</script>
		<?php
		echo '</div></div></dialog>';
	}

	/* ----------------------------------------------- نظارت بر گفتگوها (فقط‌خواندنی) */

	public function ajax_chats() {
		check_ajax_referer( 'dastyarc_chats', 'n' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( 'thread' === $op ) {
			$res = DastyarC_Client::request( 'POST', 'support/conv', array( 'id' => (int) ( $_POST['conv'] ?? 0 ), 'after' => (int) ( $_POST['after'] ?? 0 ) ), array(), 12 );
		} else {
			$res = DastyarC_Client::request( 'GET', 'support/convs', null, array(), 12 );
		}
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( $res->get_error_message() );
		}
		wp_send_json_success( $res );
	}

	public static function render_chats() {
		$nonce = wp_create_nonce( 'dastyarc_chats' );
		?>
<style>
#dcc{--g:#17a16d;--gd:#12875c;--l:#e6e8ef;--m:#8a8d9d;--n:#242536;direction:rtl;max-width:1180px;font-family:inherit}
#dcc *{box-sizing:border-box}
#dcc .hd h2{margin:0 0 4px;font-size:20px;color:var(--n)}#dcc .hd p{margin:0 0 14px;color:var(--m);font-size:13px;line-height:1.9}
#dcc .shell{display:grid;grid-template-columns:320px 1fr;background:#fff;border:1px solid var(--l);border-radius:16px;overflow:hidden;height:calc(100vh - 230px);min-height:480px}
#dcc .side{border-inline-end:1px solid var(--l);display:flex;flex-direction:column;min-height:0;background:#fafbfc}
#dcc .side h3{margin:0;padding:12px 14px 6px;font-size:14px;color:var(--n)}
#dcc .list{overflow:auto;flex:1;padding:0 8px 10px}
#dcc .grp{font-size:11.5px;font-weight:800;color:var(--m);margin:12px 6px 6px;display:flex;align-items:center;gap:8px}
#dcc .grp:after{content:"";flex:1;height:1px;background:var(--l)}#dcc .grp b{background:var(--g);color:#fff;border-radius:99px;padding:1px 8px;font-size:11px}
#dcc .it{display:block;width:100%;text-align:right;background:#fff;border:1px solid var(--l);border-radius:12px;padding:9px 11px;margin-bottom:6px;cursor:pointer;font-family:inherit}
#dcc .it:hover{border-color:var(--g)}#dcc .it.on{border-color:var(--g);box-shadow:0 0 0 2px rgba(23,161,109,.18)}
#dcc .r1{display:flex;justify-content:space-between;gap:8px;font-size:13px;font-weight:800;color:var(--n)}
#dcc .r2{font-size:11.5px;color:var(--g);margin-top:2px;direction:ltr;text-align:right;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#dcc .r3{font-size:12px;color:var(--m);margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#dcc .dot{width:8px;height:8px;border-radius:50%;background:#c9ccd6;display:inline-block;margin-inline-end:6px}#dcc .dot.live{background:#22c55e}
#dcc .main{display:flex;flex-direction:column;min-height:0}
#dcc .empty{margin:auto;color:var(--m);text-align:center;font-size:14px;line-height:2;padding:20px}
#dcc .top{padding:12px 16px;border-bottom:1px solid var(--l);background:#fff;font-size:12.5px;line-height:1.9;color:#4b4e62}
#dcc .top .who{font-size:15px;font-weight:800;color:var(--n)}
#dcc .chip{display:inline-block;background:#e8f7f0;color:#0f5132;border-radius:99px;padding:2px 10px;font-size:11.5px;font-weight:800;margin-inline-start:6px}
#dcc .top a{color:var(--gd);text-decoration:none;direction:ltr;unicode-bidi:plaintext;word-break:break-all}
#dcc .msgs{flex:1;overflow:auto;padding:16px;display:flex;flex-direction:column;gap:8px;background:#f6f7fa}
#dcc .m{max-width:78%;padding:9px 13px;border-radius:14px;font-size:13.5px;line-height:1.9;white-space:pre-wrap;word-break:break-word}
#dcc .m.v{align-self:flex-start;background:#fff;border:1px solid var(--l);border-start-start-radius:4px}
#dcc .m.a{align-self:flex-end;background:var(--g);color:#fff;border-end-end-radius:4px}
#dcc .m small{display:block;font-size:10.5px;opacity:.7;margin-top:2px}
#dcc .ro{padding:9px 14px;background:#fff4d6;color:#7a5600;font-size:12.5px;text-align:center}
#dcc .back{display:none;margin:8px 10px;background:#fff;border:1px solid var(--l);border-radius:9px;padding:6px 12px;font-family:inherit;cursor:pointer}
@media(max-width:900px){#dcc .shell{grid-template-columns:1fr;height:auto;min-height:0}#dcc .list{max-height:60vh}#dcc .main{display:none;min-height:70vh}#dcc.thr .side{display:none}#dcc.thr .main{display:flex}#dcc .back{display:inline-block;align-self:flex-start}}
</style>
<div id="dcc">
	<div class="hd"><h2>گفتگوهای پشتیبانی</h2><p>گفتگوهای کاربران سایت شما با پشتیبان دستیار را اینجا ببینید (فقط مشاهده — امکان پاسخ ندارید). مدت نگهداری گفتگوها را مرکز دستیار تعیین می‌کند و پس از آن به‌صورت خودکار حذف می‌شوند.</p></div>
	<div class="shell">
		<aside class="side"><h3>💬 گفتگوها</h3><div class="list" id="dccList"><p class="empty">در حال بارگذاری…</p></div></aside>
		<section class="main" id="dccMain"><div class="empty">یک گفتگو را از فهرست انتخاب کنید.</div></section>
	</div>
</div>
<script>
(function(){
var AJ=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,N=<?php echo wp_json_encode( $nonce ); ?>;
var $=function(s){return document.querySelector(s)},root=$('#dcc'),convs=[],roles={},cur=0,last=0;
function post(d){var f=new URLSearchParams();f.append('action','dastyarc_chats');f.append('n',N);for(var k in d)f.append(k,d[k]);return fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()})}
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML}
function fa(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})}
function tm(t){var d=new Date(t*1000);return fa(d.toLocaleDateString('fa-IR'))+' '+fa(('0'+d.getHours()).slice(-2)+':'+('0'+d.getMinutes()).slice(-2))}
function renderList(){var by={admin:[],customer:[],guest:[]};convs.forEach(function(c){(by[c.role]||by.guest).push(c)});var h='';
 ['admin','customer','guest'].forEach(function(r){var a=by[r];if(!a.length)return;h+='<div class="grp">'+esc(roles[r]||r)+' <b>'+fa(a.length)+'</b></div>';
  a.forEach(function(c){h+='<button type="button" class="it'+(c.id===cur?' on':'')+'" data-id="'+c.id+'"><div class="r1"><span><i class="dot'+(c.live?' live':'')+'"></i>'+esc(c.name)+'</span><small style="color:#8a8d9d;font-weight:500">'+tm(c.t)+'</small></div><div class="r2">'+esc(c.host)+'</div><div class="r3">'+(c.page_title?esc(c.page_title)+' — ':'')+esc(c.last)+'</div></button>'})});
 $('#dccList').innerHTML=h||'<p class="empty">هنوز گفتگویی ثبت نشده است.</p>'}
function loadList(){post({op:'list'}).then(function(r){if(!r.success){$('#dccList').innerHTML='<p class="empty">'+esc(typeof r.data==='string'?r.data:'دریافت از مرکز ممکن نشد.')+'</p>';return}convs=r.data.convs||[];roles=r.data.roles||{};renderList()}).catch(function(){})}
function open(id){cur=id;last=0;root.classList.add('thr');renderList();$('#dccMain').innerHTML='<button class="back" type="button" id="dccBack">→ بازگشت به فهرست</button><div class="top" id="dccTop"></div><div class="msgs" id="dccMsgs"></div><div class="ro">حالت نظارت — فقط‌خواندنی</div>';$('#dccBack').onclick=function(){root.classList.remove('thr');cur=0;renderList()};thread()}
function thread(){if(!cur)return;var id=cur;post({op:'thread',conv:id,after:last}).then(function(r){if(!r.success||id!==cur)return;var c=r.data.conv;$('#dccTop').innerHTML='<div class="who"><i class="dot'+(c.live?' live':'')+'"></i>'+esc(c.name)+'<span class="chip">'+esc(roles[c.role]||c.role)+'</span></div>در صفحه: <b>'+esc(c.page_title||'—')+'</b> '+(c.page_url?'<a href="'+esc(c.page_url)+'" target="_blank" rel="noopener">'+esc(c.page_url)+'</a>':'');var box=$('#dccMsgs');if(!box)return;var near=box.scrollHeight-box.scrollTop-box.clientHeight<80,first=last===0;r.data.messages.forEach(function(m){if(m.id>last){last=m.id;box.insertAdjacentHTML('beforeend','<div class="m '+m.from+'">'+(m.from==='a'&&m.agent?'<small style="margin:0 0 3px">'+esc(m.agent)+'</small>':'')+esc(m.body)+'<small>'+tm(m.t)+'</small></div>')}});if(first||near)box.scrollTop=box.scrollHeight})}
document.addEventListener('click',function(e){var b=e.target.closest('#dccList .it');if(b)open(parseInt(b.getAttribute('data-id'),10))});
loadList();setInterval(loadList,10000);setInterval(thread,5000);
})();
</script>
		<?php
	}
}
