<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uploaded photos: on Cloudinary when its keys are set, otherwise on this server's disk.
 * Garage photos are public. Identity documents are private, and only admins open them.
 */
class Photos
{
    private const PRIVATE = 'cloudinary:';

    /** Returns what to save in the database: a disk path, a Cloudinary address, or "cloudinary:<id>" when private. */
    public static function store(UploadedFile $file, string $field, bool $private = false): string
    {
        if (! self::cloud()) {
            return $private ? $file->store('documents', 'local') : $file->store('uploads/garage_photos', 'public');
        }

        try {
            $photo = Http::withBasicAuth(config('services.cloudinary.key'), config('services.cloudinary.secret'))
                ->timeout(30)
                ->attach('file', $file->get(), 'photo')
                ->post(self::api('upload'), [
                    'folder' => $private ? 'parkit/documents' : 'parkit/garage_photos',
                    'type' => $private ? 'private' : 'upload',
                ])->throw()->json();
        } catch (\Exception $e) {
            report($e);
            throw ValidationException::withMessages([$field => 'The photo did not upload. Try again in a minute.']);
        }

        return $private ? self::PRIVATE."{$photo['public_id']}.{$photo['format']}" : $photo['secure_url'];
    }

    /** The address of a garage photo, resized when it is on Cloudinary. */
    public static function url(string $photo): string
    {
        return str_starts_with($photo, 'https://')
            ? str_replace('/image/upload/', '/image/upload/c_limit,w_1000,q_auto,f_auto/', $photo)
            : asset('storage/'.$photo);
    }

    /** Opens an identity document. Check that the visitor is an admin first. */
    public static function document(string $document): Response
    {
        if (str_starts_with($document, 'https://')) {
            return redirect()->away($document); // Uploaded by the first version of the site.
        }
        if (! str_starts_with($document, self::PRIVATE)) {
            abort_unless(Storage::disk('local')->exists($document), 404);

            return Storage::disk('local')->response($document);
        }

        $path = substr($document, strlen(self::PRIVATE));
        $query = [ // In alphabetical order, as the signature needs.
            'expires_at' => time() + 300,
            'format' => pathinfo($path, PATHINFO_EXTENSION),
            'public_id' => preg_replace('/\.\w+$/', '', $path),
            'timestamp' => time(),
            'type' => 'private',
        ];
        $signed = implode('&', array_map(fn ($key) => "{$key}={$query[$key]}", array_keys($query)));

        return redirect()->away(self::api('download').'?'.http_build_query([
            ...$query,
            'signature' => sha1($signed.config('services.cloudinary.secret')),
            'api_key' => config('services.cloudinary.key'),
        ]));
    }

    /** @param  array<string|null>|null  $photos */
    public static function delete(?array $photos): void
    {
        foreach (array_filter($photos ?? []) as $photo) {
            $private = str_starts_with($photo, self::PRIVATE);
            if (! $private && ! str_starts_with($photo, 'https://')) {
                Storage::disk(str_starts_with($photo, 'documents/') ? 'local' : 'public')->delete($photo);

                continue;
            }

            $path = $private ? substr($photo, strlen(self::PRIVATE)) : preg_replace('#^.*/image/upload/(v\d+/)?#', '', $photo);
            // The database no longer points at the file, so a failure here only leaves an unused copy.
            rescue(fn () => self::cloud() && Http::withBasicAuth(config('services.cloudinary.key'), config('services.cloudinary.secret'))
                ->timeout(10)->asForm()->post(self::api('destroy'), [
                    'public_id' => preg_replace('/\.\w+$/', '', $path),
                    'type' => $private ? 'private' : 'upload',
                    'invalidate' => 'true',
                ])->throw());
        }
    }

    private static function cloud(): bool
    {
        return config('services.cloudinary.name') && config('services.cloudinary.key') && config('services.cloudinary.secret');
    }

    private static function api(string $action): string
    {
        return 'https://api.cloudinary.com/v1_1/'.config('services.cloudinary.name')."/image/{$action}";
    }
}
