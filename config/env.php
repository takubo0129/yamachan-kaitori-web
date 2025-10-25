<?php
return [
  'db' => [
    'enabled' => filter_var(getenv('DB_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN),
    'host' => getenv('DB_HOST') ?: 'localhost',
    'name' => getenv('DB_NAME') ?: 'yamachan_db',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') ?: '',
    'charset' => 'utf8mb4',
  ],
  'mail' => [
    // 'sendmail'（既定）か 'smtp'
    'transport' => getenv('MAIL_TRANSPORT') ?: 'sendmail',
    'from' => ['address' => 'no-reply@your-domain.example', 'name' => '山ちゃん買取本舗'],
    'admin_to' => ['address' => 'yamachankaitori17@gmail.com', 'name' => '山ちゃん買取本舗'],
    // SMTP利用時だけ設定
    'smtp' => [
      'host' => getenv('SMTP_HOST') ?: '',
      'port' => getenv('SMTP_PORT') ?: 587,
      'user' => getenv('SMTP_USER') ?: '',
      'pass' => getenv('SMTP_PASS') ?: '',
      'secure' => getenv('SMTP_SECURE') ?: 'tls'
    ]
  ],
  'admin' => [
    'user' => getenv('ADMIN_USER') ?: '',
    'pass' => getenv('ADMIN_PASS') ?: '',
  ],
  'security' => [
    'rate_limit_per_hour' => 8 // 同一IPの1時間あたり試行回数
  ]
];
