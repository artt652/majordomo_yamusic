<?php
require_once(dirname(__FILE__).'/lang.php');

class yamusic extends module {
	const LIKED_COVER = 'https://avatars.yandex.net/get-music-user-playlist/11418140/favorit-playlist-cover.bb48fdb9b9f4/100x100';

	function __construct() {
		$this->name="yamusic";
		$this->title="Яндекс.Музыка";
		$this->module_category="<#LANG_SECTION_APPLICATIONS#>";
		$this->version = '2026.12.24';
		$this->checkInstalled();
	}

	function saveParams($data=1) {
		$p=array();
		if (IsSet($this->id)) {
			$p["id"]=$this->id;
		}
		if (IsSet($this->view_mode)) {
			$p["view_mode"]=$this->view_mode;
		}
		if (IsSet($this->edit_mode)) {
			$p["edit_mode"]=$this->edit_mode;
		}
		if (IsSet($this->tab)) {
			$p["tab"]=$this->tab;
		}
		return parent::saveParams($p);
	}

	function getParams() {
		global $id;
		global $mode;
		global $view_mode;
		global $edit_mode;
		global $page;
		global $playlistID;
		global $md;
		global $tab;
		
		//Для плеера на сценах
		global $blur;
		global $width;
		global $height;
		global $styleplayer;
		global $shaffle;
		global $onlycontrol;
		global $autoplay;
		global $showplaylist;
		global $stylebtn;
		global $playlist;
		global $fixed;
		global $terminalbtn;
		
		if (isset($blur)) {
			$this->blur=$blur;
		}
		if (isset($width)) {
			$this->width=$width;
		}
		if (isset($height)) {
			$this->height=$height;
		}
		if (isset($styleplayer)) {
			$this->styleplayer=$styleplayer;
		}
		if (isset($shaffle)) {
			$this->shaffle=$shaffle;
		}
		if (isset($onlycontrol)) {
			$this->onlycontrol=$onlycontrol;
		}
		if (isset($autoplay)) {
			$this->autoplay=$autoplay;
		}
		if (isset($showplaylist)) {
			$this->showplaylist=$showplaylist;
		}
		if (isset($stylebtn)) {
			$this->stylebtn=$stylebtn;
		}
		if (isset($playlist)) {
			$this->playlist=$playlist;
		}
		if (isset($terminalbtn)) {
			$this->terminalbtn=$terminalbtn;
		}
		if (isset($fixed)) {
			$this->fixed=$fixed;
		}
		if (isset($onwindow)) {
			$this->onwindow=$onwindow;
		}
		//--------------------------------------
		
		if (isset($id)) {
			$this->id=$id;
		}
		if (isset($mode)) {
			$this->mode=$mode;
		}
		if (isset($view_mode)) {
			$this->view_mode=$view_mode;
		}
		if (isset($edit_mode)) {
			$this->edit_mode=$edit_mode;
		}
		if (isset($page)) {
			$this->page=$page;
		}
		if (isset($md)) {
			$this->md=$md;
		}
		if (isset($playlistID)) {
			$this->playlistID=$this->safeId($playlistID);
		}
		if (isset($tab)) {
			$this->tab=$tab;
		}
	}

	function run() {
		global $session;
		$out=array();
		if ($this->action=='admin') {
			$this->admin($out);
		} else {
			$this->usual($out);
		}
		if (IsSet($this->owner->action)) {
			$out['PARENT_ACTION']=$this->owner->action;
		}
		if (IsSet($this->owner->name)) {
			$out['PARENT_NAME']=$this->owner->name;
		}
		$out['VIEW_MODE']=$this->view_mode;
		$out['EDIT_MODE']=$this->edit_mode;
		$out['MODE']=$this->mode;
		$out['ACTION']=$this->action;
		$this->data=$out;
		$p=new parser(DIR_TEMPLATES.$this->name."/".$this->name.".html", $this->data, $this);
		$this->result=$p->result;
	}
	
	function loadUserInfo($id, $typeSearch = 0) {
		//Выгрузим из БД нужного юзера
		if($typeSearch == 1) {
			$selectUser = SQLSelectOne("SELECT * FROM `yamusic_users` WHERE `UID` = '".dbSafe($id)."' ORDER BY `ID` DESC LIMIT 1");
		} else {
			$selectUser = SQLSelectOne("SELECT * FROM `yamusic_users` WHERE `ID` = '".(int)$id."' ORDER BY `ID` DESC LIMIT 1");
		}
		
		return $selectUser;
	}
	
	function loadPlaylistOnScene() {
		$select = SQLSelect("SELECT * FROM `yamusic_playlist` ORDER BY `ID` DESC");
		
		$loaded = array();
		foreach(SQLSelect("SELECT DISTINCT `PLAYLISTID`, `OWNER` FROM `yamusic_music`") as $row) $loaded[$row['PLAYLISTID'].'|'.$row['OWNER']] = 1;
		$names = array();
		foreach(SQLSelect("SELECT `UID`, `FULLNAME` FROM `yamusic_users`") as $row) $names[$row['UID']] = $row['FULLNAME'];
		
		foreach($select as $key => $value) {
			$select[$key]['USERNAME'] = $names[$value['OWNER']] ?? '';
			//Проверим есть ли закаченые треки; without them it loads in the background when chosen
			$select[$key]['ISAVAIL'] = isset($loaded[$value['PLAYLISTID'].'|'.$value['OWNER']]) ? 1 : 0;
		}
		
		return $select;
	}
	
	// A playlist chosen on a scene without stored tracks: load them in the background
	function loadPlaylistInBackground($playlistID, $owner) {
		$row = SQLSelectOne("SELECT `ID` FROM `yamusic_playlist` WHERE `PLAYLISTID` = '".dbSafe($playlistID)."' AND `OWNER` = '".dbSafe($owner)."' LIMIT 1");
		if(empty($row['ID'])) return false;
		$this->runTask('music', array($owner, $owner, $playlistID, $owner, '', ''));
		return true;
	}
	
	function playlistOwner($playlistID) {
		$select = SQLSelectOne("SELECT `OWNER` FROM `yamusic_playlist` WHERE `PLAYLISTID` = '".dbSafe($playlistID)."'");
		
		return $select;
	}
	
	// Terminal links of a playlist: m3u file or single stream (setting), and the external m3u; empty until created
	function playlistPaths($playlistID, $owner) {
		$playlistID = $this->safeId($playlistID);
		$owner = $this->safeId($owner);
		$paths = array('m3u' => '', 'ext' => '');
		if($playlistID == '' || $owner == '' || !is_file($this->cacheDir().'pl_'.$playlistID.'_'.$owner.'.m3u')) return $paths;
		$this->getConfig();
		$type = (string)($this->config['TERMINAL_POTOK_TYPE'] ?? 'playlist');
		if($type == 'playlist') {
			$paths['m3u'] = $this->internalBase().$this->cacheUrl().'pl_'.$playlistID.'_'.$owner.'.m3u';
		} else if($type == 'radio_web') {
			//Endless radio stream through the web server
			$paths['m3u'] = $this->internalBase().'/modules/'.$this->name.'/stream.php?playlist='.$playlistID.'&owner='.$owner;
		} else if($type == 'radio_cycle') {
			//Endless radio stream from the module's own cycle, on its own port
			$host = preg_replace('/:\d+$/', '', $this->serverHost());
			$paths['m3u'] = 'http://'.$host.':'.$this->streamPort().'/stream?playlist='.$playlistID.'&owner='.$owner;
		} else {
			$this->config['PLAY_PAGE_'.$playlistID.'_CURRENT_PLAY'] = 0;
			//t: a new link starts every terminal from the beginning
			$paths['m3u'] = $this->internalBase().'/modules/'.$this->name.'/play.php?playlist='.$playlistID.'&owner='.$owner.'&t='.time();
			$this->saveConfig();
		}
		$paths['ext'] = $this->externalBase().'/modules/'.$this->name.'/m3u.php?playlist='.rawurlencode($playlistID).'&owner='.rawurlencode($owner).'&ext=1';
		return $paths;
	}
	
	function waveM3uContinue() {
		$this->getConfig();
		return ($this->config['WAVE_M3U_CONTINUE'] ?? '0') == '1';
	}
	
	// The wave m3u the terminal reached the end of: continue the wave once, then the new list
	function continueWaveM3U($playlistID, $owner, $songID) {
		$last = SQLSelectOne("SELECT `ID`, `SONGID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($playlistID)."' AND `OWNER` = '".dbSafe($owner)."' ORDER BY `ID` LIMIT 1");
		//Only if the list is still the one that ended; otherwise it was continued already
		if(!empty($last['ID']) && (string)$last['SONGID'] === (string)$songID) {
			if($this->continueWave($playlistID, $owner, $last['ID'])) $this->generatePlaylistM3U($playlistID, $owner);
		}
	}
	
	// Playlists loaded on a schedule: settings, with defaults
	function scheduleConfig() {
		$this->getConfig();
		$mode = (string)($this->config['SCHED_MODE'] ?? 'off');
		if(!in_array($mode, array('off', 'hours', 'daily'), true)) $mode = 'off';
		$hours = (int)($this->config['SCHED_HOURS'] ?? 6);
		if(!in_array($hours, array(1, 2, 3, 6, 12, 24), true)) $hours = 6;
		$time = (string)($this->config['SCHED_TIME'] ?? '05:00');
		if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) $time = '05:00';
		$what = array_values(array_intersect(explode(',', (string)($this->config['SCHED_WHAT'] ?? 'playlists,special,wave')), $this->scheduleItems()));
		$last = (int)($this->config['SCHED_LAST'] ?? 0);
		$next = 0;
		if($mode == 'hours') $next = max(time(), $last + $hours * 3600);
		if($mode == 'daily') {
			$at = strtotime(date('Y-m-d').' '.$time);
			$next = (time() < $at || $last < $at) ? max($at, time()) : strtotime('+1 day', $at);
		}
		return array('mode' => $mode, 'hours' => $hours, 'time' => $time, 'what' => $what,
			'last' => $last, 'next' => $next, 'result' => (string)($this->config['SCHED_RESULT'] ?? ''));
	}
	
	// Titles of the personal playlists on the Yandex landing (they are looked up by title)
	function specialNames() {
		return array('Плейлист дня', 'Дежавю', 'Премьера', 'Тайник');
	}
	
	function scheduleItems() {
		return array('playlists', 'own', 'special', 'wave', 'chart', 'account');
	}
	
	function scheduleSave($mode, $hours, $time, $what) {
		$this->getConfig();
		$this->config['SCHED_MODE'] = $mode;
		$this->config['SCHED_HOURS'] = (string)(int)$hours;
		$this->config['SCHED_TIME'] = $time;
		$this->config['SCHED_WHAT'] = implode(',', array_intersect((array)$what, $this->scheduleItems()));
		//Just switched on: the first loading comes by the schedule, not right after saving
		if(empty($this->config['SCHED_LAST'])) $this->config['SCHED_LAST'] = time();
		$this->saveConfig();
		$sched = $this->scheduleConfig();
		//The core calls the module every minute only while a schedule is on
		if($sched['mode'] == 'off') unsubscribeFromEvent($this->name, 'MINUTELY');
		else subscribeToEvent($this->name, 'MINUTELY');
		return $sched;
	}
	
	// Is the scheduled loading due now
	function scheduleDue($sched, $now) {
		if($sched['mode'] == 'hours') return $now - $sched['last'] >= $sched['hours'] * 3600 - 30;
		if($sched['mode'] == 'daily') {
			$at = strtotime(date('Y-m-d', $now).' '.$sched['time']);
			return $now >= $at && $sched['last'] < $at;
		}
		return false;
	}
	
	// Start the scheduled loading in the background; $force — now, whatever the schedule
	function scheduleStart($force = false) {
		$sched = $this->scheduleConfig();
		if(!$force && !$this->scheduleDue($sched, time())) return '';
		if(!$sched['what']) return '';
		$this->getConfig();
		$this->config['SCHED_LAST'] = time();
		$this->saveConfig();
		return $this->runTask('schedule', array(implode(',', $sched['what'])));
	}
	
	// Scheduled loading itself (background task): every account, one item after another
	function scheduleRun($what) {
		$what = array_intersect(explode(',', (string)$what), $this->scheduleItems());
		$started = time();
		$errors = 0;
		$users = SQLSelect("SELECT * FROM `yamusic_users` WHERE `TOKEN` != ''");
		DebMes('scheduled loading started: '.implode(',', $what).', accounts '.count($users), $this->name);
		foreach($users as $user) {
			$uid = $user['UID'];
			$steps = array();
			if(in_array('account', $what)) $steps[] = function() use ($user) { $this->refreshAccountStatus($user); };
			//The list of playlists, «Мне нравится» and the playlists that changed (only those loaded before)
			if(in_array('playlists', $what) || in_array('own', $what)) $steps[] = function() use ($user) { $this->loadUserPlaylist($user['TOKEN'], $user['UID']); };
			//Every own playlist, also never opened
			if(in_array('own', $what)) {
				$extraIn = "'".implode("','", array_map('dbSafe', $this->extraTypes()))."'";
				foreach(SQLSelect("SELECT `PLAYLISTID` FROM `yamusic_playlist` WHERE `OWNER` = '".dbSafe($uid)."' AND `VISIBILITY` NOT IN (".$extraIn.")") as $row) {
					$id = (string)$row['PLAYLISTID'];
					$steps[] = function() use ($user, $id) {
						$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($id)."' AND `OWNER` = '".dbSafe($user['UID'])."' LIMIT 1");
						if(empty($has['ID'])) $this->loadUserMusic($user['TOKEN'], $user['UID'], $id);
					};
				}
			}
			if(in_array('special', $what)) {
				foreach($this->specialNames() as $name) {
					$steps[] = function() use ($user, $name) { $this->checkSpecialPlaylist($user, $name); };
				}
			}
			if(in_array('wave', $what)) $steps[] = function() use ($user) { $this->loadUserMusic($user['TOKEN'], $user['UID'], 'wave'.$user['UID']); };
			if(in_array('chart', $what)) $steps[] = function() use ($user) { $this->loadUserMusic($user['TOKEN'], $user['UID'], 'chart'.$user['UID'], $user['UID']); };
			foreach($steps as $step) {
				try {
					$step();
				} catch(\Throwable $e) {
					$errors++;
					$this->logError('scheduled loading of '.$uid.': '.$e->getMessage());
				}
				$this->dataChanged();
			}
		}
		$this->getConfig();
		$this->config['SCHED_RESULT'] = $started.'|'.(time() - $started).'|'.$errors;
		$this->saveConfig();
		DebMes('scheduled loading done in '.(time() - $started).' s, errors '.$errors, $this->name);
	}
	
	function processSubscription($event, $details = '') {
		if($event == 'MINUTELY') $this->scheduleStart();
	}
	
	function streamPort() {
		$this->getConfig();
		$port = (int)($this->config['STREAM_PORT'] ?? 8099);
		return ($port >= 1024 && $port <= 65535) ? $port : 8099;
	}
	
	// What plays after the last track: stop, repeat (the same playlist), next (playlist)
	function afterPlaylistMode() {
		$this->getConfig();
		$v = (string)($this->config['AFTER_PLAYLIST'] ?? 'stop');
		return in_array($v, array('stop', 'repeat', 'next'), true) ? $v : 'stop';
	}
	
	// The next playlist of the owner (in list order, wrapping around) that has loaded tracks; the same one if none
	function nextPlaylistWithTracks($playlist, $owner) {
		$rows = SQLSelect("SELECT `PLAYLISTID` FROM `yamusic_playlist` WHERE `OWNER` = '".dbSafe($owner)."' ORDER BY `ID`");
		$ids = array();
		foreach($rows as $row) $ids[] = (string)$row['PLAYLISTID'];
		$pos = array_search((string)$playlist, $ids, true);
		$count = count($ids);
		for($i = 1; $i <= $count; $i++) {
			$candidate = $ids[(($pos === false ? -1 : $pos) + $i) % $count];
			if($candidate === (string)$playlist) continue;
			$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($candidate)."' AND `OWNER` = '".dbSafe($owner)."' LIMIT 1");
			if(!empty($has['ID'])) return $candidate;
		}
		return $playlist;
	}
	
	// Crossfade between tracks in seconds, 0 = off
	function crossfadeSeconds() {
		$this->getConfig();
		$v = $this->config['CROSSFADE'] ?? '5';
		return in_array((string)$v, array('0', '3', '5', '8', '12'), true) ? (int)$v : 5;
	}
	
	// Experimental features (track and playlist downloads), unlocked by taps on the version
	function experimentalOn() {
		$this->getConfig();
		return ($this->config['EXPERIMENTAL'] ?? '0') == '1';
	}
	
	function loadAllUser() {
		//Выгрузим из БД нужного юзера
		$selectUser = SQLSelect("SELECT * FROM `yamusic_users` ORDER BY `ID` DESC LIMIT 50");
		
		return $selectUser;
	}
	
	// The saved active account, or the first one in the list (then saved)
	function activeUser($users) {
		foreach($users as $value) {
			if($value['SELECTED'] == 1) return $value;
		}
		if(empty($users[0]['ID'])) return null;
		$this->changeActiveUser($users[0]['ID']);
		return $users[0];
	}
	
	function generateTrack($playlist, $owner, $songID = '', $count = 1, $shaffle = 0, $next = '', $prev = '', $sizeCover = '200x200', $noLink = false) {
		if(empty($playlist) || empty($owner)) die('Error!'); 
		
		$playlist = dbSafe($playlist);
		$owner = dbSafe($owner);
		$songID = dbSafe($songID);
		$next = ($next !== '' && $next !== null) ? (int)$next : '';
		$prev = ($prev !== '' && $prev !== null) ? (int)$prev : '';
		$shaffle = (int)$shaffle;
		$count = max(1, (int)$count);
		if(!preg_match('/^\d{1,4}x\d{1,4}$/', (string)$sizeCover)) $sizeCover = '200x200';
		$nextTrack = $prevTrack = $shaffleTrack = '';
		
		if($shaffle >= 2) $shaffle = 0; 
		if($count >= 11) $count = 10;
		
		if($shaffle == 1) {
			//Знаю что медленно, но так лень нормальный запрос писать...
			$shaffleTrack = 'ORDER BY rand()';
		}
		
		if($next != '' && $prev == '' && $shaffle == 0) {
			$nextTrack = "AND `ID` < '".$next."' ORDER BY `ID` DESC";
		} else if($prev != '' && $next == '' && $shaffle == 0) {
			$prevTrack = "AND `ID` > '".$prev."' ORDER BY `ID`";
		} else if($shaffle == 0) {
			$nextTrack = "ORDER BY `ID` DESC";
		}
		
		if($songID == '') {
			$selectMusic = SQLSelect("SELECT * FROM `yamusic_music` WHERE `PLAYLISTID` = '".$playlist."' AND `OWNER` = '".$owner."' ".$nextTrack." ".$prevTrack." ".$shaffleTrack." LIMIT ".$count);
		} else {
			$selectMusic = SQLSelect("SELECT * FROM `yamusic_music` WHERE `PLAYLISTID` = '".$playlist."' AND `OWNER` = '".$owner."' AND `SONGID` = '".$songID."' ".$nextTrack." ".$prevTrack);
		}
		
		//My Wave has no end: when its list is played, the station continues it
		if(empty($selectMusic) && $next !== '' && $songID == '' && strpos($playlist, 'wave') === 0) {
			if($this->continueWave($playlist, $owner, $next)) {
				$selectMusic = SQLSelect("SELECT * FROM `yamusic_music` WHERE `PLAYLISTID` = '".$playlist."' AND `OWNER` = '".$owner."' ORDER BY ".($shaffle == 1 ? 'rand()' : '`ID` DESC')." LIMIT ".$count);
			}
		}
		
		//End of the playlist: stop, start it again or go on with the next playlist (module setting);
		//not for My Wave: while it is being continued the player simply asks again
		if(empty($selectMusic) && $next !== '' && $songID == '' && strpos($playlist, 'wave') !== 0) {
			$after = $this->afterPlaylistMode();
			$target = null;
			if($after == 'repeat') $target = $playlist;
			if($after == 'next') $target = $this->nextPlaylistWithTracks($playlist, $owner);
			if($target !== null) {
				$selectMusic = SQLSelect("SELECT * FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($target)."' AND `OWNER` = '".$owner."' ORDER BY ".($shaffle == 1 ? 'rand()' : '`ID` DESC')." LIMIT ".$count);
			}
		}
		
		$selectMusic = array_reverse($selectMusic);
		
		//Выгрузим музыку пользователя
		//Заготовка для массива
		foreach($selectMusic as $key => $value) {
			//noLink: only what to show, the link is asked for when the track is really played
			$selectMusic[$key]['LINK'] = $noLink ? '' : $this->getDirectLink($value['SONGID'], $owner);
			$selectMusic[$key]['DURATION'] = $this->microTimeConvert($value['DURATION'], 'H:i:s');
			$selectMusic[$key]['COVER_SIZED'] = str_ireplace("200x200", $sizeCover, $value['COVER']);;
		}
		
		return $selectMusic;
	}
	
	function loadUserPlaylist($userToken, $userUID) {
		//Сбросим метки индивидуальных плейлистов: при открытии они проверятся заново
		$this->getConfig();
		foreach($this->specialNames() as $specialName) {
			$this->config['PLAYLIST_'.$specialName.'_OWNER_'.$userUID] = '';
		}
		$this->saveConfig();
		
		//Загрузка плейлистов юзера
		require_once(DIR_MODULES.$this->name.'/client.php');
		$loadPlaylistClient = new Client($userToken);
		$loadPlaylist = $loadPlaylistClient->usersPlaylistsList();
		if(!is_array($loadPlaylist)) {
			//API error: keep the list that is already shown
			$this->logError('playlist list of '.$userUID.' did not load');
			return;
		}
		
		//Titles first, in place: the page keeps showing the old list while this runs
		$changed = array();
		$seen = array();
		foreach($loadPlaylist as $value) {
			if(!isset($value->kind)) continue;
			//Генерим обложку
			if(!empty($value->cover->dir)) {
				$coverLoad = 'https://avatars.yandex.net'.$value->cover->dir.'200x200';
			} else {
				$coverLoad = '/img/modules/yamusic.png';
			}
			$kind = (string)$value->kind;
			$seen[] = $kind;
			$created = date('d.m.Y H:i:s', strtotime($value->modified ?? 'now'));
			$old = $this->savePlaylistRow($userUID, $kind, $value->title ?? '', $value->visibility ?? '', $created, $value->durationMs ?? '', $coverLoad);
			if($old !== null && $old !== $created) $changed[] = $kind;
		}
		
		//Own playlists that are gone from the account
		$extraIn = "'".implode("','", array_map('dbSafe', $this->extraTypes()))."'";
		$keep = array_merge($seen, array('-1'.$userUID));
		$gone = SQLSelect("SELECT `PLAYLISTID` FROM `yamusic_playlist` WHERE `OWNER` = '".dbSafe($userUID)."' AND `VISIBILITY` NOT IN (".$extraIn.") AND `PLAYLISTID` NOT IN ('".implode("','", array_map('dbSafe', $keep))."')");
		$this->dropPlaylists($userUID, $gone);

		//Создадим плейлист МНЕ НРАВИТСЯ и специальные плейлисты и закостылим их ибо нельзя уже переделывать БД, забыл 1 колонку добавить =( Плак =(
		$selectIfDouble = SQLSelectOne("SELECT * FROM `yamusic_playlist` WHERE `PLAYLISTID` = '-1".dbSafe($userUID)."' AND `OWNER` = '".dbSafe($userUID)."' ORDER BY `ID` DESC LIMIT 1");
		if(($selectIfDouble['PLAYLISTID'] ?? '') != '-1'.$userUID) {
			SQLExec("INSERT INTO `yamusic_playlist` (`OWNER`,`PLAYLISTID`,`TITLE`,`VISIBILITY`,`CREATED`,`DURATION`,`COVER`) VALUES ('".dbSafe($userUID)."','-1".dbSafe($userUID)."','Мне нравится','private','".dbSafe(date('d.m.Y H:i:s', time()))."','','".self::LIKED_COVER."');");
		}
		$this->dataChanged();
		
		$this->loadExtraPlaylists($loadPlaylistClient, $userUID);
		$this->dataChanged();
		
		//Then, in the background task too: fresh tracks for lists that were loaded and have changed
		$changed[] = '-1'.$userUID;
		foreach($changed as $playlistID) {
			$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($playlistID)."' AND `OWNER` = '".dbSafe($userUID)."' LIMIT 1");
			if(empty($has['ID'])) continue;
			try {
				$this->loadUserMusic($userToken, $userUID, $playlistID);
				$this->dataChanged();
			} catch(\Throwable $e) {
				$this->logError('tracks of '.$playlistID.' did not load: '.$e->getMessage());
			}
		}
	}
	
	// Track for a terminal (pl.php, play.php). Its m3u is a snapshot: the list may have changed
	// since (My Wave continued, playlist refreshed), so a track that is gone from the list is
	// still played by its Yandex id
	function trackForPlay($playlistID, $owner, $songID) {
		$array = $this->generateTrack($playlistID, $owner, $songID);
		if(!empty($array[0]['LINK'])) return $array;
		if(!preg_match('/^\d+(:\d+)?$/', (string)$songID)) return $array;
		$user = SQLSelectOne("SELECT `UID` FROM `yamusic_users` WHERE `UID` = '".dbSafe($owner)."'");
		if(empty($user['UID'])) return $array;
		$known = SQLSelectOne("SELECT * FROM `yamusic_music` WHERE `SONGID` = '".dbSafe($songID)."' AND `OWNER` = '".dbSafe($owner)."' LIMIT 1");
		return array(array(
			'SONGID' => $songID,
			'NAMESONG' => $known['NAMESONG'] ?? '',
			'ARTISTS' => $known['ARTISTS'] ?? '',
			'LINK' => $this->getDirectLink($songID, $owner),
		));
	}
	
	// New tracks of My Wave after the last one played; several requests at the end of the list
	// (the next track, its preload, the name shown in advance) do it once, the others do not wait
	function continueWave($playlist, $owner, $lastRowId) {
		if(!is_dir($this->cacheDir())) @mkdir($this->cacheDir(), 0777, true);
		$lock = @fopen($this->cacheDir().'wave_'.$this->safeId($owner).'.lock', 'c+');
		if(!$lock) return false;
		//Another request is continuing it right now: answer at once instead of holding a PHP process
		if(!flock($lock, LOCK_EX | LOCK_NB)) {
			fclose($lock);
			return false;
		}
		$done = false;
		$stamp = (int)stream_get_contents($lock);
		if($stamp > time() - 60) {
			//Just continued by another request
			$done = true;
		} else {
			$user = SQLSelectOne("SELECT `TOKEN` FROM `yamusic_users` WHERE `UID` = '".dbSafe($owner)."'");
			$last = SQLSelectOne("SELECT `SONGID` FROM `yamusic_music` WHERE `ID` = '".(int)$lastRowId."'");
			if(empty($last['SONGID'])) $last = SQLSelectOne("SELECT `SONGID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($playlist)."' AND `OWNER` = '".dbSafe($owner)."' ORDER BY `ID` LIMIT 1");
			if(!empty($user['TOKEN'])) {
				try {
					$this->loadUserMusic($user['TOKEN'], $owner, $playlist, false, !empty($last['SONGID']) ? explode(':', $last['SONGID'])[0] : null);
					$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($playlist)."' AND `OWNER` = '".dbSafe($owner)."' LIMIT 1");
					$done = !empty($has['ID']);
				} catch(\Throwable $e) {
					$this->logError('My Wave did not continue: '.$e->getMessage());
				}
			}
			if($done) {
				ftruncate($lock, 0);
				rewind($lock);
				fwrite($lock, (string)time());
				$this->dataChanged();
			}
		}
		flock($lock, LOCK_UN);
		fclose($lock);
		return $done;
	}
	
	// Insert or update a playlist row; returns its previous CREATED, or null when it is new
	function savePlaylistRow($owner, $playlistID, $title, $type, $created, $duration, $cover) {
		$row = SQLSelectOne("SELECT `ID`, `CREATED` FROM `yamusic_playlist` WHERE `PLAYLISTID` = '".dbSafe($playlistID)."' AND `OWNER` = '".dbSafe($owner)."' ORDER BY `ID` DESC LIMIT 1");
		$title = mb_substr((string)$title, 0, 250);
		if(empty($row['ID'])) {
			SQLExec("INSERT INTO `yamusic_playlist` (`OWNER`,`PLAYLISTID`,`TITLE`,`VISIBILITY`,`CREATED`,`DURATION`,`COVER`) VALUES ('".dbSafe($owner)."','".dbSafe($playlistID)."','".dbSafe($title)."','".dbSafe($type)."','".dbSafe($created)."','".dbSafe($duration)."','".dbSafe($cover)."');");
			return null;
		}
		SQLExec("UPDATE `yamusic_playlist` SET `TITLE` = '".dbSafe($title)."', `VISIBILITY` = '".dbSafe($type)."', `CREATED` = '".dbSafe($created)."', `DURATION` = '".dbSafe($duration)."', `COVER` = '".dbSafe($cover)."' WHERE `ID` = '".(int)$row['ID']."'");
		return (string)$row['CREATED'];
	}
	
	// Remove playlist rows and their tracks; $rows are records with PLAYLISTID
	function dropPlaylists($owner, $rows) {
		foreach((array)$rows as $row) {
			$id = dbSafe($row['PLAYLISTID'] ?? '');
			if($id === '') continue;
			SQLExec("DELETE FROM `yamusic_music` WHERE `PLAYLISTID` = '".$id."' AND `OWNER` = '".dbSafe($owner)."'");
			SQLExec("DELETE FROM `yamusic_playlist` WHERE `PLAYLISTID` = '".$id."' AND `OWNER` = '".dbSafe($owner)."'");
		}
	}
	
	// Counter of stored data: an open page reloads only if it changed while a task ran
	function dataVersionFile() {
		return $this->cacheDir().'data_version.txt';
	}
	
	function dataVersion() {
		return (int)@file_get_contents($this->dataVersionFile());
	}
	
	function dataChanged() {
		if(!is_dir($this->cacheDir())) @mkdir($this->cacheDir(), 0777, true);
		@file_put_contents($this->dataVersionFile(), (string)($this->dataVersion() + 1), LOCK_EX);
	}
	
	// Groups stored in VISIBILITY; their ids: wave<uid>, pl<owner>_<kind>, alb<albumId>
	function extraTypes() {
		return array('wave', 'personal', 'year', 'editorial', 'album');
	}
	
	function coverUrl($item) {
		if(!empty($item->cover->uri)) return 'https://'.str_replace('%%', '200x200', $item->cover->uri);
		if(!empty($item->cover->dir)) return 'https://avatars.yandex.net'.$item->cover->dir.'200x200';
		if(!empty($item->coverUri)) return 'https://'.str_replace('%%', '200x200', $item->coverUri);
		if(!empty($item->ogImage)) return 'https://'.str_replace('%%', '200x200', $item->ogImage);
		return '/img/modules/yamusic.png';
	}
	
	function addPlaylistRow($owner, $playlistID, $title, $type, $created, $duration, $cover) {
		$exists = SQLSelectOne("SELECT `ID` FROM `yamusic_playlist` WHERE `PLAYLISTID` = '".dbSafe($playlistID)."' AND `OWNER` = '".dbSafe($owner)."' LIMIT 1");
		if(!empty($exists['ID'])) return;
		SQLExec("INSERT INTO `yamusic_playlist` (`OWNER`,`PLAYLISTID`,`TITLE`,`VISIBILITY`,`CREATED`,`DURATION`,`COVER`) VALUES ('".dbSafe($owner)."','".dbSafe($playlistID)."','".dbSafe(mb_substr((string)$title, 0, 250))."','".dbSafe($type)."','".dbSafe($created)."','".dbSafe($duration)."','".dbSafe($cover)."');");
	}
	
	// Year-in-review playlists are recognised by title: this or last year, or "итог"
	function isYearPlaylist($title) {
		$years = date('Y').'|'.(date('Y') - 1);
		return (bool)preg_match('/(^|\D)('.$years.')(\D|$)|итог/iu', (string)$title);
	}
	
	function addPlaylistObject($owner, $pl, $type) {
		$uid = $pl->owner->uid ?? ($pl->uid ?? '');
		$kind = $pl->kind ?? '';
		if($uid === '' || $kind === '') return '';
		if($this->isYearPlaylist($pl->title ?? '')) $type = 'year';
		$created = !empty($pl->modified) ? date('d.m.Y H:i:s', strtotime($pl->modified)) : '';
		$id = 'pl'.$this->safeId($uid).'_'.$this->safeId($kind);
		$old = $this->savePlaylistRow($owner, $id, $pl->title ?? '', $type, $created, $pl->durationMs ?? '', $this->coverUrl($pl));
		//Changed since its tracks were stored: they load again when it is opened
		if($old !== null && $old !== $created) SQLExec("DELETE FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($id)."' AND `OWNER` = '".dbSafe($owner)."'");
		return $id;
	}
	
	function loadExtraPlaylists($client, $userUID) {
		//My Wave: tracks are fetched when it is opened
		$this->addPlaylistRow($userUID, 'wave'.$userUID, yamusicT('WAVE'), 'wave', '', '', '/templates/yamusic/img/wave.svg');
		
		$seen = array();
		$complete = true;
		
		//Personal playlists ("Made for you") and landing playlists that are a year in review
		try {
			$landing = $client->landing('personalplaylists,playlists');
			foreach(($landing->blocks ?? array()) as $block) {
				$isPersonal = (($block->type ?? '') == 'personal-playlists');
				foreach(($block->entities ?? array()) as $entity) {
					$pl = (($entity->type ?? '') == 'personal-playlist') ? ($entity->data->data ?? null) : ($entity->data ?? null);
					if(empty($pl->kind)) continue;
					if($isPersonal) {
						$seen[] = $this->addPlaylistObject($userUID, $pl, 'personal');
						$this->rememberSpecial($userUID, $pl);
					} else if($this->isYearPlaylist($pl->title ?? '')) {
						$seen[] = $this->addPlaylistObject($userUID, $pl, 'year');
					}
				}
			}
			if(empty($landing->blocks)) $complete = false;
		} catch(\Throwable $e) {
			$complete = false;
			DebMes('Personal playlists: '.$e->getMessage(), 'yamusic');
		}
		
		//New editorial playlists
		try {
			$list = $client->landingList('new-playlists');
			$ids = array();
			foreach(array_slice((array)($list->newPlaylists ?? array()), 0, 30) as $item) {
				if(!empty($item->uid) && !empty($item->kind)) $ids[] = $item->uid.':'.$item->kind;
			}
			if($ids) {
				foreach((array)$client->playlistsByIds($ids) as $pl) $seen[] = $this->addPlaylistObject($userUID, $pl, 'editorial');
			} else {
				$complete = false;
			}
		} catch(\Throwable $e) {
			$complete = false;
			DebMes('New playlists: '.$e->getMessage(), 'yamusic');
		}
		
		//Liked albums
		try {
			$likes = $client->likedAlbums();
			if(!is_array($likes)) $complete = false;
			foreach(array_slice((array)$likes, 0, 100) as $like) {
				$album = $like->album ?? null;
				if(empty($album->id)) continue;
				$artist = $album->artists[0]->name ?? '';
				$title = ($artist !== '' ? $artist.' - ' : '').($album->title ?? '');
				$seen[] = 'alb'.(int)$album->id;
				$this->savePlaylistRow($userUID, 'alb'.(int)$album->id, $title, 'album', (string)($album->year ?? ''), '', $this->coverUrl($album));
			}
		} catch(\Throwable $e) {
			$complete = false;
			DebMes('Liked albums: '.$e->getMessage(), 'yamusic');
		}
		
		//Gone from Yandex: removed only when every list above answered, a failed request keeps them
		if($complete) {
			$seen = array_filter($seen, 'strlen');
			$gone = SQLSelect("SELECT `PLAYLISTID` FROM `yamusic_playlist` WHERE `OWNER` = '".dbSafe($userUID)."' AND `VISIBILITY` IN ('personal','year','editorial','album')".($seen ? " AND `PLAYLISTID` NOT IN ('".implode("','", array_map('dbSafe', $seen))."')" : ''));
			$this->dropPlaylists($userUID, $gone);
		}
	}
	
	// Where today's special playlist ("Плейлист дня", ...) is, to open it without asking Yandex first
	function rememberSpecial($userUID, $pl) {
		if(empty($pl->title) || empty($pl->kind)) return;
		if(!is_dir($this->cacheDir())) @mkdir($this->cacheDir(), 0777, true);
		$file = $this->cacheDir().'special_'.$this->safeId($userUID).'.json';
		$all = json_decode((string)@file_get_contents($file), true);
		if(!is_array($all)) $all = array();
		$all[(string)$pl->title] = array('kind' => (string)$pl->kind, 'owner' => (string)($pl->owner->uid ?? ''), 'modified' => (string)($pl->modified ?? ''), 'time' => time());
		@file_put_contents($file, json_encode($all, JSON_UNESCAPED_UNICODE), LOCK_EX);
	}
	
	function knownSpecial($userUID, $name) {
		$all = json_decode((string)@file_get_contents($this->cacheDir().'special_'.$this->safeId($userUID).'.json'), true);
		return (is_array($all) && !empty($all[$name]['kind'])) ? $all[$name] : null;
	}
	
	// Account status for the page: cached, a stale copy is shown while a task refreshes it
	function accountStatusCached($user) {
		$file = $this->cacheDir().'account_'.$this->safeId($user['UID']).'.json';
		$cached = is_file($file) ? json_decode((string)@file_get_contents($file)) : null;
		if($cached && filemtime($file) > time() - 6 * 3600) return $cached;
		if($cached) {
			$this->runTask('account', array($user['UID']));
			return $cached;
		}
		return $this->refreshAccountStatus($user);
	}
	
	function refreshAccountStatus($user) {
		$status = $this->subscriptionUserInfo($user['TOKEN']);
		if(is_object($status) && isset($status->plus)) {
			if(!is_dir($this->cacheDir())) @mkdir($this->cacheDir(), 0777, true);
			@file_put_contents($this->cacheDir().'account_'.$this->safeId($user['UID']).'.json', json_encode($status), LOCK_EX);
		}
		return $status;
	}
	
	function subscriptionUserInfo($userToken) {
		//Загрузка МУЗЫКИ юзера из плейлиста
		require_once(DIR_MODULES.$this->name.'/client.php');
		$newDOM = new Client($userToken);
		
		return $newDOM->accountStatus();
	}
	
	function likeAction($userToken, $action, $songID, $owner) {
		require_once(DIR_MODULES.$this->name.'/client.php');
		$newDOM = new Client($userToken);
		$songID = preg_replace('/[^A-Za-z0-9:_\-]/', '', (string)$songID);
		$owner = $this->safeId($owner);
		
		//Ставим лайк или дизлайк
		if($action == 'add') {
			$newDOM->usersLikesTracksAdd($songID);
			
			//Копируем в БД трек
			$getCover = $newDOM->tracks($songID);
			$cover = mb_strlen($getCover[0]->coverUri)-2;
			$cover = substr($getCover[0]->coverUri, 0, $cover);
			
			$selectSum = SQLSelectOne("SELECT COUNT(*) FROM `yamusic_music` WHERE `SONGID` = '".$songID."' AND `PLAYLISTID` = '-1".$owner."'");
			
			if($selectSum['COUNT(*)'] == 0) {
				SQLExec("INSERT INTO `yamusic_music` (`SONGID`,`PLAYLISTID`,`OWNER`,`NAMESONG`,`ARTISTS`,`COVER`,`DURATION`,`ADDTIME`) VALUES ('".dbSafe($songID)."','-1".dbSafe($owner)."','".dbSafe($owner)."','".dbSafe($getCover[0]->title)."','".dbSafe($getCover[0]->artists[0]->name)."','https://".dbSafe($cover)."200x200','".dbSafe($getCover[0]->durationMs)."','".time()."');");
			}
			
			return 'like';
		} else {
			$newDOM->usersLikesTracksRemove($songID);
			
			SQLExec("DELETE FROM `yamusic_music` WHERE `SONGID` = '".$songID."' AND `PLAYLISTID` = '-1".$owner."' AND `OWNER` = '".$owner."' LIMIT 1");
			
			return 'dislike';
		}
		//Формируем новый плейлист
		$this->generatePlaylistM3U('-1'.$owner, $owner);
	}
	
	function fetchTracksInfo($client, $ids) {
		$map = array();
		foreach(array_chunk(array_values(array_unique($ids)), 100) as $chunk) {
			$result = $client->tracks(implode(',', $chunk));
			if(!is_array($result)) continue;
			foreach($result as $track) {
				if(!empty($track->id)) $map[(string)$track->id] = $track;
			}
		}
		return $map;
	}
	
	function insertTrack($track, $idTrack, $playlistID, $owner) {
		$cover = 'https://'.substr($track->coverUri, 0, mb_strlen($track->coverUri) - 2).'200x200';
		SQLExec("INSERT INTO `yamusic_music` (`SONGID`,`PLAYLISTID`,`OWNER`,`NAMESONG`,`ARTISTS`,`COVER`,`DURATION`,`ADDTIME`) VALUES ('".dbSafe($idTrack)."','".dbSafe($playlistID)."','".dbSafe($owner)."','".dbSafe($track->title)."','".dbSafe($track->artists[0]->name ?? '')."','".dbSafe($cover)."','".dbSafe($track->durationMs)."','".time()."');");
	}
	
	function loadUserMusic($userToken, $userUID, $playlistID, $newOwner = false, $waveFrom = null) {
		//Загрузка МУЗЫКИ юзера из плейлиста
		require_once(DIR_MODULES.$this->name.'/client.php');
		$newDOM = new Client($userToken);
		$dbOwner = ($newOwner != false) ? $newOwner : $userUID;
		
		//Загрузка треков для плейлиста МНЕ НРАВИТСЯ
		if($playlistID == '-1'.$userUID) {
			$likesTrack = $newDOM->getLikesTracks();
			//API error: keep the stored list
			if(!isset($likesTrack->tracks)) {
				$this->logError('liked tracks of '.$userUID.' did not load');
				return;
			}
			$items = array_reverse($likesTrack->tracks ?? array());
			$ids = array();
			foreach($items as $value) $ids[] = explode(':', (string)$value->id)[0];
			$info = $this->fetchTracksInfo($newDOM, $ids);
			
			SQLExec("DELETE FROM `yamusic_music` WHERE `OWNER` = '".dbSafe($userUID)."' AND `PLAYLISTID` = '".dbSafe($playlistID)."'");
			foreach($items as $value) {
				$idTrack = $value->id;
				$track = $info[explode(':', (string)$idTrack)[0]] ?? null;
				//Если нет инфы о треке - пропускае, он удален
				if(empty($track->durationMs) || empty($track->coverUri)) continue;
				$this->insertTrack($track, $idTrack, $playlistID, $userUID);
			}
		} else if($playlistID == 'chart'.$newOwner) {
			$chart = json_decode(json_encode($this->chartLoad($userToken)), true);
			
			SQLExec("DELETE FROM `yamusic_music` WHERE `OWNER` = '".dbSafe($dbOwner)."' AND `PLAYLISTID` = '".dbSafe($playlistID)."'");
			
			foreach(array_reverse($chart["TRACKS"] ?? array()) as $value) {
				$idTrack = $value["id"];
				//Если нет инфы о треке - пропускае, он удален
				if(empty($value["track"]["durationMs"])) continue;
				
				$cover = 'https://'.str_ireplace("%%", '200x200', $value["track"]["coverUri"]);
				
				SQLExec("INSERT INTO `yamusic_music` (`SONGID`,`PLAYLISTID`,`OWNER`,`NAMESONG`,`ARTISTS`,`COVER`,`DURATION`,`ADDTIME`) VALUES ('".dbSafe($idTrack)."','".dbSafe($playlistID)."','".dbSafe($dbOwner)."','".dbSafe($value["track"]["title"])."','".dbSafe($value["track"]["artists"][0]["name"])."','".dbSafe($cover)."','".dbSafe($value["track"]["durationMs"])."','".time()."');");
			}
		} else if($playlistID == 'wave'.$dbOwner) {
			//My Wave: the station gives about 5 tracks per request, each request continues after
			//the last track; $waveFrom continues an ended list instead of starting over
			$tracks = array();
			$queue = $waveFrom;
			$empty = 0;
			for($i = 0; $i < 15 && count($tracks) < 60 && $empty < 2; $i++) {
				$batch = $newDOM->rotorStationTracks('user:onyourwave', $queue);
				$added = 0;
				foreach(($batch->sequence ?? array()) as $item) {
					$track = $item->track ?? null;
					if(empty($track->id) || empty($track->durationMs) || empty($track->coverUri)) continue;
					//The track the list continues from was already played
					if($waveFrom !== null && (string)$track->id === (string)$waveFrom) continue;
					$albumId = $track->albums[0]->id ?? '';
					$idTrack = $track->id.($albumId !== '' ? ':'.$albumId : '');
					if(isset($tracks[$idTrack])) continue;
					$tracks[$idTrack] = $track;
					$queue = $track->id;
					$added++;
				}
				$empty = $added ? 0 : $empty + 1;
			}
			if($tracks) {
				SQLExec("DELETE FROM `yamusic_music` WHERE `OWNER` = '".dbSafe($dbOwner)."' AND `PLAYLISTID` = '".dbSafe($playlistID)."'");
				foreach(array_reverse($tracks, true) as $idTrack => $track) $this->insertTrack($track, $idTrack, $playlistID, $dbOwner);
				$this->addPlaylistRow($dbOwner, $playlistID, yamusicT('WAVE'), 'wave', '', '', '/templates/yamusic/img/wave.svg');
				SQLExec("UPDATE `yamusic_playlist` SET `CREATED` = '".dbSafe(date('d.m.Y H:i:s'))."' WHERE `PLAYLISTID` = '".dbSafe($playlistID)."' AND `OWNER` = '".dbSafe($dbOwner)."'");
			}
		} else if(preg_match('/^alb(\d+)$/', $playlistID, $m)) {
			$album = $newDOM->albumWithTracks($m[1]);
			$items = array();
			foreach(($album->volumes ?? array()) as $volume) {
				foreach((array)$volume as $track) $items[] = $track;
			}
			SQLExec("DELETE FROM `yamusic_music` WHERE `OWNER` = '".dbSafe($dbOwner)."' AND `PLAYLISTID` = '".dbSafe($playlistID)."'");
			foreach(array_reverse($items) as $track) {
				if(empty($track->id) || empty($track->durationMs)) continue;
				if(empty($track->coverUri)) $track->coverUri = $album->coverUri ?? '';
				$this->insertTrack($track, $track->id.':'.$m[1], $playlistID, $dbOwner);
			}
		} else {
			//pl<owner>_<kind> is someone else's playlist (personal, editorial, year in review)
			$playlistKind = $playlistID;
			$playlistUser = $userUID;
			if(preg_match('/^pl(\d+)_(\d+)$/', $playlistID, $m)) {
				$playlistUser = $m[1];
				$playlistKind = $m[2];
			}
			$loadUserMusic = $newDOM->usersPlaylists($playlistKind, $playlistUser);
			//API error: keep the stored list
			if(!isset($loadUserMusic->result[0]->tracks)) {
				$this->logError('tracks of playlist '.$playlistID.' did not load');
				return;
			}
			$items = array_reverse($loadUserMusic->result[0]->tracks ?? array());
			$ids = array();
			foreach($items as $value) $ids[] = explode(':', (string)$value->id)[0];
			$info = $this->fetchTracksInfo($newDOM, $ids);
			
			SQLExec("DELETE FROM `yamusic_music` WHERE `OWNER` = '".dbSafe($dbOwner)."' AND `PLAYLISTID` = '".dbSafe($playlistID)."'");
			foreach($items as $value) {
				$idTrack = $value->id;
				$track = $info[explode(':', (string)$idTrack)[0]] ?? null;
				//Если нет инфы о треке - пропускае, он удален
				if(empty($track->durationMs)) continue;
				$this->insertTrack($track, $idTrack, $playlistID, $dbOwner);
			}
		}
		//Генерим плейлисты
		$this->generatePlaylistM3U($playlistID, $dbOwner);
	}
	
	function taskLockFile($key) {
		return $this->cacheDir().'task_'.$key.'.lock';
	}
	
	function taskLockState($lock) {
		if(!is_file($lock)) return 'none';
		$age = time() - filemtime($lock);
		$content = (string)@file_get_contents($lock);
		if(strpos($content, 'queued') === 0 && $age > 30) return 'failed';
		if($age > 1800) return 'stale';
		return 'running';
	}
	
	function markBackgroundFailed() {
		$this->getConfig();
		$this->config['BACKGROUND_FAILED'] = time();
		$this->saveConfig();
	}
	
	// Diagnostics (experimental mode): php-cgi workers, running module requests, recent timings, lighttpd settings
	function diagnostics() {
		$out = array('time' => time());
		
		$out['php'] = array(
			'version' => PHP_VERSION,
			'sapi' => PHP_SAPI,
			'PHP_FCGI_CHILDREN' => (string)getenv('PHP_FCGI_CHILDREN'),
			'PHP_FCGI_MAX_REQUESTS' => (string)getenv('PHP_FCGI_MAX_REQUESTS'),
			'max_execution_time' => (string)ini_get('max_execution_time'),
			'memory_limit' => (string)ini_get('memory_limit'),
			'opcache' => (function_exists('opcache_get_status') && @opcache_get_status(false)) ? 'on' : 'off',
			'pid' => getmypid(),
		);
		
		//PHP processes from /proc (Linux, Android): php-cgi or php-fpm; pid, parent, memory, age
		$procs = array();
		$fpmMasterConf = '';
		$uptime = (float)@file_get_contents('/proc/uptime');
		$tick = 100;
		foreach((array)@glob('/proc/[0-9]*', GLOB_ONLYDIR) as $dir) {
			$cmd = (string)@file_get_contents($dir.'/cmdline');
			$title = (string)strtok($cmd, "\0");
			//Only the kind of PHP that serves this request
			$family = (PHP_SAPI == 'fpm-fcgi') ? strpos($title, 'php-fpm') !== false : strpos(basename($title), 'php-cgi') !== false;
			if($cmd === '' || !$family) continue;
			$pid = (int)basename($dir);
			$stat = (string)@file_get_contents($dir.'/stat');
			$fields = explode(' ', (string)substr($stat, (int)strrpos($stat, ')') + 2));
			$status = (string)@file_get_contents($dir.'/status');
			$rss = preg_match('/VmRSS:\s+(\d+)/', $status, $m) ? (int)$m[1] : 0;
			$age = ($uptime > 0 && isset($fields[19])) ? (int)round($uptime - $fields[19] / $tick) : null;
			//php-fpm names its processes "php-fpm: master process (conf)" and "php-fpm: pool www"
			$pool = preg_match('/php-fpm:\s*pool\s+(\S+)/', $title, $m) ? $m[1] : '';
			if(preg_match('/php-fpm:\s*master process\s*\(([^)]+)\)/', $title, $m)) $fpmMasterConf = $m[1];
			$procs[$pid] = array('pid' => $pid, 'ppid' => (int)($fields[1] ?? 0), 'state' => (string)($fields[0] ?? ''), 'rss_kb' => $rss, 'age' => $age, 'pool' => $pool, 'fpm_master' => strpos($title, 'master process') !== false);
		}
		foreach($procs as $pid => $p) $procs[$pid]['master'] = $p['fpm_master'] || (!isset($procs[$p['ppid']]) && count($procs) > 1 && $p['pool'] === '');
		
		//Module requests running now; files of ended or killed processes are dropped
		$active = array();
		$now = microtime(true);
		$byPid = array();
		foreach((array)@glob($this->cacheDir().'active/*.json') as $file) {
			$r = json_decode((string)@file_get_contents($file), true);
			if(!is_array($r)) continue;
			$alive = is_dir('/proc') ? is_dir('/proc/'.(int)$r['pid']) : true;
			if(!$alive || $now - $r['start'] > 3600) {
				@unlink($file);
				continue;
			}
			$r['seconds'] = round($now - $r['start'], 1);
			$active[] = $r;
		}
		usort($active, function($a, $b) { return $b['start'] <=> $a['start']; });
		//A worker runs one request at a time: an older file of the same pid is left over
		foreach($active as $i => $r) {
			if(isset($byPid[$r['pid']])) {
				unset($active[$i]);
				continue;
			}
			$byPid[$r['pid']] = $r;
		}
		$active = array_values($active);
		foreach($procs as $pid => $p) $procs[$pid]['busy'] = isset($byPid[$pid]) ? $byPid[$pid]['script'].($byPid[$pid]['action'] !== '' ? ' '.$byPid[$pid]['action'] : '') : '';
		$out['workers'] = array_values($procs);
		$out['active'] = $active;
		
		//Last 15 minutes per script: count, average, maximum, slow ones (over 10 s), errors
		$stats = array();
		$since = time() - 900;
		$lines = @file($this->cacheDir().'requests.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array();
		foreach(array_slice($lines, -5000) as $line) {
			$f = explode("\t", $line);
			if(count($f) < 5 || (int)$f[0] < $since) continue;
			$key = $f[1].($f[2] !== '' ? ' '.$f[2] : '');
			if(!isset($stats[$key])) $stats[$key] = array('name' => $key, 'count' => 0, 'sum' => 0, 'max' => 0, 'slow' => 0, 'errors' => 0);
			$ms = (int)$f[3];
			$stats[$key]['count']++;
			$stats[$key]['sum'] += $ms;
			$stats[$key]['max'] = max($stats[$key]['max'], $ms);
			if($ms > 10000) $stats[$key]['slow']++;
			if((int)$f[4] >= 400) $stats[$key]['errors']++;
		}
		foreach($stats as $k => $v) {
			$stats[$k]['avg'] = $v['count'] ? (int)round($v['sum'] / $v['count']) : 0;
			unset($stats[$k]['sum']);
		}
		usort($stats, function($a, $b) { return $b['max'] <=> $a['max']; });
		$out['recent'] = $stats;
		
		//Web server: the settings that decide how long a PHP process is held by one response
		$software = (string)($_SERVER['SERVER_SOFTWARE'] ?? '');
		$prefix = getenv('PREFIX') ?: '/data/data/com.termux/files/usr';
		$candidates = array();
		$pattern = '';
		if($software === '' || stripos($software, 'lighttpd') !== false) {
			foreach(array($prefix.'/etc/lighttpd', '/etc/lighttpd', '/usr/local/etc/lighttpd') as $base) {
				$candidates[] = $base.'/lighttpd.conf';
				foreach((array)@glob($base.'/conf-enabled/*.conf') as $f) $candidates[] = $f;
			}
			$pattern = '/stream-response-body|stream-request-body|max-procs|max-connections|max-worker|PHP_FCGI|fastcgi\.server|"socket"|"host"|"port"|"bin-path"|status-url|statistics-url|max-load-per-proc/i';
		}
		if(stripos($software, 'nginx') !== false) {
			foreach(array($prefix.'/etc/nginx', '/etc/nginx', '/usr/local/etc/nginx') as $base) {
				$candidates[] = $base.'/nginx.conf';
				foreach(array('/sites-enabled/*', '/conf.d/*.conf') as $mask) foreach((array)@glob($base.$mask) as $f) $candidates[] = $f;
			}
			$pattern = '/fastcgi_buffering|fastcgi_pass|fastcgi_read_timeout|fastcgi_buffers|fastcgi_max_temp_file_size|worker_processes|worker_connections|proxy_buffering/i';
		}
		if(stripos($software, 'apache') !== false) {
			foreach(array('/etc/apache2/mods-enabled/*.conf', '/etc/apache2/conf-enabled/*.conf', '/etc/apache2/sites-enabled/*', '/etc/httpd/conf/httpd.conf') as $mask) foreach((array)@glob($mask) as $f) $candidates[] = $f;
			$pattern = '/MaxRequestWorkers|ServerLimit|ThreadsPerChild|StartServers|proxy:fcgi|ProxyPassMatch|ProxyTimeout|flushpackets/i';
		}
		$server = array('software' => $software, 'files' => array(), 'unbuffered' => '', 'statistics' => array());
		$statisticsUrl = '';
		foreach(array_unique($candidates) as $file) {
			if(!@is_file($file) || !@is_readable($file)) continue;
			$lines = array();
			foreach(preg_split('/\r?\n/', (string)@file_get_contents($file)) as $line) {
				$t = trim($line);
				if($t === '' || $t[0] === '#' || !preg_match($pattern, $t)) continue;
				$lines[] = $t;
				if(preg_match('/server\.stream-response-body\s*=\s*([1-9])/', $t)) $server['unbuffered'] = $t;
				if(preg_match('/fastcgi_buffering\s+off/i', $t)) $server['unbuffered'] = $t;
				if(preg_match('/flushpackets\s*=\s*on/i', $t)) $server['unbuffered'] = $t;
				if(preg_match('/status\.statistics-url\s*=\s*"([^"]+)"/', $t, $m)) $statisticsUrl = $m[1];
			}
			if($lines) $server['files'][$file] = $lines;
		}
		//Counters of the FastCGI backends, when lighttpd publishes them
		if($statisticsUrl !== '') {
			$ctx = stream_context_create(array('http' => array('timeout' => 2)));
			$raw = (string)@file_get_contents($this->internalBase().$statisticsUrl, false, $ctx);
			foreach(preg_split('/\r?\n/', $raw) as $line) {
				//Older lighttpd names the keys fastcgi.*, newer gw.*
				if(preg_match('/^((?:fastcgi|gw)\.(?:active-requests|requests|backend\..*\.(?:load|connected|died|disabled|overloaded)))\s*:\s*(\d+)/', trim($line), $m)) $server['statistics'][$m[1]] = (int)$m[2];
			}
		}
		$out['server'] = $server;
		
		//PHP-FPM: pool limits and, when the pool publishes it, its status page
		$fpm = array('file' => '', 'settings' => array(), 'status' => array());
		if(PHP_SAPI == 'fpm-fcgi') {
			$poolFiles = array();
			if($fpmMasterConf !== '') foreach((array)@glob(dirname($fpmMasterConf).'/pool.d/*.conf') as $f) $poolFiles[] = $f;
			if(!$poolFiles) foreach((array)@glob('/etc/php/'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'/fpm/pool.d/*.conf') as $f) $poolFiles[] = $f;
			if(!$poolFiles) foreach((array)@glob($prefix.'/etc/php-fpm.d/*.conf') as $f) $poolFiles[] = $f;
			foreach($poolFiles as $file) {
				$settings = array();
				foreach(preg_split('/\r?\n/', (string)@file_get_contents($file)) as $line) {
					if(preg_match('/^\s*(pm(?:\.[a-z_]+)?|request_terminate_timeout|request_slowlog_timeout|slowlog|listen)\s*=\s*(.+?)\s*$/', $line, $m)) $settings[$m[1]] = $m[2];
				}
				if($settings) {
					$fpm['file'] = $file;
					$fpm['settings'] = $settings;
					break;
				}
			}
			if(!empty($fpm['settings']['pm.status_path'])) {
				$ctx = stream_context_create(array('http' => array('timeout' => 2)));
				$st = json_decode((string)@file_get_contents($this->internalBase().$fpm['settings']['pm.status_path'].'?json', false, $ctx), true);
				if(is_array($st)) {
					foreach(array('pool', 'process manager', 'active processes', 'idle processes', 'total processes', 'max active processes', 'max children reached', 'slow requests', 'listen queue', 'max listen queue', 'accepted conn') as $k) {
						if(isset($st[$k])) $fpm['status'][$k] = $st[$k];
					}
				}
			}
			
			//Error log of FPM: how often the pool ran out of processes
			$logFile = '';
			if($fpmMasterConf !== '' && preg_match('/^\s*error_log\s*=\s*(\S+)/m', (string)@file_get_contents($fpmMasterConf), $m)) {
				$logFile = $m[1][0] === '/' ? $m[1] : '/var/'.$m[1];
			}
			if($logFile === '' || !@file_exists($logFile)) {
				foreach(array('/var/log/php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'-fpm.log', '/var/log/php-fpm.log', '/var/log/php-fpm/error.log', $prefix.'/var/log/php-fpm.log') as $f) {
					if(@file_exists($f)) {
						$logFile = $f;
						break;
					}
				}
			}
			$fpm['log'] = array('file' => $logFile, 'readable' => $logFile !== '' && @is_readable($logFile), 'max_children' => 0, 'max_children_last' => '', 'busy' => 0, 'busy_last' => '', 'kb' => 0);
			if($fpm['log']['readable']) {
				$text = $this->tailFile($logFile, 1048576);
				$fpm['log']['kb'] = (int)round(strlen($text) / 1024);
				foreach(preg_split('/\r?\n/', $text) as $line) {
					$time = preg_match('/^\[([^\]]+)\]/', $line, $m) ? $m[1] : '';
					if(stripos($line, 'max_children') !== false) {
						$fpm['log']['max_children']++;
						$fpm['log']['max_children_last'] = $time;
					} else if(stripos($line, 'seems busy') !== false) {
						$fpm['log']['busy']++;
						$fpm['log']['busy_last'] = $time;
					}
				}
			}
			
			//Slow requests log: which script waited, and where
			$slowFile = (string)($fpm['settings']['slowlog'] ?? '');
			if($slowFile !== '' && $slowFile[0] !== '/') $slowFile = '/var/'.$slowFile;
			$fpm['slowlog'] = array('file' => $slowFile, 'enabled' => $slowFile !== '' && !empty($fpm['settings']['request_slowlog_timeout']) && (int)$fpm['settings']['request_slowlog_timeout'] > 0, 'readable' => $slowFile !== '' && @is_readable($slowFile), 'entries' => array());
			if($fpm['slowlog']['readable']) {
				$text = $this->tailFile($slowFile, 262144);
				//Entries start with "[date]  [pool www] pid N", then script_filename and the call stack
				$blocks = preg_split('/\n(?=\[\d{2}-\w{3}-\d{4} [\d:]+\]\s+\[pool )/', "\n".$text);
				foreach(array_slice(array_filter(array_map('trim', $blocks)), -10) as $block) {
					$lines = preg_split('/\r?\n/', $block);
					if(!preg_match('/^\[([^\]]+)\]\s+\[pool ([^\]]+)\]\s+pid\s+(\d+)/', $lines[0], $m)) continue;
					$script = '';
					$stack = array();
					foreach(array_slice($lines, 1) as $l) {
						if(preg_match('/^script_filename\s*=\s*(.+)$/', $l, $sm)) {
							$script = $sm[1];
						} else if(count($stack) < 4 && preg_match('/^\[0x[0-9a-f]+\]\s+(.+)$/i', $l, $sm)) {
							$stack[] = $sm[1];
						}
					}
					$fpm['slowlog']['entries'][] = array('time' => $m[1], 'pool' => $m[2], 'pid' => (int)$m[3], 'script' => $script, 'stack' => $stack);
				}
				$fpm['slowlog']['entries'] = array_reverse($fpm['slowlog']['entries']);
			}
		}
		$out['fpm'] = $fpm;
		
		$this->getConfig();
		$out['tasks'] = array(
			'running' => $this->isTaskRunning() ? 1 : 0,
			'background' => $this->backgroundAvailable() ? 1 : 0,
		);
		
		//Hints from the numbers above
		$warn = array();
		$children = count(array_filter($procs, function($p) { return empty($p['master']); }));
		$busy = count($byPid);
		if($server['unbuffered'] !== '') $warn[] = 'STREAM';
		if(!empty($fpm['status']['max children reached'])) $warn[] = 'MAX_CHILDREN';
		//Since FPM started, requests had to queue for a free process
		if(!empty($fpm['status']['max listen queue'])) $warn[] = 'QUEUE';
		if(!empty($fpm['log']['max_children'])) $warn[] = 'MAX_CHILDREN_LOG';
		if($children > 0 && $busy >= $children) $warn[] = 'ALL_BUSY';
		foreach($active as $r) {
			//A radio stream runs for hours by design
			if($r['seconds'] > 30 && $r['script'] !== 'stream.php') {
				$warn[] = 'LONG';
				break;
			}
		}
		if(getenv('PHP_FCGI_CHILDREN') === false || (int)getenv('PHP_FCGI_CHILDREN') < 2) {
			if(PHP_SAPI == 'cgi-fcgi') $warn[] = 'ONE_WORKER';
		}
		$out['warnings'] = $warn;
		require_once(DIR_MODULES.$this->name.'/stream_core.php');
		$out['streams'] = YmStream::active();
		//Radio streams through the web server leave almost no PHP processes for pages
		$web = count(array_filter($out['streams'], function($s) { return ($s['mode'] ?? '') === 'web'; }));
		if($web > 0 && $children > 0 && $web >= $children - 1) $out['warnings'][] = 'RADIO_BUSY';
		return $out;
	}
	
	// Changes whenever a module script changes: browsers then load the new file, not a cached one
	function assetVersion() {
		$v = 0;
		foreach((array)glob(ROOT.'templates/'.$this->name.'/js/*.js') as $f) $v = max($v, (int)@filemtime($f));
		return $v;
	}
	
	// Last bytes of a file, from the start of a line
	function tailFile($file, $bytes) {
		$fh = @fopen($file, 'rb');
		if(!$fh) return '';
		$size = (int)@filesize($file);
		if($size > $bytes) fseek($fh, $size - $bytes);
		$text = (string)stream_get_contents($fh);
		fclose($fh);
		if($size > $bytes) $text = (string)substr($text, (int)strpos($text, "\n") + 1);
		return $text;
	}
	
	function backgroundAvailable() {
		$this->getConfig();
		if(time() - (int)($this->config['BACKGROUND_FAILED'] ?? 0) < 86400) return false;
		return function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))));
	}
	
	function isTaskRunning() {
		$running = false;
		foreach((array)glob($this->cacheDir().'task_*.lock') as $lock) {
			if(!$lock) continue;
			$state = $this->taskLockState($lock);
			if($state == 'running') {
				$running = true;
				continue;
			}
			if($state == 'failed') $this->markBackgroundFailed();
			@unlink($lock);
		}
		return $running;
	}
	
	function runTask($task, $args) {
		if(!is_dir($this->cacheDir())) mkdir($this->cacheDir(), 0777, true);
		$key = md5($task.'|'.implode('|', $args));
		$lock = $this->taskLockFile($key);
		$state = $this->taskLockState($lock);
		if($state == 'running') return 'running';
		if($state == 'failed') $this->markBackgroundFailed();
		@unlink($lock);
		
		if($this->backgroundAvailable()) {
			file_put_contents($lock, 'queued '.time());
			$php = defined('PATH_TO_PHP') ? PATH_TO_PHP : 'php';
			$cmd = $php.' '.escapeshellarg(ROOT.'modules/'.$this->name.'/worker.php').' '.escapeshellarg($key).' '.escapeshellarg($_SERVER['SERVER_ADDR'] ?? '').' '.escapeshellarg($_SERVER['SERVER_PORT'] ?? '').' '.escapeshellarg($task);
			foreach($args as $arg) $cmd .= ' '.escapeshellarg((string)$arg);
			exec($cmd.' > /dev/null 2>&1 &');
			return 'started';
		}
		
		$this->runTaskNow($task, $args);
		return 'done';
	}
	
	function runTaskNow($task, $args) {
		if($task == 'schedule') {
			$this->scheduleRun($args[0] ?? '');
			return;
		}
		$user = $this->loadUserInfo($args[0] ?? '', 1);
		if(empty($user['TOKEN'])) return;
		
		if($task == 'playlists') {
			$this->loadUserPlaylist($user['TOKEN'], $user['UID']);
		} else if($task == 'account') {
			$this->refreshAccountStatus($user);
		} else if($task == 'special') {
			$this->checkSpecialPlaylist($user, $args[1] ?? '', !empty($args[2]));
		} else if($task == 'music') {
			$this->loadUserMusic($user['TOKEN'], $args[1], $args[2], ($args[3] ?? '') != '' ? $args[3] : false);
			if(($args[4] ?? '') != '') {
				$this->getConfig();
				$this->config['PLAYLIST_'.$args[4].'_OWNER_'.$user['UID']] = $args[5] ?? '';
				$this->saveConfig();
			}
			$this->dataChanged();
		}
	}
	
	function getDirectLink($songID, $owner) {
		//Direct links live about a minute: reuse one for repeated range requests
		$cacheFile = $this->cacheDir().'link_'.md5($songID.'|'.$owner).'.txt';
		if(is_file($cacheFile) && filemtime($cacheFile) > time() - 45) {
			$cached = trim((string)@file_get_contents($cacheFile));
			if($cached != '') return $cached;
		}
		if(mt_rand(1, 50) == 1) {
			foreach((array)glob($this->cacheDir().'link_*.txt') as $old) {
				if($old && filemtime($old) < time() - 3600) @unlink($old);
			}
		}
		$link = $this->getDirectLinkFresh($songID, $owner);
		if($link != '') {
			if(!is_dir($this->cacheDir())) @mkdir($this->cacheDir(), 0777, true);
			@file_put_contents($cacheFile, $link);
		}
		return $link;
	}
	
	function getDirectLinkFresh($songID, $owner) {
		//Получим токен владельца трека
		$userToken = SQLSelectOne("SELECT `TOKEN` FROM `yamusic_users` WHERE `UID` = '".dbSafe($owner)."'");
		if(empty($userToken['TOKEN'])) {
			$this->logError('no token for owner '.$owner.', track '.$songID);
			return '';
		}
		
		//Функция выдача ссылок для json.php
		require_once(DIR_MODULES.$this->name.'/client.php');
		try {
			$newDOM = new Client($userToken['TOKEN']);
			$info = $newDOM->tracksDownloadInfo($songID, true);
		} catch(Throwable $e) {
			$this->logError('download info for track '.$songID.' failed: '.$e->getMessage());
			return '';
		}
		
		//On an API error the client returns the error instead of a list
		$link = (is_array($info) && isset($info[0]) && is_object($info[0])) ? (string)($info[0]->directLink ?? '') : '';
		if($link == '') {
			$reason = is_array($info) ? (count($info) ? 'no direct link' : 'no mp3 variant') : (is_object($info) ? trim(($info->name ?? '').' '.($info->message ?? '')) : (string)$info);
			$this->logError('no link for track '.$songID.' (owner '.$owner.'): '.($reason != '' ? $reason : 'empty API answer'));
		}
		
		return $link;
	}
	
	// Module errors go to the system debug log named after the module: cms/debmes/<date>/yamusic.log
	function logError($message) {
		if(function_exists('DebMes')) DebMes($message, $this->name);
	}
	
	//выгружаем чарт
	function chartLoad($userToken, $type = 'russia') {
		//Запрашиваем чарт
		require_once(DIR_MODULES.$this->name.'/client.php');
		$newDOM = new Client($userToken);
		
		$chart = $newDOM->chart()->chart;

		$chartTracks['TRACKS'] = $chart->tracks;
		$chartTracks['YAOWNER'] = $chart->uid;
		$chartTracks['PLAYLISTID'] = $chart->kind;
		
		return $chartTracks;
		
	}
	
	function safeId($value) {
		return preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$value);
	}
	
	function serverHost() {
		$addr = $_SERVER['SERVER_ADDR'] ?? '';
		$port = (int)($_SERVER['SERVER_PORT'] ?? 80);
		if($addr == '' && defined('BASE_URL')) {
			$addr = (string)parse_url(BASE_URL, PHP_URL_HOST);
			$port = (int)(parse_url(BASE_URL, PHP_URL_PORT) ?: 80);
		}
		if(strpos($addr, ':') !== false) $addr = '['.$addr.']';
		return ($port && $port != 80) ? $addr.':'.$port : $addr;
	}
	
	function internalBase() {
		return 'http://'.$this->serverHost();
	}
	
	function requestBase() {
		$host = '';
		$candidates = array();
		if(!empty($_SERVER['HTTP_X_FORWARDED_HOST'])) $candidates[] = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
		if(!empty($_SERVER['HTTP_HOST'])) $candidates[] = trim($_SERVER['HTTP_HOST']);
		foreach($candidates as $candidate) {
			if(preg_match('/^([A-Za-z0-9.\-]+|\[[0-9A-Fa-f:.]+\])(:\d{1,5})?$/', $candidate)) {
				$host = $candidate;
				break;
			}
		}
		if($host == '') return $this->internalBase();
		
		$scheme = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0]));
		if($scheme != 'https' && $scheme != 'http') {
			$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') ? 'https' : 'http';
		}
		return $scheme.'://'.$host;
	}
	
	function normalizeBaseUrl($url) {
		$url = rtrim(trim((string)$url), '/');
		if(!preg_match('/^https?:\/\/([A-Za-z0-9.\-]+|\[[0-9A-Fa-f:.]+\])(:\d{1,5})?$/', $url)) return '';
		return $url;
	}
	
	function externalBase() {
		$this->getConfig();
		$url = $this->normalizeBaseUrl($this->config['EXTERNAL_URL'] ?? '');
		return ($url != '') ? $url : $this->requestBase();
	}
	
	function trackFileName($artists, $title, $songID = '') {
		$name = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', trim((string)$artists).' - '.trim((string)$title));
		$name = trim(preg_replace('/\s+/u', ' ', $name), " .-");
		if($name == '') $name = 'track_'.preg_replace('/[^0-9]/', '', (string)$songID);
		return $name.'.mp3';
	}
	
	function cacheDir() {
		return ROOT.'cms/cached/'.$this->name.'/';
	}
	
	function cacheUrl() {
		return ROOTHTML.'cms/cached/'.$this->name.'/';
	}
	
	function buildPlaylistM3U($playlistID, $owner, $base, $external = false) {
		$playlistID = $this->safeId($playlistID);
		$owner = $this->safeId($owner);
		
		//Для тех, кто ставит пароли
		if(defined('EXT_ACCESS_USERNAME') && defined('EXT_ACCESS_PASSWORD')) {
			$loginString = rawurlencode(EXT_ACCESS_USERNAME).':'.rawurlencode(EXT_ACCESS_PASSWORD).'@';
		} else {
			$loginString = '';
		}
		if($loginString != '') {
			$pos = strpos($base, '://') + 3;
			$base = substr($base, 0, $pos).$loginString.substr($base, $pos);
		}
		
		$selectMusic = SQLSelect("SELECT * FROM `yamusic_music` WHERE `PLAYLISTID` = '".$playlistID."' AND `OWNER` = '".$owner."' ORDER BY `ID` DESC");
		
		$string = "#EXTM3U\n";
		foreach($selectMusic as $value) {
			$title = str_replace(array("\r", "\n"), ' ', $value['ARTISTS'].' - '.$value['NAMESONG']);
			$string .= '#EXTINF:0, '.$title."\n";
			$string .= $base.'/modules/yamusic/pl.php?playlistID='.$playlistID.'&owner='.$owner.'&songID='.rawurlencode($value['SONGID'])."\n";
		}
		
		//My Wave without an end on terminals: the last entry is the next part of the wave (setting)
		if($selectMusic && strpos($playlistID, 'wave') === 0 && $this->waveM3uContinue()) {
			$last = end($selectMusic);
			$ext = $external ? '&ext=1' : '';
			$string .= '#EXTINF:-1, '.yamusicT('WAVE')."\n";
			$string .= $base.'/modules/yamusic/m3u.php?playlist='.$playlistID.'&owner='.$owner.'&continue='.rawurlencode($last['SONGID']).$ext."\n";
		}
		
		return $string;
	}
	
	function generatePlaylistM3U($playlistID, $owner) {
		$playlistID = $this->safeId($playlistID);
		$owner = $this->safeId($owner);
		if(!$playlistID || !$owner) return;
		
		if(!is_dir($this->cacheDir())) {
			mkdir($this->cacheDir(), 0777, true);
		}
		
		$string = $this->buildPlaylistM3U($playlistID, $owner, $this->internalBase());
		
		$openPL = @fopen($this->cacheDir()."pl_".$playlistID."_".$owner.".m3u", 'w');
		if($openPL === false) return yamusicT('NO_WRITE');
		fwrite($openPL, $string);
		fclose($openPL);
		
		return '';
	}
	
	function microTimeConvert($ms, $format) {
		((int) $ms != '') ? $ms = date($format, mktime(0, 0, $ms/1000)) : $ms = 0;
		return $ms;
	}
	
	// Remove an account from the module with its playlists, tracks, markers and cached m3u files
	function deleteUser($id) {
		$user = SQLSelectOne("SELECT `ID`, `UID` FROM `yamusic_users` WHERE `ID` = '".(int)$id."'");
		if(empty($user['ID'])) return false;
		$uid = (string)$user['UID'];
		
		if($uid !== '') {
			SQLExec("DELETE FROM `yamusic_music` WHERE `OWNER` = '".dbSafe($uid)."'");
			SQLExec("DELETE FROM `yamusic_playlist` WHERE `OWNER` = '".dbSafe($uid)."'");
			
			$this->getConfig();
			foreach(array_keys($this->config) as $key) {
				if(preg_match('/^PLAYLIST_.*_OWNER_'.preg_quote($uid, '/').'$/u', $key)) unset($this->config[$key]);
			}
			$this->saveConfig();
			
			$safeUid = $this->safeId($uid);
			if($safeUid !== '') {
				foreach((array)glob($this->cacheDir().'pl_*_'.$safeUid.'.m3u') as $file) {
					if($file) @unlink($file);
				}
			}
		}
		SQLExec("DELETE FROM `yamusic_users` WHERE `ID` = '".(int)$user['ID']."'");
		
		//Keep one account active
		$selected = SQLSelectOne("SELECT `ID` FROM `yamusic_users` WHERE `SELECTED` = '1' LIMIT 1");
		if(empty($selected['ID'])) {
			$next = SQLSelectOne("SELECT `ID` FROM `yamusic_users` ORDER BY `ID` DESC LIMIT 1");
			if(!empty($next['ID'])) $this->changeActiveUser($next['ID']);
		}
		return true;
	}
	
	function changeActiveUser($setUserID) {
		$exists = SQLSelectOne("SELECT `ID` FROM `yamusic_users` WHERE `ID` = '".(int)$setUserID."'");
		if(empty($exists['ID'])) return;
		SQLExec("UPDATE `yamusic_users` SET `SELECTED` = '0'");
		SQLExec("UPDATE `yamusic_users` SET `SELECTED` = '1' WHERE `ID` = '".dbSafe($setUserID)."'");
		
		return;
	}
	
	function setAudioVolume($chanel, $value) {
		$this->getConfig();
		
		$this->config['VOLUME_'.$chanel] = $value;
		$this->saveConfig();
		
		return;
	}
		
	function loadUserSpecialPlaylist($userToken, $userUID, $playListName, $reload = false) {
		//Known place of the playlist: the page opens at once, Yandex is asked in the background
		$known = $this->knownSpecial($userUID, $playListName);
		$this->getConfig();
		$loadedModify = $this->config['PLAYLIST_'.$playListName.'_OWNER_'.$userUID] ?? '';
		$stale = !$known || ($known['time'] ?? 0) < time() - 1800;
		$noTracks = true;
		if($known) {
			$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($known['kind'])."' AND `OWNER` = '".dbSafe($userUID)."' LIMIT 1");
			$noTracks = empty($has['ID']);
		}
		$needCheck = ($reload == true || $stale || $noTracks || $loadedModify != ($known['modified'] ?? ''));
		if($needCheck) $this->runTask('special', array($userUID, $playListName, $reload ? 1 : ''));
		
		//Формируем массив на выдачу
		return array(
			'playlistName' => $playListName,
			'playlistID' => $known['kind'] ?? '',
			'playlistModify' => $known['modified'] ?? '',
			'playlistOwnerNew' => $userUID,
			'playlistOwnerOld' => $known['owner'] ?? '',
			'noneNeedReload' => $needCheck ? 0 : 1,
		);
	}
	
	// Background: find the special playlist on the landing and load its tracks if it changed
	function checkSpecialPlaylist($user, $playListName, $force = false) {
		require_once(DIR_MODULES.$this->name.'/client.php');
		$newDOM = new Client($user['TOKEN']);
		$landing = $newDOM->landing('personalplaylists');
		$found = null;
		//Яндекс меняет массив сместами, поэтому придется циклом найти нужное
		foreach(($landing->blocks[0]->entities ?? array()) as $value) {
			$pl = $value->data->data ?? null;
			if(($pl->title ?? '') == $playListName) {
				$found = $pl;
				break;
			}
		}
		if(!$found || empty($found->kind)) {
			$this->logError('special playlist '.$playListName.' is not on the landing');
			return;
		}
		$this->rememberSpecial($user['UID'], $found);
		
		$this->getConfig();
		$loadedModify = $this->config['PLAYLIST_'.$playListName.'_OWNER_'.$user['UID']] ?? '';
		$has = SQLSelectOne("SELECT `ID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".dbSafe($found->kind)."' AND `OWNER` = '".dbSafe($user['UID'])."' LIMIT 1");
		if(!$force && !empty($has['ID']) && $loadedModify == ($found->modified ?? '')) return;
		
		$this->loadUserMusic($user['TOKEN'], $found->owner->uid ?? $user['UID'], $found->kind, $user['UID']);
		$this->getConfig();
		$this->config['PLAYLIST_'.$playListName.'_OWNER_'.$user['UID']] = $found->modified ?? '';
		$this->saveConfig();
		$this->dataChanged();
	}
	
	function selectMusicInDB ($playlistID, $owner, $playListName) {
		$selectMusic = SQLSelect("SELECT * FROM `yamusic_music` WHERE `PLAYLISTID` = '".$playlistID."' AND `OWNER` = '".$owner."' ORDER BY `ID` DESC");
		
		//Выгрузим музыку пользователя
		$countMusicList = 0;	
		$countShowMusicList = SQLSelectOne("SELECT COUNT(`ID`) FROM `yamusic_music` WHERE `PLAYLISTID` = '".$playlistID."' AND `OWNER` = '".$owner."'");
		
		//Liked tracks in one query, not one per track
		$liked = array();
		if($playlistID != '-1'.$owner && $selectMusic) {
			foreach(SQLSelect("SELECT `SONGID` FROM `yamusic_music` WHERE `PLAYLISTID` = '-1".dbSafe($owner)."' AND `OWNER` = '".dbSafe($owner)."'") as $row) $liked[$row['SONGID']] = 1;
		}
		foreach($selectMusic as $key => $value) {
			$selectMusic[$key]['DURATION'] = $this->microTimeConvert($value['DURATION'], 'i:s');
			if($playlistID == '-1'.$owner || isset($liked[$value['SONGID']])) {
				$selectMusic[$key]['ISLIKE'] = 1;
			}
			$selectMusic[$key]['FILENAME'] = htmlspecialchars($this->trackFileName($value['ARTISTS'], $value['NAMESONG'], $value['SONGID']), ENT_QUOTES, 'UTF-8');
			$countMusicList++;
		}
		
		//В выдачу
		$arrayReq['PLAYLIST_MUSICLIST'] = $selectMusic;
		$arrayReq['PLAYLIST_CURRENT'] = $playlistID;
		$arrayReq['PLAYLIST_CURRENT_NAME'] = $playListName;
		$arrayReq['TOTAL_PLAYLIST_TRACKS'] = $countShowMusicList['COUNT(`ID`)'];
		$arrayReq['TOTAL_PLAYLIST_SHOWTRACKS'] = $countMusicList;
		
		return $arrayReq;
	}
	
	function saveUserByToken($token) {
		require_once(DIR_MODULES.$this->name.'/client.php');
		$yamusicBase = new Client($token);
		$accountStatus = $yamusicBase->accountStatus();
		$accountInfo = $accountStatus->account ?? null;
		
		if(empty($accountInfo->uid)) return 'invalid';
		if(empty($accountStatus->plus->hasPlus)) return 'noplus';
		
		$uid = dbSafe($accountInfo->uid);
		$exists = SQLSelectOne("SELECT `ID` FROM `yamusic_users` WHERE `UID` = '".$uid."' LIMIT 1");
		SQLExec("UPDATE `yamusic_users` SET `SELECTED` = '0'");
		
		if(!empty($exists['ID'])) {
			SQLExec("UPDATE `yamusic_users` SET `TOKEN` = '".dbSafe($token)."', `SELECTED` = '1' WHERE `ID` = '".(int)$exists['ID']."'");
		} else {
			SQLExec("INSERT INTO `yamusic_users` (`USERNAME`,`TOKEN`,`SELECTED`,`FULLNAME`,`REGDATE`,`STATUS`,`UID`,`ADDTIME`) VALUES ('".dbSafe($accountInfo->login ?? '')."','".dbSafe($token)."','1','".dbSafe($accountInfo->fullName ?? '')."','".dbSafe(date('d.m.Y H:i:s', strtotime($accountInfo->registeredAt ?? 'now')))."','".dbSafe($accountInfo->serviceAvailable ?? '')."','".$uid."','".time()."');");
		}
		
		return 'ok';
	}
	
	function deviceAuthStart() {
		require_once(DIR_MODULES.$this->name.'/client.php');
		$client = new Client();
		$deviceId = 'majordomo-'.substr(md5(ROOT), 0, 16);
		$response = $client->deviceCode($deviceId, 'MajorDoMo');
		
		if(empty($response->device_code) || empty($response->user_code)) {
			return array('error' => $response->error ?? 'request_failed');
		}
		
		$this->getConfig();
		$this->config['DEVICE_AUTH_CODE'] = $response->device_code;
		$this->config['DEVICE_AUTH_EXPIRES'] = time() + (int)($response->expires_in ?? 300);
		$this->saveConfig();
		
		return array(
			'user_code' => $response->user_code,
			'verification_url' => $response->verification_url ?? 'https://oauth.yandex.ru/device',
			'interval' => max(2, (int)($response->interval ?? 5)),
			'expires_in' => (int)($response->expires_in ?? 300),
		);
	}
	
	function deviceAuthPoll() {
		$this->getConfig();
		$deviceCode = $this->config['DEVICE_AUTH_CODE'] ?? '';
		if($deviceCode == '' || time() > (int)($this->config['DEVICE_AUTH_EXPIRES'] ?? 0)) return 'expired';
		
		require_once(DIR_MODULES.$this->name.'/client.php');
		$client = new Client();
		$response = $client->deviceToken($deviceCode);
		
		if(!empty($response->access_token)) {
			$result = $this->saveUserByToken($response->access_token);
		} else if(($response->error ?? '') == 'authorization_pending') {
			return 'pending';
		} else {
			$result = $response->error ?? 'request_failed';
		}
		
		$this->config['DEVICE_AUTH_CODE'] = '';
		$this->config['DEVICE_AUTH_EXPIRES'] = 0;
		$this->saveConfig();
		return $result;
	}
	
	function admin(&$out) {
		$this->getConfig();
		
		if($this->mode == 'auth') {
			global $tokenYandex;
			$token = trim(strip_tags((string)$tokenYandex));
			
			if($token != '') {
				$result = $this->saveUserByToken($token);
				if($result == 'ok') {
					$this->redirect("?");
				} else if($result == 'noplus') {
					$out['ERRORSUBSCRIBE'] = 1;
				} else {
					$out['ERRORAUTH'] = 1;
				}
			}
		}
		
		//Выгрузим всех юзеров
		$loadAllUsers = $this->loadAllUser();
		if($loadAllUsers) {
			//Найдем основного юзера
			$mainUser = $this->activeUser($loadAllUsers)['ID'];
			foreach($loadAllUsers as $key => $value) {
				$loadAllUsers[$key]['IS_ACTIVE'] = ($value['ID'] == $mainUser) ? 1 : 0;
			}
			$out['ALLUSERLIST'] = $loadAllUsers;
			//Выгрузим инфо о основном юзере
			$loadUserInfo = $this->loadUserInfo($mainUser);
			$loadUserInfoSub = $this->accountStatusCached($loadUserInfo);
			
			//echo '<pre>';
			//var_dump($this->subscriptionUserInfo($loadUserInfo['TOKEN'])->subscription->autoRenewable[0]->expires);
			//var_dump($this->subscriptionUserInfo($loadUserInfo['TOKEN']));
			//die();
			
			//Отдаем в выдачу
			$out['ACCOUNT_UID'] = $loadUserInfo['UID'];
			$out['ACCOUNT_ID'] = $loadUserInfo['ID'];
			$out['ACCOUNT_LOGIN'] = $loadUserInfo['USERNAME'];
			$out['ACCOUNT_NAME'] = $loadUserInfo['FULLNAME'];
			
			if($loadUserInfoSub->plus->hasPlus == true) { 
				$out['ACCOUNT_AVAIL'] = '<span style="color: green">'.htmlspecialchars(yamusicT('SUB_ACTIVE')).'</span>';
			} else {
				SQLExec("DELETE FROM `yamusic_music` WHERE `ID` = '".$loadUserInfo['ID']."'");
				SQLExec("UPDATE `yamusic_users` SET `SELECTED` = '1' LIMIT 1");
				$out['ACCOUNT_AVAIL'] = '<span style="color: red">'.htmlspecialchars(yamusicT('SUB_INACTIVE')).'</span>';
			}
			
			
			(!empty($loadUserInfo['REGDATE'])) ? $out['ACCOUNT_REGDATE'] = $loadUserInfo['REGDATE'] : $out['ACCOUNT_REGDATE'] = $loadUserInfoSub->permissions->until;
			(!empty($loadUserInfoSub->subscription->autoRenewable[0]->expires)) ? $out['ACCOUNT_SUB_END_DATE'] = date('d.m.Y H:i:s', strtotime($loadUserInfoSub->subscription->autoRenewable[0]->expires)) : $out['ACCOUNT_SUB_END_DATE'] = date('d.m.Y H:i:s', strtotime($loadUserInfoSub->subscription->nonAutoRenewable->end));
			(!empty($loadUserInfoSub->subscription->autoRenewable[0]->product->price->amount)) ? $out['ACCOUNT_SUB_HOWPAY'] = $loadUserInfoSub->subscription->autoRenewable[0]->product->price->amount : $out['ACCOUNT_SUB_HOWPAY'] = '';
			(!empty($loadUserInfoSub->subscription->autoRenewable[0]->product->price->currency)) ? $out['ACCOUNT_SUB_HOWPAY_CURR'] = $loadUserInfoSub->subscription->autoRenewable[0]->product->price->currency : $out['ACCOUNT_SUB_HOWPAY_CURR'] = '';

			//Метка, что юзер есть в БД
			$out['ISUSER'] = 1;
			
			//Выгрузим из БД плейлисты
			$extraIn = "'".implode("','", $this->extraTypes())."'";
			$selectPlaylist = SQLSelect("SELECT * FROM `yamusic_playlist` WHERE `OWNER` = '".$loadUserInfo['UID']."' AND `VISIBILITY` NOT IN (".$extraIn.") ORDER BY `PLAYLISTID` LIMIT 50");
			foreach(array('personal' => 'PLAYLIST_PERSONAL', 'year' => 'PLAYLIST_YEAR', 'editorial' => 'PLAYLIST_EDITORIAL', 'album' => 'PLAYLIST_ALBUMS') as $type => $outKey) {
				$rows = SQLSelect("SELECT * FROM `yamusic_playlist` WHERE `OWNER` = '".$loadUserInfo['UID']."' AND `VISIBILITY` = '".$type."' ORDER BY `ID` LIMIT 100");
				foreach($rows as $key => $value) $rows[$key]['DURATION'] = $value['DURATION'] !== '' ? $this->microTimeConvert($value['DURATION'], 'H:i:s') : '';
				if($rows) $out[$outKey] = $rows;
			}
			
			if($selectPlaylist[0]['PLAYLISTID']) {
				//В выдачу
				$out['PLAYLIST'] = $selectPlaylist;
				//Выгрузим плейлисты пользователя
				$countPlaylist = 0;		
				foreach($selectPlaylist as $key => $value) {
					$out['PLAYLIST'][$key]['DURATION'] = $this->microTimeConvert($value['DURATION'], 'H:i:s');
					//Счетчик
					$countPlaylist++;
				}
				
				$out['TOTAL_PLAYLIST'] = $countPlaylist;				
			} else {
				//Плейлистов в БД нет, загружаем
				$this->runTask('playlists', array($loadUserInfo['UID']));
			}
			
			//ЗАпрос на обновление плейлистов
			if($this->mode == 'reloadplaylist') {
				$this->runTask('playlists', array($loadUserInfo['UID']));
			}
			
			if(empty($this->mode)) $this->playlistID = '-1'.$loadUserInfo['UID'];
				
			if($this->mode == 'playlistOnDay') {
				($this->view_mode == 'reload') ? $needReload = true : $needReload = false;
				$loadDataInPlaylist = $this->loadUserSpecialPlaylist($loadUserInfo['TOKEN'], $loadUserInfo['UID'], 'Плейлист дня', $needReload);
				$loadMusic = $this->selectMusicInDB($loadDataInPlaylist['playlistID'], $loadDataInPlaylist['playlistOwnerNew'], $loadDataInPlaylist['playlistName']);
				
				$out['PLAYLIST_MUSICLIST'] = $loadMusic['PLAYLIST_MUSICLIST'];
				$out['PLAYLIST_CURRENT'] = $loadMusic['PLAYLIST_CURRENT'];
				$out['PLAYLIST_CURRENT_NAME'] = $loadMusic['PLAYLIST_CURRENT_NAME'];
				$out['PLAYLIST_CURRENT_SYSTEMNAME'] = $this->mode;
				$out['TOTAL_PLAYLIST_TRACKS'] = $loadMusic['TOTAL_PLAYLIST_TRACKS'];
				$out['TOTAL_PLAYLIST_SHOWTRACKS'] = $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'];	
				(!$loadMusic['TOTAL_PLAYLIST_TRACKS']) ? $out['TOTAL_PLAYLIST_NEEDLOAD'] = 1 : $out['TOTAL_PLAYLIST_NEEDLOAD'] = 0;
			} else if($this->mode == 'playlistDejavu') {
				($this->view_mode == 'reload') ? $needReload = true : $needReload = false;
				$loadDataInPlaylist = $this->loadUserSpecialPlaylist($loadUserInfo['TOKEN'], $loadUserInfo['UID'], 'Дежавю', $needReload);
				$loadMusic = $this->selectMusicInDB($loadDataInPlaylist['playlistID'], $loadDataInPlaylist['playlistOwnerNew'], $loadDataInPlaylist['playlistName']);
				
				$out['PLAYLIST_MUSICLIST'] = $loadMusic['PLAYLIST_MUSICLIST'];
				$out['PLAYLIST_CURRENT'] = $loadMusic['PLAYLIST_CURRENT'];
				$out['PLAYLIST_CURRENT_NAME'] = $loadMusic['PLAYLIST_CURRENT_NAME'];
				$out['PLAYLIST_CURRENT_SYSTEMNAME'] = $this->mode;
				$out['TOTAL_PLAYLIST_TRACKS'] = $loadMusic['TOTAL_PLAYLIST_TRACKS'];
				$out['TOTAL_PLAYLIST_SHOWTRACKS'] = $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'];	
				(!$loadMusic['TOTAL_PLAYLIST_TRACKS']) ? $out['TOTAL_PLAYLIST_NEEDLOAD'] = 1 : $out['TOTAL_PLAYLIST_NEEDLOAD'] = 0;
			} else if($this->mode == 'playlistNewTracks') {
				($this->view_mode == 'reload') ? $needReload = true : $needReload = false;
				$loadDataInPlaylist = $this->loadUserSpecialPlaylist($loadUserInfo['TOKEN'], $loadUserInfo['UID'], 'Премьера', $needReload);
				$loadMusic = $this->selectMusicInDB($loadDataInPlaylist['playlistID'], $loadDataInPlaylist['playlistOwnerNew'], $loadDataInPlaylist['playlistName']);
				
				$out['PLAYLIST_MUSICLIST'] = $loadMusic['PLAYLIST_MUSICLIST'];
				$out['PLAYLIST_CURRENT'] = $loadMusic['PLAYLIST_CURRENT'];
				$out['PLAYLIST_CURRENT_NAME'] = $loadMusic['PLAYLIST_CURRENT_NAME'];
				$out['PLAYLIST_CURRENT_SYSTEMNAME'] = $this->mode;
				$out['TOTAL_PLAYLIST_TRACKS'] = $loadMusic['TOTAL_PLAYLIST_TRACKS'];
				$out['TOTAL_PLAYLIST_SHOWTRACKS'] = $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'];	
				(!$loadMusic['TOTAL_PLAYLIST_TRACKS']) ? $out['TOTAL_PLAYLIST_NEEDLOAD'] = 1 : $out['TOTAL_PLAYLIST_NEEDLOAD'] = 0;
			} else if($this->mode == 'playlistTainik') {
				($this->view_mode == 'reload') ? $needReload = true : $needReload = false;
				$loadDataInPlaylist = $this->loadUserSpecialPlaylist($loadUserInfo['TOKEN'], $loadUserInfo['UID'], 'Тайник', $needReload);
				$loadMusic = $this->selectMusicInDB($loadDataInPlaylist['playlistID'], $loadDataInPlaylist['playlistOwnerNew'], $loadDataInPlaylist['playlistName']);
				
				$out['PLAYLIST_MUSICLIST'] = $loadMusic['PLAYLIST_MUSICLIST'];
				$out['PLAYLIST_CURRENT'] = $loadMusic['PLAYLIST_CURRENT'];
				$out['PLAYLIST_CURRENT_NAME'] = $loadMusic['PLAYLIST_CURRENT_NAME'];
				$out['PLAYLIST_CURRENT_SYSTEMNAME'] = $this->mode;
				$out['TOTAL_PLAYLIST_TRACKS'] = $loadMusic['TOTAL_PLAYLIST_TRACKS'];
				$out['TOTAL_PLAYLIST_SHOWTRACKS'] = $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'];	
				(!$loadMusic['TOTAL_PLAYLIST_TRACKS']) ? $out['TOTAL_PLAYLIST_NEEDLOAD'] = 1 : $out['TOTAL_PLAYLIST_NEEDLOAD'] = 0;
			} else if($this->mode == 'wave') {
				$waveID = 'wave'.$loadUserInfo['UID'];
				$loadMusic = $this->selectMusicInDB($waveID, $loadUserInfo['UID'], yamusicT('WAVE'));
				if($this->view_mode == 'reload' || $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'] < 1) {
					$this->runTask('music', array($loadUserInfo['UID'], $loadUserInfo['UID'], $waveID, '', '', ''));
				}
				
				$out['PLAYLIST_MUSICLIST'] = $loadMusic['PLAYLIST_MUSICLIST'];
				$out['PLAYLIST_CURRENT'] = $loadMusic['PLAYLIST_CURRENT'];
				$out['PLAYLIST_CURRENT_NAME'] = $loadMusic['PLAYLIST_CURRENT_NAME'];
				$out['PLAYLIST_CURRENT_SYSTEMNAME'] = $this->mode;
				$out['TOTAL_PLAYLIST_TRACKS'] = $loadMusic['TOTAL_PLAYLIST_TRACKS'];
				$out['TOTAL_PLAYLIST_SHOWTRACKS'] = $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'];
				(!$loadMusic['TOTAL_PLAYLIST_TRACKS']) ? $out['TOTAL_PLAYLIST_NEEDLOAD'] = 1 : $out['TOTAL_PLAYLIST_NEEDLOAD'] = 0;
			} else if($this->mode == 'chart') {
				$loadMusic = $this->selectMusicInDB('chart'.$loadUserInfo['UID'], $loadUserInfo['UID'], yamusicT('CHART'));
				
				//Запросим данные по чарту
				if($this->view_mode == 'reload' || $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'] < 1) {
					$this->runTask('music', array($loadUserInfo['UID'], $loadUserInfo['UID'], 'chart'.$loadUserInfo['UID'], $loadUserInfo['UID'], '', ''));
				}
				
				$out['PLAYLIST_MUSICLIST'] = $loadMusic['PLAYLIST_MUSICLIST'];
				$out['PLAYLIST_CURRENT'] = $loadMusic['PLAYLIST_CURRENT'];
				$out['PLAYLIST_CURRENT_NAME'] = $loadMusic['PLAYLIST_CURRENT_NAME'];
				$out['PLAYLIST_CURRENT_SYSTEMNAME'] = $this->mode;
				$out['TOTAL_PLAYLIST_TRACKS'] = $loadMusic['TOTAL_PLAYLIST_TRACKS'];
				$out['TOTAL_PLAYLIST_SHOWTRACKS'] = $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'];	
				(!$loadMusic['TOTAL_PLAYLIST_TRACKS']) ? $out['TOTAL_PLAYLIST_NEEDLOAD'] = 1 : $out['TOTAL_PLAYLIST_NEEDLOAD'] = 0;
			} else {
				$selectMusic = SQLSelectOne("SELECT `SONGID` FROM `yamusic_music` WHERE `PLAYLISTID` = '".$this->playlistID."' AND `OWNER` = '".$loadUserInfo['UID']."' ORDER BY `ID` DESC");
				$selectPlaylist = SQLSelectOne("SELECT `TITLE` FROM `yamusic_playlist` WHERE `PLAYLISTID` = '".$this->playlistID."' AND `OWNER` = '".$loadUserInfo['UID']."'");
				
				if($selectMusic['SONGID'] && $this->view_mode == 'reload') {
					$this->runTask('music', array($loadUserInfo['UID'], $loadUserInfo['UID'], $this->playlistID, '', '', ''));
				}
				if($selectMusic['SONGID']) {
					$loadMusic = $this->selectMusicInDB($this->playlistID, $loadUserInfo['UID'], $selectPlaylist['TITLE']);
					$out['PLAYLIST_CURRENT_SYSTEMNAME'] = 'loadPlayList';
				
					$out['PLAYLIST_MUSICLIST'] = $loadMusic['PLAYLIST_MUSICLIST'];
					$out['PLAYLIST_CURRENT'] = $loadMusic['PLAYLIST_CURRENT'];
					$out['PLAYLIST_CURRENT_NAME'] = $loadMusic['PLAYLIST_CURRENT_NAME'];
					$out['TOTAL_PLAYLIST_TRACKS'] = $loadMusic['TOTAL_PLAYLIST_TRACKS'];
					$out['TOTAL_PLAYLIST_SHOWTRACKS'] = $loadMusic['TOTAL_PLAYLIST_SHOWTRACKS'];
				} else {
					//Музыки загруженой нет, загружаем
					$this->runTask('music', array($loadUserInfo['UID'], $loadUserInfo['UID'], $this->playlistID, '', '', ''));
				}
			}
			
			if(!empty($this->config['TERMINAL_POTOK_TYPE'])) {
				$out['TERMINAL_POTOK_TYPE'] = $this->config['TERMINAL_POTOK_TYPE'];
			} else {
				$this->config['TERMINAL_POTOK_TYPE'] = 'playlist';
				$out['TERMINAL_POTOK_TYPE'] = $this->config['TERMINAL_POTOK_TYPE'];
				$this->saveConfig();
			}
			
			$paths = $this->playlistPaths($out['PLAYLIST_CURRENT'] ?? '', $loadUserInfo['UID']);
			$out['FULL_PATH_FOR_PLAYLIST_M3U'] = $paths['m3u'];
			$out['FULL_PATH_FOR_PLAYLIST_M3U_EXT'] = $paths['ext'];
			
			
			//Посмотрим в БД есть ли ТВ LG
			$isHaveLGTV_isUse = SQLExec("SHOW TABLES FROM `".DB_NAME."` LIKE 'lgwebostv_commands'");
			
			if($isHaveLGTV_isUse->num_rows == 1) {
				$isHaveLGTV = SQLSelect("SELECT * FROM `lgwebostv_commands` WHERE `LINKED_OBJECT` != '' AND `LINKED_PROPERTY` != '' ORDER BY `ID`");
			
				if($isHaveLGTV[0]['LINKED_OBJECT'] && $isHaveLGTV[0]['LINKED_PROPERTY']) {
					$countArrayTV = 0;
					foreach($isHaveLGTV as $key=>$value) {
						if($value['TITLE'] == 'command') {
							$out['ISHAVELGTV_ARRAY'][$countArrayTV]['DEVICE_ID'] = $value['DEVICE_ID'];
							$out['ISHAVELGTV_ARRAY'][$countArrayTV]['OBJ'] = $value['LINKED_OBJECT'];
							$out['ISHAVELGTV_ARRAY'][$countArrayTV]['PROP'] = $value['LINKED_PROPERTY'];
							$countArrayTV++;
							continue;
						}
					}
					
					$out['ISHAVELGTV_FLAG'] = 1;
					//$out['ISHAVELGTV_ARRAY'] = $isHaveLGTV;
				}
			}
			
			//Лечим косяк MJDM
			//if($this->md != 'yamusic') $this->redirect("?mode=loadPlayList&playlistID=".$this->playlistID);
			
			//Выгружаем громкость
			$this->getConfig();
			$out['VOLUME_PUANDSCENE'] = $this->config['VOLUME_PUANDSCENE'];
			if(empty($out['VOLUME_PUANDSCENE'])) $out['VOLUME_PUANDSCENE'] = 1;
			
			$out['VOLUME_TVLG'] = $this->config['VOLUME_TVLG'];
			if(empty($out['VOLUME_TVLG'])) $out['VOLUME_TVLG'] = 1;
			
			$out['VOLUME_TERMINALVOL'] = $this->config['VOLUME_TERMINALVOL'];
			$out['VOLUME_TERMINALVOL_JS'] = $this->config['VOLUME_TERMINALVOL']*100;
			if(empty($out['VOLUME_TERMINALVOL'])) $out['VOLUME_TERMINALVOL'] = 100;
			
			
			$out['MAIN_TERMINAL'] = $this->config['MAIN_TERMINAL'];
			$out['EXTERNAL_URL'] = $this->config['EXTERNAL_URL'] ?? '';
			$out['INTERNAL_BASE'] = $this->internalBase();
			$out['LOADING_BACKGROUND'] = $this->isTaskRunning() ? 1 : 0;
			$out['ASSET_V'] = $this->assetVersion();
			$out['STREAM_PORT'] = $this->streamPort();
			$out['WAVE_M3U_CONTINUE'] = $this->waveM3uContinue() ? 1 : 0;
			$sched = $this->scheduleConfig();
			$out['SCHED_MODE'] = $sched['mode'];
			$out['SCHED_HOURS'] = $sched['hours'];
			$out['SCHED_TIME'] = $sched['time'];
			foreach($this->scheduleItems() as $item) $out['SCHED_'.strtoupper($item)] = in_array($item, $sched['what']) ? 1 : 0;
			$out['DATA_VERSION'] = $this->dataVersion();
			$out['BACKGROUND_FAILED'] = (time() - (int)($this->config['BACKGROUND_FAILED'] ?? 0) < 86400) ? 1 : 0;
			if($out['LOADING_BACKGROUND']) $out['TOTAL_PLAYLIST_NEEDLOAD'] = 0;
			
			$terminals = SQLSelect("SELECT `NAME`, `TITLE`, `CANPLAY` FROM `terminals` ORDER BY `TITLE`");
			foreach($terminals as $key => $terminal) {
				$terminals[$key]['SELECTED'] = ($terminal['NAME'] == $out['MAIN_TERMINAL']) ? 'selected' : '';
			}
			$out['TERMINALS_LIST'] = $terminals;
			$out['LIKED_COVER'] = self::LIKED_COVER;
			$out['CROSSFADE'] = $this->crossfadeSeconds();
			$out['AFTER_PLAYLIST'] = $this->afterPlaylistMode();
			$out['EXPERIMENTAL'] = $this->experimentalOn() ? 1 : 0;
			$out['PLAYER_TERMINAL_BTN'] = (($this->config['PLAYER_TERMINAL_BTN'] ?? '1') == '1') ? 1 : 0;
			
		} else {
			//Метка, что юзера НЕТ в БД
			$out['ISUSER'] = 0;
		}
		
		$out['VERSION'] = $this->version;
	}
	
	function usual(&$out) {
		$this->getConfig();
		
		($this->fixed != '') ? $out['SCENE_PLAYER_FIXED'] = 'background-color: transparent;border: none;position: fixed;z-index: 99;border-radius: 20px 20px 0px 0px;bottom: 0;'.$this->fixed.': 0;margin-'.$this->fixed.': 15px;' : $out['SCENE_PLAYER_FIXED'] = 'background-color: transparent;border: none;';
		($this->onwindow == 1) ? $out['SCENE_PLAYER_ONWINDOW'] = 1 : $out['SCENE_PLAYER_ONWINDOW'] = 0;
		($this->blur == 1) ? $out['SCENE_PLAYER_BLUR'] = 1 : $out['SCENE_PLAYER_BLUR'] = 0;
		($this->width) ? $out['SCENE_PLAYER_WIDTH'] = $this->width : $out['SCENE_PLAYER_WIDTH'] = 300;
		($this->height) ? $out['SCENE_PLAYER_HEIGHT'] = $this->height : $out['SCENE_PLAYER_HEIGHT'] = 0;
		($this->shaffle) ? $out['SCENE_PLAYER_SHAFFLE'] = $this->shaffle : $out['SCENE_PLAYER_SHAFFLE'] = 0;
		($this->autoplay) ? $out['SCENE_PLAYER_AUTOPLAY'] = $this->autoplay : $out['SCENE_PLAYER_AUTOPLAY'] = 0;
		($this->stylebtn) ? $out['SCENE_PLAYER_STYLEBTN'] = str_replace("#", "_COL_", $this->stylebtn) : $out['SCENE_PLAYER_STYLEBTN'] = 0;
		($this->showplaylist) ? $out['SCENE_PLAYER_SHOWPLAYLIST'] = $this->showplaylist : $out['SCENE_PLAYER_SHOWPLAYLIST'] = 0;
		($this->onlycontrol) ? $out['SCENE_PLAYER_ONLYCONTROL'] = $this->onlycontrol : $out['SCENE_PLAYER_ONLYCONTROL'] = 0;
		$out['SCENE_PLAYER_TERMINALBTN'] = (!empty($this->terminalbtn) && $this->terminalbtn == 1) ? 1 : 0;
		if($this->styleplayer) $out['SCENE_PLAYER_STYLEPLAYER'] = str_replace("#", "_COL_", $this->styleplayer);
		
		if(empty($this->playlist)) {
			//Получим UID активное пользователя и пока только мне нравится
			$loadAllUsers = $this->loadAllUser();
			//Найдем основного юзера
			$mainUser = $this->activeUser($loadAllUsers)['UID'] ?? '';
			
			$out['SCENE_PLAYER_UID'] = $mainUser;
			$out['SCENE_PLAYER_PLAYLIST'] = '-1'.$mainUser;
		} else {
			$out['SCENE_PLAYER_PLAYLIST'] = $this->playlist;
			$out['SCENE_PLAYER_UID'] = $this->playlistOwner($this->playlist)['OWNER'];
		}
		
		$out['FRAME_USUAL_SETVOLUME'] = $this->config['VOLUME_PUANDSCENE'];
		if(empty($out['FRAME_USUAL_SETVOLUME'])) $out['FRAME_USUAL_SETVOLUME'] = 1;
		
		$out['VERSION'] = $this->version;
	}

	function install($data='') {
		parent::install();
		//Reinstall or update: the schedule keeps working
		if($this->scheduleConfig()['mode'] != 'off') subscribeToEvent($this->name, 'MINUTELY');
	}
	
	function uninstall() {
		unsubscribeFromEvent($this->name, 'MINUTELY');
		SQLExec('DROP TABLE IF EXISTS yamusic_users');
		SQLExec('DROP TABLE IF EXISTS yamusic_playlist');
		SQLExec('DROP TABLE IF EXISTS yamusic_music');
	}	
	
	function dbInstall($data = '') {
		$data = <<<EOD
yamusic_users: ID int(10) unsigned NOT NULL auto_increment
yamusic_users: USERNAME varchar(100) NOT NULL DEFAULT ''
yamusic_users: TOKEN varchar(255) NOT NULL DEFAULT ''
yamusic_users: SELECTED varchar(2) NOT NULL DEFAULT ''
yamusic_users: FULLNAME varchar(255) NOT NULL DEFAULT ''
yamusic_users: REGDATE varchar(255) NOT NULL DEFAULT ''
yamusic_users: STATUS varchar(255) NOT NULL DEFAULT ''
yamusic_users: UID varchar(255) NOT NULL DEFAULT ''
yamusic_users: ADDTIME varchar(255) NOT NULL DEFAULT ''

yamusic_playlist: ID int(10) unsigned NOT NULL auto_increment
yamusic_playlist: OWNER varchar(255) NOT NULL DEFAULT ''
yamusic_playlist: PLAYLISTID varchar(255) NOT NULL DEFAULT ''
yamusic_playlist: TITLE varchar(255) NOT NULL DEFAULT ''
yamusic_playlist: VISIBILITY varchar(255) NOT NULL DEFAULT ''
yamusic_playlist: CREATED varchar(255) NOT NULL DEFAULT ''
yamusic_playlist: DURATION varchar(255) NOT NULL DEFAULT ''
yamusic_playlist: COVER varchar(255) NOT NULL DEFAULT ''

yamusic_music: ID int(10) unsigned NOT NULL auto_increment
yamusic_music: SONGID varchar(255) NOT NULL DEFAULT ''
yamusic_music: PLAYLISTID varchar(255) NOT NULL DEFAULT ''
yamusic_music: OWNER varchar(255) NOT NULL DEFAULT ''
yamusic_music: NAMESONG varchar(255) NOT NULL DEFAULT ''
yamusic_music: ARTISTS varchar(255) NOT NULL DEFAULT ''
yamusic_music: COVER varchar(255) NOT NULL DEFAULT ''
yamusic_music: DURATION varchar(255) NOT NULL DEFAULT ''
yamusic_music: ADDTIME varchar(255) NOT NULL DEFAULT ''
	
EOD;
		parent::dbInstall($data);
	}
}
