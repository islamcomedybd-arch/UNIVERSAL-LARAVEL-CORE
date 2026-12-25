<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Extension manager</title>
</head>
<body>
<main>
    <h1>Extension manager</h1>
    <p><a href="{{ route('dashboard') }}">Back to dashboard</a></p>

    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif

    <section aria-labelledby="upload-heading">
        <h2 id="upload-heading">Install a signed ZIP</h2>
        <p>Packages are verified and staged as discovered. Uploading does not execute package code or run migrations.</p>
        <form method="POST" action="{{ route('extensions.store') }}" enctype="multipart/form-data">
            @csrf
            <label for="archive">Extension ZIP</label>
            <input id="archive" name="archive" type="file" accept=".zip" required>
            @error('archive')
                <p role="alert">{{ $message }}</p>
            @enderror

            <label for="signature_envelope">Detached signature envelope (JSON)</label>
            <textarea id="signature_envelope" name="signature_envelope" rows="8" required>{{ old('signature_envelope') }}</textarea>
            @error('signature_envelope')
                <p role="alert">{{ $message }}</p>
            @enderror

            <button type="submit">Verify and stage</button>
        </form>
    </section>

    <section aria-labelledby="installed-heading">
        <h2 id="installed-heading">Registered extensions</h2>
        @if ($extensions->isEmpty())
            <p>No extensions are registered.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">ID</th>
                    <th scope="col">Version</th>
                    <th scope="col">Type</th>
                    <th scope="col">Status</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($extensions as $extension)
                    <tr>
                        <td>{{ $extension->name }}</td>
                        <td>{{ $extension->extension_id }}</td>
                        <td>{{ $extension->version }}</td>
                        <td>{{ $extension->type }}</td>
                        <td>{{ $extension->status }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
</main>
</body>
</html>
