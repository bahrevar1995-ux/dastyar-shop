<?php
/**
 * DSupp_TK — اتصال تیکت تامین‌کننده به «سیستم تیکت حرفه‌ای مرکز» (v3.8.0)
 *
 * تیکت تامین‌کننده دیگر سیستم جدا ندارد: همان CPT/دپارتمان/درجهٔ ضرورت/وضعیت/اعلان/پیامک/کنسول دستیار پشتیبان
 * هستهٔ دستیار است (با برچسب «تامین‌کننده»). تامین‌کننده فقط تیکت‌های خودش را می‌بیند و فقط با مرکز گفتگو می‌کند.
 * اگر هسته در دسترس نباشد، پنل به سیستم قدیمی تیکت (DSupp_Inbox) برمی‌گردد.
 *
 * مالک تیکت یک «کاربر وردپرس» است؛ تامین‌کننده‌ای که حساب پیوندشده ندارد، اولین بار یک حساب بی‌دسترسی (فقط برای تیکت)
 * می‌گیرد. تیکت‌های قدیمی (dsupp_ticket) یک‌بار به سیستم جدید منتقل می‌شوند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_TK {

	const OPT_MIG = 'dsupp_tk_migrated';
	const PARTY   = 'supplier';

	public static function boot() {
		add_filter( 'dastyar_ticket_url', array( __CLASS__, 'ticket_url' ), 10, 4 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_migrate' ) );
		add_action( 'wp', array( __CLASS__, 'remember_panel_url' ) );
	}

	public static function available() {
		return class_exists( 'Dastyar_Ticket_Portal' ) && class_exists( 'Dastyar_Tickets' ) && method_exists( 'Dastyar_Tickets', 'create_by_staff' ) && method_exists( 'Dastyar', 'instance' );
	}

	/* ---------------- کاربر وردپرس تامین‌کننده ---------------- */

	public static function ensure_user( $tid ) {
		$tid = (int) $tid;
		$uid = (int) DSupp_Panel::linked_uid( $tid );
		if ( $uid && get_userdata( $uid ) ) {
			self::sync_phone( $uid, $tid );
			return $uid;
		}
		$login = 'sup' . $tid . '_' . strtolower( wp_generate_password( 5, false ) );
		$uid   = wp_insert_user( array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password( 32 ),
			'display_name' => 'تامین‌کننده ' . DSupp::term_name( $tid ),
			'role'         => DSupp_Panel::ROLE,
		) );
		if ( is_wp_error( $uid ) || ! $uid ) { return 0; }
		DSupp_Panel::write_link( (int) $uid, $tid );
		self::sync_phone( (int) $uid, $tid );
		return (int) $uid;
	}

	protected static function sync_phone( $uid, $tid ) {
		$ph = (string) get_term_meta( (int) $tid, DSUPP_META_PHONE, true );
		if ( '' !== $ph && '' === (string) get_user_meta( $uid, 'billing_phone', true ) ) {
			update_user_meta( $uid, 'billing_phone', $ph ); // پیامک تیکت به همین شماره می‌رود
		}
	}

	/* ---------------- آدرس پنل برای لینک پیامک/ایمیل ---------------- */

	public static function remember_panel_url() {
		if ( is_admin() || ! function_exists( 'is_singular' ) || ! is_singular() ) { return; }
		global $post;
		if ( ! $post || false === strpos( (string) $post->post_content, 'dastyar_supplier_panel' ) ) { return; }
		$u = get_permalink( $post );
		if ( $u && get_option( 'dsupp_panel_url' ) !== $u ) { update_option( 'dsupp_panel_url', esc_url_raw( $u ), false ); }
	}

	public static function ticket_url( $url, $ticket_id, $for, $party ) {
		if ( self::PARTY !== $party || 'vendor' !== $for ) { return $url; }
		$base = (string) get_option( 'dsupp_panel_url', '' );
		return $base ? add_query_arg( array( 'dsupp_tab' => 'tickets', 'dsupp_view' => (int) $ticket_id ), $base ) : $url;
	}

	/* ---------------- سمت تامین‌کننده ---------------- */

	public static function unread( $tid ) {
		$uid = (int) DSupp_Panel::linked_uid( $tid );
		return $uid ? (int) Dastyar_Ticket_Portal::unread( $uid ) : 0;
	}

	public static function render( $tid ) {
		$uid = self::ensure_user( $tid );
		if ( ! $uid ) {
			echo '<div class="dsup-card"><p class="dsup-muted">حساب پشتیبانی شما ساخته نشد؛ با مرکز تماس بگیرید.</p></div>';
			return;
		}
		$view = isset( $_GET['dsupp_view'] ) ? absint( $_GET['dsupp_view'] ) : 0; // phpcs:ignore
		echo '<div class="dsp-tkw"><div class="dsp-ph"><div><h2>پشتیبانی و تیکت</h2></div></div>';
		Dastyar_Ticket_Portal::render( $uid, array(
			'party'     => self::PARTY,
			'skin'      => DSupp_Shell::available() ? 'dvp' : 'plain',
			'ticket'    => $view,
			'url'       => function ( $id ) {
				$u = add_query_arg( 'dsupp_tab', 'tickets', remove_query_arg( array( 'dsupp_msg', 'dsupp_view', 'dsupp_new' ) ) );
				return $id ? add_query_arg( 'dsupp_view', (int) $id, $u ) : $u;
			},
			'form_head' => function ( $action ) use ( $view ) {
				ob_start();
				wp_nonce_field( 'dsupp_panel' );
				echo '<input type="hidden" name="dsupp_tab" value="tickets"><input type="hidden" name="dsupp_action" value="' . esc_attr( 'tk_new' === $action ? 'ticket_new' : 'ticket_reply' ) . '">';
				if ( $view ) { echo '<input type="hidden" name="dsupp_view" value="' . (int) $view . '">'; }
				return (string) ob_get_clean();
			},
		) );
		echo '</div>';
	}

	/** ثبت تیکت/پاسخ از پنل → کد پیام (tk_sent | tk_replied | tk_bad | tk_rate) */
	public static function submit( $tid, $act, array $in ) {
		$uid = self::ensure_user( $tid );
		if ( ! $uid ) { return 'tk_bad'; }
		$r = Dastyar_Ticket_Portal::submit( $uid, 'ticket_new' === $act ? 'tk_new' : 'tk_reply', $in, self::PARTY );
		if ( ! $r['ok'] ) { return 'tk_rate' === $r['code'] ? 'tk_rate' : 'tk_bad'; }
		return 'tk_ok' === $r['code'] ? 'tk_sent' : 'tk_replied';
	}

	/* ---------------- سمت مرکز ---------------- */

	/** تعداد تیکت‌های تامین‌کننده که مرکز هنوز پاسخ نداده (برای نشان منو) */
	public static function staff_unread() {
		return count( (array) get_posts( array(
			'post_type' => Dastyar_Tickets::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true,
			'meta_query' => array( 'relation' => 'AND', array( 'key' => Dastyar_Tickets::M_US, 'value' => '1' ), array( 'key' => '_dtk_party', 'value' => self::PARTY ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		) ) );
	}

	/** گشودن تیکت از طرف مرکز برای یک تامین‌کننده (مالک = حساب تامین‌کننده؛ پاسخ مرکز برای او اعلان می‌شود) */
	public static function staff_new( $tid, $subject, $text, $dept, $prio ) {
		$uid = self::ensure_user( $tid );
		if ( ! $uid ) { return 0; }
		$id = Dastyar::instance()->tickets->create_by_staff( get_current_user_id(), $uid, $subject, $text, $dept, $prio, array( 'party' => self::PARTY ) );
		if ( $id ) { update_post_meta( $id, '_dtk_party', self::PARTY ); }
		return (int) $id;
	}

	public static function admin_url_list() {
		return admin_url( 'edit.php?post_type=' . Dastyar_Tickets::POST_TYPE . '&dtk_party=' . self::PARTY );
	}

	/* ---------------- انتقال تیکت‌های قدیمی ---------------- */

	public static function maybe_migrate() {
		if ( '1' === get_option( self::OPT_MIG ) || ! current_user_can( 'manage_woocommerce' ) || ! self::available() ) { return; }
		$old = get_posts( array( 'post_type' => DSupp_Inbox::PT_T, 'post_status' => 'any', 'posts_per_page' => 300, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
		$n = 0;
		foreach ( (array) $old as $pid ) {
			if ( get_post_meta( $pid, '_dsupp_new_id', true ) ) { continue; }
			if ( self::migrate_one( (int) $pid ) ) { $n++; }
		}
		update_option( self::OPT_MIG, '1', false );
		if ( $n ) { update_option( 'dsupp_tk_migrated_n', $n, false ); }
	}

	protected static function migrate_one( $pid ) {
		$p   = get_post( $pid );
		$tid = (int) get_post_meta( $pid, '_tid', true );
		if ( ! $p || ! $tid ) { return 0; }
		$uid = self::ensure_user( $tid );
		if ( ! $uid ) { return 0; }
		$msgs = get_post_meta( $pid, '_msgs', true );
		$msgs = is_array( $msgs ) ? array_values( $msgs ) : array();
		$first = '';
		if ( $msgs && 's' === ( $msgs[0]['by'] ?? '' ) ) { $first = (string) $msgs[0]['text']; array_shift( $msgs ); }
		$depts = array_keys( Dastyar_Tickets::depts( false ) );
		$new   = wp_insert_post( array(
			'post_type'    => Dastyar_Tickets::POST_TYPE,
			'post_title'   => $p->post_title,
			'post_content' => '' !== $first ? $first : 'تیکت منتقل‌شده از سیستم قدیمی.',
			'post_author'  => $uid,
			'post_status'  => 'publish',
			'post_date'    => $p->post_date,
			'comment_status' => 'open',
		) );
		if ( ! $new || is_wp_error( $new ) ) { return 0; }
		$st = (string) get_post_meta( $pid, '_st', true );
		$st = in_array( $st, array( 'open', 'answered', 'closed' ), true ) ? $st : 'open';
		update_post_meta( $new, Dastyar_Tickets::M_DEPT, $depts ? $depts[0] : '' );
		update_post_meta( $new, Dastyar_Tickets::M_PRIO, 'normal' );
		update_post_meta( $new, Dastyar_Tickets::M_US, (int) (bool) get_post_meta( $pid, '_unread_c', true ) );
		update_post_meta( $new, Dastyar_Tickets::M_UV, (int) (bool) get_post_meta( $pid, '_unread_s', true ) );
		update_post_meta( $new, '_dtk_party', self::PARTY );
		update_post_meta( $new, '_dsupp_legacy_id', $pid );
		wp_set_object_terms( $new, $st, Dastyar_Tickets::TAX );
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$staff0 = $admins ? (int) $admins[0] : 1;
		foreach ( $msgs as $m ) {
			$by_c = 'c' === ( $m['by'] ?? '' );
			$su   = $by_c ? ( ! empty( $m['uid'] ) && get_userdata( (int) $m['uid'] ) ? (int) $m['uid'] : $staff0 ) : $uid;
			wp_insert_comment( array( // wp_insert_comment عمداً: اعلان/پیامک دوباره نرود
				'comment_post_ID'  => $new,
				'comment_content'  => (string) ( $m['text'] ?? '' ),
				'user_id'          => $su,
				'comment_approved' => 1,
				'comment_date'     => gmdate( 'Y-m-d H:i:s', (int) ( $m['t'] ?? time() ) + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ),
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', (int) ( $m['t'] ?? time() ) ),
			) );
		}
		update_post_meta( $pid, '_dsupp_new_id', (int) $new );
		return (int) $new;
	}
}
