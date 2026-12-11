<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EcommerceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_json(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_unauthenticated_api_request_without_accept_header_returns_401_json(): void
    {
        $this->post('/api/categories', ['name' => 'Drinks'], ['Accept' => '*/*'])
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_user_can_register_login_and_fetch_profile(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Dara',
            'email' => 'dara@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'phone' => '012345678',
            'address' => 'Phnom Penh',
        ]);

        $register->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonStructure(['data' => ['user', 'token', 'token_type']]);

        $login = $this->postJson('/api/login', [
            'email' => 'dara@example.com',
            'password' => 'secret123',
        ]);

        $login->assertOk()
            ->assertJsonPath('success', true);

        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'dara@example.com');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_admin_can_manage_categories_and_products_but_customer_cannot(): void
    {
        Storage::fake('public');

        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);

        Sanctum::actingAs($customer);
        $this->postJson('/api/categories', ['name' => 'Drinks'])
            ->assertForbidden();

        Sanctum::actingAs($admin);
        $catResponse = $this->postJson('/api/categories', [
            'name' => 'Beverages',
            'description' => 'Cold drinks',
        ]);

        $catResponse->assertCreated()
            ->assertJsonPath('data.slug', 'beverages');

        $categoryId = $catResponse->json('data.id');

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        $productResponse = $this->post('/api/products', [
            'name' => 'Sting',
            'category_id' => $categoryId,
            'qty' => 20,
            'price' => 1.5,
            'image' => UploadedFile::fake()->createWithContent('sting.png', $tinyPng),
        ]);

        $productResponse->assertCreated()
            ->assertJsonPath('data.name', 'Sting')
            ->assertJsonPath('data.qty', 20);

        $productId = $productResponse->json('data.id');

        $this->getJson('/api/products?search=sting&category_id='.$categoryId)
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $this->putJson("/api/products/{$productId}", [
            'price' => 1.75,
            'qty' => 25,
        ])->assertOk()
            ->assertJsonPath('data.qty', 25);
    }

    public function test_customer_cart_checkout_and_order_cancellation_flow(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'phone' => '098765432',
            'address' => 'Phnom Penh',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $category = Category::create([
            'name' => 'Drinks',
            'slug' => 'drinks',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Sting',
            'slug' => 'sting',
            'price' => 1.50,
            'qty' => 10,
            'is_active' => true,
        ]);

        Sanctum::actingAs($customer);

        // Exceeding stock fails
        $this->postJson('/api/cart', [
            'product_id' => $product->id,
            'qty' => 15,
        ])->assertStatus(422);

        // Add valid quantity
        $this->postJson('/api/cart', [
            'product_id' => $product->id,
            'qty' => 4,
        ])->assertCreated()
            ->assertJsonPath('data.total_qty', 4)
            ->assertJsonPath('data.total_amount', '6.00');

        // Checkout from cart
        $orderRes = $this->postJson('/api/orders', [
            'payment_method' => 'cod',
        ]);

        $orderRes->assertCreated()
            ->assertJsonPath('data.total_amount', '6.00')
            ->assertJsonPath('data.status', 'pending');

        $orderId = $orderRes->json('data.id');

        // Stock decremented and cart cleared
        $this->assertEquals(6, $product->fresh()->qty);
        $this->getJson('/api/cart')->assertOk()->assertJsonPath('data.total_qty', 0);

        // Customer cancels pending order -> stock restored
        $this->postJson("/api/orders/{$orderId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertEquals(10, $product->fresh()->qty);

        // Admin updates order status
        Sanctum::actingAs($admin);
        $this->patchJson("/api/orders/{$orderId}/status", [
            'payment_status' => 'refunded',
        ])->assertOk()
            ->assertJsonPath('data.payment_status', 'refunded');
    }
}
