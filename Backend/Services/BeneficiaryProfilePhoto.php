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

    public function replace(Beneficiary $beneficiary, UploadedFile $upload, array $attributes): void
    {
        $content = $upload->get();
        $mimeType = $upload->getMimeType();

        if (! $content || ! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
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
            $record->update($attributes);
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

        if (str_starts_with($path, self::DATABASE_PREFIX)) {
            $photo = $beneficiary->getConnection()->table('beneficiary_profile_photos')
                ->where('beneficiary_id', $beneficiary->getKey())->first();

            abort_unless($photo, 404);

            return response()->stream(static function () use ($photo): void {
                echo base64_decode($photo->encoded_content);
            }, 200, $headers + ['Content-Type' => $photo->mime_type]);
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, $headers);
    }
}
