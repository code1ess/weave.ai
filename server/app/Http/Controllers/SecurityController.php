<?php

namespace App\Http\Controllers;

use App\Models\Passkey;
use App\Models\User;
use App\Services\OtpService;
use App\Services\PasskeyService;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use ErrorException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use lbuchs\WebAuthn\WebAuthnException;
use Symfony\Component\HttpFoundation\Response;
use TypeError;
use ValueError;

class SecurityController extends Controller
{
  private function json(array $data, int $status = 200): JsonResponse
  {
    return response()->json($data, $status)->header("Cache-Control", "no-store, private");
  }

  public function otpStart(Request $request, OtpService $otp): JsonResponse
  {
    abort_if($request->user()->fresh()->otp_confirmed_at, 409, __("OTP is already bound."));
    $secret = $otp->generate();
    $request->session()->put("security.otp_setup", [
      "user_id" => $request->user()->id,
      "secret" => Crypt::encryptString($secret),
      "expires" => now()->addMinutes(10)->timestamp,
    ]);
    $qr = (new QRCode(new QROptions(["outputInterface" => QRGdImagePNG::class, "scale" => 5])))->render(
      $otp->uri($request->user(), $secret)
    );

    return $this->json(["secret" => $secret, "qr" => $qr]);
  }

  public function otpConfirm(Request $request, OtpService $otp): JsonResponse
  {
    $data = $request->validate(["code" => ["required", "string", 'regex:/^[0-9]{6}$/D']]);
    $setup = $request->session()->get("security.otp_setup");
    if (!$setup || $setup["user_id"] !== $request->user()->id || $setup["expires"] < now()->timestamp) {
      throw ValidationException::withMessages(["code" => __("Setup expired. Please start again.")]);
    }
    $codes = DB::transaction(function () use ($request, $setup, $data, $otp): array {
      $user = User::whereKey($request->user()->id)
        ->lockForUpdate()
        ->firstOrFail();
      abort_if($user->otp_confirmed_at, 409, __("OTP is already bound."));
      $secret = Crypt::decryptString($setup["secret"]);
      $counter = $otp->verify($secret, $data["code"]);
      $codes = array_map(fn() => strtoupper(implode("-", str_split(bin2hex(random_bytes(10)), 5))), range(1, 8));
      $user
        ->forceFill([
          "otp_secret" => $secret,
          "otp_confirmed_at" => now(),
          "otp_last_counter" => $counter,
          "otp_recovery_codes" => array_map(fn($code) => hash("sha256", str_replace("-", "", $code)), $codes),
        ])
        ->save();

      return $codes;
    });
    $request->session()->forget("security.otp_setup");

    return $this->json(["bound" => true, "recovery_codes" => $codes]);
  }

  public function otpDisable(Request $request, OtpService $otp): JsonResponse
  {
    $data = $request->validate(["code" => "required|string|max:40"]);
    DB::transaction(function () use ($request, $data, $otp): void {
      $user = User::whereKey($request->user()->id)
        ->lockForUpdate()
        ->firstOrFail();
      $otp->consume($user, $data["code"]);
      $user
        ->forceFill(["otp_secret" => null, "otp_confirmed_at" => null, "otp_last_counter" => null, "otp_recovery_codes" => null])
        ->save();
    });
    $request->session()->forget("security.otp_setup");

    return $this->json(["bound" => false]);
  }

  public function passkeyOptions(Request $request, PasskeyService $passkeys): JsonResponse
  {
    $server = $passkeys->server();
    $user = DB::transaction(function () use ($request, $passkeys): User {
      $user = User::whereKey($request->user()->id)
        ->lockForUpdate()
        ->firstOrFail();
      abort_if($user->passkeys()->count() >= 10, 422, __("You can save up to 10 passkeys."));
      if (!$user->passkey_user_handle) {
        $user->forceFill(["passkey_user_handle" => $passkeys->encode(random_bytes(32))])->save();
      }

      return $user;
    });
    $options = $server->getCreateArgs(
      $passkeys->decode($user->passkey_user_handle),
      $user->email,
      $user->name,
      60,
      true,
      true,
      null,
      $user->passkeys()->pluck("credential_id")->map(fn($id) => $passkeys->decode($id))->all()
    );
    $options->publicKey->attestation = "none";
    $request->session()->put("security.passkey_registration", [
      "user_id" => $user->id,
      "challenge" => $passkeys->encode($server->getChallenge()->getBinaryString()),
      "expires" => now()->addMinutes(5)->timestamp,
    ]);

    return $this->json((array) $options);
  }

  public function passkeyStore(Request $request, PasskeyService $passkeys): JsonResponse
  {
    $data = $request->validate([
      "id" => "required|string|max:4096",
      "name" => "required|string|max:100",
      "clientDataJSON" => "required|string|max:16384",
      "attestationObject" => "required|string|max:65536",
      "transports" => "present|array|max:8",
      "transports.*" => "string|in:usb,nfc,ble,internal,hybrid,smart-card",
    ]);
    $state = $request->session()->pull("security.passkey_registration");
    if (!$state || $state["user_id"] !== $request->user()->id || $state["expires"] < now()->timestamp) {
      throw ValidationException::withMessages(["passkey" => __("Setup expired. Please start again.")]);
    }
    try {
      $result = $passkeys
        ->server()
        ->processCreate(
          $passkeys->clientData($data["clientDataJSON"]),
          $passkeys->decode($data["attestationObject"]),
          $passkeys->decode($state["challenge"]),
          true,
          true
        );
    } catch (WebAuthnException | ErrorException | TypeError | ValueError) {
      throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
    }
    if (!hash_equals($result->credentialId, $passkeys->decode($data["id"]))) {
      throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
    }
    $record = DB::transaction(function () use ($request, $result, $data): Passkey {
      $user = User::whereKey($request->user()->id)
        ->lockForUpdate()
        ->firstOrFail();
      abort_if($user->passkeys()->count() >= 10, 422, __("You can save up to 10 passkeys."));
      $hash = hash("sha256", $result->credentialId);
      if (Passkey::where("credential_hash", $hash)->exists()) {
        throw ValidationException::withMessages(["passkey" => __("This passkey is already registered.")]);
      }

      return $user->passkeys()->create([
        "name" => $data["name"],
        "credential_id" => $data["id"],
        "credential_hash" => $hash,
        "public_key" => $result->credentialPublicKey,
        "sign_count" => $result->signatureCounter ?? 0,
        "transports" => $data["transports"],
      ]);
    });

    return $this->json(["passkey" => $record->only("id", "name", "created_at", "last_used_at")], 201);
  }

  public function passkeyDelete(Request $request, string $passkey): JsonResponse
  {
    $request->user()->passkeys()->findOrFail($passkey)->delete();

    return $this->json(["deleted" => true]);
  }

  public function loginOptions(Request $request, PasskeyService $passkeys): JsonResponse
  {
    $server = $passkeys->server();
    $options = $server->getGetArgs([], 60, true, true, true, true, true, true);
    $request->session()->put("security.passkey_login", [
      "challenge" => $passkeys->encode($server->getChallenge()->getBinaryString()),
      "expires" => now()->addMinutes(5)->timestamp,
    ]);

    return $this->json((array) $options);
  }

  public function passkeyLogin(Request $request, PasskeyService $passkeys): JsonResponse
  {
    $data = $request->validate([
      "id" => "required|string|max:4096",
      "clientDataJSON" => "required|string|max:16384",
      "authenticatorData" => "required|string|max:16384",
      "signature" => "required|string|max:16384",
      "userHandle" => "required|string|max:256",
    ]);
    $state = $request->session()->pull("security.passkey_login");
    if (!$state || $state["expires"] < now()->timestamp) {
      throw ValidationException::withMessages(["passkey" => __("Setup expired. Please start again.")]);
    }
    try {
      $user = DB::transaction(function () use ($data, $state, $passkeys): User {
        $key = Passkey::where("credential_hash", hash("sha256", $passkeys->decode($data["id"])))->first();
        if (!$key) {
          throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
        }
        $user = User::whereKey($key->user_id)->lockForUpdate()->firstOrFail();
        if (!$user->active || !$user->passkey_user_handle || !hash_equals($user->passkey_user_handle, $data["userHandle"])) {
          throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
        }
        $key = Passkey::whereKey($key->id)->where("user_id", $user->id)->lockForUpdate()->first();
        if (!$key) {
          throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
        }
        $server = $passkeys->server();
        $server->processGet(
          $passkeys->clientData($data["clientDataJSON"]),
          $passkeys->decode($data["authenticatorData"]),
          $passkeys->decode($data["signature"]),
          $key->public_key,
          $passkeys->decode($state["challenge"]),
          $key->sign_count,
          true,
          true
        );
        $key->forceFill(["sign_count" => $server->getSignatureCounter() ?? 0, "last_used_at" => now()])->save();

        return $user;
      });
    } catch (WebAuthnException | ErrorException | TypeError | ValueError) {
      throw ValidationException::withMessages(["passkey" => __("Passkey verification failed. Please try again.")]);
    }
    Auth::guard("web")->login($user);
    $request->session()->forget(["security", "url.intended"]);
    $request->session()->regenerate();

    return $this->json(["redirect" => "/"]);
  }

  public function otpLogin(Request $request, OtpService $otp): Response
  {
    $data = $request->validate(["code" => "required|string|max:40"]);
    $state = $request->session()->get("security.otp_login");
    if (!$state || $state["expires"] < now()->timestamp || $state["attempts"] >= 5) {
      $request->session()->forget("security.otp_login");
      throw ValidationException::withMessages(["code" => __("Login verification expired. Sign in again.")]);
    }
    $limitKey = "otp-login:" . $state["user_id"];
    if (RateLimiter::tooManyAttempts($limitKey, 5)) {
      throw ValidationException::withMessages(["code" => __("Too many verification attempts. Try again in a minute.")]);
    }
    RateLimiter::hit($limitKey, 60);
    $request->session()->increment("security.otp_login.attempts");
    $user = DB::transaction(function () use ($state, $data, $otp): User {
      $user = User::whereKey($state["user_id"])->lockForUpdate()->first();
      if (!$user || !$user->active || !hash_equals($state["password_version"], hash("sha256", $user->password))) {
        throw ValidationException::withMessages(["code" => __("Login verification expired. Sign in again.")]);
      }
      $otp->consume($user, $data["code"]);

      return $user;
    });
    RateLimiter::clear($limitKey);
    Auth::guard("web")->login($user);
    $request->session()->forget(["security", "url.intended"]);
    $request->session()->regenerate();

    return Inertia::location("/");
  }

  public function otpLoginCancel(Request $request): Response
  {
    $request->session()->forget("security.otp_login");

    return Inertia::location("/login");
  }
}
