<?php
defined( 'ABSPATH' ) || exit;
// Retain YITH's fragment selector; no comparison table is rendered below two products.
?>
<div id="yith-woocompare" class="woocommerce">
    <p class="empty-comparison" role="status">Hãy chọn ít nhất 2 sản phẩm khả dụng để so sánh. Xóa hoặc thay thế sản phẩm không khả dụng trong danh sách.</p>
    <a href="<?php echo esc_url( Aurelia_Compare::page_url() ); ?>">Xem danh sách đã chọn</a>
</div>
