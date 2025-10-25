<?php
session_start();
if (function_exists('mb_language')) {
  mb_language('Japanese');
}
if (function_exists('mb_internal_encoding')) {
  mb_internal_encoding('UTF-8');
}

function config() {
  static $cfg;
  if (!$cfg) $cfg = require __DIR__ . '/../../config/env.php';
  return $cfg;
}

function pdo() {
  static $pdo;
  static $failed = false;
  if ($pdo instanceof PDO) {
    return $pdo;
  }
  if ($failed) {
    throw new RuntimeException('database_unavailable');
  }
  $c = config()['db'];
  if (!($c['enabled'] ?? false)) {
    throw new RuntimeException('database_disabled');
  }
  $dsn = "mysql:host={$c['host']};dbname={$c['name']};charset={$c['charset']}";
  try {
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
  } catch (PDOException $e) {
    $failed = true;
    error_log('pdo connection failed: ' . $e->getMessage());
    throw new RuntimeException('database_unavailable');
  }
  return $pdo;
}

function csrf_token() {
  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf'];
}
function csrf_check($token) {
  return isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token ?? '');
}

function is_spam($data) {
  // ハニーポット
  if (!empty($data['nickname'])) return true;
  // 簡易レート制限
  $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  $key = 'rl_' . $ip;
  $now = time();
  if (!isset($_SESSION[$key])) {
    $_SESSION[$key] = [];
  }
  $_SESSION[$key] = array_filter(
    $_SESSION[$key],
    function ($t) use ($now) {
      return $t > $now - 3600;
    }
  );
  if (count($_SESSION[$key]) > config()['security']['rate_limit_per_hour']) return true;
  $_SESSION[$key][] = $now;
  return false;
}

function validate($input) {
  $errors = [];
  $name  = trim($input['full_name'] ?? '');
  $phone = preg_replace('/[^0-9]/', '', $input['phone'] ?? '');
  $email = trim($input['email'] ?? '');
  $pref  = '神奈川県';
  $city  = trim($input['city'] ?? '');
  $addr  = trim($input['address'] ?? '');
  $date  = $input['date'] ?? '';
  $hour  = intval($input['hour'] ?? 0);

  if ($name === '') $errors['full_name'] = '氏名は必須です';
  if ($phone === '' || strlen($phone) < 9) $errors['phone'] = '電話番号を正しく入力してください';
  if ($city === '') $errors['city'] = '市区町村を選択してください';
  if ($addr === '') $errors['address'] = '以降の住所を入力してください';
  if (!$date) $errors['date'] = '日付を選択してください';
  $allowed = [10, 11, 12, 13, 14, 15, 16, 17];
  if (!in_array($hour, $allowed, true)) $errors['hour'] = '時間を選択してください';
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'メール形式が不正です';

  $tz = new DateTimeZone('Asia/Tokyo');
  if ($date) {
    $slot = DateTime::createFromFormat('Y-m-d H', $date . ' ' . $hour, $tz);
    if (!$slot) {
      $errors['date'] = '日付の形式が不正です';
    } else {
      $now = new DateTime('now', $tz);
      $cut = (clone $now)->modify('+5 hours');
      if ($slot < $cut) $errors['cutoff'] = 'ご希望の時間は締切を過ぎています。別の枠をお選びください。';
    }
  }

  return [$errors, compact('name', 'phone', 'email', 'pref', 'city', 'addr', 'date', 'hour')];
}

function slot_is_available($date, $hour) {
  $cfg = config();
  if (!($cfg['db']['enabled'] ?? false)) {
    return true;
  }
  $pdo = pdo();
  $st = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE slot_date = ? AND slot_hour = ?");
  $st->execute([$date, $hour]);
  return ((int) $st->fetchColumn()) === 0;
}

function normalize_eol($text) {
  return preg_replace("/\r\n|\r|\n/", "\r\n", $text);
}

function send_mail($to, $subject, $body) {
  $cfg = config()['mail'];
  $fromName = mb_encode_mimeheader($cfg['from']['name'], 'UTF-8');
  $headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    "From: {$fromName} <{$cfg['from']['address']}>"
  ];
  $headerStr = implode("\r\n", $headers);
  $body = normalize_eol($body);

  if (($cfg['transport'] ?? 'sendmail') === 'smtp') {
    return smtp_send($cfg, $to, $subject, $headerStr, $body);
  }

  $encSubject = mb_encode_mimeheader($subject, 'UTF-8');
  return mb_send_mail($to, $encSubject, $body, $headerStr);
}

function smtp_send($cfg, $to, $subject, $headers, $body) {
  $smtp = $cfg['smtp'];
  if (empty($smtp['host'])) {
    throw new RuntimeException('SMTP ホストが設定されていません。');
  }
  $secure = strtolower($smtp['secure'] ?? '');
  $host = $smtp['host'];
  $port = (int) ($smtp['port'] ?? 587);
  $transportHost = ($secure === 'ssl') ? "ssl://{$host}" : $host;
  $timeout = 15;
  $fp = @fsockopen($transportHost, $port, $errno, $errstr, $timeout);
  if (!$fp) {
    throw new RuntimeException("SMTP接続エラー: {$errstr} ({$errno})");
  }
  stream_set_timeout($fp, $timeout);

  $read = function () use ($fp) {
    $line = '';
    while (($str = fgets($fp, 512)) !== false) {
      $line .= $str;
      if (strlen($str) < 4 || $str[3] !== '-') {
        break;
      }
    }
    return $line;
  };
  $send = function ($cmd) use ($fp) {
    fwrite($fp, $cmd . "\r\n");
  };

  $greeting = $read();
  if (strpos($greeting, '220') !== 0) {
    fclose($fp);
    throw new RuntimeException('SMTPサーバからの応答が不正です。');
  }

  $hostname = gethostname() ?: 'localhost';
  $send("EHLO {$hostname}");
  $ehlo = $read();
  if (strpos($ehlo, '250') !== 0) {
    fclose($fp);
    throw new RuntimeException('EHLOが拒否されました。');
  }

  if ($secure === 'tls') {
    $send('STARTTLS');
    $tls = $read();
    if (strpos($tls, '220') !== 0) {
      fclose($fp);
      throw new RuntimeException('STARTTLS が利用できません。');
    }
    if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
      fclose($fp);
      throw new RuntimeException('TLSハンドシェイクに失敗しました。');
    }
    $send("EHLO {$hostname}");
    $ehlo = $read();
    if (strpos($ehlo, '250') !== 0) {
      fclose($fp);
      throw new RuntimeException('TLS再接続後のEHLOが拒否されました。');
    }
  }

  if (!empty($smtp['user'])) {
    $send('AUTH LOGIN');
    if (strpos($read(), '334') !== 0) {
      fclose($fp);
      throw new RuntimeException('SMTP認証が利用できません。');
    }
    $send(base64_encode($smtp['user']));
    if (strpos($read(), '334') !== 0) {
      fclose($fp);
      throw new RuntimeException('SMTPユーザー名が拒否されました。');
    }
    $send(base64_encode($smtp['pass'] ?? ''));
    if (strpos($read(), '235') !== 0) {
      fclose($fp);
      throw new RuntimeException('SMTPパスワードが拒否されました。');
    }
  }

  $from = $cfg['from']['address'];
  $send("MAIL FROM:<{$from}>");
  if (strpos($read(), '250') !== 0) {
    fclose($fp);
    throw new RuntimeException('差出人アドレスが拒否されました。');
  }

  $recipients = array_map('trim', explode(',', $to));
  foreach ($recipients as $recipient) {
    if ($recipient === '') continue;
    $send("RCPT TO:<{$recipient}>");
    $rcptResp = $read();
    if (strpos($rcptResp, '250') !== 0 && strpos($rcptResp, '251') !== 0) {
      fclose($fp);
      throw new RuntimeException("宛先アドレスが拒否されました: {$recipient}");
    }
  }

  $send('DATA');
  if (strpos($read(), '354') !== 0) {
    fclose($fp);
    throw new RuntimeException('DATAコマンドが拒否されました。');
  }

  $subjectHeader = 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8');
  $message = $subjectHeader . "\r\n" . $headers . "\r\n\r\n" . $body;
  $message = normalize_eol($message);
  $message = preg_replace("/(^|\r\n)\./", "$1..", $message); // ドットスタッフィング
  fwrite($fp, $message . "\r\n.\r\n");

  if (strpos($read(), '250') !== 0) {
    fclose($fp);
    throw new RuntimeException('メール本文送信が失敗しました。');
  }

  $send('QUIT');
  fclose($fp);
  return true;
}

function admin_require_login() {
  $admin = config()['admin'] ?? ['user' => '', 'pass' => ''];
  if ($admin['user'] === '' || $admin['pass'] === '') {
    http_response_code(503);
    echo '管理者アカウントが設定されていません。';
    exit;
  }
  $user = $_SERVER['PHP_AUTH_USER'] ?? '';
  $pass = $_SERVER['PHP_AUTH_PW'] ?? '';
  if (!hash_equals($admin['user'], $user) || !hash_equals($admin['pass'], $pass)) {
    header('WWW-Authenticate: Basic realm="yamachan-admin"');
    http_response_code(401);
    echo '認証が必要です。';
    exit;
  }
}
