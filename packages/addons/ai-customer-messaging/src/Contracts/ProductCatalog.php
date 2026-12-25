<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Contracts;

interface ProductCatalog
{
    /** @return list<array{name:string,description:?string,price:?string,currency:string,url:?string,availability:string}> */
    public function search(int $tenantId, string $query, int $limit = 5): array;
}