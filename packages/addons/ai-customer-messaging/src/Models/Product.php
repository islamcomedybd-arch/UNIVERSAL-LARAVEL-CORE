<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Models;

use Illuminate\Database\Eloquent\Model;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class Product extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'ai_messaging_products';
    protected $fillable = ['external_product_id', 'name', 'description', 'price', 'currency', 'product_url', 'availability', 'last_synced_at'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'last_synced_at' => 'immutable_datetime'];
    }
}