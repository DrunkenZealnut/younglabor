-- 소식 받기 이중 동의(2026-12-17): 확인 메일을 보낸 신청과 요청 횟수 기록.
-- 확인 링크를 눌러야 문의함(inquiries, inquiry_type='newsletter') 명부에 들어간다. 여기 있는 동안은 명부가 아니다.
-- 적용: migrate 워크플로 apply(migrateNewsletter)가 실행하거나, phpMyAdmin에서 이 파일을 그대로 실행한다(여러 번 실행해도 안전).
CREATE TABLE IF NOT EXISTS newsletter_pending (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(254) NOT NULL,
  token_hash CHAR(64) NULL UNIQUE,
  ip_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_newsletter_pending_ip (ip_hash, created_at),
  INDEX idx_newsletter_pending_email (email, created_at),
  INDEX idx_newsletter_pending_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
