<?php
require __DIR__.'/../support/renewal.php';
require __DIR__.'/../../includes/DeployMigration.php';
// 이관 전 상태를 재현하려면 빈 DB가 필요하므로 공용 테스트 DB 대신 전용 _test DB를 만들고 지운다
$name='younglabor_deploy_test';
$server=new PDO('mysql:host=127.0.0.1;port='.(getenv('TEST_DB_PORT') ?: '33317').';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS $name");$server->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
putenv("TEST_DB_NAME=$name");
try {
 $p=renewalTestPdo();
 $p->exec("CREATE TABLE inquiries(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,email VARCHAR(255) NOT NULL,message TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $p->exec("INSERT INTO inquiries(name,email,message) VALUES ('기존','old@example.com','보존할 문의')");
 $before=deployMigrationStatus($p);
 check($before['pending']===true,'empty DB must be pending');
 check(!in_array(true,$before['tables'],true),'status must not create tables');
 check($before['counts']['work_areas']===null && $before['applied']===[],'status reports missing tables');
 check($before['columns']===['inquiries.inquiry_type'=>false,'content_files.sort_order'=>false],'status reports missing inquiry_type used by the contact form');
 check(deployMigrationStatus($p)['tables']===$before['tables'],'status is read-only');
 $after=deployMigrationApply($p);
 check($after['pending']===false,'apply must finish migration');
 check(!in_array(false,$after['tables'],true) && $after['columns']===['inquiries.inquiry_type'=>true,'content_files.sort_order'=>true],'all renewal tables and columns created');
 check($after['applied']===['20261011-renewal','20261213-card-gallery','20261217-newsletter','20261218-cardnews-app-stats','20261218-cardnews-app-tickets'],'migrations recorded');
 check($after['counts']===['work_areas'=>4,'work_programs'=>2,'work_sessions'=>4],'initial content seeded');
 check($p->query("SELECT message FROM inquiries WHERE email='old@example.com'")->fetchColumn()==='보존할 문의','existing inquiries preserved');
 $p->exec("UPDATE work_areas SET summary='관리자 수정' WHERE slug='education'");
 check(deployMigrationApply($p)['counts']===$after['counts'],'apply is idempotent');
 check($p->query("SELECT summary FROM work_areas WHERE slug='education'")->fetchColumn()==='관리자 수정','re-apply keeps admin edits');
 // apply가 중간에 멈춘 상태: 테이블은 있고 이관 기록이 없거나, 기록은 있고 테이블이 빠진 경우 모두 pending
 $p->exec("DELETE FROM renewal_migrations");
 $partial=deployMigrationStatus($p);
 check($partial['pending']===true && !in_array(false,$partial['tables'],true),'missing marker keeps pending');
 check(deployMigrationApply($p)['pending']===false,'re-apply records marker');
 $p->exec("DROP TABLE work_unit_areas");
 check(deployMigrationStatus($p)['pending']===true,'missing table keeps pending');
 check(deployMigrationApply($p)['pending']===false,'re-apply restores missing table');
 $p->exec('DROP TABLE cardnews_app_issue_window');
 check(deployMigrationStatus($p)['pending']===true,'ticket marker does not hide a missing issuance budget table');
 check(deployMigrationApply($p)['pending']===false,'re-apply restores the issuance budget table');
 // 운영처럼 20261011까지만 적용된 DB(표지 1장 제약)에 갤러리 이관을 더한다: 기존 표지 행은 남고 옛 유일 키는 사라진다
 $p->exec("INSERT INTO content_posts(type,title,slug,summary,body,content_date,status,author_id) VALUES ('activity','기존 글','old-post','요약','본문','2026-10-01','published',1)");
 $postId=(int)$p->lastInsertId();
 $p->exec("INSERT INTO content_files(post_id,purpose,storage_name,original_name,mime,byte_size,sha256) VALUES ($postId,'cover','".str_repeat('d',64)."','c.webp','image/webp',1,'".str_repeat('0',64)."')");
 $p->exec("ALTER TABLE content_files ADD UNIQUE KEY uq_content_file_purpose (post_id, purpose)");
 $p->exec("ALTER TABLE content_files DROP INDEX uq_content_file_slot");
 $p->exec("ALTER TABLE content_files DROP COLUMN sort_order");
 $p->exec("ALTER TABLE content_files MODIFY purpose ENUM('cover','attachment') NOT NULL");
 $p->exec("DROP TABLE publish_nonces");
 $p->exec("DELETE FROM renewal_migrations WHERE name='20261213-card-gallery'");
 require_once __DIR__.'/../../includes/ContentRepository.php';
 check((new ContentRepository($p))->galleryForPost($postId)===[],'pages still render between code deploy and migrate apply');
 $old=deployMigrationStatus($p);
 check($old['pending']===true && $old['columns']['content_files.sort_order']===false && $old['tables']['publish_nonces']===false,'pre-gallery DB reports pending');
 check(deployMigrationApply($p)['pending']===false,'gallery migration applies on pre-gallery DB');
 $indexes=$p->query("SELECT DISTINCT index_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='content_files'")->fetchAll(PDO::FETCH_COLUMN);
 check(in_array('uq_content_file_slot',$indexes,true) && !in_array('uq_content_file_purpose',$indexes,true),'unique key now includes sort_order');
 check($p->query("SELECT CONCAT(purpose,':',sort_order) FROM content_files WHERE post_id=$postId")->fetchColumn()==='cover:0','existing cover row preserved');
 $p->exec("INSERT INTO content_files(post_id,purpose,sort_order,storage_name,original_name,mime,byte_size,sha256) VALUES ($postId,'gallery',1,'".str_repeat('e',64)."','1.webp','image/webp',1,'".str_repeat('0',64)."'),($postId,'gallery',2,'".str_repeat('f',64)."','2.webp','image/webp',1,'".str_repeat('0',64)."')");
 $duplicateCover=false;
 try{$p->exec("INSERT INTO content_files(post_id,purpose,storage_name,original_name,mime,byte_size,sha256) VALUES ($postId,'cover','".str_repeat('9',64)."','c2.webp','image/webp',1,'".str_repeat('0',64)."')");}catch(PDOException $e){$duplicateCover=true;}
 check($duplicateCover,'a post still has at most one cover');
 check(deployMigrationApply($p)['pending']===false,'gallery migration is idempotent');
 echo "PASS deploy migration status/apply on empty DB\n";
} finally {
 $server->exec("DROP DATABASE IF EXISTS $name");
}
