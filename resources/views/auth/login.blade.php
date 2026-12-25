<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in</title>
</head>
<body>
<main>
    <h1>Sign in</h1>
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username">
        @error('email') <p role="alert">{{ $message }}</p> @enderror
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        @error('password') <p role="alert">{{ $message }}</p> @enderror
        <label><input name="remember" type="checkbox" value="1"> Remember me</label>
        <button type="submit">Sign in</button>
    </form>
    <a href="{{ route('password.request') }}">Forgot your password?</a>
</main>
</body>
</html>
