<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        if (! $request->user('sanctum') && ! $request->user()) {
            abort(401, 'Unauthenticated.');
        }

        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,gif,pdf|max:5120',
            'folder' => 'nullable|in:logos,banners,posters,rulebooks,proofs',
        ]);

        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            return response()->json(['message' => 'Uploaded file is invalid.'], 422);
        }

        $folder = $request->input('folder', 'general');
        $path = $file->store("uploads/{$folder}", 'public');
        $url = asset("storage/{$path}");

        return response()->json([
            'url' => $url,
            'path' => $path,
            'data' => [
                'url' => $url,
                'path' => $path,
            ],
        ], 201);
    }
}
