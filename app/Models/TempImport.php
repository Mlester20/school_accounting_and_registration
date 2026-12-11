<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * An uploaded CSV waiting for the registrar to confirm or cancel it.
 * The file lives on the private disk and is named after the token.
 */
class TempImport extends Model
{
    public const LIFETIME_MINUTES = 30;

    protected $fillable = ['token', 'filename', 'user_id', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** Only the uploader may use a token, and only until it expires. */
    public function scopeUsableBy(Builder $query, User $user, string $token): void
    {
        $query->where('token', $token)
            ->where('user_id', $user->id)
            ->where('expires_at', '>', now());
    }

    public static function pathFor(string $token): string
    {
        return "temp_imports/{$token}.csv";
    }

    public function path(): string
    {
        return self::pathFor($this->token);
    }

    public function discard(): void
    {
        Storage::disk('private')->delete($this->path());
        $this->delete();
    }
}
