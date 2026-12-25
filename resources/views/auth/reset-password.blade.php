<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a password</title>
</head>
<body>
<main>
    <h1>Choose a password</h1>
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input name="token" type="hidden" value="{{ $token }}">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email">
        @error('email') <p role="alert">{{ $message }}</p> @enderror
        <label for="password">New password</label>
        <input id="password" name="password" type="password" required autocomplete="new-password">
        @error('password') <p role="alert">{{ $message }}</p> @enderror
        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
        <button type="submit">Set password</button>
    </form>
</main>
</body>
</html>
