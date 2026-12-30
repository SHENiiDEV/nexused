<?php

namespace App\Services\Billing;

use App\Contracts\PaymentGatewayInterface;
use App\Services\Billing\Gateways\ApplePayGateway;
use App\Services\Billing\Gateways\CardaqGateway;
use App\Services\Billing\Gateways\CorefyGateway;
use App\Services\Billing\Gateways\MockGateway;
use App\Services\Billing\Gateways\PaytechGateway;
use InvalidArgumentException;

class PaymentGatewayManager
{
    /**
     * @var array<string, PaymentGatewayInterface>
     */
    protected array $drivers = [];

    public function __construct()
    {
        $paytech = new PaytechGateway;
        $this->register('paytech', $paytech);
        $this->register('credit_card', $paytech);
        $this->register('card', $paytech);

        $corefy = new CorefyGateway;
        $this->register('corefy', $corefy);

        // These drivers never contact a payment provider, and their webhook secrets are in the source code.
        if (MockGateway::isEnabled()) {
            $this->register('cardaq', new CardaqGateway);
            $this->register('apple_pay', new ApplePayGateway);
            $this->register('mock', new MockGateway);
        }
    }

    /**
     * Get the gateway names that can be used in the current environment.
     *
     * @return array<int, string>
     */
    public function getSupportedGateways(): array
    {
        return array_keys($this->drivers);
    }

    public function register(string $name, PaymentGatewayInterface $driver): self
    {
        $this->drivers[strtolower($name)] = $driver;

        return $this;
    }

    public function driver(?string $name = null): PaymentGatewayInterface
    {
        $name = strtolower($name ?? 'credit_card');

        if ($name === 'credit_card') {
            return $this->drivers['credit_card'];
        }

        if (! isset($this->drivers[$name])) {
            throw new InvalidArgumentException("Unsupported payment gateway driver: [{$name}]");
        }

        return $this->drivers[$name];
    }

    /**
     * Get list of available active gateways - strictly Credit Card for checkout
     */
    public function getAvailableGateways(): array
    {
        return [
            [
                'id' => 'credit_card',
                'name' => 'Credit Card',
                'description' => 'Secure Visa and Mastercard processing with 3D-Secure 2.2.',
                'badge' => 'Instant & Secure',
            ],
        ];
    }
}
