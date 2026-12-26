<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_messaging_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('message_id');
            $table->string('disk', 32)->default('local');
            $table->string('path', 1024);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'conversation_id', 'created_at'], 'ai_msg_attachments_tenant_conversation_idx');
            $table->foreign(['conversation_id', 'tenant_id'], 'ai_msg_attachments_conversation_tenant_fk')
                ->references(['id', 'tenant_id'])->on('ai_messaging_conversations')->cascadeOnDelete();
            $table->foreign(['message_id', 'tenant_id'], 'ai_msg_attachments_message_tenant_fk')
                ->references(['id', 'tenant_id'])->on('ai_messaging_messages')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'uploaded_by'], 'ai_msg_attachments_uploader_tenant_fk')
                ->references(['tenant_id', 'user_id'])->on('user_tenants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messaging_attachments');
    }
};
