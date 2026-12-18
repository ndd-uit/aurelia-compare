<?php
defined( 'ABSPATH' ) || exit;
$count = count( $state['products'] );
$selected_count = count( $state['selected'] );
$can_compare = 'comparison_ready' === $state['status'];
?>
<section class="aurelia-compare" data-aurelia-compare data-count="<?php echo esc_attr( $count ); ?>" data-state="<?php echo esc_attr( $state['status'] ); ?>" aria-label="So sánh sản phẩm">
    <div class="ac-heading">
        <h2>So sánh sản phẩm</h2>
        <?php if ( $state['ready'] ) : ?><button type="button" class="button" data-ac-add>Chọn thêm sản phẩm</button><?php endif; ?>
    </div>
    <div class="ac-error" role="alert" hidden></div>
    <?php if ( ! $state['ready'] ) : ?>
        <p role="status">Chức năng so sánh hiện không khả dụng. Cần bật WooCommerce và YITH WooCommerce Compare.</p>
    <?php else : ?>
        <?php if ( $state['unavailable'] ) : ?>
            <p class="ac-warning" role="alert">Có sản phẩm không còn khả dụng hoặc hết hàng và không cho đặt trước. Hãy xóa hoặc thay thế sản phẩm được đánh dấu để tiếp tục so sánh.</p>
        <?php endif; ?>
        <?php if ( 'retrieval_failed' === $state['status'] ) : ?>
            <p class="ac-warning" role="alert"><?php echo esc_html( $state['error'] ); ?></p>
        <?php elseif ( ! $can_compare ) : ?>
            <p class="ac-status" role="status"><?php echo 0 === $selected_count
                ? 'Chưa có sản phẩm nào trong danh sách. Hãy chọn ít nhất 2 sản phẩm để so sánh.'
                : ( $selected_count < 2 ? 'Bạn đã chọn 1 sản phẩm. Chọn thêm ít nhất 1 sản phẩm để so sánh.' : 'Chưa thể so sánh. Hãy thay đổi các sản phẩm không khả dụng trong danh sách.' ); ?></p>
        <?php endif; ?>
        <?php if ( ! $can_compare ) : ?>
            <div class="ac-selections">
            <?php foreach ( $state['selected'] as $item ) : ?>
                <article class="ac-selected<?php echo $item['available'] ? '' : ' ac-unavailable'; ?>">
                    <?php include AURELIA_COMPARE_DIR . 'templates/product-controls.php'; ?>
                </article>
            <?php endforeach; ?>
            </div>
        <?php else : ?>
            <p class="ac-status" role="status">Đang so sánh <?php echo esc_html( $count ); ?> sản phẩm theo thương hiệu, giá, loại da, công dụng, thành phần và đánh giá.</p>
            <p class="ac-scroll-help">Trên màn hình nhỏ, vuốt ngang để xem các sản phẩm.</p>
            <div class="ac-scroll" tabindex="0" role="region" aria-label="Bảng so sánh, có thể cuộn ngang">
                <table class="ac-table">
                    <caption class="ac-sr-only">So sánh thông tin <?php echo esc_html( $count ); ?> sản phẩm</caption>
                    <thead><tr><th scope="col">Thông tin</th>
                        <?php foreach ( $state['selected'] as $item ) : ?>
                            <th scope="col"><?php include AURELIA_COMPARE_DIR . 'templates/product-controls.php'; ?></th>
                        <?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $state['rows'] as $key => $row ) : ?>
                        <tr data-ac-criterion="<?php echo esc_attr( $key ); ?>"><th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
                            <?php foreach ( $state['products'] as $id => $product ) : ?>
                                <td><?php echo wp_kses_post( $row['values'][ $id ] ); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <button type="button" class="ac-retry" data-ac-retry<?php echo 'retrieval_failed' === $state['status'] ? '' : ' hidden'; ?>>Tải lại danh sách</button>
    <noscript><p>Cần bật JavaScript để cập nhật và xóa sản phẩm trên trang này.</p></noscript>
</section>
