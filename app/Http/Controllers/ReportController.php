<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ReportController
{
    public function saveToken(Request $request)
    {
        $request->validate(['token' => 'required|string|min:8']);
        session(['report_token' => trim($request->input('token'))]);
        return redirect()->route('reports.index')->with('success', 'Token đã được lưu trong session trình duyệt.');
    }

    public function clearToken()
    {
        session()->forget('report_token');
        return redirect()->route('reports.index')->with('success', 'Đã xóa token khỏi session.');
    }

    private function api()
    {
        $request = Http::baseUrl(config('services.reporting.url'))->acceptJson()->timeout(8);
        if (session('report_token')) return $request->withToken(session('report_token'));
        if (env('REPORTING_API_TOKEN')) return $request->withToken(env('REPORTING_API_TOKEN'));
        return $request;
    }

    public function index()
    {
        try {
            $orders = $this->api()->get('/reports/orders')->throw()->json();
            $products = $this->api()->get('/reports/products')->throw()->json();
            $orders = is_array($orders) ? $orders : [];
            $products = is_array($products) ? $products : [];
            return view('reports.index', compact('orders', 'products'));
        } catch (\Throwable $e) {
            return view('reports.index', ['orders' => [], 'products' => [], 'apiError' => $e->getMessage()]);
        }
    }

    public function storeOrder(Request $request)
    {
        $data = $request->validate([
            'orderId' => 'required|integer|min:1',
            'items' => 'required|array|min:1',
            'items.*.productId' => 'required|integer|min:1',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unitPrice' => 'required|numeric|min:0',
            'items.*.unitCost' => 'required|numeric|min:0',
            'items.*.stock' => 'nullable|integer|min:0',
        ]);
        $response = $this->api()->post('/reports/orders', $data);
        if ($response->failed()) return back()->withErrors(['api' => $response->json('error', 'Lumen API không chấp nhận dữ liệu.')])->withInput();
        return redirect()->route('reports.index')->with('success', 'Đã tạo báo cáo đơn hàng.');
    }

    public function storeProduct(Request $request)
    {
        return $this->storeOrder($request);
    }

    public function deleteOrder($id)
    {
        $response = $this->api()->delete('/reports/orders/'.$id);
        return back()->with($response->successful() ? 'success' : 'error', $response->json('message', $response->json('error', 'Không thể xóa báo cáo.')));
    }

    public function deleteProduct($id)
    {
        $response = $this->api()->delete('/reports/products/'.$id);
        return back()->with($response->successful() ? 'success' : 'error', $response->json('message', $response->json('error', 'Không thể xóa báo cáo.')));
    }
}
