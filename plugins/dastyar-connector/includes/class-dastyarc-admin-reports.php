<?php
/**
 * DastyarC_Admin_Reports — تب «گزارش‌ها» پنل کانکتور (v1.13.0)
 *
 * درخواست کاربر: «گزارش فروش محصولات دستیار، میزان فروش، حاشیه سود، نمودار فروش، تعداد سفارشات
 * با فیلتر تاریخ شمسی مثل تقویم». داده‌ها از همان اقلامِ دستیارِ سفارش‌ها (DastyarC_Orders) محاسبه
 * می‌شوند؛ «مبلغ تامین» بر پایه آخرین متای شناخته‌شده قیمت تامین محصول/واریانت است (هیچ تاریخچه‌ی
 * دقیق‌تری محلی ذخیره نمی‌شود) — دقیقاً مطابق ستون‌های تب «سفارشات دستیار».
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait DastyarC_Admin_Reports {

	/** رندر تب «گزارش‌ها» */
	protected function tab_reports() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			DastyarC_Ui::empty_state( 'ووکامرس فعال نیست.' );
			return;
		}

		// ── بازه تاریخ: پیش‌فرض ۳۰ روز اخیر ──
		$now_ts  = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		list( $ty, $tm, $td ) = DastyarC_Jalali::g2j( (int) gmdate( 'Y', $now_ts ), (int) gmdate( 'n', $now_ts ), (int) gmdate( 'j', $now_ts ) );
		$def_to   = sprintf( '%04d/%02d/%02d', $ty, $tm, $td );
		$from_raw = sanitize_text_field( (string) ( $_GET['drf'] ?? '' ) );
		$to_raw   = sanitize_text_field( (string) ( $_GET['drt'] ?? '' ) );

		$from_ts = $from_raw ? DastyarC_Jalali::jalali_str_to_ts( $from_raw ) : false;
		$to_ts   = $to_raw ? DastyarC_Jalali::jalali_str_to_ts( $to_raw ) : false;
		if ( ! $to_ts ) {
			$to_ts  = gmmktime( 0, 0, 0, (int) gmdate( 'n', $now_ts ), (int) gmdate( 'j', $now_ts ), (int) gmdate( 'Y', $now_ts ) );
			$to_raw = $def_to;
		}
		if ( ! $from_ts ) {
			$from_ts  = $to_ts - 29 * DAY_IN_SECONDS;
			list( $fy, $fm, $fd ) = DastyarC_Jalali::g2j( (int) gmdate( 'Y', $from_ts ), (int) gmdate( 'n', $from_ts ), (int) gmdate( 'j', $from_ts ) );
			$from_raw = sprintf( '%04d/%02d/%02d', $fy, $fm, $fd );
		}
		if ( $from_ts > $to_ts ) {
			list( $from_ts, $to_ts ) = array( $to_ts, $from_ts );
			list( $from_raw, $to_raw ) = array( $to_raw, $from_raw );
		}
		$to_end_ts = $to_ts + DAY_IN_SECONDS - 1;

		// فیلتر فرم
		?>
		<form method="get" class="dcx2-bar">
			<input type="hidden" name="page" value="dastyarc-hub">
			<input type="hidden" name="tab" value="reports">
			<?php DastyarC_Ui::date_range_picker( 'drf', $from_raw, 'drt', $to_raw ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="dcx2-dr-presets">
				<?php
				$presets = array( 7 => '۷ روز اخیر', 30 => '۳۰ روز اخیر', 90 => '۹۰ روز اخیر' );
				foreach ( $presets as $days => $label ) :
					$pf  = gmdate( 'Y-m-d', $to_ts - ( $days - 1 ) * DAY_IN_SECONDS );
					list( $py, $pm, $pd ) = DastyarC_Jalali::g2j( (int) gmdate( 'Y', strtotime( $pf ) ), (int) gmdate( 'n', strtotime( $pf ) ), (int) gmdate( 'j', strtotime( $pf ) ) );
					$purl = add_query_arg( array( 'page' => 'dastyarc-hub', 'tab' => 'reports', 'drf' => sprintf( '%04d/%02d/%02d', $py, $pm, $pd ), 'drt' => $def_to ), admin_url( 'admin.php' ) );
					?>
					<a class="dcx2-btn sm" href="<?php echo esc_url( $purl ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</span>
		</form>

		<?php
		// ── واکشی سفارش‌های دستیار در بازه ──
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'return'       => 'objects',
				'date_created' => gmdate( 'Y-m-d', $from_ts ) . '...' . gmdate( 'Y-m-d', $to_end_ts ),
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array( 'key' => '_dastyarc_has_items', 'value' => '1' ),
					array( 'key' => '_dastyarc_remote_order_id', 'compare' => 'EXISTS' ),
				),
			)
		);

		$total_sale   = 0.0;
		$total_cost   = 0.0;
		$order_count  = 0;
		$by_day       = array(); // 'Y-m-d' => amount

		foreach ( (array) $orders as $order ) {
			if ( ! $order instanceof WC_Order || ! DastyarC_Orders::has_remote_items( $order ) ) {
				continue;
			}
			// (v1.13.1 — اصلاحیه) فقط سفارش‌های «موفق» (وضعیت‌های موفق دستیار + تکمیل‌شده) در آمار لحاظ شوند
			if ( ! DastyarC_Orders::is_successful( $order ) ) {
				continue;
			}
			$order_sale = 0.0;
			$order_cost = 0.0;
			foreach ( $order->get_items() as $item ) {
				if ( ! DastyarC_Orders::item_is_remote( $item ) ) {
					continue;
				}
				$order_sale += DastyarC_Orders::item_sale_total( $item );
				$order_cost += DastyarC_Orders::item_cost_total( $item );
			}
			if ( $order_sale <= 0 && $order_cost <= 0 ) {
				continue;
			}
			$order_count++;
			$total_sale += $order_sale;
			$total_cost += $order_cost;
			$ts  = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
			$key = gmdate( 'Y-m-d', $ts );
			$by_day[ $key ] = ( $by_day[ $key ] ?? 0 ) + $order_sale;
		}
		$total_margin = $total_sale - $total_cost;

		// ── KPI ها ──
		?>
		<div class="dcx2-kpis">
			<?php
			DastyarC_Ui::kpi( 'تعداد سفارش‌های دستیار', esc_html( (string) DastyarC_Jalali::num( (string) $order_count ) ), '', 'bl', array(), '#2563eb' );
			DastyarC_Ui::kpi( 'میزان فروش', wc_price( $total_sale ), '', 'up', array(), '#17a16d' );
			DastyarC_Ui::kpi( 'حاشیه سود', wc_price( $total_margin ), '', $total_margin >= 0 ? 'up' : 'dn', array(), '#2fce96' );
			DastyarC_Ui::kpi( 'مبلغ تامین', wc_price( $total_cost ), '', 'wr', array(), '#6d5fd6' );
			?>
		</div>

		<?php
		// ── نمودار فروش روزانه ──
		$chart_days = array();
		$cursor     = $from_ts;
		while ( $cursor <= $to_ts ) {
			$key = gmdate( 'Y-m-d', $cursor );
			$chart_days[] = array(
				'ts'    => $cursor,
				'label' => DastyarC_Jalali::format( 'j n', $cursor ),
				'value' => (float) ( $by_day[ $key ] ?? 0 ),
			);
			$cursor += DAY_IN_SECONDS;
		}
		// راست‌به‌چپ: امروز سمت راست — همان قرارداد نمودار قدیمی دستیار
		$chart_days = array_reverse( $chart_days );

		DastyarC_Ui::card_open( 'نمودار فروش', DastyarC_Jalali::dt( $from_ts, 'Y/m/d' ) . ' تا ' . DastyarC_Jalali::dt( $to_ts, 'Y/m/d' ) );
		echo '<div class="in">';
		DastyarC_Ui::bars_svg( $chart_days );
		echo '</div>';
		DastyarC_Ui::card_close();
	}
}
