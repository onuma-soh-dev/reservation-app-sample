<?php

require_once __DIR__ . '/../config.php';

// ==================================================
// STUDIO RESERVE  Stripe決済
// ==================================================


// ==================================================
// 設定
// ==================================================

$appsScriptUrl =
  config_value('APPS_SCRIPT_URL');


// ★Stripeのテストキー
$stripeSecretKey =
  config_value('STRIPE_SECRET_KEY');


// Webhookのやり取りに使う合言葉（GASのスクリプトプロパティと同じ文字列）
$stripeWebhookApiSecret =
  config_value('STRIPE_WEBHOOK_API_SECRET');


// 決済後に戻ってくるURL
$publicBaseUrl =
  config_value('PUBLIC_BASE_URL');



// ==================================================
// 共通：Apps Script POST
// ==================================================

function callAppsScriptPost($appsScriptUrl, $data) {

  $options = [
    'http' => [
      'method' => 'POST',
      'header' => "Content-Type: application/json\r\n",
      'content' => json_encode($data, JSON_UNESCAPED_UNICODE),
      'timeout' => 20
    ]
  ];

  $context =
    stream_context_create($options);

  $response =
    @file_get_contents($appsScriptUrl, false, $context);

  if ($response === false) {
    return ['success' => false, 'message' => '通信に失敗しました'];
  }

  $result =
    json_decode($response, true);

  if (!is_array($result)) {
    return ['success' => false, 'message' => '正しいデータが返りませんでした'];
  }

  return $result;
}



// ==================================================
// 共通：Stripe API
// ==================================================

function stripeRequest($stripeSecretKey, $path, $params) {

  $ch =
    curl_init('https://api.stripe.com/v1/' . $path);

  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 25,
    CURLOPT_USERPWD => $stripeSecretKey . ':',
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query($params),
    CURLOPT_SSL_VERIFYPEER => false
  ]);

  $raw =
    curl_exec($ch);

  $code =
    curl_getinfo($ch, CURLINFO_HTTP_CODE);

  curl_close($ch);

  $result =
    json_decode($raw, true);

  if ($code < 200 || $code >= 300 || !is_array($result)) {
    throw new Exception('Stripeエラー: ' . $raw);
  }

  return $result;
}



// ==================================================
// Webhook（Stripeからの通知）
// ==================================================

if (isset($_GET['action']) && $_GET['action'] === 'webhook') {

  $raw =
    file_get_contents('php://input');

  $event =
    json_decode($raw, true);

  $object =
    $event['data']['object'] ?? [];

  $type =
    $event['type'] ?? '';

  $orderId =
    $object['client_reference_id'] ?? '';


  if ($type === 'checkout.session.completed' && ($object['payment_status'] ?? '') === 'paid') {

    callAppsScriptPost($appsScriptUrl, [
      'api' => 'stripeWebhook',
      'action' => 'confirmPayment',
      'secret' => $stripeWebhookApiSecret,
      'orderId' => $orderId,
      'stripeSessionId' => $object['id'] ?? '',
      'paymentIntentId' => $object['payment_intent'] ?? '',
      'amountTotal' => $object['amount_total'] ?? 0
    ]);

  } else if ($type === 'checkout.session.expired') {

    callAppsScriptPost($appsScriptUrl, [
      'api' => 'stripeWebhook',
      'action' => 'expirePayment',
      'secret' => $stripeWebhookApiSecret,
      'orderId' => $orderId,
      'stripeSessionId' => $object['id'] ?? ''
    ]);
  }


  http_response_code(200);

  echo 'ok';

  exit;
}



// ==================================================
// ここから下はログイン済みの会員のみ
// ==================================================

session_start();

if (empty($_SESSION['member'])) {
  header('Location: index.php');
  exit;
}



// ==================================================
// 決済ページへ進む
// ==================================================

$error = '';
$message = '';


if (isset($_GET['action']) && $_GET['action'] === 'checkout') {

  try {

    $date = $_POST['date'] ?? '';
    $start = $_POST['start'] ?? '';
    $end = $_POST['end'] ?? '';
    $memo = $_POST['memo'] ?? '';


    // 仮予約を作る（金額はGAS側で計算される）
    $holdResult =
      callAppsScriptPost($appsScriptUrl, [
        'api' => 'member',
        'action' => 'createHold',
        'memberId' => $_SESSION['member']['id'],
        'date' => $date,
        'start' => $start,
        'end' => $end,
        'memo' => $memo
      ]);

    if (empty($holdResult['success'])) {
      throw new Exception($holdResult['message'] ?? '予約に失敗しました');
    }

    $hold =
      $holdResult['hold'];


    // Stripeの決済ページを作る
    $session =
      stripeRequest($stripeSecretKey, 'checkout/sessions', [
        'mode' => 'payment',
        'payment_method_types[0]' => 'card',
        'client_reference_id' => $hold['id'],
        'line_items[0][price_data][currency]' => 'jpy',
        'line_items[0][price_data][product_data][name]' => 'ダンススタジオ ' . $date . ' ' . $start . '–' . $end,
        'line_items[0][price_data][unit_amount]' => (int)$hold['amount'],
        'line_items[0][quantity]' => 1,
        'expires_at' => time() + 31 * 60,
        'success_url' => $publicBaseUrl . '/stripe.php?action=success',
        'cancel_url' => $publicBaseUrl . '/index.php'
      ]);


    // セッションIDを予約に紐づける
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'member',
      'action' => 'attachCheckout',
      'id' => $hold['id'],
      'session' => $session['id']
    ]);


    header('Location: ' . $session['url']);

    exit;

  } catch (Exception $e) {

    $error = $e->getMessage();
  }
}


if (isset($_GET['action']) && $_GET['action'] === 'success') {

  $message =
    'お支払いを受け付けました。予約の確定はStripeからの通知後に反映されます。「予約履歴」でご確認ください。';
}

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>決済状況 | STUDIO RESERVE</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Hiragino Kaku Gothic ProN",Meiryo,sans-serif;background:#f4f7fc;color:#18263b}
header{background:#14243e;color:#fff;padding:22px max(18px,calc((100vw - 1060px)/2))}
header h1{margin:5px 0;font-size:23px}
header a{color:#d5e7ff;font-size:14px;text-decoration:none}
main{max-width:1060px;margin:22px auto;padding:0 14px}
.panel{background:#fff;border:1px solid #e2e9f4;border-radius:15px;padding:22px}
.error{background:#fff0f0;color:#9c2929;padding:13px;border-radius:9px;margin-bottom:16px;word-break:break-all}
.notice{background:#ecfdf5;color:#17664b;padding:13px;border-radius:9px;margin-bottom:16px}
.button{display:inline-block;background:#2563eb;border-radius:9px;padding:12px 18px;color:#fff;font-weight:700;text-decoration:none}
h2{font-size:19px;margin:0 0 16px}
</style>
</head>
<body>
<header>
  <h1>STUDIO RESERVE</h1>
  <a href="index.php">予約画面へ戻る</a>
</header>
<main>
<section class="panel">
  <h2>Stripe決済</h2>
  <?php if ($error !== '') { ?>
    <div class="error"><?php echo $error; ?></div>
  <?php } ?>
  <?php if ($message !== '') { ?>
    <div class="notice"><?php echo $message; ?></div>
  <?php } ?>
  <p><a class="button" href="index.php">予約履歴を確認</a></p>
</section>
</main>
</body>
</html>
