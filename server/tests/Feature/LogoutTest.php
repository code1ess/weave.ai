<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LogoutTest extends TestCase
{
  use RefreshDatabase;

  public function test_user_logout_returns_to_guest_homepage_and_revokes_access_to_studio(): void
  {
    $user = User::factory()->create();

    $this->actingAs($user, "web")
      ->withSession(["url.intended" => url("/works")])
      ->withHeader("X-Inertia", "true")
      ->post("/logout")
      ->assertConflict()
      ->assertHeader("X-Inertia-Location", "/");

    $this->assertGuest("web");
    $this->flushHeaders();
    $this->get("/")->assertOk()->assertInertia(fn(Assert $page) => $page->component("Home", false)->where("auth.user", null));
    $this->get("/studio")->assertRedirect("/login");
  }
}
