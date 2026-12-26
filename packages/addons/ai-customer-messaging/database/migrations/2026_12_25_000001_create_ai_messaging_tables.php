<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_messaging_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('label', 120);
            $table->string('external_account_id', 190)->nullable();
            $table->text('credentials_ciphertext')->nullable();
            $table->string('webhook_secret_hash', 64)->nullable();
            $table->boolean('is_enabled')->default(false)->index();
            $table->json('settings')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
            $table->unique(['id', 'tenant_id'], 'ai_msg_channels_id_tenant_unique');
            $table->unique(['tenant_id', 'provider', 'external_account_id'], 'ai_msg_channels_account_unique');
            $table->index(['tenant_id', 'provider', 'is_enabled']);
        });

        Schema::create('ai_messaging_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('channel_id');
            $table->string('external_contact_id', 190);
            $table->string('customer_name', 190)->nullable();
            $table->string('customer_email', 190)->nullable();
            $table->string('status', 24)->default('open')->index();
            $table->boolean('follow_up_opt_in')->default(false);
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('last_customer_message_at')->nullable();
            $table->timestamp('last_ai_reply_at')->nullable();
            $table->timestamp('ai_processing_until')->nullable()->index();
            $table->json('context')->nullable();
            $table->timestamps();
            $table->unique(['id', 'tenant_id'], 'ai_msg_conversations_id_tenant_unique');
            $table->unique(['tenant_id', 'channel_id', 'external_contact_id'], 'ai_msg_conversations_contact_unique');
            $table->index(['tenant_id', 'status', 'last_message_at']);
            $table->foreign(['channel_id', 'tenant_id'], 'ai_msg_conversations_channel_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('ai_messaging_channels')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'assigned_user_id'], 'ai_msg_conversations_assignee_tenant_foreign')
                ->references(['tenant_id', 'user_id'])->on('user_tenants')->restrictOnDelete();
        });

        Schema::create('ai_messaging_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('conversation_id');
            $table->string('direction', 12);
            $table->string('provider_message_id', 190)->nullable();
            $table->string('message_type', 24)->default('text');
            $table->longText('body')->nullable();
            $table->json('metadata')->nullable();
            $table->string('delivery_status', 24)->default('received')->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'conversation_id', 'created_at']);
            $table->unique(['tenant_id', 'provider_message_id'], 'ai_msg_provider_message_unique');
            $table->foreign(['conversation_id', 'tenant_id'], 'ai_msg_messages_conversation_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('ai_messaging_conversations')->cascadeOnDelete();
        });

        Schema::create('ai_messaging_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('external_product_id', 190)->nullable();
            $table->string('name', 220);
            $table->text('description')->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->string('currency', 3)->default('BDT');
            $table->string('product_url', 2048)->nullable();
            $table->string('availability', 24)->default('unknown');
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['id', 'tenant_id'], 'ai_msg_products_id_tenant_unique');
            $table->unique(['tenant_id', 'external_product_id'], 'ai_msg_products_external_unique');
            $table->index(['tenant_id', 'name'], 'ai_msg_products_tenant_name_index');
        });

        Schema::create('ai_messaging_followups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('conversation_id');
            $table->timestamp('due_at')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('idempotency_key', 100);
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->foreign(['conversation_id', 'tenant_id'], 'ai_msg_followups_conversation_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('ai_messaging_conversations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messaging_followups');
        Schema::dropIfExists('ai_messaging_products');
        Schema::dropIfExists('ai_messaging_messages');
        Schema::dropIfExists('ai_messaging_conversations');
        Schema::dropIfExists('ai_messaging_channels');
    }
};