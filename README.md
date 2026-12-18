# AURELIA Compare 0.3.1

Git Updater dùng nhánh `main` từ bản 0.3.1. Bản cũ thiếu `Primary Branch` cần được chọn nhánh `main` hoặc cài bản này thủ công lần đầu.

Plugin trang so sánh riêng theo UC07 / Sequence SD07, dùng chung danh sách YITH WooCommerce Compare miễn phí.

## Chức năng

- `[aurelia_compare]` hiển thị danh sách hiện tại của khách. Nhận alias cũ `[yith_woocompare_table]` khi chưa có plugin khác đăng ký nó, nên dùng được trang Compare cũ mà không đổi nội dung.
- Sáu tiêu chí luôn có: **Thương hiệu, Giá, Loại da, Công dụng, Thành phần, Đánh giá**. Thêm Dung tích và Tình trạng để tham khảo. Các hàng bắt buộc này thuộc đặc tả AURELIA, không phụ thuộc việc bật/tắt trường của bảng YITH gốc.
- Tối thiểu hai ID sản phẩm phân biệt. 0/1 sản phẩm chưa có bảng, có hướng dẫn chọn thêm.
- Có nút thêm, xóa, thay thế; tìm sản phẩm ngay trong trang, hỗ trợ bàn phím/Escape và trả focus về nút mở. Thay thế giữ vị trí cột và kiểm tra mục tiêu trước khi đổi danh sách. Nếu mục tiêu trùng/không khả dụng/danh sách đã thay đổi, trả lỗi và giữ danh sách.
- Nếu **bất kỳ** sản phẩm đã chọn không khả dụng, không hiện bảng dù còn hai sản phẩm khác hợp lệ. Giữ mục không khả dụng để khách chủ động xóa/thay; không tiết lộ tên/ảnh sản phẩm bị ẩn, nháp, bảo vệ mật khẩu hoặc đã xóa.
- Theo quyết định của người dùng: **hết hàng và không cho đặt trước** là không khả dụng; hàng cho đặt trước vẫn được so sánh và ghi rõ tình trạng.
- Lỗi truy xuất dữ liệu có thông báo an toàn và nút thử lại, không hiện bảng thiếu một phần và không đưa lỗi nội bộ ra UI.
- Thiếu thuộc tính/thành phần/giá ghi “Chưa có thông tin”; chưa có lượt chấm ghi “Chưa có đánh giá”. Giá/thành phần bằng `0` được giữ nguyên.
- Bảng và bộ chọn sản phẩm dùng được trên mobile. Dữ liệu riêng chỉ lấy qua AJAX no-store; HTML trang là khung chung, không nhúng danh sách hoặc nonce của khách.
- Không sửa mã YITH, WooCommerce hoặc theme, không tạo bảng DB/cron/trang/tài khoản khi kích hoạt, không ghi lại cấu hình YITH.

## Dữ liệu và bộ đọc

| Tiêu chí | Nguồn |
|---|---|
| Thương hiệu | Taxonomy `product_brand` |
| Giá | Giá hiện tại qua WooCommerce CRUD, định dạng theo tiền tệ WooCommerce |
| Loại da | Taxonomy `pa_loai-da` |
| Công dụng | Taxonomy `pa_cong-dung` |
| Thành phần | Product meta `aurelia_ingredients` |
| Đánh giá | Tổng hợp rating được WooCommerce quản lý, không tự tính lại từ review chưa duyệt |

Plugin ưu tiên `Aurelia_Compare_Product_Reader` của AURELIA Features nếu đang được nạp. Nếu không có, dùng `Aurelia_Compare_Standalone_Reader` riêng được đóng gói cùng plugin. Không định nghĩa trùng tên lớp của AURELIA Features. Bản fallback được dẫn xuất từ bộ đọc local của nhóm và cho kết quả tương đương trong test.

Ô **“Thành phần (INCI)”** nằm trong phần Chung của màn sửa sản phẩm WooCommerce kiểu classic. Lưu qua Woo CRUD, kiểm tra quyền sửa sản phẩm và nonce của editor. Chưa xây adapter cho block product editor hoặc ô thành phần riêng trên từng variation. Không lấy thành phần bằng cách đoán từ mô tả và không tự thêm dữ liệu mỹ phẩm thương mại.

Các taxonomy bắt buộc phải tồn tại. Nếu thiếu taxonomy/bộ đọc trả lỗi, trang báo lỗi truy xuất; cần cấu hình dữ liệu đúng trước khi demo. Không tự tạo taxonomy hoặc sửa catalog khi kích hoạt.

## Danh sách và endpoint

YITH vẫn là kho danh sách duy nhất, theo cookie trình duyệt; không tạo danh sách theo tài khoản, không đồng bộ giữa thiết bị. Khi đọc phải giữ được ID không khả dụng trong cookie để thông báo, vì API danh sách YITH tự lọc chúng. Khi thay đổi, cập nhật qua API YITH và lưu lại cùng cookie đó. ID trùng được xóa hết trong một thao tác.

| Action ở `admin-ajax.php` | Quy tắc |
|---|---|
| `aurelia_compare_state` | Đọc trạng thái/bảng và nonce mới |
| `aurelia_compare_search` | Đọc kết quả tìm theo từ khóa; chỉ trả sản phẩm công khai, khả dụng, chưa chọn; tối đa tám kết quả; quét phân trang để không bỏ sót sau các mục bị loại |
| `aurelia_compare_change` | POST + nonce, thao tác `add` / `replace` / `remove`, ID nguyên dương |
| `aurelia_compare_remove` | Alias xóa của 0.1.x, giữ tương thích |

Nonce dùng action `aurelia_compare_remove` để giữ tương thích 0.1.x; không đổi tên khi mở rộng thao tác. Có cả hook guest và đăng nhập. Mọi mutation được server kiểm tra, không chỉ JavaScript. Không tự lặp lệnh thay đổi khi lỗi mạng/timeout vì chưa biết server đã ghi cookie hay chưa.

Nút xem YITH chuyển sang trang riêng, không tự mở popup. URL view cũ chuyển hướng về trang riêng. Bộ lọc template bảo vệ điều kiện số lượng/tính khả dụng của bảng YITH còn được gọi. Không dùng cùng Premium hoặc bảng sản phẩm cố định khi chưa rà soát lại phạm vi filter.

## Môi trường và giới hạn

- PHP 8.0+, WordPress 7.0+, WooCommerce, YITH WooCommerce Compare miễn phí.
- Đã kiểm thử: WordPress **7.1.4**, WooCommerce **11.1.1**, YITH **3.17.0**, PHP **8.2.12**, MySQL **8.4.0**, Astra và `aurelia-child`.
- Plugin mặc định dùng trang `/yith-compare/`. Không tự tạo trang nếu chưa có. Filter `aurelia_compare_page_url` có thể trỏ sang một trang thật khác có shortcode.
- Bản thử chủ yếu dùng sản phẩm simple. Chưa nghiệm thu đầy đủ UI chọn variation và block product editor.
- Không thêm vào giỏ hàng trực tiếp trong bảng; tên sản phẩm là liên kết tới chi tiết để chọn mua qua WooCommerce.
- Không giới hạn cùng danh mục hoặc tự đặt số lượng tối đa vì đặc tả UC07 chưa có quy tắc đó. Browser vẫn có giới hạn kích thước cookie và cần test lại nếu chọn rất nhiều sản phẩm.
- Cần kiểm thử lại khi đổi phiên bản dependency. Không có bằng chứng cho cache/CDN hosting hoặc hiệu năng ở catalog 500+ sản phẩm và tải đồng thời.

## Cài thử sau này khi được phép

1. Dùng local/staging tương thích; sao lưu môi trường có dữ liệu trước khi triển khai.
2. Bật WooCommerce và YITH miễn phí, sau đó cài `aurelia-compare-0.3.1.zip`.
3. Dùng trang hiện có chứa shortcode cũ hoặc tạo trang có `[aurelia_compare]` tại môi trường được phép. Có thể đổi tên trang thành “So sánh sản phẩm”.
4. Đảm bảo taxonomy/thành phần và dữ liệu demo đầy đủ. Cấu hình nút YITH ở cả danh mục và chi tiết nếu cần.
5. Kiểm tra các nhánh thêm, xóa, thay thế, thiếu 2 sản phẩm và hết hàng, cả guest và đăng nhập. Giữ trang/endpoint so sánh ngoài full-page cache; kiểm tra cache/CDN không trả nhầm dữ liệu giữa khách.

**Rollback:** tắt plugin custom. Danh sách gốc YITH và meta thành phần vẫn giữ; không có bảng DB cần migrate. Trang shortcode cũ trở lại hành vi trước khi có custom.

## Bản 0.3.0

Đọc thêm thuộc tính pa_thanh-phan hoặc Thành phần khi thiếu trường INCI. REST chỉ bật trên local hoặc staging HTTPS có AURELIA_DEMO_API=true và yêu cầu đăng nhập trên staging. Giao diện web dùng AJAX. Không đưa dữ liệu thử vào gói cài đặt.
