<?php
/**
 * DSupp_Products — ثبت و بررسی محصول تامین‌کننده (v3.6.0)
 *
 *  پنل تامین‌کننده: فهرست محصولات + دکمهٔ «افزودن محصول جدید» ← صفحهٔ جداگانه (عنوان، توضیح، تصویر اصلی،
 *  گالری، قیمت فروش، محصول ساده یا متغیر با ویژگی/تنوع و قیمت و موجودی هر تنوع).
 *  پس از ارسال: «پیش‌نویس» برای مرکز با برچسب تامین‌کننده + اعلان به مرکز.
 *  مرکز: انتشار | درخواست اصلاح | رد | ویرایش در ووکامرس؛ وضعیت و یادداشت مرکز در پنل تامین‌کننده دیده می‌شود.
 *
 *  وضعیت بررسی (متای _dsupp_review): submitted | changes | rejected | approved — «منتشرشده» از وضعیت خود نوشته می‌آید.
 *
 * @package Dastyar_Suppliers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Products {

	const RV        = '_dsupp_review';
	const RN        = '_dsupp_review_note';
	const RL        = '_dsupp_review_log';
	const MAX_GAL   = 8;
	const MAX_BYTES = 5242880; // ۵ مگابایت برای هر تصویر
	const MAX_ATTR  = 3;
	const MAX_VARS  = 60;

	/** پیام خطای فرم (بدون ریدایرکت تا ورودی‌ها از دست نروند) و ورودی قبلی */
	public static $err = '';
	public static $old = array();

	/* ------------------------------------------------------------------
	 * وضعیت‌ها
	 * ---------------------------------------------------------------- */

	public static function states() {
		return array(
			'submitted' => 'در انتظار بررسی مرکز',
			'changes'   => 'نیاز به اصلاح',
			'rejected'  => 'رد شده',
			'published' => 'منتشر شده',
		);
	}

	public static function status_of( $pid ) {
		$s = function_exists( 'get_post_status' ) ? (string) get_post_status( (int) $pid ) : '';
		return $s;
	}

	public static function state( $pid ) {
		if ( 'publish' === self::status_of( $pid ) ) { return 'published'; }
		$m = (string) get_post_meta( (int) $pid, self::RV, true );
		return in_array( $m, array( 'changes', 'rejected' ), true ) ? $m : 'submitted';
	}

	/** توضیح کامل هر وضعیت — فقط با هاور روی نشان وضعیت نمایش داده می‌شود */
	public static function state_tip( $state ) {
		$t = array(
			'submitted' => 'محصول به‌صورت پیش‌نویس با برچسب شما نزد مرکز است و در انتظار بررسی قرار دارد. پس از تأیید منتشر می‌شود.',
			'changes'   => 'مرکز اصلاحاتی درخواست کرده است. پیام مرکز را ببینید، محصول را اصلاح و دوباره ارسال کنید.',
			'rejected'  => 'محصول توسط مرکز رد شد. می‌توانید مشخصات را اصلاح و دوباره ارسال کنید.',
			'published' => 'محصول منتشر شده است. فقط قیمت فروش و موجودی قابل تغییر است.',
		);
		return $t[ $state ] ?? '';
	}

	public static function badge( $state ) {
		$st = self::states();
		$tp = self::state_tip( $state );
		return '<span class="dsup-badge dsp-tip-b rv-' . esc_attr( $state ) . '"' . ( $tp ? ' tabindex="0" data-tip="' . esc_attr( $tp ) . '"' : '' ) . '>' . esc_html( $st[ $state ] ?? $state ) . '</span>';
	}

	public static function note( $pid ) {
		return (string) get_post_meta( (int) $pid, self::RN, true );
	}

	public static function log( $pid, $state, $note = '' ) {
		$l   = get_post_meta( (int) $pid, self::RL, true );
		$l   = is_array( $l ) ? $l : array();
		$l[] = array( 't' => time(), 's' => $state, 'n' => (string) $note );
		update_post_meta( (int) $pid, self::RL, array_slice( $l, -30 ) );
	}

	public static function log_rows( $pid ) {
		$l = get_post_meta( (int) $pid, self::RL, true );
		return is_array( $l ) ? array_reverse( $l ) : array();
	}

	/* ------------------------------------------------------------------
	 * واکشی
	 * ---------------------------------------------------------------- */

	/** شناسهٔ محصولات یک تامین‌کننده که از پنل ثبت شده‌اند یا منتشرند */
	public static function ids_of( $tid ) {
		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'pending', 'draft' ),
			'numberposts'    => -1,
			'fields'         => 'ids',
			'meta_key'       => DSUPP_META_TID, // phpcs:ignore
			'meta_value'     => (int) $tid, // phpcs:ignore
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		) );
		$out = array();
		foreach ( (array) $ids as $id ) {
			$st = self::status_of( $id );
			if ( 'draft' === $st && ! get_post_meta( (int) $id, DSUPP_META_SUBMITTED, true ) ) { continue; } // پیش‌نویس داخلی مرکز
			$out[] = (int) $id;
		}
		return $out;
	}

	/** ردیف خلاصه برای فهرست */
	public static function row( $pid ) {
		$p    = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $pid ) : null;
		$type = ( $p && method_exists( $p, 'is_type' ) && $p->is_type( 'variable' ) ) ? 'variable' : 'simple';
		$cost = (float) DSupp::norm_num( DSupp_Panel::product_price_cost( $pid ) );
		$n    = 0;
		$min  = $cost;
		$max  = $cost;
		if ( 'variable' === $type ) {
			$vals = array();
			foreach ( $p->get_children() as $vid ) {
				$c = (float) DSupp::norm_num( (string) get_post_meta( (int) $vid, DSUPP_META_COST, true ) );
				if ( $c > 0 ) { $vals[] = $c; }
				$n++;
			}
			if ( $vals ) { $min = min( $vals ); $max = max( $vals ); }
		}
		$cats = function_exists( 'wp_get_post_terms' ) ? wp_get_post_terms( (int) $pid, 'product_cat', array( 'fields' => 'ids' ) ) : array();
		$cats = is_array( $cats ) ? array_map( 'intval', $cats ) : array();
		$in   = $p && method_exists( $p, 'is_in_stock' ) ? (bool) $p->is_in_stock() : true;
		return array(
			'cats'  => $cats,
			'stock' => $in ? 'in' : 'out',
			'id'    => (int) $pid,
			'name'  => $p && method_exists( $p, 'get_name' ) ? (string) $p->get_name() : (string) get_the_title( $pid ),
			'type'  => $type,
			'n'     => $n,
			'min'   => $min,
			'max'   => $max,
			'state' => self::state( $pid ),
			'note'  => self::note( $pid ),
			'thumb' => function_exists( 'get_the_post_thumbnail_url' ) ? (string) get_the_post_thumbnail_url( (int) $pid, 'thumbnail' ) : '',
		);
	}

	/* ------------------------------------------------------------------
	 * پنل: فهرست
	 * ---------------------------------------------------------------- */

	/** استایل صفحه‌های محصول (یک‌بار در هر درخواست) */
	protected static function css() {
		static $done = false;
		if ( $done ) { return; }
		$done = true;
		echo '<style id="dsp-products-css">' . <<<'CSS'
/* v3.6.0 — محصولات: سربرگ صفحه، چیپ‌ها، جدول، فرم */
.dsp-tip-b{position:relative;cursor:help;outline:0}
.dsp-tip-b:hover::after,.dsp-tip-b:focus::after{content:attr(data-tip);position:absolute;z-index:99999;bottom:calc(100% + 8px);right:0;width:max-content;max-width:260px;background:#242536;color:#fff;font-size:12px;font-weight:400;line-height:1.9;padding:8px 12px;border-radius:10px;text-align:right;white-space:normal;box-shadow:0 6px 20px rgba(0,0,0,.2)}
.dsp-ph{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:0 0 14px}
.dsp-ph h2{margin:0;font-size:18px;font-weight:800;color:var(--dvp-navy,#242536)}
.dsp-ph p{margin:3px 0 0;color:var(--dvp-muted,#8a8d9d);font-size:12.5px}
.dsp-chips{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}
.dsp-chip{background:#fff;border:1px solid var(--dvp-line,#e6e8ef);border-radius:99px;padding:5px 13px;font-size:12px;font-weight:700;color:var(--dvp-muted,#6b6e84)}
.dsp-chip b{color:var(--dvp-navy,#242536);margin-inline-end:3px}
.dsp-pn{display:flex;align-items:center;gap:10px;min-width:180px}
.dsp-pn img,.dsp-noimg{width:46px;height:46px;border-radius:10px;object-fit:cover;background:var(--dvp-bg,#f6f7fa);flex-shrink:0;display:inline-block}
.dsp-pn small{display:block;color:var(--dvp-muted,#8a8d9d);font-size:11px;margin-top:2px}
.dsp-note{margin-top:6px;font-size:11.5px;line-height:1.8;border-radius:9px;padding:6px 10px;background:#fff3d6;color:#7a5b00}
.dsp-note.rv-rejected{background:#fdecec;color:#a52828}
.dsp-act{white-space:nowrap}
.dsp-empty{text-align:center;padding:34px 16px}
.dsp-empty-ic{width:64px;height:64px;border-radius:50%;background:var(--dvp-bg,#f6f7fa);color:#17a16d;display:flex;align-items:center;justify-content:center;margin:0 auto 14px}
.dsp-empty-ic svg{width:30px;height:30px}
.dsp-empty h3{margin:0 0 6px;font-size:15px;color:var(--dvp-navy,#242536)}
.dsp-empty p{margin:0 0 16px;color:var(--dvp-muted,#8a8d9d);font-size:13px}
.dsup-badge.rv-submitted{background:#fff3d6;color:#8a6d00}
.dsup-badge.rv-changes{background:#ffe4cc;color:#9a4a00}
.dsup-badge.rv-rejected{background:#fdecec;color:#c0392b}
.dsup-badge.rv-published{background:#e6f6f0;color:#0f7a52}
.dsp-state{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0 0 14px;font-size:13px}
.dsp-pf .req{color:#c0392b;font-style:normal}
.dsp-pf label{margin-top:4px}
.dsp-pf input[type=file]{width:100%;padding:10px;border:1.5px dashed var(--dvp-line,#d9dce6);border-radius:12px;background:var(--dvp-bg,#f6f7fa);font-family:inherit;font-size:12.5px;margin-bottom:8px}
.dsp-prev,.dsp-gal{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 10px}
.dsp-prev img,.dsp-gi img,.dsp-cur img{width:72px;height:72px;object-fit:cover;border-radius:10px;border:1px solid var(--dvp-line,#e6e8ef)}
.dsp-gi{display:flex;flex-direction:column;align-items:center;gap:4px;font-weight:400;font-size:11px}
.dsp-gi input{width:auto;margin:0 4px 0 0}
.dsp-cur{display:flex;align-items:center;gap:10px;margin-bottom:8px}.dsp-cur small{color:var(--dvp-muted,#8a8d9d)}
.dsp-type{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px}
.dsp-opt{display:flex!important;align-items:flex-start;gap:9px;border:1.5px solid var(--dvp-line,#e6e8ef);border-radius:12px;padding:11px 13px;cursor:pointer;font-weight:400!important;margin:0!important}
.dsp-opt input{width:auto!important;margin:3px 0 0!important}
.dsp-opt b{display:block;font-size:13px;color:var(--dvp-navy,#242536)}.dsp-opt small{color:var(--dvp-muted,#8a8d9d);font-size:11.5px}
.dsp-opt:has(input:checked){border-color:#17a16d;background:rgba(23,161,109,.07)}
.dsp-hint{display:block;color:var(--dvp-muted,#8a8d9d);font-size:11.5px;margin-top:-4px}
.dsp-arow{display:grid;grid-template-columns:170px 1fr 42px;gap:8px;margin-bottom:8px}
.dsp-arow input{margin:0!important}
.dsp-vbar{display:flex;gap:8px;flex-wrap:wrap;margin:6px 0 14px}
.dsp-vt-wrap{overflow-x:auto}
.dsp-vt{width:100%;border-collapse:collapse}
.dsp-vt td input{margin:0!important;min-width:110px}
.dsp-submit{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:4px 0 22px}
.dsp-big{padding:12px 28px!important;font-size:14px!important}
.dsp-log{list-style:none;margin:0;padding:0}.dsp-log li{padding:8px 0;border-bottom:1px solid var(--dvp-line,#eef0f4);font-size:12.5px}.dsp-log li span{color:var(--dvp-muted,#8a8d9d);margin-inline-start:8px;font-size:11.5px}.dsp-log li div{margin-top:3px;color:var(--dvp-muted,#6b6e84)}
.dsp-tg{display:none}
.dsp-tgb{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:10px;border:1px solid var(--dvp-line,#e3e6ee);background:var(--dvp-card,#fff);color:var(--dvp-navy,#242536);cursor:pointer;padding:0}
.dsp-tgb svg{transition:transform .2s}
.dsp-prow.open .dsp-tgb svg{transform:rotate(180deg)}
@media(max-width:700px){
.dsp-chips{flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;scroll-snap-type:x proximity;margin-inline:-2px;padding:2px 2px 6px}.dsp-chips::-webkit-scrollbar{display:none}
.dsp-chip{flex:0 0 auto;white-space:nowrap;scroll-snap-align:start}
.dvp-content .dsup .dsp-pt,.dvp-content .dsup .dsp-pt tbody{display:block;white-space:normal;overflow:visible}
.dvp-content .dsup .dsp-pt tr:first-child{display:none}
.dvp-content .dsup .dsp-pt tr.dsp-prow{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;column-gap:10px;row-gap:0;padding:9px 0;border-bottom:1px solid var(--dvp-line,#eef0f4)}
.dvp-content .dsup .dsp-pt td{display:block;border:0;padding:0;background:transparent!important}
.dvp-content .dsup .dsp-pt td.dsp-ck{grid-column:1;grid-row:1}
.dvp-content .dsup .dsp-pt td.dsp-pnc{grid-column:2;grid-row:1;min-width:0}
.dvp-content .dsup .dsp-pt td.dsp-tg{display:block;grid-column:3;grid-row:1}
.dvp-content .dsup .dsp-pt tr.dsp-prow:not(:has(.dsp-ck)) td.dsp-pnc{grid-column:1/3}
.dvp-content .dsup .dsp-pt td.dsp-pr,.dvp-content .dsup .dsp-pt td.dsp-sts,.dvp-content .dsup .dsp-pt td.dsp-act{display:none;grid-column:1/-1}
.dvp-content .dsup .dsp-pt tr.open td.dsp-pr,.dvp-content .dsup .dsp-pt tr.open td.dsp-sts{display:block}
.dvp-content .dsup .dsp-pt tr.open td.dsp-act{display:flex}
.dvp-content .dsup .dsp-pt tr.open td.dsp-pr{margin-top:10px;font-weight:700}
.dvp-content .dsup .dsp-pt tr.open td.dsp-sts{margin-top:8px}
.dvp-content .dsup .dsp-pt tr.open td.dsp-act{margin-top:10px;gap:8px;align-items:center;white-space:normal}
.dsp-pn{min-width:0;gap:9px}.dsp-pn img,.dsp-noimg{width:40px;height:40px;border-radius:9px}
.dsp-pn>div{min-width:0;flex:1}.dsp-pn b{display:block;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.dsp-pn small{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dsp-type{grid-template-columns:1fr}.dsp-arow{grid-template-columns:1fr 42px}.dsp-arow input:nth-child(2){grid-column:1/2}.dsp-big{width:100%}}
.dsp-bulkbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 12px}.dsp-ball{display:flex;align-items:center;gap:6px;font-size:13px;margin:0!important;font-weight:400}.dsp-ball input,.dsp-pick{width:auto!important;margin:0!important}.dsp-bsel{font-size:12.5px;color:var(--dvp-muted,#8a8d9d);flex:1}
.dsp-bulkform{background:var(--dvp-bg,#f6f7fa);border:1px solid var(--dvp-line,#e6e8ef);border-radius:14px;padding:14px 16px;margin:0 0 14px}.dsp-bulkform[hidden]{display:none}.dsp-bulkform h3{margin:0 0 10px;font-size:14px}.dsp-bulkform h3 small{color:var(--dvp-muted,#8a8d9d);font-weight:400}
.dsp-bgrid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.dsp-bgrid fieldset{border:1px solid var(--dvp-line,#e6e8ef);border-radius:12px;padding:10px 14px 4px;margin:0;background:var(--dvp-card,#fff)}.dsp-bgrid legend{font-size:12.5px;font-weight:700;padding:0 6px}.dsp-brow{display:flex;gap:8px}.dsp-brow select{flex:1}.dsp-bnote{font-size:12px;color:var(--dvp-muted,#8a8d9d);margin:10px 0 0}
@media(max-width:700px){.dsp-bgrid{grid-template-columns:1fr}}
.dsp-irow{display:grid;grid-template-columns:1fr 2fr;gap:8px;margin-bottom:8px}.dsp-irow input{margin:0!important}
.dsp-filters{display:flex;gap:10px;align-items:center;flex-wrap:nowrap;margin:0 0 14px;padding-bottom:14px;border-bottom:1px solid var(--dvp-line,#eef0f4)}
.dvp-content .dsup .dsp-filters input[type=text],.dsup .dsp-filters input[type=text]{flex:1 1 auto;min-width:0;width:auto;height:40px;margin:0;padding:0 38px 0 13px;border:1px solid var(--dvp-line,#dfe3ec);border-radius:10px;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%238a8d9d' stroke-width='2' stroke-linecap='round'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m20 20-3.5-3.5'/%3E%3C/svg%3E") no-repeat right 13px center;font-size:13px}
.dvp-content .dsup .dsp-filters select,.dsup .dsp-filters select{flex:0 0 auto;width:auto;min-width:150px;max-width:210px;height:40px;margin:0;padding:0 12px;border:1px solid var(--dvp-line,#dfe3ec);border-radius:10px;background:#fff;color:inherit;font-family:inherit;font-size:13px}
.dsp-fcount{flex:0 0 auto;font-size:12px;color:var(--dvp-muted,#8a8d9d);white-space:nowrap}.dsp-fcount:empty{display:none}
.dsp-nores{text-align:center;color:var(--dvp-muted,#8a8d9d);padding:18px 0;margin:0}
@media(max-width:700px){.dsp-filters{flex-wrap:wrap}.dvp-content .dsup .dsp-filters input[type=text],.dsup .dsp-filters input[type=text]{flex:1 1 100%}.dvp-content .dsup .dsp-filters select,.dsup .dsp-filters select{flex:1 1 calc(50% - 5px);max-width:none;min-width:0}}
.dsp-st{display:inline-block;margin-inline-start:6px;padding:1px 8px;border-radius:99px;font-size:10.5px;font-weight:700}.dsp-st.in{background:#e6f6f0;color:#0f7a52}.dsp-st.out{background:#fdecec;color:#c0392b}
.dsp-modal{position:fixed;inset:0;z-index:2147483100;background:rgba(20,22,34,.55);display:flex;align-items:flex-start;justify-content:center;overflow-y:auto;padding:4vh 12px}
.dsp-modal[hidden]{display:none}
.dsp-mbox{position:relative;background:var(--dvp-bg,#f6f7fa);border-radius:16px;width:100%;max-width:860px;padding:20px 18px 6px;box-shadow:0 20px 60px rgba(0,0,0,.3)}
.dsp-mx{position:absolute;top:8px;inset-inline-start:10px;border:0;background:rgba(128,128,150,.18);color:inherit;width:32px;height:32px;border-radius:50%;font-size:20px;line-height:1;cursor:pointer;z-index:2}
.dsp-mload{text-align:center;padding:40px 0;color:var(--dvp-muted,#8a8d9d)}
html.dsp-mopen .dsp-app{overflow:hidden}
html.dvp-dark-mode .dsp-mbox{background:#0f1218}html.dvp-dark-mode .dsup .dsp-filters select,html.dvp-dark-mode .dsup .dsp-filters input[type=text]{background-color:#161a22;border-color:#262c38;color:#e7e9ee}
html.dvp-dark-mode .dsp-chip{background:#1b212b;border-color:#262c38}
html.dvp-dark-mode .dsp-note{background:#2b2411;color:#f0d28a}html.dvp-dark-mode .dsp-note.rv-rejected{background:#2a1b1d;color:#f5a3a3}
html.dvp-dark-mode .dsp-pf input[type=file]{background:#161a22;border-color:#262c38;color:#c7ccd8}
html.dvp-dark-mode .dsp-opt{border-color:#262c38}html.dvp-dark-mode .dsp-opt:has(input:checked){background:rgba(47,206,150,.1)}
CSS
		. '</style>';
	}

	public static function render( $tid ) {
		self::css();
		$edit = isset( $_GET['dsupp_edit'] ) ? absint( $_GET['dsupp_edit'] ) : 0; // phpcs:ignore
		$new  = isset( $_GET['dsupp_new'] ); // phpcs:ignore
		self::render_list( $tid );
		// v3.9.0 — ویرایش/افزودن در پنجرهٔ بازشو (با درخواست مستقیم نشانی هم سرور آن را باز می‌کند)
		$open = $edit || $new;
		if ( ! $open && self::$old ) { // خطای اعتبارسنجی پس از ارسال از پنجره: همان پنجره با ورودی‌های قبلی دوباره باز شود
			$edit = isset( $_POST['dsupp_pid'] ) ? absint( $_POST['dsupp_pid'] ) : 0; // phpcs:ignore
			$new  = ! $edit;
			$open = true;
		}
		echo '<div class="dsp-modal" id="dsp-modal"' . ( $open ? ' data-server="1" data-back="' . self::tab_url() . '"' : ' hidden' ) . '><div class="dsp-mbox"><button type="button" class="dsp-mx" aria-label="بستن">×</button><div id="dsp-mbody">'; // phpcs:ignore
		if ( $open ) { self::render_form( $tid, $new ? 0 : $edit ); }
		echo '</div></div></div>';
		self::modal_js();
	}

	protected static function modal_js() {
		echo '<script id="dsp-modal-js">' . <<<'JS'
(function(){
var M=document.getElementById('dsp-modal');if(!M)return;var B=document.getElementById('dsp-mbody');
function close(){if(M.getAttribute('data-server')){location.href=M.getAttribute('data-back');return;}M.hidden=true;B.innerHTML='';document.documentElement.classList.remove('dsp-mopen');}
function runScripts(root){Array.prototype.forEach.call(root.querySelectorAll('script'),function(o){var n=document.createElement('script');if(o.src){n.src=o.src;}else{n.text=o.text;}o.parentNode.replaceChild(n,o);});}
function open(url){M.hidden=false;M.removeAttribute('data-server');document.documentElement.classList.add('dsp-mopen');B.innerHTML='<p class="dsp-mload">در حال بارگذاری…</p>';
 fetch(url,{credentials:'same-origin'}).then(function(r){return r.text();}).then(function(t){var d=new DOMParser().parseFromString(t,'text/html');var src=d.getElementById('dsp-mbody');
  if(!src||!src.children.length){location.href=url;return;}B.innerHTML=src.innerHTML;runScripts(B);var h=B.querySelector('input[name=dsupp_tab]');}).catch(function(){location.href=url;});}
document.addEventListener('click',function(e){
 var a=e.target.closest&&e.target.closest('[data-dsp-pm]');if(a){e.preventDefault();open(a.href);return;}
 if(e.target.closest&&(e.target.closest('.dsp-mx')||e.target.closest('.dsp-mclose'))&&M.contains(e.target)){e.preventDefault();close();return;}
 if(e.target===M){close();}});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!M.hidden)close();});
if(M.getAttribute('data-server'))document.documentElement.classList.add('dsp-mopen');
})();
</script>
JS;
	}

	protected static function tab_url( array $extra = array() ) {
		return esc_url( add_query_arg( array_merge( array( 'dsupp_tab' => 'products' ), $extra ), remove_query_arg( array( 'dsupp_msg', 'dsupp_new', 'dsupp_edit' ) ) ) );
	}

	protected static function render_list( $tid ) {
		$active = DSupp_State::is_active( $tid );
		$rows   = array();
		foreach ( self::ids_of( $tid ) as $id ) { $rows[] = self::row( $id ); }
		$cnt = array( 'submitted' => 0, 'changes' => 0, 'rejected' => 0, 'published' => 0 );
		foreach ( $rows as $r ) { $cnt[ $r['state'] ]++; }

		echo '<div class="dsp-ph"><div><h2>محصولات شما</h2></div>';
		if ( $active ) {
			echo '<a class="dsup-btn" data-dsp-pm="1" href="' . self::tab_url( array( 'dsupp_new' => 1 ) ) . '">+ افزودن محصول جدید</a>'; // phpcs:ignore
		}
		echo '</div>';
		if ( ! $active ) {
			echo '<div class="dsup-msg err">همکاری شما فعال نیست؛ ثبت محصول جدید در حال حاضر ممکن نیست.</div>';
		}

		if ( $rows ) {
			echo '<div class="dsp-chips">';
			foreach ( self::states() as $k => $label ) {
				echo '<span class="dsp-chip rv-' . esc_attr( $k ) . '"><b>' . (int) $cnt[ $k ] . '</b> ' . esc_html( $label ) . '</span>';
			}
			echo '</div>';
		}

		echo '<div class="dsup-card">';
		if ( ! $rows ) {
			echo '<div class="dsp-empty"><div class="dsp-empty-ic">' . ( class_exists( 'Dastyar_Panel_Front' ) ? Dastyar_Panel_Front::icon( 'package' ) : '' ) . '</div><h3>هنوز محصولی ثبت نکرده‌اید</h3>'; // phpcs:ignore
			if ( $active ) { echo '<a class="dsup-btn" href="' . self::tab_url( array( 'dsupp_new' => 1 ) ) . '">+ افزودن محصول جدید</a>'; } // phpcs:ignore
			echo '</div></div>';
			return;
		}
		$cat_names = array();
		foreach ( $rows as $r ) {
			foreach ( $r['cats'] as $cid ) {
				if ( isset( $cat_names[ $cid ] ) ) { continue; }
				$t = get_term( $cid, 'product_cat' );
				if ( $t && ! is_wp_error( $t ) ) { $cat_names[ $cid ] = $t->name; }
			}
		}
		asort( $cat_names );
		echo '<div class="dsp-filters"><input type="text" id="dsp-q" placeholder="جستجوی زنده در نام محصول…" autocomplete="off">';
		echo '<select id="dsp-fc"><option value="">همهٔ دسته‌ها</option>';
		foreach ( $cat_names as $cid => $nm ) { echo '<option value="' . (int) $cid . '">' . esc_html( $nm ) . '</option>'; }
		echo '</select><select id="dsp-fs"><option value="">موجود و ناموجود</option><option value="in">فقط موجود</option><option value="out">فقط ناموجود</option></select>';
		echo '<span class="dsp-fcount" id="dsp-fcount"></span></div>';
		if ( $active ) { DSupp_Bulk::render_panel(); }
		echo '<table class="dsp-pt" id="dsp-pt"><tr>' . ( $active ? '<th style="width:28px"></th>' : '' ) . '<th>محصول</th><th>قیمت فروش</th><th>وضعیت</th><th></th></tr>';
		foreach ( $rows as $r ) {
			$price = ( $r['max'] > $r['min'] ) ? 'از ' . DSupp_Panel::money( $r['min'] ) : DSupp_Panel::money( $r['min'] );
			$kind  = 'variable' === $r['type'] ? 'متغیر · ' . (int) $r['n'] . ' تنوع' : 'ساده';
			echo '<tr class="dsp-prow" data-name="' . esc_attr( mb_strtolower( $r['name'] ) ) . '" data-cats=",' . esc_attr( implode( ',', $r['cats'] ) ) . ',"' . ' data-stock="' . esc_attr( $r['stock'] ) . '">' . ( $active ? '<td class="dsp-ck"><input type="checkbox" class="dsp-pick" form="dsp-bulk" value="' . (int) $r['id'] . '" aria-label="انتخاب"></td>' : '' ) . '<td class="dsp-pnc"><div class="dsp-pn">';
			echo $r['thumb'] ? '<img src="' . esc_url( $r['thumb'] ) . '" alt="">' : '<span class="dsp-noimg"></span>'; // phpcs:ignore
			echo '<div><b>' . esc_html( $r['name'] ) . '</b><small>' . esc_html( $kind ) . '</small></div></div></td>';
			echo '<td class="dsp-tg"><button type="button" class="dsp-tgb" aria-expanded="false" aria-label="اطلاعات بیشتر"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button></td>';
			echo '<td class="dsp-pr">' . esc_html( $price ) . ' <small class="dsp-st ' . ( 'in' === $r['stock'] ? 'in' : 'out' ) . '">' . ( 'in' === $r['stock'] ? 'موجود' : 'ناموجود' ) . '</small></td>';
			echo '<td class="dsp-sts">' . self::badge( $r['state'] ); // phpcs:ignore
			if ( $r['note'] && in_array( $r['state'], array( 'changes', 'rejected' ), true ) ) {
				echo '<div class="dsp-note rv-' . esc_attr( $r['state'] ) . '"><b>پیام مرکز:</b> ' . esc_html( $r['note'] ) . '</div>';
			}
			echo '</td><td class="dsp-act">';
			$lbl = 'ویرایش';
			echo '<a class="dsup-btn gray" data-dsp-pm="1" href="' . self::tab_url( array( 'dsupp_edit' => $r['id'] ) ) . '">' . esc_html( $lbl ) . '</a>'; // phpcs:ignore
			if ( 'published' !== $r['state'] ) {
				echo ' <form method="post" style="display:inline" onsubmit="return confirm(\'این محصول حذف شود؟\');">'
					. wp_nonce_field( 'dsupp_panel', '_wpnonce', true, false )
					. '<input type="hidden" name="dsupp_action" value="prod_del"><input type="hidden" name="dsupp_pid" value="' . (int) $r['id'] . '"><input type="hidden" name="dsupp_tab" value="products">'
					. '<button type="submit" class="dsup-btn red">حذف</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</table><p class="dsp-nores" id="dsp-nores" hidden>محصولی با این فیلترها پیدا نشد.</p></div>';
		echo '<script id="dsp-tg-js">(function(){var t=document.getElementById("dsp-pt");if(!t)return;t.addEventListener("click",function(e){var b=e.target.closest?e.target.closest(".dsp-tgb"):null;if(!b)return;var r=b.closest("tr");var o=r.classList.toggle("open");b.setAttribute("aria-expanded",o?"true":"false");});})();</script>';
		echo '<script id="dsp-filter-js">' . <<<'JS'
(function(){
var q=document.getElementById('dsp-q'),fc=document.getElementById('dsp-fc'),fs=document.getElementById('dsp-fs'),t=document.getElementById('dsp-pt');if(!q||!t)return;
var rows=t.querySelectorAll('tr.dsp-prow'),cnt=document.getElementById('dsp-fcount'),no=document.getElementById('dsp-nores');
var DIG='۰۱۲۳۴۵۶۷۸۹',ARD='٠١٢٣٤٥٦٧٨٩';
function norm(s){return String(s).toLowerCase().replace(/[۰-۹٠-٩]/g,function(c){var i=DIG.indexOf(c);return i>-1?i:ARD.indexOf(c);}).replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/\u200c/g,' ').replace(/\s+/g,' ').trim();}
var names=[];Array.prototype.forEach.call(rows,function(r){names.push(norm(r.getAttribute('data-name')));});
function apply(){var w=norm(q.value).split(' ').filter(Boolean),c=fc.value,s=fs.value,n=0;
 Array.prototype.forEach.call(rows,function(r,i){var ok=true;for(var k=0;k<w.length;k++){if(names[i].indexOf(w[k])<0){ok=false;break;}}
  if(ok&&c&&r.getAttribute('data-cats').indexOf(','+c+',')<0)ok=false;
  if(ok&&s&&r.getAttribute('data-stock')!==s)ok=false;
  r.style.display=ok?'':'none';if(ok)n++;});
 cnt.textContent=(q.value||c||s)?(n+' از '+rows.length+' محصول'):'';no.hidden=n>0;}
q.addEventListener('input',apply);fc.addEventListener('change',apply);fs.addEventListener('change',apply);
})();
</script>
JS;
	}

	/* ------------------------------------------------------------------
	 * پنل: صفحهٔ افزودن/ویرایش
	 * ---------------------------------------------------------------- */

	/** داده‌های اولیهٔ فرم از روی محصول موجود */
	protected static function load( $pid ) {
		$p = wc_get_product( (int) $pid );
		$d = array( 'title' => '', 'desc' => '', 'type' => 'simple', 'price' => '', 'stock' => '', 'attrs' => array(), 'vars' => array(), 'main' => 0, 'gallery' => array(), 'short' => '', 'info' => array() );
		if ( ! $p ) { return $d; }
		$d['title']   = (string) $p->get_name();
		$d['desc']    = (string) $p->get_description();
		$d['short']   = (string) $p->get_short_description();
		foreach ( $p->get_attributes() as $a ) { // ویژگی‌های اطلاع‌رسانی (غیر تنوع و غیر تاکسونومی)
			if ( is_object( $a ) && method_exists( $a, 'get_variation' ) && ! $a->get_variation() && ! $a->is_taxonomy() ) {
				$d['info'][] = array( 'name' => (string) $a->get_name(), 'vals' => implode( ' | ', array_map( 'strval', (array) $a->get_options() ) ) );
			}
		}
		$d['type']    = $p->is_type( 'variable' ) ? 'variable' : 'simple';
		$d['price']   = DSupp_Panel::product_price_cost( $pid );
		$d['stock']   = (string) ( $p->get_manage_stock() ? $p->get_stock_quantity() : '' );
		$d['main']    = (int) $p->get_image_id();
		$d['gallery'] = array_map( 'intval', (array) $p->get_gallery_image_ids() );
		if ( 'variable' === $d['type'] ) {
			$names = array();
			foreach ( $p->get_attributes() as $a ) {
				if ( is_object( $a ) && method_exists( $a, 'get_variation' ) && $a->get_variation() ) {
					$d['attrs'][] = array( 'name' => (string) $a->get_name(), 'vals' => array_values( (array) $a->get_options() ) );
					$names[]      = sanitize_title( (string) $a->get_name() );
				}
			}
			foreach ( $p->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( ! $v ) { continue; }
				$va = (array) $v->get_attributes();
				$row = array( 'id' => (int) $vid, 'a' => array(), 'price' => (string) get_post_meta( (int) $vid, DSUPP_META_COST, true ), 'stock' => (string) ( $v->get_manage_stock() ? $v->get_stock_quantity() : '' ) );
				foreach ( $names as $n ) { $row['a'][] = (string) ( $va[ $n ] ?? '' ); }
				$d['vars'][] = $row;
			}
		}
		return $d;
	}

	protected static function render_form( $tid, $pid ) {
		$back    = self::tab_url();
		$limited = false;
		$data    = array( 'title' => '', 'desc' => '', 'type' => 'simple', 'price' => '', 'stock' => '', 'attrs' => array(), 'vars' => array(), 'main' => 0, 'gallery' => array(), 'short' => '', 'info' => array() );
		$state   = '';
		if ( $pid ) {
			if ( DSupp::product_supplier_id( $pid ) !== (int) $tid || ! function_exists( 'wc_get_product' ) || ! wc_get_product( $pid ) ) {
				echo '<div class="dsup-msg err">این محصول پیدا نشد.</div><p><a class="dsup-btn gray" href="' . $back . '">← بازگشت به محصولات</a></p>'; // phpcs:ignore
				return;
			}
			$data    = self::load( $pid );
			$state   = self::state( $pid );
			$limited = ( 'published' === $state );
		} elseif ( ! DSupp_State::is_active( $tid ) ) {
			echo '<div class="dsup-msg err">همکاری شما فعال نیست؛ ثبت محصول جدید ممکن نیست.</div><p><a class="dsup-btn gray" href="' . $back . '">← بازگشت به محصولات</a></p>'; // phpcs:ignore
			return;
		}
		if ( self::$old ) { // خطای اعتبارسنجی: ورودی قبلی برگردانده می‌شود
			$o            = self::$old;
			$data['title'] = (string) ( $o['dsupp_title'] ?? $data['title'] );
			$data['desc']  = (string) ( $o['dsupp_desc'] ?? $data['desc'] );
			$data['short'] = (string) ( $o['dsupp_short'] ?? $data['short'] );
			if ( isset( $o['dsupp_info'] ) ) { $data['info'] = array(); foreach ( (array) $o['dsupp_info'] as $r ) { if ( is_array( $r ) ) { $data['info'][] = array( 'name' => (string) ( $r['name'] ?? '' ), 'vals' => (string) ( $r['vals'] ?? '' ) ); } } }
			$data['price'] = (string) ( $o['dsupp_price'] ?? $data['price'] );
			$data['stock'] = (string) ( $o['dsupp_stock'] ?? $data['stock'] );
			if ( ! $pid ) { $data['type'] = ( isset( $o['dsupp_type'] ) && 'variable' === $o['dsupp_type'] ) ? 'variable' : 'simple'; }
			$pa = self::parse_attrs( $o );
			if ( $pa ) { $data['attrs'] = $pa; $data['vars'] = self::posted_vars_raw( $o ); }
		}

		echo '<div class="dsp-ph"><div><h2>' . ( $pid ? 'ویرایش محصول' : 'افزودن محصول جدید' ) . '</h2></div></div>';

		if ( self::$err ) { echo '<div class="dsup-msg err">' . esc_html( self::$err ) . '</div>'; }
		if ( $pid && $state && 'published' !== $state ) {
			echo '<div class="dsp-state"><span>وضعیت:</span> ' . self::badge( $state ); // phpcs:ignore
			if ( self::note( $pid ) && 'submitted' !== $state ) { echo '<div class="dsp-note rv-' . esc_attr( $state ) . '"><b>پیام مرکز:</b> ' . esc_html( self::note( $pid ) ) . '</div>'; }
			echo '</div>';
		}

		echo '<form method="post" enctype="multipart/form-data" class="dsp-pf" id="dsp-pf">';
		wp_nonce_field( 'dsupp_panel' );
		echo '<input type="hidden" name="dsupp_tab" value="products">';
		echo '<input type="hidden" name="dsupp_action" value="' . ( $pid ? 'prod_edit' : 'prod_add' ) . '">';
		if ( $pid ) { echo '<input type="hidden" name="dsupp_pid" value="' . (int) $pid . '">'; }

		// ۱) اطلاعات پایه
		{
			echo '<div class="dsup-card"><h2>اطلاعات محصول</h2>';
			if ( $limited ) {
				echo '<div class="dsup-msg" style="background:#eef6ff;border:1px solid #cfe3fb;color:#1f4f86;line-height:2">این محصول منتشر شده است؛ تغییر عنوان، توضیحات، ویژگی‌ها و تصاویر بلافاصله روی سایت اعمال و به مرکز اطلاع داده می‌شود. نوع محصول را فقط مرکز تغییر می‌دهد.</div>';
			}
			{
				echo '<label for="dsp-title">عنوان محصول <i class="req">*</i></label><input type="text" id="dsp-title" name="dsupp_title" required maxlength="120" value="' . esc_attr( $data['title'] ) . '" placeholder="مثلاً هندزفری بلوتوثی مدل X">';
			}
			echo '<label for="dsp-short">توضیحات کوتاه</label><textarea id="dsp-short" name="dsupp_short" rows="3" maxlength="1000" placeholder="خلاصهٔ یکی‌دو خطی که بالای صفحهٔ محصول نمایش داده می‌شود">' . esc_textarea( $data['short'] ) . '</textarea>';
			echo '<label for="dsp-desc">توضیحات کامل</label><textarea id="dsp-desc" name="dsupp_desc" rows="8" maxlength="10000" placeholder="شرح کامل محصول، کاربرد، گارانتی و هر نکتهٔ مهم برای فروش...">' . esc_textarea( $data['desc'] ) . '</textarea>';
			echo '</div>';

			// ویژگی‌ها (جدول مشخصات)
			echo '<div class="dsup-card"><h2>ویژگی‌ها و مشخصات</h2><p class="dsup-muted" style="margin-top:0">مشخصات فنی که در تب «اطلاعات تکمیلی» صفحهٔ محصول نمایش داده می‌شود (مثلاً جنس: پلاستیک، وزن: ۲۰۰ گرم). چند مقدار را با | جدا کنید.</p><div id="dsp-info">';
			$rows = $data['info'];
			$n    = max( 3, count( $rows ) + 1 );
			for ( $i = 0; $i < $n; $i++ ) {
				echo '<div class="dsp-irow"><input type="text" name="dsupp_info[' . (int) $i . '][name]" placeholder="نام ویژگی" maxlength="60" value="' . esc_attr( $rows[ $i ]['name'] ?? '' ) . '"><input type="text" name="dsupp_info[' . (int) $i . '][vals]" placeholder="مقدار" maxlength="200" value="' . esc_attr( $rows[ $i ]['vals'] ?? '' ) . '"></div>';
			}
			echo '</div><button type="button" class="dsup-btn gray" id="dsp-info-add">+ ویژگی دیگر</button></div>';
			echo '<script>(function(){var b=document.getElementById("dsp-info-add"),c=document.getElementById("dsp-info");if(!b||!c)return;b.addEventListener("click",function(){var i=c.children.length;if(i>=30)return;var d=document.createElement("div");d.className="dsp-irow";d.innerHTML=\'<input type="text" name="dsupp_info[\'+i+\'][name]" placeholder="نام ویژگی" maxlength="60"><input type="text" name="dsupp_info[\'+i+\'][vals]" placeholder="مقدار" maxlength="200">\';c.appendChild(d);});})();</script>';

			// ۲) تصاویر
			echo '<div class="dsup-card"><h2>تصاویر</h2>';
			echo '<label>تصویر اصلی ' . ( $data['main'] ? '' : '<i class="req">*</i>' ) . '</label>';
			if ( $data['main'] ) {
				echo '<div class="dsp-cur">' . wp_get_attachment_image( $data['main'], 'thumbnail' ) . '<small>تصویر فعلی — برای تغییر، فایل تازه انتخاب کنید</small></div>'; // phpcs:ignore
			}
			echo '<input type="file" name="dsupp_main" accept="image/jpeg,image/png,image/webp,image/gif" data-prev="dsp-prev-main"' . ( ! $pid ? ' required' : '' ) . '><div class="dsp-prev" id="dsp-prev-main"></div>';
			echo '<label>گالری تصاویر <small>(حداکثر ' . (int) self::MAX_GAL . ' تصویر، هرکدام تا ۵ مگابایت)</small></label>';
			if ( $data['gallery'] ) {
				echo '<div class="dsp-gal">';
				foreach ( $data['gallery'] as $gid ) {
					echo '<label class="dsp-gi">' . wp_get_attachment_image( $gid, 'thumbnail' ) . '<span><input type="checkbox" name="dsupp_gal_del[]" value="' . (int) $gid . '"> حذف</span></label>'; // phpcs:ignore
				}
				echo '</div>';
			}
			echo '<input type="file" name="dsupp_gallery[]" multiple accept="image/jpeg,image/png,image/webp,image/gif" data-prev="dsp-prev-gal"><div class="dsp-prev" id="dsp-prev-gal"></div>';
			echo '</div>';
		}

		// ۳) قیمت و موجودی
		echo '<div class="dsup-card"><h2>قیمت و موجودی</h2>';
		if ( ! $pid ) {
			echo '<label>نوع محصول</label><div class="dsp-type">';
			echo '<label class="dsp-opt"><input type="radio" name="dsupp_type" value="simple"' . ( 'variable' !== $data['type'] ? ' checked' : '' ) . '><span><b>محصول ساده</b><small>بدون رنگ/سایز و مشابه آن</small></span></label>';
			echo '<label class="dsp-opt"><input type="radio" name="dsupp_type" value="variable"' . ( 'variable' === $data['type'] ? ' checked' : '' ) . '><span><b>محصول متغیر دارد</b><small>مثلاً رنگ، سایز یا مدل — قیمت و موجودی هرکدام جدا</small></span></label>';
			echo '</div>';
		} else {
			echo '<input type="hidden" name="dsupp_type" value="' . esc_attr( $data['type'] ) . '"><p class="dsup-muted" style="margin-top:0">نوع محصول: <b>' . ( 'variable' === $data['type'] ? 'متغیر' : 'ساده' ) . '</b></p>';
		}
		echo '<div id="dsp-simple"' . ( 'variable' === $data['type'] ? ' hidden' : '' ) . '><div class="dsup-row">';
		echo '<div><label for="dsp-price">قیمت فروش (تومان) <i class="req">*</i></label><input type="text" inputmode="numeric" id="dsp-price" name="dsupp_price" value="' . esc_attr( $data['price'] ) . '" placeholder="مثلاً 850000"></div>';
		echo '<div><label for="dsp-stock">موجودی</label><input type="text" inputmode="numeric" id="dsp-stock" name="dsupp_stock" value="' . esc_attr( $data['stock'] ) . '" placeholder="تعداد موجود"></div>';
		echo '</div></div>';

		echo '<div id="dsp-var"' . ( 'variable' === $data['type'] ? '' : ' hidden' ) . '>';
		if ( ! $limited ) {
			echo '<p class="dsup-muted" style="margin-top:0">ویژگی‌ها ' . DSupp_Panel::tip( 'ویژگی‌هایی که محصول بر اساس آن‌ها تغییر می‌کند را بنویسید (مثلاً «رنگ» با مقادیر «قرمز، آبی»)؛ سپس «ساخت جدول تنوع‌ها» را بزنید و برای هر ترکیب قیمت فروش و موجودی را وارد کنید.' ) . '</p>';
			echo '<div id="dsp-attrs"></div><div class="dsp-vbar"><button type="button" class="dsup-btn gray" id="dsp-addattr">+ ویژگی دیگر</button><button type="button" class="dsup-btn" id="dsp-gen">ساخت جدول تنوع‌ها</button></div>';
		} else {
		}
		echo '<div class="dsp-vt-wrap"><table class="dsp-vt" id="dsp-vt"><thead></thead><tbody></tbody></table></div>';
		echo '<small class="dsp-hint" id="dsp-vhint"></small>';
		echo '</div></div>';

		echo '<div class="dsp-submit"><button type="submit" class="dsup-btn dsp-big">' . ( $limited ? 'ذخیره تغییرات' : ( $pid ? 'ذخیره و ارسال برای بررسی مرکز' : 'ارسال برای بررسی مرکز' ) ) . '</button>';
		echo '<a class="dsup-btn gray dsp-mclose" href="' . $back . '">انصراف</a></div>'; // phpcs:ignore
		echo '</form>';

		// تاریخچه بررسی
		if ( $pid ) {
			$log = self::log_rows( $pid );
			if ( $log ) {
				echo '<div class="dsup-card"><h2>سوابق بررسی</h2><ul class="dsp-log">';
				$names = array( 'submitted' => 'ارسال برای بررسی', 'changes' => 'درخواست اصلاح از مرکز', 'rejected' => 'رد شد', 'approved' => 'تأیید و انتشار', 'edited' => 'ویرایش قیمت/موجودی' );
				foreach ( $log as $e ) {
					echo '<li><b>' . esc_html( $names[ $e['s'] ] ?? $e['s'] ) . '</b> <span>' . esc_html( DSupp::jdate( 'Y/m/d H:i', (int) $e['t'] ) ) . '</span>' . ( $e['n'] ? '<div>' . esc_html( $e['n'] ) . '</div>' : '' ) . '</li>';
				}
				echo '</ul></div>';
			}
		}

		self::form_js( $data, $limited );
	}

	/** ورودی خام ردیف‌های تنوع برای بازنمایی فرم بعد از خطا */
	protected static function posted_vars_raw( array $in ) {
		$out = array();
		foreach ( (array) ( $in['dsupp_var'] ?? array() ) as $v ) {
			if ( ! is_array( $v ) ) { continue; }
			$out[] = array( 'id' => (int) ( $v['id'] ?? 0 ), 'a' => array_map( 'strval', array_values( (array) ( $v['a'] ?? array() ) ) ), 'price' => (string) ( $v['price'] ?? '' ), 'stock' => (string) ( $v['stock'] ?? '' ) );
		}
		return $out;
	}

	protected static function form_js( array $data, $limited ) {
		$init = array( 'attrs' => $data['attrs'], 'vars' => $data['vars'], 'limited' => (bool) $limited, 'max' => self::MAX_ATTR, 'maxv' => self::MAX_VARS );
		echo '<script id="dsp-pf-js">window.DSP_INIT=' . wp_json_encode( $init ) . ';' . <<<'JS'
(function(){
var f=document.getElementById('dsp-pf');if(!f)return;
var I=window.DSP_INIT||{},DIG='۰۱۲۳۴۵۶۷۸۹',ARD='٠١٢٣٤٥٦٧٨٩';
function norm(s){return String(s).replace(/[۰-۹٠-٩]/g,function(c){var i=DIG.indexOf(c);return i>-1?i:ARD.indexOf(c);});}
function $(s,c){return (c||f).querySelector(s);}
function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
/* ارقام فارسی → لاتین */
f.addEventListener('input',function(e){var t=e.target;if(t.matches&&t.matches('[inputmode=numeric]')){var v=norm(t.value);if(v!==t.value)t.value=v;}});
/* نوع محصول */
var simple=document.getElementById('dsp-simple'),vr=document.getElementById('dsp-var');
function typeSync(){var c=f.querySelector('input[name=dsupp_type]:checked'),t=c?c.value:(f.querySelector('input[name=dsupp_type]')||{}).value;var v=t==='variable';simple.hidden=v;vr.hidden=!v;}
Array.prototype.forEach.call(f.querySelectorAll('input[name=dsupp_type]'),function(r){r.addEventListener('change',typeSync);});typeSync();
/* پیش‌نمایش تصاویر */
Array.prototype.forEach.call(f.querySelectorAll('input[type=file][data-prev]'),function(inp){inp.addEventListener('change',function(){var box=document.getElementById(inp.getAttribute('data-prev'));box.innerHTML='';Array.prototype.forEach.call(inp.files,function(file){if(!/^image\//.test(file.type))return;var im=document.createElement('img');im.src=URL.createObjectURL(file);box.appendChild(im);});});});
/* ویژگی‌ها و جدول تنوع */
var attrsBox=document.getElementById('dsp-attrs'),tb=$('#dsp-vt tbody'),th=$('#dsp-vt thead'),hint=document.getElementById('dsp-vhint');
var attrs=(I.attrs||[]).map(function(a){return {name:a.name,vals:(a.vals||[]).join('، ')};});
if(!I.limited&&!attrs.length)attrs=[{name:'',vals:''}];
function drawAttrs(){
 if(!attrsBox)return;attrsBox.innerHTML='';
 attrs.forEach(function(a,i){var d=document.createElement('div');d.className='dsp-arow';
  d.innerHTML='<input type="text" data-k="name" placeholder="نام ویژگی (مثلاً رنگ)" value="'+esc(a.name)+'" maxlength="40"><input type="text" data-k="vals" placeholder="مقادیر با ویرگول جدا شوند: قرمز، آبی، سبز" value="'+esc(a.vals)+'"><button type="button" class="dsup-btn red" data-del="'+i+'" aria-label="حذف ویژگی">×</button>';
  attrsBox.appendChild(d);});
 Array.prototype.forEach.call(attrsBox.querySelectorAll('input'),function(inp,idx){inp.addEventListener('input',function(){var row=Math.floor(idx/2);attrs[row][inp.getAttribute('data-k')]=inp.value;});});
 Array.prototype.forEach.call(attrsBox.querySelectorAll('[data-del]'),function(b){b.addEventListener('click',function(){if(attrs.length<2)return;attrs.splice(+b.getAttribute('data-del'),1);drawAttrs();});});
 var add=document.getElementById('dsp-addattr');if(add)add.disabled=attrs.length>=(I.max||3);
}
function parseVals(s){var seen={},out=[];norm(s).split(/[,،\n]+/).forEach(function(x){x=x.trim();if(x&&!seen[x]){seen[x]=1;out.push(x);}});return out;}
var rows=(I.vars||[]).map(function(v){return {id:v.id||0,a:v.a||[],price:v.price||'',stock:v.stock||''};});
function key(a){return a.join('\u0001');}
function renderRows(names){
 th.innerHTML='<tr>'+names.map(function(n){return '<th>'+esc(n)+'</th>';}).join('')+'<th>قیمت فروش (تومان)</th><th>موجودی</th>'+(I.limited?'':'<th></th>')+'</tr>';
 tb.innerHTML='';
 rows.forEach(function(r,i){var tr=document.createElement('tr');var h='';
  r.a.forEach(function(v,k){h+='<td data-l="'+esc(names[k]||'')+'"><span>'+esc(v)+'</span><input type="hidden" name="dsupp_var['+i+'][a][]" value="'+esc(v)+'"></td>';});
  h+='<td data-l="قیمت"><input type="text" inputmode="numeric" name="dsupp_var['+i+'][price]" value="'+esc(r.price)+'" placeholder="مثلاً 850000"></td>';
  h+='<td data-l="موجودی"><input type="text" inputmode="numeric" name="dsupp_var['+i+'][stock]" value="'+esc(r.stock)+'" placeholder="تعداد"><input type="hidden" name="dsupp_var['+i+'][id]" value="'+(r.id||0)+'"></td>';
  if(!I.limited)h+='<td><button type="button" class="dsup-btn red" data-rm="'+i+'" aria-label="حذف این تنوع">×</button></td>';
  tr.innerHTML=h;tb.appendChild(tr);});
 Array.prototype.forEach.call(tb.querySelectorAll('[data-rm]'),function(b){b.addEventListener('click',function(){rows.splice(+b.getAttribute('data-rm'),1);renderRows(names);});});
 hint.textContent=rows.length?(rows.length+' تنوع — برای هرکدام قیمت فروش را وارد کنید.'):'';
}
function curNames(){return attrs.map(function(a){return a.name.trim();}).filter(Boolean);}
function gen(){
 var list=attrs.map(function(a){return {n:a.name.trim(),v:parseVals(a.vals)};}).filter(function(a){return a.n&&a.v.length;});
 if(!list.length){hint.textContent='حداقل یک ویژگی با نام و مقدار وارد کنید.';return;}
 var combos=[[]];list.forEach(function(a){var n=[];combos.forEach(function(c){a.v.forEach(function(v){n.push(c.concat([v]));});});combos=n;});
 if(combos.length>(I.maxv||60)){hint.textContent='تعداد ترکیب‌ها زیاد است (حداکثر '+(I.maxv||60)+').';return;}
 var old={};rows.forEach(function(r){old[key(r.a)]=r;});
 rows=combos.map(function(c){var o=old[key(c)];return {id:o?o.id:0,a:c,price:o?o.price:'',stock:o?o.stock:''};});
 renderRows(list.map(function(a){return a.n;}));
}
if(!I.limited){drawAttrs();var add=document.getElementById('dsp-addattr');if(add)add.addEventListener('click',function(){if(attrs.length<(I.max||3)){attrs.push({name:'',vals:''});drawAttrs();}});var g=document.getElementById('dsp-gen');if(g)g.addEventListener('click',gen);}
if(rows.length){renderRows(curNames());}
f.addEventListener('submit',function(e){var v=f.querySelector('input[name=dsupp_type]:checked');var isVar=v?v.value==='variable':((f.querySelector('input[name=dsupp_type]')||{}).value==='variable');
 if(isVar&&!rows.length){e.preventDefault();hint.textContent='ابتدا «ساخت جدول تنوع‌ها» را بزنید.';var h=document.getElementById('dsp-var');if(h&&h.scrollIntoView)h.scrollIntoView({behavior:'smooth',block:'center'});}});
/* نام ویژگی‌ها هم همراه فرم ارسال می‌شود */
f.addEventListener('submit',function(){Array.prototype.forEach.call(f.querySelectorAll('.dsp-hid'),function(x){x.remove();});if(I.limited)return;
 attrs.forEach(function(a,i){['name','vals'].forEach(function(k){var h=document.createElement('input');h.type='hidden';h.className='dsp-hid';h.name='dsupp_attr['+i+']['+k+']';h.value=a[k];f.appendChild(h);});});});
})();
</script>
JS;
	}

	/* ------------------------------------------------------------------
	 * ورودی: اعتبارسنجی
	 * ---------------------------------------------------------------- */

	/** ویژگی‌ها: [ [name, vals[]] ] — نام‌ها/مقادیر یکتا و تمیز */
	protected static function parse_attrs( array $in ) {
		$out  = array();
		$seen = array();
		foreach ( (array) ( $in['dsupp_attr'] ?? array() ) as $a ) {
			if ( ! is_array( $a ) ) { continue; }
			$name = DSupp::cut( trim( sanitize_text_field( (string) ( $a['name'] ?? '' ) ) ), 40 );
			$name = rtrim( $name, '…' );
			if ( '' === $name || isset( $seen[ $name ] ) ) { continue; }
			$vals = array();
			foreach ( preg_split( '/[,،\n]+/u', (string) ( $a['vals'] ?? '' ) ) as $v ) {
				$v = trim( sanitize_text_field( $v ) );
				$v = rtrim( DSupp::cut( $v, 40 ), '…' );
				if ( '' !== $v && ! in_array( $v, $vals, true ) ) { $vals[] = $v; }
			}
			if ( ! $vals ) { continue; }
			$seen[ $name ] = 1;
			$out[]         = array( 'name' => $name, 'vals' => array_slice( $vals, 0, 30 ) );
			if ( count( $out ) >= self::MAX_ATTR ) { break; }
		}
		return $out;
	}

	/** ویژگی‌های اطلاع‌رسانی از ورودی: [ [name, vals[]] ] */
	protected static function parse_info( array $in ) {
		$out = array();
		foreach ( (array) ( $in['dsupp_info'] ?? array() ) as $r ) {
			if ( ! is_array( $r ) || count( $out ) >= 30 ) { continue; }
			$n = mb_substr( trim( sanitize_text_field( (string) ( $r['name'] ?? '' ) ) ), 0, 60 );
			$v = array_values( array_filter( array_map( function ( $x ) { return trim( sanitize_text_field( $x ) ); }, explode( '|', (string) ( $r['vals'] ?? '' ) ) ), 'strlen' ) );
			if ( '' !== $n && $v ) { $out[] = array( 'name' => $n, 'vals' => $v ); }
		}
		return $out;
	}

	/** ویژگی‌های تاکسونومی مرکز که نباید پاک شوند */
	protected static function keep_tax_attrs( $product ) {
		$keep = array();
		foreach ( $product->get_attributes() as $a ) { if ( is_object( $a ) && method_exists( $a, 'is_taxonomy' ) && $a->is_taxonomy() ) { $keep[] = $a; } }
		return $keep;
	}

	/** جایگزینی ویژگی‌های اطلاع‌رسانی؛ ویژگی‌های تنوع و تاکسونومی دست‌نخورده می‌مانند */
	protected static function apply_info( $product, array $info ) {
		$all = array();
		foreach ( $product->get_attributes() as $a ) {
			if ( is_object( $a ) && ( ( method_exists( $a, 'get_variation' ) && $a->get_variation() ) || ( method_exists( $a, 'is_taxonomy' ) && $a->is_taxonomy() ) ) ) { $all[] = $a; }
		}
		$pos = count( $all );
		foreach ( $info as $r ) {
			$at = new WC_Product_Attribute();
			$at->set_id( 0 );
			$at->set_name( $r['name'] );
			$at->set_options( $r['vals'] );
			$at->set_position( $pos++ );
			$at->set_visible( true );
			$at->set_variation( false );
			$all[] = $at;
		}
		$product->set_attributes( $all );
	}

	/** امضای محتوا برای تشخیص تغییر (توضیحات، ویژگی‌ها، تصاویر) */
	protected static function content_sig( $p ) {
		if ( ! $p ) { return ''; }
		$info = array();
		foreach ( $p->get_attributes() as $a ) { if ( is_object( $a ) && method_exists( $a, 'get_variation' ) && ! $a->get_variation() ) { $info[] = $a->get_name() . '=' . implode( '|', (array) $a->get_options() ); } }
		return md5( $p->get_name() . "\x01" . $p->get_description() . "\x01" . $p->get_short_description() . "\x01" . $p->get_image_id() . "\x01" . implode( ',', (array) $p->get_gallery_image_ids() ) . "\x01" . implode( ';', $info ) );
	}

	protected static function int_or_null( $raw ) {
		$s = DSupp::norm_num( $raw );
		if ( '' === $s ) { return null; }
		return max( 0, (int) $s );
	}

	/**
	 * @return array [ok(bool), msg|err, pid]
	 */
	public static function save( $tid, array $in, array $files ) {
		self::$old = $in;
		self::$err = '';
		$tid   = (int) $tid;
		$pid   = isset( $in['dsupp_pid'] ) ? absint( $in['dsupp_pid'] ) : 0;
		if ( $pid ) {
			if ( DSupp::product_supplier_id( $pid ) !== $tid ) { return array( false, 'noorder', 0 ); }
		}
		$state   = $pid ? self::state( $pid ) : '';
		$limited = ( 'published' === $state );
		$type    = ( isset( $in['dsupp_type'] ) && 'variable' === $in['dsupp_type'] ) ? 'variable' : 'simple';
		if ( $pid ) { $cur = wc_get_product( $pid ); $type = ( $cur && $cur->is_type( 'variable' ) ) ? 'variable' : 'simple'; }

		$title = isset( $in['dsupp_title'] ) ? trim( sanitize_text_field( (string) $in['dsupp_title'] ) ) : '';
		$desc  = isset( $in['dsupp_desc'] ) ? wp_kses_post( (string) $in['dsupp_desc'] ) : '';
		$short = isset( $in['dsupp_short'] ) ? wp_kses_post( (string) $in['dsupp_short'] ) : '';
		if ( function_exists( 'mb_substr' ) ) { $title = mb_substr( $title, 0, 120, 'UTF-8' ); $desc = mb_substr( $desc, 0, 10000, 'UTF-8' ); $short = mb_substr( $short, 0, 1000, 'UTF-8' ); }
		$info = self::parse_info( $in );
		$sig0 = ( $pid && ! empty( $cur ) ) ? self::content_sig( $cur ) : '';
		if ( mb_strlen( $title, 'UTF-8' ) < 3 ) { return self::fail( 'عنوان محصول را وارد کنید (حداقل ۳ حرف).' ); }

		// تصاویر (اعتبارسنجی پیش از ساخت محصول)
		$main_ok = ! empty( $files['dsupp_main']['name'] ) && UPLOAD_ERR_NO_FILE !== (int) ( $files['dsupp_main']['error'] ?? 4 );
		{
			if ( ! $pid && ! $main_ok ) { return self::fail( 'تصویر اصلی محصول را انتخاب کنید.' ); }
			if ( $main_ok && ( $m = self::check_image( $files['dsupp_main'] ) ) ) { return self::fail( 'تصویر اصلی: ' . $m ); }
			$gal = self::gallery_files( $files );
			if ( count( $gal ) > self::MAX_GAL ) { return self::fail( 'حداکثر ' . self::MAX_GAL . ' تصویر در گالری مجاز است.' ); }
			foreach ( $gal as $i => $g ) { if ( $m = self::check_image( $g ) ) { return self::fail( 'تصویر گالری ' . ( $i + 1 ) . ': ' . $m ); } }
		}

		// قیمت/موجودی
		$simple_cost  = 0.0;
		$simple_stock = null;
		$attrs        = array();
		$vars         = array();
		if ( 'simple' === $type ) {
			$simple_cost = (float) DSupp::norm_num( $in['dsupp_price'] ?? '' );
			if ( $simple_cost <= 0 ) { return self::fail( 'قیمت فروش را وارد کنید.' ); }
			$simple_stock = self::int_or_null( $in['dsupp_stock'] ?? '' );
		} else {
			$existing = array();
			if ( $pid ) {
				foreach ( $cur->get_children() as $vid ) { $existing[ (int) $vid ] = true; }
			}
			if ( $limited ) {
				// فقط قیمت/موجودی تنوع‌های موجود
				foreach ( (array) ( $in['dsupp_var'] ?? array() ) as $v ) {
					$vid = (int) ( $v['id'] ?? 0 );
					if ( ! $vid || ! isset( $existing[ $vid ] ) ) { continue; }
					$c = (float) DSupp::norm_num( $v['price'] ?? '' );
					if ( $c <= 0 ) { return self::fail( 'قیمت فروش همهٔ تنوع‌ها را وارد کنید.' ); }
					$vars[] = array( 'id' => $vid, 'price' => $c, 'stock' => self::int_or_null( $v['stock'] ?? '' ) );
				}
				if ( ! $vars ) { return self::fail( 'تنوعی برای ذخیره ارسال نشد.' ); }
			} else {
				$attrs = self::parse_attrs( $in );
				if ( ! $attrs ) { return self::fail( 'حداقل یک ویژگی (مثل رنگ) با مقدارهایش تعریف کنید.' ); }
				$seen = array();
				foreach ( (array) ( $in['dsupp_var'] ?? array() ) as $v ) {
					if ( ! is_array( $v ) ) { continue; }
					$a = array_values( array_map( 'strval', (array) ( $v['a'] ?? array() ) ) );
					if ( count( $a ) !== count( $attrs ) ) { continue; }
					$okc = true;
					foreach ( $a as $k => $val ) { if ( ! in_array( $val, $attrs[ $k ]['vals'], true ) ) { $okc = false; } }
					$key = implode( "\x01", $a );
					if ( ! $okc || isset( $seen[ $key ] ) ) { continue; }
					$seen[ $key ] = 1;
					$c = (float) DSupp::norm_num( $v['price'] ?? '' );
					if ( $c <= 0 ) { return self::fail( 'برای همهٔ تنوع‌ها قیمت فروش وارد کنید (' . implode( ' / ', $a ) . ').' ); }
					$vid    = (int) ( $v['id'] ?? 0 );
					$vars[] = array( 'id' => isset( $existing[ $vid ] ) ? $vid : 0, 'a' => $a, 'price' => $c, 'stock' => self::int_or_null( $v['stock'] ?? '' ) );
				}
				if ( ! $vars ) { return self::fail( 'جدول تنوع‌ها خالی است؛ «ساخت جدول تنوع‌ها» را بزنید.' ); }
				if ( count( $vars ) > self::MAX_VARS ) { return self::fail( 'تعداد تنوع‌ها زیاد است.' ); }
			}
		}

		// ---- ذخیره ----
		if ( $pid ) {
			$product = $cur;
		} else {
			$product = ( 'variable' === $type ) ? new WC_Product_Variable() : new WC_Product_Simple();
		}
		$product->set_name( $title );
		$product->set_description( $desc );
		$product->set_short_description( $short );
		if ( ! $pid ) {
			$product->set_status( 'draft' );
			$product->set_catalog_visibility( 'visible' );
		}
		if ( 'simple' === $type ) {
			if ( null !== $simple_stock ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( $simple_stock );
				$product->set_stock_status( $simple_stock > 0 ? 'instock' : 'outofstock' );
			} else {
				$product->set_manage_stock( false );
			}
		}
		if ( 'variable' === $type && ! $limited ) {
			$pa = array();
			foreach ( $attrs as $i => $a ) {
				$at = new WC_Product_Attribute();
				$at->set_id( 0 );
				$at->set_name( $a['name'] );
				$at->set_options( $a['vals'] );
				$at->set_position( $i );
				$at->set_visible( true );
				$at->set_variation( true );
				$pa[] = $at;
			}
			$product->set_attributes( array_merge( $pa, self::keep_tax_attrs( $product ) ) );
		}
		self::apply_info( $product, $info );
		$created = ! $pid;
		$new_id  = (int) $product->save();
		if ( ! $new_id ) { return self::fail( 'ذخیرهٔ محصول ناموفق بود؛ دوباره تلاش کنید.' ); }
		$pid = $new_id;

		// تصاویر
		{
			$ids = self::upload_all( $pid, $files, isset( $in['dsupp_gal_del'] ) ? (array) $in['dsupp_gal_del'] : array(), $product );
			if ( is_string( $ids ) ) {
				if ( $created ) { wp_delete_post( $pid, true ); } // محصول نیمه‌کاره نماند
				return self::fail( $ids );
			}
			$product = wc_get_product( $pid );
		}

		// قیمت‌ها/تنوع‌ها
		if ( 'simple' === $type ) {
			update_post_meta( $pid, DSUPP_META_COST, (string) $simple_cost );
		} else {
			self::save_variations( $product, $attrs, $vars, $limited );
		}

		// متای تامین‌کننده
		update_post_meta( $pid, DSUPP_META_TID, $tid );
		update_post_meta( $pid, DSUPP_META_TNAME, DSupp::term_name( $tid ) );
		update_post_meta( $pid, DSUPP_META_SUBMITTED, 1 );
		if ( function_exists( 'wp_set_object_terms' ) ) { wp_set_object_terms( $pid, array( $tid ), DSUPP_TAX, false ); }

		if ( $limited ) {
			DSupp_Panel::apply_price( $pid, $tid );
			$chg = ( $sig0 !== self::content_sig( wc_get_product( $pid ) ) );
			self::log( $pid, 'edited', $chg ? 'قیمت/موجودی و محتوا (توضیحات، ویژگی‌ها یا تصاویر) توسط تامین‌کننده ویرایش شد' : 'قیمت/موجودی توسط تامین‌کننده به‌روز شد' );
			if ( $chg ) { self::notify_center( $pid, $tid, 'edited' ); }
			self::$old = array();
			return array( true, 'prod_saved', $pid );
		}
		$was = $state;
		update_post_meta( $pid, self::RV, 'submitted' );
		delete_post_meta( $pid, self::RN );
		if ( 'draft' !== self::status_of( $pid ) ) { wp_update_post( array( 'ID' => $pid, 'post_status' => 'draft' ) ); }
		self::log( $pid, 'submitted', $was ? 'ارسال مجدد پس از ' . ( 'changes' === $was ? 'درخواست اصلاح' : ( 'rejected' === $was ? 'رد' : 'ویرایش' ) ) : '' );
		self::notify_center( $pid, $tid, $was ? 'resubmitted' : 'new' );
		self::$old = array();
		return array( true, 'prod_pending', $pid );
	}

	protected static function fail( $msg ) {
		self::$err = $msg;
		return array( false, $msg, 0 );
	}

	/** ذخیرهٔ تنوع‌ها (ایجاد/به‌روزرسانی/حذف) و قیمت پایهٔ والد */
	protected static function save_variations( $product, array $attrs, array $vars, $limited ) {
		$pid  = (int) $product->get_id();
		$keep = array();
		$min  = 0.0;
		foreach ( $vars as $v ) {
			$var = $v['id'] ? wc_get_product( $v['id'] ) : new WC_Product_Variation();
			if ( ! $var ) { continue; }
			if ( ! $v['id'] ) {
				$var->set_parent_id( $pid );
				$var->set_status( 'publish' );
				$map = array();
				foreach ( $attrs as $k => $a ) { $map[ sanitize_title( $a['name'] ) ] = $v['a'][ $k ]; }
				$var->set_attributes( $map );
			}
			if ( null !== $v['stock'] ) {
				$var->set_manage_stock( true );
				$var->set_stock_quantity( $v['stock'] );
				$var->set_stock_status( $v['stock'] > 0 ? 'instock' : 'outofstock' );
			} else {
				$var->set_manage_stock( false );
			}
			$vid = (int) $var->save();
			if ( ! $vid ) { continue; }
			update_post_meta( $vid, DSUPP_META_COST, (string) $v['price'] );
			$keep[] = $vid;
			$min    = ( 0.0 === $min ) ? $v['price'] : min( $min, $v['price'] );
		}
		if ( ! $limited ) {
			foreach ( $product->get_children() as $old ) {
				if ( ! in_array( (int) $old, $keep, true ) ) { wp_delete_post( (int) $old, true ); }
			}
		}
		update_post_meta( $pid, DSUPP_META_COST, (string) $min ); // کمترین قیمت — برای نمایش در فهرست‌ها
		if ( class_exists( 'WC_Product_Variable' ) && method_exists( 'WC_Product_Variable', 'sync' ) ) { WC_Product_Variable::sync( $pid ); }
	}

	/* ------------------------------------------------------------------
	 * تصاویر
	 * ---------------------------------------------------------------- */

	protected static function check_image( array $f ) {
		if ( (int) ( $f['error'] ?? 0 ) !== UPLOAD_ERR_OK ) { return 'آپلود ناموفق بود (حجم زیاد یا خطای شبکه).'; }
		if ( (int) ( $f['size'] ?? 0 ) > self::MAX_BYTES ) { return 'حجم فایل بیش از ۵ مگابایت است.'; }
		$chk = wp_check_filetype_and_ext( (string) $f['tmp_name'], (string) $f['name'], array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' ) );
		if ( empty( $chk['type'] ) || 0 !== strpos( (string) $chk['type'], 'image/' ) ) { return 'فقط تصویر JPG، PNG، WebP یا GIF مجاز است.'; }
		return '';
	}

	/** گالری چندفایلی ← آرایهٔ فایل‌های تکی (فقط آپلودهای واقعی) */
	protected static function gallery_files( array $files ) {
		$out = array();
		if ( empty( $files['dsupp_gallery']['name'] ) || ! is_array( $files['dsupp_gallery']['name'] ) ) { return $out; }
		foreach ( $files['dsupp_gallery']['name'] as $i => $n ) {
			if ( '' === (string) $n || UPLOAD_ERR_NO_FILE === (int) $files['dsupp_gallery']['error'][ $i ] ) { continue; }
			$out[] = array( 'name' => $n, 'type' => $files['dsupp_gallery']['type'][ $i ], 'tmp_name' => $files['dsupp_gallery']['tmp_name'][ $i ], 'error' => $files['dsupp_gallery']['error'][ $i ], 'size' => $files['dsupp_gallery']['size'][ $i ] );
		}
		return $out;
	}

	/** @return true|string true یا پیام خطا */
	protected static function upload_all( $pid, array $files, array $del, $product ) {
		if ( ! function_exists( 'media_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		$main_id = (int) $product->get_image_id();
		if ( ! empty( $files['dsupp_main']['name'] ) && UPLOAD_ERR_NO_FILE !== (int) $files['dsupp_main']['error'] ) {
			$_FILES['dsupp_main_one'] = $files['dsupp_main'];
			$a = media_handle_upload( 'dsupp_main_one', $pid, array(), array( 'test_form' => false ) );
			if ( is_wp_error( $a ) ) { return 'بارگذاری تصویر اصلی ناموفق بود.'; }
			$main_id = (int) $a;
		}
		$gal = array_map( 'intval', (array) $product->get_gallery_image_ids() );
		$del = array_map( 'intval', $del );
		$gal = array_values( array_diff( $gal, $del ) );
		foreach ( self::gallery_files( $files ) as $i => $g ) {
			if ( count( $gal ) >= self::MAX_GAL ) { break; }
			$_FILES[ 'dsupp_g_' . $i ] = $g;
			$a = media_handle_upload( 'dsupp_g_' . $i, $pid, array(), array( 'test_form' => false ) );
			if ( ! is_wp_error( $a ) ) { $gal[] = (int) $a; }
		}
		$product->set_image_id( $main_id );
		$product->set_gallery_image_ids( $gal );
		$product->save();
		return true;
	}

	/* ------------------------------------------------------------------
	 * حذف
	 * ---------------------------------------------------------------- */

	public static function delete_own( $tid, $pid ) {
		$pid = (int) $pid;
		if ( ! $pid || DSupp::product_supplier_id( $pid ) !== (int) $tid ) { return 'noorder'; }
		if ( 'published' === self::state( $pid ) ) { return 'cant'; }
		wp_trash_post( $pid );
		return 'prod_deleted';
	}

	/* ------------------------------------------------------------------
	 * اعلان به مرکز / تامین‌کننده
	 * ---------------------------------------------------------------- */

	public static function notify_center( $pid, $tid, $kind ) {
		$to = (string) get_option( 'admin_email', '' );
		if ( ! $to ) { return; }
		$name = DSupp::term_name( $tid );
		$subj = ( 'new' === $kind ? 'محصول جدید از تامین‌کننده: ' : ( 'edited' === $kind ? 'ویرایش محتوای محصول منتشرشده توسط تامین‌کننده: ' : 'ارسال مجدد محصول از تامین‌کننده: ' ) ) . $name;
		$body = 'edited' === $kind
			? "تامین‌کنندهٔ «{$name}» توضیحات، ویژگی‌ها یا تصاویر یک محصول منتشرشده را ویرایش کرد (بلافاصله روی سایت اعمال شده است).\n\nمحصول: " . get_the_title( $pid ) . "\n\nمشاهده: " . get_edit_post_link( $pid, 'raw' )
			: "تامین‌کنندهٔ «{$name}» محصولی را برای بررسی ارسال کرد.\n\nمحصول: " . get_the_title( $pid ) . "\n\nبررسی و انتشار: " . admin_url( 'admin.php?page=dsupp-pending' );
		wp_mail( $to, $subj, $body );
		delete_transient( 'dsupp_pend_n' );
	}

	protected static function notify_supplier( $pid, $tid, $state, $note ) {
		$uid = DSupp_Panel::linked_uid( $tid );
		$u   = $uid ? get_userdata( $uid ) : false;
		if ( ! $u || empty( $u->user_email ) ) { return; }
		$titles = array( 'approved' => 'محصول شما منتشر شد', 'changes' => 'مرکز اصلاح محصول شما را خواسته است', 'rejected' => 'محصول شما تأیید نشد' );
		$body   = 'محصول «' . get_the_title( $pid ) . "»:\n" . ( $titles[ $state ] ?? '' ) . ( $note ? "\n\nپیام مرکز: " . $note : '' ) . "\n\nوضعیت را در پنل تامین‌کننده ببینید.";
		wp_mail( $u->user_email, $titles[ $state ] ?? 'وضعیت محصول', $body );
	}

	/* ------------------------------------------------------------------
	 * مرکز: شمارنده، صفحه، تصمیم‌ها
	 * ---------------------------------------------------------------- */

	/** شناسهٔ محصولات منتظر بررسی (draft با review=submitted + pending قدیمی) */
	public static function pending_ids() {
		$ids = array();
		foreach ( array( 'pending', 'draft' ) as $st ) {
			$q = get_posts( array(
				'post_type' => 'product', 'post_status' => $st, 'numberposts' => -1, 'fields' => 'ids', 'no_found_rows' => true,
				'meta_key' => DSUPP_META_SUBMITTED, 'meta_value' => '1', // phpcs:ignore
			) );
			foreach ( (array) $q as $id ) {
				if ( ! DSupp::product_supplier_id( $id ) ) { continue; }
				if ( 'submitted' === self::state( $id ) ) { $ids[] = (int) $id; }
			}
		}
		return array_values( array_unique( $ids ) );
	}

	public static function pending_count() {
		$n = get_transient( 'dsupp_pend_n' );
		if ( false === $n ) {
			$n = count( self::pending_ids() );
			set_transient( 'dsupp_pend_n', $n, 120 );
		}
		return (int) $n;
	}

	/** همهٔ محصولات ثبت‌شده با وضعیت مشخص (برای صفحهٔ مرکز) */
	protected static function ids_by_state( $want ) {
		$out = array();
		foreach ( array( 'pending', 'draft' ) as $st ) {
			$q = get_posts( array(
				'post_type' => 'product', 'post_status' => $st, 'numberposts' => 100, 'fields' => 'ids', 'no_found_rows' => true,
				'meta_key' => DSUPP_META_SUBMITTED, 'meta_value' => '1', // phpcs:ignore
			) );
			foreach ( (array) $q as $id ) {
				if ( DSupp::product_supplier_id( $id ) && self::state( $id ) === $want ) { $out[] = (int) $id; }
			}
		}
		return $out;
	}

	protected static function review_card( $pid ) {
		$tid  = DSupp::product_supplier_id( $pid );
		$p    = wc_get_product( $pid );
		if ( ! $p ) { return; }
		$state = self::state( $pid );
		$f     = DSupp_Panel::formula( $tid );
		$m     = DSupp_Panel::resolve_markup( $pid, $tid );
		$img   = $p->get_image_id() ? wp_get_attachment_image( $p->get_image_id(), 'medium' ) : '';
		echo '<div class="box dsp-rv"><div class="dsp-rv-h">';
		echo '<div class="dsp-rv-img">' . ( $img ?: '<span class="muted">بدون تصویر</span>' ) . '</div>'; // phpcs:ignore
		echo '<div class="dsp-rv-i"><h3>' . esc_html( $p->get_name() ) . ' <span class="dsp-lbl">تامین‌کننده: ' . esc_html( DSupp::term_name( $tid ) ) . '</span></h3>';
		echo '<p class="muted">#' . (int) $pid . ' · ' . ( $p->is_type( 'variable' ) ? 'محصول متغیر' : 'محصول ساده' ) . ' · ' . self::badge( $state ) . ' · سود مرکز: ' . esc_html( DSupp_Panel::markup_label( $m ) ) . ' (' . esc_html( $m['source_label'] ) . ')</p>'; // phpcs:ignore
		$d = wp_strip_all_tags( (string) $p->get_description() );
		if ( $d ) { echo '<p>' . esc_html( function_exists( 'mb_substr' ) ? mb_substr( $d, 0, 280, 'UTF-8' ) : substr( $d, 0, 280 ) ) . '</p>'; }
		$gal = (array) $p->get_gallery_image_ids();
		if ( $gal ) { echo '<div class="dsp-rv-gal">'; foreach ( $gal as $g ) { echo wp_get_attachment_image( $g, 'thumbnail' ); } echo '</div>'; } // phpcs:ignore
		echo '</div></div>';
		$fm = array( 'type' => $m['type'], 'value' => $m['value'] );
		if ( $p->is_type( 'variable' ) ) {
			echo '<table class="widefat striped"><thead><tr><th>تنوع</th><th>قیمت تامین‌کننده</th><th>قیمت نهایی (طبق فرمول)</th><th>موجودی</th></tr></thead><tbody>';
			foreach ( $p->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( ! $v ) { continue; }
				$c  = (float) DSupp::norm_num( (string) get_post_meta( (int) $vid, DSUPP_META_COST, true ) );
				$at = array();
				foreach ( (array) $v->get_attributes() as $val ) { $at[] = (string) $val; }
				echo '<tr><td>' . esc_html( implode( ' / ', $at ) ) . '</td><td>' . esc_html( DSupp_Panel::money( $c ) ) . '</td><td><b>' . esc_html( DSupp_Panel::money( DSupp_Panel::price_final( $c, $fm ) ) ) . '</b></td><td>' . esc_html( $v->get_manage_stock() ? (string) (int) $v->get_stock_quantity() : '—' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			$c = (float) DSupp::norm_num( DSupp_Panel::product_price_cost( $pid ) );
			echo '<p>قیمت تامین‌کننده: <b>' . esc_html( DSupp_Panel::money( $c ) ) . '</b> · قیمت نهایی (طبق فرمول): <b>' . esc_html( DSupp_Panel::money( DSupp_Panel::price_final( $c, $fm ) ) ) . '</b> · موجودی: ' . esc_html( $p->get_manage_stock() ? (string) (int) $p->get_stock_quantity() : '—' ) . '</p>';
		}
		if ( self::note( $pid ) && 'submitted' !== $state ) { echo '<p class="muted"><b>آخرین پیام به تامین‌کننده:</b> ' . esc_html( self::note( $pid ) ) . '</p>'; }
		echo '<div class="dsp-rv-act">';
		echo '<a class="button" href="' . esc_url( admin_url( 'post.php?post=' . (int) $pid . '&action=edit' ) ) . '" target="_blank">ویرایش در ووکامرس</a> ';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( 'dsupp_approve_' . $pid, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="dsupp_approve"><input type="hidden" name="dsupp_pid" value="' . (int) $pid . '"><button class="button button-primary">تأیید و انتشار</button></form>';
		echo '<details class="dsp-rv-d"><summary class="button">درخواست اصلاح</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'dsupp_changes_' . $pid, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="dsupp_changes"><input type="hidden" name="dsupp_pid" value="' . (int) $pid . '"><textarea name="dsupp_note" rows="3" required placeholder="چه چیزی باید اصلاح شود؟ (به تامین‌کننده نمایش داده می‌شود)"></textarea><button class="button">ارسال درخواست اصلاح</button></form></details>';
		echo '<details class="dsp-rv-d"><summary class="button">رد</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'dsupp_reject_' . $pid, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="dsupp_reject"><input type="hidden" name="dsupp_pid" value="' . (int) $pid . '"><textarea name="dsupp_note" rows="3" required placeholder="دلیل رد (به تامین‌کننده نمایش داده می‌شود)"></textarea><button class="button">رد محصول</button></form></details>';
		echo '</div></div>';
	}

	public static function page_review() {
		if ( ! current_user_can( DSupp_Panel::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		DSupp_Panel::admin_css_pub();
		echo '<style>.dsp-rv-h{display:flex;gap:16px;align-items:flex-start}.dsp-rv-img{width:120px;flex-shrink:0}.dsp-rv-img img{width:120px;height:auto;border-radius:10px}.dsp-rv-i{flex:1;min-width:0}.dsp-rv-i h3{margin:0 0 4px}.dsp-lbl{display:inline-block;background:#e6f6f0;color:#0f7a52;border-radius:99px;padding:2px 10px;font-size:11.5px;font-weight:700;margin-inline-start:6px}.dsp-rv-gal img{width:54px;height:54px;object-fit:cover;border-radius:8px;margin:2px}.dsp-rv-act{margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start}.dsp-rv-d{display:inline-block}.dsp-rv-d summary{cursor:pointer;list-style:none}.dsp-rv-d form{margin-top:8px;min-width:280px}.dsp-rv-d textarea{width:100%;margin-bottom:6px}</style>';
		echo '<h1>محصولات تامین‌کننده‌ها — بررسی و انتشار</h1>';
		DSupp_Panel::admin_msg_pub( array( 'approved' => 'محصول تأیید و منتشر شد؛ قیمت نهایی هم اعمال گردید.', 'rejected' => 'محصول رد شد و دلیل برای تامین‌کننده نمایش داده می‌شود.', 'changes' => 'درخواست اصلاح برای تامین‌کننده ثبت شد.', 'badnote' => 'متن پیام (حداقل ۵ حرف) لازم است.' ) );
		$wait = self::ids_by_state( 'submitted' );
		echo '<h2>در انتظار بررسی (' . count( $wait ) . ')</h2>';
		if ( ! $wait ) { echo '<div class="box"><p class="muted">محصول در انتظاری از هیچ تامین‌کننده‌ای نیست.</p></div>'; }
		foreach ( $wait as $id ) { self::review_card( $id ); }
		foreach ( array( 'changes' => 'منتظر اصلاح تامین‌کننده', 'rejected' => 'ردشده' ) as $k => $label ) {
			$ids = self::ids_by_state( $k );
			if ( ! $ids ) { continue; }
			echo '<h2>' . esc_html( $label ) . ' (' . count( $ids ) . ')</h2>';
			foreach ( $ids as $id ) { self::review_card( $id ); }
		}
		echo '</div>';
	}

	protected static function guard( $nonce_action, $pid ) {
		if ( ! current_user_can( DSupp_Panel::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( $nonce_action . $pid );
	}

	protected static function back( $msg ) {
		delete_transient( 'dsupp_pend_n' );
		wp_safe_redirect( add_query_arg( array( 'page' => 'dsupp-pending', 'dsupp_m' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** انتشار (چه از این صفحه، چه از دکمهٔ «انتشار» ووکامرس) */
	public static function approve_product( $pid ) {
		$tid = DSupp::product_supplier_id( $pid );
		if ( ! $pid || ! $tid ) { return false; }
		update_post_meta( $pid, self::RV, 'approved' );
		delete_post_meta( $pid, self::RN );
		if ( 'publish' !== self::status_of( $pid ) ) { wp_update_post( array( 'ID' => $pid, 'post_status' => 'publish' ) ); }
		DSupp_Panel::apply_price( $pid, $tid );
		self::log( $pid, 'approved' );
		self::notify_supplier( $pid, $tid, 'approved', '' );
		return true;
	}

	public static function handle_approve() {
		$pid = isset( $_POST['dsupp_pid'] ) ? absint( $_POST['dsupp_pid'] ) : 0;
		self::guard( 'dsupp_approve_', $pid );
		self::approve_product( $pid );
		self::back( 'approved' );
	}

	protected static function decide( $pid, $state, $note ) {
		$tid = DSupp::product_supplier_id( $pid );
		if ( ! $pid || ! $tid ) { return; }
		update_post_meta( $pid, self::RV, $state );
		update_post_meta( $pid, self::RN, $note );
		if ( 'draft' !== self::status_of( $pid ) ) { wp_update_post( array( 'ID' => $pid, 'post_status' => 'draft' ) ); }
		self::log( $pid, $state, $note );
		self::notify_supplier( $pid, $tid, $state, $note );
	}

	public static function handle_changes() {
		$pid = isset( $_POST['dsupp_pid'] ) ? absint( $_POST['dsupp_pid'] ) : 0;
		self::guard( 'dsupp_changes_', $pid );
		$note = DSupp::cut( sanitize_textarea_field( wp_unslash( $_POST['dsupp_note'] ?? '' ) ), 500 );
		if ( mb_strlen( $note, 'UTF-8' ) < 5 ) { self::back( 'badnote' ); }
		self::decide( $pid, 'changes', $note );
		self::back( 'changes' );
	}

	public static function handle_reject() {
		$pid = isset( $_POST['dsupp_pid'] ) ? absint( $_POST['dsupp_pid'] ) : 0;
		self::guard( 'dsupp_reject_', $pid );
		$note = DSupp::cut( sanitize_textarea_field( wp_unslash( $_POST['dsupp_note'] ?? '' ) ), 500 );
		if ( mb_strlen( $note, 'UTF-8' ) < 5 ) { self::back( 'badnote' ); }
		self::decide( $pid, 'rejected', $note );
		self::back( 'rejected' );
	}

	/** انتشار از خودِ ویرایشگر ووکامرس هم قیمت نهایی را اعمال کند و وضعیت را «تأیید» کند */
	public static function on_transition( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || ! is_object( $post ) || 'product' !== ( $post->post_type ?? '' ) ) { return; }
		$pid = (int) $post->ID;
		$tid = DSupp::product_supplier_id( $pid );
		if ( ! $tid || ! get_post_meta( $pid, DSUPP_META_SUBMITTED, true ) ) { return; }
		update_post_meta( $pid, self::RV, 'approved' );
		delete_post_meta( $pid, self::RN );
		DSupp_Panel::apply_price( $pid, $tid );
		self::log( $pid, 'approved' );
		delete_transient( 'dsupp_pend_n' );
	}

	/** اعلان مدیریتی: تعداد محصول منتظر بررسی */
	public static function admin_notice() {
		if ( ! current_user_can( DSupp_Panel::CAP ) ) { return; }
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
		if ( 'dsupp-pending' === $page ) { return; }
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ok     = ( $screen && 'dashboard' === $screen->id ) || 0 === strpos( $page, 'dsh-' ) || 0 === strpos( $page, 'dsupp-' ) || 0 === strpos( $page, 'dastyar' );
		if ( ! $ok ) { return; }
		$n = self::pending_count();
		if ( $n < 1 ) { return; }
		echo '<div class="notice notice-warning"><p><b>' . (int) $n . ' محصول جدید از تامین‌کننده‌ها</b> منتظر بررسی شماست. <a href="' . esc_url( admin_url( 'admin.php?page=dsupp-pending' ) ) . '">بررسی و انتشار ←</a></p></div>';
	}
}
