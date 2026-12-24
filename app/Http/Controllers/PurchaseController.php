<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class PurchaseController
{
    private function client(string $service)
    {
        $url = config('services.'.$service.'.url');
        if (!$url) throw new RuntimeException(strtoupper($service).'_API_URL chưa được cấu hình trong .env.');
        $client = Http::baseUrl(rtrim($url, '/'))->acceptJson()->timeout(12);
        $token = session('report_token') ?: env('REPORTING_API_TOKEN');
        return $token ? $client->withToken($token) : $client;
    }

    private function unwrap(array $payload): array
    {
        foreach (['data', 'product', 'order'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) return $payload[$key];
        }
        return $payload;
    }

    private function first(array $row, array $keys, $default = null)
    {
        foreach ($keys as $key) if (array_key_exists($key, $row) && $row[$key] !== null) return $row[$key];
        return $default;
    }

    private function catalog(): array
    {
        $payload = $this->client('products')->get('/products')->throw()->json();
        if (!is_array($payload)) throw new RuntimeException('API sản phẩm trả dữ liệu không hợp lệ.');
        $rows = $payload['data'] ?? $payload['products'] ?? $payload;
        if (!is_array($rows)) throw new RuntimeException('API sản phẩm cần trả về một danh sách sản phẩm.');
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $id = $this->first($row, ['id', 'product_id']);
            if (!is_numeric($id)) continue;
            $stockField = null;
            foreach (['stock', 'quantity_in_stock', 'stock_quantity', 'quantity', 'inventory'] as $field) {
                if (array_key_exists($field, $row) && is_numeric($row[$field])) { $stockField = $field; break; }
            }
            $result[] = [
                'id' => (int)$id,
                'name' => (string)$this->first($row, ['name', 'product_name', 'title'], 'Sản phẩm #'.$id),
                'price' => (float)$this->first($row, ['price', 'selling_price', 'unit_price'], 0),
                'cost' => $this->first($row, ['cost', 'cost_price', 'import_price', 'original_price']),
                'stock' => $stockField ? (int)$row[$stockField] : null,
                'stock_field' => $stockField ?: env('PRODUCT_STOCK_FIELD', 'stock'),
            ];
        }
        return $result;
    }

    public function index()
    {
        try {
            return view('purchase.index', ['products' => $this->catalog(), 'apiError' => null]);
        } catch (Throwable $e) {
            return view('purchase.index', ['products' => [], 'apiError' => $e->getMessage()]);
        }
    }

    public function checkout(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'required|string|max:150',
            'customer_email' => 'required|email|max:190',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|min:1',
            'items.*.quantity' => 'required|integer|min:1',
        ]);
        $orderId = null;
        $step = 'đọc thông tin sản phẩm';
        try {
            $catalog = collect($this->catalog())->keyBy('id');
            $quantities = [];
            foreach ($data['items'] as $line) {
                $productId = (int)$line['product_id'];
                $quantities[$productId] = ($quantities[$productId] ?? 0) + (int)$line['quantity'];
            }
            $items = [];
            foreach ($quantities as $productId => $quantity) {
                $product = $catalog->get($productId);
                if (!$product) throw new RuntimeException('Không tìm thấy sản phẩm #'.$productId.'. Tải lại danh sách rồi thử lại.');
                if ($product['stock'] === null) throw new RuntimeException('API sản phẩm chưa trả trường tồn kho cho '.$product['name'].'.');
                if ($product['stock'] !== null && $quantity > $product['stock']) {
                    throw new RuntimeException('Sản phẩm '.$product['name'].' chỉ còn '.$product['stock'].' sản phẩm.');
                }
                if (!is_numeric($product['price'])) throw new RuntimeException('Sản phẩm '.$product['name'].' chưa có giá bán hợp lệ.');
                if (!is_numeric($product['cost'])) throw new RuntimeException('Sản phẩm '.$product['name'].' chưa có trường giá nhập (cost/import_price) để tính báo cáo.');
                $items[] = [
                    'product_id' => (int)$productId,
                    'quantity' => $quantity,
                    'unit_price' => round((float)$product['price'], 2),
                    'unit_cost' => round((float)$product['cost'], 2),
                    'stock' => $product['stock'],
                    'stock_field' => $product['stock_field'],
                ];
            }

            $step = 'tạo đơn hàng';
            $orderResponse = $this->client('orders')->post('/orders', [
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
            ])->throw();
            $orderPayload = $this->unwrap((array)$orderResponse->json());
            $orderId = $this->first($orderPayload, ['id', 'order_id']);
            if (!is_numeric($orderId)) throw new RuntimeException('API đơn hàng đã phản hồi nhưng không có id/order_id.');
            $orderId = (int)$orderId;

            $step = 'thêm sản phẩm vào đơn hàng';
            foreach ($items as $item) {
                $this->client('orders')->post('/order_items', [
                    'order_id' => $orderId,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ])->throw();
            }

            $step = 'cập nhật tồn kho';
            foreach ($items as $item) {
                $newStock = $item['stock'] - $item['quantity'];
                $this->client('products')->put('/products/'.$item['product_id'], [
                    $item['stock_field'] => $newStock,
                ])->throw();
                $item['stock'] = $newStock;
            }

            $step = 'cập nhật trạng thái hoàn tất';
            $this->client('orders')->put('/orders/'.$orderId, ['status' => 'completed'])->throw();

            $reportItems = array_map(fn ($item) => [
                'productId' => $item['product_id'],
                'quantity' => $item['quantity'],
                'unitPrice' => $item['unit_price'],
                'unitCost' => $item['unit_cost'],
                'stock' => $item['stock'],
            ], $items);
            $reportBody = ['orderId' => $orderId, 'items' => $reportItems];

            $step = 'tạo báo cáo đơn hàng';
            $this->client('reporting')->post('/reports/orders', $reportBody)->throw();
            $step = 'tạo báo cáo sản phẩm';
            $this->client('reporting')->post('/reports/products', $reportBody)->throw();

            return redirect()->route('purchase.index')->with('success', 'Đặt hàng thành công. Đơn #'.$orderId.' đã hoàn tất và được ghi vào báo cáo.');
        } catch (Throwable $e) {
            $prefix = $orderId ? 'Đơn #'.$orderId.' đã được tạo; quy trình dừng tại bước '.$step.'. ' : 'Không thể hoàn tất quy trình tại bước '.$step.'. ';
            return back()->with('error', $prefix.$e->getMessage())->withInput();
        }
    }
}
