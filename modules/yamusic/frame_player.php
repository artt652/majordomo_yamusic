<?php
error_reporting(0); 

chdir (dirname (__FILE__) . '/../../');

include_once ('./config.php');
include_once ('./lib/loader.php');
require_once ('./modules/yamusic/lang.php');

$volume = (isset($_GET['setVolue']) && is_numeric($_GET['setVolue'])) ? (float)$_GET['setVolue'] : 1;
$playlist = ($_GET['playlist'] ?? '');
$owner = ($_GET['owner'] ?? '');
$autoplay = (int) ($_GET['autoplay'] ?? '');
$shaffle = (int) ($_GET['shaffle'] ?? '');
$version = ($_GET['version'] ?? '');
//Scripts are fetched with their change time: no stale copy from the browser cache
$assetV = 0;
foreach((array)glob(ROOT.'templates/yamusic/js/*.js') as $assetFile) $assetV = max($assetV, (int)@filemtime($assetFile));
$blur = (int) ($_GET['blur'] ?? '');
$stylePlayer = str_replace("_COL_", "#", ($_GET['styleplayer'] ?? ''));
$stylebtn = str_replace("_COL_", "#", ($_GET['stylebtn'] ?? ''));
$onlycontrol = (int) ($_GET['onlycontrol'] ?? '');
$showplaylist = (int) ($_GET['showplaylist'] ?? '');
$terminalbtn = (int) ($_GET['terminalbtn'] ?? '');

//Debug: player event log kept by the browser (localStorage yamusicLog)
if(!empty($_GET['showlog'])) {
	header('Content-Type: text/html; charset=utf-8');
	echo '<!DOCTYPE html><html><head><meta name="viewport" content="width=device-width"><title>yamusic log</title></head><body style="font:12px monospace;">'
		.'<button onclick="localStorage.removeItem(\'yamusicLog\');location.reload();">Clear</button>'
		.'<pre id="l"></pre><script>document.getElementById("l").textContent = JSON.parse(localStorage.getItem("yamusicLog") || "[]").join("\n");</script></body></html>';
	exit;
}

$btncolorPadd = '';

if(!$stylePlayer && $blur == 0) $stylePlayer = 'padding: 15px;background: var(--ym-player-bg);';	
if(!$stylebtn) {
	$stylebtn = 'border: 1px solid var(--ym-btn-border);border-radius: 50px;background: var(--ym-btn-bg);color: var(--ym-fg);padding: 10px;';
}

if($showplaylist == 1 || $terminalbtn == 1) {
	require('yamusic.class.php');

	$class = new yamusic();
}
if($showplaylist == 1) {
	$allPlaylistLoad = $class->loadPlaylistOnScene();
}

//Send-to-terminal picker: terminals that cannot play are listed but disabled
$terminalPickHtml = '';
if($terminalbtn == 1) {
	$internalBase = $class->internalBase();
	$fallback = ($playlist != '' && $owner != '') ? $internalBase.'/modules/yamusic/m3u.php?playlist='.rawurlencode($playlist).'&owner='.rawurlencode($owner) : '';
	$terminalPickHtml = '<span class="ymTermPick" id="ymTermPick" title="'.htmlspecialchars(yamusicT('SEND_TRACK_TERMINAL'), ENT_QUOTES).'"><i class="lab la-chromecast"></i>'
		.'<select aria-label="'.htmlspecialchars(yamusicT('SEND_TRACK_TERMINAL'), ENT_QUOTES).'" data-base="'.htmlspecialchars($internalBase, ENT_QUOTES).'" data-fallback="'.htmlspecialchars($fallback, ENT_QUOTES).'" onchange="ymTerminalPick(this);">'
		.'<option value="">'.htmlspecialchars(yamusicT('SEND_TRACK_TERMINAL'), ENT_QUOTES).':</option>';
	$terminals = SQLSelect("SELECT `NAME`, `TITLE`, `CANPLAY` FROM `terminals` ORDER BY `TITLE`");
	foreach((array)$terminals as $terminal) {
		$canPlay = (($terminal['CANPLAY'] ?? 0) == 1);
		$terminalPickHtml .= '<option value="'.htmlspecialchars((string)$terminal['NAME'], ENT_QUOTES).'"'.($canPlay ? '' : ' disabled').'>'
			.htmlspecialchars((string)($terminal['TITLE'] ?: $terminal['NAME']), ENT_QUOTES).($canPlay ? '' : ' ('.htmlspecialchars(yamusicT('CANNOT_PLAY'), ENT_QUOTES).')').'</option>';
	}
	$terminalPickHtml .= '</select></span>';
}

//Если только кнопки, все остально выкидываем
if($onlycontrol == 1) {
	unset($stylePlayer);
	unset($blur);
	$btncolorPadd = 'margin-top: 0px;';
}

//Crossfade between tracks, set in the module
require_once('./modules/yamusic/yamusic.class.php');
$crossfade = (new yamusic())->crossfadeSeconds();

//Dock and terminal buttons: above the controls, or among them in buttons-only mode
$playerToolsHtml = '<i class="las la-external-link-alt" id="ymDockBtn" title="'.htmlspecialchars(yamusicT('DOCK_HOME'), ENT_QUOTES).'" onclick="ymHomeDockStart();" style="font-size: 2.3rem; margin-left: 15px; vertical-align: super; cursor: pointer;"></i>'.$terminalPickHtml;

//Blur mode: same block geometry before and during playback
$playerBlockStyle = (($blur ?? 0) == 1 ? 'width:100%;position: absolute;' : '').'z-index: 99;'.($stylePlayer ?? '');
?>
<html>
	<head>
		<script>
			//Theme follows the page that embeds or opened the player
			(function () {
				var theme = '<?php echo in_array($_GET['theme'] ?? '', array('dark', 'light')) ? $_GET['theme'] : ''; ?>';
				var lum = function (color) {
					var m = (color || '').match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?/);
					if (!m || (m[4] !== undefined && parseFloat(m[4]) <= 0.5)) return -1;
					return (m[1] * 299 + m[2] * 587 + m[3] * 114) / 1000;
				};
				try {
					var host = window.parent !== window ? window.parent : window.opener;
					if (host && !theme) {
						//What the page actually looks like wins over theme attributes
						var el = (window.parent !== window && window.frameElement) ? window.frameElement.parentElement : host.document.body;
						while (el && !theme) {
							var bg = lum(host.getComputedStyle(el).backgroundColor);
							if (bg >= 0) theme = bg < 128 ? 'dark' : 'light';
							el = el.parentElement;
						}
						if (!theme) {
							var fg = lum(host.getComputedStyle(host.document.body).color);
							if (fg > 160) theme = 'dark';
							if (fg >= 0 && fg < 90) theme = 'light';
						}
						if (!theme) {
							var root = host.document.documentElement;
							theme = root.getAttribute('data-theme') || root.getAttribute('data-bs-theme') || '';
						}
					}
				} catch (e) {}
				if (theme === 'dark') document.documentElement.setAttribute('data-theme', 'dark');
			})();
		</script>
		<style>
			:root {
				--ym-player-bg: #9e9e9e;
				--ym-btn-bg: #ffffff;
				--ym-btn-border: #c8c8c8;
				--ym-fg: #333333;
				--ym-pill-bg: #ffffff;
				--ym-pill-fg: #333333;
				--ym-nav: #5d5386;
				--ym-border: #d4d4d4;
				--ym-select-bg: #f9f9f9;
				--ym-range-empty: #ffffff;
				--ym-progress: #fdff97;
			}
			:root[data-theme="dark"] {
				--ym-player-bg: #2b2b2b;
				--ym-btn-bg: #222222;
				--ym-btn-border: #5a5a5a;
				--ym-fg: #e6e6e6;
				--ym-pill-bg: #222222;
				--ym-pill-fg: #e6e6e6;
				--ym-nav: #a99be0;
				--ym-border: #444444;
				--ym-select-bg: #2b2b2b;
				--ym-range-empty: #444444;
				--ym-progress: rgba(255, 204, 0, 0.3);
			}
			:root[data-theme="dark"] #buttonControl {
				color: var(--ym-fg);
			}
			.ymTermPick {position: relative;display: inline-block;font-size: 2.3rem;margin-left: 15px;vertical-align: super;cursor: pointer;transition: transform .12s ease, color .2s;}
			.ymTermPick:active {transform: scale(.8);}
			.ym-player-tools {float: right;display: flex;align-items: center;gap: 12px;margin-left: 8px;line-height: 1;position: relative;z-index: 10;}
			.ym-player-tools > i, .ym-player-tools > .ymTermPick {font-size: 2rem !important;margin: 0 !important;vertical-align: middle !important;}
			.ymTermPick > select {position: absolute;top: 0;left: 0;width: 100%;height: 100%;opacity: 0;cursor: pointer;font-size: 16px;border: 0;padding: 0;-webkit-appearance: none;appearance: none;}
			.ymTermPick option:disabled {color: #999;}
			.ymTermPick.ym-act-busy {pointer-events: none;animation: ymActBusy 1s ease-in-out infinite;}
			.ymTermPick.ym-act-ok {color: #5cb85c;}
			.ymTermPick.ym-act-fail {color: #d9534f;}
			@keyframes ymActBusy {50% {opacity: .3;}}
		/* Instant answer to a tap; a running line while the next track loads */
		#prevTrack, #nextTrack, #startPlayMusic, #pausePlayMusic {transition: transform .12s;}
		#prevTrack:active, #nextTrack:active, #startPlayMusic:active, #pausePlayMusic:active {transform: scale(.82);}
		.ym-switching #buttonControl {position: relative;}
		.ym-switching #buttonControl::after {content: '';position: absolute;left: 12%;right: 12%;bottom: 3px;height: 3px;border-radius: 2px;background: linear-gradient(90deg, transparent, #ffcc00, transparent) no-repeat;background-size: 40% 100%;animation: ymBusyBar .9s linear infinite;pointer-events: none;}
		.ym-switching #coverSong {animation: ymBusyPulse 1s ease-in-out infinite;}
		@keyframes ymBusyBar {from {background-position: -60% 0;} to {background-position: 160% 0;}}
		@keyframes ymBusyPulse {50% {opacity: .45;}}
		/* Space above the controls also with an own button style of the scene (unless it sets a margin itself) */
		#buttonControl {margin-top: 15px;}
		/* The cover row holds the cover; the names narrow beside the icons instead of dropping under them */
		#informationCoverSongDIV {display: flow-root;}
		#informationCoverSongDIV > div + div {overflow: hidden;}
		/* Blurred cover behind the player: darker, so light controls stay visible on light covers */
		#backgroundCoverBlur {filter: blur(15px) brightness(.7) !important;}
		/* Controls in one row, centered both ways, all of one size (smaller in a narrow frame) */
		#buttonControl {display: flex;align-items: center;justify-content: center;flex-wrap: nowrap;}
		#buttonControl > i {font-size: min(4rem, 12.5vw) !important;vertical-align: middle !important;line-height: 1;}
		#buttonControl > #startPlayMusicLoad {width: min(4rem, 12.5vw) !important;height: min(4rem, 12.5vw);vertical-align: middle !important;}
		/* Volume replaces the title in the same space: the player keeps its height */
		#volumeControlDIV {min-height: 52px;box-sizing: border-box;padding-top: 4px;}
		/* The cover frame is for light pages only */
		:root[data-theme="dark"] #coverSong {border-color: transparent !important;}
		/* Track name and artist always stay on one line; the ticker slides them when they do not fit */
		#songName, #artistsName {display: inline-block;max-width: 100%;white-space: nowrap;overflow: hidden;text-overflow: ellipsis;vertical-align: bottom;box-sizing: border-box;}
		#songName .ym-tk, #artistsName .ym-tk {text-overflow: clip;}
		</style>
		<script type="text/javascript"  src="/3rdparty/jquery/jquery-3.3.1.min.js"></script>
		<link rel="stylesheet" href="/3rdparty/bootstrap/css/bootstrap.min.css" type="text/css">
		<script type="text/javascript" src="/3rdparty/bootstrap/js/bootstrap.min.js"></script>
		<script>window.ymLang = <?php echo yamusicJsLang(); ?>;</script>
		<script type="text/javascript" src="/templates/yamusic/js/yamusic_pip.js?v=<?php echo $assetV; ?>"></script>
		<script type="text/javascript" src="/templates/yamusic/js/yamusic_xfade.js?v=<?php echo $assetV; ?>"></script>
		<script type="text/javascript" src="/templates/yamusic/js/yamusic_session.js?v=<?php echo $assetV; ?>"></script>
		<script type="text/javascript" src="/templates/yamusic/js/yamusic_homedock.js?v=<?php echo $assetV; ?>"></script>
		<script type="text/javascript" src="/templates/yamusic/js/yamusic_terminal.js?v=<?php echo $assetV; ?>"></script>
		<link rel="stylesheet" href="/templates/yamusic/css/line-awesome.min.css">
		
		<script>
		function saveVolume(chanel, value) {
			$.getJSON({
				url: '/modules/yamusic/ajax.php?action=saveVolume&chanel='+chanel+'&value='+value,
				success: function(responce) {
					
				},
				error: function(responce) {
					alert(<?php echo json_encode(yamusicT('AJAX_ERROR').' - saveVolume', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>);
				}
			});			
		}
		
		function resumePlayMusic() {
			var audio = document.getElementById('musicPlayer');
			ymSafePlay(audio);
			$('#playSongCommand').text('');
			$('#startPlayMusic').hide();
			$('#pausePlayMusic').show();
			$('#startPlayMusic_'+window.currentSongId).hide();
			$('#pausePlayMusic_'+window.currentSongId).show();
		}
		
		function startPlayMusic(command) {
			var currentAudio = document.getElementById('musicPlayer');
			var pendingSong = $('#playSongCommand').text();
			if(!command && currentAudio.getAttribute('src') && currentAudio.paused && (!pendingSong || pendingSong == window.currentSongId)) {
				resumePlayMusic();
				return;
			}
			
			//Узнаем, чью музыку запускать
			onwer = $('#ownerMusic').text();
			isShaffle = $('#shaffleMusic').text();
			playlist = $('#playlistMusic').text();
			next = $('#currentMusicTrack').text();
			prev = $('#currentMusicTrack').text();
			
			songID = '&songID='+$('#playSongCommand').text();
			
			if(command == 'prev') {
				urlGenerate = '/modules/yamusic/json.php?mode=track&playlist='+playlist+'&count=1&owner='+onwer+'&shaffle='+isShaffle+'&prev='+prev+songID;
			} else if(command == 'next') {
				urlGenerate = '/modules/yamusic/json.php?mode=track&playlist='+playlist+'&count=1&owner='+onwer+'&shaffle='+isShaffle+'&next='+next+songID;
			} else {
				urlGenerate = '/modules/yamusic/json.php?mode=track&playlist='+playlist+'&count=1&owner='+onwer+'&shaffle='+isShaffle+songID;
			}
			
			//Playing: keep the current track until the new one can play, then crossfade
			if(window.ymXfade.canSwitch()) {
				window.ymXfade.switchTo(urlGenerate);
				return;
			}
			
			//Покажем лоадинг
			$('#startPlayMusic').hide();
			$('#shaffleBotton').hide();
			$('#volumeBotton').hide();
			$('#pausePlayMusic').hide();
			$('#nextTrack').hide();
			$('#prevTrack').hide();
			$('#startPlayMusicLoad').show();
			
			//Запрос нужного трека
			window.ymXfade.reset();
			$.getJSON({
				url: urlGenerate,
				success: function(responce) {
					//The playlist is loading in the background: ask again in a moment
					if(responce && responce.loading && (window.ymLoadWait = (window.ymLoadWait || 0) + 1) <= 40) {
						setTimeout(function() { startPlayMusic(command); }, 3000);
						return;
					}
					window.ymLoadWait = 0;
					var t = responce && responce[0];
					if(!t || !t.LINK) {
						$('#startPlayMusicLoad').hide();
						$('#startPlayMusic').show();
						return;
					}
					var audio = document.getElementById("musicPlayer");
					audio.removeEventListener('ended', nextPlayMusic);
					//Вставляем ссылку
					audio.setAttribute('src', t.LINK);
					audio.addEventListener('ended', nextPlayMusic);
					//One handler per track: handlers added with addEventListener piled up
					audio.onloadedmetadata = function () {
						audio.onloadedmetadata = null;
						ymShowTrack(t);
						//Воспроизводим после того как метаданные загрузятся
						ymSafePlay(audio);
					};
				},
				error: function(responce) {
					alert(<?php echo json_encode(yamusicT('AJAX_ERROR').' - startPlayMusic', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>);
				}
			});			
		}
		
		//Player UI for a track; also called by the crossfade when it switches tracks
		window.ymPlayed = [];
		function ymShowTrack(t) {
			window.currentSongId = t.SONGID;
			//Tracks played here, for "back" in shuffle
			if(window.ymPlayed[window.ymPlayed.length - 1] !== t.SONGID) {
				window.ymPlayed.push(t.SONGID);
				if(window.ymPlayed.length > 100) window.ymPlayed.shift();
			}
			window.ymCurrentTrack = {playlist: t.PLAYLISTID, owner: t.OWNER, song: t.SONGID};
			$('#currentMusicTrack').text(t.ID);
			//The track may come from the next playlist (setting "after the playlist")
			if(t.PLAYLISTID) $('#playlistMusic').text(t.PLAYLISTID);
			if(t.OWNER) $('#ownerMusic').text(t.OWNER);
			if(window.ymMediaSession) window.ymMediaSession.update(t);
			
			<?php if($onlycontrol != 1) echo "$('#informationCoverSongDIV').show();";?>
			$('#volumeControlDIV').hide();
			
			//Меняем кнопки
			$('#startPlayMusicLoad').hide();
			//Инфо о треке
			//Long names slide from end to end; short ones stay still
			if(window.ymSetTicker) {
				window.ymSetTicker(document.getElementById('songName'), t.NAMESONG);
				window.ymSetTicker(document.getElementById('artistsName'), t.ARTISTS);
			} else {
				$('#songName').text(t.NAMESONG);
				$('#artistsName').text(t.ARTISTS);
			}
			
			$('#coverSong').attr('src', t.COVER);
			
			$('#shaffleBotton').show();
			$('#volumeBotton').show();
			<?php 
			if($blur == 1) {
				echo "$('#backgroundCoverBlur').attr('style', 'position: absolute;background-image: url('+t.COVER+');filter: blur(15px);background-size: cover;background-position: center center;z-index: 9;background-repeat: no-repeat;height: 120%;width:120%;');";
				echo "$('#playerBlock').attr('style', '".$playerBlockStyle."');";
				echo "$('#backgroundCoverBlur').show();";
			}
			?>
			//Каждую секунду изменяет значение бекгроунд
			if(!window.ymTrackTimer) window.ymTrackTimer = setInterval(function() { trackListInfo() }, 1000);
			
			$('#startPlayMusic').hide();
			$('#pausePlayMusic').show();
			$('#nextTrack').show();
			$('#prevTrack').show();
			$('#playSongCommand').text('');
		}
		
		//Dim the controls while a manual switch loads the new track
		function ymSwitchBusy(on) {
			document.documentElement.classList.toggle('ym-switching', !!on);
		}
		
		//Json of one known track (a manual skip to the track shown in advance); after the end
		//of a playlist that track may be in the next playlist, so its own playlist is used
		function ymSongUrl(t) {
			var url = ymNextTrackUrl();
			if(!url) return '';
			url = url.replace(/&next=[^&]*/, '');
			if(t.PLAYLISTID) url = url.replace(/([?&]playlist=)[^&]*/, '$1'+encodeURIComponent(t.PLAYLISTID));
			if(t.OWNER) url = url.replace(/([?&]owner=)[^&]*/, '$1'+encodeURIComponent(t.OWNER));
			return url + encodeURIComponent(t.SONGID);
		}
		
		//Where the next track comes from; the crossfade preloads it
		function ymNextTrackUrl() {
			var current = $('#currentMusicTrack').text();
			if(!current) return '';
			return '/modules/yamusic/json.php?mode=track&playlist='+$('#playlistMusic').text()+'&count=1&owner='+$('#ownerMusic').text()+'&shaffle='+$('#shaffleMusic').text()+'&next='+current+'&songID=';
		}
		
		function nextPlayMusic(e) {
			//Called by the 'ended' event or by the button
			if(window.ymXfade.takeOver(!(e && e.type == 'ended'))) return;
			var audio = document.getElementById("musicPlayer");
			audio.removeEventListener('ended', nextPlayMusic);
			
			startPlayMusic('next');
		}
		
		function trackListInfo() {
			allTrackTime = Math.round($('#musicPlayer').get(0).duration);
			nowTrackTime = Math.round($('#musicPlayer').get(0).currentTime);
			
			countNowTime = nowTrackTime/allTrackTime*100;
			$('#buttonControl').attr('style', '<?php echo $stylebtn;?>background-image: linear-gradient(var(--ym-progress, #fdff97), var(--ym-progress, #fdff97));background-size: '+countNowTime+'% 100%;background-repeat: no-repeat;');
		}
		
		function seekMusicAt(event) {
			var audio = document.getElementById('musicPlayer');
			var panel = document.getElementById('buttonControl');
			if(!audio.getAttribute('src') || !audio.duration || !isFinite(audio.duration)) return;
			var rect = panel.getBoundingClientRect();
			var part = Math.min(Math.max((event.clientX - rect.left) / rect.width, 0), 1);
			audio.currentTime = audio.duration * part;
			trackListInfo();
		}
		
		function prevPlayMusic() {
			var audio = document.getElementById("musicPlayer");
			audio.removeEventListener('ended', nextPlayMusic);
			
			<?php if($onlycontrol != 1) echo "$('#informationCoverSongDIV').show();";?>
			$('#volumeControlDIV').hide();
			
			//Shuffle: back to the track played before this one, not a random one
			if($('#shaffleMusic').text() == 1 && window.ymPlayed.length > 1) {
				window.ymPlayed.pop();
				$('#playSongCommand').text(window.ymPlayed.pop());
				startPlayMusic();
				return;
			}
			startPlayMusic('prev');
		}
		
		function pausePlayMusic() {
			window.ymXfade.userPause();
			window.ymXfade.finish();
			$('#musicPlayer').get(0).pause();
			
			//Меняем кнопки
			$('#startPlayMusic').show();
			$('#pausePlayMusic').hide();
			$('.clearBottonPause').hide();
			$('.clearBottonPlay').show();
		}
		
		function shaffleMusicTrack() {
			shaffleStatus = $('#shaffleMusic').text();
			
			<?php if($onlycontrol != 1) echo "$('#informationCoverSongDIV').show();";?>
			$('#volumeControlDIV').hide();
			
			if(shaffleStatus == 1) {
				$('#shaffleMusic').text('0');
				$('#shaffleBotton').css('color', '');
			} else {
				$('#shaffleMusic').text('1');
				$('#shaffleBotton').css('color', 'orange');
			}
		}
		
		function rangeVolumeSet(chanel) {
			let audio = document.querySelector('audio');
			val = $('#volumeSetControl').val();
			audio.volume = val/100;
			
			saveVolume(chanel, val/100);
			
			$('#setShowVolume').text(val);
			$('#volumeSetControl').css({'background':'-webkit-linear-gradient(left ,#8870FF 0%,#8870FF '+val+'%,var(--ym-range-empty) '+val+'%, var(--ym-range-empty) 100%)'});
		}
		
		function saveVolume(chanel, value) {
			$.getJSON({
				url: '/modules/yamusic/ajax.php?action=saveVolume&chanel='+chanel+'&value='+value,
				success: function(responce) {
					
				},
				error: function(responce) {
					alert(<?php echo json_encode(yamusicT('AJAX_ERROR').' - saveVolume', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>);
				}
			});			
		}
		
		function changePlaylist(newPlaylist) {
			pausePlayMusic();
			$('#musicPlayer').removeAttr('src');
			window.currentSongId = '';
			//Ids like pl<owner>_<kind> contain "_": the owner is after the last one
			var cut = newPlaylist.lastIndexOf('_');
			playlistID = newPlaylist.substring(0, cut);
			owner = newPlaylist.substring(cut + 1);
			$('#playlistMusic').text(playlistID);
			$('#ownerMusic').text(owner);
			startPlayMusic();
		}
		
		$(function() {
			audio = document.querySelector('audio');
			audio.volume = <?php echo $volume;?>;
			window.ymXfade.init({fade: <?php echo (int)$crossfade; ?>, nextUrl: ymNextTrackUrl, songUrl: ymSongUrl, show: ymShowTrack, busy: ymSwitchBusy});
			
			//Seek by tapping or dragging the progress panel itself
			//Seek: tap the free area of the panel or swipe sideways anywhere on it
			window.ymBindSeek(document.getElementById('buttonControl'), function(e) { seekMusicAt(e); });
			
			$('#setShowVolume').text('<?php echo $volume;?>'*100);
			$('#volumeSetControl').val('<?php echo $volume;?>'*100);
			$('#volumeSetControl').css({'background':'-webkit-linear-gradient(left ,#8870FF 0%,#8870FF '+'<?php echo $volume;?>'*100+'%,var(--ym-range-empty) '+'<?php echo $volume;?>'*100+'%, var(--ym-range-empty) 100%)'});
			
			<?php if($autoplay == 1) echo 'startPlayMusic();'; ?>
		});
		</script>
	</head>
	<body style="background-color: transparent;border: none;overflow: hidden;">
		<?php
		if($blur == 1) {
			echo '<div id="backgroundCoverBlur" style=""></div>';
		}
		?>
		
		<div id="playerBlock" style="<?php echo $playerBlockStyle;?>">
			<?php if($onlycontrol != 1) echo '<div class="ym-player-tools">'.$playerToolsHtml.'</div>'; ?>
			<div id="informationCoverSongDIV" style="<?php if($onlycontrol == 1) echo 'display:none;';?>">
				<div style="float: left;">
					<img id="coverSong" src="/img/modules/yamusic.png" style="width: 50px;border: 1px solid white;">
				</div>
				<div style="margin-left: 60px;padding-top: 4px;font-weight: 100;">
					<span id="songName" style="font-weight: bold;background: var(--ym-pill-bg);color: var(--ym-pill-fg);border-radius: 5px 5px 5px 0px;padding: 2px 5px 2px 5px;"><?php echo htmlspecialchars(yamusicT('TITLE')); ?></span><br>
					<span id="artistsName" style="background: var(--ym-pill-bg);color: var(--ym-pill-fg);padding: 2px 5px 2px 5px;border-radius: 0px 0px 5px 5px;">v.<?php echo $version; ?></span>
				</div>
			</div>
			<div id="volumeControlDIV" style="display:none;">
				<div class="text-center" style="font-size: 1.9rem;margin-bottom: 8px;font-weight: bold;background: var(--ym-pill-bg);color: var(--ym-pill-fg);border-radius: 5px;">
					<i class="las la-volume-up"></i> <?php echo htmlspecialchars(yamusicT('VOLUME')); ?> <span id="setShowVolume"></span>%
				</div>
				<input type="range" id="volumeSetControl" onChange="rangeVolumeSet('PUANDSCENE')" min="0" max="100" style="width: 100%;-webkit-appearance: none;border-radius: 2px;height: 10px;outline: none;border: 1px solid var(--ym-border);" value="0">
			</div>
			
			<div id="buttonControl" class="text-center playerDefaul" style="<?php echo $stylebtn;?><?php echo $btncolorPadd;?>">
				<?php if($onlycontrol != 1) echo '<i class="las la-volume-up" onclick="$(\'#informationCoverSongDIV\').toggle();$(\'#volumeControlDIV\').toggle();" id="volumeBotton" style="display: none;font-size: 2.3rem;margin-right: 15px;vertical-align: super;"></i>';?>
				
				<i class="las la-backward" style="display:none;font-size: 4rem; color: var(--ym-nav); margin-right: 15px;" id="prevTrack" onclick="prevPlayMusic();"></i>
				
				<img src="/templates/yamusic/img/load.gif" id="startPlayMusicLoad" style="width: 40px; vertical-align: top; display: none;">
				
				<i class="las la-play" style="font-size: 4rem; color: rgb(92, 184, 92);" id="startPlayMusic" onclick="startPlayMusic();"></i>
				<i class="las la-pause-circle" style="display:none;font-size: 4rem; color: rgb(179, 91, 129);" id="pausePlayMusic" onclick="pausePlayMusic();"></i>
				<i class="las la-forward" style="display:none;font-size: 4rem; color: var(--ym-nav); margin-left: 15px;" id="nextTrack" onclick="nextPlayMusic();"></i>
				
				<i class="las la-random" id="shaffleBotton" onclick="shaffleMusicTrack();" style="<?php if($shaffle == 1) echo 'color: orange;'; ?>font-size: 2.3rem; margin-left: 15px; vertical-align: super;"></i>
				<?php if($onlycontrol == 1) echo $playerToolsHtml; ?>
				
				<audio id="musicPlayer" src="" preload="auto" --autoplay-policy=no-user-gesture-required></audio>

				<div id="currentMusicTrack" style="display: none;"></div>
				<div id="playSongCommand" style="display: none;"></div>
				<div id="shaffleMusic" style="display: none;"><?php echo $shaffle;?></div>
				<div id="ownerMusic" style="display: none;"><?php echo $owner;?></div>
				<div id="playlistMusic" style="display: none;"><?php echo $playlist;?></div>
			</div>
			<?php if($showplaylist == 1) { ?>
			<select onChange="changePlaylist($(this).val());" style="width: 100%;padding: 5px;border: 1px solid var(--ym-border);background: var(--ym-select-bg);color: var(--ym-pill-fg);font-size: 1.2rem;outline: none;border-radius: 5px;margin-top: 10px;">
				<?php
				foreach($allPlaylistLoad as $value) {
					if($value['ISAVAIL'] == 1) {
						if($playlist == $value['PLAYLISTID']) {
							$currentPlaylist = 'selected';
						} else {
							$currentPlaylist = '';
						}
						echo '<option value="'.$value['PLAYLISTID'].'_'.$value['OWNER'].'" '.$currentPlaylist.'>'.$value['USERNAME'].' - '.$value['TITLE'].'</option>';
					} else {
						//Not loaded yet: loads in the background when chosen
					echo '<option value="'.$value['PLAYLISTID'].'_'.$value['OWNER'].'" '.(($playlist == $value['PLAYLISTID']) ? 'selected' : '').'>'.htmlspecialchars($value['USERNAME'].' - '.$value['TITLE'], ENT_QUOTES).' ⟳</option>';
					}
				}
				?>
			</select>
			<?php } ?>
		</div>
	</body>
</html>