<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
  public function create(Request $request)
  {
    $state = $request->session()->get("security.otp_login");
    $pending = $state && $state["expires"] >= now()->timestamp && $state["attempts"] < 5;
    if (!$pending) {
      $request->session()->forget("security.otp_login");
    }

    return Inertia::render("Auth", ["otpRequired" => (bool) $pending]);
  }

  public function register(Request $request)
  {
    $data = $request->validate([
      "name" => "required|string|max:100",
      "email" => "required|email|max:255|unique:users",
      "password" => ["required", "confirmed", Password::min(12)],
    ]);
    $user = User::create($data);
    Auth::guard("web")->login($user);
    $request->session()->regenerate();

    return Inertia::location("/");
  }

  public function login(Request $request)
  {
    $data = $request->validate(["email" => "required|email", "password" => "required|string"]);
    $guard = Auth::guard("web");
    $request->session()->forget("security");
    if (!$guard->validate([...$data, "active" => true])) {
      throw ValidationException::withMessages(["email" => __("邮箱或密码不正确。")]);
    }
    $attempted = $guard->getLastAttempted();
    $requiresOtp = DB::transaction(function () use ($request, $guard, $attempted): bool {
      $user = User::whereKey($attempted->id)->lockForUpdate()->firstOrFail();
      if (!$user->active || !hash_equals($attempted->password, $user->password)) {
        throw ValidationException::withMessages(["email" => __("邮箱或密码不正确。")]);
      }
      if ($user->otp_confirmed_at) {
        // 密码验证通过后仍保持访客状态，只有第二因素验证成功才建立登录会话。
        $request->session()->put("security.otp_login", [
          "user_id" => $user->id,
          "password_version" => hash("sha256", $user->password),
          "expires" => now()->addMinutes(5)->timestamp,
          "attempts" => 0,
        ]);

        return true;
      }
      $guard->login($user);

      return false;
    });
    $request->session()->regenerate();
    $request->session()->forget("url.intended");

    return Inertia::location($requiresOtp ? "/login" : "/");
  }

  public function logout(Request $request)
  {
    Auth::guard("web")->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return Inertia::location("/");
  }
}
