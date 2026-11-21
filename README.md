# Reporting Dashboard - Laravel + Lumen

Workspace gồm Laravel ở thư mục gốc làm giao diện dashboard tiếng Việt, và Lumen trong lumen-reporting làm REST API trên cổng 8001. Lumen lưu dữ liệu bằng SQLite riêng tại lumen-reporting/database/reporting.sqlite.

## Cài đặt và chạy

Yêu cầu PHP 8.2+, Composer và PHP extensions pdo_sqlite, sqlite3, curl, mbstring, openssl, fileinfo, tokenizer, xml. Frontend dùng Laravel 11, reporting API dùng Lumen 10.

    composer install
    Copy-Item .env.example .env
    php artisan key:generate
    php artisan serve --host=127.0.0.1 --port=8000

Mở http://127.0.0.1:8000 và nhập Bearer token từ service xác thực bài 2 ở đầu trang. Mở terminal thứ hai:

    Set-Location lumen-reporting
    composer install
    Copy-Item .env.example .env
    php -S 127.0.0.1:8001 -t public public/router.php

Lumen tự tạo SQLite database và hai bảng khi gọi API lần đầu. Trong lumen-reporting/.env, cấu hình AUTH_SERVICE_URL và AUTH_VERIFY_PATH để gọi endpoint xác thực bài 2; hoặc dùng AUTH_JWT_SECRET trùng secret ký JWT. Thay secret mẫu trước khi chạy.

Laravel gọi Lumen theo REPORTING_API_URL trong .env. GET /health không yêu cầu token; các endpoint /reports/* yêu cầu Bearer token hợp lệ.

## API

| Method | Endpoint | Mô tả |
|---|---|---|
| GET | /reports/products | Tổng hợp lượng bán, doanh thu, chi phí, lợi nhuận, tồn kho theo sản phẩm |
| GET | /reports/products/:id | Chi tiết tổng hợp theo product_id |
| POST | /reports/products | Tạo báo cáo đơn và các dòng sản phẩm |
| DELETE | /reports/products/:id | Xóa các dòng báo cáo của sản phẩm |
| GET | /reports/orders | Danh sách báo cáo đơn hàng |
| GET | /reports/orders/:id | Chi tiết theo orders_reports.id, kèm sản phẩm |
| POST | /reports/orders | Tạo báo cáo đơn và các dòng sản phẩm |
| DELETE | /reports/orders/:id | Xóa báo cáo đơn hàng cùng các dòng sản phẩm liên quan |

POST nhận snapshot từ dịch vụ quản lý đơn hàng/sản phẩm:

POST cũng nhận riêng orderId để Lumen tự gọi GET /orders/{id} và GET /products/{id} cho từng dòng hàng. Cấu hình ORDER_SERVICE_URL và PRODUCTS_SERVICE_URL trong lumen-reporting/.env; Lumen chuyển tiếp Bearer token đến các service quản lý. Service đơn hàng cần trả về items/order_items/products, service sản phẩm cần trả về giá bán, giá nhập và tồn kho.

    {
      "orderId": 12,
      "items": [
        { "productId": 7, "quantity": 2, "unitPrice": 150000, "unitCost": 90000, "stock": 18 }
      ]
    }

Doanh thu = quantity × unitPrice; chi phí = quantity × unitCost; lợi nhuận = doanh thu − chi phí. stock lưu tồn kho tại thời điểm lập báo cáo. Mỗi orderId chỉ có một báo cáo, gửi trùng trả HTTP 409. Giao dịch tạo báo cáo đơn và dòng chi tiết là atomic; xóa báo cáo đơn sẽ xóa chi tiết liên quan.

## Dữ liệu

Giao diện lưu token trong session Laravel, không ghi vào mã nguồn. Lumen kiểm token qua service bài 2 nếu AUTH_SERVICE_URL được cấu hình, hoặc xác thực JWT HS256 bằng shared secret. Dữ liệu báo cáo lưu snapshot riêng và không cần gọi lại các service nghiệp vụ khi truy vấn.
