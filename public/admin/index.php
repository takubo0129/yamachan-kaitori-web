<?php
require __DIR__ . '/../../app/lib/core.php';
admin_require_login();

$dbEnabled = config()['db']['enabled'] ?? false;
$dbError = false;
$rows = [];
if ($dbEnabled) {
  try {
    $pdo = pdo();
    $rows = $pdo->query("SELECT full_name, phone, email, prefecture, city, address_line, slot_date, slot_hour, created_at FROM reservations ORDER BY slot_date DESC, slot_hour DESC, id DESC")->fetchAll();
  } catch (RuntimeException $e) {
    $dbError = true;
    error_log('admin dashboard db error: '.$e->getMessage());
  }
}

$export = $_GET['format'] ?? '';
if ($export === 'csv') {
  if (!$dbEnabled) {
    http_response_code(503);
    echo "データベース連携が無効のためCSVを出力できません。";
    exit;
  }
  if ($dbError) {
    http_response_code(503);
    echo "システム障害のためCSVを出力できません。";
    exit;
  }
  $filename = 'reservations_' . date('Ymd_His') . '.csv';
  header('Content-Type: text/csv; charset=UTF-8');
  header("Content-Disposition: attachment; filename=\"{$filename}\"");
  echo "\xEF\xBB\xBF";
  $out = fopen('php://output', 'w');
  fputcsv($out, ['氏名', '電話番号', 'メール', '住所', '希望日', '時間', '登録日時']);
  foreach ($rows as $row) {
    $address = "{$row['prefecture']} {$row['city']} {$row['address_line']}";
    fputcsv($out, [
      $row['full_name'],
      $row['phone'],
      $row['email'],
      $address,
      $row['slot_date'],
      sprintf('%02d:00', $row['slot_hour']),
      $row['created_at'],
    ]);
  }
  fclose($out);
  exit;
}

$tz = new DateTimeZone('Asia/Tokyo');
$now = new DateTime('now', $tz);
$upcoming = [];
$past = [];
foreach ($rows as $row) {
  $slot = DateTime::createFromFormat('Y-m-d H', $row['slot_date'] . ' ' . $row['slot_hour'], $tz);
  if ($slot && $slot >= $now) {
    $upcoming[] = $row;
  } else {
    $past[] = $row;
  }
}
?>
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>予約一覧｜山ちゃん買取本舗</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header class="header">
  <div class="container inner">
    <a class="brand" href="/"><img src="/assets/img/logo.jpg" alt="山ちゃん買取本舗 ロゴ"><span class="title">山ちゃん買取本舗</span></a>
    <?php if ($dbEnabled): ?>
      <a class="cta" href="?format=csv">CSVダウンロード</a>
    <?php endif; ?>
  </div>
</header>

<section class="section">
  <div class="container">
    <h1>予約一覧</h1>
    <?php if (!$dbEnabled): ?>
      <div class="alert err" style="margin-bottom:24px;">現在、この環境ではデータベース連携を無効化しているため予約一覧は利用できません。</div>
    <?php elseif ($dbError): ?>
      <div class="alert err" style="margin-bottom:24px;">現在システム障害が発生しています。しばらく時間をおいてから再度アクセスしてください。</div>
    <?php endif; ?>
    <p class="small">Basic認証で保護された運営者向け画面です。CSV出力はヘッダー右上からダウンロードできます。</p>

    <div class="card" style="margin-bottom:30px">
      <h2>直近の予約</h2>
      <?php if (!$dbEnabled): ?>
        <p>データベース連携を有効にすると直近の予約が表示されます。</p>
      <?php elseif ($dbError): ?>
        <p>現在、予約情報を取得できません。</p>
      <?php elseif (empty($upcoming)): ?>
        <p>直近の訪問予約はまだありません。</p>
      <?php else: ?>
        <div style="overflow-x:auto">
          <table class="table">
            <thead>
              <tr>
                <th>日時</th>
                <th>氏名</th>
                <th>電話番号</th>
                <th>メール</th>
                <th>住所</th>
                <th>登録日時</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($upcoming as $row): ?>
                <tr>
                  <td><?= htmlspecialchars($row['slot_date']) ?> <?= sprintf('%02d:00', $row['slot_hour']) ?></td>
                  <td><?= htmlspecialchars($row['full_name']) ?></td>
                  <td><?= htmlspecialchars($row['phone']) ?></td>
                  <td><?= $row['email'] ? htmlspecialchars($row['email']) : '―' ?></td>
                  <td><?= htmlspecialchars("{$row['prefecture']} {$row['city']} {$row['address_line']}") ?></td>
                  <td><?= htmlspecialchars($row['created_at']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <h2>過去の予約履歴</h2>
      <?php if (!$dbEnabled): ?>
        <p>データベース連携を有効にすると履歴が表示されます。</p>
      <?php elseif ($dbError): ?>
        <p>現在、予約情報を取得できません。</p>
      <?php elseif (empty($past)): ?>
        <p>過去の予約履歴はありません。</p>
      <?php else: ?>
        <div style="max-height:360px;overflow:auto">
          <table class="table">
            <thead>
              <tr>
                <th>日時</th>
                <th>氏名</th>
                <th>電話番号</th>
                <th>メール</th>
                <th>住所</th>
                <th>登録日時</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($past as $row): ?>
                <tr>
                  <td><?= htmlspecialchars($row['slot_date']) ?> <?= sprintf('%02d:00', $row['slot_hour']) ?></td>
                  <td><?= htmlspecialchars($row['full_name']) ?></td>
                  <td><?= htmlspecialchars($row['phone']) ?></td>
                  <td><?= $row['email'] ? htmlspecialchars($row['email']) : '―' ?></td>
                  <td><?= htmlspecialchars("{$row['prefecture']} {$row['city']} {$row['address_line']}") ?></td>
                  <td><?= htmlspecialchars($row['created_at']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
</body>
</html>
