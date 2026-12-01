<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
  use RefreshDatabase;

  public function test_registration_logs_in_new_user_and_preserves_login_on_next_request(): void
  {
    // 在隔离数据库中启用真实 CSRF 校验，验证注册页面使用的会话流程。
    $this->app["env"] = "local";
    $this->get("/login")->assertOk();
    $sessionId = session()->getId();

    $response = $this->withHeader("X-Inertia", "true")->post("/register", [
      "name" => "New Creator",
      "email" => "creator@example.test",
      "password" => "secure-registration-password",
      "password_confirmation" => "secure-registration-password",
      "_token" => session()->token(),
    ]);

    $response->assertSessionHasNoErrors()->assertConflict()->assertHeader("X-Inertia-Location", "/");
    $this->assertDatabaseCount("users", 1);
    $user = User::where("email", "creator@example.test")->firstOrFail();
    $this->assertSame("New Creator", $user->name);
    $this->assertTrue(Hash::check("secure-registration-password", $user->password));
    $this->assertAuthenticatedAs($user, "web");
    $this->assertGuest("admin");
    $this->assertNotSame($sessionId, session()->getId());

    $cookie = $response->getCookie(config("session.cookie"), false);
    $this->assertNotNull($cookie);
    Auth::forgetGuards();
    $this->flushHeaders();
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
      ->get("/studio")
      ->assertOk()
      ->assertInertia(fn(Assert $page) => $page->component("Studio", false)->where("auth.user.id", $user->id));
    $this->assertAuthenticatedAs($user, "web");
  }

  public function test_invalid_registration_does_not_create_or_authenticate_user(): void
  {
    $this->from("/login")
      ->post("/register", [
        "name" => "New Creator",
        "email" => "creator@example.test",
        "password" => "secure-registration-password",
        "password_confirmation" => "different-registration-password",
      ])
      ->assertRedirect("/login")
      ->assertSessionHasErrors("password");

    $this->assertDatabaseCount("users", 0);
    $this->assertGuest("web");
  }

  public function test_duplicate_email_registration_does_not_log_in_existing_user(): void
  {
    $user = User::factory()->create();

    $this->post("/register", [
      "name" => "Another Creator",
      "email" => $user->email,
      "password" => "secure-registration-password",
      "password_confirmation" => "secure-registration-password",
    ])->assertSessionHasErrors("email");

    $this->assertDatabaseCount("users", 1);
    $this->assertSame($user->name, $user->fresh()->name);
    $this->assertGuest("web");
  }
}
