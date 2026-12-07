<?php
/**
 * Dastyar_Trend_Media — تب «رسانه‌های ترند» در صفحه ویرایش تکی محصول (سایت مرکزی).
 *
 * مدیر مرکز روی هر محصول می‌تواند «ویدیوهای ترند» و «عکس‌های اختصاصی (غیر ژورنالی)» آپلود کند
 * تا فروشنده‌ها از پنل خودشان (دستیار کانکتور) در صورت درخواست مشتری، آن‌ها را دانلود و ارائه بدهند.
 *
 * ذخیره‌سازی: دو متای جدا روی خود محصول (نه وارییشن):
 * - _dastyar_trend_videos  (آرایه‌ای از شناسه پیوست‌ها)
 * - _dastyar_trend_photos  (آرایه‌ای از شناسه پیوست‌ها)
 *
 * این کلاس فقط UI/ذخیره‌سازی سمت مرکز است؛ خروجی به فروشنده از طریق
 * Dastyar_Product_Export::trend_media() و مسیر REST «/media/{product_id}/{media_id}» انجام می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Trend_Media {

	const META_VIDEOS = '_dastyar_trend_videos';
	const META_PHOTOS = '_dastyar_trend_photos';

	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		global $post;
		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}
		wp_enqueue_media();
	}

	public function add_tab( $tabs ) {
		$tabs['dastyar_trend_media'] = array(
			'label'    => 'رسانه‌های ترند',
			'target'   => 'dastyar_trend_media_data',
			'class'    => array(),
			'priority' => 90,
		);
		return $tabs;
	}

	/** دو متای فعلی محصول به‌صورت آرایه تمیز از شناسه‌های عددی */
	public static function get( $product_id, $type ) {
		$meta_key = 'video' === $type ? self::META_VIDEOS : self::META_PHOTOS;
		$ids      = array_map( 'absint', (array) get_post_meta( (int) $product_id, $meta_key, true ) );
		$ids      = array_values( array_filter( $ids ) );
		// حذف پیوست‌های حذف‌شده از کتابخانه رسانه
		return array_values( array_filter( $ids, static function ( $id ) {
			return 'attachment' === get_post_type( $id );
		} ) );
	}

	public function panel() {
		global $post;
		if ( ! $post ) {
			return;
		}
		$videos = self::get( $post->ID, 'video' );
		$photos = self::get( $post->ID, 'photo' );
		?>
		<div id="dastyar_trend_media_data" class="panel woocommerce_options_panel">
			<div style="padding:14px 18px">
				<p class="description" style="margin:0 0 14px">
					ویدیوهای ترند و عکس‌های اختصاصی/سفارشی (غیر از عکس‌های استوک تبلیغاتی رسمی) این محصول را اینجا آپلود کنید.
					فروشنده‌ها می‌توانند این فایل‌ها را از پنل خودشان دانلود و در صورت درخواست مشتری برایش ارسال کنند.
				</p>

				<?php wp_nonce_field( 'dastyar_trend_media_save', 'dastyar_trend_media_nonce' ); ?>

				<h4 style="margin:0 0 8px">🎥 ویدیوهای ترند</h4>
				<ul id="dastyar-trend-videos" class="dastyar-trend-list"><?php echo self::render_items( $videos ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></ul>
				<p><button type="button" class="button dastyar-trend-add" data-type="video" data-target="dastyar-trend-videos" data-field="dastyar_trend_videos_ids">+ افزودن ویدیو</button></p>
				<input type="hidden" name="dastyar_trend_videos_ids" id="dastyar_trend_videos_ids" value="<?php echo esc_attr( implode( ',', $videos ) ); ?>">

				<hr>

				<h4 style="margin:14px 0 8px">🖼 عکس‌های اختصاصی (غیر ژورنالی)</h4>
				<ul id="dastyar-trend-photos" class="dastyar-trend-list"><?php echo self::render_items( $photos ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></ul>
				<p><button type="button" class="button dastyar-trend-add" data-type="photo" data-target="dastyar-trend-photos" data-field="dastyar_trend_photos_ids">+ افزودن عکس</button></p>
				<input type="hidden" name="dastyar_trend_photos_ids" id="dastyar_trend_photos_ids" value="<?php echo esc_attr( implode( ',', $photos ) ); ?>">
			</div>
		</div>
		<style>
			.dastyar-trend-list{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:10px}
			.dastyar-trend-list:empty::after{content:'هنوز چیزی اضافه نشده.';color:#8a94a6;font-size:12.5px}
			.dastyar-trend-item{position:relative;width:96px;text-align:center;border:1px solid #e2e8f0;border-radius:8px;padding:6px;background:#fbfefd}
			.dastyar-trend-item img{width:100%;height:64px;object-fit:cover;border-radius:6px;background:#eee}
			.dastyar-trend-item .ttl{display:block;font-size:10.5px;color:#555;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:4px}
			.dastyar-trend-item .rm{position:absolute;top:-7px;left:-7px;width:20px;height:20px;line-height:18px;border-radius:50%;background:#e0263f;color:#fff;border:2px solid #fff;cursor:pointer;font-size:12px}
		</style>
		<script>
		jQuery(function($){
			function itemHtml(att){
				var img = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : (att.icon || '');
				return '<li class="dastyar-trend-item" data-id="'+att.id+'">' +
					'<span class="rm" title="حذف">×</span>' +
					'<img src="'+img+'" alt="">' +
					'<span class="ttl" title="'+ (att.title||'') +'">'+ (att.title||'') +'</span>' +
				'</li>';
			}
			function syncField($list, fieldId){
				var ids = [];
				$list.find('.dastyar-trend-item').each(function(){ ids.push($(this).data('id')); });
				$('#'+fieldId).val(ids.join(','));
			}
			$('.dastyar-trend-add').on('click', function(e){
				e.preventDefault();
				var $btn = $(this), type = $btn.data('type'), targetId = $btn.data('target'), fieldId = $btn.data('field');
				var frame = wp.media({
					title: 'video' === type ? 'انتخاب ویدیو(های) ترند' : 'انتخاب عکس(های) اختصاصی',
					library: { type: 'video' === type ? 'video' : 'image' },
					multiple: true,
					button: { text: 'افزودن' }
				});
				frame.on('select', function(){
					var $list = $('#'+targetId);
					frame.state().get('selection').each(function(att){
						att = att.toJSON();
						if ($list.find('[data-id="'+att.id+'"]').length) { return; }
						$list.append(itemHtml(att));
					});
					syncField($list, fieldId);
				});
				frame.open();
			});
			$(document).on('click', '.dastyar-trend-item .rm', function(){
				var $li = $(this).closest('.dastyar-trend-item'), $list = $li.closest('.dastyar-trend-list');
				var fieldId = $list.attr('id') === 'dastyar-trend-videos' ? 'dastyar_trend_videos_ids' : 'dastyar_trend_photos_ids';
				$li.remove();
				syncField($list, fieldId);
			});
		});
		</script>
		<?php
	}

	protected static function render_items( array $ids ) {
		$html = '';
		foreach ( $ids as $id ) {
			$thumb = wp_get_attachment_image_src( $id, 'thumbnail' );
			$src   = $thumb ? $thumb[0] : wc_placeholder_img_src();
			$title = get_the_title( $id );
			$html .= '<li class="dastyar-trend-item" data-id="' . (int) $id . '">'
				. '<span class="rm" title="حذف">×</span>'
				. '<img src="' . esc_url( $src ) . '" alt="">'
				. '<span class="ttl" title="' . esc_attr( $title ) . '">' . esc_html( $title ) . '</span>'
				. '</li>';
		}
		return $html;
	}

	public function save( $post_id ) {
		if ( ! isset( $_POST['dastyar_trend_media_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['dastyar_trend_media_nonce'] ), 'dastyar_trend_media_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}
		$videos = array_filter( array_map( 'absint', explode( ',', (string) ( $_POST['dastyar_trend_videos_ids'] ?? '' ) ) ) );
		$photos = array_filter( array_map( 'absint', explode( ',', (string) ( $_POST['dastyar_trend_photos_ids'] ?? '' ) ) ) );
		update_post_meta( $post_id, self::META_VIDEOS, array_values( $videos ) );
		update_post_meta( $post_id, self::META_PHOTOS, array_values( $photos ) );
	}
}
