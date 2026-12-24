<?php
// Running module requests and their recent durations, for the diagnostics block.
// A request is a file in cms/cached/yamusic/active/ while it runs; when it ends,
// one line goes to cms/cached/yamusic/requests.log.

function ymReqDir() {
	return ROOT.'cms/cached/yamusic/';
}

function ymTrackRequest($script) {
	if(!defined('ROOT')) return;
	$dir = ymReqDir().'active/';
	if(!is_dir($dir)) @mkdir($dir, 0777, true);
	$query = $_GET;
	foreach(array('token', 'access_token', 'code') as $secret) unset($query[$secret]);
	$action = isset($query['action']) ? (string)$query['action'] : (isset($query['mode']) ? (string)$query['mode'] : '');
	$id = getmypid().'_'.str_replace('.', '', (string)microtime(true)).'_'.mt_rand(100, 999);
	$file = $dir.$id.'.json';
	$start = microtime(true);
	@file_put_contents($file, json_encode(array(
		'script' => $script,
		'action' => $action,
		'query' => mb_substr(http_build_query($query), 0, 300),
		'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
		'pid' => getmypid(),
		'start' => $start,
	)));
	register_shutdown_function(function() use ($file, $script, $action, $start) {
		@unlink($file);
		$log = ymReqDir().'requests.log';
		$line = time()."\t".$script."\t".$action."\t".(int)round((microtime(true) - $start) * 1000)."\t".(int)http_response_code()."\n";
		@file_put_contents($log, $line, FILE_APPEND | LOCK_EX);
		//Keep the log small: only the newest part stays
		if(mt_rand(1, 200) == 1 && @filesize($log) > 262144) {
			$data = (string)@file_get_contents($log);
			@file_put_contents($log, substr($data, strpos($data, "\n", strlen($data) / 2) + 1), LOCK_EX);
		}
	});
}
