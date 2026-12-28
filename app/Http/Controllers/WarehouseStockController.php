<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\WarehouseStock;
use App\Models\Warehouse;
use App\Models\Product;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\Brand;
use App\Services\Stock\PostClosingStockAdjustmentService;
use Illuminate\Support\Facades\DB;

class WarehouseStockController extends Controller
{
    private const UNIT_GROUPS = [
        'Piece' => ['Piece', 'Pieces', 'pisces'],
        'Meter' => ['Meter'],
        'Yard'  => ['Yard', 'Yards'],
    ];

    private function normalizeUnit(?string $unit): ?string
    {
        $unit = strtolower(trim($unit ?? ''));

        if (in_array($unit, ['piece', 'pieces', 'pisces'], true)) {
            return 'piece';
        }

        if ($unit === 'meter') {
            return 'meter';
        }

        if (in_array($unit, ['yard', 'yards'], true)) {
            return 'yard';
        }

        return null;
    }

    private function isStockAdmin(): bool
    {
        $user = auth()->user();

        if (!$user) {
            return false;
        }

        return $user->id === 1 || $user->hasRole('Admin');
    }

    private function applyUnitFilter($query, ?string $unit): void
    {
        if (!$unit || !isset(self::UNIT_GROUPS[$unit])) {
            return;
        }

        $query->whereIn('products.unit_id', self::UNIT_GROUPS[$unit]);
    }

    private function resolveClosingEndDate(Request $request): string
    {
        return $request->closing_end_date ?: config('stock.yearly_closing_date', date('Y-m-d'));
    }

    private function calculatePostClosingAdjustments(string $closingDate): array
    {
        return app(PostClosingStockAdjustmentService::class)->calculate($closingDate);
    }

    private function applyClosingAdjustments($stocks, array $adjustments, $warehouseFilter = null)
    {
        $shopIn = $adjustments['shopIn'];
        $shopOut = $adjustments['shopOut'];
        $whIn = $adjustments['whIn'];
        $whOut = $adjustments['whOut'];

        return $stocks->map(function ($stock) use ($shopIn, $shopOut, $whIn, $whOut, $warehouseFilter) {
            $productId = (int) $stock->id;

            $stock->shop_stock = max(
                0,
                (float) $stock->shop_stock
                    - ($shopIn[$productId] ?? 0)
                    + ($shopOut[$productId] ?? 0)
            );

            if ($warehouseFilter && is_numeric($warehouseFilter)) {
                $warehouseId = (int) $warehouseFilter;
                $stock->warehouse_stock = max(
                    0,
                    (float) $stock->warehouse_stock
                        - ($whIn[$productId][$warehouseId] ?? 0)
                        + ($whOut[$productId][$warehouseId] ?? 0)
                );
            } else {
                $totalWhIn = 0;
                $totalWhOut = 0;
                if (isset($whIn[$productId])) {
                    $totalWhIn = array_sum($whIn[$productId]);
                }
                if (isset($whOut[$productId])) {
                    $totalWhOut = array_sum($whOut[$productId]);
                }

                $stock->warehouse_stock = max(
                    0,
                    (float) $stock->warehouse_stock - $totalWhIn + $totalWhOut
                );
            }

            return $stock;
        });
    }

    private function buildStockQuery(Request $request, bool $applyUnitFilter = true)
    {
        $type          = $request->stock_type ?? 'all';
        $startDate     = $request->start_date;
        $endDate       = $request->end_date;
        $search        = $request->search;
        $categoryId    = $request->category_id;
        $subCategoryId = $request->subcategory_id;
        $brandIds      = array_filter((array) $request->brand_id);
        $unit          = $request->unit;
        $closingEndDate = $this->resolveClosingEndDate($request);

        $query = DB::table('products')
            ->leftJoin('brands', 'products.brand_id', '=', 'brands.id')
            ->select(
                'products.id',
                'products.item_name',
                'products.item_code',
                'products.barcode_path',
                'products.unit_id',
                'products.wholesale_price',
                'products.created_at',
                'brands.name as brand_name'
            );

        if ($this->isStockAdmin()) {
            $purchaseAgg = DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->selectRaw('pi.product_id, SUM(pi.price * pi.qty) as total_val, SUM(pi.qty) as total_qty')
                ->where('pi.price', '>', 0)
                ->where('pi.qty', '>', 0)
                ->whereNull('p.deleted_at')
                ->where('p.purchase_date', '<=', $closingEndDate)
                ->groupBy('pi.product_id');

            $inwardAgg = DB::table('inward_gatepass_items as igi')
                ->join('inward_gatepasses as ig', 'ig.id', '=', 'igi.inward_gatepass_id')
                ->selectRaw('igi.product_id, SUM(igi.price * igi.qty) as total_val, SUM(igi.qty) as total_qty')
                ->where('igi.price', '>', 0)
                ->where('igi.qty', '>', 0)
                ->where('ig.status', 'linked')
                ->where('ig.bill_status', 'billed')
                ->where('ig.gatepass_date', '<=', $closingEndDate)
                ->groupBy('igi.product_id');

            $query->leftJoinSub($purchaseAgg, 'p_agg', 'p_agg.product_id', '=', 'products.id')
                ->leftJoinSub($inwardAgg, 'ig_agg', 'ig_agg.product_id', '=', 'products.id');

            $query->selectRaw("
                COALESCE(
                    NULLIF(
                        (COALESCE(p_agg.total_val, 0) + COALESCE(ig_agg.total_val, 0))
                        / NULLIF((COALESCE(p_agg.total_qty, 0) + COALESCE(ig_agg.total_qty, 0)), 0),
                        0
                    ),
                    NULLIF(CAST(products.wholesale_price AS DECIMAL(12,2)), 0),
                    0
                ) AS cost_price
            ");

            $query->selectRaw("
                CASE
                    WHEN COALESCE(p_agg.total_qty, 0) > 0 OR COALESCE(ig_agg.total_qty, 0) > 0 THEN 'Avg Purchase'
                    WHEN NULLIF(CAST(products.wholesale_price AS DECIMAL(12,2)), 0) IS NOT NULL THEN 'Wholesale'
                    ELSE 'N/A'
                END AS price_source
            ");
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('products.item_name', 'like', "%{$search}%")
                  ->orWhere('products.item_code', 'like', "%{$search}%")
                  ->orWhere('products.barcode_path', 'like', "%{$search}%");
            });
        }

        if ($categoryId) {
            $query->where('products.category_id', $categoryId);
        }

        if ($subCategoryId) {
            $query->where('products.sub_category_id', $subCategoryId);
        }

        if (!empty($brandIds)) {
            $query->whereIn('products.brand_id', $brandIds);
        }

        if ($applyUnitFilter) {
            $this->applyUnitFilter($query, $unit);
        }

        if ($startDate && $endDate) {
            $query->whereBetween('products.created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        }

        if ($type === 'warehouse' || is_numeric($type)) {
            $query->selectRaw('0 as shop_stock');
        } else {
            $shopAgg = DB::table('stocks')
                ->where('branch_id', 1)
                ->selectRaw('product_id, COALESCE(SUM(qty), 0) as shop_qty')
                ->groupBy('product_id');
            $query->leftJoinSub($shopAgg, 's_agg', 's_agg.product_id', '=', 'products.id')
                ->selectRaw('COALESCE(s_agg.shop_qty, 0) as shop_stock');
        }

        if ($type === 'shop') {
            $query->selectRaw('0 as warehouse_stock, NULL as warehouse_name');
        } else {
            $whAgg = DB::table('warehouse_stocks')
                ->leftJoin('warehouses', 'warehouse_stocks.warehouse_id', '=', 'warehouses.id')
                ->selectRaw('warehouse_stocks.product_id, COALESCE(SUM(warehouse_stocks.quantity), 0) as wh_qty, MIN(warehouses.warehouse_name) as warehouse_name')
                ->groupBy('warehouse_stocks.product_id');

            if (is_numeric($type)) {
                $whAgg->where('warehouse_stocks.warehouse_id', $type);
            }

            $query->leftJoinSub($whAgg, 'wh_agg', 'wh_agg.product_id', '=', 'products.id')
                ->selectRaw('COALESCE(wh_agg.wh_qty, 0) as warehouse_stock, wh_agg.warehouse_name as warehouse_name');
        }

        if ($type === 'shop') {
            $query->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('stocks')->whereColumn('product_id', 'products.id');
            });
        } elseif ($type === 'warehouse') {
            $query->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('warehouse_stocks')->whereColumn('product_id', 'products.id');
            });
        } elseif (is_numeric($type)) {
            $query->whereExists(function ($q) use ($type) {
                $q->select(DB::raw(1))->from('warehouse_stocks')
                  ->whereColumn('product_id', 'products.id')
                  ->where('warehouse_id', $type);
            });
        }

        return $query;
    }

    private function getAdjustedStocks(Request $request)
    {
        $closingEndDate = $this->resolveClosingEndDate($request);
        $adjustments = $this->calculatePostClosingAdjustments($closingEndDate);
        $type = $request->stock_type ?? 'all';
        $warehouseFilter = is_numeric($type) ? $type : null;
        $stocks = $this->buildStockQuery($request)->orderBy('products.id', 'desc')->get();

        return $this->applyClosingAdjustments($stocks, $adjustments, $warehouseFilter);
    }

    private function calculateStockTotals($stocks): array
    {
        $totals = [
            'piece'                 => 0,
            'meter'                 => 0,
            'yard'                  => 0,
            'piece_value'           => 0,
            'meter_value'           => 0,
            'yard_value'            => 0,
            'total_shop'            => 0,
            'total_warehouse'       => 0,
            'total_stock'           => 0,
            'total_shop_value'      => 0,
            'total_warehouse_value' => 0,
            'total_stock_value'     => 0,
        ];

        foreach ($stocks as $row) {
            $costPrice = (float) ($row->cost_price ?? 0);
            $shop = (float) $row->shop_stock;
            $wh = (float) $row->warehouse_stock;
            $totalQty = $shop + $wh;

            $totals['total_shop'] += $shop;
            $totals['total_warehouse'] += $wh;
            $totals['total_stock'] += $totalQty;
            $totals['total_shop_value'] += $shop * $costPrice;
            $totals['total_warehouse_value'] += $wh * $costPrice;
            $totals['total_stock_value'] += $totalQty * $costPrice;

            $normalized = $this->normalizeUnit($row->unit_id);
            if ($normalized) {
                $totals[$normalized] += $totalQty;
                $totals[$normalized . '_value'] += $totalQty * $costPrice;
            }
        }

        return $totals;
    }

    public function exportAll(Request $request)
    {
        $isAdmin = $this->isStockAdmin();
        $stocks = $this->getAdjustedStocks($request);

        $data = [];
        foreach ($stocks as $stock) {
            $remarks = '';
            if ($stock->warehouse_stock == 0 && $stock->shop_stock > 0) {
                $remarks = 'Shop Only';
            } elseif ($stock->warehouse_stock > 0 && $stock->shop_stock == 0) {
                $remarks = 'Warehouse Only';
            }

            $dateStr = \Carbon\Carbon::parse($stock->created_at)->format('d M Y');
            $location = $stock->warehouse_name ?? '— Shop —';

            if ($isAdmin) {
                $costPrice = (float) ($stock->cost_price ?? 0);
                $totalQty = (float) $stock->shop_stock + (float) $stock->warehouse_stock;
                $stockValue = $totalQty * $costPrice;

                $data[] = [
                    $dateStr,
                    $location,
                    $stock->item_name,
                    $stock->barcode_path,
                    $stock->unit_id,
                    $stock->brand_name ?? 'N/A',
                    $costPrice,
                    $stock->price_source ?? 'N/A',
                    (float) $stock->shop_stock,
                    (float) $stock->warehouse_stock,
                    $totalQty,
                    $stockValue,
                    $remarks
                ];
            } else {
                $totalQty = (float) $stock->shop_stock + (float) $stock->warehouse_stock;
                $data[] = [
                    $dateStr,
                    $location,
                    $stock->item_name,
                    $stock->barcode_path,
                    $stock->unit_id,
                    $stock->brand_name ?? 'N/A',
                    (float) $stock->shop_stock,
                    (float) $stock->warehouse_stock,
                    $totalQty,
                    $remarks
                ];
            }
        }

        return response()->json([
            'is_admin' => $isAdmin,
            'rows'     => $data
        ]);
    }

    public function verifyPassword(Request $request)
    {
        $request->validate(['password' => 'required']);
        $user = auth()->user();
        if (\Illuminate\Support\Facades\Hash::check($request->password, $user->password)) {
            return response()->json(['success' => true]);
        }
        return response()->json(['success' => false, 'message' => 'Incorrect password']);
    }

    public function index(Request $request)
    {
        $warehouses = Warehouse::all();
        $categories = Category::orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $subcategories = collect();

        if ($request->category_id) {
            $subcategories = Subcategory::where('category_id', $request->category_id)
                ->orderBy('name')
                ->get();
        }

        $isAdmin = $this->isStockAdmin();
        $closingEndDate = $this->resolveClosingEndDate($request);
        $stocks = $this->getAdjustedStocks($request);
        $stockTotals = $isAdmin ? $this->calculateStockTotals($stocks) : [];

        $viewData = compact(
            'stocks',
            'warehouses',
            'categories',
            'brands',
            'subcategories',
            'stockTotals',
            'isAdmin',
            'closingEndDate'
        );

        if ($request->ajax()) {
            return view('admin_panel.warehouses.warehouse_stocks.index', $viewData)->render();
        }

        return view('admin_panel.warehouses.warehouse_stocks.index', $viewData);
    }

    public function create()
    {
        $warehouses = Warehouse::all();
        $products = Product::all();
        return view('admin_panel.warehouses.warehouse_stocks.create', compact('warehouses', 'products'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'warehouse_id' => 'required',
            'product_id' => 'required',
            'quantity' => 'required|integer|min:0',
        ]);

        WarehouseStock::create($request->all());
        return redirect()->route('warehouse_stocks.index')->with('success', 'Stock added successfully.');
    }

    public function edit(WarehouseStock $warehouseStock)
    {
        $warehouses = Warehouse::all();
        $products = Product::all();
        return view('admin_panel.warehouses.warehouse_stocks.edit', compact('warehouseStock', 'warehouses', 'products'));
    }

    public function update(Request $request, WarehouseStock $warehouseStock)
    {
        $request->validate([
            'warehouse_id' => 'required',
            'product_id' => 'required',
            'quantity' => 'required|integer|min:0',
        ]);

        $warehouseStock->update($request->all());
        return redirect()->route('warehouse_stocks.index')->with('success', 'Stock updated successfully.');
    }

    public function destroy(WarehouseStock $warehouseStock)
    {
        $warehouseStock->delete();
        return redirect()->route('warehouse_stocks.index')->with('success', 'Stock deleted successfully.');
    }
}
