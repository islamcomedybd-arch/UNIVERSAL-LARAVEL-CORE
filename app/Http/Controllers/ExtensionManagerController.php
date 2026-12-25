<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Universal\Core\Extensions\ExtensionArchiveInstaller;
use Universal\Core\Extensions\ExtensionManifest;

final class ExtensionManagerController extends Controller
{
    public function index()
    {
        return view('extensions.index', [
            'extensions' => DB::table('core_extensions')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, ExtensionArchiveInstaller $installer): RedirectResponse
    {
        $maximumBytes = (int) config('universal-core.extensions.maximum_artifact_bytes', 52428800);
        $validated = $request->validate([
            'archive' => ['required', 'file', 'extensions:zip', 'max:'.(int) ceil($maximumBytes / 1024)],
            'signature_envelope' => ['required', 'string', 'max:16384'],
        ]);

        $archivePath = $request->file('archive')->getRealPath();

        if (! is_string($archivePath)) {
            throw new RuntimeException('The uploaded extension archive could not be read.');
        }

        try {
            /** @var ExtensionManifest $manifest */
            $manifest = $installer->install($archivePath, $validated['signature_envelope']);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw ValidationException::withMessages(['archive' => $exception->getMessage()]);
        }

        return to_route('extensions.index')
            ->with('status', "Verified [{$manifest->id}] and staged it as discovered. Package code has not been executed.");
    }
}
