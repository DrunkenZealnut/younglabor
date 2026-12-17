-- 2026 프로그램·단위사업 공개 제목 바꾸기: 바이브코딩동아리 → AI 바이브코딩체험단 (2026-12-17 주인 결정)
-- 운영 DB에는 시드 당시 제목이 남아 있다. 시드(RenewalSeed.php)는 slug가 있으면 넣지 않으므로 이 UPDATE로만 바뀐다.
-- 관리자가 이미 다른 제목으로 고쳤으면 건드리지 않는다(WHERE title 조건). 등록명 registered_name('AI 학습동아리')은 재단 서류 대조용이라 그대로 둔다.
-- 적용: 운영 DB 백업 뒤 phpMyAdmin에서 실행. 여러 번 실행해도 안전.
UPDATE work_programs SET title = 'AI 바이브코딩체험단', revision = revision + 1 WHERE slug = 'vibecoding-club' AND title = '바이브코딩동아리';
UPDATE work_units SET title = 'AI 바이브코딩체험단', revision = revision + 1 WHERE slug = 'vibecoding' AND title = '바이브코딩동아리';
