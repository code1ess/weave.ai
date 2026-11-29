<?php

namespace Tests\Feature;

use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
  public function test_local_proxy_preserves_https_in_login_redirect(): void
  {
    config(["trustedproxy.proxies" => ["127.0.0.1", "::1"]]);

    $this->withServerVariables(["REMOTE_ADDR" => "127.0.0.1"])
      ->get("http://weaveai.example.test/studio", ["X-Forwarded-Proto" => "https"])
      ->assertRedirect("https://weaveai.example.test/login");
  }

  public function test_external_client_cannot_spoof_https_or_forwarded_host(): void
  {
    config(["trustedproxy.proxies" => ["127.0.0.1", "::1"]]);

    $this->withServerVariables(["REMOTE_ADDR" => "198.51.100.10"])
      ->get("http://weaveai.example.test/studio", [
        "X-Forwarded-Proto" => "https",
        "X-Forwarded-Host" => "attacker.example.test",
      ])
      ->assertRedirect("http://weaveai.example.test/login");
  }

  public function test_proxy_headers_are_ignored_when_no_proxy_is_configured(): void
  {
    config(["trustedproxy.proxies" => []]);

    $this->withServerVariables(["REMOTE_ADDR" => "127.0.0.1"])
      ->get("http://weaveai.example.test/studio", ["X-Forwarded-Proto" => "https"])
      ->assertRedirect("http://weaveai.example.test/login");
  }
}
