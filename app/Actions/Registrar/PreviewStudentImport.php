<?php

namespace App\Actions\Registrar;

use App\Models\Student;
use App\Models\TempImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Accepts an upload for preview. Nothing is written to the students table.
 */
class PreviewStudentImport
{
    public function __construct(private ReadStudentImport $reader) {}

    /** @return string Token that identifies the pending import. */
    public function handle(User $actor, UploadedFile $file): string
    {
        Gate::forUser($actor)->authorize('importStudents', Student::class);

        TempImport::where('expires_at', '<=', now())->get()->each->discard();

        $contents = $file->get();

        // Rejects an unusable file before anything is stored.
        $this->reader->handle($actor, $contents);

        $token = (string) Str::ulid();
        Storage::disk('private')->put(TempImport::pathFor($token), $contents);

        TempImport::create([
            'token' => $token,
            'filename' => Str::limit($file->getClientOriginalName(), 200, ''),
            'user_id' => $actor->id,
            'expires_at' => now()->addMinutes(TempImport::LIFETIME_MINUTES),
        ]);

        return $token;
    }
}
