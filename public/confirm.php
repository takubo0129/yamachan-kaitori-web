<?php require __DIR__.'/../app/lib/core.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') { header('Location:/reserve.php'); exit; }
if (!csrf_check($_POST['csrf'] ?? '')) { http_response_code(400); echo 'Invalid CSRF'; exit; }
if (is_spam($_POST)) { http_response_code(400); echo 'Spam detected'; exit; }

list($errors, $v) = validate($_POST);
if ($errors) {
  $_SESSION['form_errors'] = $errors;
  $_SESSION['form_old'] = $_POST;
  header('Location:/reserve.php');
  exit;
}
if (config()['db']['enabled'] ?? false) {
  try {
    if (!slot_is_available($v['date'], $v['hour'])) {
      $_SESSION['form_errors'] = ['hour'=>'その枠は満席です'];
      $_SESSION['form_old'] = $_POST;
      header('Location:/reserve.php');
      exit;
    }
  } catch (RuntimeException $e) {
    error_log('slot check failed: ' . $e->getMessage());
    $_SESSION['form_system_error'] = '現在システム障害のためWeb予約を受け付けられません。お手数ですがお電話にてお問い合わせください。';
    $_SESSION['form_old'] = $_POST;
    header('Location:/reserve.php');
    exit;
  }
}
$_SESSION['confirm'] = $v;
?>
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>確認画面｜山ちゃん買取本舗</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header class="header">
  <div class="container inner">
    <a class="brand" href="/"><img src="/assets/img/logo.jpg" alt="山ちゃん買取本舗 ロゴ"><span class="title">山ちゃん買取本舗</span></a>
  </div>
</header>

<section class="section">
  <div class="container">
    <h1>入力内容の確認</h1>
    <div class="card">
      <p>以下の内容でご予約を確定します。修正したい場合は「修正する」から前画面へお戻りください。</p>
      <ul>
        <li>氏名：<?= htmlspecialchars($v['name']) ?></li>
        <li>電話番号：<?= htmlspecialchars($v['phone']) ?></li>
        <li>メール：<?= $v['email'] ? htmlspecialchars($v['email']) : '（未入力）' ?></li>
        <li>住所：神奈川県 <?= htmlspecialchars($v['city']) ?> <?= htmlspecialchars($v['addr']) ?></li>
        <li>希望日時：<?= htmlspecialchars($v['date']) ?> <?= htmlspecialchars($v['hour']) ?>:00</li>
      </ul>
      <p class="small">※送信後は空き枠がキープされ、運営に通知が届きます。</p>
      <form method="post" action="/store.php" class="actions">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <button class="btn" type="button" onclick="history.back()">修正する</button>
        <button class="btn primary">この内容で確定する</button>
      </form>
    </div>
  </div>
</section>
</body>
</html>
