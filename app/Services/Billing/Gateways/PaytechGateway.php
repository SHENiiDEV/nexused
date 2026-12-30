<?php

namespace App\Services\Billing\Gateways;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaytechGateway implements PaymentGatewayInterface
{
    /**
     * The value shipped in .env.example. Anyone can sign a webhook with it.
     */
    protected const EXAMPLE_SIGNING_KEY = 'your_shop_signing_key';

    protected string $apiUrl;

    protected ?string $apiKey;

    protected string $signingKey;

    protected string $paymentMethod;

    protected string $currency;

    protected bool $sandbox;

    public function __construct()
    {
        $this->sandbox = (bool) config('services.paytech.sandbox', true);
        $defaultUrl = $this->sandbox ? 'https://engine-sandbox.pay.tech' : 'https://engine.pay.tech';

        $this->apiUrl = rtrim((string) (config('services.paytech.api_url') ?: $defaultUrl), '/');
        $this->apiKey = config('services.paytech.api_key');
        $this->signingKey = (string) (config('services.paytech.signing_key') ?: '');
        $this->paymentMethod = (string) (config('services.paytech.payment_method') ?: 'BASIC_CARD');
        $this->currency = (string) (config('services.paytech.currency') ?: 'EUR');
    }

    public function getName(): string
    {
        return 'paytech';
    }

    /**
     * Initiate payment flow with Paytech Gateway API (POST /api/v1/payments).
     */
    public function initiatePayment(Transaction $transaction, array $params = []): array
    {
        $paymentId = null;
        $redirectUrl = null;

        if (! empty($this->apiKey)) {
            try {
                $siteUrl = rtrim((string) config('app.url'), '/');
                $returnUrl = "{$siteUrl}/payment/return?ref=".urlencode($transaction->transaction_ref);
                $webhookUrl = "{$siteUrl}/webhooks/paytech";

                $user = $transaction->user;
                $userNames = explode(' ', trim($user?->name ?? 'Customer Student'), 2);
                $firstName = $userNames[0] ?: 'Student';
                $lastName = $userNames[1] ?? 'Learner';

                $phone = $this->normalizePhone($user?->phone);

                $customer = array_filter([
                    'referenceId' => (string) ($user?->id ?? '1'),
                    'firstName' => $firstName,
                    'lastName' => $lastName,
                    'email' => (string) ($user?->email ?? 'customer@nexused.co.uk'),
                    'phone' => $phone,
                    'ip' => request()?->ip(),
                ], static fn ($value) => $value !== null && $value !== '');

                $billingAddress = array_filter([
                    'addressLine1' => $user?->address_street ?: '20 Wenlock Road',
                    'city' => $user?->address_city ?: 'London',
                    'countryCode' => $this->normalizeCountryCode($user?->address_country),
                    'postalCode' => $user?->address_postcode ?: 'N1 7GU',
                ], static fn ($value) => $value !== null && $value !== '');

                $payload = [
                    'referenceId' => $transaction->transaction_ref,
                    'paymentType' => 'DEPOSIT',
                    'paymentMethod' => $params['payment_method'] ?? $this->paymentMethod,
                    'amount' => round((float) $transaction->amount, 2),
                    'currency' => $transaction->currency ?: $this->currency,
                    'description' => $transaction->metadata['plan_title']
                        ?? $transaction->metadata['course_title']
                        ?? 'NexusEd Course Enrollment',
                    'customer' => $customer,
                    'billingAddress' => $billingAddress,
                    'returnUrl' => $returnUrl,
                    'webhookUrl' => $webhookUrl,
                ];

                $response = Http::timeout(15)
                    ->withToken($this->apiKey)
                    ->acceptJson()
                    ->asJson()
                    ->post("{$this->apiUrl}/api/v1/payments", $payload);

                if ($response->successful()) {
                    $result = $response->json('result') ?? [];
                    $paymentId = $result['id'] ?? null;
                    $redirectUrl = $result['redirectUrl'] ?? null;

                    if ($paymentId) {
                        $metadata = $transaction->metadata ?? [];
                        $metadata['paytech_payment_id'] = $paymentId;
                        $metadata['paytech_redirect_url'] = $redirectUrl;
                        $transaction->metadata = $metadata;
                        $transaction->save();
                    }

                    Log::info('[PaytechGateway] Payment created', [
                        'ref' => $transaction->transaction_ref,
                        'payment_id' => $paymentId,
                        'state' => $result['state'] ?? null,
                    ]);
                } else {
                    Log::error('[PaytechGateway] Payment creation failed', [
                        'ref' => $transaction->transaction_ref,
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('[PaytechGateway] API exception: '.$e->getMessage(), [
                    'ref' => $transaction->transaction_ref,
                ]);
            }
        }

        if (! $redirectUrl && MockGateway::isEnabled()) {
            $redirectUrl = route('checkout.process', [
                'gateway' => 'paytech',
                'ref' => $transaction->transaction_ref,
            ]);
        }

        return [
            'gateway' => 'paytech',
            'flow' => 'redirect',
            'payment_id' => $paymentId,
            'redirect_url' => $redirectUrl,
            'hppUrl' => $redirectUrl,
            'transaction_ref' => $transaction->transaction_ref,
            'amount' => $transaction->amount,
            'currency' => $transaction->currency,
        ];
    }

    /**
     * Fetch payment details from Paytech (GET /api/v1/payments/{id}).
     *
     * @return array<string, mixed>|null
     */
    public function getPayment(string $paymentId): ?array
    {
        if (empty($this->apiKey)) {
            return null;
        }

        try {
            $response = Http::timeout(15)
                ->withToken($this->apiKey)
                ->acceptJson()
                ->get("{$this->apiUrl}/api/v1/payments/{$paymentId}");

            if ($response->successful()) {
                return $response->json('result') ?? $response->json();
            }

            Log::warning('[PaytechGateway] Failed to fetch payment', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
            ]);
        } catch (\Throwable $e) {
            Log::error('[PaytechGateway] getPayment exception: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Verify Paytech webhook HMAC-SHA256 Signature header.
     */
    public function verifySignature(Request $request): bool
    {
        $signature = (string) ($request->header('Signature') ?: $request->header('X-Signature') ?: '');

        if ($signature === '' || in_array($this->signingKey, ['', self::EXAMPLE_SIGNING_KEY], true)) {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $this->signingKey);

        return hash_equals(strtolower($expected), strtolower($signature));
    }

    /**
     * Process incoming Paytech webhook payload.
     *
     * @return array{
     *     status: 'completed'|'failed'|'pending',
     *     transaction_ref: string,
     *     amount: float,
     *     currency: string,
     *     metadata: array<string, mixed>
     * }
     */
    public function processWebhook(Request $request): array
    {
        $data = $request->all();
        $paymentId = (string) ($data['id'] ?? '');
        $referenceId = (string) ($data['referenceId'] ?? '');

        if ($referenceId === '' && $paymentId !== '') {
            $matched = Transaction::where('payment_gateway', 'paytech')
                ->where('metadata->paytech_payment_id', $paymentId)
                ->first();

            if ($matched) {
                $referenceId = $matched->transaction_ref;
            }
        }

        $state = strtoupper((string) ($data['state'] ?? 'PENDING'));

        $status = match ($state) {
            'COMPLETED', 'AUTHORIZED' => 'completed',
            'DECLINED', 'CANCELLED', 'ERROR' => 'failed',
            default => 'pending',
        };

        return [
            'status' => $status,
            'transaction_ref' => $referenceId,
            'amount' => (float) ($data['amount'] ?? 0),
            'currency' => (string) ($data['currency'] ?? $this->currency),
            'metadata' => [
                'paytech_payment_id' => $paymentId,
                'state' => $state,
                'payment_type' => $data['paymentType'] ?? null,
                'payment_method' => $data['paymentMethod'] ?? null,
                'error_code' => $data['errorCode'] ?? null,
                'error_message' => $data['errorMessage'] ?? null,
            ],
        ];
    }

    /**
     * Refund a Paytech payment via POST /api/v1/payments (paymentType = REFUND).
     */
    public function refund(Transaction $transaction, float $amount): bool
    {
        $parentPaymentId = $transaction->metadata['paytech_payment_id'] ?? null;

        if (empty($this->apiKey) || empty($parentPaymentId)) {
            return false;
        }

        try {
            $response = Http::timeout(15)
                ->withToken($this->apiKey)
                ->acceptJson()
                ->asJson()
                ->post("{$this->apiUrl}/api/v1/payments", [
                    'referenceId' => $transaction->transaction_ref.'-REFUND',
                    'paymentType' => 'REFUND',
                    'parentPaymentId' => $parentPaymentId,
                    'amount' => round($amount, 2),
                    'currency' => $transaction->currency ?: $this->currency,
                ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::error('[PaytechGateway] Refund exception: '.$e->getMessage(), [
                'ref' => $transaction->transaction_ref,
            ]);

            return false;
        }
    }

    /**
     * Format phone number to Paytech's required "\\d+ \\d+" pattern (e.g. "371 20000000").
     */
    protected function normalizePhone(?string $phone): string
    {
        $cleaned = trim((string) preg_replace('/[^\d\s]/', '', (string) $phone));
        $cleaned = (string) preg_replace('/\s+/', ' ', $cleaned);

        if (preg_match('/^\d+\s\d+$/', $cleaned)) {
            return $cleaned;
        }

        $digits = (string) preg_replace('/\D/', '', $cleaned);
        if (strlen($digits) < 5) {
            return '44 7476928624';
        }

        $threeDigitCodes = ['351', '352', '353', '354', '355', '356', '357', '358', '359', '370', '371', '372', '373', '374', '375', '376', '377', '378', '380', '381', '382', '385', '386', '387', '389', '420', '421', '423', '971', '972', '973', '974'];
        $prefixLen = 2;

        if (in_array(substr($digits, 0, 3), $threeDigitCodes, true) && strlen($digits) > 3) {
            $prefixLen = 3;
        } elseif (in_array($digits[0], ['1', '7'], true)) {
            $prefixLen = 1;
        }

        return substr($digits, 0, $prefixLen).' '.substr($digits, $prefixLen);
    }

    /**
     * Normalize country name or code to ISO 3166-1 alpha-2.
     */
    protected function normalizeCountryCode(?string $country): string
    {
        $trimmed = trim((string) $country);
        if ($trimmed === '') {
            return 'GB';
        }

        if (preg_match('/^[A-Za-z]{2}$/', $trimmed)) {
            return strtoupper($trimmed);
        }

        $map = [
            'austria' => 'AT',
            'belgium' => 'BE',
            'bulgaria' => 'BG',
            'canada' => 'CA',
            'croatia' => 'HR',
            'cyprus' => 'CY',
            'czech republic' => 'CZ',
            'czechia' => 'CZ',
            'denmark' => 'DK',
            'estonia' => 'EE',
            'finland' => 'FI',
            'france' => 'FR',
            'germany' => 'DE',
            'greece' => 'GR',
            'hungary' => 'HU',
            'iceland' => 'IS',
            'ireland' => 'IE',
            'italy' => 'IT',
            'latvia' => 'LV',
            'lithuania' => 'LT',
            'luxembourg' => 'LU',
            'malta' => 'MT',
            'netherlands' => 'NL',
            'norway' => 'NO',
            'poland' => 'PL',
            'portugal' => 'PT',
            'romania' => 'RO',
            'slovakia' => 'SK',
            'slovenia' => 'SI',
            'spain' => 'ES',
            'sweden' => 'SE',
            'switzerland' => 'CH',
            'ukraine' => 'UA',
            'united arab emirates' => 'AE',
            'united kingdom' => 'GB',
            'uk' => 'GB',
            'great britain' => 'GB',
            'united states' => 'US',
            'usa' => 'US',
            'united states of america' => 'US',
        ];

        return $map[strtolower($trimmed)] ?? 'GB';
    }
}
