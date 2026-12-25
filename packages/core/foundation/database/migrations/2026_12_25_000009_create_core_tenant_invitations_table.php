<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_tenant_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('role_id');
            $table->string('role_permissions_hash', 64);
            $table->string('email', 255);
            $table->string('token_hash', 64)->unique();
            $table->string('invited_by');
            $table->timestamp('expires_at')->index();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign(['role_id', 'tenant_id'], 'core_tenant_invites_role_tenant_foreign')
                ->references(['id', 'tenant_id'])
                ->on('roles')
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'email', 'accepted_at', 'revoked_at'], 'core_tenant_invites_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_tenant_invitations');
    }
};
