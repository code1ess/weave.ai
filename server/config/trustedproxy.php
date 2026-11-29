<?php

return [
  // 仅信任明确配置的代理，防止外部请求伪造来源地址和 HTTPS 协议。
  "proxies" => array_values(array_filter(array_map("trim", explode(",", (string) env("TRUSTED_PROXIES", ""))))),
];
