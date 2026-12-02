-- Safe to run on an existing scholarship_finder database.
-- Creates only the anonymous aggregate search-filter log used by the admin
-- usage statistics page; it stores no user ID, keyword, or personal data.

USE scholarship_finder;

CREATE TABLE IF NOT EXISTS anonymous_search_log (
    search_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    state_code CHAR(2) NULL,
    grade TINYINT UNSIGNED NULL,
    field_id INT NULL,
    searched_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_anonymous_search_state (state_code),
    INDEX idx_anonymous_search_grade (grade),
    INDEX idx_anonymous_search_field (field_id),
    INDEX idx_anonymous_search_date (searched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
