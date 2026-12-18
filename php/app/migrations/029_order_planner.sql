-- Планировщик заказов: ручные заказы из Telegram, привязка заказов сайта к календарю,
-- филиальные аккаунты, фото-референсы и история изменений.

ALTER TABLE admin_users
  ADD COLUMN shop VARCHAR(40) NOT NULL DEFAULT '' AFTER role;

ALTER TABLE orders
  MODIFY status ENUM('NEW','CONFIRMED','ASSEMBLED','PHOTO_SENT','ON_THE_WAY','DONE','CANCELLED') NOT NULL DEFAULT 'NEW',
  ADD COLUMN plannerShopAssigned TINYINT(1) NOT NULL DEFAULT 0 AFTER shop,
  ADD COLUMN plannerItems TEXT NULL AFTER plannerShopAssigned,
  ADD COLUMN plannerPhoto VARCHAR(300) NOT NULL DEFAULT '' AFTER plannerItems,
  ADD COLUMN plannerChangedAt DATETIME NULL AFTER plannerPhoto,
  ADD COLUMN plannerChangedByUserId INT NULL AFTER plannerChangedAt;

CREATE TABLE planner_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  number INT NULL,
  status ENUM('CONFIRMED','ASSEMBLED','PHOTO_SENT','ON_THE_WAY','DONE','CANCELLED') NOT NULL DEFAULT 'CONFIRMED',
  executionDate DATE NULL,
  executionTime VARCHAR(40) NOT NULL DEFAULT '',
  shop VARCHAR(40) NOT NULL DEFAULT '',
  deliveryMethod ENUM('DELIVERY','PICKUP') NULL,
  items TEXT NOT NULL,
  customerName VARCHAR(100) NOT NULL DEFAULT '',
  customerPhone VARCHAR(40) NOT NULL DEFAULT '',
  recipientName VARCHAR(100) NOT NULL DEFAULT '',
  recipientPhone VARCHAR(40) NOT NULL DEFAULT '',
  address VARCHAR(400) NOT NULL DEFAULT '',
  totalKop INT NULL,
  paid TINYINT(1) NOT NULL DEFAULT 0,
  cardText TEXT NOT NULL,
  comment TEXT NOT NULL,
  sourceText MEDIUMTEXT NOT NULL,
  unclear MEDIUMTEXT NULL,
  photo VARCHAR(300) NOT NULL DEFAULT '',
  changedAt DATETIME NULL,
  changedByUserId INT NULL,
  createdByUserId INT NULL,
  saveKey CHAR(36) NOT NULL,
  createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY planner_orders_number (number),
  UNIQUE KEY planner_orders_save (saveKey),
  KEY planner_orders_day_shop (executionDate, shop),
  KEY planner_orders_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE planner_history (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  orderType ENUM('SITE','MANUAL') NOT NULL,
  orderId INT NOT NULL,
  action VARCHAR(40) NOT NULL,
  summary VARCHAR(500) NOT NULL,
  changes MEDIUMTEXT NULL,
  userId INT NULL,
  userName VARCHAR(80) NOT NULL DEFAULT '',
  createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY planner_history_order (orderType, orderId, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
