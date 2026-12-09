<?php
/**
 * همگام‌سازی دوره‌ای (Pull) از مرکز — مکمل وب‌هوک‌ها:
 *  - هر ساعت: محصولاتی که بعد از آخرین سینک تغییر کرده‌اند
 *  - روزی دو بار: وضعیت/کد رهگیری سفارش‌های در جریان
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Sync {

	/** سینک محصولات تغییرکرده (فقط محصولاتی که قبلاً به فروشگاه اضافه شده‌اند) */
	public function run() {
		if ( ! DastyarC_Client::configured() ) {
			return;
		}
		$after    = (int) get_option( 'dastyarc_last_sync', 0 );
		$max_page = $after ? 10 : 3; // اجرای اول محدود باشد
		$synced   = 0;

		for ( $page = 1; $page <= $max_page; $page++ ) {
			$result = DastyarC_Client::products( array(
				'modified_after' => $after,
				'page'           => $page,
				'per_page'       => 50,
				'order'          => 'asc',
			) );
			if ( is_wp_error( $result ) ) {
				DastyarC::log( 'Sync failed p' . $page . ': ' . $result->get_error_message(), 'error' );
				return;
			}
			$items = (array) ( $result['data'] ?? array() );
			// (v1.12.0) یک کوئری برای نگاشت همه آیتم‌های صفحه به‌جای یک کوئری برای هر آیتم
			$rids = array();
			foreach ( $items as $item ) {
				if ( is_array( $item ) && ! empty( $item['id'] ) ) {
					$rids[] = (int) $item['id'];
				}
			}
			$lmap = DastyarC_Importer::local_map( $rids );
			foreach ( $items as $item ) {
				// (v1.11.0) تحمل آیتم بدشکل در پاسخ مرکز — هیچ‌وقت نباید به خطای مهم برسد
				if ( ! is_array( $item ) ) {
					continue;
				}
				if ( empty( $lmap[ (int) ( $item['id'] ?? 0 ) ] ) ) {
					continue;
				}
				$res = DastyarC_Importer::save( $item );
				if ( ! is_wp_error( $res ) ) {
					$synced++;
				}
			}
			if ( count( $items ) < 50 ) {
				break;
			}
		}

		update_option( 'dastyarc_last_sync', time() );
		if ( $synced ) {
			DastyarC::log( sprintf( 'Sync completed: %d product(s) updated', $synced ) );
		}
	}

	/**
	 * سینک سریع قیمت و موجودی (v1.4.0) — اگر محصولی در مرکز ناموجود/موجود شود، حداکثر ظرف چند دقیقه
	 * روی فروشگاه اعمال می‌شود؛ مستقل از post_modified و مکمل وب‌هوک‌هاست.
	 *
	 * @param bool $manual اجرای دستی از تنظیمات (گذر از قفل خاموش‌بودن سینک خودکار؟ خیر — فقط گزارش)
	 * @return int تعداد محصولاتی که موجودی‌اشان تغییر کرد
	 */
	public function sync_stock( $manual = false ) {
		if ( ! DastyarC_Client::configured() ) {
			return 0;
		}
		if ( 'yes' !== get_option( 'dastyarc_stock_sync', 'yes' ) ) {
			// سینک خودکار موجودی توسط فروشنده خاموش شده — حتی اجرای دستی هم اعمال نمی‌شود
			return -1;
		}

		// نگاشت شناسه مرکزی → محصول محلی
		$local_ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 500,
			'meta_key'       => '_dastyar_remote_id',
			'meta_compare'   => 'EXISTS',
		) );
		if ( ! $local_ids ) {
			update_option( 'dastyarc_last_stock_sync', time() );
			return 0;
		}

		$map = array(); // remote_id => local_id
		foreach ( $local_ids as $lid ) {
			$rid = (int) get_post_meta( $lid, '_dastyar_remote_id', true );
			if ( $rid ) {
				$map[ $rid ] = (int) $lid;
			}
		}

		$changed = 0;
		foreach ( array_chunk( array_keys( $map ), 100 ) as $chunk ) {
			$n = $this->stock_chunk( $chunk, $map );
			if ( is_wp_error( $n ) ) {
				break;
			}
			$changed += $n;
		}

		update_option( 'dastyarc_last_stock_sync', time() );
		if ( $changed ) {
			DastyarC::log( sprintf( 'Stock sync: %d product(s) stock updated', $changed ) );
		}
		return $changed;
	}

	/**
	 * (v1.13.2) بازخوانی قیمت‌ها از مرکز — مستقل از post_modified.
	 * علت باگ: «سینک دستی» فقط endpoint سبک /stock را اجرا می‌کرد که قیمت ندارد، و سینک ساعتی هم فقط
	 * محصولاتِ «تغییرکرده بعد از آخرین سینک» را می‌گیرد؛ تغییر فرمول حاشیه سود/نرخ درهم در مرکز
	 * post_modified محصول را عوض نمی‌کند، پس قیمت‌ها هیچ‌وقت دوباره اعمال نمی‌شدند.
	 * اینجا همه محصولات مرکز صفحه‌به‌صفحه خوانده و فقط آن‌هایی که در فروشگاه هستند از مسیر معمول
	 * DastyarC_Importer::save() (رعایت قفل قیمت، حالت دستی/خودکار، جداشده‌ها) ذخیره می‌شوند.
	 *
	 * @return int|WP_Error تعداد محصولات بازخوانی‌شده
	 */
	public function sync_prices() {
		if ( ! DastyarC_Client::configured() ) {
			return 0;
		}
		$synced = 0;
		for ( $page = 1; $page <= 40; $page++ ) {
			$r = $this->price_page( $page );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$synced += $r['synced'];
			if ( $r['count'] < 50 ) {
				break;
			}
		}
		foreach ( $this->repair_ids() as $rid ) {
			if ( ! is_wp_error( $this->repair_one( $rid ) ) ) {
				$synced++;
			}
		}
		DastyarC::log( sprintf( 'Price sync: %d product(s) refreshed', $synced ) );
		return $synced;
	}

	/**
	 * (v1.13.3) بازخوانی قیمت یک صفحه (۵۰ محصول) از مرکز — واحد کار «سینک دستی پس‌زمینه».
	 * @return array|WP_Error [synced, count, total]
	 */
	public function price_page( $page, $per = 50 ) {
		DastyarC_Importer::$force_full = true; // سینک دستی: عنوان، توضیحات، دسته‌ها، ویژگی‌ها و تنوع‌ها هم‌سو می‌شوند
		try {
			return $this->price_page_run( $page, $per );
		} finally {
			DastyarC_Importer::$force_full = false;
		}
	}

	protected function price_page_run( $page, $per ) {
		$result = DastyarC_Client::products( array( 'page' => (int) $page, 'per_page' => (int) $per, 'order' => 'asc' ) );
		if ( is_wp_error( $result ) ) {
			DastyarC::log( 'Price sync failed p' . (int) $page . ': ' . $result->get_error_message(), 'error' );
			return $result;
		}
		$items = (array) ( $result['data'] ?? array() );
		$rids  = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$rids[] = (int) $item['id'];
			}
		}
		$lmap   = DastyarC_Importer::local_map( $rids );
		$synced = 0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $lmap[ (int) ( $item['id'] ?? 0 ) ] ) ) {
				continue;
			}
			if ( ! is_wp_error( DastyarC_Importer::save( $item ) ) ) {
				$synced++;
			}
		}
		return array( 'synced' => $synced, 'count' => count( $items ), 'total' => (int) ( $result['total'] ?? 0 ) );
	}

	/**
	 * (v1.13.3) سینک موجودی یک دسته (حداکثر ۱۰۰ شناسه مرکزی) — مشترک بین سینک دوره‌ای و «سینک دستی پس‌زمینه».
	 * @param int[] $chunk شناسه‌های مرکزی
	 * @param array $map   remote_id => local_id
	 * @return int|WP_Error تعداد محصولات تغییرکرده
	 */
	public function stock_chunk( array $chunk, array $map ) {
		$result = DastyarC_Client::stock( $chunk );
		if ( is_wp_error( $result ) ) {
			DastyarC::log( 'Stock sync failed: ' . $result->get_error_message(), 'error' );
			return $result;
		}
		$changed  = 0;
		$received = array();
		foreach ( (array) ( $result['data'] ?? array() ) as $item ) {
			$rid = (int) ( $item['id'] ?? 0 );
			if ( $rid && isset( $map[ $rid ] ) ) {
				$received[ $rid ] = true;
				if ( DastyarC_Importer::apply_stock_only( $map[ $rid ], $item ) ) {
					$changed++;
				}
			}
		}
		// محصولی که مرکز در پاسخ برنگردانده (خارج از رده/حذف/غیرفعال) → پیش‌نویس
		foreach ( $chunk as $rid ) {
			if ( isset( $received[ $rid ] ) || ! isset( $map[ $rid ] ) ) {
				continue;
			}
			if ( 'yes' !== get_option( 'dastyarc_unpublish_when_hidden', 'yes' ) ) {
				continue;
			}
			$local = wc_get_product( $map[ $rid ] );
			if ( $local && 'draft' !== $local->get_status() ) {
				$local->set_status( 'draft' );
				$local->save();
				update_post_meta( $map[ $rid ], '_dastyar_hidden_by_central', current_time( 'mysql' ) );
				DastyarC::log( sprintf( 'Product #%d (remote #%d) hidden by central → drafted', $map[ $rid ], $rid ) );
				$changed++;
			}
		}
		return $changed;
	}

	/**
	 * (v1.14.1) شناسه‌های مرکزیِ محصولاتی که با نسخه فعلی کانکتور ساخته/بازسازی نشده‌اند
	 * (مثلاً متغیرِ دستیار که روی فروشگاه «ساده» شده یا تنوع‌هایش ساخته نشده). جداشده‌ها حذف می‌شوند.
	 */
	public function repair_ids() {
		$ver = defined( 'DASTYARC_VERSION' ) ? DASTYARC_VERSION : '';
		$ids = array();
		foreach ( (array) get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array( 'key' => '_dastyar_remote_id', 'compare' => 'EXISTS' ),
				array( 'key' => '_dastyarc_detached', 'compare' => 'NOT EXISTS' ),
				array(
					'relation' => 'OR',
					array( 'key' => '_dastyar_imported_by', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_dastyar_imported_by', 'value' => $ver, 'compare' => '!=' ),
				),
			),
		) ) as $lid ) {
			$rid = (int) get_post_meta( $lid, '_dastyar_remote_id', true );
			if ( $rid ) {
				$ids[ $rid ] = $rid;
			}
		}
		return array_values( $ids );
	}

	/** بازسازی کامل یک محصول از مرکز (واکشی تکی + ذخیره با منطق جدید ویژگی/تنوع) */
	public function repair_one( $remote_id ) {
		DastyarC_Importer::$force_full = true;
		try {
			$res = DastyarC_Importer::import_remote( (int) $remote_id );
		} finally {
			DastyarC_Importer::$force_full = false;
		}
		if ( is_wp_error( $res ) ) {
			DastyarC::log( sprintf( 'Rebuild of remote #%d failed: %s', (int) $remote_id, $res->get_error_message() ), 'warning' );
		}
		return $res;
	}

	/** نگاشت remote_id => local_id همه محصولات دستیار فروشگاه */
	public function remote_map() {
		$map = array();
		foreach ( (array) get_posts( array(
			'post_type' => 'product', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => -1,
			'meta_key' => '_dastyar_remote_id', 'meta_compare' => 'EXISTS', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		) ) as $lid ) {
			$rid = (int) get_post_meta( $lid, '_dastyar_remote_id', true );
			if ( $rid ) {
				$map[ $rid ] = (int) $lid;
			}
		}
		return $map;
	}

	/** بازیابی وضعیت و کد رهگیری سفارش‌های در جریان (جبران وب‌هوک‌های از دست رفته) */
	public function reconcile_orders() {
		if ( ! DastyarC_Client::configured() ) {
			return;
		}
		// (v1.9.2) «سفارش ترکیبی» و «ارسال شده به دستیارشاپ» هم در فهرست سینک دوره‌ای آورده شدند تا
		// به‌روزرسانی‌های مرکز (تکمیل / تعلیق) برایشان هم از دست نرود.
		$orders = wc_get_orders( array(
			'limit'        => 8,
			'status'       => array( 'processing', 'on-hold', 'dastyar-sent', 'dastyar-mixed', 'dastyar-cancelreq' ),
			'meta_key'     => '_dastyarc_remote_order_id',
			'meta_compare' => 'EXISTS',
			'orderby'      => 'date',
			'order'        => 'ASC',
		) );
		foreach ( $orders as $order ) {
			$remote = (int) $order->get_meta( '_dastyarc_remote_order_id' );
			$info   = DastyarC_Client::order( $remote );
			if ( is_wp_error( $info ) || empty( $info['status'] ) ) {
				continue;
			}
			DastyarC_Listener::apply_order_status( $order->get_id(), (string) $info['status'], (array) ( $info['cancel'] ?? array() ) );
			if ( ! empty( $info['tracking_code'] ) ) {
				DastyarC_Listener::apply_tracking( $order->get_id(), (string) $info['tracking_code'], (string) ( $info['carrier'] ?? '' ) );
			}
		}
	}
}
