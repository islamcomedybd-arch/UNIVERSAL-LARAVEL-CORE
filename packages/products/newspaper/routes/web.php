<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Universal\Newspaper\Http\Controllers\ArticleController;
use Universal\Newspaper\Http\Controllers\NewsroomController;
use Universal\Newspaper\Http\Controllers\TenantSelectionController;

Route::prefix('newsroom')
    ->name('newspaper.')
    ->middleware(['web', 'auth', 'verified'])
    ->group(function (): void {
        Route::get('/select-tenant', [TenantSelectionController::class, 'index'])
            ->name('tenant.select');
        Route::post('/select-tenant', [TenantSelectionController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('tenant.select.store');

        Route::middleware('newspaper.tenant')->group(function (): void {
            Route::get('/', [NewsroomController::class, 'index'])
                ->middleware('newspaper.permission:newspaper.editorial.view')
                ->name('newsroom');

            Route::get('/articles/create', [ArticleController::class, 'create'])
                ->middleware('newspaper.permission:newspaper.articles.create')
                ->name('articles.create');
            Route::post('/articles', [ArticleController::class, 'store'])
                ->middleware('newspaper.permission:newspaper.articles.create')
                ->middleware('throttle:30,1')
                ->name('articles.store');
            Route::get('/articles/{article}/edit', [ArticleController::class, 'edit'])
                ->middleware('newspaper.permission:newspaper.articles.edit')
                ->name('articles.edit');
            Route::put('/articles/{article}', [ArticleController::class, 'update'])
                ->middleware('newspaper.permission:newspaper.articles.edit')
                ->middleware('throttle:30,1')
                ->name('articles.update');
            Route::post('/articles/{article}/submit', [ArticleController::class, 'submit'])
                ->middleware('newspaper.permission:newspaper.articles.submit')
                ->name('articles.submit');
            Route::post('/articles/{article}/review', [ArticleController::class, 'review'])
                ->middleware('newspaper.permission:newspaper.articles.review')
                ->name('articles.review');
            Route::post('/articles/{article}/schedule', [ArticleController::class, 'schedule'])
                ->middleware('newspaper.permission:newspaper.articles.publish')
                ->name('articles.schedule');
            Route::post('/articles/{article}/publish', [ArticleController::class, 'publish'])
                ->middleware('newspaper.permission:newspaper.articles.publish')
                ->name('articles.publish');
            Route::post('/articles/{article}/archive', [ArticleController::class, 'archive'])
                ->middleware('newspaper.permission:newspaper.articles.archive')
                ->name('articles.archive');
        });
    });
