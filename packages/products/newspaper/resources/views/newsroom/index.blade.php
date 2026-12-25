@extends('newspaper::layouts.app')

@section('title', 'Editorial desk')

@section('content')
    <div class="toolbar" style="justify-content:space-between">
        <div>
            <h1>Editorial desk</h1>
            <p class="muted">Review submissions, manage publication and track newsroom content.</p>
        </div>
        @if ($permissions['create'])
            <a class="button" href="{{ route('newspaper.articles.create') }}">＋ New article</a>
        @endif
    </div>

    <section class="panel">
        <form class="filter" method="GET" action="{{ route('newspaper.newsroom') }}">
            <label for="status">Filter by status
                <select id="status" name="status">
                    <option value="">All articles</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($selectedStatus === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Filter</button>
        </form>
    </section>

    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>Headline</th><th>Section</th><th>Author</th><th>Status</th><th>Updated</th><th>Actions</th></tr>
                </thead>
                <tbody>
                @forelse ($articles as $article)
                    <tr>
                        <td>
                            <strong>{{ $article->title }}</strong>
                            @if ($article->is_featured)<div class="muted">Featured</div>@endif
                            @if ($article->subtitle)<div class="muted">{{ $article->subtitle }}</div>@endif
                        </td>
                        <td>{{ $article->section?->name ?? '—' }}</td>
                        <td>Reporter #{{ $article->author_id }}</td>
                        <td><span class="status">{{ $article->status }}</span></td>
                        <td>{{ $article->updated_at?->format('d M Y, H:i') }}</td>
                        <td>
                            <div class="actions">
                                @if ($permissions['edit'] && in_array($article->status, ['draft', 'rejected'], true))
                                    <a class="button secondary" href="{{ route('newspaper.articles.edit', $article) }}">Edit</a>
                                @endif
                                @if ($permissions['submit'] && in_array($article->status, ['draft', 'rejected'], true))
                                    <form method="POST" action="{{ route('newspaper.articles.submit', $article) }}">@csrf<button type="submit">Submit</button></form>
                                @endif
                                @if ($permissions['review'] && $article->status === 'submitted')
                                    <form method="POST" action="{{ route('newspaper.articles.review', $article) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="approved">
                                        <input type="text" name="change_note" maxlength="500" placeholder="Editor note (optional)" aria-label="Approval note">
                                        <button type="submit">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('newspaper.articles.review', $article) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="rejected">
                                        <input type="text" name="change_note" maxlength="500" placeholder="Reason (optional)" aria-label="Rejection note">
                                        <button class="danger" type="submit">Reject</button>
                                    </form>
                                @endif
                                @if ($permissions['publish'] && $article->status === 'approved')
                                    <form method="POST" action="{{ route('newspaper.articles.publish', $article) }}">@csrf<button type="submit">Publish now</button></form>
                                    <form method="POST" action="{{ route('newspaper.articles.schedule', $article) }}">
                                        @csrf
                                        <input type="datetime-local" name="publish_at" aria-label="Scheduled publication time" required>
                                        <button class="secondary" type="submit">Schedule</button>
                                    </form>
                                @endif
                                @if ($permissions['publish'] && $article->status === 'scheduled')
                                    <form method="POST" action="{{ route('newspaper.articles.publish', $article) }}">@csrf<button type="submit">Publish when due</button></form>
                                @endif
                                @if ($permissions['archive'] && $article->status === 'published')
                                    <form method="POST" action="{{ route('newspaper.articles.archive', $article) }}">@csrf<button class="danger" type="submit">Archive</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No articles match this filter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:18px">{{ $articles->links() }}</div>
    </section>
@endsection
