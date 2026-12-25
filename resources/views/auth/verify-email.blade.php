<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify email</title>
</head>
<body>
<main>
    <h1>Verify your email</h1>
    @if (session('status') === 'verification-link-sent')
        <p role="status">A new verification link has been sent.</p>
    @endif
    <p>Verify your email address to continue.</p>
    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit">Resend verification email</button>
    </form>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
</main>
</body>
</html>
