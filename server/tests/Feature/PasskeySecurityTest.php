<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Passkey;
use App\Models\User;
use App\Services\PasskeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class PasskeySecurityTest extends TestCase
{
  use RefreshDatabase;

  protected function setUp(): void
  {
    parent::setUp();
    config(["security.passkey_origin" => "https://weaveai.example.test", "security.passkey_rp_id" => "weaveai.example.test"]);
  }

  private function encoded(string $value): string
  {
    return app(PasskeyService::class)->encode($value);
  }

  /**
   * 构造真实 ES256 设备凭据和标准 none attestation，不替换服务器验签逻辑。
   */
  private function enrollment(User|AdminUser $user): array
  {
    $prefix = $user instanceof AdminUser ? "/admin" : "";
    $options = $this->actingAs($user, $user instanceof AdminUser ? "admin" : "web")
      ->postJson($prefix . "/settings/security/passkeys/options")
      ->assertOk()
      ->json("publicKey");
    $this->assertSame("required", $options["authenticatorSelection"]["userVerification"]);
    $this->assertSame("required", $options["authenticatorSelection"]["residentKey"]);
    // 仅测试使用固定 EC 私钥，避免测试依赖 OpenSSL 的全局随机状态文件写权限。
    $der = hex2bin("30310201010420" . str_repeat("00", 31) . "01a00a06082a8648ce3d030107");
    $private = openssl_pkey_get_private(
      "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----"
    );
    $details = openssl_pkey_get_details($private);
    $credential = random_bytes(32);
    $cose = "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . $details["ec"]["x"] . "\x22\x58\x20" . $details["ec"]["y"];
    $authData =
      hash("sha256", config("security.passkey_rp_id"), true) .
      "\x45" .
      pack("N", 0) .
      str_repeat("\x00", 16) .
      pack("n", strlen($credential)) .
      $credential .
      $cose;
    $attestation = "\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData\x59" . pack("n", strlen($authData)) . $authData;
    $client = json_encode([
      "type" => "webauthn.create",
      "challenge" => $options["challenge"],
      "origin" => config("security.passkey_origin"),
      "crossOrigin" => false,
    ]);
    $payload = [
      "id" => $this->encoded($credential),
      "name" => "My device",
      "clientDataJSON" => $this->encoded($client),
      "attestationObject" => $this->encoded($attestation),
      "transports" => ["internal"],
    ];

    return ["private" => $private, "id" => $payload["id"], "userHandle" => $options["user"]["id"], "registration" => $payload];
  }

  private function register(User|AdminUser $user): array
  {
    $key = $this->enrollment($user);
    $key["record"] = $this->postJson(($user instanceof AdminUser ? "/admin" : "") . "/settings/security/passkeys", $key["registration"])
      ->assertCreated()
      ->json("passkey");

    return $key;
  }

  private function assertion(array $key, string $challenge, int $counter = 1, array $changes = []): array
  {
    $client = json_encode([
      "type" => "webauthn.get",
      "challenge" => $challenge,
      "origin" => $changes["origin"] ?? config("security.passkey_origin"),
      "crossOrigin" => false,
    ]);
    $authData =
      hash("sha256", $changes["rpId"] ?? config("security.passkey_rp_id"), true) . chr($changes["flags"] ?? 5) . pack("N", $counter);
    openssl_sign($authData . hash("sha256", $client, true), $signature, $key["private"], OPENSSL_ALGO_SHA256);

    return [
      "id" => $key["id"],
      "userHandle" => $changes["userHandle"] ?? $key["userHandle"],
      "clientDataJSON" => $this->encoded($client),
      "authenticatorData" => $this->encoded($authData),
      "signature" => $this->encoded($signature),
    ];
  }

  private function logout(): void
  {
    $this->post("/logout");
    Auth::forgetGuards();
    $this->assertGuest("web");
  }

  public function test_registration_saves_public_key_without_second_authentication_and_passkey_alone_logs_in(): void
  {
    $user = User::factory()->create();
    $key = $this->register($user);
    $this->assertDatabaseCount("passkeys", 1);
    $this->assertArrayNotHasKey("public_key", $key["record"]);
    $this->assertArrayNotHasKey("credential_id", $key["record"]);
    $this->assertSame($user->id, Passkey::firstOrFail()->user_id);
    $this->postJson("/settings/security/passkeys", $key["registration"])->assertUnprocessable();
    // 已绑定 OTP 的用户仍可独立使用 Passkey 登录。
    $user->forceFill(["otp_secret" => "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP", "otp_confirmed_at" => now()])->save();
    $this->logout();
    $options = $this->postJson("/login/passkey/options")->assertOk()->json("publicKey");
    $this->assertSame("required", $options["userVerification"]);
    $payload = $this->assertion($key, $options["challenge"]);

    $this->postJson("/login/passkey", $payload)->assertOk()->assertJsonPath("redirect", "/");
    $this->assertAuthenticatedAs($user, "web");
    $this->assertGuest("admin");
    $this->assertSame(1, Passkey::firstOrFail()->sign_count);
    $this->assertNotNull(Passkey::firstOrFail()->last_used_at);
    $this->logout();
    $this->postJson("/login/passkey", $payload)->assertUnprocessable();
    $this->assertGuest("web");
  }

  public function test_wrong_origin_rp_user_handle_signature_or_missing_user_verification_is_rejected(): void
  {
    $key = $this->register(User::factory()->create());
    $this->logout();
    foreach (
      [
        ["origin" => "https://evilweaveai.example.test"],
        ["rpId" => "different.example.test"],
        ["userHandle" => $this->encoded(random_bytes(32))],
        ["flags" => 1],
        ["badSignature" => true],
      ]
      as $changes
    ) {
      $challenge = $this->postJson("/login/passkey/options")->assertOk()->json("publicKey.challenge");
      $payload = $this->assertion($key, $challenge, 1, $changes);
      if (isset($changes["badSignature"])) {
        $payload["signature"] = $this->encoded(random_bytes(72));
      }
      $this->postJson("/login/passkey", $payload)->assertUnprocessable();
      $this->assertGuest("web");
    }
    $this->assertSame(0, Passkey::firstOrFail()->sign_count);
  }

  public function test_challenges_expire_and_disabled_accounts_cannot_use_existing_passkeys(): void
  {
    $this->freezeTime();
    $user = User::factory()->create();
    $key = $this->register($user);
    $this->logout();
    $challenge = $this->postJson("/login/passkey/options")->assertOk()->json("publicKey.challenge");
    $this->travel(6)->minutes();
    $this->postJson("/login/passkey", $this->assertion($key, $challenge))->assertUnprocessable();
    $challenge = $this->postJson("/login/passkey/options")->assertOk()->json("publicKey.challenge");
    $user->forceFill(["active" => false])->save();
    $this->postJson("/login/passkey", $this->assertion($key, $challenge))->assertUnprocessable();
    $this->assertGuest("web");
  }

  public function test_signature_counter_cannot_go_backwards(): void
  {
    $user = User::factory()->create();
    $key = $this->register($user);
    $this->logout();
    $challenge = $this->postJson("/login/passkey/options")->json("publicKey.challenge");
    $this->postJson("/login/passkey", $this->assertion($key, $challenge, 2))->assertOk();
    $this->logout();
    $challenge = $this->postJson("/login/passkey/options")->json("publicKey.challenge");
    $this->postJson("/login/passkey", $this->assertion($key, $challenge, 1))->assertUnprocessable();
    $this->assertGuest("web");
    $this->assertSame(2, Passkey::firstOrFail()->sign_count);
  }

  public function test_only_credential_owner_can_remove_passkey_and_guests_cannot_register(): void
  {
    $this->postJson("/settings/security/passkeys/options")->assertUnauthorized();
    $user = User::factory()->create();
    $key = $this->register($user);
    $this->actingAs(User::factory()->create(), "web")
      ->deleteJson("/settings/security/passkeys/" . $key["record"]["id"])
      ->assertNotFound();
    $this->assertDatabaseCount("passkeys", 1);
    $this->actingAs($user, "web")
      ->deleteJson("/settings/security/passkeys/" . $key["record"]["id"])
      ->assertOk();
    $this->assertDatabaseCount("passkeys", 0);
  }

  public function test_other_users_and_expired_registrations_cannot_save_a_credential(): void
  {
    $this->freezeTime();
    $owner = User::factory()->create();
    $key = $this->enrollment($owner);
    $this->actingAs(User::factory()->create(), "web")
      ->postJson("/settings/security/passkeys", $key["registration"])
      ->assertUnprocessable();
    $this->assertDatabaseCount("passkeys", 0);
    $key = $this->enrollment($owner);
    $this->travel(6)->minutes();
    $this->postJson("/settings/security/passkeys", $key["registration"])->assertUnprocessable();
    $this->assertDatabaseCount("passkeys", 0);
  }

  public function test_registration_rejects_wrong_origin_or_malformed_attestation(): void
  {
    $user = User::factory()->create();
    $key = $this->enrollment($user);
    $client = json_decode(app(PasskeyService::class)->decode($key["registration"]["clientDataJSON"]), true);
    $client["origin"] = "https://evilweaveai.example.test";
    $payload = [...$key["registration"], "clientDataJSON" => $this->encoded(json_encode($client))];
    $this->postJson("/settings/security/passkeys", $payload)->assertUnprocessable();
    $key = $this->enrollment($user);
    $this->postJson("/settings/security/passkeys", [...$key["registration"], "attestationObject" => "AA"])->assertUnprocessable();
    $key = $this->enrollment($user);
    $this->postJson("/settings/security/passkeys", [
      ...$key["registration"],
      "attestationObject" => $this->encoded("\xa2\x63fmt\x64none\x67attStmt\xa0"),
    ])->assertUnprocessable();
    $this->assertDatabaseCount("passkeys", 0);
  }

  public function test_synced_passkeys_with_zero_counter_work_with_fresh_challenges(): void
  {
    $user = User::factory()->create();
    $key = $this->register($user);
    $this->logout();
    for ($attempt = 0; $attempt < 2; $attempt++) {
      $challenge = $this->postJson("/login/passkey/options")->assertOk()->json("publicKey.challenge");
      $this->postJson("/login/passkey", $this->assertion($key, $challenge, 0))->assertOk();
      $this->assertAuthenticatedAs($user, "web");
      $this->logout();
    }
    $this->assertSame(0, Passkey::firstOrFail()->sign_count);
  }

  public function test_admin_passkey_alone_logs_in_and_cannot_authenticate_member_or_be_deleted_by_member(): void
  {
    $admin = AdminUser::create([
      "name" => "Operator",
      "email" => "ops@example.test",
      "password" => "password",
      "role" => "support",
      "active" => true,
    ]);
    $member = User::factory()->create(["id" => $admin->id]);
    $key = $this->register($admin);
    $this->assertSame($admin->id, Passkey::firstOrFail()->admin_user_id);
    $this->assertNull(Passkey::firstOrFail()->user_id);
    $this->actingAs($member, "web")
      ->deleteJson("/settings/security/passkeys/" . $key["record"]["id"])
      ->assertNotFound();
    $admin->forceFill(["otp_secret" => "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP", "otp_confirmed_at" => now()])->save();
    $this->post("/logout");
    $this->post("/admin/logout");
    Auth::forgetGuards();
    $challenge = $this->postJson("/login/passkey/options")->assertOk()->json("publicKey.challenge");
    $this->postJson("/login/passkey", $this->assertion($key, $challenge))->assertUnprocessable();
    $this->assertGuest("web");
    $challenge = $this->postJson("/admin/login/passkey/options")->assertOk()->json("publicKey.challenge");
    $payload = $this->assertion($key, $challenge);
    $this->postJson("/admin/login/passkey", $payload)->assertOk()->assertJsonPath("redirect", "/admin");
    $this->assertAuthenticatedAs($admin, "admin");
    $this->assertGuest("web");
    $this->assertDatabaseHas("admin_audit_logs", ["admin_user_id" => $admin->id, "action" => "admin.login"]);
    $this->post("/admin/logout");
    Auth::forgetGuards();
    $this->postJson("/admin/login/passkey", $payload)->assertUnprocessable();
    $challenge = $this->postJson("/admin/login/passkey/options")->json("publicKey.challenge");
    $admin->forceFill(["active" => false])->save();
    $this->postJson("/admin/login/passkey", $this->assertion($key, $challenge, 2))->assertUnprocessable();
    $this->assertGuest("admin");
  }

  public function test_member_passkey_cannot_sign_in_as_admin_even_with_matching_account_id(): void
  {
    $admin = AdminUser::create([
      "name" => "Operator",
      "email" => "ops@example.test",
      "password" => "password",
      "role" => "support",
      "active" => true,
    ]);
    $key = $this->register(User::factory()->create(["id" => $admin->id]));
    $this->logout();
    $challenge = $this->postJson("/admin/login/passkey/options")->assertOk()->json("publicKey.challenge");
    $this->postJson("/admin/login/passkey", $this->assertion($key, $challenge))->assertUnprocessable();
    $this->assertGuest("admin");
    $this->assertGuest("web");
  }
}
