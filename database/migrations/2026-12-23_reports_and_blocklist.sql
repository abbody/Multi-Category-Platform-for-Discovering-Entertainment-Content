-- MCD: user reports and the blocked-title list (2026-12-23)
-- Run once on mcd_db:  mysql -uroot mcd_db < database/migrations/2026-12-23_reports_and_blocklist.sql

-- Titles an admin removed from the catalog. The catalog sync never re-imports them.
CREATE TABLE IF NOT EXISTS Blocked_Title (
    category_id INT NOT NULL,
    title       VARCHAR(255) NOT NULL,
    reason      VARCHAR(500) NULL,
    blocked_by  INT NULL,
    blocked_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (category_id, title),
    CONSTRAINT fk_blocked_category FOREIGN KEY (category_id) REFERENCES Category(category_id) ON DELETE CASCADE,
    CONSTRAINT fk_blocked_user     FOREIGN KEY (blocked_by)  REFERENCES User(user_id)         ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A user's report that a catalog item is inappropriate or wrong (one per user per item).
CREATE TABLE IF NOT EXISTS Content_Report (
    report_id  INT AUTO_INCREMENT PRIMARY KEY,
    content_id INT NOT NULL,
    user_id    INT NOT NULL,
    reason     VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_report_once (content_id, user_id),
    CONSTRAINT fk_report_content FOREIGN KEY (content_id) REFERENCES Content(content_id) ON DELETE CASCADE,
    CONSTRAINT fk_report_user    FOREIGN KEY (user_id)    REFERENCES User(user_id)       ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
