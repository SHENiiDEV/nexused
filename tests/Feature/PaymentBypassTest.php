<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentBypassTest extends TestCase
{
    public function test_simulated_payment_completion_returns_404_in_production(): void
    {
        $transaction = $this->pendingTransaction();
        $this->runInProduction();

        $response = $this->actingAs($transaction->user)
            ->postJson("/checkout/transactions/{$transaction->id}/complete-mock");

        $response->assertNotFound();
        $this->assertNotPaid($transaction);
    }

    public function test_simulated_payment_completion_returns_404_for_another_users_transaction(): void
    {
        $transaction = $this->pendingTransaction();

        $response = $this->actingAs(User::factory()->create())
            ->postJson("/checkout/transactions/{$transaction->id}/complete-mock");

        $response->assertNotFound();
        $this->assertNotPaid($transaction);
    }

    public function test_simulated_payment_page_returns_404_in_production(): void
    {
        $transaction = $this->pendingTransaction();
        $this->runInProduction();

        $this->actingAs($transaction->user)
            ->get("/checkout/paytech/{$transaction->transaction_ref}")
            ->assertNotFound();
    }

    public function test_simulated_payment_page_is_shown_only_to_the_buyer(): void
    {
        $transaction = $this->pendingTransaction();
        $url = "/checkout/paytech/{$transaction->transaction_ref}";

        $this->actingAs($transaction->user)
            ->get($url)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Billing/Process')
                ->where('transaction.id', $transaction->id));

        $this->actingAs(User::factory()->create())
            ->get($url)
            ->assertNotFound();
    }

    /**
     * @param  array<string, string>  $payload
     */
    #[DataProvider('forgedSimulatedGatewayWebhooks')]
    public function test_webhook_of_a_simulated_gateway_is_rejected_in_production(
        string $gateway,
        array $payload,
        ?string $publicSecret
    ): void {
        $transaction = $this->pendingTransaction();
        $this->runInProduction();

        $body = json_encode([...$payload, 'transaction_ref' => $transaction->transaction_ref]);
        $signature = $publicSecret ? hash_hmac('sha256', $body, $publicSecret) : '';

        $response = $this->postWebhook("/webhooks/{$gateway}", $body, $signature);

        $response->assertStatus(400);
        $this->assertNotPaid($transaction);
    }

    /**
     * @return array<string, array{string, array<string, string>, ?string}>
     */
    public static function forgedSimulatedGatewayWebhooks(): array
    {
        return [
            'mock without a signature' => ['mock', ['status' => 'completed', 'sandbox_mode' => 'test'], null],
            'cardaq signed with the secret from the code' => ['cardaq', ['status' => 'settled'], 'nexus_cardaq_sec_884122'],
            'apple pay signed with the secret from the code' => ['apple_pay', ['status' => 'AUTHORIZED'], 'applepay_sec_991283'],
        ];
    }

    #[DataProvider('publiclyKnownCorefySecrets')]
    public function test_corefy_webhooks_return_401_when_the_secret_is_public(
        ?string $configuredSecret,
        string $signingSecret
    ): void {
        config([
            'services.corefy.webhook_secret' => $configuredSecret,
            'services.corefy.secret_key' => $configuredSecret,
        ]);
        $transaction = $this->pendingTransaction(['payment_gateway' => 'corefy']);

        $body = json_encode(['status' => 'completed', 'reference' => $transaction->transaction_ref]);
        $signature = hash_hmac('sha256', $body, $signingSecret);

        $this->postWebhook('/webhooks/corefy', $body, $signature)->assertUnauthorized();
        $this->postWebhook('/payments/corefy/webhook', $body, $signature)->assertUnauthorized();
        $this->assertNotPaid($transaction);
    }

    /**
     * @return array<string, array{?string, string}>
     */
    public static function publiclyKnownCorefySecrets(): array
    {
        return [
            'empty secret' => ['', ''],
            'former default from the code' => ['your_webhook_secret', 'your_webhook_secret'],
            'placeholder from .env.example' => ['whsec_xxxxxxxxxxxxxxxxxxxx', 'whsec_xxxxxxxxxxxxxxxxxxxx'],
        ];
    }

    public function test_paytech_webhook_returns_401_when_the_signing_key_is_the_example_placeholder(): void
    {
        config(['services.paytech.signing_key' => 'your_shop_signing_key']);
        $transaction = $this->pendingTransaction();

        $body = json_encode(['state' => 'COMPLETED', 'referenceId' => $transaction->transaction_ref]);
        $signature = hash_hmac('sha256', $body, 'your_shop_signing_key');

        $this->postWebhook('/webhooks/paytech', $body, $signature)->assertUnauthorized();
        $this->assertNotPaid($transaction);
    }

    public function test_checkout_rejects_a_simulated_gateway_in_production(): void
    {
        $user = User::factory()->create();
        $this->runInProduction();

        $response = $this->actingAs($user)->postJson('/checkout', [
            'course_id' => Course::first()->id,
            'type' => 'b2c_course',
            'gateway' => 'mock',
        ]);

        $response->assertJsonValidationErrors('gateway');
        $this->assertDatabaseMissing('transactions', ['user_id' => $user->id]);
    }

    public function test_checkout_rejects_a_team_license_from_an_account_without_a_company(): void
    {
        $user = User::factory()->create(['company_id' => null]);

        $response = $this->actingAs($user)->postJson('/checkout', [
            'course_id' => Course::first()->id,
            'type' => 'b2b_license',
            'gateway' => 'paytech',
            'seats' => 10,
        ]);

        $response->assertJsonValidationErrors('type');
        $this->assertDatabaseMissing('transactions', ['user_id' => $user->id]);
    }

    public function test_checkout_returns_502_when_paytech_does_not_create_the_payment_in_production(): void
    {
        config([
            'services.paytech.api_url' => 'https://engine-sandbox.pay.tech',
            'services.paytech.api_key' => 'test_shop_api_key',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://engine-sandbox.pay.tech/api/v1/payments' => Http::response(['status' => 500], 500)]);
        $user = User::factory()->create();
        $this->runInProduction();

        $response = $this->actingAs($user)->postJson('/checkout', [
            'course_id' => Course::first()->id,
            'type' => 'b2c_course',
            'gateway' => 'paytech',
        ]);

        $response->assertStatus(502);
        $response->assertJsonPath('success', false);
        $this->assertDatabaseHas('transactions', ['user_id' => $user->id, 'status' => 'failed']);
    }

    /**
     * @param  array<int, array<string, int|float>>  $extraItems
     */
    #[DataProvider('cartsThatLowerThePrice')]
    public function test_cart_checkout_rejects_items_that_lower_the_price(
        int $courseQuantity,
        array $extraItems,
        string $invalidField
    ): void {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/checkout', [
            'cart' => [
                ['id' => Course::first()->id, 'quantity' => $courseQuantity],
                ...$extraItems,
            ],
        ]);

        $response->assertJsonValidationErrors($invalidField);
        $this->assertDatabaseMissing('transactions', ['user_id' => $user->id]);
    }

    /**
     * @return array<string, array{int, array<int, array<string, int|float>>, string}>
     */
    public static function cartsThatLowerThePrice(): array
    {
        return [
            'zero quantity' => [0, [], 'cart.0.quantity'],
            'negative price' => [1, [['price' => -20.00, 'quantity' => 1]], 'cart.1.price'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function pendingTransaction(array $attributes = []): Transaction
    {
        return Transaction::create([
            'user_id' => User::factory()->create()->id,
            'course_id' => Course::first()->id,
            'amount' => 49.00,
            'currency' => 'EUR',
            'payment_gateway' => 'paytech',
            'status' => 'pending',
            'transaction_ref' => 'TXN-'.Str::upper(Str::random(12)),
            'metadata' => ['type' => 'b2c_course'],
            ...$attributes,
        ]);
    }

    /**
     * CSRF checks are skipped only in the testing environment, so they are turned off here explicitly.
     */
    private function runInProduction(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function postWebhook(string $uri, string $body, string $signature): TestResponse
    {
        return $this->call('POST', $uri, server: [
            'HTTP_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], content: $body);
    }

    private function assertNotPaid(Transaction $transaction): void
    {
        $this->assertSame('pending', $transaction->refresh()->status);
        $this->assertDatabaseMissing('enrollments', [
            'user_id' => $transaction->user_id,
            'course_id' => $transaction->course_id,
        ]);
    }
}
