<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer;

use OxidNova\MerchantSdk\Api\Catalog;
use OxidNova\MerchantSdk\Problem\NotFound;

/**
 * A product of the platform catalog, as the application shows it. The application reads it through the
 * merchant SDK at each request (scope "catalog:read") and keeps no copy.
 */
final readonly class ProductView
{
    private const string PATH = '/products/';

    public function __construct(private Catalog $catalog)
    {
    }

    /**
     * @return string|null the SKU in a path "/products/<sku>"; null for each other path
     */
    public static function skuOf(string $path): ?string
    {
        $sku = str_starts_with($path, self::PATH) ? substr($path, strlen(self::PATH)) : '';

        return $sku === '' || str_contains($sku, '/') ? null : rawurldecode($sku);
    }

    /**
     * @return array<string, mixed>|null null when the platform does not have the product
     */
    public function fields(string $sku): ?array
    {
        try {
            $product = $this->catalog->product($sku);
        } catch (NotFound) {
            return null;
        }

        return [
            'sku' => $product->sku,
            'active' => $product->active,
            'name' => $product->name,
            'categories' => $product->categories,
            'updated_at' => $product->updatedAt,
        ];
    }
}
