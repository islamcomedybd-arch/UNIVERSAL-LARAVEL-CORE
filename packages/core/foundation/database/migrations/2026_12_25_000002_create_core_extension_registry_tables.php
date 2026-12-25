<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_extensions', function (Blueprint $table): void {
            $table->id();
            $table->string('extension_id')->unique();
            $table->string('name');
            $table->string('type', 16);
            $table->string('version', 64);
            $table->string('status', 24)->index();
            $table->text('source_path');
            $table->json('manifest');
            $table->timestamps();
        });

        Schema::create('core_extension_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('extension_id')->index();
            $table->string('action', 48);
            $table->string('from_state', 24)->nullable();
            $table->string('to_state', 24);
            $table->string('status', 24);
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['extension_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_extension_operations');
        Schema::dropIfExists('core_extensions');
    }
};
