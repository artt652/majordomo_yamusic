<?php
// Yandex Music radio streams for terminals in one background process (setting "Stream type"):
// a small HTTP server on its own port, every terminal gets its endless MP3 stream from here,
// web server PHP processes are not used for playback.

chdir(dirname(__FILE__).'/../');

include_once './config.php';
include_once './lib/loader.php';
include_once './lib/threads.php';

set_time_limit(0);

include_once './load_settings.php';
require_once DIR_MODULES.'yamusic/yamusic.class.php';
require_once DIR_MODULES.'yamusic/stream_core.php';

$cycleName = str_replace('.php', '', basename(__FILE__));
setGlobal($cycleName.'Run', time(), 1);
echo date('H:i:s').' running '.basename(__FILE__).PHP_EOL;

$ym = new yamusic();
$server = null;
$port = 0;
$clients = array();
$checked = 0;
$configAt = 0;
$enabled = false;

function ymCycleSettings($ym) {
	$ym->getConfig();
	$port = (int)($ym->config['STREAM_PORT'] ?? 8099);
	if($port < 1024 || $port > 65535) $port = 8099;
	return array(($ym->config['TERMINAL_POTOK_TYPE'] ?? '') === 'radio_cycle', $port);
}

function ymCycleClose(&$clients, $id) {
	if(!isset($clients[$id])) return;
	if($clients[$id]['stream']) $clients[$id]['stream']->close();
	@fclose($clients[$id]['sock']);
	unset($clients[$id]);
}

while(1) {
	if(time() - $checked > 10) {
		$checked = time();
		setGlobal($cycleName.'Run', time(), 1);
	}
	if(file_exists('./reboot') || isset($_GET['onetime'])) {
		foreach(array_keys($clients) as $id) ymCycleClose($clients, $id);
		exit;
	}

	//Settings are read again now and then: the mode or the port may be changed on the module page
	if(time() - $configAt > 15) {
		$configAt = time();
		list($enabled, $wantPort) = ymCycleSettings($ym);
		if((!$enabled || $wantPort != $port) && $server) {
			foreach(array_keys($clients) as $id) ymCycleClose($clients, $id);
			fclose($server);
			$server = null;
		}
		if($enabled && !$server) {
			$server = @stream_socket_server('tcp://0.0.0.0:'.$wantPort, $errno, $errstr);
			if($server) {
				stream_set_blocking($server, false);
				$port = $wantPort;
				echo date('H:i:s').' listening on port '.$port.PHP_EOL;
			} else {
				$ym->logError('cycle_yamusic: port '.$wantPort.' is not available: '.$errstr);
			}
		}
	}

	if(!$server) {
		sleep(1);
		continue;
	}

	$read = array($server);
	$write = array();
	foreach($clients as $id => $c) {
		$read[] = $c['sock'];
		if($c['out'] !== '') $write[] = $c['sock'];
	}
	$except = null;
	if(@stream_select($read, $write, $except, 0, 100000) === false) {
		usleep(100000);
		continue;
	}

	foreach($read as $sock) {
		if($sock === $server) {
			$conn = @stream_socket_accept($server, 0, $peer);
			if(!$conn) continue;
			stream_set_blocking($conn, false);
			$ip = preg_replace('/:\d+$/', '', (string)$peer);
			$clients[(int)$conn] = array('sock' => $conn, 'ip' => $ip, 'in' => '', 'out' => '', 'stream' => null, 'at' => time());
			continue;
		}
		$id = (int)$sock;
		if(!isset($clients[$id])) continue;
		$data = @fread($sock, 8192);
		if($data === '' || $data === false) {
			if(feof($sock)) ymCycleClose($clients, $id);
			continue;
		}
		if($clients[$id]['stream']) continue;
		$clients[$id]['in'] .= $data;
		if(strlen($clients[$id]['in']) > 16384) {
			ymCycleClose($clients, $id);
			continue;
		}
		$end = strpos($clients[$id]['in'], "\r\n\r\n");
		if($end === false) continue;

		//Request line and headers of the terminal
		$lines = explode("\r\n", substr($clients[$id]['in'], 0, $end));
		$first = explode(' ', array_shift($lines));
		$method = strtoupper($first[0] ?? '');
		$target = (string)($first[1] ?? '/');
		$icy = false;
		foreach($lines as $line) {
			if(preg_match('/^Icy-MetaData:\s*1/i', $line)) $icy = true;
		}
		parse_str((string)parse_url($target, PHP_URL_QUERY), $params);
		$stream = (strpos((string)parse_url($target, PHP_URL_PATH), '/stream') === 0) ? new YmStream($ym, $params, $clients[$id]['ip'], $icy, 'cycle', true) : null;
		if(!$stream || !in_array($method, array('GET', 'HEAD'), true) || !$stream->valid()) {
			$clients[$id]['out'] = "HTTP/1.0 404 Not Found\r\nContent-Length: 0\r\nConnection: close\r\n\r\n";
			$clients[$id]['close'] = true;
			continue;
		}
		$head = "HTTP/1.0 200 OK\r\n".implode("\r\n", $stream->headers())."\r\nConnection: close\r\n\r\n";
		$clients[$id]['out'] = $head;
		if($method === 'HEAD') {
			$stream->close();
			$clients[$id]['close'] = true;
			continue;
		}
		$clients[$id]['stream'] = $stream;
	}

	//Audio for every terminal whose output is nearly sent
	foreach($clients as $id => $c) {
		if($c['stream'] && strlen($c['out']) < 16384) {
			$clients[$id]['out'] .= $c['stream']->pull(32768);
			if($c['stream']->closed && $clients[$id]['out'] === '') {
				ymCycleClose($clients, $id);
				continue;
			}
		}
		if(!$c['stream'] && empty($c['close']) && time() - $c['at'] > 15) {
			//No complete request in 15 seconds
			ymCycleClose($clients, $id);
		}
	}

	foreach($write as $sock) {
		$id = (int)$sock;
		if(!isset($clients[$id]) || $clients[$id]['out'] === '') continue;
		$n = @fwrite($sock, $clients[$id]['out']);
		if($n === false) {
			ymCycleClose($clients, $id);
			continue;
		}
		$clients[$id]['out'] = (string)substr($clients[$id]['out'], $n);
		if($clients[$id]['out'] === '' && !empty($clients[$id]['close'])) ymCycleClose($clients, $id);
	}
}

DebMes('Unexpected close of cycle: '.basename(__FILE__));
