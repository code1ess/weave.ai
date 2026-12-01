<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestNavigationTest extends TestCase
{
  use RefreshDatabase;

  public static function protectedPages(): array
  {
    return [
      "studio" => ["/studio"],
      "text to image" => ["/studio?kind=text_to_image"],
      "image editing" => ["/studio?kind=image_to_image"],
      "photo animation" => ["/studio?kind=image_to_video"],
      "my creations" => ["/works"],
      "asset library" => ["/assets"],
      "wallet" => ["/wallet"],
      "settings" => ["/settings"],
      "support" => ["/support"],
    ];
  }

  #[DataProvider("protectedPages")]
  public function test_guest_inertia_navigation_starts_same_origin_login_visit(string $path): void
  {
    config(["trustedproxy.proxies" => []]);

    $this->withHeaders(["X-Inertia" => "true", "Accept" => "text/html", "X-Forwarded-Proto" => "https"])
      ->get("http://weaveai.example.test" . $path)
      ->assertConflict()
      ->assertHeader("X-Inertia-Location", "/login");

    $this->assertGuest("web");
  }

  public function test_home_templates_and_help_remain_public(): void
  {
    foreach (["/", "/templates", "/help"] as $path) {
      $this->get($path)->assertOk();
    }
    $this->assertGuest("web");
  }

  public function test_json_requests_still_receive_unauthorized_responses(): void
  {
    $this->withHeader("X-Inertia", "true")->getJson("/wallet")->assertUnauthorized()->assertHeaderMissing("X-Inertia-Location");
    $this->postJson("/tasks", [])->assertUnauthorized()->assertHeaderMissing("X-Inertia-Location");
  }

  public function test_admin_navigation_uses_its_own_login_page(): void
  {
    $this->withHeader("X-Inertia", "true")->get("/admin")->assertConflict()->assertHeader("X-Inertia-Location", "/admin/login");
    $this->assertGuest("admin");
  }

  public function test_protected_menu_starts_login_visit_after_logout(): void
  {
    $this->actingAs(User::factory()->create(), "web")
      ->get("/studio")
      ->assertOk();
    $this->withHeader("X-Inertia", "true")->post("/logout")->assertConflict()->assertHeader("X-Inertia-Location", "/");

    $this->get("/works")->assertConflict()->assertHeader("X-Inertia-Location", "/login");
    $this->assertGuest("web");
  }
}
