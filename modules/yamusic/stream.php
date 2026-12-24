<?php
// Radio stream of a playlist through the web server: one PHP process per listening terminal
// for as long as it plays (setting "Stream type").
error_reporting(0);
ignore_user_abort(false);
set_time_limit(0);

chdir(dirname(__FILE__).'/../../');

include_once('./config.php');
include_once(__DIR__.'/reqlog.php');
ymTrackRequest('stream.php');
include_once('./lib/loader.php');

require_once(__DIR__.'/yamusic.class.php');
require_once(__DIR__.'/stream_core.php');

$class = new yamusic();
$class->getConfig();
if(($class->config['TERMINAL_POTOK_TYPE'] ?? '') !== 'radio_web') {
	http_response_code(404);
	exit;
}

$icy = (($_SERVER['HTTP_ICY_METADATA'] ?? '') === '1');
$stream = new YmStream($class, $_GET, $_SERVER['REMOTE_ADDR'] ?? '', $icy, 'web');
if(!$stream->valid()) {
	http_response_code(404);
	exit;
}

//The terminal gone: PHP ends the script on the next write, the status goes with it
register_shutdown_function(function() use ($stream) { $stream->close(); });

while(ob_get_level()) ob_end_clean();
foreach($stream->headers() as $h) header($h);
if(function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
@ini_set('zlib.output_compression', '0');
@ini_set('implicit_flush', '1');

//Only the header goes out while the method is HEAD
if(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;

while(!$stream->closed) {
	$data = $stream->pull(32768);
	if($data === '') {
		usleep(200000);
		//An empty write tells whether the terminal is still there
		echo '';
		flush();
		if(connection_aborted()) break;
		continue;
	}
	echo $data;
	flush();
	if(connection_aborted()) break;
}
$stream->close();
