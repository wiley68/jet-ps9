CREATE TABLE IF NOT EXISTS `ps_jet_kop` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `jet_product_id` VARCHAR(20) NOT NULL,
  `jet_product_percent` DECIMAL(5,2) NOT NULL,
  `jet_product_meseci` VARCHAR(50) NOT NULL,
  `jet_product_price` DECIMAL(10,2) UNSIGNED NOT NULL,
  `jet_product_start` DATE NOT NULL,
  `jet_product_end` DATE NOT NULL,
  PRIMARY KEY (`id`),
  FULLTEXT KEY `idx` (`jet_product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ps_jet_submission` (
  `attempt_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cart_scope` INT UNSIGNED NULL,
  `shop_id` INT UNSIGNED NOT NULL,
  `flow` VARCHAR(12) CHARACTER SET ascii NOT NULL,
  `card` TINYINT UNSIGNED NOT NULL,
  `source` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `body_proof` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `delivery_plan` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `state` VARCHAR(32) CHARACTER SET ascii NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `address_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `cart_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `order_reference` CHAR(9) CHARACTER SET ascii NULL,
  `order_ids` TEXT NULL,
  `snapshot` MEDIUMTEXT NULL,
  `merchant_scope` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `bank_number` BIGINT UNSIGNED NULL,
  `delivery` VARCHAR(24) CHARACTER SET ascii NULL,
  `mail_results` VARCHAR(200) CHARACTER SET ascii NULL,
  PRIMARY KEY (`attempt_key`),
  UNIQUE KEY `jet_one_application_per_cart` (`cart_scope`),
  UNIQUE KEY `jet_native_reference` (`order_reference`),
  UNIQUE KEY `jet_bank_reference` (`merchant_scope`, `bank_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ps_jet_bank_counter` (
  `merchant_scope` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `next_number` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`merchant_scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
