CREATE TABLE IF NOT EXISTS reservations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name   VARCHAR(120) NOT NULL,
  phone       VARCHAR(32)  NOT NULL,
  email       VARCHAR(190) NULL,
  prefecture  VARCHAR(16)  NOT NULL DEFAULT '神奈川県',
  city        VARCHAR(64)  NOT NULL,
  address_line VARCHAR(255) NOT NULL,
  slot_date   DATE         NOT NULL,
  slot_hour   TINYINT      NOT NULL,
  created_at  DATETIME     NOT NULL,
  UNIQUE KEY uniq_slot (slot_date, slot_hour)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
