-- MCD: TV Series category (2026-12-24)
-- Run once on mcd_db:  mysql -uroot mcd_db < database/migrations/2026-12-24_tv_series_category.sql
-- AutoCatalogSync::CAT_TV_SERIES expects category_id 6.

INSERT IGNORE INTO Category (category_id, category_name, description)
VALUES (6, 'TV Series', 'Television series and streaming shows, from first to final season.');
