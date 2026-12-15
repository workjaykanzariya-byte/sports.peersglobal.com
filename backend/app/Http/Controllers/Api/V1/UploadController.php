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
            'file' => 'required|file|max:5120',
            'folder' => 'nullable|in:logos,banners,posters,rulebooks,proofs,avatars,avatar,profiles,profile,photos,photo,users,user,images,media,general',
        ]);

        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            $errCode = $file ? $file->getError() : null;
            if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
                return response()->json(['message' => 'File exceeds maximum upload size (5 MB).'], 413);
            }
            return response()->json(['message' => 'Uploaded file is invalid.'], 422);
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        $mime = strtolower((string) $file->getMimeType());
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif', 'pdf'];
        $isAllowed = str_starts_with($mime, 'image/')
            || $mime === 'application/pdf'
            || ($mime === 'application/octet-stream' && in_array($ext, $allowedExt, true))
            || in_array($ext, $allowedExt, true);

        if (! $isAllowed) {
            return response()->json([
                'message' => 'Unsupported file type.',
                'errors' => ['file' => ['Only image (JPG, PNG, WEBP, GIF, HEIC) and PDF files are allowed.']],
            ], 422);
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
