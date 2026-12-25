<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_platform_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('active_product_id')->nullable();
            $table->timestamps();
        });

        DB::table('core_platform_state')->insert([
            'id' => 1,
            'active_product_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('core_platform_state', function (Blueprint $table): void {
            $table->foreign('active_product_id')->references('extension_id')->on('core_extensions')->nullOnDelete();
        });

        Schema::create('core_product_installations', function (Blueprint $table): void {
            $table->id();
            $table->string('extension_id')->unique();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->foreign('extension_id')->references('extension_id')->on('core_extensions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_product_installations');
        Schema::dropIfExists('core_platform_state');
    }
};
