-- Анонимные пути всех посетителей: без имён, телефонов, адресов, значений полей и IP.
-- Сессия живёт в одной вкладке браузера; старше 60 дней данные удаляет ежедневная уборка.
CREATE TABLE visitor_journeys (
  sessionId CHAR(36) PRIMARY KEY,
  firstSource VARCHAR(255) NOT NULL DEFAULT '',
  lastSource VARCHAR(255) NOT NULL DEFAULT '',
  firstPath VARCHAR(300) NOT NULL DEFAULT '',
  utmSource VARCHAR(120) NOT NULL DEFAULT '',
  utmCampaign VARCHAR(160) NOT NULL DEFAULT '',
  utmContent VARCHAR(160) NOT NULL DEFAULT '',
  metrikaClientId VARCHAR(64) NOT NULL DEFAULT '',
  eventCount INT NOT NULL DEFAULT 0,
  bouquetViews INT NOT NULL DEFAULT 0,
  bouquetClicks INT NOT NULL DEFAULT 0,
  cartAdds INT NOT NULL DEFAULT 0,
  cartViews INT NOT NULL DEFAULT 0,
  checkoutStarts INT NOT NULL DEFAULT 0,
  checkoutFields INT NOT NULL DEFAULT 0,
  validationErrors INT NOT NULL DEFAULT 0,
  orderSubmits INT NOT NULL DEFAULT 0,
  orderNumber INT NULL,
  lastEventType VARCHAR(40) NOT NULL DEFAULT '',
  lastEventName VARCHAR(200) NOT NULL DEFAULT '',
  startedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  lastAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY visitor_journeys_last (lastAt),
  KEY visitor_journeys_order (orderNumber),
  KEY visitor_journeys_campaign (utmCampaign, lastAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE visitor_journey_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  eventKey CHAR(36) NOT NULL,
  sessionId CHAR(36) NOT NULL,
  type VARCHAR(40) NOT NULL,
  path VARCHAR(300) NOT NULL DEFAULT '',
  name VARCHAR(200) NOT NULL DEFAULT '',
  bouquetId INT NULL,
  size VARCHAR(20) NOT NULL DEFAULT '',
  method VARCHAR(30) NOT NULL DEFAULT '',
  shop VARCHAR(40) NOT NULL DEFAULT '',
  field VARCHAR(60) NOT NULL DEFAULT '',
  occurredAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY visitor_event_key (eventKey),
  KEY visitor_events_session (sessionId, occurredAt),
  CONSTRAINT visitor_events_session_fk FOREIGN KEY (sessionId) REFERENCES visitor_journeys(sessionId) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
