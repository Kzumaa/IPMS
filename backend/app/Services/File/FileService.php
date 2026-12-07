<?php

namespace App\Services\File;

use App\Models\File;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileService
{
    public function storeFile(UploadedFile $uploadedFile, User $uploader): File
    {
        $hash = hash_file('sha256', $uploadedFile->path());
        
        // Check if file already exists by hash - reuse it to avoid duplicates
        $existingFile = File::where('sha256', $hash)->first();
        if ($existingFile) {
            return $existingFile;
        }

        $uuid = Str::uuid();
        $extension = $uploadedFile->getClientOriginalExtension();
        $year = date('Y');
        $month = date('m');
        
        // Structure: files/YYYY/MM/UUID.ext
        $objectKey = "files/{$year}/{$month}/{$uuid}.{$extension}";
        
        // Upload to configured filesystem disk
        $disk = config('filesystems.default', 'local');
        Storage::disk($disk)->putFileAs(dirname($objectKey), $uploadedFile, basename($objectKey));

        $storage = match ($disk) {
            's3' => 'S3',
            'r2' => 'R2',
            default => 'LOCAL',
        };

        // Create DB record
        return File::create([
            'storage' => $storage,
            'bucket' => config("filesystems.disks.{$disk}.bucket") ?? $disk,
            'object_key' => $objectKey,
            'filename' => $uploadedFile->getClientOriginalName(),
            'mime' => $uploadedFile->getMimeType(),
            'size_bytes' => $uploadedFile->getSize(),
            'sha256' => $hash,
            'uploaded_by' => $uploader->id,
            'uploaded_at' => now(),
        ]);
    }
}
