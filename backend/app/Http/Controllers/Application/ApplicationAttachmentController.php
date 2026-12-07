<?php

namespace App\Http\Controllers\Application;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationAttachmentResource;
use App\Models\Application;
use App\Models\ApplicationAttachment;
use App\Models\Payment;
use App\Services\File\FileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ApplicationAttachmentController extends Controller
{
    protected $fileService;

    public function __construct(FileService $fileService)
    {
        $this->fileService = $fileService;
    }

    public function index($applicationId)
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $attachments = $application->attachments()
            ->with('file')
            ->where('is_current', true)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => ApplicationAttachmentResource::collection($attachments)]);
    }

    public function store(Request $request, $id)
    {
        $application = Application::findOrFail($id);
        $this->authorize('update', $application);

        if ($application->status !== ApplicationStatus::DRAFT) {
            return response()->json([
                'message' => 'Only DRAFT applications can modify attachments directly.',
            ], 400);
        }

        $validated = $request->validate([
            'file' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png,webp,doc,docx,tif,tiff', // Max 10MB, safe document/image formats
            'doc_type' => 'required|string|in:FORM,DESCRIPTION,CLAIMS,ABSTRACT,DRAWINGS,ID_DESCRIPTION,ID_PHOTOS_SET,PRIORITY_DOC,POA,PAYMENT_RECEIPT,TRANSLATION,OTHER',
            'notes' => 'nullable|string',
        ]);

        $file = $this->fileService->storeFile($request->file('file'), $request->user());

        // Mark previous attachments of same type as not current (optional, depending on business rule)
        // For now, we allow multiple, but if we wanted versioning, we'd update here.
        // Let's assume we just append for now, or maybe mark old ones if strictly one per type.
        // Given the requirements (e.g. "Description"), usually there's one active.
        // Let's mark previous ones of same type as not current for simplicity and clarity.
        ApplicationAttachment::where('application_id', $application->id)
            ->whereNull('request_id')
            ->where('doc_type', $validated['doc_type'])
            ->update(['is_current' => false]);

        $attachment = ApplicationAttachment::create([
            'application_id' => $application->id,
            'file_id' => $file->id,
            'doc_type' => $validated['doc_type'],
            'is_current' => true,
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json(['data' => new ApplicationAttachmentResource($attachment->load('file'))], 201);
    }

    public function destroy($applicationId, $attachmentId)
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('update', $application);

        if ($application->status !== ApplicationStatus::DRAFT) {
            return response()->json([
                'message' => 'Only DRAFT applications can modify attachments directly.',
            ], 400);
        }

        $attachment = ApplicationAttachment::with('file')
            ->where('application_id', $applicationId)
            ->where('id', $attachmentId)
            ->firstOrFail();

        $fileId = $attachment->file_id;
        $file = $attachment->file;
        $shouldDeletePhysicalFile = false;

        DB::transaction(function () use ($attachment, $fileId, $file, &$shouldDeletePhysicalFile) {
            $attachment->delete();

            if ($file) {
                $otherAttachmentRefs = ApplicationAttachment::where('file_id', $fileId)->exists();
                $paymentRefs = Payment::where('receipt_file_id', $fileId)->exists();

                if (!$otherAttachmentRefs && !$paymentRefs) {
                    $file->delete();
                    $shouldDeletePhysicalFile = true;
                }
            }
        });

        if ($shouldDeletePhysicalFile && $file) {
            try {
                $disk = strtolower($file->storage);
                Storage::disk($disk)->delete($file->object_key);
            } catch (\Exception $e) {
                \Log::warning("Failed to delete file from storage: {$file->object_key}", ['error' => $e->getMessage()]);
            }
        }

        return response()->json(['message' => 'Attachment deleted successfully.'], 200);
    }

    public function download($applicationId, $attachmentId)
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $attachment = ApplicationAttachment::with('file')
            ->where('application_id', $applicationId)
            ->where('id', $attachmentId)
            ->firstOrFail();

        if (!$attachment->file) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        // Return the file URL for download (frontend will handle the download)
        // If using presigned URLs, generate one here
        return response()->json([
            'data' => [
                'url' => $attachment->file->download_url,
                'filename' => $attachment->file->filename,
                'mime_type' => $attachment->file->mime,
                'size' => $attachment->file->size_bytes,
            ]
        ]);
    }

    public function preview($applicationId, $attachmentId)
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);

        $attachment = ApplicationAttachment::with('file')
            ->where('application_id', $applicationId)
            ->where('id', $attachmentId)
            ->firstOrFail();

        if (!$attachment->file) {
            abort(404, 'File not found.');
        }

        $file = $attachment->file;
        $disk = strtolower($file->storage);
        
        // Ensure we can access the file
        if (!Storage::disk($disk)->exists($file->object_key)) {
            abort(404, 'File not found in storage.');
        }

        $safeFilename = preg_replace('/[^A-Za-z0-9._\-\s]/', '_', $file->filename ?: 'document');
        $inlineAllowed = in_array($file->mime, [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
        ], true);
        $disposition = $inlineAllowed ? 'inline' : 'attachment';

        // Return the file stream directly
        // This proxies the file through the backend, avoiding CORS issues with R2/S3
        return Storage::disk($disk)->response(
            $file->object_key,
            $safeFilename,
            [
                'Content-Disposition' => $disposition . '; filename="' . $safeFilename . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
