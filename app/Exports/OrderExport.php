<?php

namespace App\Exports;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class OrderExport implements FromCollection, WithHeadings
{
    protected Order $order;

    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    public function collection()
    {
        $items = $this->order->items()->get();

        // Yeni siparisler stok kartina, eski siparisler satis urunune bagli olabilir.
        // Iliskilerin OrderItem modelinde tanimli olmasina bagimli degiliz.
        $stockCardIds = $items->pluck('stock_card_id')->filter()->unique()->values()->all();
        $salesProductIds = $items->pluck('sales_product_id')->filter()->unique()->values()->all();

        $stockNames = empty($stockCardIds)
            ? collect()
            : DB::table('mkwep_stock_cards')->whereIn('id', $stockCardIds)->pluck('stock_name', 'id');

        $salesNames = empty($salesProductIds)
            ? collect()
            : DB::table('sales_products')->whereIn('id', $salesProductIds)->pluck('name', 'id');

        $rows = [];

        foreach ($items as $item) {
            $productName = $item->stock_card_id
                ? $stockNames->get($item->stock_card_id)
                : null;

            if (!$productName && $item->sales_product_id) {
                $productName = $salesNames->get($item->sales_product_id);
            }

            $rows[] = [
                'Musteri'       => $this->order->customer_name,
                'Email'         => $this->order->customer_email,
                'Tip'           => $this->order->type,
                'Durum'         => $this->order->status,
                'Urun'          => $productName ?: 'Urun kaydi bulunamadi',
                'Adet'          => $item->quantity,
                'Durum (Urun)'  => $item->status,
                'Genel Iskonto' => $this->order->global_discount ?? 0,
                'Toplam TL'     => $this->order->total_price,
                'Toplam USD'    => $this->order->total_price_usd,
            ];
        }

        return collect($rows);
    }

    public function headings(): array
    {
        return [
            'Müşteri',
            'Email',
            'Tip',
            'Durum',
            'Ürün',
            'Adet',
            'Durum (Ürün)',
            'Genel İskonto',
            'Toplam TL',
            'Toplam USD',
        ];
    }
}
