<?php
defined( 'ABSPATH' ) || exit;

/** UC07 validation and data orchestration. YITH remains the only selection store. */
final class Aurelia_Compare_Service {
    public static function normalize_ids( $ids ) {
        $valid = array();
        foreach ( (array) $ids as $id ) {
            if ( ( ! is_int( $id ) && ! is_string( $id ) ) || ! preg_match( '/^[1-9][0-9]*$/D', (string) $id ) ) {
                continue;
            }
            $id = filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
            if ( false !== $id ) { $valid[ $id ] = $id; }
        }
        return array_values( $valid );
    }

    public static function selection_ids() {
        $name = YITH_WooCompare_Products_List::get_cookie_name();
        if ( isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ) {
            $decoded = json_decode( wp_unslash( $_COOKIE[ $name ] ), true );
            if ( is_array( $decoded ) ) {
                // Read before YITH filters unavailable items; otherwise UC07 cannot notify the visitor.
                return self::normalize_ids( $decoded );
            }
        }
        return self::normalize_ids( YITH_WooCompare_Products_List::instance()->get() );
    }

    public static function is_public( $product ) {
        if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_visible()
            || post_password_required( $product->get_id() ) ) { return false; }
        // A published variation must not reveal a private/password-protected parent.
        foreach ( get_post_ancestors( $product->get_id() ) as $ancestor_id ) {
            if ( ! is_post_publicly_viewable( get_post( $ancestor_id ) ) || post_password_required( $ancestor_id ) ) {
                return false;
            }
        }
        return true;
    }

    public static function is_available( $product ) {
        return self::is_public( $product ) && ( $product->is_in_stock() || $product->backorders_allowed() );
    }

    public static function reader() {
        // Reuse the team's existing reader when present, with an independent fallback for deployment.
        return class_exists( 'Aurelia_Compare_Product_Reader' )
            ? new Aurelia_Compare_Product_Reader() : new Aurelia_Compare_Standalone_Reader();
    }

    public static function state() {
        $state = array( 'ready' => Aurelia_Compare::available(), 'products' => array(), 'selected' => array(),
            'rows' => array(), 'unavailable' => array(), 'status' => 'insufficient', 'error' => null );
        if ( ! $state['ready'] ) { $state['status'] = 'dependency_missing'; return $state; }
        try {
            $ids = self::selection_ids();
            foreach ( $ids as $id ) {
                $product = wc_get_product( $id );
                $public = self::is_public( $product );
                $available = self::is_available( $product );
                $state['selected'][ $id ] = array( 'id' => $id, 'available' => $available,
                    'name' => $public ? $product->get_name() : 'Sản phẩm không còn khả dụng',
                    'product' => $public ? $product : null );
                if ( $available ) { $state['products'][ $id ] = $product; }
                else { $state['unavailable'][] = $id; }
            }
            if ( count( $ids ) < 2 ) { return $state; }
            if ( $state['unavailable'] ) { $state['status'] = 'unavailable_products'; return $state; }
            $records = array();
            $reader = self::reader();
            foreach ( $state['products'] as $id => $product ) {
                $record = $reader->read( $id );
                if ( is_array( $record ) && empty( $record['ingredients'] ) ) {
                    // Only use structured fields. Never infer INCI from marketing descriptions.
                    $product = $state['products'][ $id ];
                    $inci = trim( (string) $product->get_attribute( 'pa_thanh-phan' ) );
                    if ( '' === $inci ) {
                        $inci = trim( (string) $product->get_attribute( 'Thành phần' ) );
                    }
                    if ( '' !== $inci ) { $record['ingredients'] = wp_strip_all_tags( $inci ); }
                }
                // Extension point also allows exercising the retrievalFailed branch without changing catalog data.
                $record = apply_filters( 'aurelia_compare_product_data', $record, $id );
                if ( is_wp_error( $record ) || ! is_array( $record ) ) {
                    throw new RuntimeException( 'comparison_read_failed' );
                }
                $records[ $id ] = $record;
            }
            $state['rows'] = self::rows( $records, $state['products'] );
            $state['status'] = 'comparison_ready';
        } catch ( Throwable $error ) {
            $state['status'] = 'retrieval_failed';
            $state['error'] = 'Không thể truy xuất dữ liệu để so sánh. Hãy tải lại danh sách hoặc thử lại sau.';
            do_action( 'aurelia_compare_retrieval_failed' );
        }
        return $state;
    }

    public static function rows( $records, $products ) {
        $labels = array( 'brands' => 'Thương hiệu', 'price' => 'Giá', 'skin_types' => 'Loại da',
            'benefits' => 'Công dụng', 'ingredients' => 'Thành phần', 'rating' => 'Đánh giá',
            'volume' => 'Dung tích', 'stock' => 'Tình trạng' );
        $rows = array();
        foreach ( $labels as $key => $label ) { $rows[ $key ] = array( 'label' => $label, 'values' => array() ); }
        foreach ( $records as $id => $record ) {
            foreach ( array( 'brands', 'skin_types', 'benefits' ) as $key ) {
                if ( ! isset( $record[ $key ] ) || ! is_array( $record[ $key ] ) ) { throw new RuntimeException( 'invalid_criteria' ); }
                $rows[ $key ]['values'][ $id ] = esc_html( $record[ $key ] ? implode( ', ', $record[ $key ] ) : 'Chưa có thông tin' );
            }
            if ( ! isset( $record['price']['currency'], $record['rating']['rating_count'] )
                || ! array_key_exists( 'amount', $record['price'] ) || ! array_key_exists( 'average', $record['rating'] ) ) {
                throw new RuntimeException( 'invalid_criteria' );
            }
            $amount = $record['price']['amount'];
            if ( null !== $amount && ! is_numeric( $amount ) ) { throw new RuntimeException( 'invalid_price' ); }
            $rows['price']['values'][ $id ] = null === $amount ? 'Chưa có thông tin'
                : wc_price( $amount, array( 'currency' => $record['price']['currency'] ) );
            $ingredients = $record['ingredients'] ?? null;
            if ( null !== $ingredients && ! is_string( $ingredients ) ) { throw new RuntimeException( 'invalid_ingredients' ); }
            $rows['ingredients']['values'][ $id ] = null === $ingredients ? 'Chưa có thông tin' : nl2br( esc_html( $ingredients ) );
            $rating = $record['rating'];
            $rows['rating']['values'][ $id ] = null === $rating['average'] ? 'Chưa có đánh giá'
                : esc_html( sprintf( '%s/5 (%d lượt chấm)', $rating['average'], $rating['rating_count'] ) );
            $volume = $products[ $id ]->get_attribute( 'pa_dung-tich' );
            $rows['volume']['values'][ $id ] = $volume ? esc_html( $volume ) : 'Chưa có thông tin';
            $rows['stock']['values'][ $id ] = ( ! $products[ $id ]->is_in_stock() || 'onbackorder' === $products[ $id ]->get_stock_status() )
                ? 'Cho phép đặt trước' : 'Còn hàng';
        }
        return $rows;
    }

    public static function change( $operation, $id, $target = 0 ) {
        if ( ! in_array( $operation, array( 'add', 'replace', 'remove' ), true ) ) {
            return new WP_Error( 'invalid_operation', 'Thao tác không hợp lệ.', array( 'status' => 400 ) );
        }
        $ids = self::selection_ids();
        if ( 'remove' === $operation ) {
            $ids = array_values( array_diff( $ids, array( $id ) ) );
        } else {
            if ( 'replace' === $operation && ! in_array( $id, $ids, true ) ) {
                return new WP_Error( 'selection_changed', 'Danh sách đã thay đổi. Hãy tải lại danh sách.', array( 'status' => 409 ) );
            }
            if ( in_array( $target, $ids, true ) ) {
                return new WP_Error( 'duplicate_product', 'Sản phẩm này đã có trong danh sách so sánh.', array( 'status' => 409 ) );
            }
            if ( ! self::is_available( wc_get_product( $target ) ) ) {
                return new WP_Error( 'unavailable_product', 'Sản phẩm không còn khả dụng. Hãy chọn sản phẩm khác.', array( 'status' => 409 ) );
            }
            if ( 'replace' === $operation ) { $ids[ array_search( $id, $ids, true ) ] = $target; }
            else { $ids[] = $target; }
        }
        $list = YITH_WooCompare_Products_List::instance();
        foreach ( array_unique( $list->get() ) as $old ) {
            if ( ! in_array( $old, $ids, true ) ) { while ( $list->has( $old ) && $list->remove( $old ) ) { /* Remove all duplicates. */ } }
        }
        foreach ( $ids as $new ) {
            if ( self::is_available( wc_get_product( $new ) ) && ! $list->has( $new ) ) { $list->add( $new ); }
        }
        $list->maybe_save();
        // Keep unavailable selections until the visitor explicitly removes/replaces them.
        YITH_WooCompare_Products_List::set_cookie( array_values( $ids ) );
        $_COOKIE[ YITH_WooCompare_Products_List::get_cookie_name() ] = wp_slash( wp_json_encode( array_values( $ids ) ) );
        return true;
    }
}
