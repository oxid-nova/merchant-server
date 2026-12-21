<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer;

use OxidNova\MerchantSdk\PlatformClient;
use OxidNova\MerchantSdk\Problem\NotFound;
use OxidNova\MerchantServer\StateLog\EmailDomain;

/**
 * What the application shows of the platform: a product of the catalog (scope "catalog:read") and a
 * customer (scope "customers:read"). The application reads it through the merchant SDK at each request
 * and keeps no copy.
 */
final readonly class PlatformViews
{
    public function __construct(private PlatformClient $platform)
    {
    }

    /**
     * @return array<string, mixed>|null null for a path that is not "/products/<sku>" or "/customers/<id>",
     *                                   and when the platform does not have the product or the customer
     */
    public function fields(string $path): ?array
    {
        $sku = self::keyIn($path, '/products/');
        $customerId = self::keyIn($path, '/customers/');
        try {
            return match (true) {
                $sku !== null => $this->product($sku),
                $customerId !== null => $this->customer($customerId),
                default => null,
            };
        } catch (NotFound) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function product(string $sku): array
    {
        $product = $this->platform->catalog()->product($sku);

        return [
            'sku' => $product->sku,
            'active' => $product->active,
            'name' => $product->name,
            'categories' => $product->categories,
            'updated_at' => $product->updatedAt,
        ];
    }

    /**
     * No personal data: of the e-mail address only the domain, of the addresses only their number.
     *
     * @return array<string, mixed>
     */
    private function customer(string $id): array
    {
        $customer = $this->platform->customers()->get($id);

        return [
            'id' => $customer->id,
            'email_domain' => EmailDomain::from($customer->email),
            'customer_group' => $customer->profile->customerGroup,
            'active' => $customer->active,
            'addresses' => count($customer->addresses),
        ];
    }

    /**
     * @return string|null the key in a path "<prefix><key>"; null for each other path
     */
    private static function keyIn(string $path, string $prefix): ?string
    {
        $key = str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : '';

        return $key === '' || str_contains($key, '/') ? null : rawurldecode($key);
    }
}
