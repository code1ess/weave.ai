<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminSettingsSecurityTest extends TestCase
{
  use RefreshDatabase;

  private function admin(string $email = "ops@example.test"): AdminUser
  {
    return AdminUser::create([
      "name" => "Operator",
      "email" => $email,
      "password" => "secure-password",
      "role" => "support",
      "active" => true,
    ]);
  }

  private function code(string $secret): string
  {
    return (new Google2FA())->oathTotp($secret, intdiv(now()->timestamp, 30));
  }

  public function test_settings_are_private_and_profile_changes_only_affect_current_admin(): void
  {
    $this->get("/admin/settings")->assertRedirect("/admin/login");
    $member = User::factory()->create();
    $this->actingAs($member, "web")->postJson("/admin/settings/security/otp/start")->assertUnauthorized();
    $admin = $this->admin();
    $other = $this->admin("other@example.test");
    $this->actingAs($admin, "admin")
      ->get("/admin/settings")
      ->assertOk()
      ->assertInertia(
        fn($page) => $page->component("Admin/Settings", false)->where("profile.email", $admin->email)->where("security.otp_bound", false)
      );
    $this->put("/admin/settings", [
      "name" => "New nickname",
      "email" => "updated@example.test",
      "id" => $other->id,
      "role" => "superadmin",
      "active" => false,
    ])->assertRedirect("/admin/settings");
    $this->assertSame("updated@example.test", $admin->fresh()->email);
    $this->assertSame("New nickname", $admin->fresh()->name);
    $this->assertSame("support", $admin->fresh()->role);
    $this->assertTrue($admin->fresh()->active);
    $this->assertSame("other@example.test", $other->fresh()->email);
    $this->assertSame($member->email, $member->fresh()->email);
    $this->put("/admin/settings", ["name" => "Valid", "email" => $other->email])->assertSessionHasErrors("email");
    $this->assertDatabaseHas("admin_audit_logs", ["admin_user_id" => $admin->id, "action" => "admin.profile.updated"]);
  }

  public function test_avatar_is_validated_stored_as_uuid_and_replaced_without_creating_member_assets(): void
  {
    config(["assets.disk" => "r2", "filesystems.disks.r2.url" => "https://media.example.test"]);
    Storage::fake("r2");
    $admin = $this->admin();
    $this->actingAs($admin, "admin")
      ->postJson("/admin/settings/avatar", ["file" => UploadedFile::fake()->create("bad.svg", 1, "image/svg+xml")])
      ->assertUnprocessable();
    $this->postJson("/admin/settings/avatar", ["file" => UploadedFile::fake()->image("portrait.png")])
      ->assertOk()
      ->assertJsonStructure(["avatar_url"]);
    $first = $admin->fresh()->avatar_path;
    $this->assertMatchesRegularExpression('~^admin-avatars/[0-9a-f-]{36}\.png$~', $first);
    Storage::disk("r2")->assertExists($first);
    $this->get("/admin/settings/avatar")->assertRedirect(Storage::disk("r2")->url($first));
    $this->postJson("/admin/settings/avatar", ["file" => UploadedFile::fake()->image("next.jpg")])->assertOk();
    Storage::disk("r2")->assertMissing($first);
    Storage::disk("r2")->assertExists($admin->fresh()->avatar_path);
    $this->assertDatabaseCount("assets", 0);
    $this->actingAs($admin->fresh(), "admin")
      ->get("/admin")
      ->assertInertia(fn($page) => $page->where("admin.avatar_url", $admin->fresh()->avatar_url));
  }

  public function test_admin_otp_setup_and_recovery_codes_are_separate_from_member_storage_and_session(): void
  {
    $this->freezeTime();
    $admin = $this->admin();
    $member = User::factory()->create(["id" => $admin->id]);
    $this->post("/login", ["email" => $member->email, "password" => "password"])->assertRedirect("/");
    $memberSetup = $this->postJson("/settings/security/otp/start")->assertOk()->json();
    $adminSetup = $this->actingAs($admin, "admin")->postJson("/admin/settings/security/otp/start")->assertOk()->json();
    $this->postJson("/admin/settings/security/otp/confirm", ["code" => $this->code($adminSetup["secret"])])
      ->assertOk()
      ->assertJsonCount(8, "recovery_codes");
    $this->assertSame($adminSetup["secret"], $admin->fresh()->otp_secret);
    $this->assertNotSame($adminSetup["secret"], DB::table("admin_users")->where("id", $admin->id)->value("otp_secret"));
    $this->assertNull($member->fresh()->otp_secret);
    $this->postJson("/settings/security/otp/confirm", ["code" => $this->code($memberSetup["secret"])])->assertOk();
    $this->assertSame($memberSetup["secret"], $member->fresh()->otp_secret);
    $this->assertNotSame($member->fresh()->otp_secret, $admin->fresh()->otp_secret);
    $this->assertArrayNotHasKey("otp_secret", $admin->fresh()->toArray());
    $this->post("/admin/logout")->assertRedirect("/admin/login");
    Auth::forgetGuards();
    $this->assertAuthenticatedAs($member, "web");
    $this->assertGuest("admin");
  }

  public function test_admin_password_requires_otp_and_only_successful_second_factor_is_audited(): void
  {
    $this->freezeTime();
    $admin = $this->admin();
    $secret = $this->actingAs($admin, "admin")->postJson("/admin/settings/security/otp/start")->json("secret");
    $recovery = $this->postJson("/admin/settings/security/otp/confirm", ["code" => $this->code($secret)])
      ->assertOk()
      ->json("recovery_codes");
    $this->post("/admin/logout");
    Auth::forgetGuards();
    $this->travel(31)->seconds();
    $this->post("/admin/login", ["email" => $admin->email, "password" => "secure-password"])->assertRedirect("/admin/login");
    $this->assertGuest("admin");
    $this->assertDatabaseMissing("admin_audit_logs", ["action" => "admin.login"]);
    $this->get("/admin/login")->assertInertia(fn($page) => $page->where("otpRequired", true));
    $this->post("/login/otp", ["code" => $recovery[0]])->assertSessionHasErrors("code");
    $this->post("/admin/login/otp", ["code" => "invalid"])->assertSessionHasErrors("code");
    $this->post("/admin/login/otp", ["code" => $this->code($secret)])->assertRedirect("/admin");
    $this->assertAuthenticatedAs($admin, "admin");
    $this->assertGuest("web");
    $this->assertDatabaseHas("admin_audit_logs", ["admin_user_id" => $admin->id, "action" => "admin.login"]);
    $this->postJson("/admin/settings/security/otp/disable", ["code" => $recovery[0]])->assertOk();
    $this->assertNull($admin->fresh()->otp_secret);
    $this->assertDatabaseHas("admin_audit_logs", ["action" => "admin.otp.disabled"]);
  }

  public function test_disabled_admin_or_changed_password_cannot_finish_pending_otp_login(): void
  {
    $this->freezeTime();
    $admin = $this->admin();
    $admin->forceFill(["otp_secret" => "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP", "otp_confirmed_at" => now()])->save();
    $this->post("/admin/login", ["email" => $admin->email, "password" => "secure-password"]);
    $admin->forceFill(["password" => "new-password"])->save();
    $this->post("/admin/login/otp", ["code" => $this->code($admin->otp_secret)])->assertSessionHasErrors("code");
    $this->assertGuest("admin");
    $this->post("/admin/login", ["email" => $admin->email, "password" => "new-password"]);
    $admin->forceFill(["active" => false])->save();
    $this->post("/admin/login/otp", ["code" => $this->code($admin->otp_secret)])->assertSessionHasErrors("code");
    $this->assertGuest("admin");
  }
}
