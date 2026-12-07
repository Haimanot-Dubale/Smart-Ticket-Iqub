<?php

use Illuminate\Support\Facades\Route;

// The built Vue app (copied to public/spa.html at deploy time). Its router uses #/ paths,
// so only the home page and a safe fallback are needed.
Route::get('/', fn () => response()->file(public_path('spa.html')));
Route::fallback(fn () => abort(404));
