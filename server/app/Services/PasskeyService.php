<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use JsonException;
use lbuchs\WebAuthn\WebAuthn;

class PasskeyService
{
  public function server(): WebAuthn
  {
    $origin = config("security.passkey_origin");
    $host = parse_url($origin, PHP_URL_HOST);
    $scheme = parse_url($origin, PHP_URL_SCHEME);
    if (!$host || $host !== config("security.passkey_rp_id") || ($scheme !== "https" && !($scheme === "http" && $host === "localhost"))) {
      throw ValidationException::withMessages(["passkey" => __("Passkeys require a configured HTTPS origin.")]);
    }

    return new WebAuthn(config("app.name"), $host, ["none"], true);
  }

  public function decode(string $value): string
  {
    if (!preg_match('/^[A-Za-z0-9_-]+$/D', $value)) {
      throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
    }
    $decoded = base64_decode(strtr($value, "-_", "+/") . str_repeat("=", (4 - (strlen($value) % 4)) % 4), true);
    if ($decoded === false || $this->encode($decoded) !== $value) {
      throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
    }

    return $decoded;
  }

  public function encode(string $value): string
  {
    return rtrim(strtr(base64_encode($value), "+/", "-_"), "=");
  }

  public function clientData(string $encoded): string
  {
    $bytes = $this->decode($encoded);
    try {
      $data = json_decode($bytes, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
      $data = null;
    }
    // 库允许 RP 子域；应用进一步要求来源完全一致，拒绝跨站与嵌入式凭据请求。
    if (!is_array($data) || ($data["origin"] ?? null) !== config("security.passkey_origin") || ($data["crossOrigin"] ?? false) !== false) {
      throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
    }

    return $bytes;
  }
}
