<?php

namespace App\Services\StudyMaterial;

use App\Models\StudyMaterial;
use App\Models\User;
use App\Repositories\Contracts\StudyMaterial\StudyMaterialRepositoryInterface;
use App\Services\Storage\CloudinaryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class StudyMaterialService
{
    public function __construct(
        protected StudyMaterialRepositoryInterface $repository,
        protected CloudinaryService $cloudinary
    ) {}

    public function upload(User $uploader, array $data): StudyMaterial
    {
        /** @var UploadedFile $file */
        $file = $data['file'];
        $asset = $this->cloudinary->uploadRawFile($file);

        try {
            return DB::transaction(fn () => $this->repository->create([
                'user_id' => $uploader->getAuthIdentifier(),
                'subject_offering_id' => $data['subject_offering_id'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'original_filename' => $this->safeOriginalFilename($file),
                'cloudinary_public_id' => $asset['public_id'],
                'cloudinary_asset_id' => $asset['asset_id'],
                'cloudinary_resource_type' => $asset['resource_type'],
                'cloudinary_delivery_type' => $asset['delivery_type'],
                'file_type' => strtolower($file->getClientOriginalExtension()),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'file_size' => $file->getSize(),
                'file_hash' => hash_file('sha256', $file->getRealPath()),
                'status' => 'active',
            ]));
        } catch (Throwable $exception) {
            try {
                $this->cloudinary->deleteRawFile($asset['public_id']);
            } catch (Throwable $cleanupException) {
                Log::error('Could not remove a Cloudinary study material after database persistence failed.', [
                    'cloudinary_public_id' => $asset['public_id'],
                    'exception' => $cleanupException->getMessage(),
                ]);
            }

            throw $exception;
        }
    }

    private function safeOriginalFilename(UploadedFile $file): string
    {
        $filename = basename(str_replace('\\', '/', $file->getClientOriginalName()));

        return mb_substr($filename, 0, 255);
    }
}
