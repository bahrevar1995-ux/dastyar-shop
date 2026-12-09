<?php
/**
 * DastyarC_Admin_Dorders — تب «سفارشات دستیار» پنل کانکتور (v1.13.0)
 *
 * درخواست کاربر: «یه تب جدید ... به اسم سفارشات دستیار ... لیست سفارشات مربوط به دستیار و مبلغ
 * تامین و شماره سفارش و مبلغ فروش و تصویر آیتم فروخته شده و حاشیه سود فروشنده و وضعیت سفارش و
 * کدرهگیری سفارش نمایش داده بشه». جدول به‌ازای هر «قلم دستیار» یک ردیف است (نه هر سفارش)، چون
 * ستون «تصویر آیتم» معنادار است و هر سفارش می‌تواند چند قلم دستیار داشته باشد.
 * فقط از کامپوننت‌های سیستم dcx2 استفاده می‌کند تا دقیقاً هم‌گرافیک با بقیه پنل باشد.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait DastyarC_Admin_Dorders {

	/** رندر تب «سفارشات دستیار» */
	protected function tab_dastyar_orders() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			DastyarC_Ui::empty_state( 'ووکامرس فعال نیست.' );
			return;
		}

		$per   = 15;
		$page  = max( 1, (int) ( $_GET['dopaged'] ?? 1 ) );

		// ── فیلتر وضعیت و تاریخ (تقویم جلالی) ──
		$statuses = array();
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$statuses[ preg_replace( '/^wc-/', '', $slug ) ] = $label;
		}
		$f_st = sanitize_key( (string) ( $_GET['dost'] ?? '' ) );
		if ( ! isset( $statuses[ $f_st ] ) ) {
			$f_st = '';
		}
		$f_from_raw = sanitize_text_field( (string) ( $_GET['dof'] ?? '' ) );
		$f_to_raw   = sanitize_text_field( (string) ( $_GET['dot'] ?? '' ) );
		$f_from     = $f_from_raw ? DastyarC_Jalali::jalali_str_to_ts( $f_from_raw ) : false;
		$f_to       = $f_to_raw ? DastyarC_Jalali::jalali_str_to_ts( $f_to_raw ) : false;
		if ( $f_from && $f_to && $f_from > $f_to ) {
			list( $f_from, $f_to ) = array( $f_to, $f_from );
			list( $f_from_raw, $f_to_raw ) = array( $f_to_raw, $f_from_raw );
		}
		if ( ! $f_from ) {
			$f_from_raw = '';
		}
		if ( ! $f_to ) {
			$f_to_raw = '';
		}
		$filtered = ( '' !== $f_st || $f_from || $f_to );
		$base_url = DastyarC_Admin::hub_url( 'dorders' );
		$keep     = array_filter( array( 'dost' => $f_st, 'dof' => $f_from_raw, 'dot' => $f_to_raw ) );
		$today    = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		list( $ty, $tm, $td ) = DastyarC_Jalali::g2j( (int) gmdate( 'Y', $today ), (int) gmdate( 'n', $today ), (int) gmdate( 'j', $today ) );
		$today_j = sprintf( '%04d/%02d/%02d', $ty, $tm, $td );
		?>
		<form method="get" class="dcx2-bar" style="flex-wrap:wrap;gap:10px">
			<input type="hidden" name="page" value="dastyarc-hub">
			<input type="hidden" name="tab" value="dorders">
			<select name="dost" style="min-width:150px">
				<option value="">همه‌ی وضعیت‌ها</option>
				<?php foreach ( $statuses as $slug => $label ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>"<?php selected( $f_st, $slug ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php DastyarC_Ui::date_range_picker( 'dof', $f_from_raw, 'dot', $f_to_raw ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="dcx2-dr-presets">
				<?php
				$presets = array( 0 => 'امروز', 6 => '۷ روز اخیر', 29 => '۳۰ روز اخیر' );
				foreach ( $presets as $days => $label ) :
					$pts = gmmktime( 0, 0, 0, (int) gmdate( 'n', $today ), (int) gmdate( 'j', $today ), (int) gmdate( 'Y', $today ) ) - $days * DAY_IN_SECONDS;
					list( $py, $pm, $pd ) = DastyarC_Jalali::g2j( (int) gmdate( 'Y', $pts ), (int) gmdate( 'n', $pts ), (int) gmdate( 'j', $pts ) );
					$purl = add_query_arg( array_merge( $f_st ? array( 'dost' => $f_st ) : array(), array( 'dof' => sprintf( '%04d/%02d/%02d', $py, $pm, $pd ), 'dot' => $today_j ) ), $base_url );
					?>
					<a class="dcx2-btn sm" href="<?php echo esc_url( $purl ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
				<?php if ( $filtered ) : ?>
					<a class="dcx2-btn sm" href="<?php echo esc_url( $base_url ); ?>">✕ حذف فیلتر</a>
				<?php endif; ?>
			</span>
		</form>
		<?php

		$args = array(
			'limit'      => $per,
			'paged'      => $page,
			'paginate'   => true,
			'orderby'    => 'date',
			'order'      => 'DESC',
			'return'     => 'objects',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array( 'key' => '_dastyarc_has_items', 'value' => '1' ),
				array( 'key' => '_dastyarc_remote_order_id', 'compare' => 'EXISTS' ),
			),
		);
		if ( '' !== $f_st ) {
			$args['status'] = array( $f_st );
		}
		if ( $f_from && $f_to ) {
			$args['date_created'] = gmdate( 'Y-m-d', $f_from ) . '...' . gmdate( 'Y-m-d', $f_to );
		} elseif ( $f_from ) {
			$args['date_created'] = '>=' . gmdate( 'Y-m-d', $f_from );
		} elseif ( $f_to ) {
			$args['date_created'] = '<=' . gmdate( 'Y-m-d', $f_to );
		}
		$res   = wc_get_orders( $args );
		$q     = is_object( $res ) && isset( $res->orders ) ? $res->orders : array();
		$total = is_object( $res ) && isset( $res->total ) ? (int) $res->total : 0;

		DastyarC_Ui::card_open( 'سفارشات دستیار', $total ? ( DastyarC_Jalali::num( (string) $total ) . ' سفارش' ) : '' );

		$rows = array();
		foreach ( (array) $q as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				if ( ! DastyarC_Orders::item_is_remote( $item ) ) {
					continue;
				}
				$rows[] = array( 'order' => $order, 'item' => $item );
			}
		}

		if ( ! $rows ) {
			DastyarC_Ui::empty_state( $filtered ? 'سفارشی با این فیلتر پیدا نشد.' : 'هنوز سفارش دستیاری ثبت نشده است.' );
		} else {
			?>
			<table class="dcx2-table">
				<thead>
					<tr>
						<th>سفارش</th>
						<th>آیتم</th>
						<th>مبلغ تامین</th>
						<th>مبلغ فروش</th>
						<th>حاشیه سود</th>
						<th>وضعیت</th>
						<th>کد رهگیری</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $rows as $r ) :
					$order   = $r['order'];
					$item    = $r['item'];
					$product = $item->get_product();
					$cost    = DastyarC_Orders::item_cost_total( $item );
					$sale    = DastyarC_Orders::item_sale_total( $item );
					$margin  = $sale - $cost;
					$track   = $order->get_meta( '_dastyar_tracking_code' );
					$img     = $product ? $product->get_image( array( 36, 36 ), array( 'style' => 'border-radius:8px;object-fit:cover' ) ) : '<span style="display:inline-block;width:36px;height:36px;border-radius:8px;background:#f0f3f2"></span>';
					?>
					<tr>
						<td><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ) ); ?>" style="font-weight:800">#<?php echo esc_html( (string) DastyarC_Jalali::num( (string) $order->get_id() ) ); ?></a></td>
						<td><span style="display:flex;align-items:center;gap:8px"><?php echo wp_kses_post( $img ); ?><span style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo esc_html( $item->get_name() ); ?></span></span></td>
						<td><?php echo wp_kses_post( wc_price( $cost ) ); ?></td>
						<td><?php echo wp_kses_post( wc_price( $sale ) ); ?></td>
						<td><b style="color:<?php echo $margin >= 0 ? 'var(--g1)' : 'var(--red)'; ?>"><?php echo wp_kses_post( wc_price( $margin ) ); ?></b></td>
						<td><?php echo DastyarC_Ui::order_status_pill( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td><?php echo $track ? '<span style="direction:ltr;display:inline-block;font-weight:700">' . esc_html( (string) $track ) . '</span>' : '<span style="color:var(--mut)">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
		}
		DastyarC_Ui::card_close();

		$pages = max( 1, (int) ceil( $total / $per ) );
		if ( $pages > 1 ) :
			$pg_url = static function ( $pp ) use ( $keep, $base_url ) {
				return esc_url( add_query_arg( array_merge( $keep, array( 'dopaged' => max( 1, (int) $pp ) ) ), $base_url ) );
			};
			?>
			<div class="dcx2-pager" style="justify-content:center">
				<a class="dcx2-btn<?php echo $page <= 1 ? ' off' : ''; ?>" href="<?php echo $page > 1 ? $pg_url( $page - 1 ) : '#'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php echo DastyarC_Ui::icon( 'chev', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> قبلی</a>
				<span style="font-size:12px">صفحه <b style="color:var(--g1)"><?php echo esc_html( (string) DastyarC_Jalali::num( (string) $page ) ); ?></b> از <b><?php echo esc_html( (string) DastyarC_Jalali::num( (string) $pages ) ); ?></b></span>
				<a class="dcx2-btn<?php echo $page >= $pages ? ' off' : ''; ?>" href="<?php echo $page < $pages ? $pg_url( $page + 1 ) : '#'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">بعدی <?php echo DastyarC_Ui::icon( 'chev', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			</div>
			<?php
		endif;
	}
}
