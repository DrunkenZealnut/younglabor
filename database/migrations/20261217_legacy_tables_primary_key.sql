-- 운영 옛 표 8개에 기본 키·자동 번호 붙이기 (2026-12-17, 주인 승인)
-- 원인: 아래 표의 id가 'int(11) NOT NULL'인데 PRIMARY KEY·AUTO_INCREMENT가 없고 sql_mode가 STRICT_TRANS_TABLES라,
--       id 없이 넣는 INSERT가 실패한다. inquiries는 20261217_inquiries_primary_key.sql로 먼저 고쳤다.
-- 적용 전 운영 확인(2026-12-17): 8개 표 모두 id int(11) NOT NULL, 인덱스 없음, id NULL·중복·0 없음.
--   admin_user 1행(MyISAM), boards 6행(MyISAM), events 0, inquiry_categories 6, popup_settings 1,
--   popup_views 4, theme_presets 4, visitor_log 0(InnoDB). 기존 id 값은 그대로 남고, 다음 번호는 MAX(id)+1부터.
-- id 열 주석은 유지한다(admin_user만 "사용자 ID"). 표가 없거나 id 열이 없거나 이미 기본 키가 있으면 그 표는 건너뛴다(여러 번 실행해도 안전).
-- 참고: 공개 방문 통계는 younglabor_visitor_log(이미 기본 키 있음)에 쌓인다. visitor_log는 지금 코드가 쓰지 않는 옛 표다.

-- admin_user
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'admin_user' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'admin_user' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `admin_user` MODIFY id INT(11) NOT NULL AUTO_INCREMENT COMMENT \'사용자 ID\', ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;

-- boards
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'boards' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'boards' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `boards` MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;

-- events
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'events' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'events' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `events` MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;

-- inquiry_categories
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'inquiry_categories' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'inquiry_categories' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `inquiry_categories` MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;

-- popup_settings
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'popup_settings' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'popup_settings' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `popup_settings` MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;

-- popup_views
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'popup_views' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'popup_views' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `popup_views` MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;

-- theme_presets
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'theme_presets' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'theme_presets' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `theme_presets` MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;

-- visitor_log
SET @yl_skip := (SELECT COUNT(*) = 0 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'visitor_log' AND column_name = 'id')
             OR (SELECT COUNT(*) > 0 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'visitor_log' AND index_name = 'PRIMARY');
SET @sql := IF(@yl_skip, 'DO 0', 'ALTER TABLE `visitor_log` MODIFY id INT(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (id)');
PREPARE yl_stmt FROM @sql;
EXECUTE yl_stmt;
DEALLOCATE PREPARE yl_stmt;
