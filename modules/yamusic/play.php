<?php
// "Single stream" for players without m3u: one link that looks like an audio file and gives the
// next track each time the player opens it again (repeat mode on the device).
// Every terminal (by IP, or the sid parameter) has its own place in the list. Probes, range requests
// and reconnects within the current track get the same track, so tracks are not skipped; seeking
// works through Range. The list is the playlist itself, so My Wave goes on without an end.
error_reporting(0);
ob_start();

chdir(dirname(__FILE__).'/../../');

include_once('./config.php');
include_once(__DIR__.'/reqlog.php');
ymTrackRequest('play.php');
include_once('./lib/loader.php');

require('yamusic.class.php');

$class = new yamusic();
$class->getConfig();

$playlistID = $class->safeId($_GET['playlist'] ?? '');
$owner = $class->safeId($_GET['owner'] ?? '');
$shaffle = !empty($_GET['shaffle']) ? 1 : 0;
$sid = preg_replace('/[^A-Za-z0-9_.-]/', '_', (string)($_GET['sid'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
//The link is given out again: every terminal starts from the beginning
$token = preg_replace('/[^0-9]/', '', (string)($_GET['t'] ?? ''));

if($playlistID == '' || $owner == '') {
	http_response_code(404);
	exit;
}

if(($_GET['onstart'] ?? '') == 1) {
	@unlink($class->cacheDir().'onepage/'.$playlistID.'_'.$sid.'.json');
	header('Location: play.php?playlist='.$playlistID.'&owner='.$owner);
	exit;
}

$dir = $class->cacheDir().'onepage/';
if(!is_dir($dir)) @mkdir($dir, 0777, true);
$fh = @fopen($dir.$playlistID.'_'.$sid.'.json', 'c+');
if($fh) flock($fh, LOCK_EX);
$state = $fh ? json_decode((string)stream_get_contents($fh), true) : null;
if(!is_array($state) || ($state['token'] ?? '') !== $token) $state = array('token' => $token, 'row' => '', 'song' => '', 'owner' => $owner, 'at' => 0, 'duration' => 0);

$range = (string)($_SERVER['HTTP_RANGE'] ?? '');
$fromStart = ($range === '' || preg_match('/^bytes=0-/i', $range));
$head = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD');
$elapsed = time() - (int)$state['at'];

//A new track only when the player opens the link from the start after the current one has played
$advance = ($state['song'] === '') || (!$head && $fromStart && $elapsed >= max(min(10, (int)$state['duration'] / 2), (int)$state['duration'] - 20));

$track = null;
if($advance) {
	$rows = $class->generateTrack($playlistID, $owner, '', 1, $shaffle, $state['row']);
	//The end of the list (after-playlist setting "stop"): start over
	if(empty($rows[0]) && $state['row'] !== '') $rows = $class->generateTrack($playlistID, $owner, '', 1, $shaffle, '');
	if(!empty($rows[0])) {
		$track = $rows[0];
		$p = array_map('intval', explode(':', (string)($track['DURATION'] ?? '')));
		$seconds = 0;
		foreach($p as $v) $seconds = $seconds * 60 + $v;
		$state = array('token' => $token, 'row' => (string)$track['ID'], 'song' => (string)$track['SONGID'], 'owner' => $owner, 'at' => time(), 'duration' => $seconds);
	}
} else {
	$rows = $class->trackForPlay($playlistID, $state['owner'], $state['song']);
	if(!empty($rows[0])) $track = $rows[0];
}

if($fh) {
	ftruncate($fh, 0);
	rewind($fh);
	fwrite($fh, json_encode($state));
	flock($fh, LOCK_UN);
	fclose($fh);
}

if(empty($track['LINK'])) {
	$class->logError('play.php: no track for '.$playlistID.' (terminal '.$sid.')');
	http_response_code(404);
	exit;
}

//The track from Yandex, with the player's range passed on
$headers = "User-Agent: Mozilla/5.0\r\n";
if($range !== '' && preg_match('/^bytes=\d*-\d*$/i', $range)) $headers .= 'Range: '.$range."\r\n";
$ctx = stream_context_create(array('http' => array('method' => $head ? 'HEAD' : 'GET', 'header' => $headers, 'timeout' => 15, 'follow_location' => 1, 'ignore_errors' => true)));
$up = @fopen($track['LINK'], 'rb', false, $ctx);
$status = 0;
$pass = array();
foreach((array)($http_response_header ?? array()) as $line) {
	if(preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
		$status = (int)$m[1];
		$pass = array();
		continue;
	}
	if(preg_match('/^(Content-Length|Content-Range|Accept-Ranges):/i', $line)) $pass[] = $line;
}
if(!$up || $status >= 400 || $status == 0) {
	$class->logError('play.php: track '.$track['SONGID'].' did not open (HTTP '.$status.')');
	if($up) fclose($up);
	http_response_code($status == 416 ? 416 : 502);
	exit;
}

while(ob_get_level()) ob_end_clean();
http_response_code($status == 206 ? 206 : 200);
header('Content-Type: audio/mpeg');
header('Cache-Control: no-cache');
foreach($pass as $line) header($line);
if(!$head) fpassthru($up);
fclose($up);
