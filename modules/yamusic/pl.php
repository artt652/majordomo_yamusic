<?php
$songID = $_GET['songID'];
$playlistID = $_GET['playlistID'];
$owner = $_GET['owner'];

if(!$songID) {
	http_response_code(404);
	die();
}

error_reporting(0); 
ob_start();

chdir (dirname (__FILE__) . '/../../');

include_once ('./config.php');
include_once(__DIR__.'/reqlog.php');
ymTrackRequest('pl.php');
include_once ('./lib/loader.php');

require('yamusic.class.php');

$class = new yamusic();

//Downloads are an experimental feature
if(!empty($_GET['download']) && !$class->experimentalOn()) {
	http_response_code(403);
	die();
}

$array = $class->generateTrack($playlistID, $owner, $songID);

$client = $_SERVER['REMOTE_ADDR'] ?? '';

if(empty($array[0]['LINK'])) {
	$class->logError('pl.php: track '.$songID.' of '.$playlistID.' is not playable, request from '.$client);
	http_response_code(404);
	die();
}

$requestHeaders = array();
$range = $_SERVER['HTTP_RANGE'] ?? '';
if(preg_match('/^bytes=\d*-\d*$/', $range)) $requestHeaders[] = 'Range: '.$range;

$context = stream_context_create(array('http' => array(
	'method' => 'GET',
	'header' => $requestHeaders,
	'ignore_errors' => true,
	'timeout' => 30
)));
$source = @fopen($array[0]['LINK'], 'rb', false, $context);
if(!$source) {
	$err = error_get_last();
	$class->logError('pl.php: track '.$songID.' stream did not open'.(!empty($err['message']) ? ': '.$err['message'] : '').', request from '.$client);
	http_response_code(502);
	die();
}

$status = 200;
$remote = array();
foreach($http_response_header ?? array() as $line) {
	if(preg_match('/^HTTP\/\S+\s+(\d{3})/', $line, $m)) {
		$status = (int)$m[1];
		$remote = array();
		continue;
	}
	$parts = explode(':', $line, 2);
	if(count($parts) == 2) $remote[strtolower(trim($parts[0]))] = trim($parts[1]);
}

if($status != 200 && $status != 206) {
	fclose($source);
	//416: the player asked for a range past the end, not an error
	if($status != 416) $class->logError('pl.php: track '.$songID.' answered HTTP '.$status.', request from '.$client);
	http_response_code($status == 416 ? 416 : 502);
	die();
}

while(ob_get_level()) ob_end_clean();
http_response_code($status);
header('Content-Type: audio/mpeg');
header('Accept-Ranges: bytes');
if(isset($remote['content-length'])) header('Content-Length: '.(int)$remote['content-length']);
if($status == 206 && isset($remote['content-range'])) header('Content-Range: '.preg_replace('/[^0-9 \-\/*a-z]/i', '', $remote['content-range']));
if(isset($remote['x-data-size'])) header('X-Data-Size: '.(int)$remote['x-data-size']);
header('Cache-Control: no-cache');

if(!empty($_GET['download'])) {
	$fileName = $class->trackFileName($array[0]['ARTISTS'], $array[0]['NAMESONG'], $songID);
	header('Content-Disposition: attachment; filename="'.$fileName.'"; filename*=UTF-8\'\''.rawurlencode($fileName));
}

if(($_SERVER['REQUEST_METHOD'] ?? 'GET') != 'HEAD') {
	while(!feof($source)) {
		$chunk = fread($source, 65536);
		if($chunk === false) break;
		echo $chunk;
		flush();
		if(connection_aborted()) break;
	}
}
fclose($source);
