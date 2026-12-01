<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\GenerationTask;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AdminController extends Controller
{
  public function loginPage(Request $request)
  {
    $state = $request->session()->get("admin_security.otp_login");
    $pending = $state && $state["expires"] >= now()->timestamp && $state["attempts"] < 5;
    if (!$pending) {
      $request->session()->forget("admin_security.otp_login");
    }

    return Inertia::render("Admin/Login", ["otpRequired" => (bool) $pending]);
  }

  public function login(Request $request)
  {
    $data = $request->validate(["email" => "required|email", "password" => "required|string"]);
    $guard = Auth::guard("admin");
    $request->session()->forget("admin_security");
    if (!$guard->validate([...$data, "active" => true])) {
      throw ValidationException::withMessages(["email" => __("账号或密码不正确，或账号已停用。")]);
    }
    $attempted = $guard->getLastAttempted();
    $requiresOtp = DB::transaction(function () use ($request, $guard, $attempted): bool {
      $admin = AdminUser::whereKey($attempted->id)->lockForUpdate()->firstOrFail();
      if (!$admin->canAccess("console") || !hash_equals($admin->password, $attempted->password)) {
        throw ValidationException::withMessages(["email" => __("账号或密码不正确，或账号已停用。")]);
      }
      if ($admin->otp_confirmed_at) {
        $request->session()->put("admin_security.otp_login", [
          "user_id" => $admin->id,
          "password_version" => hash("sha256", $admin->password),
          "expires" => now()->addMinutes(5)->timestamp,
          "attempts" => 0,
        ]);

        return true;
      }
      DB::table("admin_audit_logs")->insert(["admin_user_id" => $admin->id, "action" => "admin.login", "created_at" => now()]);
      $guard->login($admin);

      return false;
    });
    $request->session()->regenerate();

    return Inertia::location($requiresOtp ? "/admin/login" : url("/admin"));
  }

  public function logout(Request $request)
  {
    DB::table("admin_audit_logs")->insert([
      "admin_user_id" => $request->user("admin")->id,
      "action" => "admin.logout",
      "created_at" => now(),
    ]);
    Auth::guard("admin")->logout();
    $request->session()->forget(["admin_security", "password_hash_admin"]);
    $request->session()->regenerate();
    $request->session()->regenerateToken();

    return Inertia::location("/admin/login");
  }

  public function dashboard()
  {
    return Inertia::render("Admin/Dashboard", [
      "counts" => [
        "users" => User::count(),
        "tasks" => GenerationTask::count(),
        "pending" => GenerationTask::where("status", "pending")->count(),
      ],
    ]);
  }

  public function tasks(Request $request)
  {
    $filters = $request->validate(["search" => "nullable|string|max:100", "moderation" => "nullable|in:pending,approved,rejected"]);

    return Inertia::render("Admin/Tasks", [
      "moderation" => $filters["moderation"] ?? "",
      "search" => $filters["search"] ?? "",
      "records" => GenerationTask::select("id", "user_id", "kind", "status", "moderation_status", "created_at")
        ->when($filters["search"] ?? null, fn($q, $search) => $q->where("id", $search))
        ->when($filters["moderation"] ?? null, fn($q, $value) => $q->where("moderation_status", $value))
        ->latest()
        ->paginate(20)
        ->withQueryString(),
    ]);
  }

  public function audit()
  {
    return Inertia::render("Admin/Records", [
      "title" => __("操作审计"),
      "search" => null,
      "records" => DB::table("admin_audit_logs")->orderByDesc("id")->paginate(20),
    ]);
  }
}
