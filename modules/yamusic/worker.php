<?php
if(PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

chdir(dirname(__FILE__).'/../../');

include_once('./config.php');
include_once('./lib/loader.php');

set_time_limit(0);

require_once(DIR_MODULES.'yamusic/yamusic.class.php');

$key = preg_replace('/[^a-f0-9]/', '', $argv[1] ?? '');
if($argv[2] ?? '') $_SERVER['SERVER_ADDR'] = $argv[2];
if($argv[3] ?? '') $_SERVER['SERVER_PORT'] = $argv[3];
$task = $argv[4] ?? '';
$args = array_slice($argv, 5);

$class = new yamusic();
$lock = $class->taskLockFile($key);
@file_put_contents($lock, 'running '.getmypid().' '.time());
register_shutdown_function(function() use ($lock) {
	@unlink($lock);
});

$class->runTaskNow($task, $args);
