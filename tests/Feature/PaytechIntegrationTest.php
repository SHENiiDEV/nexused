<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Billing\Gateways\PaytechGateway;
use App\Services\Billing\PaymentGatewayManager;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaytechIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.paytech.api_url' => 'https://engine-sandbox.pay.tech',
            'services.paytech.api_key' => 'test_shop_api_key',
            'services.paytech.signing_key' => 'test_shop_signing_key',
            'services.paytech.payment_method' => 'BASIC_CARD',
            'services.paytech.currency' => 'EUR',
            'services.paytech.sandbox' => true,
        ]);
    }

    public function test_gateway_manager_resolves_paytech_and_credit_card(): void
    {
        $manager = new PaymentGatewayManager;

        $this->assertEquals('paytech', $manager->driver('paytech')->getName());
        $this->assertEquals('paytech', $manager->driver('credit_card')->getName());
    }

    public function test_initiate_payment_creates_paytech_payment_and_returns_redirect_url(): void
    {
        Http::fake([
            'https://engine-sandbox.pay.tech/api/v1/payments' => Http::response([
                'timestamp' => '2026-12-30T08:00:00.000+00:00',
                'status' => 200,
                'result' => [
                    'id' => '91d27876e87f4b22b3ecd53924bf973d',
                    'referenceId' => 'TXN-PAYTECH-001',
                    'paymentType' => 'DEPOSIT',
                    'state' => 'CHECKOUT',
                    'paymentMethod' => 'BASIC_CARD',
                    'amount' => 29.00,
                    'currency' => 'EUR',
                    'redirectUrl' => 'https://engine-sandbox.pay.tech/checkout/91d27876e87f4b22b3ecd53924bf973d',
                ],
            ], 200),
        ]);

        $student = User::firstWhere('role', 'student');
        $course = Course::first();

        $transaction = Transaction::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'amount' => 29.00,
            'currency' => 'EUR',
            'payment_gateway' => 'paytech',
            'status' => 'pending',
            'transaction_ref' => 'TXN-PAYTECH-001',
            'metadata' => [
                'type' => 'b2c_course',
                'course_title' => $course->title,
            ],
        ]);

        $gateway = new PaytechGateway;
        $result = $gateway->initiatePayment($transaction, ['type' => 'b2c_course']);

        $this->assertEquals('paytech', $result['gateway']);
        $this->assertEquals('91d27876e87f4b22b3ecd53924bf973d', $result['payment_id']);
        $this->assertEquals(
            'https://engine-sandbox.pay.tech/checkout/91d27876e87f4b22b3ecd53924bf973d',
            $result['redirect_url']
        );

        $transaction->refresh();
        $this->assertEquals('91d27876e87f4b22b3ecd53924bf973d', $transaction->metadata['paytech_payment_id']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://engine-sandbox.pay.tech/api/v1/payments'
                && $request->hasHeader('Authorization', 'Bearer test_shop_api_key')
                && $request['referenceId'] === 'TXN-PAYTECH-001'
                && $request['paymentType'] === 'DEPOSIT'
                && $request['paymentMethod'] === 'BASIC_CARD'
                && (float) $request['amount'] === 29.00
                && $request['currency'] === 'EUR';
        });
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $response = $this->postJson('/webhooks/paytech', [
            'id' => '9e9003d7f3324fc6828481c665d8bab5',
            'paymentType' => 'DEPOSIT',
            'state' => 'COMPLETED',
            'amount' => 29.00,
            'currency' => 'EUR',
        ], [
            'Signature' => 'invalid_signature',
        ]);

        $response->assertStatus(401);
        $response->assertJson(['error' => 'Invalid HMAC Signature']);
    }

    public function test_webhook_completes_transaction_with_valid_hmac_signature(): void
    {
        $student = User::firstWhere('role', 'student');
        $course = Course::first();

        $transaction = Transaction::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'amount' => 29.00,
            'currency' => 'EUR',
            'payment_gateway' => 'paytech',
            'status' => 'pending',
            'transaction_ref' => 'TXN-PT-COMP-'.rand(1000, 9999),
            'metadata' => [
                'paytech_payment_id' => 'pt_pay_completed_123',
            ],
        ]);

        $payload = json_encode([
            'id' => 'pt_pay_completed_123',
            'referenceId' => $transaction->transaction_ref,
            'paymentType' => 'DEPOSIT',
            'state' => 'COMPLETED',
            'paymentMethod' => 'BASIC_CARD',
            'amount' => 29.00,
            'currency' => 'EUR',
        ]);

        $signature = hash_hmac('sha256', $payload, 'test_shop_signing_key');

        $response = $this->call(
            'POST',
            '/webhooks/paytech',
            [],
            [],
            [],
            [
                'HTTP_SIGNATURE' => $signature,
                'CONTENT_TYPE' => 'application/json',
            ],
            $payload
        );

        $response->assertStatus(200);
        $transaction->refresh();
        $this->assertEquals('completed', $transaction->status);
    }

    public function test_webhook_matches_by_paytech_payment_id_when_reference_id_is_omitted(): void
    {
        $student = User::firstWhere('role', 'student');
        $course = Course::first();

        $transaction = Transaction::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'amount' => 29.00,
            'currency' => 'EUR',
            'payment_gateway' => 'paytech',
            'status' => 'pending',
            'transaction_ref' => 'TXN-PT-CANCEL-'.rand(1000, 9999),
            'metadata' => [
                'paytech_payment_id' => '9e9003d7f3324fc6828481c665d8bab5',
            ],
        ]);

        $payload = json_encode([
            'id' => '9e9003d7f3324fc6828481c665d8bab5',
            'paymentType' => 'DEPOSIT',
            'state' => 'CANCELLED',
            'paymentMethod' => 'BASIC_CARD',
            'amount' => 29.00,
            'currency' => 'EUR',
            'errorCode' => '1.04',
            'errorMessage' => 'Cancelled by Timeout',
        ]);

        $signature = hash_hmac('sha256', $payload, 'test_shop_signing_key');

        $response = $this->call(
            'POST',
            '/webhooks/paytech',
            [],
            [],
            [],
            [
                'HTTP_SIGNATURE' => $signature,
                'CONTENT_TYPE' => 'application/json',
            ],
            $payload
        );

        $response->assertStatus(200);
        $transaction->refresh();
        $this->assertEquals('failed', $transaction->status);
    }

    public function test_get_payment_and_refund_call_paytech_api(): void
    {
        Http::fake([
            'https://engine-sandbox.pay.tech/api/v1/payments/pt_123' => Http::response([
                'status' => 200,
                'result' => [
                    'id' => 'pt_123',
                    'state' => 'COMPLETED',
                    'amount' => 29.00,
                    'currency' => 'EUR',
                ],
            ], 200),
            'https://engine-sandbox.pay.tech/api/v1/payments' => Http::response([
                'status' => 200,
                'result' => [
                    'id' => 'pt_refund_456',
                    'paymentType' => 'REFUND',
                    'state' => 'COMPLETED',
                ],
            ], 200),
        ]);

        $student = User::firstWhere('role', 'student');
        $course = Course::first();
        $transaction = Transaction::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'amount' => 29.00,
            'currency' => 'EUR',
            'payment_gateway' => 'paytech',
            'status' => 'completed',
            'transaction_ref' => 'TXN-PT-REF-'.rand(1000, 9999),
            'metadata' => ['paytech_payment_id' => 'pt_123'],
        ]);

        $gateway = new PaytechGateway;
        $fetched = $gateway->getPayment('pt_123');
        $this->assertEquals('COMPLETED', $fetched['state']);

        $refunded = $gateway->refund($transaction, 29.00);
        $this->assertTrue($refunded);
    }

    public function test_checkout_forwards_apple_pay_and_google_pay_methods_to_paytech(): void
    {
        Http::fake([
            'https://engine-sandbox.pay.tech/api/v1/payments' => Http::response([
                'status' => 200,
                'result' => [
                    'id' => 'pt_wallet_789',
                    'state' => 'CHECKOUT',
                    'redirectUrl' => 'https://engine-sandbox.pay.tech/checkout/pt_wallet_789',
                ],
            ], 200),
        ]);

        $student = User::firstWhere('role', 'student');
        $course = Course::first();

        foreach (['APPLEPAY', 'GOOGLEPAY', 'BASIC_CARD'] as $method) {
            $response = $this->actingAs($student)->postJson('/checkout', [
                'course_id' => $course->id,
                'type' => 'b2c_course',
                'gateway' => 'paytech',
                'payment_method' => $method,
            ]);

            $response->assertStatus(200);
            $response->assertJsonPath('init.redirect_url', 'https://engine-sandbox.pay.tech/checkout/pt_wallet_789');

            Http::assertSent(fn ($request) => $request['paymentMethod'] === $method);
        }
    }

    public function test_initiate_payment_normalizes_country_name_and_phone_for_paytech(): void
    {
        Http::fake([
            'https://engine-sandbox.pay.tech/api/v1/payments' => Http::response([
                'status' => 200,
                'result' => [
                    'id' => 'pt_norm_123',
                    'state' => 'CHECKOUT',
                    'redirectUrl' => 'https://engine-sandbox.pay.tech/checkout/pt_norm_123',
                ],
            ], 200),
        ]);

        $user = User::factory()->create([
            'phone' => '+37120000',
            'address_country' => 'Germany',
        ]);
        $course = Course::first();

        $transaction = Transaction::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'amount' => 39.00,
            'currency' => 'EUR',
            'payment_gateway' => 'paytech',
            'status' => 'pending',
            'transaction_ref' => 'TXN-PT-NORM-'.rand(1000, 9999),
        ]);

        $gateway = new PaytechGateway;
        $gateway->initiatePayment($transaction, ['payment_method' => 'APPLEPAY']);

        Http::assertSent(function ($request) {
            return $request['billingAddress']['countryCode'] === 'DE'
                && $request['customer']['phone'] === '371 20000';
        });
    }
}
