# Th6SOA — Reporting và quy trình bán hàng

## Kiến trúc

- Laravel frontend chạy cổng 8000: dashboard thống kê và trang đặt hàng tại /purchase.
- Lumen Reporting API chạy cổng 8001: REST API báo cáo, SQLite riêng tại lumen-reporting/database/reporting.sqlite.
- Product service mặc định cổng 3001; Order service mặc định cổng 3002. URL có thể đổi trong file .env của Laravel.
- API quản lý sản phẩm và đơn hàng không nằm trong workspace này; hãy khởi động các service từ bài trước.

## Cần bật SQLite cho PHP

Máy hiện dùng PHP tại C:\php\php.ini. Bật hai extension sau bằng cách bỏ dấu chấm phẩy ở đầu dòng:

    extension=pdo_sqlite
    extension=sqlite3

Hai DLL đã có trong C:\php\ext. Lưu php.ini rồi mở terminal mới. Kiểm tra bằng php -m và xác nhận thấy pdo_sqlite cùng sqlite3.

## Cài và chạy

Terminal Laravel, tại thư mục gốc:

    composer install
    if (!(Test-Path .env)) { Copy-Item .env.example .env }
    php artisan key:generate
    php artisan serve --host=127.0.0.1 --port=8000

Terminal Lumen:

    cd lumen-reporting
    composer install
    if (!(Test-Path .env)) { Copy-Item .env.example .env }
    php -d extension=pdo_sqlite -d extension=sqlite3 -S 127.0.0.1:8001 -t .\public .\public\router.php

Mở http://127.0.0.1:8000. Dán Bearer token do service xác thực bài 2 cấp vào ô token trên dashboard. Nếu bài 2 có endpoint xác thực, cấu hình AUTH_SERVICE_URL và AUTH_VERIFY_PATH trong lumen-reporting/.env. Nếu dùng JWT HS256, đặt AUTH_JWT_SECRET trùng secret bài 2.

Cấu hình PRODUCTS_API_URL và ORDERS_API_URL trong .env Laravel theo địa chỉ service bài trước. Ví dụ mặc định là http://127.0.0.1:3001 và http://127.0.0.1:3002. Các API nghiệp vụ phải nhận Bearer token từ service bài 2.

## Luồng bài thực hành 6

1. Mở trang /purchase. Laravel gọi GET /products và hiển thị giá, giá nhập, tồn kho.
2. Khách nhập tên, email, chọn sản phẩm và số lượng. Server tải lại catalog và kiểm tra tồn kho.
3. Laravel gọi POST /orders với customer_name/customer_email.
4. Laravel gọi POST /order_items cho từng sản phẩm với order_id/product_id/quantity/unit_price.
5. Laravel gọi PUT /products/{id}, giảm trường tồn kho hiện có (stock, quantity_in_stock, stock_quantity, quantity hoặc inventory).
6. Giả lập thanh toán và vận chuyển hoàn tất bằng PUT /orders/{id} với status=completed.
7. Laravel gửi snapshot sang POST /reports/orders và POST /reports/products. Lumen tính doanh thu, chi phí, lợi nhuận và tồn kho. POST products cập nhật dòng đã có theo order/product để lần gọi thứ hai không nhân đôi báo cáo.
8. Mở trang gốc / để xem báo cáo tổng hợp.

Nếu catalog API dùng tên trường khác, chỉnh mapping trong PurchaseController. Catalog cần trả id/product_id, name/product_name, price/selling_price, cost/import_price và một trường tồn kho được liệt kê ở trên. Order service cần trả id/order_id sau POST /orders.

Các service là những tiến trình riêng nên không có transaction phân tán. Nếu API upstream lỗi sau khi đã tạo đơn, giao diện báo bước bị dừng và mã đơn đã tạo để bạn kiểm tra trước khi gửi lại.

## API báo cáo

| Method | Endpoint | Mô tả |
|---|---|---|
| GET | /reports/orders | Danh sách báo cáo đơn hàng |
| GET | /reports/orders/{id} | Chi tiết báo cáo đơn hàng và sản phẩm |
| POST | /reports/orders | Tạo snapshot báo cáo đơn |
| DELETE | /reports/orders/{id} | Xóa báo cáo đơn và chi tiết |
| GET | /reports/products | Tổng hợp lượng bán, tồn kho, doanh thu, chi phí, lợi nhuận |
| GET | /reports/products/{id} | Tổng hợp của một sản phẩm |
| POST | /reports/products | Tạo hoặc cập nhật chi tiết sản phẩm theo đơn |
| DELETE | /reports/products/{id} | Xóa các dòng báo cáo của sản phẩm |

Các endpoint /reports yêu cầu Bearer token. GET /health không yêu cầu token.
