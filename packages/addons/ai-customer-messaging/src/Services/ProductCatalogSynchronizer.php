<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ProductCatalogSynchronizer
{
    public function sync(int $tenantId, array $products): int
    {
        if ($tenantId < 1 || count($products) > 5000) {
            throw new InvalidArgumentException('A valid tenant and no more than 5,000 products are required.');
        }

        $now = now();
        $rows = [];
        foreach ($products as $product) {
            $name = trim((string) ($product['name'] ?? ''));
            $externalId = isset($product['external_product_id']) ? trim((string) $product['external_product_id']) : null;
            $price = $product['price'] ?? null;
            $currency = strtoupper((string) ($product['currency'] ?? 'BDT'));
            $availability = (string) ($product['availability'] ?? 'unknown');
            $url = $product['product_url'] ?? null;

            if ($name === '' || mb_strlen($name) > 220
                || ($externalId !== null && ($externalId === '' || mb_strlen($externalId) > 190))
                || ! preg_match('/^[A-Z]{3}$/', $currency)
                || ! in_array($availability, ['in_stock', 'out_of_stock', 'preorder', 'unknown', 'hidden'], true)
                || ($price !== null && (! is_numeric($price) || (float) $price < 0))
                || ($url !== null && (! is_string($url) || ! str_starts_with($url, 'https://')))) {
                throw new InvalidArgumentException('A product contains invalid name, identifier, price, currency, availability or URL data.');
            }

            $rows[] = [
                'tenant_id' => $tenantId,
                'external_product_id' => $externalId,
                'name' => $name,
                'description' => isset($product['description']) ? mb_substr((string) $product['description'], 0, 10000) : null,
                'price' => $price,
                'currency' => $currency,
                'product_url' => $url,
                'availability' => $availability,
                'last_synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('ai_messaging_products')->upsert(
                $chunk,
                ['tenant_id', 'external_product_id'],
                ['name', 'description', 'price', 'currency', 'product_url', 'availability', 'last_synced_at', 'updated_at'],
            );
        }

        return count($rows);
    }
}