<?php
defined( 'ABSPATH' ) || exit;

/** Keeps YITH as the only list store; this plugin owns presentation and the minimum rule. */
final class Aurelia_Compare {
    public static function boot() {
        add_action( 'init', array( self::class, 'shortcodes' ), 30 );
        add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ), 100 );
        add_action( 'template_redirect', array( self::class, 'route' ), 1 );
        add_action( 'wp_ajax_aurelia_compare_state', array( self::class, 'ajax_state' ) );
        add_action( 'wp_ajax_nopriv_aurelia_compare_state', array( self::class, 'ajax_state' ) );
        add_action( 'wp_ajax_aurelia_compare_remove', array( self::class, 'ajax_remove' ) );
        add_action( 'wp_ajax_nopriv_aurelia_compare_remove', array( self::class, 'ajax_remove' ) );
        add_action( 'wp_ajax_aurelia_compare_change', array( self::class, 'ajax_change' ) );
        add_action( 'wp_ajax_nopriv_aurelia_compare_change', array( self::class, 'ajax_change' ) );
        add_action( 'wp_ajax_aurelia_compare_search', array( self::class, 'ajax_search' ) );
        add_action( 'wp_ajax_nopriv_aurelia_compare_search', array( self::class, 'ajax_search' ) );
        add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'ingredients_field' ) );
        add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_ingredients' ) );
        add_filter( 'yith_woocompare_view_table_url', array( self::class, 'page_url' ) );
        add_filter( 'yith_woocompare_main_script_localize_array', array( self::class, 'navigation' ) );
        add_filter( 'wc_get_template', array( self::class, 'guard_yith_table' ), 100, 5 );
    }

    public static function available() {
        return function_exists( 'wc_get_product' )
            && class_exists( 'YITH_WooCompare_Products_List' )
            && class_exists( 'YITH_WooCompare_Table' );
    }

    public static function shortcodes() {
        add_shortcode( 'aurelia_compare', array( self::class, 'shortcode' ) );
        // Compatibility with the existing page, without updating its database content.
        // Never replace an implementation supplied by another plugin (e.g. Premium).
        if ( ! shortcode_exists( 'yith_woocompare_table' ) ) {
            add_shortcode( 'yith_woocompare_table', array( self::class, 'shortcode' ) );
        }
    }

    public static function page_url( $unused = '' ) {
        $page = get_page_by_path( 'yith-compare' );
        $url = $page && 'publish' === get_post_status( $page )
            ? get_permalink( $page ) : home_url( '/yith-compare/' );
        return apply_filters( 'aurelia_compare_page_url', $url );
    }

    public static function is_compare_page() {
        if ( is_page( 'yith-compare' ) ) {
            return true;
        }
        $post = get_queried_object();
        return $post instanceof WP_Post && (
            has_shortcode( $post->post_content, 'aurelia_compare' )
            || has_shortcode( $post->post_content, 'yith_woocompare_table' )
        );
    }

    public static function no_cache() {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        nocache_headers();
        do_action( 'litespeed_control_set_nocache', 'AURELIA personal comparison' );
    }

    public static function route() {
        if ( ! self::available() ) {
            return;
        }
        // Replace only the legacy *view* URL; never redirect YITH add/remove requests.
        $action = isset( $_GET['action'] ) && is_string( $_GET['action'] )
            ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
        if ( 'yith-woocompare-view-table' === $action && ! wp_doing_ajax() ) {
            self::no_cache();
            wp_safe_redirect( self::page_url() );
            exit;
        }
        if ( self::is_compare_page() ) {
            self::no_cache();
        }
    }

    public static function assets() {
        if ( ! self::available() && ! self::is_compare_page() ) {
            return;
        }
        $url = plugin_dir_url( AURELIA_COMPARE_FILE );
        wp_enqueue_style( 'aurelia-compare', $url . 'assets/compare.css', array(), AURELIA_COMPARE_VERSION );
        wp_enqueue_script( 'aurelia-compare', $url . 'assets/compare.js', array( 'jquery' ), AURELIA_COMPARE_VERSION, true );
        wp_localize_script( 'aurelia-compare', 'aureliaCompare', array(
            'endpoint' => admin_url( 'admin-ajax.php' ),
            'pageUrl' => self::page_url(),
            'error' => 'Không thể cập nhật so sánh. Hãy thử lại.',
        ) );
    }

    public static function navigation( $args ) {
        $args['is_page'] = true;
        $args['page_url'] = self::page_url();
        $args['auto_open'] = false;
        return $args;
    }

    /** Reject malformed IDs rather than turning negative/decimal input into a product ID. */
    public static function valid_ids( $ids ) {
        $valid = array();
        foreach ( Aurelia_Compare_Service::normalize_ids( $ids ) as $id ) {
            $product = wc_get_product( $id );
            if ( Aurelia_Compare_Service::is_available( $product ) ) { $valid[] = $id; }
        }
        return $valid;
    }

    public static function state() {
        return Aurelia_Compare_Service::state();
    }

    public static function shortcode( $atts = array(), $content = null, $tag = '' ) {
        // Cache-safe shell: never embed a visitor's products or nonce in page HTML.
        // Personalized markup comes exclusively from the no-cache AJAX endpoint.
        return '<section class="aurelia-compare" data-aurelia-compare aria-label="So sánh sản phẩm">'
            . '<h2>So sánh sản phẩm</h2><div class="ac-error" role="alert" hidden></div>'
            . '<p role="status">Đang tải danh sách so sánh…</p>'
            . '<button type="button" data-ac-retry hidden>Tải lại danh sách</button>'
            . '<noscript><p>Cần bật JavaScript để xem danh sách so sánh.</p></noscript></section>';
    }

    public static function render() {
        $state = self::state();
        ob_start();
        include AURELIA_COMPARE_DIR . 'templates/compare.php';
        return ob_get_clean();
    }

    /** Protect remaining YITH popup/AJAX table paths with the same server-side rule. */
    public static function guard_yith_table( $located, $name, $args, $path = '', $default = '' ) {
        if ( 'yith-compare-table.php' !== $name || ! self::available() ) {
            return $located;
        }
        $products = isset( $args['products'] ) ? (array) $args['products'] : array();
        $ids = array();
        foreach ( $products as $product ) {
            if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
                $ids[] = $product->get_id();
            }
        }
        $selection = Aurelia_Compare_Service::selection_ids();
        return count( self::valid_ids( $ids ) ) < 2 || count( self::valid_ids( $selection ) ) !== count( $selection )
            ? AURELIA_COMPARE_DIR . 'templates/yith-minimum.php' : $located;
    }

    public static function ajax_state() {
        self::no_cache();
        if ( ! self::available() ) {
            wp_send_json_error( array( 'message' => 'Cần bật WooCommerce và YITH WooCommerce Compare.' ), 503 );
        }
        wp_send_json_success( array( 'html' => self::render(), 'nonce' => wp_create_nonce( 'aurelia_compare_remove' ) ) );
    }

    public static function ajax_remove() {
        self::ajax_change( 'remove' );
    }

    public static function ajax_change( $forced_operation = null ) {
        self::no_cache();
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_send_json_error( array( 'message' => 'Phương thức không hợp lệ.' ), 405 );
        }
        if ( ! check_ajax_referer( 'aurelia_compare_remove', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => 'Phiên kiểm tra đã hết hạn. Hãy tải lại danh sách rồi thử lại.' ), 403 );
        }
        if ( ! self::available() ) {
            wp_send_json_error( array( 'message' => 'Chức năng so sánh hiện không khả dụng.' ), 503 );
        }
        $operation = 'remove' === $forced_operation ? 'remove'
            : ( isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? $_POST['operation'] : '' );
        $id = self::posted_id( 'product_id' );
        $target = self::posted_id( 'target_id' );
        if ( ! in_array( $operation, array( 'remove', 'add', 'replace' ), true )
            || ( 'add' !== $operation && false === $id ) || ( 'remove' !== $operation && false === $target ) ) {
            wp_send_json_error( array( 'message' => 'Mã sản phẩm không hợp lệ.' ), 400 );
        }
        try {
            $result = Aurelia_Compare_Service::change( $operation, (int) $id, (int) $target );
        } catch ( Throwable $error ) {
            wp_send_json_error( array( 'message' => 'Không thể cập nhật danh sách. Hãy tải lại để kiểm tra kết quả.' ), 503 );
        }
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data()['status'] ?? 400 );
        }
        wp_send_json_success( array( 'html' => self::render(), 'nonce' => wp_create_nonce( 'aurelia_compare_remove' ) ) );
    }

    public static function remove_from_list( int $id ) {
        Aurelia_Compare_Service::change( 'remove', $id );
    }

    private static function posted_id( $key ) {
        return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) && preg_match( '/^[1-9][0-9]*$/D', $_POST[ $key ] )
            ? filter_var( $_POST[ $key ], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
    }

    public static function ajax_search() {
        self::no_cache();
        if ( ! self::available() ) { wp_send_json_error( array( 'message' => 'Chức năng so sánh hiện không khả dụng.' ), 503 ); }
        $query = isset( $_REQUEST['query'] ) && is_string( $_REQUEST['query'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['query'] ) ) : '';
        if ( mb_strlen( $query ) > 80 || ( '' !== $query && mb_strlen( $query ) < 2 ) ) {
            wp_send_json_error( array( 'message' => 'Nhập từ 2 đến 80 ký tự để tìm sản phẩm.' ), 400 );
        }
        $items = array();
        try {
            $selected = Aurelia_Compare_Service::selection_ids();
            $page = 1;
            do {
                $result = wc_get_products( array( 'status' => 'publish', 'limit' => 16, 'page' => $page, 'paginate' => true,
                    'exclude' => $selected, 's' => $query, 'orderby' => 'title', 'order' => 'ASC' ) );
                foreach ( $result->products as $product ) {
                    if ( ! Aurelia_Compare_Service::is_available( $product ) ) { continue; }
                    $price = $product->get_price();
                    $items[] = array( 'id' => $product->get_id(), 'name' => $product->get_name(),
                        'price' => '' === $price ? '' : html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );
                    if ( count( $items ) >= 8 ) { break; }
                }
                $page++;
            } while ( count( $items ) < 8 && $page <= $result->max_num_pages );
        } catch ( Throwable $error ) {
            wp_send_json_error( array( 'message' => 'Không thể tìm sản phẩm lúc này. Hãy thử lại.' ), 503 );
        }
        wp_send_json_success( array( 'items' => $items ) );
    }

    public static function ingredients_field() {
        woocommerce_wp_textarea_input( array( 'id' => 'aurelia_ingredients', 'label' => 'Thành phần (INCI)',
            'description' => 'Nhập thành phần từ nhãn hoặc tài liệu chính thức. Để trống khi chưa có thông tin.', 'desc_tip' => true ) );
    }

    public static function save_ingredients( $product ) {
        if ( ! current_user_can( 'edit_post', $product->get_id() ) || ! isset( $_POST['aurelia_ingredients'], $_POST['woocommerce_meta_nonce'] )
            || ! is_string( $_POST['aurelia_ingredients'] ) || ! is_string( $_POST['woocommerce_meta_nonce'] )
            || ! wp_verify_nonce( wp_unslash( $_POST['woocommerce_meta_nonce'] ), 'woocommerce_save_data' ) ) { return; }
        $product->update_meta_data( 'aurelia_ingredients', sanitize_textarea_field( wp_unslash( $_POST['aurelia_ingredients'] ) ) );
    }
}
