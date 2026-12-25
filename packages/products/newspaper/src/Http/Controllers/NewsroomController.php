<?php

declare(strict_types=1);

namespace Universal\Newspaper\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Universal\Newspaper\Models\Article;

final class NewsroomController
{
    public function index(Request $request): View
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
        ]);
    }
}
