<?php

namespace App\Services;

use App\Models\Beneficiary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BeneficiaryProfilePhoto
{
    private const DATABASE_PREFIX = 'database/beneficiary-photos/';

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function replace(Beneficiary $beneficiary, UploadedFile $upload, array $attributes): void
    {
        $content = $upload->get();
        $mimeType = $upload->getMimeType();

        if (! $content || ! in_array($mimeType, self::IMAGE_TYPES, true)) {
            throw ValidationException::withMessages(['photo' => 'Photo could not be saved. Please try again.']);
        }

        $connection = $beneficiary->getConnection();
        $connection->transaction(function () use ($beneficiary, $connection, $upload, $attributes, $content, $mimeType): void {
            $record = $beneficiary->newQuery()->lockForUpdate()->findOrFail($beneficiary->getKey());

            $connection->table('beneficiary_profile_photos')->upsert([
                'beneficiary_id' => $record->getKey(),
                'mime_type' => $mimeType,
                'encoded_content' => base64_encode($content),
            ], ['beneficiary_id'], ['mime_type', 'encoded_content']);

            $attributes['photo_path'] = self::DATABASE_PREFIX.$upload->hashName();
            abort_unless($record->update($attributes), 500, 'Unable to save the beneficiary photo.');
        });
    }

    public function copyLegacy(Beneficiary $beneficiary): bool
    {
        $connection = $beneficiary->getConnection();

        return $connection->transaction(function () use ($beneficiary, $connection): bool {
            $record = $beneficiary->newQuery()->withTrashed()->lockForUpdate()->find($beneficiary->getKey());
            $path = $record?->photo_path;
            if (! $path || ! str_starts_with($path, 'beneficiary-photos/')) {
                return true;
            }
            if (dirname($path) !== 'beneficiary-photos') {
                return false;
            }

            $photos = $connection->table('beneficiary_profile_photos');
            if ((clone $photos)->where('beneficiary_id', $record->getKey())->exists()) {
                return true;
            }

            $disk = Storage::disk('local');
            $content = $disk->get($path);
            if (! $content || strlen($content) > 10 * 1024 * 1024) {
                return false;
            }
            $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
            if (! in_array($mimeType, self::IMAGE_TYPES, true)) {
                return false;
            }

            // Keep the legacy path so retention disposal can remove both copies.
            $encodedContent = base64_encode($content);
            $photos->insert([
                'beneficiary_id' => $record->getKey(),
                'mime_type' => $mimeType,
                'encoded_content' => $encodedContent,
            ]);
            $stored = $photos->where('beneficiary_id', $record->getKey())->sole();

            if ($stored->encoded_content !== $encodedContent || $stored->mime_type !== $mimeType) {
                throw new \RuntimeException('Unable to verify the copied beneficiary photo.');
            }

            return true;
        });
    }

    public function response(Beneficiary $beneficiary): StreamedResponse
    {
        $path = $beneficiary->photo_path;
        abort_unless($path, 404);

        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $photo = $beneficiary->getConnection()->table('beneficiary_profile_photos')
            ->where('beneficiary_id', $beneficiary->getKey())->first();
        if ($photo !== null) {
            return response()->stream(static function () use ($photo): void {
                echo base64_decode($photo->encoded_content);
            }, 200, $headers + ['Content-Type' => $photo->mime_type]);
        }

        abort_if(str_starts_with($path, self::DATABASE_PREFIX), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, $headers);
    }
}
