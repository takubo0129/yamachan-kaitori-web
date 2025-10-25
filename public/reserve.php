<?php require __DIR__ . '/../app/lib/core.php';
$cities     = json_decode(file_get_contents(__DIR__ . '/../config/cities.json'), true);
$token      = csrf_token();
$old        = $_SESSION['form_old'] ?? [];
$err        = $_SESSION['form_errors'] ?? [];
$systemErr  = $_SESSION['form_system_error'] ?? '';
$minDate    = (new DateTime('today', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d');
unset($_SESSION['form_old'], $_SESSION['form_errors'], $_SESSION['form_system_error']);
?>
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Web予約｜山ちゃん買取本舗</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header class="header">
  <div class="container inner">
    <a class="brand" href="/"><img src="/assets/img/logo.jpg" alt="山ちゃん買取本舗 ロゴ"><span class="title">山ちゃん買取本舗</span></a>
    <a class="cta" href="/">トップへ戻る</a>
  </div>
</header>

<section class="section">
  <div class="container">
    <h1>出張買取のWeb予約</h1>
    <p class="small">神奈川県内限定・当日5時間前まで受付。空き枠は他の予約と重複しないようリアルタイムに制御しています。</p>
    <?php if ($systemErr && (config()['db']['enabled'] ?? false)): ?><div class="alert err" style="margin-top:18px;"><?= htmlspecialchars($systemErr) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert err">入力内容に不備があります。赤字のメッセージをご確認ください。</div><?php endif; ?>
    <div class="card" style="margin-bottom:28px">
      <p>ご希望の日時と訪問先住所をご入力ください。確定前に確認画面が表示されます。予約完了後は自動通知が届き、担当より折り返しご連絡いたします。</p>
      <p class="small">※電話でのご予約は <a href="tel:07022971814">070-2297-1814</a>（10:00〜18:00）まで</p>
    </div>

    <form class="form" action="/confirm.php" method="post" id="reserveForm" novalidate>
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($token) ?>">
      <div class="row">
        <div>
          <label for="full_name">氏名（フルネーム）*</label>
          <input id="full_name" name="full_name" required placeholder="山田 太郎" value="<?= htmlspecialchars($old['full_name'] ?? '') ?>">
          <?php if (isset($err['full_name'])): ?><div class="small" style="color:#b00"><?= $err['full_name'] ?></div><?php endif; ?>
        </div>
        <div>
          <label for="phone">電話番号*</label>
          <input id="phone" name="phone" inputmode="tel" required placeholder="07012345678" value="<?= htmlspecialchars($old['phone'] ?? '') ?>">
          <?php if (isset($err['phone'])): ?><div class="small" style="color:#b00"><?= $err['phone'] ?></div><?php endif; ?>
        </div>
      </div>

      <div>
        <label for="email">メールアドレス（自動返信・任意）</label>
        <input id="email" name="email" type="email" placeholder="example@example.com" value="<?= htmlspecialchars($old['email'] ?? '') ?>">
        <?php if (isset($err['email'])): ?><div class="small" style="color:#b00"><?= $err['email'] ?></div><?php endif; ?>
      </div>

      <div>
        <label>訪問先住所（神奈川県）*</label>
        <div class="row">
          <div>
            <select name="city" required>
              <option value="">市区町村を選択</option>
              <?php foreach ($cities as $c): $sel = (($old['city'] ?? '') === $c) ? 'selected' : ''; ?>
                <option <?= $sel ?> value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (isset($err['city'])): ?><div class="small" style="color:#b00"><?= $err['city'] ?></div><?php endif; ?>
          </div>
          <div>
            <input name="address" required placeholder="丁目・番地・建物名など" value="<?= htmlspecialchars($old['address'] ?? '') ?>">
            <?php if (isset($err['address'])): ?><div class="small" style="color:#b00"><?= $err['address'] ?></div><?php endif; ?>
          </div>
        </div>
      </div>

      <div class="row">
        <div>
          <label for="date">希望日*</label>
          <input type="date" name="date" id="date" required min="<?= $minDate ?>" value="<?= htmlspecialchars($old['date'] ?? '') ?>">
          <?php if (isset($err['date'])): ?><div class="small" style="color:#b00"><?= $err['date'] ?></div><?php endif; ?>
        </div>
        <div>
          <label for="hour">希望時間*</label>
          <select name="hour" id="hour" required>
            <option value="">選択してください</option>
          </select>
          <?php if (isset($err['hour'])): ?><div class="small" style="color:#b00"><?= $err['hour'] ?></div><?php endif; ?>
        </div>
      </div>

      <?php if (isset($err['cutoff'])): ?><div class="alert err"><?= $err['cutoff'] ?></div><?php endif; ?>

      <!-- ハニーポット -->
      <input type="text" name="nickname" style="display:none">

      <div class="actions">
        <button class="btn" type="button" onclick="history.back()">前のページへ戻る</button>
        <button class="btn primary" type="submit">入力内容を確認</button>
      </div>
    </form>

    <div id="slotMsg" class="small" style="margin-top:12px"></div>
  </div>
</section>

<div class="fixed-cta"><a class="cta" href="/reserve.php">空き枠を確認する</a></div>

<script>
const hourSel = document.getElementById('hour');
const dateInput = document.getElementById('date');
const slotMsg = document.getElementById('slotMsg');
const fallbackHours = [10, 11, 12, 13, 14, 15, 16, 17];
function loadHours() {
  const d = dateInput.value;
  hourSel.innerHTML = '<option value="">読み込み中…</option>';
  slotMsg.textContent = '';
  if (!d) {
    hourSel.innerHTML = '<option value="">日付を先に選択してください</option>';
    return;
  }
  fetch('/app/api/available.php?date=' + encodeURIComponent(d))
    .then(r => {
      if (!r.ok) throw new Error('bad response');
      return r.json();
    })
    .then(list => {
      if (!Array.isArray(list)) throw new Error('invalid json');
      hourSel.innerHTML = '<option value="">選択してください</option>';
      list.forEach(h => {
        const op = document.createElement('option');
        op.value = h;
        op.textContent = h + ':00';
        if ('<?= htmlspecialchars($old['hour'] ?? '') ?>' == h) op.selected = true;
        hourSel.appendChild(op);
      });
      if (list.length === 0) slotMsg.textContent = '選択日の空き枠はありません。別の日付をお選びください。';
    })
    .catch(() => {
      hourSel.innerHTML = '<option value="">選択してください</option>';
      fallbackHours.forEach(h => {
        const op = document.createElement('option');
        op.value = h;
        op.textContent = h + ':00';
        if ('<?= htmlspecialchars($old['hour'] ?? '') ?>' == h) op.selected = true;
        hourSel.appendChild(op);
      });
      slotMsg.textContent = '空き枠の取得に失敗したため、標準の時間帯を表示しています。';
    });
}
dateInput.addEventListener('change', loadHours);
if (dateInput.value) { loadHours(); } // バリデーション戻り時の復元
</script>
</body>
</html>
