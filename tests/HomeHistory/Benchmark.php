<?php
/** Synthetic scale check only. SQLite timings are not MySQL/MariaDB predictions. */
require __DIR__.'/HistoryTest.php';
$benchmarkPath=sys_get_temp_dir().'/home-history-scale-'.bin2hex(random_bytes(6)).'.sqlite';
$db->pdo->exec('VACUUM INTO '.$db->pdo->quote(str_replace('\\','/',$benchmarkPath)));
$db=PearDatabase::$instance=new HistoryDatabase($benchmarkPath);
$db->pdo->exec('PRAGMA journal_mode=OFF');$db->pdo->exec('PRAGMA synchronous=OFF');$db->pdo->exec('PRAGMA cache_size=-40000');
$start=microtime(true);$db->pdo->beginTransaction();
for($chunk=0;$chunk<52;$chunk++){
    $base=10000+$chunk*100000;
    $db->pdo->exec("WITH RECURSIVE n(i) AS (SELECT 0 UNION ALL SELECT i+1 FROM n WHERE i<99999) INSERT INTO vtiger_modtracker_basic SELECT $base+i,10,'Accounts',1,'2020-01-01 00:00:00',0 FROM n");
    if(($chunk+1)%10===0){echo number_format(($chunk+1)*100000)." synthetic old events inserted\n";flush();}
}
$db->pdo->commit();$rows=(int)$db->pdo->query('SELECT COUNT(*) FROM vtiger_modtracker_basic')->fetchColumn();
if($rows<5200000){throw new RuntimeException('Scale fixture is too small');}
$buildSeconds=microtime(true)-$start;$samples=array();$db->queries=array();
for($run=0;$run<20;$run++){$start=microtime(true);$state=(new Home_ActivityHistory_Model())->page(array());$samples[]=round((microtime(true)-$start)*1000,3);if(count($state['events'])!==6){throw new RuntimeException('Recent events lost behind old rows');}}
$plans=array();
foreach($db->queries as $query){if(strpos($query[0],'FORCE INDEX')===false){continue;}$sql=str_replace('SELECT STRAIGHT_JOIN ','SELECT ',$query[0]);$sql=preg_replace('/FORCE INDEX \(`([A-Za-z0-9_]+)`\)/','INDEXED BY $1',$sql);$explain=$db->pdo->prepare('EXPLAIN QUERY PLAN '.$sql);$explain->execute($query[1]);$plan=$explain->fetchAll(PDO::FETCH_ASSOC);$description=implode(' ',array_column($plan,'detail'));if(strpos($description,'SEARCH')===false||strpos($description,'USE TEMP B-TREE')!==false){throw new RuntimeException('Chronological reader is not an ordered index seek: '.$description);}$plans[$query[0]]=$plan;}
sort($samples);$median=$samples[9];
$db->queries=array();$start=microtime(true);$sparse=(new Home_ActivityHistory_Model())->page(array('range'=>'custom','from'=>'2020-01-01','to'=>'2020-01-01','search'=>'no-readable-details'));
$sparseMs=round((microtime(true)-$start)*1000,3);
if(!$sparse['partial']||!$sparse['hasMore']||$sparse['events']){throw new RuntimeException('Sparse old history is not bounded and resumable');}
$candidateQueries=array_values(array_filter($db->queries,function($q){return strpos($q[0],'FORCE INDEX')!==false;}));
if(count($candidateQueries)>10){throw new RuntimeException('Unbounded sparse scan');}
$result=array('engine'=>'SQLite '.SQLite3::version()['versionString'],'runtime'=>PHP_VERSION,'rows'=>$rows,'fixtureBuildSeconds'=>round($buildSeconds,2),'recentPageMedianMs'=>$median,'recentPageMaxMs'=>max($samples),'recentPageEvents'=>6,'sparseSearchMs'=>$sparseMs,'sparseCandidateQueries'=>count($candidateQueries),'scanLimit'=>Home_ActivityHistory_Model::SCAN_LIMIT,'peakMemoryBytes'=>memory_get_peak_usage(true),'orderedIndexPlans'=>$plans,'limitation'=>'Synthetic SQLite fixture with isolated permission models; no production MySQL/MariaDB timing or complete ACL cost measurement.','fixture'=>$benchmarkPath);
file_put_contents('build/home-history-scale-result.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode(array_diff_key($result,array('orderedIndexPlans'=>true,'fixture'=>true)),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
