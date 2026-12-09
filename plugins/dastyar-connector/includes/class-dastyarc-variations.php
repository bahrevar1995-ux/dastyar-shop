<?php
/**
 * DastyarC_Variations — انتخابگر تنوع اختصاصی دستیار (v1.14.0)
 *
 * مشکل: فرم تنوع پیش‌فرض ووکامرس در هر سایت توسط قالب/افزونه‌های «نمونه‌رنگ (swatch)» دست‌کاری می‌شود و
 * روی بعضی سایت‌ها صفحه محصول متغیر به‌هم می‌ریزد. راه‌حل: برای محصولات متغیرِ دستیار یک انتخابگر مستقل،
 * سبک و بدون وابستگی به قالب نمایش می‌دهیم (فقط HTML ساده + کمی JS بدون کتابخانه). سبد خرید و ثبت سفارش
 * همان مسیر استاندارد ووکامرس هستند؛ پس با هر سایت ووکامرسی کار می‌کند.
 *
 * خاموش‌کردن: add_filter( 'dastyarc_own_variation_ui', '__return_false' ) یا گزینه dastyarc_own_variation_ui = 0
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Variations {

	public function __construct() {
		add_action( 'wp', array( $this, 'swap' ), 1 );
	}

	/** آیا انتخابگر اختصاصی فعال است؟ */
	public static function enabled() {
		return (bool) apply_filters( 'dastyarc_own_variation_ui', '0' !== (string) get_option( 'dastyarc_own_variation_ui', '1' ) );
	}

	/** آیا این محصول متغیرِ دستیار است؟ */
	public static function is_dastyar_variable( $product ) {
		return $product instanceof WC_Product_Variable
			&& $product->get_meta( '_dastyar_remote_id' )
			&& ! $product->get_meta( '_dastyarc_detached' );
	}

	public function swap() {
		if ( ! function_exists( 'is_product' ) || ! is_product() || ! self::enabled() ) {
			return;
		}
		remove_action( 'woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart', 30 );
		add_action( 'woocommerce_variable_add_to_cart', array( $this, 'render' ), 30 );
	}

	public function render() {
		global $product;
		if ( ! $product instanceof WC_Product_Variable || ! self::is_dastyar_variable( $product ) ) {
			if ( function_exists( 'woocommerce_variable_add_to_cart' ) ) {
				woocommerce_variable_add_to_cart();
			}
			return;
		}

		$attrs = $product->get_variation_attributes(); // name => [options]
		$vars  = array();
		foreach ( $product->get_available_variations() as $v ) {
			$vars[] = array(
				'id'    => (int) $v['variation_id'],
				'attrs' => $v['attributes'], // attribute_<key> => value ('' = هر مقدار)
				'price' => (string) $v['price_html'],
				'stock' => ! empty( $v['is_in_stock'] ),
				'avail' => wp_strip_all_tags( (string) $v['availability_html'] ),
				'max'   => ( isset( $v['max_qty'] ) && '' !== $v['max_qty'] ) ? (int) $v['max_qty'] : 0,
				'min'   => isset( $v['min_qty'] ) ? (int) $v['min_qty'] : 1,
			);
		}
		if ( ! $vars || ! $attrs ) {
			echo '<p class="stock out-of-stock">' . esc_html__( 'ناموجود', 'dastyar-connector' ) . '</p>';
			return;
		}

		$uid  = 'dsv' . (int) $product->get_id();
		$link = apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() );
		$data = wp_json_encode( $vars );
		?>
		<style>
		.dsv{margin:14px 0;direction:rtl;font-family:inherit}
		.dsv-row{margin:0 0 12px}
		.dsv-lab{display:block;font-weight:700;margin:0 0 6px;font-size:14px}
		.dsv-opts{display:flex;flex-wrap:wrap;gap:8px}
		.dsv-chip{appearance:none;-webkit-appearance:none;cursor:pointer;border:1.5px solid #d9dedc;background:#fff;color:#1f2233;border-radius:999px;padding:6px 16px;font:inherit;font-size:13px;line-height:1.6;transition:border-color .15s,background .15s,box-shadow .15s}
		.dsv-chip:hover{border-color:#17a16d}
		.dsv-chip.on{border-color:#17a16d;background:#e9f8f1;color:#0e7a52;box-shadow:0 0 0 3px rgba(23,161,109,.14)}
		.dsv-chip.off{opacity:.4;text-decoration:line-through;cursor:not-allowed}
		.dsv-info{min-height:26px;margin:4px 0 10px}
		.dsv-price{font-size:18px;font-weight:800}
		.dsv-av{display:block;font-size:12.5px;color:#6b7280}
		.dsv-buy{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
		.dsv-buy button.single_add_to_cart_button[disabled]{opacity:.5;cursor:not-allowed}
		</style>
		<form class="cart dsv" id="<?php echo esc_attr( $uid ); ?>" action="<?php echo esc_url( $link ); ?>" method="post" enctype="multipart/form-data" data-vars="<?php echo esc_attr( $data ); ?>">
			<?php foreach ( $attrs as $name => $options ) : ?>
				<?php
				$key = 'attribute_' . sanitize_title( $name );
				?>
				<div class="dsv-row" data-key="<?php echo esc_attr( $key ); ?>">
					<span class="dsv-lab"><?php echo esc_html( wc_attribute_label( $name, $product ) ); ?></span>
					<div class="dsv-opts">
						<?php
						foreach ( (array) $options as $opt ) {
							$label = taxonomy_exists( $name ) ? ( ( $t = get_term_by( 'slug', $opt, $name ) ) ? $t->name : $opt ) : $opt;
							echo '<button type="button" class="dsv-chip" data-val="' . esc_attr( $opt ) . '">' . esc_html( $label ) . '</button>';
						}
						?>
					</div>
					<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="">
				</div>
			<?php endforeach; ?>

			<div class="dsv-info" aria-live="polite">
				<span class="dsv-price"></span>
				<span class="dsv-av"></span>
			</div>

			<div class="dsv-buy">
				<?php
				woocommerce_quantity_input(
					array(
						'min_value'   => $product->get_min_purchase_quantity(),
						'max_value'   => $product->get_max_purchase_quantity(),
						'input_value' => isset( $_POST['quantity'] ) ? wc_stock_amount( wp_unslash( $_POST['quantity'] ) ) : $product->get_min_purchase_quantity(), // phpcs:ignore WordPress.Security.NonceVerification.Missing
					)
				);
				?>
				<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
				<input type="hidden" name="variation_id" value="0">
				<button type="submit" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>" class="single_add_to_cart_button button alt" disabled><?php echo esc_html( $product->single_add_to_cart_text() ); ?></button>
			</div>
		</form>
		<script>
		(function(){
			var f=document.getElementById(<?php echo wp_json_encode( $uid ); ?>);
			if(!f)return;
			var vars=[];try{vars=JSON.parse(f.getAttribute('data-vars'))||[];}catch(e){}
			var rows=[].slice.call(f.querySelectorAll('.dsv-row'));
			var vid=f.querySelector('[name=variation_id]'),btn=f.querySelector('.single_add_to_cart_button');
			var pr=f.querySelector('.dsv-price'),av=f.querySelector('.dsv-av'),qty=f.querySelector('input.qty');
			function sel(){var s={};rows.forEach(function(r){s[r.getAttribute('data-key')]=r.querySelector('input[type=hidden]').value;});return s;}
			function fits(v,s,skip){for(var k in s){if(k===skip||s[k]==='')continue;var x=v.attrs[k];if(x!==undefined&&x!==''&&x!==s[k])return false;}return true;}
			function refresh(){
				var s=sel(),all=true,m=null;
				rows.forEach(function(r){var k=r.getAttribute('data-key');if(s[k]==='')all=false;
					[].forEach.call(r.querySelectorAll('.dsv-chip'),function(c){
						var ok=vars.some(function(v){var t={};for(var q in s)t[q]=s[q];t[k]=c.getAttribute('data-val');return v.stock&&fits(v,t,null);});
						c.classList.toggle('off',!ok);c.classList.toggle('on',c.getAttribute('data-val')===s[k]);});});
				if(all){for(var i=0;i<vars.length;i++){if(fits(vars[i],s,null)){m=vars[i];break;}}}
				vid.value=m?m.id:0;
				pr.innerHTML=m?m.price:'';
				av.textContent=m?(m.stock?m.avail:'ناموجود'):(all?'این ترکیب موجود نیست':'ابتدا گزینه‌ها را انتخاب کنید');
				btn.disabled=!(m&&m.stock);
				if(qty&&m){if(m.max>0)qty.setAttribute('max',m.max);else qty.removeAttribute('max');}
			}
			f.addEventListener('click',function(e){
				var c=e.target.closest?e.target.closest('.dsv-chip'):null;if(!c||!f.contains(c)||c.classList.contains('off'))return;
				var inp=c.parentNode.parentNode.querySelector('input[type=hidden]'),val=c.getAttribute('data-val');
				inp.value=(inp.value===val)?'':val;refresh();
			});
			f.addEventListener('submit',function(e){if(!(parseInt(vid.value,10)>0)){e.preventDefault();}});
			refresh();
		})();
		</script>
		<?php
	}
}
