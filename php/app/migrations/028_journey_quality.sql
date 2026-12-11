-- Качество анонимной аналитики. Не храним IP или user-agent: только итоговые
-- технические признаки, необходимые для отделения покупателей от роботов и
-- служебных посещений сотрудников.
ALTER TABLE visitor_journeys
  ADD COLUMN isRobot TINYINT(1) NOT NULL DEFAULT 0 AFTER metrikaClientId,
  ADD COLUMN isInternal TINYINT(1) NOT NULL DEFAULT 0 AFTER isRobot,
  ADD COLUMN isEngaged TINYINT(1) NOT NULL DEFAULT 0 AFTER isInternal,
  ADD COLUMN storageOk TINYINT(1) NOT NULL DEFAULT 0 AFTER isEngaged,
  ADD COLUMN qualityReason VARCHAR(80) NOT NULL DEFAULT '' AFTER storageOk,
  ADD COLUMN engagedAt DATETIME NULL AFTER qualityReason,
  ADD KEY visitor_journeys_quality (isInternal, isRobot, isEngaged, lastAt);

-- Не теряем уже собранные коммерческие действия. Обычные просмотры не считаем
-- подтверждением: именно они раньше раздували отчёт автоматическим трафиком.
UPDATE visitor_journeys
SET isEngaged = 1, engagedAt = lastAt
WHERE cartAdds > 0 OR cartViews > 0 OR checkoutStarts > 0 OR checkoutFields > 0
   OR validationErrors > 0 OR orderSubmits > 0 OR orderNumber IS NOT NULL;
