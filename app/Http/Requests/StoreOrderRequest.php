<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $items = $this->input('items', []);

            foreach ($items as $index => $item) {
                $product = Product::find($item['product_id']);

                if (! $product) {
                    continue;
                }

                if ($item['quantity'] > $product->stock) {
                    $validator->errors()->add(
                        "items.{$index}.quantity",
                        "Insufficient stock for product '{$product->name}'. Available: {$product->stock}, requested: {$item['quantity']}."
                    );
                }
            }
        });
    }
}
