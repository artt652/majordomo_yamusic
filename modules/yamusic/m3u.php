<?php
error_reporting(0);

chdir(dirname(__FILE__).'/../../');

include_once('./config.php');
include_once(__DIR__.'/reqlog.php');
ymTrackRequest('m3u.php');
include_once('./lib/loader.php');

require('yamusic.class.php');

$class = new yamusic();
$playlistID = $class->safeId($_GET['playlist'] ?? '');
$owner = $class->safeId($_GET['owner'] ?? '');

if($playlistID == '' || $owner == '') {
	http_response_code(404);
	exit;
}

$base = !empty($_GET['ext']) ? $class->externalBase() : $class->requestBase();

header('Content-Type: audio/x-mpegurl; charset=utf-8');
header('Content-Disposition: inline; filename="pl_'.$playlistID.'_'.$owner.'.m3u"');
header('Cache-Control: no-cache');

echo $class->buildPlaylistM3U($playlistID, $owner, $base);
