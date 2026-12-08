<?php

namespace Ibiz\Modules\Sales\Database\Seeders;

use App\Models\Company;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class SalesDocumentItemSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('companies')) {
            return;
        }

        if (! Schema::hasTable('sales_documents') || ! Schema::hasTable('sales_document_items')) {
            return;
        }

        Company::query()->each(function (Company $company): void {
            $documents = SalesDocument::where('company_id', $company->id)
                ->whereDoesntHave('items')
                ->limit(3)
                ->get();

            foreach ($documents as $document) {
                $this->seedItemsForDocument($document);
            }
        });
    }

    private function seedItemsForDocument(SalesDocument $document): void
    {
        $items = Item::where('company_id', $document->company_id)
            ->inRandomOrder()
            ->limit(rand(1, 4))
            ->get();

        foreach ($items as $i => $item) {
            $unit = ItemUnit::where('item_id', $item->id)->where('is_main', true)->first();
            $qty = rand(1, 5);
            $rate = rand(5000, 200000); // minor units (paisa)

            SalesDocumentItem::create([
                'sales_document_id' => $document->id,
                'line_no' => $i + 1,
                'item_id' => $item->id,
                'item_unit_id' => $unit?->id,
                'description' => $item->name,
                'quantity' => $qty,
                'unit_price' => $rate,
                'discount_percent' => 0,
                'discount_amount' => 0,
                'discount_type' => 'percentage',
                'tax_percent' => 0,
                'tax_amount' => 0,
                'vat_rate' => 0,
                'net_amount' => $qty * $rate,
                'quantity_delivered' => $qty,
                'quantity_invoiced' => $qty,
                'quantity_returned' => 0,
                'status' => 'delivered',
            ]);
        }

        $this->recalculateDocument($document);
    }

    private function recalculateDocument(SalesDocument $document): void
    {
        $items = SalesDocumentItem::where('sales_document_id', $document->id)->get();
        $subtotal = $items->sum(fn (SalesDocumentItem $item) => $item->quantity * $item->unit_price);
        $total = $subtotal;

        $document->updateQuietly([
            'subtotal' => $subtotal,
            'total_amount' => $total,
        ]);
    }
}
