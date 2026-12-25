<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_backups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('driver', 80);
            $table->string('disk', 80);
            $table->text('path');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->string('scope', 16);
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 24)->index();
            $table->json('metadata')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['scope', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('core_backup_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('backup_id')->index();
            $table->string('action', 32);
            $table->string('status', 24);
            $table->string('operator_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['backup_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_backup_operations');
        Schema::dropIfExists('core_backups');
    }
};
