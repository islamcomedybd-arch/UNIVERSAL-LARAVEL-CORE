<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset password</title>
</head>
<body>
<main>
    <h1>Reset password</h1>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
        @error('email') <p role="alert">{{ $message }}</p> @enderror
        <button type="submit">Send reset link</button>
    </form>
    <a href="{{ route('login') }}">Back to sign in</a>
</main>
</body>
</html>
