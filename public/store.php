<?php require __DIR__.'/../app/lib/core.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') { header('Location:/reserve.php'); exit; }
if (!csrf_check($_POST['csrf'] ?? '')) { http_response_code(400); echo 'Invalid CSRF'; exit; }
$v = $_SESSION['confirm'] ?? null;
if (!$v) { header('Location:/reserve.php'); exit; }

// 直前チェック＆保存
$dbEnabled = config()['db']['enabled'] ?? false;
$pdo = null;
if ($dbEnabled) {
  try {
    $pdo = pdo();
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE slot_date=? AND slot_hour=?");
    $st->execute([$v['date'], $v['hour']]);
    if ((int)$st->fetchColumn() > 0) {
      $pdo->rollBack();
      $_SESSION['form_errors'] = ['hour'=>'直前で満席になりました。別の枠をお選びください。'];
      $_SESSION['form_old'] = [
        'full_name' => $v['name'],
        'phone'     => $v['phone'],
        'email'     => $v['email'],
        'city'      => $v['city'],
        'address'   => $v['addr'],
        'date'      => $v['date'],
        'hour'      => $v['hour'],
      ];
      header('Location:/reserve.php'); exit;
    }
    $ins = $pdo->prepare("INSERT INTO reservations(full_name,phone,email,prefecture,city,address_line,slot_date,slot_hour,created_at) VALUES(?,?,?,?,?,?,?,?,NOW())");
    $ins->execute([$v['name'],$v['phone'],$v['email'],$v['pref'],$v['city'],$v['addr'],$v['date'],$v['hour']]);
    $pdo->commit();
  } catch(RuntimeException $dbFail) {
    if ($pdo) $pdo->rollBack();
    error_log('store reservation failed: '.$dbFail->getMessage());
    $_SESSION['form_system_error'] = '現在システム障害のためWeb予約を受け付けられません。お手数ですがお電話にてお問い合わせください。';
    unset($_SESSION['confirm']);
    header('Location:/reserve.php');
    exit;
  } catch(Exception $e) {
    if ($pdo) $pdo->rollBack();
    error_log('store reservation error: '.$e->getMessage());
    unset($_SESSION['confirm']);
    http_response_code(500); echo 'DB error'; exit;
  }
}

// メール通知
$slot = $v['date'].' '.$v['hour'].':00';
$adminSub = "【新規予約】山ちゃん買取本舗 / $slot";
$adminBody = "新規予約を受け付けました。\n\n".
"日時: $slot\n".
"氏名: {$v['name']}\n".
"電話: {$v['phone']}\n".
"メール: ".($v['email'] ?: '（未入力）')."\n".
"住所: 神奈川県 {$v['city']} {$v['addr']}\n\n".
"このメールに返信でお客様へご連絡ください。";
try {
  send_mail(config()['mail']['admin_to']['address'], $adminSub, $adminBody);
} catch (Throwable $mailError) {
  error_log('admin mail failed: '.$mailError->getMessage());
}

// お客様自動返信（メールがある場合のみ）
if (!empty($v['email'])) {
  $cliSub = "【受付完了】山ちゃん買取本舗 / ご予約: $slot";
  $cliBody = "{$v['name']} 様\n\nご予約ありがとうございます。以下の内容で受付いたしました。\n".
  "日時: $slot\n住所: 神奈川県 {$v['city']} {$v['addr']}\n\n".
  "ご不明点は TEL 070-2297-1814 まで。\n（自動送信）";
  try {
    send_mail($v['email'], $cliSub, $cliBody);
  } catch (Throwable $mailError) {
    error_log('client mail failed: '.$mailError->getMessage());
  }
}

unset($_SESSION['confirm']);
header('Location:/thanks.php');
exit;
