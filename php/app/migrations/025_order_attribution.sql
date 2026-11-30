-- Полная анонимная атрибуция заказа: первый/последний источник, ClientID Метрики и путь до заказа.
-- Старое поле source остаётся для совместимости с уведомлениями и старыми заказами.
ALTER TABLE orders
  ADD COLUMN sourceFirst VARCHAR(255) NOT NULL DEFAULT '' AFTER source,
  ADD COLUMN sourceLast VARCHAR(255) NOT NULL DEFAULT '' AFTER sourceFirst,
  ADD COLUMN metrikaClientId VARCHAR(64) NOT NULL DEFAULT '' AFTER sourceLast,
  ADD COLUMN journey MEDIUMTEXT NULL AFTER metrikaClientId;
