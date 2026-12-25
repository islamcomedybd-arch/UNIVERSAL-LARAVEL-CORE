<?php

declare(strict_types=1);

namespace Universal\Newspaper\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Universal\Core\Authorization\CoreAccess;
use Universal\Newspaper\Models\Article;

final class NewsroomController
{
    public function index(Request $request, CoreAccess $access): View
    {
        $statuses = ['draft', 'submitted', 'approved', 'rejected', 'scheduled', 'published', 'archived'];
        $status = $request->query('status');

        $articles = Article::query()
            ->with('section')
            ->when(is_string($status) && in_array($status, $statuses, true), fn ($query) => $query->where('status', $status))
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('newspaper::newsroom.index', [
            'articles' => $articles,
            'statuses' => $statuses,
            'selectedStatus' => is_string($status) && in_array($status, $statuses, true) ? $status : null,
            'permissions' => [
                'create' => $access->allows($request->user(), 'newspaper.articles.create'),
                'edit' => $access->allows($request->user(), 'newspaper.articles.edit'),
                'submit' => $access->allows($request->user(), 'newspaper.articles.submit'),
                'review' => $access->allows($request->user(), 'newspaper.articles.review'),
                'publish' => $access->allows($request->user(), 'newspaper.articles.publish'),
                'archive' => $access->allows($request->user(), 'newspaper.articles.archive'),
            ],
        ]);
    }
}
