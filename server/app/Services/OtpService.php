<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

class OtpService
{
  public function generate(): string
  {
    return (new Google2FA())->generateSecretKey(32);
  }

  public function uri(User|AdminUser $user, #[SensitiveParameter] string $secret): string
  {
    return (new Google2FA())->getQRCodeUrl(config("app.name") . ($user instanceof AdminUser ? " Admin" : ""), $user->email, $secret);
  }

  public function verify(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $code, ?int $lastCounter = null): int
  {
    $counter = preg_match('/^[0-9]{6}$/D', $code)
      ? (new Google2FA())->verifyKeyNewer($secret, $code, $lastCounter, 1, intdiv(now()->timestamp, 30))
      : false;
    if ($counter === false) {
      throw ValidationException::withMessages(["code" => __("Invalid or already used verification code.")]);
    }

    return $counter;
  }

  /**
   * 调用方须持有用户行锁，确保验证码与恢复码只使用一次。
   */
  public function consume(User|AdminUser $user, #[SensitiveParameter] string $code): void
  {
    if (!$user->otp_confirmed_at || !$user->otp_secret) {
      throw ValidationException::withMessages(["code" => __("OTP is not enabled.")]);
    }
    if (preg_match('/^[0-9]{6}$/D', $code)) {
      $user->forceFill(["otp_last_counter" => $this->verify($user->otp_secret, $code, $user->otp_last_counter)])->save();

      return;
    }

    $hash = hash("sha256", strtoupper(str_replace("-", "", trim($code))));
    $codes = $user->otp_recovery_codes ?? [];
    foreach ($codes as $index => $stored) {
      if (hash_equals($stored, $hash)) {
        unset($codes[$index]);
        $user->forceFill(["otp_recovery_codes" => array_values($codes)])->save();

        return;
      }
    }

    throw ValidationException::withMessages(["code" => __("Invalid or already used verification code.")]);
  }
}
