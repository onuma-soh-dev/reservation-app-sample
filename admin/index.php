<?php

require_once __DIR__ . '/../config.php';

session_start();

header('Content-Type: text/html; charset=UTF-8');


// ==================================================
// 設定
// ==================================================

// ★現在使っている管理者パスワード
$adminPassword = config_value('ADMIN_PASSWORD');


// ★現在使っているApps Scriptの /exec URL
$appsScriptUrl =
  config_value('APPS_SCRIPT_URL');


// ==================================================
// 共通：JSONを返す
// ==================================================

function returnJson($data) {

  header('Content-Type: application/json; charset=UTF-8');

  echo json_encode(
    $data,
    JSON_UNESCAPED_UNICODE
  );

  exit;
}



// ==================================================
// 共通：Apps Script GET
// ==================================================

function callAppsScriptGet($appsScriptUrl, $params) {

  $url =
    $appsScriptUrl .
    '?' .
    http_build_query($params);

  $response =
    @file_get_contents($url);

  if ($response === false) {
    return [
      'success' => false,
      'message' => 'Apps Scriptとの通信に失敗しました'
    ];
  }

  $data =
    json_decode($response, true);

  if (!is_array($data)) {
    return [
      'success' => false,
      'message' => 'Apps Scriptから正しいデータが返りませんでした'
    ];
  }

  return $data;
}



// ==================================================
// 共通：Apps Script POST
// ==================================================

function callAppsScriptPost($appsScriptUrl, $data) {

  $json =
    json_encode($data, JSON_UNESCAPED_UNICODE);

  $options = [
    'http' => [
      'method' => 'POST',
      'header' => "Content-Type: application/json\r\n",
      'content' => $json,
      'timeout' => 20
    ]
  ];

  $context =
    stream_context_create($options);

  $response =
    @file_get_contents($appsScriptUrl, false, $context);

  if ($response === false) {
    return [
      'success' => false,
      'message' => 'Apps Scriptとの通信に失敗しました'
    ];
  }

  $result =
    json_decode($response, true);

  if (!is_array($result)) {
    return [
      'success' => false,
      'message' => 'Apps Scriptから正しいデータが返りませんでした'
    ];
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


if (isset($_POST['password'])) {

  $inputPassword =
    $_POST['password'];


  if (
    hash_equals(
      $adminPassword,
      $inputPassword
    )
  ) {

    session_regenerate_id(true);

    $_SESSION['admin_logged_in'] = true;

    header('Location: ./');

    exit;

  } else {

    $loginError = 'パスワードが違います';
  }
}



// ==================================================
// 未ログイン画面
// ==================================================

if (empty($_SESSION['admin_logged_in'])) {

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>管理者ログイン | STUDIO RESERVE</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Hiragino Kaku Gothic ProN",Meiryo,sans-serif;background:#f4f7fc;color:#18263b;display:flex;min-height:100vh;align-items:center;justify-content:center}
.login-box{background:#fff;border-radius:14px;box-shadow:0 5px 22px rgba(17,43,83,.1);padding:30px;width:100%;max-width:360px}
h1{font-size:20px;margin:0 0 20px;text-align:center}
input{width:100%;padding:12px;border:1px solid #ced8e8;border-radius:9px;font-size:16px;margin-bottom:14px}
button{width:100%;padding:12px;border:0;border-radius:9px;background:#2563eb;color:#fff;font-size:15px;font-weight:700;cursor:pointer}
.error{color:#9c2929;font-size:13px;margin-bottom:12px;text-align:center}
</style>
</head>
<body>
<div class="login-box">
  <h1>STUDIO RESERVE 管理者</h1>
  <?php if ($loginError !== '') { ?>
    <div class="error"><?php echo $loginError; ?></div>
  <?php } ?>
  <form method="post">
    <input type="password" name="password" placeholder="パスワード" required autofocus>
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

// 外部通信前にセッションのロックを解放する
if (session_status() === PHP_SESSION_ACTIVE) {
  session_write_close();
}



// ==================================================
// AJAX：予約一覧
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'bookings') {

  returnJson(
    callAppsScriptGet($appsScriptUrl, [
      'api' => 'teacher',
      'action' => 'bookings'
    ])
  );
}



// ==================================================
// AJAX：会員一覧
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'members') {

  returnJson(
    callAppsScriptGet($appsScriptUrl, [
      'api' => 'teacher',
      'action' => 'members'
    ])
  );
}



// ==================================================
// AJAX：会員を作る
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'createMember') {

  returnJson(
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'teacher',
      'action' => 'createMember',
      'name' => trim($_POST['name'] ?? ''),
      'login' => trim($_POST['login'] ?? '')
    ])
  );
}



// ==================================================
// AJAX：現金予約
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'cashBooking') {

  returnJson(
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'teacher',
      'action' => 'cashBooking',
      'memberId' => trim($_POST['memberId'] ?? ''),
      'date' => trim($_POST['date'] ?? ''),
      'start' => trim($_POST['start'] ?? ''),
      'end' => trim($_POST['end'] ?? '')
    ])
  );
}



// ==================================================
// AJAX：現金を受領済みにする
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'cashPaid') {

  returnJson(
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'teacher',
      'action' => 'cashPaid',
      'id' => trim($_POST['id'] ?? '')
    ])
  );
}



// ==================================================
// AJAX：予約をキャンセル
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'cancel') {

  returnJson(
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'teacher',
      'action' => 'cancel',
      'id' => trim($_POST['id'] ?? '')
    ])
  );
}



// ==================================================
// AJAX：貸出停止
// ==================================================

if (isset($_GET['ajax']) && $_GET['ajax'] === 'block') {

  returnJson(
    callAppsScriptPost($appsScriptUrl, [
      'api' => 'teacher',
      'action' => 'block',
      'date' => trim($_POST['date'] ?? ''),
      'start' => trim($_POST['start'] ?? ''),
      'end' => trim($_POST['end'] ?? '')
    ])
  );
}

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>管理者ダッシュボード | STUDIO RESERVE</title>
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
input,select{padding:12px;width:100%;border:1px solid #ced8e8;border-radius:9px;font-size:16px;margin-bottom:10px}
button{background:#2563eb;border:0;border-radius:9px;padding:12px 18px;color:#fff;font-size:15px;font-weight:700;cursor:pointer}
button.gray{background:#64748b}
.muted{color:#65758b;font-size:13px}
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
  <h1>STUDIO RESERVE 管理</h1>
  <a href="?logout=1">ログアウト</a>
</header>
<main>

  <div id="message" class="msg"></div>

  <section class="panel">
    <h2>本日のサマリ</h2>
    <div class="grid">
      <div><span class="muted">本日の確定予約</span><div class="metric" id="todayCount">-</div></div>
      <div><span class="muted">本日の受領済み金額</span><div class="metric" id="todaySales">-</div></div>
      <div><span class="muted">現金未収の予約</span><div class="metric" id="cashUnpaid">-</div></div>
    </div>
  </section>

  <section class="panel">
    <h2>現金予約を登録</h2>
    <div class="grid">
      <div>
        <label class="field">利用者</label>
        <select id="cashMember"><option value="">選択してください</option></select>
      </div>
      <div><label class="field">日付</label><input type="date" id="cashDate"></div>
      <div><label class="field">開始</label><select id="cashStart"></select></div>
      <div><label class="field">終了</label><select id="cashEnd"></select></div>
    </div>
    <button onclick="submitCash()">現金予約を確定（未収）</button>
    <p class="muted">料金は30分あたり1,000円です。</p>
  </section>

  <section class="panel">
    <h2>全予約一覧</h2>
    <div class="scroll">
      <table>
        <thead><tr><th>利用日</th><th>時間</th><th>会員</th><th>料金</th><th>状態</th><th>方法</th><th>支払い</th><th>メモ</th><th>操作</th></tr></thead>
        <tbody id="bookingRows"><tr><td colspan="9">読み込み中...</td></tr></tbody>
      </table>
    </div>
  </section>

  <div class="grid">
    <section class="panel">
      <h2>会員アカウント発行</h2>
      <label class="field">氏名</label><input id="memberName">
      <label class="field">メールアドレス</label><input type="email" id="memberLogin">
      <button onclick="submitMember()">会員を作成</button>
      <p class="muted">初期パスワードは共通です。作成後に表示されます。</p>
    </section>
    <section class="panel">
      <h2>貸出停止を登録</h2>
      <label class="field">日付</label><input type="date" id="blockDate">
      <label class="field">開始</label><select id="blockStart"></select>
      <label class="field">終了</label><select id="blockEnd"></select>
      <button onclick="submitBlock()">貸出停止を登録</button>
    </section>
  </div>

  <section class="panel">
    <h2>登録済み会員</h2>
    <div class="scroll">
      <table>
        <thead><tr><th>氏名</th><th>メール</th><th>状態</th></tr></thead>
        <tbody id="memberRows"><tr><td colspan="3">読み込み中...</td></tr></tbody>
      </table>
    </div>
  </section>

</main>

<script>
// 時間の選択肢を作る
function fillTimes(startId, endId) {
  var s = document.getElementById(startId);
  var e = document.getElementById(endId);
  for (var t = 360; t <= 1380; t += 30) {
    var hh = String(Math.floor(t / 60)).padStart(2, '0');
    var mm = String(t % 60).padStart(2, '0');
    s.innerHTML += '<option>' + hh + ':' + mm + '</option>';
  }
  for (var t2 = 390; t2 <= 1410; t2 += 30) {
    var hh2 = String(Math.floor(t2 / 60)).padStart(2, '0');
    var mm2 = String(t2 % 60).padStart(2, '0');
    e.innerHTML += '<option>' + hh2 + ':' + mm2 + '</option>';
  }
}
fillTimes('cashStart', 'cashEnd');
fillTimes('blockStart', 'blockEnd');

function showMessage(text, ok) {
  var box = document.getElementById('message');
  box.textContent = text;
  box.className = 'msg ' + (ok ? 'ok' : 'ng');
}

var allMembers = [];

function loadMembers() {
  fetch('?ajax=members').then(function (r) { return r.json(); }).then(function (res) {
    if (!res.success) { showMessage(res.message, false); return; }
    allMembers = res.members;
    var rows = '';
    var options = '<option value="">選択してください</option>';
    res.members.forEach(function (m) {
      rows += '<tr><td>' + m.name + '</td><td>' + m.login + '</td><td>' + (m.active === '1' ? '有効' : '停止') + '</td></tr>';
      if (m.active === '1') {
        options += '<option value="' + m.id + '">' + m.name + '（' + m.login + '）</option>';
      }
    });
    document.getElementById('memberRows').innerHTML = rows || '<tr><td colspan="3">まだありません</td></tr>';
    document.getElementById('cashMember').innerHTML = options;
  });
}

function loadBookings() {
  fetch('?ajax=bookings').then(function (r) { return r.json(); }).then(function (res) {
    if (!res.success) { showMessage(res.message, false); return; }
    var today = new Date().toISOString().slice(0, 10);
    var todayCount = 0, todaySales = 0, cashUnpaid = 0;
    var rows = '';
    res.bookings.forEach(function (b) {
      if (b.date === today && b.status === '確定') {
        todayCount++;
        if (b.payment === '支払済') { todaySales += Number(b.amount); }
      }
      if (b.status === '確定' && b.method === '現金' && b.payment === '未払い') { cashUnpaid++; }

      var ops = '';
      if (b.status === '確定') {
        if (b.method === '現金' && b.payment === '未払い') {
          ops += '<button onclick="cashPaid(\'' + b.id + '\')">受領</button> ';
        }
        ops += '<button class="gray" onclick="cancelBooking(\'' + b.id + '\')">取消</button>';
      }

      rows += '<tr><td>' + b.date + '</td><td>' + b.start + '–' + b.end + '</td><td>' + b.memberName + '</td>' +
        '<td>¥' + Number(b.amount).toLocaleString() + '</td><td>' + b.status + '</td><td>' + b.method + '</td>' +
        '<td>' + b.payment + '</td><td>' + (b.memo || '') + '</td><td>' + ops + '</td></tr>';
    });
    document.getElementById('bookingRows').innerHTML = rows || '<tr><td colspan="9">まだ予約はありません</td></tr>';
    document.getElementById('todayCount').textContent = todayCount + '件';
    document.getElementById('todaySales').textContent = '¥' + todaySales.toLocaleString();
    document.getElementById('cashUnpaid').textContent = cashUnpaid + '件';
  });
}

function post(ajax, params) {
  var form = new FormData();
  Object.keys(params).forEach(function (k) { form.append(k, params[k]); });
  return fetch('?ajax=' + ajax, { method: 'POST', body: form }).then(function (r) { return r.json(); });
}

function submitMember() {
  post('createMember', {
    name: document.getElementById('memberName').value,
    login: document.getElementById('memberLogin').value
  }).then(function (res) {
    if (res.success) {
      showMessage('会員を作成しました。初期パスワード：' + res.result.initialPassword, true);
      document.getElementById('memberName').value = '';
      document.getElementById('memberLogin').value = '';
      loadMembers();
    } else {
      showMessage(res.message, false);
    }
  });
}

function submitCash() {
  post('cashBooking', {
    memberId: document.getElementById('cashMember').value,
    date: document.getElementById('cashDate').value,
    start: document.getElementById('cashStart').value,
    end: document.getElementById('cashEnd').value
  }).then(function (res) {
    if (res.success) { showMessage('現金予約を登録しました', true); loadBookings(); }
    else { showMessage(res.message, false); }
  });
}

function submitBlock() {
  post('block', {
    date: document.getElementById('blockDate').value,
    start: document.getElementById('blockStart').value,
    end: document.getElementById('blockEnd').value
  }).then(function (res) {
    if (res.success) { showMessage('貸出停止を登録しました', true); }
    else { showMessage(res.message, false); }
  });
}

function cashPaid(id) {
  post('cashPaid', { id: id }).then(function (res) {
    if (res.success) { showMessage('受領済みにしました', true); loadBookings(); }
    else { showMessage(res.message, false); }
  });
}

function cancelBooking(id) {
  if (!confirm('この予約をキャンセルしますか？')) { return; }
  post('cancel', { id: id }).then(function (res) {
    if (res.success) {
      showMessage('キャンセルしました' + (res.result && res.result.refundRequired ? '（カード分はStripeで返金してください）' : ''), true);
      loadBookings();
    } else {
      showMessage(res.message, false);
    }
  });
}

loadMembers();
loadBookings();
</script>
</body>
</html>
