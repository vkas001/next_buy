config(['database.connections.tenant' => ['driver'=>'mysql','host'=>env('DB_HOST','127.0.0.1'),'port'=>env('DB_PORT','3306'),'database'=>env('DB_DATABASE','ibiz_api_v2'),'username'=>env('DB_USERNAME','root'),'password'=>env('DB_PASSWORD',''),'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci']]);
DB::purge('tenant');
try { DB::connection('tenant')->statement('DROP DATABASE IF EXISTS `ibiz_test_c1`'); echo 'DROP OK'.PHP_EOL; } catch (\Throwable $e) { echo get_class($e).': '.$e->getMessage().PHP_EOL; }
