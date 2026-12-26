<?php
error_reporting(0); 
ob_start();
register_shutdown_function(function() {
	$e = error_get_last();
	if(!$e || !in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) return;
	while(ob_get_level()) ob_end_clean();
	if(!headers_sent()) header('Content-Type: application/json; charset=utf-8');
	echo json_encode(array('status' => 'ERROR', 'responce' => array('error' => $e['message'].' @ '.basename($e['file']).':'.$e['line'])), JSON_UNESCAPED_UNICODE);
});


chdir (dirname (__FILE__) . '/../../');

include_once ('./config.php');
include_once(__DIR__.'/reqlog.php');
if(($_GET['action'] ?? '') != 'diag') ymTrackRequest('ajax.php');
include_once ('./lib/loader.php');



require('yamusic.class.php');

// app_player::usual() writes to global $session, which only index.php creates.
// On PHP 8 writing to null is a fatal error, so give it a request-local stub.
function ymEnsureSession() {
	global $session;
	if(!isset($session) || !is_object($session)) $session = new stdClass();
	if(!isset($session->data) || !is_array($session->data)) $session->data = array();
}

// Terminal record by name or title, as app_player looks it up
function ymTerminalRec($name) {
	if((string)$name === '') return null;
	$rec = SQLSelectOne("SELECT * FROM `terminals` WHERE `NAME` = '".DBSafe($name)."' OR `TITLE` = '".DBSafe($name)."' ORDER BY `LATEST_ACTIVITY` DESC LIMIT 1");
	return !empty($rec['ID']) ? $rec : null;
}

// app_player silently sends to another terminal (MAIN or any media one) when the asked one
// is missing or cannot play: refuse that here, so the error names the real cause
function ymTerminalProblem($rec) {
	if(!$rec) return yamusicT('TERMINAL_NOT_FOUND');
	if(empty($rec['CANPLAY'])) return yamusicT('TERMINAL_NO_MEDIA');
	return '';
}

// A command the terminal (app_player addon) did not accept: module log and the system terminals log
function ymLogTerminal($cmd, $terminal, $param, $message, $rec = null) {
	if(!function_exists('DebMes')) return;
	$param = preg_replace('/([?&](token|access_token)=)[^&]*/i', '$1***', (string)$param);
	$about = '';
	if($rec) {
		$type = empty($rec['CANPLAY']) ? 'no media' : (!empty($rec['PLAYER_TYPE']) ? $rec['PLAYER_TYPE'] : 'vlc, default');
		$about = ' ('.$type.(!empty($rec['HOST']) ? ', '.$rec['HOST'] : '').(isset($rec['IS_ONLINE']) && !$rec['IS_ONLINE'] ? ', offline' : '').')';
	}
	$text = 'Terminal '.$terminal.$about.' did not accept '.$cmd.($param !== '' ? ' '.$param : '').': '.($message !== '' && $message !== null ? $message : 'no answer');
	DebMes($text, 'yamusic');
	DebMes($text, 'terminals');
}

//?action=playOnTVPlaylist&obj='+object+'&prop='+prop+'&playlist='+playlist+'&owner='+owner,


if($_GET['action'] == 'like' && !empty($_GET['id']) && !empty($_GET['owner'])) {
	$id = strip_tags($_GET['id']);
	$owner = strip_tags($_GET['owner']);
	$selected = SQLSelectOne("SELECT `TOKEN` FROM `yamusic_users` WHERE `SELECTED` = '1' ORDER BY `ID` DESC LIMIT 1");

	if(!empty($selected['TOKEN'])) {
		$class = new yamusic();
		$status = $class->likeAction($selected['TOKEN'], $_GET['type'] ?? '', $id, $owner);
	}
}

if($_GET['action'] == 'playOnTV') {
	$action = strip_tags($_GET['action']);
	$obj = strip_tags($_GET['obj']);
	$prop = strip_tags($_GET['prop']);
	$playlist = strip_tags($_GET['playlist']);
	$owner = strip_tags($_GET['owner']);
	$songID = strip_tags($_GET['songID']);
	
	$class = new yamusic();
	$generateLink = 'browser|'.$class->internalBase().'/modules/yamusic/sendOnTV.php?playlist='.urlencode($playlist).'&owner='.urlencode($owner).'&shaffle=0&songID='.urlencode($songID);
	
	sg($obj.'.'.$prop, $generateLink);
}

//Destructive: POST only
if($_GET['action'] == 'deleteUser' && $_SERVER['REQUEST_METHOD'] == 'POST') {
	$class = new yamusic();
	$status = $class->deleteUser((int)($_POST['id'] ?? 0)) ? 'OK' : 'NOT_FOUND';
}
if($_GET['action'] == 'changeUser') {
	$newUserID = strip_tags($_GET['newuser']);
	
	$class = new yamusic();
	$class->changeActiveUser($newUserID);
}

if($_GET['action'] == 'saveVolume') {
	$chanel = strip_tags($_GET['chanel']);
	$value = strip_tags($_GET['value']);
	
	$class = new yamusic();
	$class->setAudioVolume($chanel, $value);
}

if($_GET['action'] == 'saveTerminal') {
	$terminal = strip_tags($_GET['terminal']);
	
	$class = new yamusic();
	
	$class->getConfig();
	$class->config['MAIN_TERMINAL'] = $terminal;
	$class->saveConfig();
}

if($_GET['action'] == 'saveAfterPlaylist') {
	$class = new yamusic();
	$value = (string)($_GET['value'] ?? '');
	if(in_array($value, array('stop', 'repeat', 'next'), true)) {
		$class->getConfig();
		$class->config['AFTER_PLAYLIST'] = $value;
		$class->saveConfig();
	}
	$status = $class->afterPlaylistMode();
}
//Playlists loaded on a schedule
if($_GET['action'] == 'scheduleGet' || $_GET['action'] == 'scheduleSave' || $_GET['action'] == 'scheduleRun') {
	$class = new yamusic();
	if($_GET['action'] == 'scheduleSave') {
		$class->scheduleSave((string)($_GET['mode'] ?? 'off'), (int)($_GET['hours'] ?? 6), (string)($_GET['time'] ?? ''), explode(',', (string)($_GET['what'] ?? '')));
	}
	$started = ($_GET['action'] == 'scheduleRun') ? $class->scheduleStart(true) : '';
	$status = $class->scheduleConfig();
	$status['started'] = $started;
	$status['running'] = is_file($class->taskLockFile(md5('schedule|'.implode(',', $status['what']))));
	$status['now'] = time();
}
if($_GET['action'] == 'saveCrossfade') {
	$class = new yamusic();
	$value = (string)(int)($_GET['value'] ?? 5);
	if(in_array($value, array('0', '3', '5', '8', '12'), true)) {
		$class->getConfig();
		$class->config['CROSSFADE'] = $value;
		$class->saveConfig();
	}
	$status = $class->crossfadeSeconds();
}
if($_GET['action'] == 'saveExperimental') {
	$class = new yamusic();
	$class->getConfig();
	$class->config['EXPERIMENTAL'] = (($_GET['value'] ?? '') == '1') ? '1' : '0';
	$class->saveConfig();
	$status = $class->config['EXPERIMENTAL'];
}
if($_GET['action'] == 'savePlayerTerminalBtn') {
	$class = new yamusic();
	$class->getConfig();
	$class->config['PLAYER_TERMINAL_BTN'] = (($_GET['value'] ?? '') == '1') ? '1' : '0';
	$class->saveConfig();
	$status = $class->config['PLAYER_TERMINAL_BTN'];
}
if($_GET['action'] == 'saveWaveM3uContinue') {
	$class = new yamusic();
	$class->getConfig();
	$class->config['WAVE_M3U_CONTINUE'] = (($_GET['value'] ?? '') == '1') ? '1' : '0';
	$class->saveConfig();
	//Wave m3u files already made get the entry (or lose it) now
	foreach((array)glob($class->cacheDir().'pl_wave*.m3u') as $file) {
		if($file && preg_match('/pl_(wave\d+)_(\d+)\.m3u$/', $file, $m)) $class->generatePlaylistM3U($m[1], $m[2]);
	}
	$status = $class->config['WAVE_M3U_CONTINUE'];
}
if($_GET['action'] == 'saveExternalUrl') {
	$class = new yamusic();
	$url = $class->normalizeBaseUrl($_GET['url'] ?? '');
	
	$class->getConfig();
	$class->config['EXTERNAL_URL'] = $url;
	$class->saveConfig();
	$status = $url;
}

if($_GET['action'] == 'saveStreamPort') {
	$class = new yamusic();
	$class->getConfig();
	$port = (int)($_GET['port'] ?? 0);
	$class->config['STREAM_PORT'] = ($port >= 1024 && $port <= 65535) ? $port : 8099;
	$class->saveConfig();
	$status = $class->config['STREAM_PORT'];
	if(!empty($_GET['playlist'])) $status = $class->playlistPaths($_GET['playlist'], $_GET['owner'] ?? '');
}
//Radio streams of terminals: what plays, next track, stop
if($_GET['action'] == 'streamList' || $_GET['action'] == 'streamCmd') {
	require_once(__DIR__.'/stream_core.php');
	if($_GET['action'] == 'streamCmd') YmStream::command($_GET['sid'] ?? '', $_GET['cmd'] ?? '');
	$status = YmStream::active();
}
if($_GET['action'] == 'diag') {
	$class = new yamusic();
	if($class->experimentalOn()) {
		$status = $class->diagnostics();
	} else {
		http_response_code(403);
		$status = '';
	}
}
if($_GET['action'] == 'taskStatus') {
	$class = new yamusic();
	$status = $class->isTaskRunning() ? 1 : 0;
	$dataVersion = $class->dataVersion();
}

if($_GET['action'] == 'deviceStart') {
	try {
		$class = new yamusic();
		$status = $class->deviceAuthStart();
	} catch(Throwable $e) {
		$status = array('error' => $e->getMessage());
	}
}

if($_GET['action'] == 'devicePoll') {
	try {
		$class = new yamusic();
		$status = $class->deviceAuthPoll();
	} catch(Throwable $e) {
		$status = 'error: '.$e->getMessage();
	}
}

if($_GET['action'] == 'potokType') {
	$type = strip_tags($_GET['type']);
	if(!in_array($type, array('playlist', 'onepage', 'radio_web', 'radio_cycle'), true)) $type = 'playlist';
	
	$class = new yamusic();
	
	$class->getConfig();
	$class->config['TERMINAL_POTOK_TYPE'] = $type;
	$class->saveConfig();
	//New links for the page, so it does not have to reload
	if(!empty($_GET['playlist'])) $status = $class->playlistPaths($_GET['playlist'], $_GET['owner'] ?? '');
}

if($_GET['action'] == 'sendOnTerminal') {
	$playlist = urldecode(strip_tags($_GET['pl']));
	$terminal = urldecode(strip_tags($_GET['terminal']));
	
	//$class = new yamusic();
	
	$rec = ymTerminalRec($terminal);
	$problem = ymTerminalProblem($rec);
	if($problem != '') {
		$status = $problem;
		$success = false;
		$playTerminal = $terminal;
		ymLogTerminal('play', $terminal, $playlist, $problem, $rec);
	} else {
	ymEnsureSession();
	include_once (DIR_MODULES . 'app_player/app_player.class.php');
    $player = new app_player();
    $player->play_terminal = $terminal;
    // Имя терминала
    $player->command = (!empty($safe_play) ? 'safe_play' : 'play');
    // Команда
    $player->param = $playlist;
    // Параметр
    $player->ajax = TRUE;
    $player->intCall = TRUE;
    $player->usual($out);
    $status = $player->json['message'];
    $success = !empty($player->json['success']);
    $playTerminal = $player->json['play_terminal'];
    if(!$success) ymLogTerminal('play', $terminal, $playlist, $status, $rec);
	}
}

if($_GET['action'] == 'sendCmd') {
	$cmd = urldecode(strip_tags($_GET['cmd']));
	$value = urldecode(strip_tags($_GET['value']));
	$terminal = urldecode(strip_tags($_GET['terminal']));
	
	$rec = ymTerminalRec($terminal);
	$problem = ymTerminalProblem($rec);
	if($problem != '') {
		$status = $problem;
		$success = false;
		$playTerminal = $terminal;
		ymLogTerminal($cmd, $terminal, $value, $problem, $rec);
	} else {
	ymEnsureSession();
	include_once (DIR_MODULES . 'app_player/app_player.class.php');
	$player = new app_player();
	$player->play_terminal = $terminal;
	// Имя терминала
	$player->command = $cmd;
	// Команда
	if($value) $player->param = $value;
	// Параметр
	$player->ajax = TRUE;
	$player->intCall = TRUE;
	$player->usual($out);
	$status = $player->json['message'];
	$success = !empty($player->json['success']);
	$playTerminal = $player->json['play_terminal'];
	if(!$success) ymLogTerminal($cmd, $terminal, $value, $status, $rec);
	}
}
if($_GET['action'] == 'playlistPaths') {
	$class = new yamusic();
	$status = $class->playlistPaths($_GET['playlist'] ?? '', $_GET['owner'] ?? '');
}
if($_GET['action'] == 'genPLS') {
	$playlist = urldecode(strip_tags($_GET['playlist']));
	$owner = urldecode(strip_tags($_GET['owner']));
	
	$class = new yamusic();
	$class->generatePlaylistM3U($playlist, $owner);
	$status = $class->playlistPaths($playlist, $owner);
}

$output = trim(ob_get_clean());
$response = array('status' => 'OK', 'responce' => $status);
if(isset($success)) $response['success'] = $success;
if(isset($playTerminal)) $response['terminal'] = $playTerminal;
if(isset($dataVersion)) $response['version'] = $dataVersion;
if($output !== '') $response['output'] = mb_substr(strip_tags($output), 0, 500);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
?>