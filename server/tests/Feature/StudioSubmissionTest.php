<?php

namespace Tests\Feature;

use App\Models\GenerationTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudioSubmissionTest extends TestCase
{
  use RefreshDatabase;

  public function test_submission_uses_same_origin_redirect_and_returns_new_idea_to_inertia(): void
  {
    Http::preventStrayRequests();
    Queue::fake();
    config(["trustedproxy.proxies" => []]);
    $this->actingAs(User::factory()->create(), "web")
      ->withHeader("X-Forwarded-Proto", "https")
      ->get("http://weaveai.example.test/studio")
      ->assertOk()
      ->assertInertia(fn(Assert $page) => $page->where("tasks.data", []));
    $this->withHeaders(["X-Inertia" => "true", "X-Inertia-Version" => Inertia::getVersion()]);

    $response = $this->post("http://weaveai.example.test/tasks", [
      "kind" => "text_to_image",
      "prompt" => "A new idea visible immediately",
      "idempotency_key" => "b810f941-27a8-4a66-a477-4b70e1368096",
    ]);

    $response->assertHeader("Location", "/studio")->assertStatus(303)->assertSessionHasNoErrors();
    $this->get("http://weaveai.example.test" . $response->headers->get("Location"))
      ->assertOk()
      ->assertHeader("X-Inertia", "true")
      ->assertJsonPath("component", "Studio")
      ->assertJsonCount(1, "props.tasks.data")
      ->assertJsonPath("props.tasks.data.0.prompt", "A new idea visible immediately")
      ->assertJsonPath("props.tasks.data.0.status", "pending");
    $this->assertDatabaseCount("generation_tasks", 1);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
  }

  public function test_cancel_uses_same_origin_redirect_and_returns_updated_idea_without_duplicate_events(): void
  {
    config(["trustedproxy.proxies" => []]);
    $user = User::factory()->create();
    $task = GenerationTask::create([
      "user_id" => $user->id,
      "kind" => "text_to_image",
      "prompt" => "Cancel this idea",
      "status" => "pending",
      "idempotency_key" => "b810f941-27a8-4a66-a477-4b70e1368096",
    ]);
    $this->actingAs($user, "web")->withHeader("X-Forwarded-Proto", "https")->get("http://weaveai.example.test/studio")->assertOk();
    $this->withHeaders(["X-Inertia" => "true", "X-Inertia-Version" => Inertia::getVersion()]);

    $response = $this->post("http://weaveai.example.test/tasks/" . $task->id . "/cancel");

    $response->assertHeader("Location", "/studio")->assertStatus(303)->assertSessionHasNoErrors();
    $this->get("http://weaveai.example.test" . $response->headers->get("Location"))
      ->assertOk()
      ->assertHeader("X-Inertia", "true")
      ->assertJsonPath("props.tasks.data.0.id", $task->id)
      ->assertJsonPath("props.tasks.data.0.status", "cancelled");
    $this->assertSame("cancelled", $task->fresh()->status);
    $this->post("http://weaveai.example.test/tasks/" . $task->id . "/cancel")->assertStatus(303);
    $this->assertSame(1, DB::table("task_events")->where("task_id", $task->id)->where("type", "user.cancelled")->count());
  }
}
