@extends('newspaper::layouts.app')

@section('title', 'Choose newsroom')

@section('content')
    <section class="panel">
        <h1>Choose your newsroom</h1>
        <p class="muted">Select an active organization where you have newsroom membership.</p>

        @if ($tenants->isEmpty())
            <p>You do not currently belong to an active newsroom. Ask an administrator to invite you.</p>
        @else
            <form method="POST" action="{{ route('newspaper.tenant.select.store') }}">
                @csrf
                <label for="tenant_id">Newsroom</label>
                <select id="tenant_id" name="tenant_id" required>
                    <option value="">Select an organization</option>
                    @foreach ($tenants as $tenant)
                        <option value="{{ $tenant->id }}" @selected((string) session('newspaper.tenant_id') === (string) $tenant->id)>{{ $tenant->name }}</option>
                    @endforeach
                </select>
                <div class="toolbar" style="margin-top:18px">
                    <button type="submit">Continue to newsroom</button>
                </div>
            </form>
        @endif
    </section>
@endsection
