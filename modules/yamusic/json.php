<?php
error_reporting(0); 
ob_start();


chdir (dirname (__FILE__) . '/../../');

include_once ('./config.php');
include_once(__DIR__.'/reqlog.php');
ymTrackRequest('json.php');
include_once ('./lib/loader.php');



require('yamusic.class.php');

if($_GET['mode'] == 'track') {
	$songID = $_GET['songID'];
	$playlist = $_GET['playlist'];
	$owner = $_GET['owner'];
	$count = $_GET['count'];
	$next = $_GET['next'];
	$prev = $_GET['prev'];
	$shaffle = $_GET['shaffle'];
	$sizecover = $_GET['sizecover'];
	
	$class = new yamusic();
	$array = $class->generateTrack($playlist, $owner, $songID, $count, $shaffle, $next, $prev, $sizecover, !empty($_GET['nolink']));
	//No tracks stored yet: they load in the background, the player asks again
	if(empty($array) && $songID == '' && ($next === '' || $next === null) && ($prev === '' || $prev === null)) {
		$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($playlist)."' AND `OWNER` = '".dbSafe($owner)."' LIMIT 1");
		if(empty($has['ID']) && $class->loadPlaylistInBackground($playlist, $owner)) $array = array('loading' => 1);
	}
	while(ob_get_level()) ob_end_clean();
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($array);
}



?>