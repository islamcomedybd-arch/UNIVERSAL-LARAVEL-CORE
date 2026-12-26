<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Support\Facades\DB;
use Universal\AiMessaging\Contracts\ProductCatalog;

final class TenantProductCatalog implements ProductCatalog
{
    public function search(int $tenantId, string $query, int $limit = 5): array
    {
        $terms = preg_split('/\s+/u', mb_strtolower(trim($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $builder = DB::table('ai_messaging_products')
            ->where('tenant_id', $tenantId)
            ->where('availability', '!=', 'hidden');

        if ($terms !== []) {
            $builder->where(function ($where) use ($terms): void {
                foreach (array_slice($terms, 0, 8) as $term) {
                    $escaped = addcslashes($term, '%_\\');
                    $where->orWhere('name', 'like', '%'.$escaped.'%')
                        ->orWhere('description', 'like', '%'.$escaped.'%');
                }
            });
        }

        return $builder->orderBy('name')
            ->limit(max(1, min(10, $limit)))
            ->get(['name', 'description', 'price', 'currency', 'product_url', 'availability'])
            ->map(fn ($product): array => [
                'name' => $product->name,
                'description' => $product->description,
                'price' => $product->price,
                'currency' => $product->currency,
                'url' => $product->product_url,
                'availability' => $product->availability,
            ])->all();
    }
}