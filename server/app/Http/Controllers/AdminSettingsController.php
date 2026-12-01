<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AdminSettingsController extends Controller
{
  public function index(Request $request): Response
  {
    $admin = $request->user("admin")->fresh();

    return Inertia::render("Admin/Settings", [
      "profile" => $admin->only("name", "email", "avatar_url"),
      "security" => [
        "otp_bound" => $admin->otp_confirmed_at !== null,
        "recovery_codes_remaining" => count($admin->otp_recovery_codes ?? []),
        "passkeys" => $admin
          ->passkeys()
          ->latest()
          ->get(["id", "name", "created_at", "last_used_at"]),
      ],
    ]);
  }

  public function update(Request $request): RedirectResponse
  {
    $data = $request->validate([
      "name" => "required|string|max:100",
      "email" => ["required", "email", "max:255", Rule::unique("admin_users")->ignore($request->user("admin")->id)],
    ]);
    DB::transaction(function () use ($request, $data): void {
      $admin = AdminUser::whereKey($request->user("admin")->id)
        ->lockForUpdate()
        ->firstOrFail();
      abort_unless($admin->canAccess("console"), 403);
      $admin->fill($data)->save();
      DB::table("admin_audit_logs")->insert([
        "admin_user_id" => $admin->id,
        "action" => "admin.profile.updated",
        "subject" => (string) $admin->id,
        "created_at" => now(),
      ]);
    });

    return redirect()->away("/admin/settings", 303);
  }

  public function avatar(Request $request): JsonResponse
  {
    $request->validate(["file" => "required|file|image|mimes:jpg,jpeg,png,webp|max:10240|dimensions:max_width=8192,max_height=8192"]);
    $disk = config("assets.disk");
    abort_if($disk === "r2" && !config("filesystems.disks.r2.url"), 503, __("资产公开域名尚未配置。"));
    $file = $request->file("file");
    $path = $file->storeAs("admin-avatars", Str::uuid() . "." . $file->extension(), $disk);
    abort_unless($path, 503, __("文件保存失败，请重试。"));
    try {
      [$oldDisk, $oldPath] = DB::transaction(function () use ($request, $disk, $path): array {
        $admin = AdminUser::whereKey($request->user("admin")->id)
          ->lockForUpdate()
          ->firstOrFail();
        abort_unless($admin->canAccess("console"), 403);
        $old = [$admin->avatar_disk, $admin->avatar_path];
        $admin->forceFill(["avatar_disk" => $disk, "avatar_path" => $path])->save();
        DB::table("admin_audit_logs")->insert([
          "admin_user_id" => $admin->id,
          "action" => "admin.avatar.updated",
          "subject" => (string) $admin->id,
          "created_at" => now(),
        ]);

        return $old;
      });
    } catch (Throwable $error) {
      Storage::disk($disk)->delete($path);
      throw $error;
    }
    if ($oldDisk && $oldPath) {
      try {
        Storage::disk($oldDisk)->delete($oldPath);
      } catch (Throwable $error) {
        report($error);
      }
    }

    return response()
      ->json(["avatar_url" => $request->user("admin")->fresh()->avatar_url])
      ->header("Cache-Control", "no-store, private");
  }

  public function showAvatar(Request $request): RedirectResponse|StreamedResponse
  {
    $admin = $request->user("admin")->fresh();
    abort_unless($admin->avatar_disk && $admin->avatar_path, 404);
    if ($admin->avatar_disk === "r2") {
      return redirect()
        ->away(Storage::disk("r2")->url($admin->avatar_path))
        ->header("Cache-Control", "no-store, private");
    }

    return Storage::disk($admin->avatar_disk)->response($admin->avatar_path, null, [
      "Cache-Control" => "no-store, private",
      "X-Content-Type-Options" => "nosniff",
    ]);
  }
}
