<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Product images are streamed from storage, so no symlink is needed (Windows friendly).
Route::get('media/products/{file}', function (string $file) {
    $path = "products/{$file}";
    abort_unless(Storage::disk('public')->exists($path), 404);

    return Storage::disk('public')->response($path, null, ['Cache-Control' => 'public, max-age=31536000, immutable']);
})->where('file', '[A-Za-z0-9\-]+\.(webp|png)')->withoutMiddleware('web');

// Everything else is the React application (built into public/spa).
Route::get('{any?}', function () {
    $index = public_path('spa/index.html');

    if (! is_file($index)) {
        return response('The web interface is not built. Run "npm run build" in the web folder, or use the Vite dev server.', 503)
            ->header('Content-Type', 'text/plain');
    }

    return response()->file($index, ['Cache-Control' => 'no-cache']);
})->where('any', '^(?!api|sanctum|media|up).*$');
