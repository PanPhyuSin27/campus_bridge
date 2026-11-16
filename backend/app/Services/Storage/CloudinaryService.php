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
     * Upload image to Cloudinary.
     */
    public function uploadImage(UploadedFile $file): array
    {
        $result = $this->cloudinary
            ->uploadApi()
            ->upload(
                $file->getRealPath(),
                [
                    'folder' => 'campus_bridge/student_avatars',
                    'resource_type' => 'image',
                ]
            );

        return [
            'public_id' => $result['public_id'],
            'asset_id' => $result['asset_id'],
            'secure_url' => $result['secure_url'],
        ];
    }

    /**
     * Upload a study document as an authenticated Cloudinary raw asset.
     *
     * @return array{public_id: string, asset_id: string, resource_type: string, delivery_type: string}
     */
    public function uploadRawFile(UploadedFile $file): array
    {
        $result = $this->cloudinary
            ->uploadApi()
            ->upload(
                $file->getRealPath(),
                [
                    'folder' => 'campus_bridge/study_materials',
                    'resource_type' => 'raw',
                    'type' => 'authenticated',
                    'use_filename' => true,
                    'unique_filename' => true,
                ]
            );

        return [
            'public_id' => $result['public_id'],
            'asset_id' => $result['asset_id'],
            'resource_type' => 'raw',
            'delivery_type' => 'authenticated',
        ];
    }

    /**
     * Delete image from Cloudinary.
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

    public function deleteRawFile(string $publicId): void
    {
        $this->cloudinary
            ->uploadApi()
            ->destroy($publicId, [
                'resource_type' => 'raw',
                'type' => 'authenticated',
                'invalidate' => true,
            ]);
    }
}
