<?php

namespace App\Http\Controllers;

use App\Exports\OrderExport;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SalesProduct;
use App\Models\MkwepStockCard;
use App\Models\ProductionCustomer;
use App\Support\ProductionNumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class OrderController extends Controller
{
    private const IMPORT_COLUMNS = [
        'grup_kodu', 'musteri_adi', 'musteri_eposta', 'tur', 'durum',
        'urun_id', 'miktar', 'birim_fiyat_tl', 'birim_fiyat_usd',
        'iskonto_yuzde', 'genel_iskonto_yuzde', 'musteri_siparis_no', 'termin_tarihi',
    ];

    public function index()
    {
        $query = Order::with(['items.product', 'items.stockCard', 'productionCustomer', 'user']);
        if ($q = trim((string) request('q',''))) {
            $query->where(function($w) use ($q) {
                $w->where('production_order_code','like','%'.$q.'%')
                    ->orWhere('customer_name','like','%'.$q.'%')
                    ->orWhere('customer_reference','like','%'.$q.'%')
                    ->orWhereHas('productionCustomer',fn($c)=>$c->where('customer_code','like','%'.$q.'%'))
                    ->orWhereHas('items.stockCard',fn($c)=>$c->where('stock_code','like','%'.$q.'%')->orWhere('stock_name','like','%'.$q.'%'));
            });
        }
        if (request()->filled('production_customer_id')) $query->where('production_customer_id',request('production_customer_id'));
        if (in_array(request('status'),['pending','approved','rejected'],true)) $query->where('status',request('status'));
        $orders = $query->latest()->get();
        return view('orders.index', compact('orders'));
    }

    public function create()
    {
        return view('orders.create');
    }

    public function store(Request $request)
    {
        $data = $this->validateOrder($request);
        $order = DB::transaction(function () use ($data) {
            $customer = ProductionCustomer::whereKey($data['production_customer_id'])->where('is_active',true)->firstOrFail();
            $order = Order::create([
                'production_customer_id' => $customer->id,
                'production_order_code' => ProductionNumberGenerator::next('order',''),
                'customer_name' => $customer->name,
                'customer_email' => $data['customer_email'] ?? $customer->email,
                'customer_reference' => $data['customer_reference'] ?? null,
                'delivery_date' => $data['delivery_date'] ?? null,
                'type' => $data['type'],
                'status' => $data['status'],
                'global_discount' => $data['global_discount'] ?? 0,
                'total_price' => 0,
                'total_price_usd' => 0,
                'user_id' => auth()->id(),
            ]);
            $this->syncItems($order, $data['products'], (float) ($data['global_discount'] ?? 0));
            return $order;
        });

        return redirect()->route('orders.index')
            ->with('success', $order->tracking_code . ' siparişi/teklifi oluşturuldu.');
    }

    public function edit(Order $order)
    {
        $order->load(['items.product', 'items.stockCard', 'productionCustomer']);
        return view('orders.edit', compact('order'));
    }

    public function update(Request $request, Order $order)
    {
        $data = $this->validateOrder($request, $order);
        DB::transaction(function () use ($order, $data) {
            $customer = ProductionCustomer::findOrFail($data['production_customer_id']);
            if (!$customer->is_active && $customer->id !== (int) $order->production_customer_id) {
                throw ValidationException::withMessages(['production_customer_id' => 'Pasif cari yeni siparişe atanamaz.']);
            }
            $order->update([
                'production_customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_email' => $data['customer_email'] ?? $customer->email,
                'customer_reference' => $data['customer_reference'] ?? null,
                'delivery_date' => $data['delivery_date'] ?? null,
                'type' => $data['type'],
                'status' => $data['status'],
                'global_discount' => $data['global_discount'] ?? 0,
            ]);
            $this->syncItems($order, $data['products'], (float) ($data['global_discount'] ?? 0));
        });

        return redirect()->route('orders.index')
            ->with('success', $order->tracking_code . ' kaydı güncellendi.');
    }

    private function validateOrder(Request $request, ?Order $order = null): array
    {
        return $request->validate([
            'production_customer_id' => 'required|integer|exists:production_customers,id',
            'customer_name' => 'nullable|string|max:255',
            'customer_email' => 'nullable|email|max:255',
            'customer_reference' => 'nullable|string|max:120',
            'delivery_date' => 'nullable|date_format:Y-m-d',
            'type' => 'required|in:sipariş,teklif',
            'status' => 'required|in:pending,approved,rejected',
            'global_discount' => 'nullable|numeric|between:0,100',
            'products' => 'required|array|min:1|max:200',
            'products.*.item_id' => 'nullable|integer|min:1',
            'products.*.id' => 'nullable|integer|exists:sales_products,id',
            'products.*.stock_card_id' => 'nullable|integer|exists:mkwep_stock_cards,id',
            'products.*.quantity' => 'required|integer|min:1|max:100000000',
            'products.*.discount' => 'nullable|numeric|between:0,100',
            'products.*.unit_price_try' => 'nullable|numeric|min:0|max:999999999',
            'products.*.unit_price_usd' => 'nullable|numeric|min:0|max:999999999',
        ]);
    }

    private function syncItems(Order $order, array $rows, float $globalDiscount): void
    {
        // Legacy Excel import remains supported by sales_product_id.
        // New manual orders use stock_card_id, with EXACTLY ONE source per row.
        $stockIds = collect($rows)->pluck('stock_card_id')->filter()->unique()->all();
        $legacyIds = collect($rows)->pluck('id')->filter()->unique()->all();
        $stockCards = MkwepStockCard::whereIn('id', $stockIds)->get()->keyBy('id');
        $salesProducts = SalesProduct::whereIn('id', $legacyIds)->get()->keyBy('id');
        $keptIds = [];
        $sumTry = 0.0;
        $sumUsd = 0.0;
        $seenStockIds = [];

        foreach ($rows as $row) {
            $stockId = (int)($row['stock_card_id'] ?? 0);
            $legacyId = (int)($row['id'] ?? 0);
            if (($stockId > 0) === ($legacyId > 0)) {
                throw ValidationException::withMessages(['products' => 'Her satırda yalnızca bir stok kartı veya eski satış ürünü seçilmeli.']);
            }
            $stock = $stockId ? $stockCards->get($stockId) : null;
            $legacy = $legacyId ? $salesProducts->get($legacyId) : null;
            if (!$stock && !$legacy) {
                throw ValidationException::withMessages(['products' => 'Seçilen ürün kaydı bulunamadı.']);
            }
            if ($stock) {
                if (!$stock->is_active || $stock->stock_type !== 'finished') {
                    throw ValidationException::withMessages(['products' => 'Yalnızca aktif mamul stok kartı siparişe eklenebilir.']);
                }
                if (in_array($stockId, $seenStockIds, true)) {
                    throw ValidationException::withMessages(['products' => 'Aynı stok kartını bir siparişte iki kez seçmeyin; adedini artırın.']);
                }
                $seenStockIds[] = $stockId;
            }
            $name = $stock ? $stock->stock_name : $legacy->name;
            // Currency conversion is intentionally NOT performed: no authenticated FX rate exists.
            $defaultTry = $stock ? ($stock->currency === 'TRY' ? $stock->unit_price : 0) : $legacy->price_try;
            $defaultUsd = $stock ? ($stock->currency === 'USD' ? $stock->unit_price : 0) : $legacy->price_usd;
            $quantity = (int)$row['quantity'];
            $discount = (float)($row['discount'] ?? 0);
            $priceTry = $this->priceOrDefault($row['unit_price_try'] ?? null, $defaultTry, $name, 'TL');
            $priceUsd = $this->priceOrDefault($row['unit_price_usd'] ?? null, $defaultUsd, $name, 'USD');
            $totalTry = round($quantity * $priceTry * (100 - $discount) / 100, 2);
            $totalUsd = round($quantity * $priceUsd * (100 - $discount) / 100, 2);
            $values = [
                'stock_card_id' => $stock ? $stock->id : null,
                'sales_product_id' => $legacy ? $legacy->id : null,
                'quantity' => $quantity,
                'unit_price' => $priceTry,
                'unit_price_usd' => $priceUsd,
                'total_price' => $totalTry,
                'discount' => $discount,
            ];
            $itemId = !empty($row['item_id']) ? (int)$row['item_id'] : null;
            $existing = $itemId ? $order->items()->whereKey($itemId)->first() : null;
            if ($itemId && !$existing) {
                throw ValidationException::withMessages(['products' => 'Sipariş satırı bu siparişe ait değil.']);
            }
            if ($existing) {
                if ($existing->status === 'tamamlandı' && (
                    (int)$existing->stock_card_id !== (int)$values['stock_card_id'] ||
                    (int)$existing->sales_product_id !== (int)$values['sales_product_id'] ||
                    (int)$existing->quantity !== $quantity
                )) {
                    throw ValidationException::withMessages(['products' => 'Tamamlanmış satırın ürünü veya adedi değiştirilemez.']);
                }
                $existing->update($values);
                $keptIds[] = $existing->id;
            } else {
                $created = $order->items()->create($values + ['status' => 'beklemede']);
                $keptIds[] = $created->id;
            }
            $sumTry += $totalTry;
            $sumUsd += $totalUsd;
        }
        $toRemove = $order->items()->whereNotIn('id', $keptIds);
        if ((clone $toRemove)->where('status', 'tamamlandı')->exists()) {
            throw ValidationException::withMessages(['products' => 'Tamamlanmış ürün satırını silemezsiniz.']);
        }
        $toRemove->delete();
        $order->update([
            'total_price' => round($sumTry * (100 - $globalDiscount) / 100, 2),
            'total_price_usd' => round($sumUsd * (100 - $globalDiscount) / 100, 2),
        ]);
    }

    public function stockLookup(Request $request)
    {
        $data = $request->validate(['q' => 'required|string|min:2|max:100']);
        $term = trim($data['q']);
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
        $cards = MkwepStockCard::query()
            ->where('is_active', 1)->where('stock_type', 'finished')
            ->where(fn($query) => $query->where('stock_code', 'like', '%' . $escaped . '%')
                ->orWhere('stock_name', 'like', '%' . $escaped . '%'))
            ->orderBy('stock_code')->limit(20)
            ->get(['id', 'stock_code', 'stock_name', 'currency', 'unit_price', 'packaging_liters']);
        return response()->json(['items' => $cards->map(fn($card) => [
            'id' => $card->id, 'code' => $card->stock_code, 'name' => $card->stock_name,
            'currency' => $card->currency, 'price' => $card->unit_price,
            'packaging_liters' => $card->packaging_liters,
        ])->values()]);
    }

    private function priceOrDefault($entered, $current, string $productName, string $currency): float
    {
        $price = ($entered === null || $entered === '') ? $current : $entered;
        if ($price === null || $price === '' || !is_numeric($price) || (float) $price < 0) {
            throw ValidationException::withMessages([
                'products' => $productName . ' için geçerli bir ' . $currency . ' birim fiyatı bulunamadı.',
            ]);
        }
        return round((float) $price, 4);
    }

    public function destroy(Order $order)
    {
        // Planlama entegrasyonu yapılmadan önce bile tamamlanan kayıtların yanlışlıkla silinmesini önle.
        if ($order->items()->where('status', 'tamamlandı')->exists()) {
            return back()->with('error', 'Tamamlanan ürün satırları bulunan sipariş silinemez.');
        }
        DB::transaction(function () use ($order) {
            $order->items()->delete();
            $order->delete();
        });
        return redirect()->route('orders.index')->with('success', 'Sipariş/Teklif silindi.');
    }

    public function completeItem(OrderItem $item)
    {
        // Mevcut işlev uyumluluğu. Üretim-planlama entegrasyonunda otomatik hale getirilecek.
        if ($item->status !== 'tamamlandı') {
            $item->update(['status' => 'tamamlandı']);
        }
        return back()->with('success', 'Ürün satırı tamamlandı olarak işaretlendi.');
    }

    public function export(Order $order)
    {
        return Excel::download(new OrderExport($order), 'order_' . $order->id . '.xlsx');
    }

    public function importForm()
    {
        return view('orders.import');
    }

    public function downloadTemplate()
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('SIPARISLER');
        foreach (self::IMPORT_COLUMNS as $i => $title) {
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue($column . '1', $title);
            $sheet->getColumnDimension($column)->setWidth($i === 1 ? 30 : 21);
        }
        $sheet->getStyle('A1:M1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A1:M1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('B51225');
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:M1');
        $sheet->getColumnDimension('A')->setWidth(22);
        $sheet->getColumnDimension('L')->setWidth(26);
        $sheet->getColumnDimension('M')->setWidth(18);
        $sheet->getStyle('H2:I300')->getNumberFormat()->setFormatCode('#,##0.0000');
        $sheet->getStyle('M2:M300')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        $info = $book->createSheet();
        $info->setTitle('ACIKLAMALAR');
        $guidance = [
            ['Alan', 'Kullanım'],
            ['grup_kodu', 'Aynı grup koduna sahip satırlar tek sipariş olur; farklı kodlar ayrı ID alır. Örnek: GRP-001'],
            ['musteri_adi', 'Zorunlu. Aynı grup kodundaki satırlarda aynı olmalı.'],
            ['musteri_eposta', 'İsteğe bağlı.'],
            ['tur', 'sipariş veya teklif'],
            ['durum', 'pending, approved veya rejected'],
            ['urun_id', 'URUNLER sayfasındaki sales_products ID değeri.'],
            ['miktar', 'Pozitif tam sayı.'],
            ['birim_fiyat_tl', 'Boşsa veritabanındaki TL fiyatı alınır; girilirse yalnız o siparişe özel fiyat olur.'],
            ['birim_fiyat_usd', 'Boşsa veritabanındaki USD fiyatı alınır; girilirse yalnız o siparişe özel fiyat olur.'],
            ['iskonto_yuzde', 'Satıra özel, 0–100; boşsa 0.'],
            ['genel_iskonto_yuzde', 'Sipariş geneli, 0–100; tüm grup satırlarında aynı olmalı.'],
            ['musteri_siparis_no', 'Müşterinin dış referansı; MKWeP iç sipariş ID yerine geçmez.'],
            ['termin_tarihi', 'İsteğe bağlı, yyyy-mm-dd.'],
            ['', 'Önce önizleme yapılır; onay verilene kadar veritabanına kayıt atılmaz.'],
        ];
        foreach ($guidance as $i => $row) {
            $info->fromArray($row, null, 'A' . ($i + 1));
        }
        $info->getColumnDimension('A')->setWidth(29);
        $info->getColumnDimension('B')->setWidth(95);
        $info->getStyle('A1:B1')->getFont()->setBold(true);
        $info->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFE8EB');
        $info->getStyle('B2:B16')->getAlignment()->setWrapText(true);

        $productSheet = $book->createSheet();
        $productSheet->setTitle('URUNLER');
        $productSheet->fromArray(['urun_id', 'urun_adi', 'varsayilan_tl', 'varsayilan_usd'], null, 'A1');
        foreach (SalesProduct::orderBy('name')->get() as $j => $p) {
            $productSheet->setCellValue('A' . ($j + 2), (int) $p->id);
            $productSheet->setCellValueExplicit('B' . ($j + 2), (string) $p->name, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $productSheet->setCellValue('C' . ($j + 2), $p->price_try !== null ? (float) $p->price_try : null);
            $productSheet->setCellValue('D' . ($j + 2), $p->price_usd !== null ? (float) $p->price_usd : null);
        }
        $productSheet->getStyle('A1:D1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $productSheet->getStyle('A1:D1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('B51225');
        $productSheet->getColumnDimension('A')->setWidth(14);
        $productSheet->getColumnDimension('B')->setWidth(52);
        $productSheet->getColumnDimension('C')->setWidth(22);
        $productSheet->getColumnDimension('D')->setWidth(22);
        $book->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'mk_order_xlsx_');
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        return response()->download($path, 'MKWeP_Siparis_Import_Sablonu.xlsx')
            ->deleteFileAfterSend(true);
    }

    public function importPreview(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|max:5120']);
        $file = $request->file('file');
        $reader = IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $workbook = $reader->load($file->getRealPath());
        try {
            $sheet = $workbook->getSheetByName('SIPARISLER') ?: $workbook->getSheet(0);
            $highest = $sheet->getHighestDataRow();
            if ($highest < 2 || $highest > 501) {
                throw ValidationException::withMessages(['file' => '1–500 veri satırı içeren şablon yükleyin.']);
            }
            $header = array_map(fn($v) => trim((string) $v), $sheet->rangeToArray('A1:M1', null, false, false, false)[0]);
            if ($header !== self::IMPORT_COLUMNS) {
                throw ValidationException::withMessages(['file' => 'Sütunlar şablonla eşleşmiyor. Güncel şablonu indirin.']);
            }
            $rows = $sheet->rangeToArray('A2:M' . $highest, null, false, false, false);
        } finally {
            $workbook->disconnectWorksheets();
        }

        $productIds = collect($rows)->map(fn($r) => trim((string) ($r[5] ?? '')))
            ->filter()->unique()->all();
        $products = SalesProduct::whereIn('id', $productIds)->get()->keyBy('id');
        $productionCustomers = ProductionCustomer::all();
        $groups = [];
        $errors = [];
        foreach ($rows as $i => $r) {
            $line = $i + 2;
            if (!array_filter($r, fn($v) => $v !== null && trim((string) $v) !== '')) {
                continue;
            }
            try {
                $row = $this->parseImportRow($r, $line, $products, $productionCustomers);
                $key = $row['group_code'];
                $headerFields = ['production_customer_id', 'customer_name', 'customer_email', 'type', 'status', 'global_discount', 'customer_reference', 'delivery_date'];
                if (!isset($groups[$key])) {
                    $groups[$key] = ['header' => array_intersect_key($row, array_flip($headerFields)), 'items' => [], 'source_rows' => []];
                } else {
                    foreach ($headerFields as $field) {
                        if ((string) ($groups[$key]['header'][$field] ?? '') !== (string) ($row[$field] ?? '')) {
                            throw new \RuntimeException("Grup {$key} için {$field} alanı diğer satırlarla tutarsız.");
                        }
                    }
                }
                if (in_array($row['sales_product_id'], array_column($groups[$key]['items'], 'sales_product_id'), true)) {
                    throw new \RuntimeException('Aynı siparişte aynı ürün ID birden çok satırda var.');
                }
                $groups[$key]['items'][] = array_intersect_key($row, array_flip(['sales_product_id', 'quantity', 'unit_price_try', 'unit_price_usd', 'discount', 'product_name']));
                $groups[$key]['source_rows'][] = $line;
            } catch (\Throwable $e) {
                $errors[] = 'Satır ' . $line . ': ' . $e->getMessage();
            }
        }
        if ($errors || !$groups) {
            throw ValidationException::withMessages(['file' => $errors ?: ['Excel boş veya kullanılabilir sipariş içermiyor.']]);
        }
        if (count($groups) > 150) {
            throw ValidationException::withMessages(['file' => 'Tek aktarımda en fazla 150 farklı sipariş olabilir.']);
        }

        foreach ($groups as &$group) {
            $sumTry = 0.0; $sumUsd = 0.0;
            foreach ($group['items'] as $item) {
                $factor = (100 - $item['discount']) / 100;
                $sumTry += round($item['quantity'] * $item['unit_price_try'] * $factor, 2);
                $sumUsd += round($item['quantity'] * $item['unit_price_usd'] * $factor, 2);
            }
            $factor = (100 - $group['header']['global_discount']) / 100;
            $group['total_try'] = round($sumTry * $factor, 2);
            $group['total_usd'] = round($sumUsd * $factor, 2);
        }
        unset($group);

        $dir = storage_path('app/mkwep_order_import');
        File::ensureDirectoryExists($dir);
        $previous = session('mk_order_import_token');
        if ($previous && preg_match('/^[a-zA-Z0-9]{48}$/', $previous)) {
            @unlink($dir . DIRECTORY_SEPARATOR . $previous . '.json');
        }
        $token = Str::random(48);
        File::put($dir . DIRECTORY_SEPARATOR . $token . '.json', json_encode($groups, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        session(['mk_order_import_token' => $token]);
        return view('orders.import', ['previewGroups' => $groups, 'previewToken' => $token]);
    }

    private function parseImportRow(array $values, int $line, $products, $productionCustomers): array
    {
        $v = array_map(fn($x) => is_string($x) ? trim($x) : $x, array_pad($values, 13, null));
        $groupCode = trim((string) $v[0]);
        $customer = trim((string) $v[1]);
        if ($groupCode === '' || strlen($groupCode) > 80) throw new \RuntimeException('Geçerli grup_kodu gerekli (maks. 80 karakter).');
        if ($customer === '' || strlen($customer) > 255) throw new \RuntimeException('musteri_adi zorunlu (maks. 255 karakter).');
        $matches = $productionCustomers->filter(fn($c) => mb_strtolower(trim($c->name),'UTF-8') === mb_strtolower($customer,'UTF-8'));
        if ($matches->count() !== 1) throw new \RuntimeException('Cari adı benzersiz eşleşmeli; önce Production Cari Kartı kaydı oluşturun.');
        $matchedCustomer = $matches->first();
        if (!$matchedCustomer->is_active) throw new \RuntimeException('Pasif cari ile yeni sipariş açılamaz.');
        $email = ($v[2] === null || $v[2] === '') ? null : (string) $v[2];
        if ($email !== null && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255)) throw new \RuntimeException('E-posta geçersiz.');
        $type = $v[3] === null || $v[3] === '' ? 'sipariş' : strtolower((string) $v[3]);
        $status = $v[4] === null || $v[4] === '' ? 'pending' : strtolower((string) $v[4]);
        if (!in_array($type, ['sipariş', 'teklif'], true)) throw new \RuntimeException('tur: sipariş veya teklif olmalı.');
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) throw new \RuntimeException('durum: pending, approved veya rejected olmalı.');
        $productId = filter_var($v[5], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $product = $productId ? $products->get((int) $productId) : null;
        if (!$product) throw new \RuntimeException('urun_id bulunamadı; URUNLER sayfasındaki ID kullanılmalı.');
        $quantity = $this->excelNumber($v[6], 'miktar');
        if ($quantity < 1 || floor($quantity) !== $quantity || $quantity > 100000000) throw new \RuntimeException('miktar pozitif tam sayı olmalı.');
        $priceTry = $this->excelOptionalNumber($v[7], $product->price_try, 'TL birim fiyat');
        $priceUsd = $this->excelOptionalNumber($v[8], $product->price_usd, 'USD birim fiyat');
        $discount = $this->excelOptionalNumber($v[9], 0, 'satır iskonto');
        $global = $this->excelOptionalNumber($v[10], 0, 'genel iskonto');
        if ($priceTry < 0 || $priceUsd < 0 || $priceTry > 999999999 || $priceUsd > 999999999) throw new \RuntimeException('Birim fiyat 0–999999999 aralığında olmalı.');
        if ($discount < 0 || $discount > 100 || $global < 0 || $global > 100) throw new \RuntimeException('İskonto 0–100 aralığında olmalı.');
        $reference = ($v[11] === null || $v[11] === '') ? null : (string) $v[11];
        if ($reference !== null && strlen($reference) > 120) throw new \RuntimeException('Müşteri sipariş no en fazla 120 karakter.');
        $delivery = $this->importDate($v[12]);
        return [
            'group_code' => $groupCode,
            'production_customer_id' => $matchedCustomer->id,
            'customer_name' => $matchedCustomer->name,
            'customer_email' => $email,
            'type' => $type,
            'status' => $status,
            'sales_product_id' => (int) $product->id,
            'product_name' => (string) $product->name,
            'quantity' => (int) $quantity,
            'unit_price_try' => round($priceTry, 4),
            'unit_price_usd' => round($priceUsd, 4),
            'discount' => round($discount, 2),
            'global_discount' => round($global, 2),
            'customer_reference' => $reference,
            'delivery_date' => $delivery,
        ];
    }

    private function excelOptionalNumber($input, $fallback, string $field): float
    {
        return $this->excelNumber($input === null || $input === '' ? $fallback : $input, $field);
    }

    private function excelNumber($input, string $field): float
    {
        if (is_numeric($input)) return (float) $input;
        if (!is_string($input)) throw new \RuntimeException($field . ' sayısal olmalı.');
        $v = str_replace([' ', "\xc2\xa0"], '', trim($input));
        if (str_contains($v, ',') && str_contains($v, '.')) {
            $v = strrpos($v, ',') > strrpos($v, '.') ? str_replace(',', '.', str_replace('.', '', $v)) : str_replace(',', '', $v);
        } elseif (str_contains($v, ',')) {
            $v = str_replace(',', '.', $v);
        }
        if (!is_numeric($v)) throw new \RuntimeException($field . ' sayısal olmalı.');
        return (float) $v;
    }

    private function importDate($value): ?string
    {
        if ($value === null || $value === '') return null;
        if (is_numeric($value)) {
            try { return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value)->format('Y-m-d'); }
            catch (\Throwable $e) { throw new \RuntimeException('termin_tarihi geçersiz.'); }
        }
        $text = trim((string) $value);
        foreach (['!Y-m-d', '!d.m.Y', '!d/m/Y'] as $format) {
            $dt = \DateTimeImmutable::createFromFormat($format, $text);
            if ($dt && $dt->format(ltrim($format, '!')) === $text) return $dt->format('Y-m-d');
        }
        throw new \RuntimeException('termin_tarihi yyyy-mm-dd olmalı.');
    }

    public function importCommit(Request $request)
    {
        $request->validate(['preview_token' => 'required|string|size:48']);
        $token = session('mk_order_import_token');
        if (!$token || !hash_equals((string) $token, (string) $request->preview_token)) {
            return redirect()->route('orders.import')->with('error', 'Önizleme süresi dolmuş. Dosyayı tekrar yükleyin.');
        }
        $dir = storage_path('app/mkwep_order_import');
        $source = $dir . DIRECTORY_SEPARATOR . $token . '.json';
        $working = $source . '.processing';
        if (!is_file($source) || !@rename($source, $working)) {
            return redirect()->route('orders.import')->with('error', 'Bu önizleme daha önce işlendi veya bulunamadı.');
        }
        try {
            $groups = json_decode(File::get($working), true, 512, JSON_THROW_ON_ERROR);
            $created = DB::transaction(function () use ($groups) {
                $codes = [];
                foreach ($groups as $group) {
                    $header = $group['header'];
                    $order = Order::create([
                        'production_customer_id' => $header['production_customer_id'],
                        'production_order_code' => ProductionNumberGenerator::next('order',''),
                        'customer_name' => $header['customer_name'],
                        'customer_email' => $header['customer_email'],
                        'type' => $header['type'],
                        'status' => $header['status'],
                        'global_discount' => $header['global_discount'],
                        'customer_reference' => $header['customer_reference'],
                        'delivery_date' => $header['delivery_date'],
                        'total_price' => 0,
                        'total_price_usd' => 0,
                        'user_id' => auth()->id(),
                    ]);
                    $itemRows = array_map(fn($item) => [
                        'id' => $item['sales_product_id'],
                        'quantity' => $item['quantity'],
                        'unit_price_try' => $item['unit_price_try'],
                        'unit_price_usd' => $item['unit_price_usd'],
                        'discount' => $item['discount'],
                    ], $group['items']);
                    $this->syncItems($order, $itemRows, (float) $header['global_discount']);
                    $codes[] = $order->tracking_code;
                }
                return $codes;
            });
            session()->forget('mk_order_import_token');
            @unlink($working);
            return redirect()->route('orders.index')->with('success', count($created) . ' ayrı sipariş/teklif kaydı oluşturuldu: ' . implode(', ', array_slice($created, 0, 8)) . (count($created) > 8 ? '…' : ''));
        } catch (\Throwable $e) {
            // İşlem bütünü başarısızsa dosyayı tekrar önizlemede kullanılabilir tut.
            @rename($working, $source);
            report($e);
            return redirect()->route('orders.import')->with('error', 'İçe aktarım başarısız; hiçbir sipariş kaydedilmedi. Ayrıntılar Laravel log dosyasına yazıldı.');
        }
    }
}
