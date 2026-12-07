<?php
/**
 * تیکت پشتیبانی — بر پایه CPT (بدون جدول جدید)؛ پاسخ‌ها = کامنت‌های استاندارد وردپرس.
 *
 * v1.23.0 — ارتقای سیستم تیکت:
 *  - دپارتمان‌ها و درجه ضرورت (قابل تعریف از «دستیار ← تنظیمات تیکت»)
 *  - اعلان صوتی + نشانگر شمارنده (حباب) برای کارکنان و فروشنده
 *  - پیامک الگویی به مسئول دپارتمان و به فروشنده (ثبت تیکت / پاسخ)
 *  - شمارندهٔ خوانده‌نشده برای هر دو سمت (متای _dtk_unread_staff / _dtk_unread_vendor)
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Tickets {

	const POST_TYPE = 'dastyar_ticket';
	const TAX       = 'dastyar_ticket_status';
	const OPT       = 'dastyar_ticket_settings';

	const M_DEPT = '_dtk_dept';
	const M_PRIO = '_dtk_prio';
	const M_US   = '_dtk_unread_staff';
	const M_UV   = '_dtk_unread_vendor';

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'comment_post', array( $this, 'on_reply' ), 10, 2 );
		add_filter( 'pre_comment_approved', array( $this, 'approve_staff_comment' ), 10, 2 ); // v1.31.1 — پاسخ پشتیبان هرگز در صف دیدگاه‌ها نماند
		add_action( 'wp_ajax_dastyar_tk_poll', array( __CLASS__, 'ajax_poll' ) );
		if ( is_admin() ) {
			new Dastyar_Tickets_Admin();
		}
		// نوار مدیریت (ادمین‌بار) برای کارکنان — پیشخوان و سایت
		add_action( 'admin_bar_menu', array( 'Dastyar_Tickets_Admin', 'admin_bar' ), 85 );
		add_action( 'wp_enqueue_scripts', array( 'Dastyar_Tickets_Admin', 'front_enqueue' ) );
		add_action( 'wp_footer', array( 'Dastyar_Tickets_Admin', 'front_footer' ), 99 );
		add_action( 'admin_head', array( 'Dastyar_Tickets_Admin', 'bar_css' ) );
		add_action( 'wp_head', array( 'Dastyar_Tickets_Admin', 'bar_css' ) );
		add_filter( 'heartbeat_settings', array( 'Dastyar_Tickets_Admin', 'hb_settings' ) );
		add_filter( 'heartbeat_received', array( 'Dastyar_Tickets_Admin', 'heartbeat' ), 10, 2 );
	}

	/* ------------------------------------------------------------------
	 * تنظیمات: دپارتمان‌ها، درجه ضرورت، الگوهای پیامک
	 * ---------------------------------------------------------------- */

	public static function defaults() {
		return array(
			'depts' => array(
				array( 'id' => 'support', 'name' => 'پشتیبانی عمومی', 'mobile' => '', 'active' => 1 ),
				array( 'id' => 'orders', 'name' => 'سفارش‌ها و ارسال', 'mobile' => '', 'active' => 1 ),
				array( 'id' => 'finance', 'name' => 'مالی و تسویه‌حساب', 'mobile' => '', 'active' => 1 ),
				array( 'id' => 'tech', 'name' => 'فنی و اتصال فروشگاه', 'mobile' => '', 'active' => 1 ),
			),
			'prios' => array(
				array( 'id' => 'low', 'label' => 'کم', 'color' => '#8a919e' ),
				array( 'id' => 'normal', 'label' => 'متوسط', 'color' => '#2b7de9' ),
				array( 'id' => 'high', 'label' => 'زیاد', 'color' => '#e8890c' ),
				array( 'id' => 'urgent', 'label' => 'فوری', 'color' => '#d93030' ),
			),
			'staff_mobile'       => '',   // گیرندهٔ پیش‌فرض پیامک (اگر دپارتمان موبایل نداشت)؛ چند شماره با ویرگول
			'sound'              => 'yes',
			'pattern_tk_new_staff'   => '',
			'pattern_tk_new_vendor'  => '',
			'pattern_tk_reply_vendor'=> '',
			'pattern_tk_reply_staff' => '',
			'vars_tk_new_staff'      => "name=%name%\nsubject=%subject%\ndept=%dept%\nprio=%prio%",
			'vars_tk_new_vendor'     => "name=%name%\nsubject=%subject%\nid=%id%",
			'vars_tk_reply_vendor'   => "name=%name%\nsubject=%subject%\nid=%id%",
			'vars_tk_reply_staff'    => "name=%name%\nsubject=%subject%\nprio=%prio%",
		);
	}

	public static function settings() {
		$saved = get_option( self::OPT, array() );
		$s     = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		if ( empty( $s['depts'] ) || ! is_array( $s['depts'] ) ) {
			$s['depts'] = self::defaults()['depts'];
		}
		if ( empty( $s['prios'] ) || ! is_array( $s['prios'] ) ) {
			$s['prios'] = self::defaults()['prios'];
		}
		return $s;
	}

	/** دپارتمان‌ها: id => [name, mobile, active] */
	public static function depts( $only_active = true ) {
		$out = array();
		foreach ( (array) self::settings()['depts'] as $d ) {
			if ( empty( $d['id'] ) ) {
				continue;
			}
			if ( $only_active && empty( $d['active'] ) ) {
				continue;
			}
			$out[ (string) $d['id'] ] = array(
				'name'   => (string) ( $d['name'] ?? $d['id'] ),
				'mobile' => (string) ( $d['mobile'] ?? '' ),
				'active' => ! empty( $d['active'] ),
			);
		}
		return $out;
	}

	/** درجه‌های ضرورت: id => [label, color] (به ترتیب تعریف: از کم به زیاد) */
	public static function prios() {
		$out = array();
		foreach ( (array) self::settings()['prios'] as $p ) {
			if ( empty( $p['id'] ) ) {
				continue;
			}
			$out[ (string) $p['id'] ] = array(
				'label' => (string) ( $p['label'] ?? $p['id'] ),
				'color' => preg_match( '/^#[0-9a-f]{6}$/i', (string) ( $p['color'] ?? '' ) ) ? (string) $p['color'] : '#8a919e',
			);
		}
		return $out;
	}

	public static function dept_name( $id ) {
		$all = self::depts( false );
		return isset( $all[ $id ] ) ? $all[ $id ]['name'] : '';
	}

	public static function prio_label( $id ) {
		$all = self::prios();
		return isset( $all[ $id ] ) ? $all[ $id ]['label'] : '';
	}

	public static function prio_color( $id ) {
		$all = self::prios();
		return isset( $all[ $id ] ) ? $all[ $id ]['color'] : '#8a919e';
	}

	/** پیل رنگی درجه ضرورت (HTML امن) */
	public static function prio_pill( $id ) {
		$l = self::prio_label( $id );
		if ( '' === $l ) {
			return '';
		}
		return sprintf( '<span class="dtk-pill" style="background:%s">%s</span>', esc_attr( self::prio_color( $id ) ), esc_html( $l ) );
	}

	protected static function valid_dept( $dept ) {
		$all = self::depts( true );
		$dept = sanitize_key( (string) $dept );
		if ( isset( $all[ $dept ] ) ) {
			return $dept;
		}
		$k = array_keys( $all );
		return $k ? (string) $k[0] : '';
	}

	protected static function valid_prio( $prio ) {
		$all  = self::prios();
		$prio = sanitize_key( (string) $prio );
		if ( isset( $all[ $prio ] ) ) {
			return $prio;
		}
		if ( isset( $all['normal'] ) ) {
			return 'normal';
		}
		$k = array_keys( $all );
		return $k ? (string) $k[0] : '';
	}

	/* ------------------------------------------------------------------
	 * ثبت CPT و وضعیت‌ها
	 * ---------------------------------------------------------------- */

	public function register() {
		register_post_type( self::POST_TYPE, array(
			'label'        => 'تیکت‌های دستیار',
			'labels'       => array( 'name' => 'تیکت‌ها', 'singular_name' => 'تیکت', 'menu_name' => 'تیکت‌ها', 'all_items' => 'همهٔ تیکت‌ها', 'edit_item' => 'مشاهده و پاسخ تیکت', 'search_items' => 'جستجوی تیکت' ),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => true, // v1.24.0 منوی مستقل در پیشخوان
			'menu_position' => 56,
			'menu_icon'    => 'dashicons-email-alt',
			'supports'     => array( 'title', 'editor', 'author', 'comments' ),
			'capability_type' => 'post',
		) );
		register_taxonomy( self::TAX, self::POST_TYPE, array(
			'label'        => 'وضعیت تیکت',
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => true,
		) );
		foreach ( array( 'open' => 'باز', 'answered' => 'پاسخ داده شده', 'closed' => 'بسته شده' ) as $slug => $name ) {
			if ( ! term_exists( $slug, self::TAX ) ) {
				wp_insert_term( $name, self::TAX, array( 'slug' => $slug ) );
			}
		}
	}

	/* ------------------------------------------------------------------
	 * پیامک
	 * ---------------------------------------------------------------- */

	/** @return string[] شماره‌های گیرنده برای دپارتمان (یا پیش‌فرض) */
	public static function staff_mobiles( $dept ) {
		$all = self::depts( false );
		$raw = isset( $all[ $dept ] ) ? trim( $all[ $dept ]['mobile'] ) : '';
		if ( '' === $raw ) {
			$raw = trim( (string) self::settings()['staff_mobile'] );
		}
		$list = preg_split( '/[\s,،;]+/u', $raw );
		return array_values( array_filter( array_map( 'trim', (array) $list ) ) );
	}

	/** ارسال پیامک الگویی یک رویداد تیکت (اگر الگو خالی باشد یا سامانه خاموش باشد، بی‌صدا رد می‌شود) */
	protected static function sms( $event, $mobiles, array $ctx ) {
		if ( ! class_exists( 'Dastyar_Sms' ) || ! Dastyar_Sms::ready() ) {
			return;
		}
		$s       = self::settings();
		$pattern = trim( (string) ( $s[ 'pattern_' . $event ] ?? '' ) );
		if ( '' === $pattern ) {
			return;
		}
		foreach ( (array) $mobiles as $m ) {
			if ( '' !== trim( (string) $m ) ) {
				Dastyar_Sms::send_pattern( $m, $pattern, $ctx, (string) ( $s[ 'vars_' . $event ] ?? '' ) );
			}
		}
	}

	/** آدرس تیکت: برای کارکنان ← صفحهٔ ویرایش در پیشخوان مرکز؛ برای فروشنده ← صفحهٔ تیکت در پنل */
	public static function ticket_url( $ticket_id, $for = 'vendor' ) {
		if ( 'staff' === $for ) {
			return admin_url( 'post.php?post=' . (int) $ticket_id . '&action=edit' );
		}
		$url = class_exists( 'Dastyar_Panel_Front' ) ? Dastyar_Panel_Front::url( 'tickets', array( 'dvp_ticket' => (int) $ticket_id ) ) : home_url( '/' );
		// v1.30.0 — تیکت تامین‌کننده: آدرس صفحهٔ تیکت در پنل تامین‌کننده (افزونهٔ تامین‌کننده‌ها از این فیلتر پر می‌کند)
		return (string) apply_filters( 'dastyar_ticket_url', $url, (int) $ticket_id, $for, (string) get_post_meta( (int) $ticket_id, '_dtk_party', true ) );
	}

	protected static function ctx( $ticket, $vendor_uid, $for = 'vendor' ) {
		$u    = get_userdata( (int) $vendor_uid );
		$dept = (string) get_post_meta( $ticket->ID, self::M_DEPT, true );
		$prio = (string) get_post_meta( $ticket->ID, self::M_PRIO, true );
		return array(
			'name'    => $u ? $u->display_name : 'کاربر',
			'id'      => (string) $ticket->ID,
			'subject' => mb_substr( (string) $ticket->post_title, 0, 40 ),
			'dept'    => self::dept_name( $dept ),
			'prio'    => self::prio_label( $prio ),
			'url'     => self::ticket_url( $ticket->ID, $for ),
		);
	}

	/* ------------------------------------------------------------------
	 * ایجاد / پاسخ
	 * ---------------------------------------------------------------- */

	public function create( $uid, $subject, $message, $dept = '', $prio = '', $extra = array() ) {
		if ( '' === $subject || '' === $message ) {
			return 0;
		}
		$post_id = wp_insert_post( array(
			'post_type'      => self::POST_TYPE,
			'post_title'     => $subject,
			'post_content'   => $message,
			'post_author'    => $uid,
			'post_status'    => 'publish',
			'comment_status' => 'open',
		) );
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}
		$dept = self::valid_dept( $dept );
		$prio = self::valid_prio( $prio );
		update_post_meta( $post_id, self::M_DEPT, $dept );
		update_post_meta( $post_id, self::M_PRIO, $prio );
		update_post_meta( $post_id, self::M_US, 1 );
		update_post_meta( $post_id, self::M_UV, 0 );
		wp_set_object_terms( $post_id, 'open', self::TAX );
		$pkg = sanitize_key( (string) ( $extra['pkg'] ?? '' ) ); // v1.25.0 — اتاق بسته
		if ( '' !== $pkg ) {
			$kind = sanitize_key( (string) ( $extra['kind'] ?? 'question' ) );
			update_post_meta( $post_id, Dastyar_Rooms::M_PKG, $pkg );
			update_post_meta( $post_id, Dastyar_Rooms::M_KIND, $kind );
			if ( 'suggestion' === $kind ) {
				update_post_meta( $post_id, Dastyar_Rooms::M_IDEA, 'received' );
			}
		}

		$ticket = get_post( $post_id );
		$ctx    = self::ctx( $ticket, $uid );

		wp_mail(
			get_option( 'admin_email' ),
			sprintf( 'تیکت جدید دستیار [%s | %s]: %s', $ctx['dept'], $ctx['prio'], $subject ),
			$message
		);
		// پیامک: مسئول دپارتمان + تایید به فروشنده
		$staff_mob = '' !== $pkg ? Dastyar_Rooms::owner_mobiles( $pkg ) : array();
		self::sms( 'tk_new_staff', $staff_mob ? $staff_mob : self::staff_mobiles( $dept ), self::ctx( $ticket, $uid, 'staff' ) );
		self::sms( 'tk_new_vendor', array( Dastyar_Sms::user_mobile( $uid ) ), $ctx );
		// صدای تایید ثبت برای فروشنده (یک‌بار مصرف؛ در اولین poll پخش می‌شود)
		set_transient( 'dtk_beep_' . (int) $uid, 1, 300 );
		do_action( 'dastyar_ticket_created', $post_id, $uid, $dept, $prio );
		return $post_id;
	}

	/**
	 * (v1.25.1) تیکتی که «پشتیبانی» برای فروشنده باز می‌کند (سؤال، گزارش، اطلاعیه).
	 * مالک تیکت فروشنده است (تا در پنل/افزونه‌اش دیده شود و بتواند پاسخ دهد)؛ متن پشتیبان به‌صورت اولین پاسخ ثبت می‌شود
	 * و همان مسیر اعلان/ایمیل/پیامک «پاسخ جدید» اجرا می‌شود.
	 */
	public function create_by_staff( $staff_uid, $vendor_id, $subject, $message, $dept = '', $prio = '', $extra = array() ) {
		$subject = trim( (string) $subject );
		$message = trim( (string) $message );
		if ( '' === $subject || '' === $message || ! get_userdata( (int) $vendor_id ) ) {
			return 0;
		}
		$post_id = wp_insert_post( array(
			'post_type'      => self::POST_TYPE,
			'post_title'     => $subject,
			'post_content'   => 'این گفتگو را پشتیبانی دستیار آغاز کرده است.',
			'post_author'    => (int) $vendor_id,
			'post_status'    => 'publish',
			'comment_status' => 'open',
		) );
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}
		update_post_meta( $post_id, self::M_DEPT, self::valid_dept( $dept ) );
		update_post_meta( $post_id, self::M_PRIO, self::valid_prio( $prio ) );
		update_post_meta( $post_id, self::M_US, 0 );
		update_post_meta( $post_id, self::M_UV, 0 );
		update_post_meta( $post_id, '_dtk_origin', 'staff' );
		$pkg = sanitize_key( (string) ( $extra['pkg'] ?? '' ) );
		if ( '' !== $pkg ) {
			update_post_meta( $post_id, Dastyar_Rooms::M_PKG, $pkg );
			update_post_meta( $post_id, Dastyar_Rooms::M_KIND, sanitize_key( (string) ( $extra['kind'] ?? 'question' ) ) );
		}
		wp_set_object_terms( $post_id, 'open', self::TAX );
		if ( ! $this->staff_reply( $post_id, (int) $staff_uid, $message, 'answered' ) ) {
			return 0;
		}
		set_transient( 'dtk_beep_' . (int) $vendor_id, 1, 300 );
		do_action( 'dastyar_ticket_created_by_staff', $post_id, (int) $vendor_id );
		return (int) $post_id;
	}

	public function reply( $ticket_id, $uid, $message ) {
		if ( ! $ticket_id || '' === trim( $message ) ) {
			return false;
		}
		$ticket = get_post( $ticket_id );
		if ( ! $ticket || self::POST_TYPE !== $ticket->post_type || (int) $ticket->post_author !== $uid ) {
			return false;
		}
		$r = wp_new_comment( array(
			'comment_post_ID' => $ticket_id,
			'comment_content' => $message,
			'user_id'         => $uid,
			'comment_approved'=> 1,
		), true );
		return ! is_wp_error( $r ) && $r;
	}

	/** پاسخ کارمند (از متاباکس پیشخوان مرکز) */
	public function staff_reply( $ticket_id, $staff_uid, $message, $new_status = '' ) {
		$ticket = get_post( $ticket_id );
		if ( ! $ticket || self::POST_TYPE !== $ticket->post_type || '' === trim( $message ) ) {
			return false;
		}
		$r = wp_new_comment( array(
			'comment_post_ID' => $ticket_id,
			'comment_content' => $message,
			'user_id'         => $staff_uid,
			'comment_approved'=> 1,
		), true );
		if ( is_wp_error( $r ) || ! $r ) {
			return false;
		}
		if ( in_array( $new_status, array( 'open', 'answered', 'closed' ), true ) ) {
			wp_set_object_terms( $ticket_id, $new_status, self::TAX );
		}
		return true;
	}

	/** پاسخ کارمند/پشتیبان روی تیکت همیشه تأییدشده است (نه «در انتظار بررسی» دیدگاه‌ها) */
	public function approve_staff_comment( $approved, $data ) {
		$pid = (int) ( $data['comment_post_ID'] ?? 0 );
		$uid = (int) ( $data['user_id'] ?? 0 );
		if ( ! $pid || ! $uid || self::POST_TYPE !== get_post_type( $pid ) ) {
			return $approved;
		}
		$t = get_post( $pid );
		if ( $t && (int) $t->post_author === $uid ) {
			return 1; // صاحب تیکت (فروشنده/تامین‌کننده)
		}
		return ( user_can( $uid, 'manage_woocommerce' ) || Dastyar_Support::has_role( $uid ) ) ? 1 : $approved;
	}

	/** بعد از ثبت کامنت: وضعیت، شمارنده‌ها، ایمیل و پیامک */
	public function on_reply( $comment_id, $approved ) {
		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}
		$ticket = get_post( $comment->comment_post_ID );
		if ( ! $ticket || self::POST_TYPE !== $ticket->post_type ) {
			return;
		}
		$user      = get_userdata( $comment->user_id );
		$is_staff  = $user && ( in_array( 'administrator', (array) $user->roles, true ) || user_can( $user, 'manage_woocommerce' ) || Dastyar_Support::has_role( (int) $comment->user_id ) ) && (int) $comment->user_id !== (int) $ticket->post_author;
		$vendor_id = (int) $ticket->post_author;
		$ctx       = self::ctx( $ticket, $vendor_id, $is_staff ? 'vendor' : 'staff' );
		$dept      = (string) get_post_meta( $ticket->ID, self::M_DEPT, true );

		if ( $is_staff ) {
			wp_set_object_terms( $ticket->ID, 'answered', self::TAX );
			update_post_meta( $ticket->ID, self::M_UV, 1 );
			update_post_meta( $ticket->ID, self::M_US, 0 );
			$author = get_userdata( $vendor_id );
			if ( $author && $author->user_email ) {
				wp_mail( $author->user_email, 'پاسخ جدید به تیکت: ' . $ticket->post_title, $comment->comment_content );
			}
			self::sms( 'tk_reply_vendor', array( Dastyar_Sms::user_mobile( $vendor_id ) ), $ctx );
		} else {
			wp_set_object_terms( $ticket->ID, 'open', self::TAX );
			update_post_meta( $ticket->ID, self::M_US, 1 );
			update_post_meta( $ticket->ID, self::M_UV, 0 );
			wp_mail( get_option( 'admin_email' ), 'پاسخ کاربر به تیکت: ' . $ticket->post_title, $comment->comment_content );
			self::sms( 'tk_reply_staff', self::staff_mobiles( $dept ), $ctx );
		}
	}

	/* ------------------------------------------------------------------
	 * شمارنده‌ها و خوانده‌شدن
	 * ---------------------------------------------------------------- */

	public static function unread_staff() {
		return count( (array) get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => self::M_US, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1',        // phpcs:ignore WordPress.DB.SlowDBQuery
		) ) );
	}

	public static function unread_vendor( $uid ) {
		return count( (array) get_posts( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'author'         => (int) $uid,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => self::M_UV, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1',        // phpcs:ignore WordPress.DB.SlowDBQuery
		) ) );
	}

	/** آخرین تیکت خوانده‌نشدهٔ فروشنده (برای متن توست) */
	public static function latest_unread_vendor( $uid ) {
		$p = get_posts( array(
			'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'author' => (int) $uid,
			'posts_per_page' => 1, 'orderby' => 'modified', 'order' => 'DESC',
			'meta_key' => self::M_UV, 'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		) );
		return $p ? array( 'id' => (int) $p[0]->ID, 'subject' => (string) $p[0]->post_title ) : null;
	}

	public static function mark_read_vendor( $ticket_id ) {
		update_post_meta( (int) $ticket_id, self::M_UV, 0 );
	}

	public static function mark_read_staff( $ticket_id ) {
		update_post_meta( (int) $ticket_id, self::M_US, 0 );
	}

	/** admin-ajax برای پنل فروشنده در مرکز: شمارش + صدای یک‌بار مصرف */
	public static function ajax_poll() {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			wp_send_json_error();
		}
		$beep = false;
		if ( get_transient( 'dtk_beep_' . $uid ) ) {
			delete_transient( 'dtk_beep_' . $uid );
			$beep = true;
		}
		$s = self::settings();
		wp_send_json_success( array(
			'count' => self::unread_vendor( $uid ),
			'last'  => self::latest_unread_vendor( $uid ),
			'beep'  => $beep,
			'sound' => 'yes' === (string) $s['sound'],
		) );
	}

	/* ------------------------------------------------------------------
	 * رندر بخش تیکت‌ها در My Account فروشنده
	 * ---------------------------------------------------------------- */

	public function render_account() {
		$uid = get_current_user_id();

		// نمایش یک تیکت
		if ( ! empty( $_GET['ticket'] ) ) {
			$ticket = get_post( (int) $_GET['ticket'] );
			if ( $ticket && self::POST_TYPE === $ticket->post_type && (int) $ticket->post_author === $uid ) {
				self::mark_read_vendor( $ticket->ID );
				$status = wp_get_object_terms( $ticket->ID, self::TAX, array( 'fields' => 'names' ) );
				$dept   = (string) get_post_meta( $ticket->ID, self::M_DEPT, true );
				printf(
					'<h3>%s <small>(%s)</small></h3><p>%s %s</p>',
					esc_html( $ticket->post_title ),
					esc_html( $status ? $status[0] : '' ),
					esc_html( self::dept_name( $dept ) ),
					self::prio_pill( (string) get_post_meta( $ticket->ID, self::M_PRIO, true ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
				echo '<div class="dastyar-ticket-body"><small style="display:block;opacity:.65">' . esc_html( Dastyar_Jalali::dt( (string) $ticket->post_date ) ) . '</small>' . wp_kses_post( wpautop( '(پیوست)' === trim( $ticket->post_content ) ? '' : $ticket->post_content ) ) . Dastyar_Attach::render( Dastyar_Attach::of_ticket( $ticket->ID ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput

				$comments = get_comments( array( 'post_id' => $ticket->ID, 'status' => 'approve', 'order' => 'ASC' ) );
				foreach ( $comments as $c ) {
					$is_admin = (int) $c->user_id !== (int) $ticket->post_author; // هر پاسخ غیر از خود فروشنده = «پشتیبان دستیار شاپ» (نام کاربری نمایش داده نمی‌شود)
					printf(
						'<div class="dastyar-ticket-reply %s" style="border:1px solid #ddd;padding:10px;margin:8px 0;border-radius:6px">'
						. '<strong>%s</strong> <small>%s</small><br>%s%s</div>',
						$is_admin ? 'is-admin' : '',
						esc_html( $is_admin ? 'پشتیبان دستیار شاپ' : 'شما' ),
						esc_html( Dastyar_Jalali::dt( (string) $c->comment_date ) ),
						wp_kses_post( wpautop( '(پیوست)' === trim( $c->comment_content ) ? '' : $c->comment_content ) ),
						Dastyar_Attach::render( Dastyar_Attach::of_comment( $c->comment_ID ) ) // phpcs:ignore WordPress.Security.EscapeOutput
					);
				}

				echo Dastyar_Attach::css() . Dastyar_Attach::script(); // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<form method="post" enctype="multipart/form-data">';
				wp_nonce_field( 'dastyar_ticket_reply' );
				echo '<input type="hidden" name="dastyar_action" value="ticket_reply">';
				printf( '<input type="hidden" name="ticket_id" value="%d">', (int) $ticket->ID );
				echo '<p><textarea name="message" rows="4" style="width:100%" placeholder="پاسخ شما…"></textarea></p>';
				echo Dastyar_Attach::field(); // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<button type="submit" class="button alt">ارسال پاسخ</button></form>';
				printf( '<p><a href="%s">← بازگشت به لیست تیکت‌ها</a></p>', esc_url( wc_get_account_endpoint_url( 'dastyar-tickets' ) ) );
				return;
			}
		}

		// لیست تیکت‌ها
		echo '<h3>تیکت‌ها</h3>';
		$tickets = get_posts( array(
			'post_type'   => self::POST_TYPE,
			'author'      => $uid,
			'numberposts' => 50,
		) );
		if ( $tickets ) {
			echo '<table class="shop_table"><thead><tr><th>عنوان</th><th>دپارتمان</th><th>ضرورت</th><th>وضعیت</th><th>تاریخ</th><th></th></tr></thead><tbody>';
			foreach ( $tickets as $t ) {
				$status = wp_get_object_terms( $t->ID, self::TAX, array( 'fields' => 'names' ) );
				$unread = (int) get_post_meta( $t->ID, self::M_UV, true ) ? ' <span class="dtk-pill" style="background:#d93030">جدید</span>' : '';
				printf(
					'<tr><td>%s%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><a class="button" href="%s">مشاهده</a></td></tr>',
					esc_html( $t->post_title ),
					$unread, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_html( self::dept_name( (string) get_post_meta( $t->ID, self::M_DEPT, true ) ) ),
					self::prio_pill( (string) get_post_meta( $t->ID, self::M_PRIO, true ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_html( $status ? $status[0] : '—' ),
					esc_html( Dastyar_Jalali::day( $t->post_date ) ),
					esc_url( add_query_arg( 'ticket', $t->ID, wc_get_account_endpoint_url( 'dastyar-tickets' ) ) )
				);
			}
			echo '</tbody></table>';
		} else {
			echo '<p>تیکتی ثبت نشده است.</p>';
		}

		echo Dastyar_Attach::css() . Dastyar_Attach::script(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<h4>ثبت تیکت جدید</h4><form method="post" enctype="multipart/form-data">';
		wp_nonce_field( 'dastyar_ticket_new' );
		echo '<input type="hidden" name="dastyar_action" value="ticket_new">';
		echo '<p><input type="text" name="subject" placeholder="عنوان تیکت" style="width:100%" required></p>';
		echo '<p><select name="dept">';
		foreach ( self::depts( true ) as $id => $d ) {
			printf( '<option value="%s">%s</option>', esc_attr( $id ), esc_html( $d['name'] ) );
		}
		echo '</select> <select name="prio">';
		foreach ( self::prios() as $id => $p ) {
			printf( '<option value="%s"%s>ضرورت: %s</option>', esc_attr( $id ), selected( 'normal', $id, false ), esc_html( $p['label'] ) );
		}
		echo '</select></p>';
		echo '<p><textarea name="message" rows="5" placeholder="شرح مشکل یا سوال…" style="width:100%" required></textarea></p>';
		echo Dastyar_Attach::field(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button type="submit" class="button alt">ارسال تیکت</button></form>';
	}
}
