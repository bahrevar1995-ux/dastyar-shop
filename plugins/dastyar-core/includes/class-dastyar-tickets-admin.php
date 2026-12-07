<?php
/**
 * بخش مدیریتی تیکت در پیشخوان مرکز (v1.23.0):
 * تنظیمات دپارتمان/ضرورت/پیامک، ستون‌ها و فیلترها، متاباکس گفتگو و پاسخ،
 * حباب شمارنده در منو و نوار بالا، اعلان صوتی با Heartbeat.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Tickets_Admin {

	const PT = 'dastyar_ticket';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
		add_action( 'admin_menu', array( $this, 'menu_bubbles' ), 999 );
		add_action( 'admin_menu', array( $this, 'trim_menu' ), 998 );
		add_action( 'admin_post_dastyar_save_tk_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_dastyar_tk_staff_new', array( $this, 'handle_staff_new' ) );
		add_action( 'wp_ajax_dastyar_tk_staff_reply', array( $this, 'ajax_staff_reply' ) );

		add_filter( 'manage_' . self::PT . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::PT . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'filters' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_filters' ) );
		add_filter( 'views_edit-' . self::PT, array( $this, 'views' ) );
		add_filter( 'post_class', array( $this, 'row_class' ), 10, 3 );

		add_action( 'add_meta_boxes_' . self::PT, array( $this, 'metaboxes' ) );
		add_action( 'save_post_' . self::PT, array( $this, 'save_box' ), 10, 2 );
		add_action( 'load-post.php', array( $this, 'mark_read_on_open' ) );

		add_action( 'admin_footer', array( __CLASS__, 'js' ), 99 );
		add_action( 'admin_head', array( $this, 'css' ) );
	}

	/* ------------------------------ منو ------------------------------ */

	public function menu() {
		add_submenu_page( 'edit.php?post_type=' . self::PT, 'ثبت تیکت برای فروشنده', '+ تیکت برای فروشنده', 'manage_woocommerce', 'dastyar-ticket-new', array( $this, 'page_staff_new' ) );
		add_submenu_page( 'edit.php?post_type=' . self::PT, 'تنظیمات تیکت', 'تنظیمات تیکت', 'manage_woocommerce', 'dastyar-ticket-settings', array( $this, 'page_settings' ) );
	}

	public function trim_menu() {
		remove_submenu_page( 'edit.php?post_type=' . self::PT, 'post-new.php?post_type=' . self::PT ); // تیکت را فقط فروشنده می‌سازد
	}

	public function menu_bubbles() {
		global $menu, $submenu;
		$n = Dastyar_Tickets::unread_staff();
		$b = '<span class="dtk-b update-plugins" data-dtk-badge' . ( $n ? '' : ' style="display:none"' ) . '><span class="plugin-count">' . (int) $n . '</span></span>';
		$slug = 'edit.php?post_type=' . self::PT;
		if ( isset( $submenu[ $slug ] ) ) {
			foreach ( $submenu[ $slug ] as $i => $it ) {
				if ( isset( $it[2] ) && $slug === $it[2] ) {
					$submenu[ $slug ][ $i ][0] .= ' ' . $b;
				}
			}
		}
		if ( is_array( $menu ) ) {
			foreach ( $menu as $i => $it ) {
				if ( isset( $it[2] ) && $slug === $it[2] ) {
					$menu[ $i ][0] .= ' ' . $b;
				}
			}
		}
	}

	/* --------------------- ستون‌ها، فیلترها، ردیف --------------------- */

	public function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			if ( 'date' === $k ) {
				$new['dtk_dept']   = 'دپارتمان';
				$new['dtk_prio']   = 'ضرورت';
				$new['dtk_status'] = 'وضعیت';
			}
			$new[ $k ] = $v;
		}
		unset( $new['comments'], $new['author'] );
		$new['dtk_vendor'] = 'فروشنده';
		$new['dtk_when']   = 'ثبت / آخرین پاسخ';
		unset( $new['date'] );
		return $new;
	}

	public function column( $col, $post_id ) {
		if ( 'dtk_when' === $col ) { // v1.31.1 — تاریخ و ساعت ثبت و آخرین پاسخ
			$p  = get_post( $post_id );
			$lc = get_comments( array( 'post_id' => $post_id, 'status' => 'approve', 'number' => 1, 'orderby' => 'comment_date', 'order' => 'DESC' ) );
			echo esc_html( $p ? Dastyar_Jalali::dt( (string) $p->post_date ) : '' );
			if ( $lc ) { echo '<br><small style="opacity:.7">آخرین پاسخ: ' . esc_html( Dastyar_Jalali::dt( (string) $lc[0]->comment_date ) ) . '</small>'; }
			return;
		}
		switch ( $col ) {
			case 'dtk_dept':
				$pk = (string) get_post_meta( $post_id, Dastyar_Rooms::M_PKG, true );
				if ( '' !== $pk ) {
					$sv = Dastyar_Services::get( $pk );
					echo '<span class="dtk-pill" style="background:#6d5fd6">بسته: ' . esc_html( $sv ? $sv['label'] : $pk ) . '</span> ';
				}
				echo esc_html( Dastyar_Tickets::dept_name( (string) get_post_meta( $post_id, Dastyar_Tickets::M_DEPT, true ) ) ?: '—' );
				break;
			case 'dtk_prio':
				echo Dastyar_Tickets::prio_pill( (string) get_post_meta( $post_id, Dastyar_Tickets::M_PRIO, true ) ) ?: '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'dtk_status':
				$st = wp_get_object_terms( $post_id, Dastyar_Tickets::TAX, array( 'fields' => 'names' ) );
				echo esc_html( $st ? $st[0] : '—' );
				if ( (int) get_post_meta( $post_id, Dastyar_Tickets::M_US, true ) ) {
					echo ' <span class="dtk-pill" style="background:#d93030">پاسخ‌نشده</span>';
				}
				break;
			case 'dtk_vendor':
				$u = get_userdata( (int) get_post_field( 'post_author', $post_id ) );
				echo esc_html( $u ? $u->display_name : '—' );
				if ( 'supplier' === get_post_meta( $post_id, '_dtk_party', true ) ) {
					echo ' <span class="dtk-pill" style="background:#7c3aed">تامین‌کننده</span>';
				}
				break;
		}
	}

	public function filters( $post_type ) {
		if ( self::PT !== $post_type ) {
			return;
		}
		$cur = array(
			'dept' => sanitize_key( (string) ( $_GET['dtk_dept'] ?? '' ) ),
			'prio' => sanitize_key( (string) ( $_GET['dtk_prio'] ?? '' ) ),
			'st'   => sanitize_key( (string) ( $_GET['dtk_status'] ?? '' ) ),
		);
		echo '<select name="dtk_dept"><option value="">همهٔ دپارتمان‌ها</option>';
		foreach ( Dastyar_Tickets::depts( false ) as $id => $d ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $cur['dept'], $id, false ), esc_html( $d['name'] ) );
		}
		echo '</select><select name="dtk_prio"><option value="">همهٔ درجه‌های ضرورت</option>';
		foreach ( Dastyar_Tickets::prios() as $id => $p ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $cur['prio'], $id, false ), esc_html( $p['label'] ) );
		}
		echo '</select><select name="dtk_pkg"><option value="">همهٔ بسته‌ها و دپارتمان عمومی</option>';
		foreach ( Dastyar_Services::all() as $sk => $sv ) {
			printf( '<option value="%s"%s>اتاق بسته: %s</option>', esc_attr( $sk ), selected( sanitize_key( (string) ( $_GET['dtk_pkg'] ?? '' ) ), $sk, false ), esc_html( $sv['label'] ) ); // phpcs:ignore
		}
		echo '</select><select name="dtk_party"><option value="">فروشنده و تامین‌کننده</option><option value="supplier"' . selected( sanitize_key( (string) ( $_GET['dtk_party'] ?? '' ) ), 'supplier', false ) . '>فقط تامین‌کننده‌ها</option><option value="vendor"' . selected( sanitize_key( (string) ( $_GET['dtk_party'] ?? '' ) ), 'vendor', false ) . '>فقط فروشندگان</option>';
		echo '</select><select name="dtk_status"><option value="">همهٔ وضعیت‌ها</option>';
		foreach ( array( 'open' => 'باز', 'answered' => 'پاسخ داده شده', 'closed' => 'بسته شده' ) as $id => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $cur['st'], $id, false ), esc_html( $l ) );
		}
		echo '</select>';
	}

	public function apply_filters( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || self::PT !== $q->get( 'post_type' ) ) {
			return;
		}
		$meta = (array) $q->get( 'meta_query' );
		if ( ! empty( $_GET['dtk_dept'] ) ) {
			$meta[] = array( 'key' => Dastyar_Tickets::M_DEPT, 'value' => sanitize_key( $_GET['dtk_dept'] ) );
		}
		if ( ! empty( $_GET['dtk_prio'] ) ) {
			$meta[] = array( 'key' => Dastyar_Tickets::M_PRIO, 'value' => sanitize_key( $_GET['dtk_prio'] ) );
		}
		if ( ! empty( $_GET['dtk_unread'] ) ) {
			$meta[] = array( 'key' => Dastyar_Tickets::M_US, 'value' => '1' );
		}
		if ( ! empty( $_GET['dtk_pkg'] ) ) {
			$meta[] = array( 'key' => Dastyar_Rooms::M_PKG, 'value' => sanitize_key( $_GET['dtk_pkg'] ) );
		}
		$party = sanitize_key( (string) ( $_GET['dtk_party'] ?? '' ) );
		if ( 'supplier' === $party ) {
			$meta[] = array( 'key' => '_dtk_party', 'value' => 'supplier' );
		} elseif ( 'vendor' === $party ) {
			$meta[] = array( 'key' => '_dtk_party', 'compare' => 'NOT EXISTS' );
		}
		if ( $meta ) {
			$q->set( 'meta_query', $meta );
		}
		if ( ! empty( $_GET['dtk_status'] ) ) {
			$q->set( 'tax_query', array( array( 'taxonomy' => Dastyar_Tickets::TAX, 'field' => 'slug', 'terms' => sanitize_key( $_GET['dtk_status'] ) ) ) );
		}
	}

	public function views( $views ) {
		$n = Dastyar_Tickets::unread_staff();
		$views['dtk_unread'] = sprintf(
			'<a href="%s"%s>پاسخ‌نشده <span class="count">(%d)</span></a>',
			esc_url( admin_url( 'edit.php?post_type=' . self::PT . '&dtk_unread=1' ) ),
			! empty( $_GET['dtk_unread'] ) ? ' class="current"' : '',
			$n
		);
		return $views;
	}

	public function row_class( $classes, $class, $post_id ) {
		if ( is_admin() && self::PT === get_post_type( $post_id ) && (int) get_post_meta( $post_id, Dastyar_Tickets::M_US, true ) ) {
			$classes[] = 'dtk-unread';
		}
		return $classes;
	}

	/* ----------------------------- متاباکس ----------------------------- */

	public function metaboxes() {
		add_meta_box( 'dtk_info', 'مشخصات تیکت', array( $this, 'box_info' ), self::PT, 'side', 'high' );
		add_meta_box( 'dtk_thread', 'گفتگو و پاسخ', array( $this, 'box_thread' ), self::PT, 'normal', 'high' );
		remove_meta_box( 'commentsdiv', self::PT, 'normal' );      // v1.31.1 — پاسخ فقط از همین کادر (نه دیدگاه‌های وردپرس)
		remove_meta_box( 'commentstatusdiv', self::PT, 'normal' );
	}

	public function box_info( $post ) {
		wp_nonce_field( 'dtk_box', 'dtk_box_n' );
		$dept = (string) get_post_meta( $post->ID, Dastyar_Tickets::M_DEPT, true );
		$prio = (string) get_post_meta( $post->ID, Dastyar_Tickets::M_PRIO, true );
		$st   = wp_get_object_terms( $post->ID, Dastyar_Tickets::TAX, array( 'fields' => 'slugs' ) );
		$st   = $st ? $st[0] : 'open';
		echo '<p><label><strong>دپارتمان</strong></label><br><select name="dtk_dept" style="width:100%">';
		foreach ( Dastyar_Tickets::depts( false ) as $id => $d ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $dept, $id, false ), esc_html( $d['name'] ) );
		}
		echo '</select></p><p><label><strong>درجه ضرورت</strong></label><br><select name="dtk_prio" style="width:100%">';
		foreach ( Dastyar_Tickets::prios() as $id => $p ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $prio, $id, false ), esc_html( $p['label'] ) );
		}
		echo '</select></p><p><label><strong>وضعیت</strong></label><br><select name="dtk_status" style="width:100%">';
		foreach ( array( 'open' => 'باز', 'answered' => 'پاسخ داده شده', 'closed' => 'بسته شده' ) as $id => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $st, $id, false ), esc_html( $l ) );
		}
		echo '</select></p>';
		$pkg = (string) get_post_meta( $post->ID, Dastyar_Rooms::M_PKG, true );
		if ( '' !== $pkg ) { // v1.25.0 — تیکت اتاق بسته
			$svc  = Dastyar_Services::get( $pkg );
			$kind = (string) get_post_meta( $post->ID, Dastyar_Rooms::M_KIND, true );
			printf( '<p><strong>اتاق بسته:</strong> %s — %s</p>', esc_html( $svc ? $svc['label'] : $pkg ), esc_html( Dastyar_Rooms::kinds()[ $kind ][0] ?? '—' ) );
			if ( 'suggestion' === $kind ) {
				$idea = (string) get_post_meta( $post->ID, Dastyar_Rooms::M_IDEA, true ) ?: 'received';
				echo '<p><label><strong>وضعیت ایده (فروشنده می‌بیند)</strong></label><br><select name="dtk_idea" style="width:100%">';
				foreach ( Dastyar_Rooms::ideas() as $id => $l ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( $idea, $id, false ), esc_html( $l[0] ) );
				}
				echo '</select></p>';
			}
		}
		$u = get_userdata( (int) $post->post_author );
		if ( $u ) {
			printf( '<p><strong>فروشنده:</strong> %s</p>', esc_html( $u->display_name ) );
		}
	}

	public function save_box( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( empty( $_POST['dtk_box_n'] ) || ! wp_verify_nonce( sanitize_key( $_POST['dtk_box_n'] ), 'dtk_box' ) || ! ( current_user_can( 'manage_woocommerce' ) || Dastyar_Support::has_role() ) ) {
			return;
		}
		$dept = sanitize_key( (string) ( $_POST['dtk_dept'] ?? '' ) );
		$prio = sanitize_key( (string) ( $_POST['dtk_prio'] ?? '' ) );
		if ( isset( Dastyar_Tickets::depts( false )[ $dept ] ) ) {
			update_post_meta( $post_id, Dastyar_Tickets::M_DEPT, $dept );
		}
		if ( isset( Dastyar_Tickets::prios()[ $prio ] ) ) {
			update_post_meta( $post_id, Dastyar_Tickets::M_PRIO, $prio );
		}
		$idea = sanitize_key( (string) ( $_POST['dtk_idea'] ?? '' ) );
		if ( isset( Dastyar_Rooms::ideas()[ $idea ] ) ) {
			update_post_meta( $post_id, Dastyar_Rooms::M_IDEA, $idea );
		}
		$st = sanitize_key( (string) ( $_POST['dtk_status'] ?? '' ) );
		if ( in_array( $st, array( 'open', 'answered', 'closed' ), true ) ) {
			wp_set_object_terms( $post_id, $st, Dastyar_Tickets::TAX );
		}
	}

	public function box_thread( $post ) {
		echo '<div class="dtk-thread">';
		echo Dastyar_Attach::css() . Dastyar_Attach::script(); // phpcs:ignore WordPress.Security.EscapeOutput
		printf( '<div class="dtk-msg dtk-v"><strong>%s</strong> <small>%s</small><div>%s%s</div></div>', esc_html( get_the_author_meta( 'display_name', $post->post_author ) ), esc_html( Dastyar_Jalali::dt( (string) $post->post_date ) ), wp_kses_post( wpautop( '(پیوست)' === trim( $post->post_content ) ? '' : $post->post_content ) ), Dastyar_Attach::render( Dastyar_Attach::of_ticket( $post->ID ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( (array) get_comments( array( 'post_id' => $post->ID, 'status' => 'approve', 'order' => 'ASC' ) ) as $c ) {
			$staff = (int) $c->user_id !== (int) $post->post_author && ( user_can( (int) $c->user_id, 'manage_woocommerce' ) || Dastyar_Support::has_role( (int) $c->user_id ) );
			printf(
				'<div class="dtk-msg %s"><strong>%s</strong> <small>%s</small><div>%s%s</div></div>',
				$staff ? 'dtk-s' : 'dtk-v',
				esc_html( $staff ? 'پشتیبانی — ' . $c->comment_author : $c->comment_author ),
				esc_html( Dastyar_Jalali::dt( (string) $c->comment_date ) ),
				wp_kses_post( wpautop( '(پیوست)' === trim( $c->comment_content ) ? '' : $c->comment_content ) ),
				Dastyar_Attach::render( Dastyar_Attach::of_comment( $c->comment_ID ) ) // phpcs:ignore WordPress.Security.EscapeOutput
			);
		}
		echo '</div>';
		if ( 'auto-draft' === $post->post_status ) {
			return;
		}
		printf( '<div class="dtk-reply" data-id="%d" data-n="%s">', (int) $post->ID, esc_attr( wp_create_nonce( 'dtk_staff_reply' ) ) );
		echo '<textarea rows="4" style="width:100%" placeholder="پاسخ به فروشنده…"></textarea>';
		echo Dastyar_Attach::field( false ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><select class="dtk-st"><option value="answered">ثبت به‌عنوان «پاسخ داده شده»</option><option value="open">باز بماند</option><option value="closed">پاسخ و بستن تیکت</option></select> ';
		echo '<button type="button" class="button button-primary dtk-send">ارسال پاسخ</button> <span class="dtk-msg-r"></span></p></div>';
		echo '<script>(function(){var b=document.querySelector(".dtk-send");if(!b)return;b.addEventListener("click",function(){var w=b.closest(".dtk-reply"),t=w.querySelector("textarea"),m=w.querySelector(".dtk-msg-r"),bx=w.querySelector(".dat-box"),fl=bx&&bx.getFiles?bx.getFiles():[];if(!t.value.trim()&&!fl.length){return}b.disabled=true;var f=new FormData();fl.forEach(function(x){f.append("dat_files[]",x,x.name)});f.append("action","dastyar_tk_staff_reply");f.append("id",w.dataset.id);f.append("_n",w.dataset.n);f.append("message",t.value);f.append("status",w.querySelector(".dtk-st").value);fetch(ajaxurl,{method:"POST",credentials:"same-origin",body:f}).then(function(r){return r.json()}).then(function(r){if(r&&r.success){location.reload()}else{b.disabled=false;m.textContent=(r&&r.data)||"ارسال نشد"}}).catch(function(){b.disabled=false;m.textContent="خطای شبکه"})})})();</script>';
	}

	public function ajax_staff_reply() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) || Dastyar_Support::has_role() ) || ! wp_verify_nonce( sanitize_key( $_POST['_n'] ?? '' ), 'dtk_staff_reply' ) ) {
			wp_send_json_error( 'دسترسی غیرمجاز' );
		}
		$id  = (int) ( $_POST['id'] ?? 0 );
		$msg = sanitize_textarea_field( wp_unslash( (string) ( $_POST['message'] ?? '' ) ) );
		list( $files, $ferr ) = Dastyar_Attach::from_request();
		if ( $ferr && ! $files && '' === trim( $msg ) ) {
			wp_send_json_error( $ferr );
		}
		if ( '' === trim( $msg ) && $files ) { $msg = '(پیوست)'; }
		Dastyar_Attach::$pending = $files;
		$ok  = Dastyar::instance()->tickets->staff_reply( $id, get_current_user_id(), $msg, sanitize_key( (string) ( $_POST['status'] ?? '' ) ) );
		Dastyar_Attach::$pending = array();
		$ok ? wp_send_json_success() : wp_send_json_error( 'ثبت پاسخ ناموفق بود (متن خالی یا تکراری).' );
	}

	public function mark_read_on_open() {
		$id = (int) ( $_GET['post'] ?? 0 );
		if ( $id && self::PT === get_post_type( $id ) && current_user_can( 'manage_woocommerce' ) ) {
			Dastyar_Tickets::mark_read_staff( $id );
		}
	}

	/* ------------------- تیکت از طرف پشتیبانی برای فروشنده ------------------- */

	public function page_staff_new() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$n = wp_create_nonce( 'dastyar_svc_vsearch' );
		echo '<div class="wrap" style="max-width:820px"><h1>ثبت تیکت برای فروشنده</h1>';
		if ( ! empty( $_GET['done'] ) ) { // phpcs:ignore
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( 'ارسال شد: %d تیکت برای فروشنده(ها) ثبت و اعلان/پیامک آن‌ها ارسال شد.', (int) $_GET['done'] ) ) ); // phpcs:ignore
		}
		if ( ! empty( $_GET['err'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-error"><p>فروشنده، عنوان و متن الزامی است.</p></div>';
		}
		echo '<p class="description">برای فروشنده سؤال بپرسید، گزارش یا اطلاعیه بفرستید. تیکت در پنل و افزونهٔ فروشنده با اعلان، صدا و پیامک دیده می‌شود و او می‌تواند پاسخ دهد.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px">';
		wp_nonce_field( 'dastyar_tk_staff_new' );
		echo '<input type="hidden" name="action" value="dastyar_tk_staff_new"><input type="hidden" name="vendor_id" id="dtkVid" value="">';
		echo '<table class="form-table"><tbody>';
		echo '<tr><th>گیرنده</th><td><select name="mode" id="dtkMode"><option value="one">یک فروشنده</option>';
		foreach ( Dastyar_Services::all() as $k => $s ) {
			printf( '<option value="pkg:%s">همهٔ خریداران بستهٔ «%s»</option>', esc_attr( $k ), esc_html( $s['label'] ) );
		}
		echo '</select></td></tr>';
		echo '<tr id="dtkOneRow"><th>فروشنده</th><td><input type="text" id="dtkQ" class="regular-text" placeholder="جستجوی نام، نام‌کاربری، ایمیل یا نام فروشگاه…" autocomplete="off"><div id="dtkRes" style="margin-top:6px"></div><div id="dtkPick" style="margin-top:6px;font-weight:700"></div></td></tr>';
		echo '<tr><th>موضوع</th><td><input type="text" name="subject" class="large-text" required maxlength="150"></td></tr>';
		echo '<tr><th>دپارتمان / ضرورت</th><td><select name="dept">';
		foreach ( Dastyar_Tickets::depts( true ) as $id => $d ) {
			printf( '<option value="%s">%s</option>', esc_attr( $id ), esc_html( $d['name'] ) );
		}
		echo '</select> <select name="prio">';
		foreach ( Dastyar_Tickets::prios() as $id => $p ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $id ), selected( 'normal', $id, false ), esc_html( $p['label'] ) );
		}
		echo '</select></td></tr>';
		echo '<tr><th>متن پیام</th><td><textarea name="message" rows="7" class="large-text" required></textarea></td></tr>';
		echo '</tbody></table>';
		submit_button( 'ارسال تیکت' );
		echo '</form></div>';
		echo '<script>jQuery(function($){var N=' . wp_json_encode( $n ) . ',t;function mode(){var one=$("#dtkMode").val()==="one";$("#dtkOneRow").toggle(one)}$("#dtkMode").on("change",mode);mode();
function s(){var f={action:"dastyar_svc_vsearch",n:N,q:$("#dtkQ").val()};$.post(ajaxurl,f,function(r){var h="";(r.data||[]).forEach(function(v){h+="<button type=\"button\" class=\"button\" style=\"margin:0 0 4px 4px\" data-id=\""+v.id+"\" data-n=\""+$("<i>").text(v.name).html()+"\">"+$("<i>").text(v.name+" — "+v.sub).html()+"</button>"});$("#dtkRes").html(h||"<em>موردی یافت نشد</em>")})}
$("#dtkQ").on("input focus",function(){clearTimeout(t);t=setTimeout(s,250)});
$("#dtkRes").on("click","button",function(){$("#dtkVid").val($(this).data("id"));$("#dtkPick").text("انتخاب‌شده: "+$(this).data("n"));$("#dtkRes").empty()});
$("form").on("submit",function(e){if($("#dtkMode").val()==="one"&&!$("#dtkVid").val()){e.preventDefault();alert("ابتدا یک فروشنده را انتخاب کنید.")}})});</script>';
	}

	public function handle_staff_new() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'dastyar_tk_staff_new' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$subject = sanitize_text_field( wp_unslash( (string) ( $_POST['subject'] ?? '' ) ) );
		$message = sanitize_textarea_field( wp_unslash( (string) ( $_POST['message'] ?? '' ) ) );
		$dept    = sanitize_key( (string) ( $_POST['dept'] ?? '' ) );
		$prio    = sanitize_key( (string) ( $_POST['prio'] ?? '' ) );
		$mode    = sanitize_text_field( wp_unslash( (string) ( $_POST['mode'] ?? 'one' ) ) );
		$targets = array();
		$extra   = array();
		if ( 0 === strpos( $mode, 'pkg:' ) ) {
			$key = sanitize_key( substr( $mode, 4 ) );
			$svc = Dastyar_Services::get( $key );
			if ( $svc ) {
				foreach ( get_users( array( 'role' => 'dastyar_vendor', 'fields' => 'ids', 'number' => 2000 ) ) as $vid ) {
					if ( Dastyar_Rooms::access( (int) $vid, $key )['owned'] ) {
						$targets[] = (int) $vid;
					}
				}
				$extra   = array( 'pkg' => $key, 'kind' => 'question' );
				$subject = sprintf( '[%s] %s', $svc['label'], $subject );
			}
		} else {
			$targets[] = (int) ( $_POST['vendor_id'] ?? 0 );
		}
		$done = 0;
		if ( '' !== $subject && '' !== $message ) {
			foreach ( array_filter( $targets ) as $vid ) {
				if ( Dastyar::instance()->tickets->create_by_staff( get_current_user_id(), $vid, $subject, $message, $dept, $prio, $extra ) ) {
					$done++;
				}
			}
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::PT . '&page=dastyar-ticket-new&' . ( $done ? 'done=' . $done : 'err=1' ) ) );
		exit;
	}

	/* ----------------------------- تنظیمات ----------------------------- */

	public function page_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s = Dastyar_Tickets::settings();
		echo '<div class="wrap" style="max-width:980px"><h1>تنظیمات تیکت</h1>';
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>تنظیمات ذخیره شد.</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dastyar_save_tk_settings' );
		echo '<input type="hidden" name="action" value="dastyar_save_tk_settings">';

		echo '<h2>دپارتمان‌ها</h2><p class="description">فروشنده هنگام ثبت تیکت یکی را انتخاب می‌کند. شمارهٔ موبایل مسئول برای پیامک «تیکت جدید» است (چند شماره با ویرگول). برای حذف، تیک «فعال» را بردارید.</p>';
		echo '<table class="widefat striped" style="max-width:860px"><thead><tr><th>نام دپارتمان</th><th>موبایل مسئول (پیامک)</th><th style="width:70px">فعال</th></tr></thead><tbody>';
		$rows = array_values( $s['depts'] );
		for ( $i = 0; $i < 3; $i++ ) {
			$rows[] = array( 'id' => '', 'name' => '', 'mobile' => '', 'active' => 1, '_new' => 1 );
		}
		foreach ( $rows as $i => $d ) {
			printf(
				'<tr><td><input type="hidden" name="tk_dept[%1$d][id]" value="%2$s"><input type="text" class="regular-text" name="tk_dept[%1$d][name]" value="%3$s" %6$s></td><td><input type="text" class="regular-text" style="direction:ltr" name="tk_dept[%1$d][mobile]" value="%4$s" placeholder="09123456789"></td><td><input type="checkbox" name="tk_dept[%1$d][active]" value="1" %5$s></td></tr>',
				(int) $i,
				esc_attr( (string) $d['id'] ),
				esc_attr( (string) $d['name'] ),
				esc_attr( (string) $d['mobile'] ),
				checked( ! empty( $d['active'] ), true, false ),
				! empty( $d['_new'] ) ? 'placeholder="دپارتمان جدید…"' : ''
			);
		}
		echo '</tbody></table>';

		echo '<h2>درجه‌های ضرورت</h2><p class="description">به ترتیب از کم‌اهمیت به پراهمیت. رنگ هر درجه در لیست‌ها و پیل‌ها نمایش داده می‌شود. برای حذف یک درجه، نام آن را خالی کنید.</p>';
		echo '<table class="widefat striped" style="max-width:520px"><thead><tr><th>نام درجه</th><th style="width:90px">رنگ</th></tr></thead><tbody>';
		$prows = array_values( $s['prios'] );
		for ( $i = 0; $i < 2; $i++ ) {
			$prows[] = array( 'id' => '', 'label' => '', 'color' => '#8a919e', '_new' => 1 );
		}
		foreach ( $prows as $i => $p ) {
			printf(
				'<tr><td><input type="hidden" name="tk_prio[%1$d][id]" value="%2$s"><input type="text" class="regular-text" name="tk_prio[%1$d][label]" value="%3$s" %5$s></td><td><input type="color" name="tk_prio[%1$d][color]" value="%4$s"></td></tr>',
				(int) $i,
				esc_attr( (string) $p['id'] ),
				esc_attr( (string) $p['label'] ),
				esc_attr( (string) $p['color'] ),
				! empty( $p['_new'] ) ? 'placeholder="درجه جدید…"' : ''
			);
		}
		echo '</tbody></table>';

		echo '<h2>اعلان‌ها</h2><table class="form-table">';
		printf( '<tr><th>صدای اعلان</th><td><label><input type="checkbox" name="tk_sound" value="yes" %s> پخش صدا هنگام تیکت یا پاسخ جدید (پیشخوان مرکز، پنل فروشنده و افزونهٔ فروشنده)</label></td></tr>', checked( 'yes', (string) $s['sound'], false ) );
		printf( '<tr><th>موبایل پیش‌فرض کارکنان</th><td><input type="text" class="regular-text" style="direction:ltr" name="tk_staff_mobile" value="%s"><p class="description">اگر دپارتمان شماره نداشت، پیامک به این شماره(ها) می‌رود.</p></td></tr>', esc_attr( (string) $s['staff_mobile'] ) );
		echo '</table>';

		echo '<h2>پیامک (الگو)</h2><p class="description">درگاه و اعتبار پیامک از صفحهٔ «پیامک» تنظیم می‌شود. برای هر رویداد کد الگوی تأییدشده را وارد کنید؛ الگوی خالی = ارسال نمی‌شود. «نگاشت متغیرها» به ترتیب سطرها به الگو می‌رود. متغیرهای مجاز: <code>%name% %subject% %id% %dept% %prio%</code> — لینک‌ها را به‌صورت ثابت داخل متن الگو بنویسید، نه متغیر.</p>';
		$ev = array(
			'tk_new_staff'    => 'ثبت تیکت جدید ← به مسئول دپارتمان',
			'tk_new_vendor'   => 'ثبت تیکت جدید ← تأیید به فروشنده',
			'tk_reply_vendor' => 'پاسخ پشتیبانی ← به فروشنده',
			'tk_reply_staff'  => 'پاسخ فروشنده ← به مسئول دپارتمان',
		);
		echo '<table class="widefat striped" style="max-width:860px"><thead><tr><th>رویداد</th><th>کد الگو</th><th>نگاشت متغیرها</th></tr></thead><tbody>';
		foreach ( $ev as $k => $label ) {
			printf(
				'<tr><td><strong>%s</strong></td><td><input type="text" style="direction:ltr;width:130px" name="tk_pattern_%s" value="%s"></td><td><textarea rows="4" style="direction:ltr;width:100%%" name="tk_vars_%s">%s</textarea></td></tr>',
				esc_html( $label ),
				esc_attr( $k ),
				esc_attr( (string) $s[ 'pattern_' . $k ] ),
				esc_attr( $k ),
				esc_textarea( (string) $s[ 'vars_' . $k ] )
			);
		}
		echo '</tbody></table>';
		submit_button( 'ذخیره تنظیمات' );
		echo '</form></div>';
	}

	public function save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'dastyar_save_tk_settings' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$new = Dastyar_Tickets::settings();

		$depts = array();
		foreach ( (array) wp_unslash( $_POST['tk_dept'] ?? array() ) as $d ) { // phpcs:ignore
			$name = sanitize_text_field( (string) ( $d['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$id = sanitize_key( (string) ( $d['id'] ?? '' ) );
			if ( '' === $id ) {
				$id = 'd' . substr( md5( $name . microtime() ), 0, 6 );
			}
			$depts[] = array(
				'id'     => $id,
				'name'   => $name,
				'mobile' => sanitize_text_field( (string) ( $d['mobile'] ?? '' ) ),
				'active' => ! empty( $d['active'] ) ? 1 : 0,
			);
		}
		if ( $depts ) {
			$new['depts'] = $depts;
		}

		$prios = array();
		foreach ( (array) wp_unslash( $_POST['tk_prio'] ?? array() ) as $p ) { // phpcs:ignore
			$label = sanitize_text_field( (string) ( $p['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$id = sanitize_key( (string) ( $p['id'] ?? '' ) );
			if ( '' === $id ) {
				$id = 'p' . substr( md5( $label . microtime() ), 0, 6 );
			}
			$color = sanitize_hex_color( (string) ( $p['color'] ?? '' ) );
			$prios[] = array( 'id' => $id, 'label' => $label, 'color' => $color ?: '#8a919e' );
		}
		if ( $prios ) {
			$new['prios'] = $prios;
		}

		$new['sound']        = ! empty( $_POST['tk_sound'] ) ? 'yes' : 'no';
		$new['staff_mobile'] = sanitize_text_field( wp_unslash( (string) ( $_POST['tk_staff_mobile'] ?? '' ) ) );
		foreach ( array( 'tk_new_staff', 'tk_new_vendor', 'tk_reply_vendor', 'tk_reply_staff' ) as $k ) {
			$new[ 'pattern_' . $k ] = sanitize_text_field( wp_unslash( (string) ( $_POST[ 'tk_pattern_' . $k ] ?? '' ) ) );
			$lines = array();
			foreach ( preg_split( '/\r?\n/', (string) wp_unslash( $_POST[ 'tk_vars_' . $k ] ?? '' ) ) as $line ) { // phpcs:ignore
				$line = sanitize_text_field( $line );
				if ( '' !== $line && preg_match( '/^[\p{L}\p{N}_-]+\s*(=\s*[%\p{L}\p{N}_-]+)?$/u', $line ) ) {
					$lines[] = $line;
				}
			}
			$new[ 'vars_' . $k ] = implode( "\n", $lines );
		}
		update_option( Dastyar_Tickets::OPT, $new, false );
		wp_safe_redirect( admin_url( 'admin.php?page=dastyar-ticket-settings&saved=1' ) );
		exit;
	}

	/* --------------- نوار بالا، Heartbeat، اعلان صوتی --------------- */

	public static function can() {
		return current_user_can( 'manage_woocommerce' );
	}

	public static function admin_bar( $bar ) {
		if ( ! is_object( $bar ) || ! method_exists( $bar, 'add_node' ) || ! self::can() ) {
			return;
		}
		$n = Dastyar_Tickets::unread_staff();
		$bar->add_node( array(
			'id'     => 'dastyar-tk',
			'parent' => 'top-secondary',
			'title'  => '<span class="dtk-env" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M19.7055 6.29452C18.2618 4.99044 15.8298 4.5 12 4.5C8.1702 4.5 5.73816 4.99044 4.29452 6.29452M19.7055 6.29452C21.0003 7.46413 21.5 9.28823 21.5 12C21.5 17.7353 19.2647 19.5 12 19.5C4.73529 19.5 2.5 17.7353 2.5 12C2.5 9.28823 2.99972 7.46413 4.29452 6.29452M19.7055 6.29452L13.4142 12.5858C12.6331 13.3668 11.3668 13.3668 10.5858 12.5858L4.29452 6.29452" stroke="#2cce98" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="dtk-bub" data-dtk-badge' . ( $n ? '' : ' style="display:none"' ) . '>' . (int) $n . '</span></span><span class="screen-reader-text">تیکت‌های پشتیبانی</span>',
			'href'   => admin_url( 'edit.php?post_type=' . self::PT . '&dtk_unread=1' ),
			'meta'   => array( 'title' => 'تیکت‌های پاسخ‌نشده' ),
		) );
	}

	public static function bar_css() {
		echo '<style>'
			. '.dtk-pill{display:inline-block;color:#fff;border-radius:99px;padding:1px 9px;font-size:11px;font-weight:700;line-height:1.7;white-space:nowrap}'
			. '#wpadminbar .dtk-env{position:relative;display:inline-flex;align-items:center;height:32px;padding:0 4px}'
			. '#wpadminbar #wp-admin-bar-dastyar-tk>.ab-item{display:inline-flex !important;align-items:center;padding:0 10px !important}#wpadminbar .dtk-env svg{display:block;width:22px;height:22px;fill:none}'
			. '#wpadminbar #wp-admin-bar-dastyar-tk:hover .dtk-env svg{opacity:.8}'
			. '#wpadminbar .dtk-bub,.dtk-b .plugin-count{background:#d93030;color:#fff}'
			. '#wpadminbar .dtk-bub{position:absolute;top:2px;inset-inline-end:-4px;min-width:16px;height:16px;border-radius:99px;font-size:10px;line-height:16px;text-align:center;font-weight:700;padding:0 4px;box-sizing:border-box}'
			. '#wpadminbar .dtk-bub.dtk-ring{animation:dtkRing .9s ease-out 3}'
			. '@keyframes dtkRing{0%,100%{transform:scale(1)}30%{transform:scale(1.35)}60%{transform:scale(.95)}}'
			. '.dtk-toast{position:fixed;z-index:999999;bottom:22px;inset-inline-start:22px;max-width:340px;background:#242536;color:#fff;border-radius:12px;padding:12px 16px;box-shadow:0 12px 32px rgba(0,0,0,.28);font:13px/1.8 Vazirmatn,Tahoma,sans-serif;direction:rtl;border-inline-start:4px solid #2fce96}'
			. '.dtk-toast a{color:#8fe8c4;font-weight:700;margin-inline-start:6px}'
			. '</style>';
	}

	public function css() {
		echo '<style>'
			. '.dtk-unread td,.dtk-unread th{background:#fff7f0 !important}.dtk-unread .row-title{font-weight:800}'
			. '.dtk-thread{max-height:420px;overflow:auto;margin-bottom:12px}'
			. '.dtk-msg{border:1px solid #dcdcde;border-radius:8px;padding:8px 12px;margin:8px 0;line-height:1.9}'
			. '.dtk-msg.dtk-s{background:#f0f9f4;border-color:#c6e9d8}'
			. '.dtk-msg p{margin:.3em 0}'
			. '</style>';
	}

	public static function hb_settings( $s ) {
		if ( self::can() ) {
			$s['interval'] = 15;
		}
		return $s;
	}

	public static function heartbeat( $response, $data ) {
		if ( empty( $data['dtk_poll'] ) || ! self::can() ) {
			return $response;
		}
		$last = null;
		$p    = get_posts( array(
			'post_type' => self::PT, 'post_status' => 'publish', 'posts_per_page' => 1,
			'orderby' => 'modified', 'order' => 'DESC',
			'meta_key' => Dastyar_Tickets::M_US, 'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		if ( $p ) {
			$last = array(
				'id'      => (int) $p[0]->ID,
				'subject' => (string) $p[0]->post_title,
				'dept'    => Dastyar_Tickets::dept_name( (string) get_post_meta( $p[0]->ID, Dastyar_Tickets::M_DEPT, true ) ),
				'prio'    => Dastyar_Tickets::prio_label( (string) get_post_meta( $p[0]->ID, Dastyar_Tickets::M_PRIO, true ) ),
				'link'    => get_edit_post_link( $p[0]->ID, 'raw' ),
			);
		}
		$response['dtk_count'] = Dastyar_Tickets::unread_staff();
		$response['dtk_last']  = $last;
		$response['dtk_sound'] = 'yes' === (string) Dastyar_Tickets::settings()['sound'];
		return $response;
	}

	public static function front_enqueue() {
		if ( is_admin_bar_showing() && self::can() ) {
			wp_enqueue_script( 'heartbeat' );
		}
	}

	public static function front_footer() {
		if ( is_admin_bar_showing() && self::can() ) {
			self::js();
		}
	}

	public static function js() {
		static $done = false;
		if ( $done || ! self::can() ) {
			return;
		}
		$done = true;
		$init = (int) Dastyar_Tickets::unread_staff();
		?>
<script>
(function(){
	if(!window.jQuery){return}
	var $=window.jQuery,last=<?php echo (int) $init; ?>,ac=null;
	function beep(){try{ac=ac||new (window.AudioContext||window.webkitAudioContext)();if(ac.state==='suspended'){ac.resume()}
		[[880,0],[1175,.16]].forEach(function(n){var o=ac.createOscillator(),g=ac.createGain();o.type='sine';o.frequency.value=n[0];o.connect(g);g.connect(ac.destination);
		var t=ac.currentTime+n[1];g.gain.setValueAtTime(.0001,t);g.gain.exponentialRampToValueAtTime(.12,t+.02);g.gain.exponentialRampToValueAtTime(.0001,t+.28);o.start(t);o.stop(t+.3)})}catch(e){}}
	document.addEventListener('click',function(){try{ac=ac||new (window.AudioContext||window.webkitAudioContext)()}catch(e){}},{once:true});
	function fa(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})}
	function badge(n){document.querySelectorAll('[data-dtk-badge]').forEach(function(el){var pc=el.querySelector('.plugin-count');if(pc){pc.textContent=n}else{el.textContent=fa(n)}el.style.display=n>0?'':'none'})}
	function toast(l){var t=document.createElement('div');t.className='dtk-toast';
		var s=document.createElement('span');s.textContent='تیکت جدید'+(l&&l.subject?': '+l.subject:'')+(l&&l.dept?' ('+l.dept+(l.prio?' | '+l.prio:'')+')':'');t.appendChild(s);
		if(l&&l.link){var a=document.createElement('a');a.href=l.link;a.textContent='مشاهده';t.appendChild(a)}
		document.body.appendChild(t);setTimeout(function(){t.remove()},9000)}
	$(document).on('heartbeat-send',function(e,d){d.dtk_poll=1});
	$(document).on('heartbeat-tick',function(e,d){
		if(typeof d.dtk_count==='undefined'){return}
		var n=parseInt(d.dtk_count,10)||0;badge(n);
		if(n>last){if(d.dtk_sound){beep()}toast(d.dtk_last);var b=document.querySelector('#wpadminbar .dtk-bub');if(b){b.classList.remove('dtk-ring');void b.offsetWidth;b.classList.add('dtk-ring')}}
		last=n;
	});
})();
</script>
		<?php
	}
}
