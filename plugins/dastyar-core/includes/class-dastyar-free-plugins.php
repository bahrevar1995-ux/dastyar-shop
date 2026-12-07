<?php
/**
 * Dastyar_Free_Plugins — «افزونه‌های رایگان» (v1.12.3)
 *
 * صفحه عمومی در سایت مرکز که افزونه‌های هدیه به فروشنده‌ها را با آیکون/نام/توضیحات معرفی می‌کند.
 * دانلود هر افزونه فقط پس از تایید شماره تماس با کد پیامکی (همان زیرساخت OTP موجود — Dastyar_Sms)
 * فعال می‌شود؛ لینک دانلود واقعی هیچ‌جا قبل از تایید نمایش داده نمی‌شود.
 *
 * مدیریت از یک بخش کاملاً جدا در پیشخوان («افزونه‌های رایگان» — منوی سطح‌بالای مستقل) انجام می‌شود:
 * هر افزونه یک نوشته استاندارد وردپرس است — عنوان=نام، تصویر شاخص=آیکون، محتوا=توضیحات،
 * + یک متاباکس برای فایل/لینک دانلود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Free_Plugins {

	const CPT          = 'dastyar_free_plugin';
	const PAGE_OPTION  = 'dastyar_fp_page_id';
	const META_FILE_ID = '_dastyar_fp_file_id';   // شناسه پیوست (فایل zip آپلودشده)
	const META_URL     = '_dastyar_fp_file_url';  // یا لینک مستقیم خارجی
	const META_DL_LOG  = '_dastyar_fp_downloads'; // [{phone, at}] — حداکثر ۲۰۰ رکورد آخر

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_page' ), 20 );
		add_shortcode( 'dastyar_free_plugins', array( $this, 'shortcode' ) );

		add_action( 'add_meta_boxes', array( $this, 'meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( $this, 'save_meta' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );

		// دانلود عمومی گیت‌شده با تایید پیامکی — بدون نیاز به ورود
		add_action( 'wp_ajax_dastyar_fp_send_code', array( __CLASS__, 'ajax_send_code' ) );
		add_action( 'wp_ajax_nopriv_dastyar_fp_send_code', array( __CLASS__, 'ajax_send_code' ) );
		add_action( 'wp_ajax_dastyar_fp_verify_code', array( __CLASS__, 'ajax_verify_code' ) );
		add_action( 'wp_ajax_nopriv_dastyar_fp_verify_code', array( __CLASS__, 'ajax_verify_code' ) );
		add_action( 'admin_post_dastyar_fp_download', array( __CLASS__, 'handle_download' ) );
		add_action( 'admin_post_nopriv_dastyar_fp_download', array( __CLASS__, 'handle_download' ) );
	}

	/* ------------------------------------------------------------------
	 * نوع نوشته + منوی مستقل پیشخوان
	 * ---------------------------------------------------------------- */

	public static function register_cpt() {
		register_post_type( self::CPT, array(
			'label'               => 'افزونه‌های رایگان',
			'labels'              => array(
				'name'               => 'افزونه‌های رایگان',
				'singular_name'      => 'افزونه رایگان',
				'add_new'            => 'افزودن افزونه',
				'add_new_item'       => 'افزودن افزونه رایگان جدید',
				'edit_item'          => 'ویرایش افزونه رایگان',
				'all_items'          => 'همه افزونه‌ها',
				'menu_name'          => 'افزونه‌های رایگان',
				'featured_image'     => 'آیکون افزونه',
				'set_featured_image' => 'انتخاب آیکون',
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true, // (v1.12.3) بخش کاملاً مستقل — نه زیرمنوی «دستیار شاپ»
			'menu_icon'           => 'dashicons-download',
			'menu_position'       => 58,
			'supports'            => array( 'title', 'editor', 'thumbnail' ),
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'has_archive'         => false,
			'rewrite'             => false,
			'exclude_from_search' => true,
			// (v1.12.4) فعال‌سازی REST برای این نوع نوشته — بدون این، ادیتور کلاسیک/متاباکس‌ها
			// تصویر شاخص را با فراخوانی‌های media قدیمی مدیریت می‌کنند و پاپ‌آپ «افزودن رسانه»
			// دقیقاً مثل پیش‌فرض وردپرس (که با REST کار می‌کند) رفتار نمی‌کند.
			'show_in_rest'        => true,
			'rest_base'           => 'dastyar-free-plugins',
		) );
	}

	public function meta_boxes() {
		add_meta_box( 'dastyar_fp_download', '📦 فایل دانلود', array( $this, 'download_metabox' ), self::CPT, 'normal', 'high' );
	}

	public function download_metabox( $post ) {
		wp_nonce_field( 'dastyar_fp_save', 'dastyar_fp_nonce' );
		wp_enqueue_media();
		$file_id  = (int) get_post_meta( $post->ID, self::META_FILE_ID, true );
		$file_url = (string) get_post_meta( $post->ID, self::META_URL, true );
		$file_src = $file_id ? wp_get_attachment_url( $file_id ) : '';
		?>
		<p class="description" style="margin-top:0">یکی از دو روش زیر را پر کنید — اگر «آپلود فایل» پر باشد، در اولویت دانلود قرار می‌گیرد.</p>
		<p>
			<label><strong>آپلود فایل (zip):</strong></label><br>
			<input type="hidden" name="dastyar_fp_file_id" id="dastyar_fp_file_id" value="<?php echo (int) $file_id; ?>">
			<button type="button" class="button" id="dastyar_fp_pick">انتخاب/آپلود فایل</button>
			<button type="button" class="button" id="dastyar_fp_clear" style="<?php echo $file_id ? '' : 'display:none'; ?>">حذف فایل</button>
			<span id="dastyar_fp_filename" style="margin-right:8px;color:#2271b1">
				<?php echo $file_src ? esc_html( wp_basename( $file_src ) ) : ''; ?>
			</span>
		</p>
		<p>
			<label for="dastyar_fp_file_url"><strong>یا لینک مستقیم دانلود (خارجی):</strong></label><br>
			<input type="url" name="dastyar_fp_file_url" id="dastyar_fp_file_url" class="large-text" value="<?php echo esc_attr( $file_url ); ?>" placeholder="https://example.com/plugin.zip" style="direction:ltr">
		</p>
		<script>
		jQuery(function($){
			var frame;
			$('#dastyar_fp_pick').on('click', function(e){
				e.preventDefault();
				if (frame) { frame.open(); return; }
				frame = wp.media({ title: 'انتخاب فایل افزونه', library: { type: '' }, multiple: false, button: { text: 'انتخاب' } });
				frame.on('select', function(){
					var att = frame.state().get('selection').first().toJSON();
					$('#dastyar_fp_file_id').val(att.id);
					$('#dastyar_fp_filename').text(att.filename || att.title || '');
					$('#dastyar_fp_clear').show();
				});
				frame.open();
			});
			$('#dastyar_fp_clear').on('click', function(){
				$('#dastyar_fp_file_id').val('');
				$('#dastyar_fp_filename').text('');
				$(this).hide();
			});
		});
		</script>
		<?php
		$log = (array) get_post_meta( $post->ID, self::META_DL_LOG, true );
		if ( $log ) {
			echo '<hr><p><strong>آخرین دانلودها (' . (int) count( $log ) . ' مورد):</strong></p>';
			echo '<div style="max-height:180px;overflow:auto;border:1px solid #dcdcde;border-radius:4px;padding:6px 10px">';
			foreach ( array_slice( array_reverse( $log ), 0, 30 ) as $row ) {
				printf( '<div style="font-size:12.5px;padding:2px 0;direction:ltr;text-align:right">%s — %s</div>', esc_html( (string) ( $row['phone'] ?? '' ) ), esc_html( (string) ( $row['at'] ?? '' ) ) );
			}
			echo '</div>';
		}
	}

	public function save_meta( $post_id ) {
		if ( ! isset( $_POST['dastyar_fp_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['dastyar_fp_nonce'] ), 'dastyar_fp_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, self::META_FILE_ID, absint( $_POST['dastyar_fp_file_id'] ?? 0 ) );
		update_post_meta( $post_id, self::META_URL, esc_url_raw( wp_unslash( (string) ( $_POST['dastyar_fp_file_url'] ?? '' ) ) ) );
	}

	public function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['dastyar_fp_downloads'] = 'تعداد دانلود';
			}
		}
		return $new;
	}

	public function column_content( $col, $post_id ) {
		if ( 'dastyar_fp_downloads' === $col ) {
			echo (int) count( (array) get_post_meta( $post_id, self::META_DL_LOG, true ) );
		}
	}

	public function enqueue_admin( $hook ) {
		// فقط برای استایل ساده ستون — چیزی لازم نیست فعلاً
	}

	/* ------------------------------------------------------------------
	 * برگه عمومی «افزونه‌های رایگان»
	 * ---------------------------------------------------------------- */

	public static function ensure_page() {
		try {
			if ( ! function_exists( 'wp_insert_post' ) ) {
				return;
			}
			$page_id = (int) get_option( self::PAGE_OPTION );
			if ( $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id ) ) {
				return;
			}
			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_title'   => 'افزونه‌های رایگان',
					'post_name'    => 'free-plugins',
					'post_status'  => 'publish',
					'post_content' => '[dastyar_free_plugins]',
				),
				true
			);
			if ( $page_id && ! is_wp_error( $page_id ) ) {
				update_option( self::PAGE_OPTION, $page_id );
			}
		} catch ( \Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->log( 'error', 'Free-plugins page creation failed: ' . $e->getMessage(), array( 'source' => 'dastyar-core' ) );
			}
		}
	}

	public function shortcode() {
		$items = get_posts( array(
			'post_type'      => self::CPT,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
		) );

		ob_start();
		?>
		<div class="dhm-home dastyar-fp-wrap">
			<div class="dastyar-fp-hero">
				<h2>افزونه‌های رایگان</h2>
				<p>هدیه ما به فروشنده‌های دستیار شاپ — برای دانلود، فقط شماره تماس‌تان را تایید کنید.</p>
			</div>

			<?php if ( ! $items ) : ?>
				<p style="text-align:center;color:var(--dhm-muted)">فعلاً افزونه‌ای برای دانلود ثبت نشده است.</p>
			<?php else : ?>
				<div class="dastyar-fp-grid">
					<?php foreach ( $items as $p ) :
						$icon = get_the_post_thumbnail_url( $p->ID, 'thumbnail' ) ?: '';
						?>
						<div class="dastyar-fp-card" data-plugin-id="<?php echo (int) $p->ID; ?>">
							<div class="dastyar-fp-icon"><?php echo $icon ? '<img src="' . esc_url( $icon ) . '" alt="">' : '🧩'; ?></div>
							<h3><?php echo esc_html( get_the_title( $p ) ); ?></h3>
							<div class="dastyar-fp-desc"><?php echo wp_kses_post( wpautop( get_the_content( null, false, $p ) ) ); ?></div>
							<button type="button" class="dhm-btn dhm-btn-primary dastyar-fp-open">دانلود رایگان</button>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<!-- مودال تایید شماره تماس -->
			<div class="dastyar-fp-modal" id="dastyar-fp-modal" style="display:none">
				<div class="dastyar-fp-modal-box">
					<button type="button" class="dastyar-fp-close">×</button>
					<div class="dastyar-fp-step" data-step="phone">
						<h3>تایید شماره تماس</h3>
						<p class="description">برای دریافت لینک دانلود، شماره موبایلتان را وارد کنید تا کد تایید برایتان پیامک شود.</p>
						<input type="tel" id="dastyar-fp-phone" placeholder="مثلاً 0912xxxxxxx" inputmode="tel" dir="ltr">
						<button type="button" class="dhm-btn dhm-btn-primary" id="dastyar-fp-send">دریافت کد</button>
						<p class="dastyar-fp-msg" id="dastyar-fp-msg-1"></p>
					</div>
					<div class="dastyar-fp-step" data-step="code" style="display:none">
						<h3>کد تایید را وارد کنید</h3>
						<p class="description">کد ۵ رقمی پیامک‌شده را وارد کنید (تا ۲ دقیقه معتبر است).</p>
						<input type="text" id="dastyar-fp-code" maxlength="5" inputmode="numeric" placeholder="•••••" dir="ltr" style="text-align:center;letter-spacing:6px;font-size:20px">
						<button type="button" class="dhm-btn dhm-btn-primary" id="dastyar-fp-verify">تایید و دریافت لینک</button>
						<p class="dastyar-fp-msg" id="dastyar-fp-msg-2"></p>
					</div>
					<div class="dastyar-fp-step" data-step="done" style="display:none">
						<h3>✔ آماده است</h3>
						<p class="description">لینک دانلود فعال شد.</p>
						<a href="#" class="dhm-btn dhm-btn-primary" id="dastyar-fp-link" target="_blank">دانلود فایل</a>
					</div>
				</div>
			</div>
		</div>
		<?php echo self::styles(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<script>
		(function(){
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce   = <?php echo wp_json_encode( wp_create_nonce( 'dastyar_fp_nonce' ) ); ?>;
			var modal   = document.getElementById('dastyar-fp-modal');
			var curId   = 0;

			function showStep(name){
				modal.querySelectorAll('.dastyar-fp-step').forEach(function(s){
					s.style.display = (s.getAttribute('data-step') === name) ? '' : 'none';
				});
			}
			function post(action, data){
				var fd = new FormData();
				fd.append('action', action);
				fd.append('nonce', nonce);
				for (var k in data) { fd.append(k, data[k]); }
				return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function(r){ return r.json(); });
			}

			document.querySelectorAll('.dastyar-fp-open').forEach(function(btn){
				btn.addEventListener('click', function(){
					curId = parseInt(btn.closest('.dastyar-fp-card').getAttribute('data-plugin-id'), 10);
					document.getElementById('dastyar-fp-phone').value = '';
					document.getElementById('dastyar-fp-code').value = '';
					document.getElementById('dastyar-fp-msg-1').textContent = '';
					document.getElementById('dastyar-fp-msg-2').textContent = '';
					showStep('phone');
					modal.style.display = 'flex';
				});
			});
			modal.querySelector('.dastyar-fp-close').addEventListener('click', function(){ modal.style.display = 'none'; });
			modal.addEventListener('click', function(e){ if (e.target === modal) { modal.style.display = 'none'; } });

			document.getElementById('dastyar-fp-send').addEventListener('click', function(){
				var phone = document.getElementById('dastyar-fp-phone').value.trim();
				var msg = document.getElementById('dastyar-fp-msg-1');
				msg.textContent = 'در حال ارسال...';
				post('dastyar_fp_send_code', { phone: phone, plugin_id: curId }).then(function(res){
					if (res.success) {
						msg.textContent = '';
						showStep('code');
					} else {
						msg.textContent = (res.data && res.data.message) || 'خطا رخ داد.';
					}
				});
			});

			document.getElementById('dastyar-fp-verify').addEventListener('click', function(){
				var phone = document.getElementById('dastyar-fp-phone').value.trim();
				var code  = document.getElementById('dastyar-fp-code').value.trim();
				var msg   = document.getElementById('dastyar-fp-msg-2');
				msg.textContent = 'در حال بررسی...';
				post('dastyar_fp_verify_code', { phone: phone, code: code, plugin_id: curId }).then(function(res){
					if (res.success && res.data && res.data.url) {
						msg.textContent = '';
						var link = document.getElementById('dastyar-fp-link');
						link.href = res.data.url;
						showStep('done');
						window.location.href = res.data.url;
					} else {
						msg.textContent = (res.data && res.data.message) || 'کد نادرست است.';
					}
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	protected static function styles() {
		// (v1.12.4) بازطراحی گرافیک صفحه — هماهنگ با تم دستیار (فونت Vazirmatn، رنگ‌ها و
		// دکمه‌های اصلی .dhm-btn/.dhm-btn-primary از assets/main.css قالب، به‌جای دکمه/رنگ اختصاصی قبلی
		// که با بقیه سایت هم‌خوان نبود).
		return '<style>
			.dastyar-fp-wrap{
				--dhm-green:#17a16d;--dhm-green-dark:#12875c;--dhm-mint:#2fce96;
				--dhm-navy:#242536;--dhm-line:#e8eaf2;--dhm-bg:#f6f8fb;--dhm-text:#2b2c3a;--dhm-muted:#6b6e84;
				max-width:1080px;margin:0 auto;padding:8px 4px 4px;
				font-family:"Vazirmatn","IRANSans",Tahoma,sans-serif;color:var(--dhm-text)
			}
			.dastyar-fp-hero{text-align:center;max-width:640px;margin:0 auto 36px}
			.dastyar-fp-hero h2{font-size:26px;font-weight:900;color:var(--dhm-navy);margin:0 0 10px}
			.dastyar-fp-hero p{color:var(--dhm-muted);font-size:14px;margin:0;line-height:1.9}
			.dastyar-fp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:20px}
			.dastyar-fp-card{
				border:1px solid var(--dhm-line);border-radius:18px;padding:24px 20px;text-align:center;
				background:#fff;box-shadow:0 14px 38px rgba(36,37,54,.07);
				transition:transform .2s ease,box-shadow .2s ease
			}
			.dastyar-fp-card:hover{transform:translateY(-4px);box-shadow:0 18px 44px rgba(36,37,54,.12)}
			.dastyar-fp-icon{
				width:64px;height:64px;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;
				font-size:32px;border-radius:16px;background:linear-gradient(135deg,rgba(23,161,109,.12),rgba(47,206,150,.12));
				overflow:hidden
			}
			.dastyar-fp-icon img{width:100%;height:100%;object-fit:cover;border-radius:16px}
			.dastyar-fp-card h3{margin:0 0 8px;font-size:15.5px;font-weight:800;color:var(--dhm-navy)}
			.dastyar-fp-desc{font-size:13px;color:var(--dhm-muted);margin-bottom:18px;min-height:36px;line-height:1.8}
			.dastyar-fp-card .dhm-btn{width:100%;justify-content:center}
			.dastyar-fp-modal{position:fixed;inset:0;background:rgba(24,26,38,.55);backdrop-filter:blur(2px);z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px}
			.dastyar-fp-modal-box{
				background:#fff;border-radius:20px;padding:30px 24px;max-width:360px;width:100%;
				position:relative;text-align:center;box-shadow:0 24px 60px rgba(20,20,30,.25);
				font-family:"Vazirmatn","IRANSans",Tahoma,sans-serif
			}
			.dastyar-fp-modal-box h3{color:var(--dhm-navy);font-size:17px;font-weight:800;margin:0 0 8px}
			.dastyar-fp-modal-box .description{color:var(--dhm-muted);font-size:12.5px;margin:0 0 14px;line-height:1.8}
			.dastyar-fp-close{position:absolute;top:12px;left:14px;background:none;border:0;font-size:20px;cursor:pointer;color:var(--dhm-muted);line-height:1}
			.dastyar-fp-modal input{width:100%;padding:11px 14px;border:1.5px solid var(--dhm-line);border-radius:12px;margin:0 0 14px;font-family:inherit;font-size:14px;box-sizing:border-box}
			.dastyar-fp-modal input:focus{outline:none;border-color:var(--dhm-green)}
			.dastyar-fp-modal .dhm-btn{width:100%;justify-content:center}
			.dastyar-fp-msg{font-size:12.5px;color:#c81e38;min-height:16px;margin:10px 0 0}

			/* (v1.12.6) دارک‌مود — هماهنگ با html.dhm-dark سراسری قالب؛ متغیرهای --dhm-* خودکار
			   از .dhm-home تیره می‌آیند، اینجا فقط پس‌زمینه/بردرهای هاردکد سفید را می‌پوشانیم. */
			html.dhm-dark .dastyar-fp-card{background:#1b1e3c;border-color:#2e3252;box-shadow:0 10px 30px rgba(0,0,0,.22)}
			html.dhm-dark .dastyar-fp-icon{background:linear-gradient(135deg,rgba(47,206,150,.16),rgba(47,206,150,.08))}
			html.dhm-dark .dastyar-fp-modal{background:rgba(6,7,18,.65)}
			html.dhm-dark .dastyar-fp-modal-box{background:#1b1e3c;box-shadow:0 24px 60px rgba(0,0,0,.5)}
			html.dhm-dark .dastyar-fp-modal input{background:#14173a;border-color:#343958;color:#dfe3f6}
			html.dhm-dark .dastyar-fp-modal input::placeholder{color:#7e86ab}
			html.dhm-dark .dastyar-fp-msg{color:#ff8a9b}
		</style>';
	}

	/* ------------------------------------------------------------------
	 * OTP — ارسال/تایید کد (همان زیرساخت پیامکی مرکز، بدون نیاز به حساب کاربری)
	 * ---------------------------------------------------------------- */

	protected static function otp_key( $phone ) {
		return 'dastyar_fp_otp_' . md5( $phone );
	}

	public static function ajax_send_code() {
		check_ajax_referer( 'dastyar_fp_nonce', 'nonce' );

		$plugin_id = absint( $_POST['plugin_id'] ?? 0 );
		if ( ! $plugin_id || self::CPT !== get_post_type( $plugin_id ) || 'publish' !== get_post_status( $plugin_id ) ) {
			wp_send_json_error( array( 'message' => 'افزونه یافت نشد.' ) );
		}
		if ( ! class_exists( 'Dastyar_Sms' ) || ! Dastyar_Sms::ready() || '' === trim( (string) Dastyar_Sms::get( 'pattern_otp', '' ) ) ) {
			wp_send_json_error( array( 'message' => 'سامانه پیامکی فعلاً در دسترس نیست؛ لطفاً بعداً تلاش کنید.' ) );
		}

		$phone = Dastyar_Sms::normalize_local( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
		if ( strlen( $phone ) < 11 || '09' !== substr( $phone, 0, 2 ) ) {
			wp_send_json_error( array( 'message' => 'شماره موبایل معتبر نیست (مثلاً 09123456789).' ) );
		}

		$rate_key = self::otp_key( $phone ) . '_rate';
		if ( get_transient( $rate_key ) ) {
			wp_send_json_error( array( 'message' => 'کمی صبر کنید و دوباره تلاش کنید.' ) );
		}

		$code = (string) wp_rand( 10000, 99999 );
		set_transient( self::otp_key( $phone ), array(
			'hash'     => wp_hash( $code . '|' . $phone ),
			'attempts' => 0,
		), 120 );
		set_transient( $rate_key, 1, 60 );

		$sent = Dastyar_Sms::send_pattern(
			$phone,
			(string) Dastyar_Sms::get( 'pattern_otp', '' ),
			array( 'code' => $code ),
			(string) Dastyar_Sms::get( 'vars_otp', 'code=%code%' )
		);
		if ( true !== $sent ) {
			delete_transient( self::otp_key( $phone ) );
			delete_transient( $rate_key );
			wp_send_json_error( array( 'message' => 'ارسال پیامک ناموفق بود؛ چند لحظه دیگر دوباره تلاش کنید.' ) );
		}
		wp_send_json_success( array( 'message' => 'کد ارسال شد.' ) );
	}

	public static function ajax_verify_code() {
		check_ajax_referer( 'dastyar_fp_nonce', 'nonce' );

		$plugin_id = absint( $_POST['plugin_id'] ?? 0 );
		$phone     = Dastyar_Sms::normalize_local( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
		$code      = preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['code'] ?? '' ) );

		if ( ! $plugin_id || self::CPT !== get_post_type( $plugin_id ) ) {
			wp_send_json_error( array( 'message' => 'افزونه یافت نشد.' ) );
		}

		$data = get_transient( self::otp_key( $phone ) );
		if ( ! is_array( $data ) || empty( $data['hash'] ) ) {
			wp_send_json_error( array( 'message' => 'کد منقضی شده؛ دوباره «دریافت کد» را بزنید.' ) );
		}
		$attempts = (int) ( $data['attempts'] ?? 0 );
		if ( $attempts >= 5 ) {
			delete_transient( self::otp_key( $phone ) );
			wp_send_json_error( array( 'message' => 'تلاش ناموفق زیاد بود؛ دوباره کد بگیرید.' ) );
		}
		$data['attempts'] = $attempts + 1;
		set_transient( self::otp_key( $phone ), $data, 120 );

		if ( '' === $code || ! hash_equals( (string) $data['hash'], wp_hash( $code . '|' . $phone ) ) ) {
			wp_send_json_error( array( 'message' => 'کد واردشده درست نیست.' ) );
		}
		delete_transient( self::otp_key( $phone ) );

		// توکن یک‌بارمصرف دانلود (۱۰ دقیقه اعتبار)
		$token = wp_generate_password( 32, false );
		set_transient( 'dastyar_fp_dl_' . $token, array( 'plugin_id' => $plugin_id, 'phone' => $phone ), 10 * MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array( 'action' => 'dastyar_fp_download', 'plugin_id' => $plugin_id, 'token' => $token ),
			admin_url( 'admin-post.php' )
		);
		wp_send_json_success( array( 'url' => $url ) );
	}

	/** استریم/ریدایرکت فایل دانلود پس از تایید موفق — توکن یک‌بارمصرف است */
	public static function handle_download() {
		$plugin_id = absint( $_GET['plugin_id'] ?? 0 );
		$token     = sanitize_text_field( (string) ( $_GET['token'] ?? '' ) );
		$key       = 'dastyar_fp_dl_' . $token;
		$data      = $token ? get_transient( $key ) : false;

		if ( ! is_array( $data ) || (int) ( $data['plugin_id'] ?? 0 ) !== $plugin_id ) {
			wp_die( 'لینک دانلود نامعتبر یا منقضی شده است؛ لطفاً دوباره شماره تماس‌تان را تایید کنید.' );
		}
		delete_transient( $key ); // یک‌بارمصرف

		$file_id  = (int) get_post_meta( $plugin_id, self::META_FILE_ID, true );
		$file_url = (string) get_post_meta( $plugin_id, self::META_URL, true );
		$target   = $file_id ? wp_get_attachment_url( $file_id ) : $file_url;

		if ( ! $target ) {
			wp_die( 'فایلی برای این افزونه ثبت نشده است.' );
		}

		// ثبت لاگ دانلود (حداکثر ۲۰۰ رکورد آخر روی خود نوشته)
		$log   = (array) get_post_meta( $plugin_id, self::META_DL_LOG, true );
		$log[] = array( 'phone' => (string) ( $data['phone'] ?? '' ), 'at' => current_time( 'Y/m/d H:i' ) );
		if ( count( $log ) > 200 ) {
			$log = array_slice( $log, -200 );
		}
		update_post_meta( $plugin_id, self::META_DL_LOG, $log );

		wp_redirect( $target ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}
}
