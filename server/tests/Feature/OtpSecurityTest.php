<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OtpService;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class OtpSecurityTest extends TestCase
{
  use RefreshDatabase;

  private function code(string $secret): string
  {
    return (new Google2FA())->oathTotp($secret, intdiv(now()->timestamp, 30));
  }

  private function setupOtp(User $user): array
  {
    $setup = $this->actingAs($user, "web")->postJson("/settings/security/otp/start")->assertOk()->json();
    $result = $this->postJson("/settings/security/otp/confirm", ["code" => $this->code($setup["secret"])])
      ->assertOk()
      ->json();

    return [...$setup, ...$result];
  }

  public function test_setup_is_pending_until_valid_code_and_secrets_are_encrypted(): void
  {
    $this->freezeTime();
    $user = User::factory()->create(["email" => "otp-owner@example.test"]);
    $this->partialMock(OtpService::class, function ($mock): void {
      $mock->shouldReceive("generate")->once()->andReturn("JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP");
    });
    $setup = $this->actingAs($user, "web")
      ->postJson("/settings/security/otp/start")
      ->assertOk()
      ->assertHeader("Cache-Control", "no-store, private")
      ->json();
    $this->assertNull($user->fresh()->otp_confirmed_at);
    $this->assertNull($user->fresh()->otp_secret);
    $png = base64_decode(explode(",", $setup["qr"], 2)[1]);
    $uri = (new QRCode())->readFromBlob($png)->data;
    $this->assertStringContainsString("secret=" . $setup["secret"], $uri);

    $result = $this->postJson("/settings/security/otp/confirm", ["code" => $this->code($setup["secret"])])
      ->assertOk()
      ->assertJsonPath("bound", true)
      ->json();
    $this->assertNotNull($user->fresh()->otp_confirmed_at);
    $this->assertSame($setup["secret"], $user->fresh()->otp_secret);
    $this->assertNotSame($setup["secret"], DB::table("users")->where("id", $user->id)->value("otp_secret"));
    $this->assertCount(8, $result["recovery_codes"]);
    $this->assertArrayNotHasKey("otp_secret", $user->fresh()->toArray());
    $this->assertArrayNotHasKey("otp_recovery_codes", $user->fresh()->toArray());
    $this->postJson("/settings/security/otp/start")->assertConflict();
    $this->get("/settings")->assertOk()->assertDontSee($setup["secret"])->assertDontSee($result["recovery_codes"][0]);
  }

  public function test_wrong_expired_and_different_session_codes_do_not_bind(): void
  {
    $this->freezeTime();
    $user = User::factory()->create();
    $secret = $this->actingAs($user, "web")->postJson("/settings/security/otp/start")->json("secret");
    $wrong = str_pad((string) (((int) $this->code($secret) + 1) % 1000000), 6, "0", STR_PAD_LEFT);
    $this->postJson("/settings/security/otp/confirm", ["code" => $wrong])
      ->assertUnprocessable()
      ->assertJsonValidationErrors("code");
    $this->travel(11)->minutes();
    $this->postJson("/settings/security/otp/confirm", ["code" => $this->code($secret)])->assertUnprocessable();
    $this->assertNull($user->fresh()->otp_secret);
    $this->actingAs(User::factory()->create(), "web")
      ->postJson("/settings/security/otp/confirm", ["code" => $this->code($secret)])
      ->assertUnprocessable();
  }

  public function test_password_then_otp_are_required_and_the_same_otp_cannot_be_replayed(): void
  {
    $this->freezeTime();
    $user = User::factory()->create();
    $setup = $this->setupOtp($user);
    $this->post("/logout");
    Auth::forgetGuards();
    $this->travel(31)->seconds();

    $this->post("/login", ["email" => $user->email, "password" => "password"])->assertRedirect("/login");
    $this->assertGuest("web");
    $this->get("/studio")->assertRedirect("/login");
    $code = $this->code($setup["secret"]);
    $this->post("/login/otp", ["code" => $code])->assertRedirect("/");
    $this->assertAuthenticatedAs($user, "web");
    $this->post("/logout");
    Auth::forgetGuards();
    $this->post("/login", ["email" => $user->email, "password" => "password"])->assertRedirect("/login");
    $this->post("/login/otp", ["code" => $code])->assertSessionHasErrors("code");
    $this->assertGuest("web");
  }

  public function test_recovery_code_is_single_use_and_disable_requires_a_current_proof(): void
  {
    $this->freezeTime();
    $user = User::factory()->create();
    $setup = $this->setupOtp($user);
    $this->postJson("/settings/security/otp/disable", ["code" => "invalid"])->assertUnprocessable();
    $this->post("/logout");
    Auth::forgetGuards();
    $this->post("/login", ["email" => $user->email, "password" => "password"]);
    $this->post("/login/otp", ["code" => $setup["recovery_codes"][0]])->assertRedirect("/");
    $this->assertAuthenticatedAs($user, "web");
    $this->assertCount(7, $user->fresh()->otp_recovery_codes);
    $this->postJson("/settings/security/otp/disable", ["code" => $setup["recovery_codes"][0]])->assertUnprocessable();
    $this->postJson("/settings/security/otp/disable", ["code" => $setup["recovery_codes"][1]])->assertOk();
    $this->assertNull($user->fresh()->otp_secret);
    $this->assertNull($user->fresh()->otp_confirmed_at);
    $this->assertNull($user->fresh()->otp_recovery_codes);
  }

  public function test_expired_login_and_changed_password_or_disabled_user_cannot_complete_otp(): void
  {
    $this->freezeTime();
    $user = User::factory()->create();
    $setup = $this->setupOtp($user);
    $this->post("/logout");
    Auth::forgetGuards();
    $this->post("/login", ["email" => $user->email, "password" => "password"]);
    $this->travel(6)->minutes();
    $this->post("/login/otp", ["code" => $this->code($setup["secret"])])->assertSessionHasErrors("code");
    $this->assertGuest("web");
    $this->post("/login", ["email" => $user->email, "password" => "password"]);
    $user->forceFill(["password" => "changed-secure-password"])->save();
    $this->post("/login/otp", ["code" => $this->code($setup["secret"])])->assertSessionHasErrors("code");
    $this->assertGuest("web");
    $this->post("/login", ["email" => $user->email, "password" => "changed-secure-password"]);
    $user->forceFill(["active" => false])->save();
    $this->post("/login/otp", ["code" => $this->code($setup["secret"])])->assertSessionHasErrors("code");
    $this->assertGuest("web");
  }

  public function test_security_endpoints_require_user_authentication_and_csrf(): void
  {
    $this->postJson("/settings/security/otp/start")->assertUnauthorized();
    $this->actingAs(User::factory()->create(), "web");
    $this->app["env"] = "local";
    $this->postJson("/settings/security/otp/start")->assertStatus(419);
    $this->get("/settings")->assertOk();
    $this->postJson("/settings/security/otp/start", ["_token" => session()->token()])->assertOk();
  }

  public function test_too_many_failed_codes_and_cancelled_challenges_cannot_authenticate(): void
  {
    $this->freezeTime();
    $user = User::factory()->create();
    $this->setupOtp($user);
    $this->post("/logout");
    Auth::forgetGuards();
    $this->post("/login", ["email" => $user->email, "password" => "password"]);
    for ($attempt = 0; $attempt < 5; $attempt++) {
      $this->post("/login/otp", ["code" => "invalid-recovery-code"])
        ->assertSessionHasErrors("code")
        ->assertSessionMissing("_old_input.code");
    }
    $this->get("/login")->assertOk()->assertInertia(fn($page) => $page->where("otpRequired", false));
    $this->assertGuest("web");
    $this->post("/login", ["email" => $user->email, "password" => "password"]);
    $this->delete("/login/otp")->assertRedirect("/login");
    $this->get("/login")->assertOk()->assertInertia(fn($page) => $page->where("otpRequired", false));
    $this->assertGuest("web");
  }
}
