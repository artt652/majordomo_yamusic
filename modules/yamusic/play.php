<?php
error_reporting(0); 
ob_start();

chdir (dirname (__FILE__) . '/../../');

include_once ('./config.php');
include_once(__DIR__.'/reqlog.php');
ymTrackRequest('play.php');
include_once ('./lib/loader.php');

require('yamusic.class.php');

$class = new yamusic();
//Лезем в конфиг
$class->getConfig();

//GET
$playlistID = $class->safeId($_GET['playlist'] ?? '');
$owner = $class->safeId($_GET['owner'] ?? '');
$shaffle = strip_tags($_GET['shaffle']);


if($_GET['onstart'] == 1) {
	$class->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY'] = 0;
	$class->saveConfig();
	header('Location: play.php?playlist='.$playlistID.'&owner='.$owner);
	exit;
}

//Лезем в m3u файл за ссылками
$m3uLines = @file($class->cacheDir().'pl_'.$playlistID.'_'.$owner.'.m3u', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

$getTrackURL = [];
foreach($m3uLines as $line) {
	$line = trim($line);
	if($line === '' || $line[0] === '#') continue;
	parse_str((string)parse_url($line, PHP_URL_QUERY), $query);
	if(empty($query['songID'])) continue;
	$getTrackURL[] = $query;
}
$countTrack = count($getTrackURL);

if($countTrack == 0) {
	http_response_code(404);
	exit;
}

//Записываем конфиг
if($class->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY'] >= $countTrack) $class->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY'] = 0;

$class->config['PLAY_PAGE_'.$playlistID.'_PLAYLISTID'] = $playlistID;

//Если нет инфы по плейлисту - то начинаем с 0
if(empty($class->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY'])) {
	$class->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY']++;
	$currentPlay = 0;
} else {
	$currentPlay = $class->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY'];
	$class->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY']++;
}

$track = $getTrackURL[$currentPlay];

//Получаем ссылку
$array = $class->generateTrack($playlistID, $track['owner'] ?? $owner, $track['songID']);
//Получаем у Яндекса хедерсы
$head = get_headers($array[0]['LINK'],1);

//Хедерсы
while(ob_get_level()) ob_end_clean();
header('Content-Type: audio/mpeg');
header('Content-Length: '.$head["Content-Length"]);
header('X-Data-Size: '.$head["X-Data-Size"]);
header('Cache-Control: no-cache');
//В браузер
readfile($array[0]['LINK']);


$class->saveConfig();
?>