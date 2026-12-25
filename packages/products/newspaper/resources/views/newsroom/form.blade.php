@extends('newspaper::layouts.app')

@section('title', $editing ? 'Edit article' : 'New article')

@section('content')
    <div class="toolbar" style="justify-content:space-between">
        <div>
            <h1>{{ $editing ? 'Edit article' : 'Create article' }}</h1>
            <p class="muted">Save a draft first. Submit it when the story is ready for editorial review.</p>
        </div>
        <a class="button secondary" href="{{ route('newspaper.newsroom') }}">Back to newsroom</a>
    </div>

    <section class="panel">
        <form method="POST" action="{{ $editing ? route('newspaper.articles.update', $article) : route('newspaper.articles.store') }}">
            @csrf
            @if ($editing) @method('PUT') @endif

            <label for="section_id">News section</label>
            <select id="section_id" name="section_id" required>
                <option value="">Choose section</option>
                @foreach ($sections as $section)
                    <option value="{{ $section->id }}" @selected((string) old('section_id', $article->section_id) === (string) $section->id)>{{ $section->name }}</option>
                @endforeach
            </select>

            <label for="title">Headline</label>
            <input id="title" name="title" maxlength="220" value="{{ old('title', $article->title) }}" required>

            <label for="subtitle">Subtitle</label>
            <input id="subtitle" name="subtitle" maxlength="300" value="{{ old('subtitle', $article->subtitle) }}">

            <label for="excerpt">Short summary</label>
            <textarea id="excerpt" name="excerpt" rows="3" style="min-height:90px">{{ old('excerpt', $article->excerpt) }}</textarea>

            <label for="body">Article body</label>
            <textarea id="body" name="body" required>{{ old('body', $article->body) }}</textarea>

            <div class="grid">
                <div>
                    <label for="seo_title">SEO title</label>
                    <input id="seo_title" name="seo_title" maxlength="220" value="{{ old('seo_title', $article->seo_title) }}">
                </div>
                <div>
                    <label for="seo_description">SEO description</label>
                    <input id="seo_description" name="seo_description" maxlength="320" value="{{ old('seo_description', $article->seo_description) }}">
                </div>
            </div>

            <div class="grid">
                <label><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" style="width:auto" @checked(old('is_featured', $article->is_featured))> Feature this article</label>
                <label><input type="hidden" name="comments_enabled" value="0"><input type="checkbox" name="comments_enabled" value="1" style="width:auto" @checked(old('comments_enabled', $article->exists ? $article->comments_enabled : true))> Allow comments</label>
            </div>

            @if ($editing)
                <label for="change_note">Revision note (optional)</label>
                <input id="change_note" name="change_note" maxlength="500" placeholder="What changed in this version?">
            @endif

            <div class="toolbar" style="margin-top:22px">
                <button type="submit">{{ $editing ? 'Save changes' : 'Save draft' }}</button>
                <a class="button secondary" href="{{ route('newspaper.newsroom') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
