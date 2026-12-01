<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginNavigationTest extends TestCase
{
  use RefreshDatabase;

  public function test_inertia_login_navigates_to_homepage_with_fresh_authenticated_state(): void
  {
    $user = User::factory()->create();

    $response = $this->withSession(["url.intended" => url("/works")])
      ->withHeader("X-Inertia", "true")
      ->post("/login", ["email" => $user->email, "password" => "password"]);

    $response->assertConflict()->assertHeader("X-Inertia-Location", "/")->assertSessionHasNoErrors()->assertSessionMissing("url.intended");
    $this->assertAuthenticatedAs($user, "web");
    $this->assertGuest("admin");

    $cookie = $response->getCookie(config("session.cookie"), false);
    $this->assertNotNull($cookie);
    Auth::forgetGuards();
    $this->flushHeaders();
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
      ->get("/")
      ->assertOk()
      ->assertInertia(fn(Assert $page) => $page->component("Home", false)->where("auth.user.id", $user->id));
  }

  public function test_invalid_inertia_login_stays_on_login_form_without_homepage_navigation(): void
  {
    $user = User::factory()->create();

    $this->from("/login")
      ->withHeader("X-Inertia", "true")
      ->post("/login", ["email" => $user->email, "password" => "incorrect-password"])
      ->assertRedirect("/login")
      ->assertSessionHasErrors("email")
      ->assertHeaderMissing("X-Inertia-Location");

    $this->assertGuest("web");
  }
}
