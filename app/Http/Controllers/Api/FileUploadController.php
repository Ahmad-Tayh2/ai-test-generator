<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UploadedFile;
use App\Services\TestGenerator\LanguageDetector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileUploadController extends Controller
{
    public function __construct(
        protected LanguageDetector $languageDetector
    ) {}

    /**
     * @OA\Post(
     *     path="/api/files/upload",
     *     tags={"File Management"},
     *     summary="Upload a code file",
     *     description="Upload a code file for test generation (max 5MB). Supports PHP, JavaScript, TypeScript",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 required={"file"},
     *                 @OA\Property(property="file", type="file", description="Code file to upload"),
     *                 @OA\Property(property="language", type="string", enum={"php","javascript","typescript"}, description="Optional: specify language"),
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="File uploaded successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="file", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="original_name", type="string"),
     *                 @OA\Property(property="language", type="string"),
     *                 @OA\Property(property="estimated_functions", type="integer"),
     *             ),
     *         )
     *     ),
     *     @OA\Response(response=403, description="File limit reached"),
     *     @OA\Response(response=422, description="Unsupported file type or validation error")
     * )
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:' . (config('app.max_file_size_mb', 5) * 1024),
            'language' => 'nullable|string|in:php,javascript,typescript,js,ts',
        ]);

        $file = $request->file('file');
        $user = $request->user();

        // Check user limits
        if (!$user->canGenerateTest()) {
            return response()->json([
                'message' => 'You have reached your monthly limit. Please upgrade your plan.',
                'files_used' => $user->files_used_this_month,
                'files_limit' => $user->plan->files_limit,
            ], 403);
        }

        // Read file content
        $content = file_get_contents($file->getRealPath());

        // Detect language
        $language = $request->input('language') 
            ?? $this->languageDetector->detectFromFilename($file->getClientOriginalName())
            ?? $this->languageDetector->detectFromContent($content);

        if (!$language) {
            return response()->json([
                'message' => 'Could not detect file language. Please specify it manually.',
            ], 422);
        }

        if (!$this->languageDetector->isSupported($language)) {
            return response()->json([
                'message' => "Language '{$language}' is not supported yet. Supported: PHP, JavaScript, TypeScript",
            ], 422);
        }

        // Estimate function count
        $estimatedFunctions = $this->languageDetector->estimateFunctionCount($content, $language);

        // Check if functions limit would be exceeded
        if ($user->functions_used_this_month + $estimatedFunctions > $user->plan->functions_limit) {
            return response()->json([
                'message' => 'This file would exceed your monthly functions limit. Please upgrade your plan.',
                'estimated_functions' => $estimatedFunctions,
                'functions_used' => $user->functions_used_this_month,
                'functions_limit' => $user->plan->functions_limit,
            ], 403);
        }

        // Store file
        $storedFilename = Str::uuid() . '_' . $file->getClientOriginalName();
        $filePath = "uploads/{$user->id}/{$storedFilename}";
        Storage::disk('local')->put($filePath, $content);

        // Create database record
        $uploadedFile = UploadedFile::create([
            'user_id' => $user->id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_filename' => $storedFilename,
            'file_path' => $filePath,
            'language' => $language,
            'file_size' => $file->getSize(),
            'estimated_functions' => $estimatedFunctions,
            'mime_type' => $file->getMimeType(),
            'expires_at' => now()->addDays(config('app.file_retention_days', 30)),
        ]);

        return response()->json([
            'message' => 'File uploaded successfully',
            'file' => $uploadedFile,
        ], 201);
    }

    /**
     * @OA\Get(
     *     path="/api/files",
     *     tags={"File Management"},
     *     summary="List uploaded files",
     *     description="Get list of files uploaded by authenticated user",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Files list",
     *         @OA\JsonContent(
     *             @OA\Property(property="files", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function index(Request $request)
    {
        $files = $request->user()
            ->uploadedFiles()
            ->latest()
            ->paginate(20);

        return response()->json($files);
    }

    /**
     * @OA\Get(
     *     path="/api/files/{id}",
     *     tags={"File Management"},
     *     summary="Get file details",
     *     description="Get details of a specific uploaded file",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="File details"),
     *     @OA\Response(response=404, description="File not found")
     * )
     */
    public function show(Request $request, $id)
    {
        $file = $request->user()
            ->uploadedFiles()
            ->findOrFail($id);

        return response()->json($file);
    }

    /**
     * @OA\Delete(
     *     path="/api/files/{id}",
     *     tags={"File Management"},
     *     summary="Delete file",
     *     description="Delete an uploaded file and its generated tests",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(
     *         response=200,
     *         description="File deleted",
     *         @OA\JsonContent(@OA\Property(property="message", type="string"))
     *     ),
     *     @OA\Response(response=404, description="File not found")
     * )
     */
    public function destroy(Request $request, $id)
    {
        $file = $request->user()
            ->uploadedFiles()
            ->findOrFail($id);

        // Delete physical file
        Storage::disk('local')->delete($file->file_path);

        // Delete database record
        $file->delete();

        return response()->json([
            'message' => 'File deleted successfully',
        ]);
    }
}
