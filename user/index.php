<?php

require_once __DIR__ . '/../config.php';

session_start();

header('Content-Type: text/html; charset=UTF-8');


// ==================================================
// 設定
// ==================================================

// ★現在使っているApps Scriptの /exec URL

$appsScriptUrl =
  config_value('APPS_SCRIPT_URL');


// ==================================================
// 共通：JSONを返す
// ==================================================

function returnJson($data) {

  header('Content-Type: application/json; charset=UTF-8');

  echo json_encode($data, JSON_UNESCAPED_UNICODE);

  exit;
}



// ==================================================
// 共通：Apps Script GET
// ==================================================

function callAppsScriptGet($appsScriptUrl, $params) {

  $url =
    $appsScriptUrl . '?' . http_build_query($params);

  $response =
    @file_get_contents($url);

  if ($response === false) {
    return ['success' => false, 'message' => '通信に失敗しました'];
  }

  $data =
    json_decode($response, true);

  if (!is_array($data)) {
    return ['success' => false, 'message' => '正しいデータが返りませんでした'];
  }

  return $data;
}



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
// ログアウト
// ==================================================

if (isset($_GET['logout'])) {
  session_destroy();
  header('Location: ./');
  exit;
}



// ==================================================
// ログイン
// ==================================================

$loginError = '';


if (isset($_POST['login']) && isset($_POST['password'])) {

  $result =
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'member',
      'action' => 'memberLogin',
      'login' => trim($_POST['login']),
      'password' => $_POST['password']
    ]);


  if (!empty($result['success'])) {

    session_regenerate_id(true);

    $_SESSION['member'] = $result['member'];

    header('Location: ./');

    exit;

  } else {

    $loginError =
      $result['message'] ?? 'ログインできませんでした';
  }
}



// ==================================================
// 未ログイン画面
// ==================================================

if (empty($_SESSION['member'])) {

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>会員ログイン | STUDIO RESERVE</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Hiragino Kaku Gothic ProN",Meiryo,sans-serif;background:#f4f7fc;color:#18263b;display:flex;min-height:100vh;align-items:center;justify-content:center}
.login-box{background:#fff;border-radius:14px;box-shadow:0 5px 22px rgba(17,43,83,.1);padding:30px;width:100%;max-width:380px}
h1{font-size:20px;margin:0 0 6px;text-align:center}
.sub{color:#65758b;font-size:13px;text-align:center;margin-bottom:20px}
input{width:100%;padding:12px;border:1px solid #ced8e8;border-radius:9px;font-size:16px;margin-bottom:14px}
button{width:100%;padding:12px;border:0;border-radius:9px;background:#2563eb;color:#fff;font-size:15px;font-weight:700;cursor:pointer}
.error{color:#9c2929;font-size:13px;margin-bottom:12px;text-align:center}
</style>
</head>
<body>
<div class="login-box">
  <h1>STUDIO RESERVE</h1>
  <p class="sub">管理者から発行されたアカウントでログインしてください</p>
  <?php if ($loginError !== '') { ?>
    <div class="error"><?php echo $loginError; ?></div>
  <?php } ?>
  <form method="post">
    <input type="email" name="login" placeholder="メールアドレス" required autofocus>
    <input type="password" name="password" placeholder="パスワード" required>
    <button type="submit">ログイン</button>
  </form>
</div>
</body>
</html>
<?php

  exit;
}



// ==================================================
// ここから下はログイン済みのみ
// ==================================================

$memberId =
  $_SESSION['member']['id'];

$memberName =
  $_SESSION['member']['name'];


// 外部通信前にセッションのロックを解放する
if (session_status() === PHP_SESSION_ACTIVE) {
  session_write_close();
}



// ==================================================
// AJAX：空き時間
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'availability') {

  returnJson(
    callAppsScriptGet($appsScriptUrl, [
      'api' => 'member',
      'action' => 'availability',
      'date' => trim($_GET['date'] ?? '')
    ])
  );
}



// ==================================================
// AJAX：自分の予約
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'myBookings') {

  returnJson(
    callAppsScriptGet($appsScriptUrl, [
      'api' => 'member',
      'action' => 'myBookings',
      'memberId' => $memberId
    ])
  );
}



// ==================================================
// AJAX：予約をキャンセル
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'cancel') {

  returnJson(
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'member',
      'action' => 'cancel',
      'id' => trim($_POST['id'] ?? '')
    ])
  );
}

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>予約する | STUDIO RESERVE</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Hiragino Kaku Gothic ProN",Meiryo,sans-serif;background:#f4f7fc;color:#18263b}
header{background:#14243e;color:#fff;padding:22px max(18px,calc((100vw - 1060px)/2))}
header small{letter-spacing:.16em;color:#a6c9ff}
header h1{margin:5px 0;font-size:23px}
header a{color:#d5e7ff;font-size:14px;text-decoration:none}
main{max-width:1060px;margin:22px auto;padding:0 14px}
.panel{background:#fff;border:1px solid #e2e9f4;box-shadow:0 5px 22px rgba(17,43,83,.06);border-radius:15px;padding:22px;margin-bottom:16px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(235px,1fr));gap:15px}
.field{display:block;font-size:13px;font-weight:700;margin-bottom:6px}
input,textarea{padding:12px;width:100%;border:1px solid #ced8e8;border-radius:9px;font-size:16px}
button{background:#2563eb;border:0;border-radius:9px;padding:12px 18px;color:#fff;font-size:15px;font-weight:700;cursor:pointer}
button:disabled{background:#9db4e0;cursor:not-allowed}
button.gray{background:#6a7b94}
.muted{color:#65758b;font-size:13px}
.row{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap}
.slots{display:grid;grid-template-columns:repeat(auto-fill,minmax(94px,1fr));gap:8px}
.slot{border:1px solid #d0dceb;color:#1a365f;background:#fff;padding:10px;border-radius:8px;cursor:pointer;font-size:15px}
.slot[disabled]{background:#e9eef5;color:#93a0b3;cursor:not-allowed}
.slot.selected{background:#dbeafe;border:2px solid #2563eb;color:#1d4ed8}
table{border-collapse:collapse;width:100%;font-size:13px}
th,td{text-align:left;border-bottom:1px solid #e6eaf2;padding:10px 7px}
th{color:#607189}
.scroll{overflow:auto}
h2{font-size:19px;margin:0 0 16px}
.metric{font-size:26px;font-weight:800;color:#1d4ed8}
.msg{padding:12px;border-radius:9px;margin-bottom:12px;display:none}
.msg.ok{background:#ecfdf5;color:#17664b;display:block}
.msg.ng{background:#fff0f0;color:#9c2929;display:block}
</style>
</head>
<body>
<header>
  <small>DANCE STUDIO</small>
  <h1>STUDIO RESERVE</h1>
  <a href="?logout=1">ログアウト</a>
</header>
<main>

  <div id="message" class="msg"></div>

  <section class="panel">
    <div class="row">
      <div><h2>スタジオ予約</h2><p class="muted"><?php echo $memberName; ?> 様 / 30分 1,000円（税込）</p></div>
    </div>
  </section>

  <div class="grid">
    <section class="panel">
      <h2>1. 利用日を選択</h2>
      <label class="field">ご利用日</label>
      <input type="date" id="date">
      <p class="muted">営業時間：6:00〜23:30 / 30分単位 / 連続枠のみ</p>
    </section>
    <section class="panel">
      <h2>予約の流れ</h2>
      <p>① 日付・時間を選ぶ</p>
      <p>② Stripeでカード決済</p>
      <p>③ 決済確認後に予約確定</p>
    </section>
  </div>

  <section class="panel">
    <h2>2. 利用時間を選択</h2>
    <p class="muted">青い枠が選択中です。予約済み・仮押さえ中は選べません。</p>
    <div class="slots" id="slots"></div>
    <div class="panel" style="background:#f5f8ff;margin-top:18px">
      <div class="row">
        <span>選択時間：<strong id="duration">0分</strong></span>
        <span>合計：<span class="metric" id="total">¥0</span></span>
      </div>
      <p id="range" class="muted">時間枠を選択してください</p>
      <form method="post" action="stripe.php?action=checkout" id="reserveForm">
        <input type="hidden" name="date" id="fDate">
        <input type="hidden" name="start" id="fStart">
        <input type="hidden" name="end" id="fEnd">
        <label class="field">ご要望・メモ（任意）</label>
        <textarea name="memo" rows="2" placeholder="例：音響機材を使います"></textarea>
        <br><br>
        <button type="submit" id="pay" disabled>Stripe決済へ進む →</button>
      </form>
    </div>
  </section>

  <section class="panel">
    <h2>予約履歴</h2>
    <div class="scroll">
      <table>
        <thead><tr><th>日付</th><th>時間</th><th>金額</th><th>状態</th><th>支払い</th><th>メモ</th><th>操作</th></tr></thead>
        <tbody id="historyRows"><tr><td colspan="7">読み込み中...</td></tr></tbody>
      </table>
    </div>
  </section>

</main>

<script>
var chosen = new Set();

function pad(n) { return String(n).padStart(2, '0'); }
function fmt(n) { return pad(Math.floor(n / 60)) + ':' + pad(n % 60); }

function showMessage(text, ok) {
  var box = document.getElementById('message');
  box.textContent = text;
  box.className = 'msg ' + (ok ? 'ok' : 'ng');
}

function todayPlus(days) {
  var d = new Date();
  d.setDate(d.getDate() + days);
  return d.toISOString().slice(0, 10);
}

var dateInput = document.getElementById('date');
dateInput.value = todayPlus(1);
dateInput.min = todayPlus(0);
dateInput.onchange = loadSlots;

var busy = [];

function loadSlots() {
  chosen.clear();
  var date = dateInput.value;
  fetch('?ajax=availability&date=' + date).then(function (r) { return r.json(); }).then(function (res) {
    busy = res.success ? res.slots : [];
    render();
  });
}

function render() {
  var slots = document.getElementById('slots');
  slots.innerHTML = '';
  for (var t = 360; t < 1410; t += 30) {
    var s = fmt(t), e = fmt(t + 30);
    var unavailable = busy.some(function (b) { return s < b.end && b.start < e; });
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = s;
    btn.className = 'slot' + (chosen.has(t) ? ' selected' : '');
    btn.disabled = unavailable;
    (function (tt) {
      btn.onclick = function () {
        if (chosen.has(tt)) { chosen.delete(tt); } else { chosen.add(tt); }
        render();
      };
    })(t);
    slots.append(btn);
  }
  var a = Array.from(chosen).sort(function (x, y) { return x - y; });
  var contiguous = a.every(function (n, i) { return !i || n === a[i - 1] + 30; });
  var total = a.length * 1000;
  document.getElementById('duration').textContent = a.length * 30 + '分';
  document.getElementById('total').textContent = '¥' + total.toLocaleString();
  document.getElementById('range').textContent = a.length ? (contiguous ? fmt(a[0]) + ' 〜 ' + fmt(a[a.length - 1] + 30) : '連続した時間枠を選択してください') : '時間枠を選択してください';
  document.getElementById('pay').disabled = !a.length || !contiguous;
  document.getElementById('fDate').value = dateInput.value;
  document.getElementById('fStart').value = a.length ? fmt(a[0]) : '';
  document.getElementById('fEnd').value = a.length ? fmt(a[a.length - 1] + 30) : '';
}

function loadHistory() {
  fetch('?ajax=myBookings').then(function (r) { return r.json(); }).then(function (res) {
    if (!res.success) { showMessage(res.message, false); return; }
    var rows = '';
    res.bookings.forEach(function (b) {
      var ops = '';
      if (b.status === '確定' && new Date(b.date + 'T' + b.start + ':00+09:00').getTime() > Date.now() + 86400000) {
        ops = '<button class="gray" onclick="cancelBooking(\'' + b.id + '\')">キャンセル</button>';
      }
      rows += '<tr><td>' + b.date + '</td><td>' + b.start + '–' + b.end + '</td>' +
        '<td>¥' + Number(b.amount).toLocaleString() + '</td><td>' + b.status + '</td>' +
        '<td>' + b.method + ' / ' + b.payment + '</td><td>' + (b.memo || '') + '</td><td>' + ops + '</td></tr>';
    });
    document.getElementById('historyRows').innerHTML = rows || '<tr><td colspan="7">まだ予約はありません</td></tr>';
  });
}

function cancelBooking(id) {
  if (!confirm('予約をキャンセルしますか？ Stripeの返金は管理者対応です。')) { return; }
  var form = new FormData();
  form.append('id', id);
  fetch('?ajax=cancel', { method: 'POST', body: form }).then(function (r) { return r.json(); }).then(function (res) {
    if (res.success) { showMessage('キャンセルしました', true); loadHistory(); loadSlots(); }
    else { showMessage(res.message, false); }
  });
}

loadSlots();
loadHistory();
</script>
</body>
</html>
