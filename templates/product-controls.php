<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $item['product'] ) : ?>
    <?php echo wp_kses_post( $item['product']->get_image( 'woocommerce_thumbnail' ) ); ?>
    <a class="ac-product-name" href="<?php echo esc_url( $item['product']->get_permalink() ); ?>"><?php echo esc_html( $item['name'] ); ?></a>
<?php else : ?>
    <span class="ac-product-name"><?php echo esc_html( $item['name'] . ' (#' . $item['id'] . ')' ); ?></span>
<?php endif; ?>
<?php if ( ! $item['available'] ) : ?><strong class="ac-unavailable-label">Không khả dụng</strong><?php endif; ?>
<div class="ac-product-actions">
    <button type="button" class="ac-remove" data-ac-remove="<?php echo esc_attr( $item['id'] ); ?>" aria-label="<?php echo esc_attr( 'Xóa ' . $item['name'] . ' khỏi so sánh' ); ?>">Xóa</button>
    <button type="button" class="ac-replace" data-ac-replace="<?php echo esc_attr( $item['id'] ); ?>" aria-label="<?php echo esc_attr( 'Thay thế ' . $item['name'] ); ?>">Thay thế</button>
</div>
