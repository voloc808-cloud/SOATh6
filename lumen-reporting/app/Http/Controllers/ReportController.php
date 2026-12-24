<?php
namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

class ReportController
{
    private function tables()
    {
        $path = env('DB_DATABASE', './database/reporting.sqlite');
        if ($path !== ':memory:') {
            $absolute = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1;
            if (!$absolute) $path = base_path($path);
            $dir = dirname($path);
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('Cannot create SQLite directory: '.$dir);
            }
            $resolvedDir = realpath($dir);
            if ($resolvedDir !== false) $path = $resolvedDir.DIRECTORY_SEPARATOR.basename($path);
            if (!file_exists($path) && !touch($path)) throw new \RuntimeException('Cannot create SQLite database file: '.$path);
            config(['database.connections.sqlite.database' => $path]);
            DB::purge('sqlite');
        }
        if (!Schema::hasTable('orders_reports')) Schema::create('orders_reports', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('order_id')->unique();
            $table->decimal('total_revenue', 12, 2);
            $table->decimal('total_cost', 12, 2);
            $table->decimal('total_profit', 12, 2);
            $table->timestamps();
        });
        if (!Schema::hasTable('product_reports')) Schema::create('product_reports', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('order_report_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('total_sold');
            $table->decimal('revenue', 12, 2);
            $table->decimal('cost', 12, 2);
            $table->decimal('profit', 12, 2);
            $table->unsignedInteger('inventory_stock')->nullable();
            $table->timestamps();
            $table->foreign('order_report_id')->references('id')->on('orders_reports')->onDelete('cascade');
            $table->index('product_id');
        });
    }

    private function positive($value, $name)
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value < 1) abort(422, $name.' must be a positive integer');
        return (int)$value;
    }

    private function amount($value, $name, $zero = true)
    {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < ($zero ? 0 : 1)) abort(422, $name.' has an invalid value');
        return round((float)$value, 2);
    }

    private function serviceJson($base, $path)
    {
        if (!$base) abort(503, 'Configure ORDER_SERVICE_URL and PRODUCTS_SERVICE_URL, or send order items directly');
        $headers = ['Accept: application/json'];
        $token = request()->bearerToken();
        if ($token) $headers[] = 'Authorization: Bearer '.$token;
        $curl = curl_init(rtrim($base, '/').'/'.ltrim($path, '/'));
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 7, CURLOPT_HTTPHEADER => $headers]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($body === false || $status < 200 || $status >= 300) abort(502, 'Management service request failed: '.($error ?: $status));
        $json = json_decode($body, true);
        if (!is_array($json)) abort(502, 'Management service returned invalid JSON');
        return $json['data'] ?? $json['order'] ?? $json['product'] ?? $json;
    }

    private function loadOrderSnapshot($body)
    {
        if (!empty($body['items']) && is_array($body['items'])) return $body;
        $orderId = $this->positive($body['orderId'] ?? $body['order_id'] ?? null, 'orderId');
        $order = $this->serviceJson(env('ORDER_SERVICE_URL'), '/orders/'.$orderId);
        $lines = $order['items'] ?? $order['order_items'] ?? $order['products'] ?? null;
        if (!is_array($lines) || !$lines) abort(422, 'Order service response must contain an items array');
        $items = [];
        foreach ($lines as $line) {
            $productId = $this->positive($line['productId'] ?? $line['product_id'] ?? $line['id'] ?? null, 'productId');
            $product = $this->serviceJson(env('PRODUCTS_SERVICE_URL'), '/products/'.$productId);
            $items[] = [
                'productId' => $productId,
                'quantity' => $line['quantity'] ?? $line['amount'] ?? null,
                'unitPrice' => $line['unitPrice'] ?? $line['unit_price'] ?? $line['price'] ?? $product['price'] ?? null,
                'unitCost' => $line['unitCost'] ?? $line['unit_cost'] ?? $line['cost'] ?? $product['cost'] ?? $product['import_price'] ?? null,
                'stock' => $product['stock'] ?? $product['quantity_in_stock'] ?? $product['inventory'] ?? null,
            ];
        }
        return ['orderId' => $orderId, 'items' => $items];
    }

    public function health()
    {
        $this->tables();
        return response()->json(['status' => 'ok', 'service' => 'reporting', 'database' => 'sqlite']);
    }

    public function products()
    {
        $this->tables();
        return response()->json(DB::table('product_reports')->select('product_id')
            ->selectRaw('SUM(total_sold) AS total_sold, ROUND(SUM(revenue),2) AS revenue, ROUND(SUM(cost),2) AS cost, ROUND(SUM(profit),2) AS profit, (SELECT p2.inventory_stock FROM product_reports p2 WHERE p2.product_id = product_reports.product_id AND p2.inventory_stock IS NOT NULL ORDER BY p2.id DESC LIMIT 1) AS inventory_stock')
            ->groupBy('product_id')->orderBy('product_id')->get());
    }

    public function product($id)
    {
        $this->tables();
        $result = DB::table('product_reports')->where('product_id', $id)->select('product_id')
            ->selectRaw('SUM(total_sold) AS total_sold, ROUND(SUM(revenue),2) AS revenue, ROUND(SUM(cost),2) AS cost, ROUND(SUM(profit),2) AS profit, (SELECT p2.inventory_stock FROM product_reports p2 WHERE p2.product_id = product_reports.product_id AND p2.inventory_stock IS NOT NULL ORDER BY p2.id DESC LIMIT 1) AS inventory_stock')
            ->groupBy('product_id')->first();
        return $result ? response()->json($result) : response()->json(['error' => 'Product report not found'], 404);
    }

    public function orders()
    {
        $this->tables();
        return response()->json(DB::table('orders_reports')->orderByDesc('id')->get());
    }

    public function order($id)
    {
        $this->tables();
        $order = DB::table('orders_reports')->where('id', $id)->first();
        if (!$order) return response()->json(['error' => 'Order report not found'], 404);
        $order->products = DB::table('product_reports')->where('order_report_id', $id)->get();
        return response()->json($order);
    }

    public function create()
    {
        $this->tables();
        $body = $this->loadOrderSnapshot(request()->json()->all());
        $orderId = $this->positive($body['orderId'] ?? $body['order_id'] ?? null, 'orderId');
        if (empty($body['items']) || !is_array($body['items'])) abort(422, 'items must be a non-empty array');
        if (DB::table('orders_reports')->where('order_id', $orderId)->exists()) return response()->json(['error' => 'A report already exists for this orderId'], 409);
        $result = DB::transaction(function () use ($body, $orderId) {
            $items = [];
            foreach ($body['items'] as $item) {
                $productId = $this->positive($item['productId'] ?? $item['product_id'] ?? null, 'productId');
                $quantity = $this->positive($item['quantity'] ?? $item['total_sold'] ?? null, 'quantity');
                $price = $this->amount($item['unitPrice'] ?? $item['unit_price'] ?? $item['price'] ?? null, 'unitPrice');
                $unitCost = $this->amount($item['unitCost'] ?? $item['unit_cost'] ?? $item['cost'] ?? null, 'unitCost');
                $stock = $item['stock'] ?? $item['inventory_stock'] ?? null;
                if ($stock !== null && (filter_var($stock, FILTER_VALIDATE_INT) === false || (int)$stock < 0)) abort(422, 'stock must be a non-negative integer');
                $revenue = round($price * $quantity, 2);
                $cost = round($unitCost * $quantity, 2);
                $items[] = ['product_id' => $productId, 'total_sold' => $quantity, 'revenue' => $revenue, 'cost' => $cost,
                    'profit' => round($revenue - $cost, 2), 'inventory_stock' => $stock === null ? null : (int)$stock];
            }
            $revenue = round(array_sum(array_column($items, 'revenue')), 2);
            $cost = round(array_sum(array_column($items, 'cost')), 2);
            $id = DB::table('orders_reports')->insertGetId(['order_id' => $orderId, 'total_revenue' => $revenue,
                'total_cost' => $cost, 'total_profit' => round($revenue - $cost, 2), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($items as $item) DB::table('product_reports')->insert($item + ['order_report_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $order = DB::table('orders_reports')->where('id', $id)->first();
            $order->products = DB::table('product_reports')->where('order_report_id', $id)->get();
            return $order;
        });
        return response()->json($result, 201);
    }

    public function createProducts()
    {
        $this->tables();
        $body = $this->loadOrderSnapshot(request()->json()->all());
        $orderId = $this->positive($body['orderId'] ?? $body['order_id'] ?? null, 'orderId');
        if (empty($body['items']) || !is_array($body['items'])) abort(422, 'items must be a non-empty array');
        $orderReport = DB::table('orders_reports')->where('order_id', $orderId)->first();
        if (!$orderReport) return $this->create();

        $result = DB::transaction(function () use ($body, $orderId, $orderReport) {
            foreach ($body['items'] as $item) {
                $productId = $this->positive($item['productId'] ?? $item['product_id'] ?? null, 'productId');
                $quantity = $this->positive($item['quantity'] ?? $item['total_sold'] ?? null, 'quantity');
                if (isset($item['revenue'])) {
                    $revenue = $this->amount($item['revenue'], 'revenue');
                } else {
                    $price = $this->amount($item['unitPrice'] ?? $item['unit_price'] ?? $item['price'] ?? null, 'unitPrice');
                    $revenue = round($price * $quantity, 2);
                }
                if (isset($item['cost'])) {
                    $cost = $this->amount($item['cost'], 'cost');
                } else {
                    $unitCost = $this->amount($item['unitCost'] ?? $item['unit_cost'] ?? null, 'unitCost');
                    $cost = round($unitCost * $quantity, 2);
                }
                $stock = $item['stock'] ?? $item['inventory_stock'] ?? null;
                if ($stock !== null && (filter_var($stock, FILTER_VALIDATE_INT) === false || (int)$stock < 0)) abort(422, 'stock must be a non-negative integer');
                $values = [
                    'total_sold' => $quantity, 'revenue' => $revenue, 'cost' => $cost,
                    'profit' => round($revenue - $cost, 2),
                    'inventory_stock' => $stock === null ? null : (int)$stock,
                    'updated_at' => now(),
                ];
                $existing = DB::table('product_reports')->where('order_report_id', $orderReport->id)->where('product_id', $productId)->first();
                if ($existing) {
                    DB::table('product_reports')->where('id', $existing->id)->update($values);
                } else {
                    DB::table('product_reports')->insert($values + [
                        'order_report_id' => $orderReport->id, 'product_id' => $productId, 'created_at' => now(),
                    ]);
                }
            }
            $totals = DB::table('product_reports')->where('order_report_id', $orderReport->id)
                ->selectRaw('COALESCE(SUM(revenue),0) AS revenue, COALESCE(SUM(cost),0) AS cost')->first();
            DB::table('orders_reports')->where('id', $orderReport->id)->update([
                'total_revenue' => round((float)$totals->revenue, 2),
                'total_cost' => round((float)$totals->cost, 2),
                'total_profit' => round((float)$totals->revenue - (float)$totals->cost, 2),
                'updated_at' => now(),
            ]);
            $order = DB::table('orders_reports')->where('id', $orderReport->id)->first();
            $order->products = DB::table('product_reports')->where('order_report_id', $orderReport->id)->get();
            return $order;
        });
        return response()->json($result, 200);
    }

    public function deleteOrder($id)
    {
        $this->tables();
        $deleted = DB::table('orders_reports')->where('id', $id)->delete();
        return $deleted ? response()->json(['message' => 'Order report deleted']) : response()->json(['error' => 'Order report not found'], 404);
    }

    public function deleteProduct($id)
    {
        $this->tables();
        $deleted = DB::table('product_reports')->where('product_id', $id)->delete();
        return $deleted ? response()->json(['message' => 'Product reports deleted']) : response()->json(['error' => 'Product reports not found'], 404);
    }
}
