<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class AdminUser extends Authenticatable
{
  protected $fillable = ["name", "email", "password", "role", "active"];

  protected $hidden = [
    "password",
    "remember_token",
    "otp_secret",
    "otp_recovery_codes",
    "otp_last_counter",
    "passkey_user_handle",
    "avatar_path",
    "avatar_disk",
  ];

  protected function casts(): array
  {
    return [
      "password" => "hashed",
      "active" => "boolean",
      "otp_secret" => "encrypted",
      "otp_recovery_codes" => "encrypted:array",
      "otp_confirmed_at" => "datetime",
      "otp_last_counter" => "integer",
    ];
  }

  public function canAccess(string $permission): bool
  {
    return $this->active && in_array($permission, config("admin.roles." . $this->role, []), true);
  }

  public function passkeys(): HasMany
  {
    return $this->hasMany(Passkey::class)->whereNull("user_id");
  }

  public function getAvatarUrlAttribute(): ?string
  {
    return $this->avatar_path ? "/admin/settings/avatar?v=" . hash("sha256", $this->avatar_path) : null;
  }
}
