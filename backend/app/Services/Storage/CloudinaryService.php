<?php


namespace App\Services\Storage;

use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;

class CloudinaryService
{
    private Cloudinary $cloudinary;

    public function __construct()
    {
        $this->cloudinary = new Cloudinary();
    }

    /**
     * Upload one image to Cloudinary.
     */
    public function uploadImage(
        UploadedFile $file,
        string $folder = 'campus_bridge/student_avatars'
    ): array {
        $result = $this->cloudinary
            ->uploadApi()
            ->upload(
                $file->getRealPath(),
                [
                    'folder' => $folder,
                    'resource_type' => 'image',
                ]
            );

        return [
            'public_id' => $result['public_id'],
            'asset_id' => $result['asset_id'],
            'secure_url' => $result['secure_url'],
            'resource_type' => $result['resource_type'] ?? 'image',
            'delivery_type' => $result['type'] ?? 'upload',
        ];
    }

    /**
     * Delete one image from Cloudinary.
     */
    public function deleteImage(string $publicId): void
    {
        $this->cloudinary
            ->uploadApi()
            ->destroy($publicId, [
                'resource_type' => 'image',
                'invalidate' => true,
            ]);
    }
}
