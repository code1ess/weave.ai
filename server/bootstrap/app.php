<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetInterface;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
  ->withRouting(web: __DIR__ . "/../routes/web.php", commands: __DIR__ . "/../routes/console.php", health: "/up")
  ->withMiddleware(function (Middleware $middleware): void {
    $middleware->redirectGuestsTo(fn(Request $request) => $request->is("admin", "admin/*") ? "/admin/login" : "/login");
    $middleware->redirectUsersTo(fn(Request $request) => $request->is("admin", "admin/*") ? "/admin" : "/studio");
    $middleware->web(append: [EnsureActiveUser::class, SetInterface::class, HandleInertiaRequests::class]);
  })
  ->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->dontFlash(["code"]);
    $exceptions->render(function (AuthenticationException $exception, Request $request): ?Response {
      if ($request->header("X-Inertia") && !$request->expectsJson() && !$request->is("api/*")) {
        // 认证失败可能先于 Inertia 中间件发生，使用相对地址直接打开对应登录页。
        return Inertia::location($request->is("admin", "admin/*") ? "/admin/login" : "/login");
      }

      return null;
    });
    $exceptions->shouldRenderJsonWhen(fn(Request $request) => $request->is("api/*") || $request->expectsJson());
  })
  ->create();
