// ==================================================
// STUDIO RESERVE  予約管理 Apps Script（スプレッドシート連携）
//
//
// 使い方：
//  1) スプレッドシートを開く → 拡張機能 → Apps Script にこのコードを貼る
//  2) 一度 setupSheets を実行（シートと見出しが作られます）
//  3) デプロイ → ウェブアプリ（実行：自分 / アクセス：全員）
//  4) 出てきた /exec のURLを、.env の APPS_SCRIPT_URL に貼る
//  5) プロジェクトの設定 → スクリプトプロパティに INITIAL_PASSWORD と
//     STRIPE_WEBHOOK_API_SECRET を登録する
// ==================================================


// ==================================================
// 設定
// ==================================================

// 料金（30分あたり）
var PRICE_30 = 1000;


// 会員の初期パスワード（管理者が会員を作るとき、全員これになります）
// 値はコードに書かず、スクリプトプロパティ INITIAL_PASSWORD に登録してください
var INITIAL_PASSWORD =
  PropertiesService.getScriptProperties().getProperty('INITIAL_PASSWORD') || '';


// 予約の状態
// （スプレッドシートにもそのまま日本語で入ります）
var STATUS_HOLD = '仮予約';
var STATUS_CONFIRMED = '確定';
var STATUS_CANCELLED = 'キャンセル';
var STATUS_EXPIRED = '期限切れ';



// ==================================================
// 共通：JSONを返す
// ==================================================

function createJsonResponse(data) {

  return ContentService
    .createTextOutput(
      JSON.stringify(data)
    )
    .setMimeType(
      ContentService.MimeType.JSON
    );
}



// ==================================================
// 共通：シートを取る
// ==================================================

function getSheet_(name) {

  var ss =
    SpreadsheetApp.getActiveSpreadsheet();

  var sheet =
    ss.getSheetByName(name);

  if (!sheet) {
    throw new Error('シートがありません：' + name);
  }

  return sheet;
}



// ==================================================
// 共通：シートの中身を2次元配列で取る（見出し行は除く）
// ==================================================

function getRows_(name) {

  var sheet =
    getSheet_(name);

  var last =
    sheet.getLastRow();

  if (last < 2) {
    return [];
  }

  var values =
    sheet
      .getRange(
        2,
        1,
        last - 1,
        sheet.getLastColumn()
      )
      .getDisplayValues();

  return values;
}



// ==================================================
// 初回だけ実行：シートを作る
// ==================================================

function setupSheets() {

  var ss =
    SpreadsheetApp.getActiveSpreadsheet();


  var tables = {

    // A=id, B=氏名, C=メール, D=パスワード, E=salt, F=有効, G=作成日
    '会員': ['id', '氏名', 'メール', 'パスワード', 'salt', '有効', '作成日'],

    // A=id, B=会員id, C=会員名, D=日付, E=開始, F=終了, G=金額,
    // H=状態, I=支払い方法, J=支払い状況, K=stripeセッション, L=paymentIntent,
    // M=メモ, N=作成日, O=更新日
    '予約': ['id', '会員id', '会員名', '日付', '開始', '終了', '金額', '状態', '支払い方法', '支払い状況', 'stripeセッション', 'paymentIntent', 'メモ', '作成日', '更新日'],

    // A=イベントid, B=予約id, C=種別, D=処理日時
    'イベント': ['イベントid', '予約id', '種別', '処理日時'],

    // A=日付, B=開始, C=終了, D=理由
    '停止': ['日付', '開始', '終了', '理由']
  };


  Object.keys(tables).forEach(function(name) {

    var sheet =
      ss.getSheetByName(name) ||
      ss.insertSheet(name);

    if (sheet.getLastRow() === 0) {
      sheet.appendRow(tables[name]);
    }

    sheet.setFrozenRows(1);
  });
}



// ==================================================
// パスワード（SHA-256）
// ==================================================

function makeSalt_() {

  return Utilities.getUuid() +
    Utilities.getUuid();
}


function hashPassword_(password, salt) {

  var text =
    salt + ':' + password;

  var digest =
    Utilities.computeDigest(
      Utilities.DigestAlgorithm.SHA_256,
      text,
      Utilities.Charset.UTF_8
    );

  return digest
    .map(function(byte) {

      var value =
        byte < 0 ? byte + 256 : byte;

      return ('0' + value.toString(16)).slice(-2);
    })
    .join('');
}



// ==================================================
// 日付・時間のチェック / 金額計算
// ==================================================

function validDate_(d) {

  if (!/^\d{4}-\d{2}-\d{2}$/.test(d)) {
    return false;
  }

  return true;
}


function toMinutes_(t) {

  if (!/^([01]\d|2[0-3]):(00|30)$/.test(t)) {
    return -1;
  }

  var a = t.split(':');

  return Number(a[0]) * 60 + Number(a[1]);
}


function calcAmount_(start, end) {

  var x = toMinutes_(start);
  var y = toMinutes_(end);

  if (x < 0 || y < 0 || x >= y) {
    throw new Error('時間が正しくありません');
  }

  return (y - x) / 30 * PRICE_30;
}


// 昔の料金計算（今は calcAmount_ を使っている）
function calcPriceOld(minutes) {
  return minutes / 30 * 1000;
}


function isOverlap_(aDate, aStart, aEnd, bDate, bStart, bEnd) {

  if (aDate !== bDate) {
    return false;
  }

  return toMinutes_(aStart) < toMinutes_(bEnd) &&
    toMinutes_(bStart) < toMinutes_(aEnd);
}



// ==================================================
// 読み取り系
// ==================================================

function getMembers_() {

  var rows =
    getRows_('会員');

  var list = [];

  for (var i = 0; i < rows.length; i++) {

    if (rows[i][0] === '') {
      continue;
    }

    list.push({
      id: rows[i][0],
      name: rows[i][1],
      login: rows[i][2],
      password: rows[i][3],
      salt: rows[i][4],
      active: rows[i][5],
      createdAt: rows[i][6]
    });
  }

  return list;
}


function getBookings_() {

  var rows =
    getRows_('予約');

  var list = [];

  for (var i = 0; i < rows.length; i++) {

    if (rows[i][0] === '') {
      continue;
    }

    list.push({
      rowNumber: i + 2,
      id: rows[i][0],
      memberId: rows[i][1],
      memberName: rows[i][2],
      date: rows[i][3],
      start: rows[i][4],
      end: rows[i][5],
      amount: rows[i][6],
      status: rows[i][7],
      method: rows[i][8],
      payment: rows[i][9],
      stripeSession: rows[i][10],
      paymentIntent: rows[i][11],
      memo: rows[i][12],
      createdAt: rows[i][13],
      updatedAt: rows[i][14]
    });
  }

  return list;
}


function getAvailability_(date) {

  var bookings =
    getBookings_();

  var result = [];

  for (var i = 0; i < bookings.length; i++) {

    var b = bookings[i];

    var busy =
      b.status === STATUS_HOLD ||
      b.status === STATUS_CONFIRMED;

    if (b.date === date && busy) {
      // 画面で使うかもしれないので全部入れておく
      result.push(b);
    }
  }


  var blocks =
    getRows_('停止');

  for (var j = 0; j < blocks.length; j++) {

    if (blocks[j][0] === date) {
      result.push({
        date: blocks[j][0],
        start: blocks[j][1],
        end: blocks[j][2],
        status: '停止'
      });
    }
  }

  return result;
}



// ==================================================
// 会員ログイン
// ==================================================

function memberLogin_(login, password) {

  var members =
    getMembers_();

  for (var i = 0; i < members.length; i++) {

    var m = members[i];

    if (m.login !== login || m.active !== '1') {
      continue;
    }

    var hash =
      hashPassword_(password, m.salt);

    if (hash === m.password) {
      return {
        success: true,
        member: {
          id: m.id,
          name: m.name
        }
      };
    }
  }

  return {
    success: false,
    message: 'メールアドレスまたはパスワードが違います'
  };
}



// ==================================================
// 会員を作る（管理者）
// ==================================================

function createMember_(name, login) {

  login =
    String(login || '').trim().toLowerCase();

  name =
    String(name || '').trim();

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(login) || !name) {
    throw new Error('入力に誤りがあります');
  }


  var members =
    getMembers_();

  for (var i = 0; i < members.length; i++) {
    if (members[i].login === login) {
      throw new Error('すでに登録されています');
    }
  }


  if (!INITIAL_PASSWORD) {
    throw new Error('初期パスワードが未設定です（スクリプトプロパティ INITIAL_PASSWORD）');
  }

  var id =
    Utilities.getUuid();

  var salt =
    makeSalt_();

  var hash =
    hashPassword_(INITIAL_PASSWORD, salt);


  getSheet_('会員').appendRow([
    id,
    name,
    login,
    hash,
    salt,
    '1',
    new Date().toISOString()
  ]);


  return {
    id: id,
    initialPassword: INITIAL_PASSWORD
  };
}



// ==================================================
// 予約（仮予約を作る）
// ==================================================

function createHold_(memberId, date, start, end, memo) {

  var members =
    getMembers_();

  var member = null;

  for (var i = 0; i < members.length; i++) {
    if (members[i].id === memberId && members[i].active === '1') {
      member = members[i];
    }
  }

  if (!member) {
    throw new Error('利用できないアカウントです');
  }


  if (!validDate_(date)) {
    throw new Error('日付が正しくありません');
  }

  var amount =
    calcAmount_(start, end);


  var id =
    Utilities.getUuid();

  var now =
    new Date().toISOString();


  getSheet_('予約').appendRow([
    id,
    member.id,
    member.name,
    date,
    start,
    end,
    amount,
    STATUS_HOLD,
    'カード',
    '未払い',
    '',
    '',
    memo || '',
    now,
    now
  ]);


  return {
    id: id,
    amount: amount
  };
}



// ==================================================
// stripeのセッションIDを予約に紐づける
// ==================================================

function attachCheckout_(id, session) {

  var bookings =
    getBookings_();

  for (var i = 0; i < bookings.length; i++) {

    if (bookings[i].id === id) {

      getSheet_('予約')
        .getRange(bookings[i].rowNumber, 11)
        .setValue(session);

      getSheet_('予約')
        .getRange(bookings[i].rowNumber, 15)
        .setValue(new Date().toISOString());

      return true;
    }
  }

  throw new Error('予約が見つかりません');
}



// ==================================================
// 決済確定（Webhookから呼ばれる）
// ==================================================

function confirmStripePayment(orderId, stripeSessionId, paymentIntentId, amountTotal) {

  var events =
    getRows_('イベント');

  // すでに処理済みのイベントなら何もしない
  // （ここは orderId で判定している。本当はイベントIDで見るべき）

  var bookings =
    getBookings_();

  for (var i = 0; i < bookings.length; i++) {

    var b = bookings[i];

    if (b.id !== orderId) {
      continue;
    }

    if (b.status === STATUS_CONFIRMED) {
      return { success: true, duplicate: true };
    }

    if (b.stripeSession !== stripeSessionId) {
      throw new Error('セッションが一致しません');
    }

    if (Number(b.amount) !== Number(amountTotal)) {
      throw new Error('金額が一致しません');
    }

    var sheet =
      getSheet_('予約');

    sheet.getRange(b.rowNumber, 8).setValue(STATUS_CONFIRMED);
    sheet.getRange(b.rowNumber, 10).setValue('支払済');
    sheet.getRange(b.rowNumber, 12).setValue(paymentIntentId || '');
    sheet.getRange(b.rowNumber, 15).setValue(new Date().toISOString());

    getSheet_('イベント').appendRow([
      stripeSessionId,
      orderId,
      '支払済',
      new Date().toISOString()
    ]);

    return { success: true };
  }

  throw new Error('予約が見つかりません');
}



// ==================================================
// 決済の期限切れ（Webhookから呼ばれる）
// ==================================================

function expireCheckout_(orderId, stripeSessionId) {

  var bookings =
    getBookings_();

  for (var i = 0; i < bookings.length; i++) {

    var b = bookings[i];

    if (b.id !== orderId) {
      continue;
    }

    if (b.status === STATUS_HOLD) {
      getSheet_('予約')
        .getRange(b.rowNumber, 8)
        .setValue(STATUS_EXPIRED);
    }

    return true;
  }

  return true;
}



// ==================================================
// 現金予約（管理者）
// ==================================================

function cashBooking_(memberId, date, start, end) {

  var members =
    getMembers_();

  var member = null;

  for (var i = 0; i < members.length; i++) {
    if (members[i].id === memberId) {
      member = members[i];
    }
  }

  if (!member) {
    throw new Error('会員が見つかりません');
  }


  var amount =
    calcAmount_(start, end);

  var id =
    Utilities.getUuid();

  var now =
    new Date().toISOString();


  getSheet_('予約').appendRow([
    id,
    member.id,
    member.name,
    date,
    start,
    end,
    amount,
    STATUS_CONFIRMED,
    '現金',
    '未払い',
    '',
    '',
    '',
    now,
    now
  ]);

  return { id: id };
}



// ==================================================
// 現金を受領済みにする（管理者）
// ==================================================

function cashPaid_(id) {

  var bookings =
    getBookings_();

  for (var i = 0; i < bookings.length; i++) {

    if (bookings[i].id === id) {

      getSheet_('予約')
        .getRange(bookings[i].rowNumber, 10)
        .setValue('支払済');

      return true;
    }
  }

  throw new Error('予約が見つかりません');
}



// ==================================================
// キャンセル
// ==================================================

function cancelBooking_(id) {

  var bookings =
    getBookings_();

  for (var i = 0; i < bookings.length; i++) {

    var b = bookings[i];

    if (b.id !== id) {
      continue;
    }

    if (b.status !== STATUS_CONFIRMED) {
      throw new Error('確定予約ではありません');
    }

    var sheet =
      getSheet_('予約');

    sheet.getRange(b.rowNumber, 8).setValue(STATUS_CANCELLED);

    if (b.method === 'カード') {
      sheet.getRange(b.rowNumber, 10).setValue('返金待ち');
    }

    sheet.getRange(b.rowNumber, 15).setValue(new Date().toISOString());

    return {
      refundRequired: b.method === 'カード'
    };
  }

  throw new Error('予約が見つかりません');
}



// ==================================================
// 貸出停止を登録（管理者）
// ==================================================

function block_(date, start, end, reason) {

  if (!validDate_(date)) {
    throw new Error('日付が正しくありません');
  }

  calcAmount_(start, end);

  getSheet_('停止').appendRow([
    date,
    start,
    end,
    reason || '管理者による停止'
  ]);

  return true;
}



// ==================================================
// GET（読み取り）
// ==================================================

function doGet(e) {

  var api =
    String(e.parameter.api || '').trim();

  var action =
    String(e.parameter.action || '').trim();


  try {

    // ----- 管理者用 -----
    if (api === 'teacher') {

      if (action === 'bookings') {
        return createJsonResponse({
          success: true,
          bookings: getBookings_()
        });
      }

      if (action === 'members') {
        return createJsonResponse({
          success: true,
          members: getMembers_()
        });
      }

      if (action === 'availability') {
        return createJsonResponse({
          success: true,
          slots: getAvailability_(String(e.parameter.date || ''))
        });
      }
    }


    // ----- 会員用 -----
    if (api === 'member') {

      if (action === 'availability') {
        return createJsonResponse({
          success: true,
          slots: getAvailability_(String(e.parameter.date || ''))
        });
      }

      if (action === 'myBookings') {

        var memberId =
          String(e.parameter.memberId || '');

        var mine = [];

        var all =
          getBookings_();

        for (var i = 0; i < all.length; i++) {
          if (all[i].memberId === memberId) {
            mine.push(all[i]);
          }
        }

        mine.reverse();

        return createJsonResponse({
          success: true,
          bookings: mine
        });
      }
    }


    return createJsonResponse({
      success: false,
      message: 'actionが正しくありません'
    });

  } catch (error) {

    return createJsonResponse({
      success: false,
      message: error.message
    });
  }
}



// ==================================================
// POST（書き込み）
// ==================================================

function doPost(e) {

  var data = {};

  try {
    data =
      JSON.parse(e.postData.contents);
  } catch (error) {
    data =
      e.parameter || {};
  }


  var api =
    String(data.api || '').trim();

  var action =
    String(data.action || '').trim();


  try {

    // ----- Stripe Webhook -----
    if (api === 'stripeWebhook') {

      var secret =
        String(data.secret || '').trim();

      var expected =
        String(
          PropertiesService
            .getScriptProperties()
            .getProperty('STRIPE_WEBHOOK_API_SECRET') || ''
        ).trim();

      if (expected && secret !== expected) {
        throw new Error('Webhook認証に失敗しました');
      }

      if (action === 'confirmPayment') {
        return createJsonResponse(
          confirmStripePayment(
            String(data.orderId || ''),
            String(data.stripeSessionId || ''),
            String(data.paymentIntentId || ''),
            Number(data.amountTotal || 0)
          )
        );
      }

      if (action === 'expirePayment') {
        expireCheckout_(
          String(data.orderId || ''),
          String(data.stripeSessionId || '')
        );
        return createJsonResponse({ success: true });
      }
    }


    // ----- 会員用 -----
    if (api === 'member') {

      if (action === 'memberLogin') {
        return createJsonResponse(
          memberLogin_(
            String(data.login || '').trim().toLowerCase(),
            String(data.password || '')
          )
        );
      }

      if (action === 'createHold') {
        return createJsonResponse({
          success: true,
          hold: createHold_(
            String(data.memberId || ''),
            String(data.date || ''),
            String(data.start || ''),
            String(data.end || ''),
            String(data.memo || '')
          )
        });
      }

      if (action === 'attachCheckout') {
        attachCheckout_(
          String(data.id || ''),
          String(data.session || '')
        );
        return createJsonResponse({ success: true });
      }

      if (action === 'cancel') {
        return createJsonResponse({
          success: true,
          result: cancelBooking_(String(data.id || ''))
        });
      }
    }


    // ----- 管理者用 -----
    if (api === 'teacher') {

      if (action === 'createMember') {
        return createJsonResponse({
          success: true,
          result: createMember_(data.name, data.login)
        });
      }

      if (action === 'cashBooking') {
        return createJsonResponse({
          success: true,
          result: cashBooking_(
            String(data.memberId || ''),
            String(data.date || ''),
            String(data.start || ''),
            String(data.end || '')
          )
        });
      }

      if (action === 'cashPaid') {
        cashPaid_(String(data.id || ''));
        return createJsonResponse({ success: true });
      }

      if (action === 'cancel') {
        return createJsonResponse({
          success: true,
          result: cancelBooking_(String(data.id || ''))
        });
      }

      if (action === 'block') {
        block_(
          String(data.date || ''),
          String(data.start || ''),
          String(data.end || ''),
          String(data.reason || '')
        );
        return createJsonResponse({ success: true });
      }
    }


    return createJsonResponse({
      success: false,
      message: 'actionが正しくありません'
    });

  } catch (error) {

    return createJsonResponse({
      success: false,
      message: error.message
    });
  }
}
