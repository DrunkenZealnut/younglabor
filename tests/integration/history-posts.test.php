<?php
// 2026년에 한 일 소식 3건: 운영용 SQL(기초연구·강좌)과 로컬 시드(캠페인 사진 포함). 전용 _test DB를 만들고 지운다
require __DIR__.'/../support/renewal.php';
require __DIR__.'/../../includes/DeployMigration.php';
require __DIR__.'/../../tools/seed-history-posts.php';
$name='younglabor_history_test';
$server=new PDO('mysql:host=127.0.0.1;port='.(getenv('TEST_DB_PORT') ?: '33317').';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS $name");$server->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
putenv("TEST_DB_NAME=$name");
$storage=sys_get_temp_dir().'/yl-history-'.bin2hex(random_bytes(4));mkdir($storage,0700);
try {
 $p=renewalTestPdo();
 $p->exec("CREATE TABLE inquiries(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,email VARCHAR(255) NOT NULL,message TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $p->exec("CREATE TABLE admin_user(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,username VARCHAR(50) NOT NULL) ENGINE=InnoDB");
 deployMigrationApply($p);
 $sql=file_get_contents(__DIR__.'/../../database/migrations/20261217_seed_history_posts.sql');
 $p->exec($sql);
 check(!(int)$p->query('SELECT COUNT(*) FROM content_posts')->fetchColumn(),'no admin user: SQL inserts nothing');
 $p->exec("INSERT INTO admin_user(username) VALUES ('first'),('second')");
 $p->exec($sql);$p->exec($sql);
 $rows=$p->query("SELECT slug,type,status,home_featured,author_id,program_id FROM content_posts ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
 check(array_column($rows,'slug')===['textbook-research-report-2026','youth-labor-course-1-2026'],'SQL adds two posts once: '.implode(',',array_column($rows,'slug')));
 foreach($rows as $r) check($r['type']==='activity' && $r['status']==='published' && (int)$r['home_featured']===1 && (int)$r['author_id']===1,'published activity on home: '.$r['slug']);
 check((int)$rows[1]['program_id']===(int)$p->query("SELECT id FROM work_programs WHERE slug='2026-youth-labor'")->fetchColumn(),'course post linked to program');
 $applied=applyHistoryPosts($p,$storage);applyHistoryPosts($p,$storage);
 check(count($applied)===3 && in_array('campaign-2026',$applied,true),'local seed adds campaign post');
 check((int)$p->query("SELECT COUNT(*) FROM content_posts")->fetchColumn()===3,'local seed idempotent');
 $files=$p->query("SELECT f.purpose,f.sort_order,f.alt_text FROM content_files f JOIN content_posts c ON c.id=f.post_id WHERE c.slug='campaign-2026' ORDER BY f.purpose,f.sort_order")->fetchAll(PDO::FETCH_ASSOC);
 check(count($files)===5 && $files[0]['purpose']==='cover' && $files[4]['sort_order']==4,'campaign: cover + 4 gallery photos');
 foreach($files as $f) check(trim((string)$f['alt_text'])!=='','photo alt text: '.$f['purpose'].$f['sort_order']);
 echo "PASS history posts SQL and local seed\n";
} finally { $server->exec("DROP DATABASE IF EXISTS $name"); exec('rm -rf '.escapeshellarg($storage)); }
