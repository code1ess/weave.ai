<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(["name", "email", "password"])]
#[Hidden(["password", "remember_token", "otp_secret", "otp_recovery_codes", "otp_last_counter", "passkey_user_handle"])]
class User extends Authenticatable
{
  protected $attributes = ["active" => true];

  /**
   * @use HasFactory<UserFactory>
   */
  use HasFactory, Notifiable;

  /**
   * Get the attributes that should be cast.
   *
   * @return array<string, string>
   */
  protected function casts(): array
  {
    return [
      "email_verified_at" => "datetime",
      "password" => "hashed",
      "active" => "boolean",
      "otp_secret" => "encrypted",
      "otp_recovery_codes" => "encrypted:array",
      "otp_confirmed_at" => "datetime",
      "otp_last_counter" => "integer",
    ];
  }

  public function passkeys(): HasMany
  {
    return $this->hasMany(Passkey::class)->whereNull("admin_user_id");
  }
}
