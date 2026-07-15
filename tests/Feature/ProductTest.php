<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        \Laravel\Sanctum\Sanctum::actingAs($this->user);
    }

    public function test_store_product_successfully(): void
    {
        $response = $this->postJson('/api/products', [
            'name' => 'Test Product',
            'sku' => 'TST-001',
            'price' => 99.99,
            'stock' => 50,
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'sku',
                    'price',
                    'stock',
                    'is_active',
                    'created_at',
                ],
            ]);

        $this->assertDatabaseHas('products', ['sku' => 'TST-001']);
    }

    public function test_store_product_rejects_duplicate_sku(): void
    {
        Product::factory()->create(['sku' => 'UNIQUE-001']);

        $response = $this->postJson('/api/products', [
            'name' => 'Duplicate SKU',
            'sku' => 'UNIQUE-001',
            'price' => 10,
            'stock' => 10,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sku']);
    }

    public function test_store_product_rejects_negative_price(): void
    {
        $response = $this->postJson('/api/products', [
            'name' => 'Negative Price',
            'sku' => 'NEG-001',
            'price' => -5.00,
            'stock' => 10,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['price']);
    }

    public function test_store_product_rejects_negative_stock(): void
    {
        $response = $this->postJson('/api/products', [
            'name' => 'Negative Stock',
            'sku' => 'NEG-002',
            'price' => 10,
            'stock' => -3,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['stock']);
    }

    public function test_show_product_resource_shape(): void
    {
        $product = Product::factory()->create();

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'sku',
                    'price',
                    'stock',
                    'is_active',
                    'created_at',
                ],
            ]);
    }

    public function test_index_product_collection_shape(): void
    {
        Product::factory()->count(3)->create();

        $response = $this->getJson('/api/products');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'sku', 'price', 'stock', 'is_active', 'created_at'],
                ],
                'links',
                'meta',
            ]);
    }

    public function test_update_product_sku_unique_ignoring_current(): void
    {
        $product = Product::factory()->create(['sku' => 'UPD-001']);

        $response = $this->putJson("/api/products/{$product->id}", [
            'name' => 'Updated Name',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Name',
            'sku' => 'UPD-001',
        ]);
    }

    public function test_delete_product_soft_deletes(): void
    {
        $product = Product::factory()->create();

        $response = $this->deleteJson("/api/products/{$product->id}");

        $response->assertStatus(204);
        $this->assertSoftDeleted($product);
    }

    public function test_unauthenticated_user_cannot_access_products(): void
    {
        auth()->forgetGuards();

        $response = $this->getJson('/api/products');

        $response->assertStatus(401);
    }
}
