<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Passkey extends Model
{
  protected $fillable = ["name", "credential_id", "credential_hash", "public_key", "sign_count", "transports", "last_used_at"];

  protected $hidden = ["credential_id", "credential_hash", "public_key"];

  protected function casts(): array
  {
    return ["transports" => "array", "sign_count" => "integer", "last_used_at" => "datetime"];
  }

  public function user(): BelongsTo
  {
    return $this->belongsTo(User::class);
  }

  public function adminUser(): BelongsTo
  {
    return $this->belongsTo(AdminUser::class);
  }

  protected static function booted(): void
  {
    static::saving(function (Passkey $key): void {
      if (($key->user_id === null) === ($key->admin_user_id === null)) {
        throw new LogicException("A passkey must belong to exactly one account realm.");
      }
    });
  }
}
