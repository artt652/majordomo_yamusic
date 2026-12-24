<?php
// Endless radio-like MP3 stream of a playlist for terminals.
// Used by stream.php (one stream per PHP request) and by scripts/cycle_yamusic.php (all streams in one process).
// Tracks are fetched from Yandex one after another, ID3 tags are cut out, the output is paced to
// playback speed (with a lead buffer) and can carry ICY metadata with the current title.

class YmStream {
	public $sid;
	public $mode;
	public $ip;
	public $playlist;
	public $owner;
	public $shuffle;
	public $icy;
	public $metaInt = 16000;
	public $lead = 12;
	public $closed = false;

	private $ym;
	private $lastRow = '';
	private $track = null;
	private $up = null;
	private $upHead = '';
	private $upTail = '';
	private $upStarted = false;
	private $byteRate = 40000;
	private $started = 0;
	private $secondsSent = 0.0;
	private $metaLeft = 0;
	private $title = '';
	private $titleSent = '';
	private $fails = 0;
	private $statusAt = 0;
	private $nonBlocking = false;

	function __construct($ym, $params, $ip, $icy, $mode, $nonBlocking = false) {
		$this->ym = $ym;
		$this->playlist = $ym->safeId($params['playlist'] ?? '');
		$this->owner = $ym->safeId($params['owner'] ?? '');
		$this->shuffle = !empty($params['shaffle']) ? 1 : 0;
		$this->ip = (string)$ip;
		$sid = (string)($params['sid'] ?? '');
		$this->sid = preg_replace('/[^A-Za-z0-9_.-]/', '_', $sid !== '' ? $sid : $this->ip);
		$this->icy = (bool)$icy;
		$this->mode = $mode;
		$this->nonBlocking = $nonBlocking;
		$this->metaLeft = $this->metaInt;
		$this->started = microtime(true);
		if(!is_dir(self::dir())) @mkdir(self::dir(), 0777, true);
		//The terminal reconnects (network, its own retry): go on after the track it last got
		$old = json_decode((string)@file_get_contents(self::dir().$this->sid.'.json'), true);
		if(is_array($old) && ($old['playlist'] ?? '') === $this->playlist && ($old['owner'] ?? '') === $this->owner && time() - (int)($old['updated'] ?? 0) < 600) {
			$this->lastRow = (string)($old['row'] ?? '');
		}
		@unlink(self::dir().$this->sid.'.cmd');
	}

	static function dir() {
		return ROOT.'cms/cached/yamusic/streams/';
	}

	function valid() {
		if($this->playlist === '' || $this->owner === '') return false;
		$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($this->playlist)."' AND `OWNER` = '".dbSafe($this->owner)."' LIMIT 1");
		return !empty($has['ID']);
	}

	function headers() {
		$h = array(
			'Content-Type: audio/mpeg',
			'Cache-Control: no-cache, no-store',
			'Pragma: no-cache',
			'Accept-Ranges: none',
			'icy-name: '.(isset($this->ym->title) && $this->ym->title !== '' ? $this->ym->title : 'yamusic'),
			'X-Accel-Buffering: no',
		);
		if($this->icy) $h[] = 'icy-metaint: '.$this->metaInt;
		return $h;
	}

	// Audio (and metadata) allowed to go out now; '' when the client is ahead of playback
	function pull($max = 32768) {
		if($this->closed) return '';
		$this->control();
		$elapsed = microtime(true) - $this->started;
		$aheadSec = $this->lead + $elapsed - $this->secondsSent;
		if($aheadSec <= 0) return '';
		$want = min($max, (int)($aheadSec * $this->byteRate));
		if($want < 1024) return '';
		$audio = $this->readAudio($want);
		if($audio === '') return '';
		$this->secondsSent += strlen($audio) / max(1, $this->byteRate);
		$this->status(false);
		return $this->icy ? $this->withMeta($audio) : $audio;
	}

	// The terminal's command file: next track or stop
	private $checkedAt = 0;

	private function control() {
		//A newer connection of the same terminal took over: this one ends
		if(microtime(true) - $this->checkedAt > 2) {
			$this->checkedAt = microtime(true);
			$st = json_decode((string)@file_get_contents(self::dir().$this->sid.'.json'), true);
			if(is_array($st) && (float)($st['since'] ?? 0) > $this->started + 0.001) {
				$this->closed = true;
				$this->closeUpstream();
				return;
			}
		}
		$file = self::dir().$this->sid.'.cmd';
		if(!is_file($file)) return;
		$cmd = trim((string)@file_get_contents($file));
		@unlink($file);
		if($cmd === 'next') $this->closeUpstream();
		if($cmd === 'stop') $this->close();
	}

	private function readAudio($want) {
		$out = '';
		$tries = 0;
		while(strlen($out) < $want && !$this->closed && $tries < 3) {
			if(!$this->up && !$this->openNext()) break;
			$chunk = @fread($this->up, min(65536, $want - strlen($out) + 128));
			if($chunk === false || ($chunk === '' && feof($this->up))) {
				//End of the track: keep its last bytes unless they are an ID3v1 tag
				if(strlen($this->upTail) == 128 && substr($this->upTail, 0, 3) === 'TAG') $this->upTail = '';
				$out .= $this->upTail;
				$this->upTail = '';
				$this->closeUpstream();
				$tries++;
				continue;
			}
			if($chunk === '') break;
			$data = $this->upTail.$chunk;
			if(!$this->upStarted) {
				$this->upHead .= $data;
				if(strlen($this->upHead) < 10 && !feof($this->up)) {
					$this->upTail = '';
					continue;
				}
				$data = $this->skipId3($this->upHead);
				if($data === null) {
					$this->upTail = '';
					continue;
				}
				$this->upHead = '';
				$this->upStarted = true;
			}
			//The last 128 bytes stay back: they may be the ID3v1 tag at the end
			if(strlen($data) > 128) {
				$out .= substr($data, 0, -128);
				$this->upTail = substr($data, -128);
			} else {
				$this->upTail = $data;
			}
		}
		return $out;
	}

	// ID3v2 at the start of a file; null while more bytes are needed to skip it
	private function skipId3($data) {
		if(substr($data, 0, 3) !== 'ID3') return $data;
		if(strlen($data) < 10) return null;
		$size = ((ord($data[6]) & 0x7f) << 21) | ((ord($data[7]) & 0x7f) << 14) | ((ord($data[8]) & 0x7f) << 7) | (ord($data[9]) & 0x7f);
		$total = 10 + $size + ((ord($data[5]) & 0x10) ? 10 : 0);
		if(strlen($data) < $total) return null;
		return (string)substr($data, $total);
	}

	private function openNext() {
		while($this->fails < 5 && !$this->closed) {
			$rows = $this->ym->generateTrack($this->playlist, $this->owner, '', 1, $this->shuffle, $this->lastRow);
			if(empty($rows[0])) {
				//End of the list (after-playlist setting "stop"): start over
				$rows = $this->lastRow !== '' ? $this->ym->generateTrack($this->playlist, $this->owner, '', 1, $this->shuffle, '') : array();
				if(empty($rows[0])) break;
			}
			$t = $rows[0];
			$this->lastRow = (string)$t['ID'];
			if(!empty($t['PLAYLISTID']) && $t['PLAYLISTID'] !== $this->playlist) $this->playlist = $t['PLAYLISTID'];
			if(empty($t['LINK'])) {
				$this->fails++;
				continue;
			}
			$ctx = stream_context_create(array('http' => array('timeout' => 15, 'follow_location' => 1, 'ignore_errors' => true)));
			$fh = @fopen($t['LINK'], 'rb', false, $ctx);
			$status = 0;
			$length = 0;
			foreach((array)($http_response_header ?? array()) as $line) {
				if(preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) $status = (int)$m[1];
				if(preg_match('/^Content-Length:\s*(\d+)/i', $line, $m)) $length = (int)$m[1];
			}
			if(!$fh || ($status && $status >= 400)) {
				if($fh) fclose($fh);
				$this->ym->logError('stream '.$this->sid.': track '.$t['SONGID'].' did not open (HTTP '.$status.')');
				$this->fails++;
				continue;
			}
			if($this->nonBlocking) stream_set_blocking($fh, false);
			//Bytes per second from the file size and the track length
			$seconds = $this->durationSeconds((string)($t['DURATION'] ?? ''));
			$this->byteRate = ($length > 0 && $seconds > 0) ? max(8000, (int)($length / $seconds)) : 40000;
			$this->up = $fh;
			$this->upHead = '';
			$this->upTail = '';
			$this->upStarted = false;
			$this->track = $t;
			$this->fails = 0;
			$this->title = trim(($t['ARTISTS'] ?? '').' - '.($t['NAMESONG'] ?? ''), ' -');
			$this->status(true);
			return true;
		}
		if($this->fails >= 5) $this->ym->logError('stream '.$this->sid.': five tracks in a row did not open, stopped');
		$this->close();
		return false;
	}

	private function durationSeconds($text) {
		$p = array_map('intval', explode(':', $text));
		$s = 0;
		foreach($p as $v) $s = $s * 60 + $v;
		return $s;
	}

	private function closeUpstream() {
		if($this->up) @fclose($this->up);
		$this->up = null;
		$this->upTail = '';
		$this->upHead = '';
	}

	// ICY: a metadata block after every metaInt bytes of audio
	private function withMeta($audio) {
		$out = '';
		while($audio !== '') {
			$part = substr($audio, 0, $this->metaLeft);
			$audio = (string)substr($audio, strlen($part));
			$out .= $part;
			$this->metaLeft -= strlen($part);
			if($this->metaLeft == 0) {
				$out .= $this->metaBlock();
				$this->metaLeft = $this->metaInt;
			}
		}
		return $out;
	}

	private function metaBlock() {
		if($this->title === $this->titleSent) return "\0";
		$this->titleSent = $this->title;
		$text = "StreamTitle='".str_replace("'", '', mb_substr($this->title, 0, 200))."';";
		$len = (int)ceil(strlen($text) / 16);
		return chr($len).str_pad($text, $len * 16, "\0");
	}

	// What plays where, for the module page and diagnostics
	function status($force) {
		if(!$force && time() - $this->statusAt < 5) return;
		$this->statusAt = time();
		@file_put_contents(self::dir().$this->sid.'.json', json_encode(array(
			'sid' => $this->sid,
			'mode' => $this->mode,
			'ip' => $this->ip,
			'pid' => getmypid(),
			'playlist' => $this->playlist,
			'owner' => $this->owner,
			'title' => $this->track['NAMESONG'] ?? '',
			'artist' => $this->track['ARTISTS'] ?? '',
			'song' => $this->track['SONGID'] ?? '',
			'since' => $this->started,
			'row' => $this->lastRow,
			'updated' => time(),
		), JSON_UNESCAPED_UNICODE));
	}

	function close() {
		if($this->closed) return;
		$this->closed = true;
		$this->closeUpstream();
		$file = self::dir().$this->sid.'.json';
		$st = json_decode((string)@file_get_contents($file), true);
		//Only its own status: a newer stream of the same terminal may have written it
		if(is_array($st) && abs((float)($st['since'] ?? 0) - $this->started) < 0.001) {
			//Kept for a while: a terminal that connects again goes on from the next track
			$st['closed'] = 1;
			$st['updated'] = time();
			@file_put_contents($file, json_encode($st, JSON_UNESCAPED_UNICODE), LOCK_EX);
		}
		@unlink(self::dir().$this->sid.'.cmd');
	}

	// Streams playing now; leftovers of ended processes are dropped
	static function active() {
		$list = array();
		foreach((array)@glob(self::dir().'*.json') as $file) {
			$st = json_decode((string)@file_get_contents($file), true);
			if(!is_array($st)) continue;
			$age = time() - (int)($st['updated'] ?? 0);
			if($age > 600) @unlink($file);
			if($age > 60 || !empty($st['closed'])) continue;
			$list[] = $st;
		}
		return $list;
	}

	static function command($sid, $cmd) {
		$sid = preg_replace('/[^A-Za-z0-9_.-]/', '_', (string)$sid);
		if($sid === '' || !in_array($cmd, array('next', 'stop'), true)) return false;
		$st = json_decode((string)@file_get_contents(self::dir().$sid.'.json'), true);
		if(!is_array($st) || !empty($st['closed'])) return false;
		return @file_put_contents(self::dir().$sid.'.cmd', $cmd) !== false;
	}
}
