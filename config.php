<?php

// ==================================================
// STUDIO RESERVE  設定の読み込み
//
// 秘密情報はコードに書かず、プロジェクト直下の .env に書きます。
// .env は Git に入れません（.env.example を見本にして作ってください）。
// ==================================================


function load_env_file($path) {

  if (!is_readable($path)) {
    return [];
  }

  $values = [];

  foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {

    $line = trim($line);

    if ($line === '' || $line[0] === '#') {
      continue;
    }

    $pos = strpos($line, '=');

    if ($pos === false) {
      continue;
    }

    $key = trim(substr($line, 0, $pos));
    $value = trim(substr($line, $pos + 1));

    // 前後の " または ' を外す
    if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
      $value = substr($value, 1, -1);
    }

    $values[$key] = $value;
  }

  return $values;
}


// サーバーの環境変数があればそちらを優先し、なければ .env の値を使う
function config_value($key) {

  static $env = null;

  if ($env === null) {
    $env = load_env_file(__DIR__ . '/.env');
  }

  $value = getenv($key);

  if ($value === false || $value === '') {
    $value = $env[$key] ?? '';
  }

  if ($value === '') {
    http_response_code(500);
    exit('設定が不足しています: ' . $key . '（.env を確認してください）');
  }

  return $value;
}
