-- 운영 inquiries 표에 기본 키·자동 번호 붙이기 (2026-12-17, 주인 승인 후 운영에 이미 적용함)
-- 원인: 운영 inquiries.id가 'int(11) NOT NULL'인데 PRIMARY KEY·AUTO_INCREMENT가 없고 sql_mode가 STRICT_TRANS_TABLES라,
--       id 없이 넣는 INSERT(문의 폼 api/contact.php, 소식 받기 확인 /subscribe-confirm)가 모두 실패했다(운영 문의 0건).
-- 운영 적용 기록: 2026-12-17 14:31 KST, 적용 직전 0건 확인 후 아래 ALTER와 같은 문장을 한 번 실행했다.
-- 이 파일은 같은 상태의 다른 DB(복원본 등)를 위한 것이다. 이미 기본 키가 있으면 아무것도 하지 않는다(여러 번 실행해도 안전).
-- 같은 문제가 있던 다른 표 8개(admin_user, boards, events, inquiry_categories, popup_settings, popup_views, theme_presets, visitor_log)는 20261217_legacy_tables_primary_key.sql.
SET @has_pk := (SELECT COUNT(*) FROM information_schema.statistics
                WHERE table_schema = DATABASE() AND table_name = 'inquiries' AND index_name = 'PRIMARY');
SET @sql := IF(@has_pk = 0,
  'ALTER TABLE inquiries MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)',
  'DO 0');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;
