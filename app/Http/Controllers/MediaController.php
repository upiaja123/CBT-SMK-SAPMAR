<?php

namespace App\Http\Controllers;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    /**
     * Upload a new media file.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Media::class);

        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,gif,mp3,wav,mp4,webm|max:10240', // max 10MB
            'mediable_id' => 'nullable|integer',
            'mediable_type' => [
                'nullable',
                'string',
                'in:' . \App\Models\Question::class . ',' . \App\Models\QuestionVersion::class,
            ],
        ]);

        if ($request->filled('mediable_id') && $request->filled('mediable_type')) {
            $targetQuestion = $request->mediable_type === \App\Models\Question::class
                ? \App\Models\Question::findOrFail($request->mediable_id)
                : \App\Models\QuestionVersion::with('question')->findOrFail($request->mediable_id)->question;

            abort_if(!$targetQuestion, 404, 'Soal tidak ditemukan.');
            $this->authorize('update', $targetQuestion);
        }

        $file = $request->file('file');
        $safeExtension = $file->extension() ?: strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        $fileName = Str::uuid() . '.' . $safeExtension;
        
        // Store in a private directory inside storage/app
        $path = $file->storeAs('media', $fileName);

        $media = Media::create([
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'mediable_id' => $request->mediable_id,
            'mediable_type' => $request->mediable_type,
            'created_by' => auth()->id(),
        ]);

        return response()->json([
            'message' => 'Media uploaded successfully',
            'media' => $media,
            'url' => route('media.show', $media->id, false)
        ]);
    }

    /**
     * Securely serve a media file.
     */
    public function show(Media $media)
    {
        $this->authorize('view', $media);

        $fullPath = $this->resolveExistingPath($media->file_path);
        if (! $fullPath) {
            abort(404, 'File not found');
        }

        return response()->file($fullPath, [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
        ]);
    }

    private function resolveExistingPath(string $relativePath): ?string
    {
        $clean = ltrim($relativePath, '/');
        $candidates = [
            Storage::disk('local')->path($clean),
            storage_path('app/' . $clean),
            storage_path('app/public/' . $clean),
            Storage::disk('public')->path($clean),
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Delete a media file.
     */
    public function destroy(Media $media)
    {
        $this->authorize('delete', $media);

        if (Storage::exists($media->file_path)) {
            Storage::delete($media->file_path);
        }

        $media->delete();

        return response()->json(['message' => 'Media deleted successfully']);
    }
}
