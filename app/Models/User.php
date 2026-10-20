<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\NavigationAccess;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_admin',
        'page_access',
        'edit_access',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'page_access' => 'array',
            'edit_access' => 'array',
        ];
    }

    public function isAdmin(): bool
    {
        if ((bool) $this->is_admin) {
            return true;
        }

        static $firstUserId = null;

        $firstUserId ??= static::query()->min('id');

        return $firstUserId && (int) $this->id === (int) $firstUserId;
    }

    public function canAccessPage(?string $accessKey): bool
    {
        if (!$accessKey || $this->isAdmin()) {
            return true;
        }

        return in_array($accessKey, $this->page_access ?? [], true);
    }

    public function canEditPage(?string $pageKey): bool
    {
        if (!$pageKey || !array_key_exists($pageKey, NavigationAccess::editableTransactionPages())) {
            return false;
        }

        if ($this->isAdmin()) {
            return true;
        }

        if ($this->edit_access === null) {
            return true;
        }

        return is_array($this->edit_access)
            && in_array($pageKey, $this->edit_access, true);
    }

    public function accessLabels(): array
    {
        if ($this->isAdmin()) {
            return collect(NavigationAccess::allPageKeys())
                ->map(fn (string $key) => NavigationAccess::labelForKey($key))
                ->all();
        }

        return collect($this->page_access ?? [])
            ->map(fn (string $key) => NavigationAccess::labelForKey($key))
            ->all();
    }
}
