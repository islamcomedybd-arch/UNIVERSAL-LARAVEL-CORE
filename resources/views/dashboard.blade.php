<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard</title>
</head>
<body>
<main>
    <h1>Dashboard</h1>
    <p>Signed in as {{ auth()->user()->name }}.</p>
    @if (app(\Universal\Core\Authorization\PlatformOperatorAccess::class)->allows(auth()->user()))
        <p><a href="{{ route('extensions.index') }}">Extension manager</a></p>
    @endif
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
</main>
</body>
</html>
