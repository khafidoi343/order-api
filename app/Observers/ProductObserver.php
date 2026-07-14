<?php

namespace App\Observers;

use App\Models\Product;
use Illuminate\Support\Facades\Log;

class ProductObserver
{
    public function updating(Product $product): void
    {
        // Log stock changes
        if ($product->isDirty('stock')) {
            $old = $product->getOriginal('stock');
            $new = $product->stock;

            Log::info('Product stock changed', [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'old_stock' => $old,
                'new_stock' => $new,
            ]);
        }
    }

    public function updated(Product $product): void
    {
        // Automatically deactivate product if stock reaches zero
        if ($product->stock === 0 && $product->is_active) {
            $product->updateQuietly(['is_active' => false]);
        }
    }
}
