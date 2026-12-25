<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newspaper_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['id', 'tenant_id'], 'newspaper_sections_id_tenant_unique');
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'parent_id', 'sort_order']);
            $table->foreign(['parent_id', 'tenant_id'], 'newspaper_sections_parent_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('newspaper_sections')->restrictOnDelete();
        });

        Schema::create('newspaper_articles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('section_id');
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('editor_id')->nullable();
            $table->string('title', 220);
            $table->string('slug', 240);
            $table->string('subtitle', 300)->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->string('status', 24)->default('draft')->index();
            $table->string('featured_image')->nullable();
            $table->string('seo_title', 220)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('comments_enabled')->default(true);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['id', 'tenant_id'], 'newspaper_articles_id_tenant_unique');
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'status', 'published_at']);
            $table->index(['tenant_id', 'section_id', 'status']);
            $table->foreign(['section_id', 'tenant_id'], 'newspaper_articles_section_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('newspaper_sections')->restrictOnDelete();
            $table->foreign(['tenant_id', 'author_id'], 'newspaper_articles_author_tenant_foreign')
                ->references(['tenant_id', 'user_id'])->on('user_tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'editor_id'], 'newspaper_articles_editor_tenant_foreign')
                ->references(['tenant_id', 'user_id'])->on('user_tenants')->restrictOnDelete();
        });

        Schema::create('newspaper_article_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('article_id');
            $table->unsignedBigInteger('editor_id');
            $table->string('title', 220);
            $table->string('subtitle', 300)->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->string('change_note', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'article_id', 'created_at']);
            $table->foreign(['article_id', 'tenant_id'], 'newspaper_revisions_article_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('newspaper_articles')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'editor_id'], 'newspaper_revisions_editor_tenant_foreign')
                ->references(['tenant_id', 'user_id'])->on('user_tenants')->restrictOnDelete();
        });

        Schema::create('newspaper_tags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('slug', 100);
            $table->timestamps();
            $table->unique(['id', 'tenant_id'], 'newspaper_tags_id_tenant_unique');
            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('newspaper_article_tag', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('article_id');
            $table->unsignedBigInteger('tag_id');
            $table->primary(['article_id', 'tag_id']);
            $table->index(['tenant_id', 'tag_id']);
            $table->foreign(['article_id', 'tenant_id'], 'newspaper_article_tag_article_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('newspaper_articles')->cascadeOnDelete();
            $table->foreign(['tag_id', 'tenant_id'], 'newspaper_article_tag_tag_tenant_foreign')
                ->references(['id', 'tenant_id'])->on('newspaper_tags')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newspaper_article_tag');
        Schema::dropIfExists('newspaper_tags');
        Schema::dropIfExists('newspaper_article_revisions');
        Schema::dropIfExists('newspaper_articles');
        Schema::dropIfExists('newspaper_sections');
    }
};
