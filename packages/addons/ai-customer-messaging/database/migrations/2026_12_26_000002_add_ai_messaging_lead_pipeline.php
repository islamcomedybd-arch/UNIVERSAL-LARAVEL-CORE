<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messaging_conversations', function (Blueprint $table): void {
            $table->string('lead_stage', 24)->default('new')->index();
            $table->string('lead_source', 64)->nullable();
            $table->decimal('lead_value', 14, 2)->nullable();
            $table->char('lead_currency', 3)->default('BDT');
            $table->text('lead_notes')->nullable();
            $table->timestamp('lead_converted_at')->nullable();
            $table->timestamp('lead_lost_at')->nullable();
            $table->index(['tenant_id', 'lead_stage', 'last_message_at'], 'ai_msg_leads_pipeline_idx');
        });

        Schema::create('ai_messaging_lead_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('activity_type', 32);
            $table->string('previous_stage', 24)->nullable();
            $table->string('new_stage', 24)->nullable();
            $table->decimal('previous_value', 14, 2)->nullable();
            $table->decimal('new_value', 14, 2)->nullable();
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'conversation_id', 'created_at'], 'ai_msg_lead_activity_timeline_idx');
            $table->foreign(['conversation_id', 'tenant_id'], 'ai_msg_lead_activity_conversation_tenant_fk')
                ->references(['id', 'tenant_id'])->on('ai_messaging_conversations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messaging_lead_activities');
        Schema::table('ai_messaging_conversations', function (Blueprint $table): void {
            $table->dropIndex('ai_msg_leads_pipeline_idx');
            $table->dropIndex(['lead_stage']);
            $table->dropColumn([
                'lead_stage',
                'lead_source',
                'lead_value',
                'lead_currency',
                'lead_notes',
                'lead_converted_at',
                'lead_lost_at',
            ]);
        });
    }
};
