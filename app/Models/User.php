<?php

namespace App\Models;

use App\Observers\UserAuditObserver;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * New users must verify their email address before they can use the API (see `EnsureEmailIsVerified`).
 *
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $deleted_at
 */
#[ObservedBy(UserAuditObserver::class)]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * The most quotes, authors and categories, all together, that one account may own.
     */
    public const int CONTENT_QUOTA = 1000;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_admin' => false,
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
        ];
    }

    public function isAdmin(): bool
    {
        return $this->is_admin;
    }

    /**
     * Count the quotes, authors and categories the user owns, together. Content of a deleted account isn't counted.
     */
    public function ownedContentCount(): int
    {
        return Quote::query()->ownedBy($this)->count()
            + Author::query()->ownedBy($this)->count()
            + Category::query()->ownedBy($this)->count();
    }

    /**
     * Determine whether the user owns as many quotes, authors and categories as an account may, admins included.
     */
    public function hasReachedContentQuota(): bool
    {
        return $this->ownedContentCount() >= self::CONTENT_QUOTA;
    }
}
