<?php
// Module dictionary for standalone endpoints; module pages get it from jTemplate

if(!function_exists('yamusicLoadLang')) {
	function yamusicLoadLang() {
		static $loaded = false;
		if($loaded) return;
		$loaded = true;
		$lang = defined('SETTINGS_SITE_LANGUAGE') ? SETTINGS_SITE_LANGUAGE : '';
		if($lang === '' && function_exists('SQLSelectOne')) {
			$row = SQLSelectOne("SELECT `VALUE` FROM `settings` WHERE `NAME` = 'SITE_LANGUAGE'");
			$lang = isset($row['VALUE']) ? $row['VALUE'] : '';
		}
		$lang = preg_replace('/[^a-z_]/', '', strtolower((string)$lang));
		if($lang === 'ua') $lang = 'uk';
		if($lang !== '' && file_exists(ROOT.'languages/yamusic_'.$lang.'.php')) include_once(ROOT.'languages/yamusic_'.$lang.'.php');
		if(file_exists(ROOT.'languages/yamusic_default.php')) include_once(ROOT.'languages/yamusic_default.php');
	}

	function yamusicT($key) {
		yamusicLoadLang();
		return defined('LANG_YAMUSIC_'.$key) ? constant('LANG_YAMUSIC_'.$key) : $key;
	}

	// Strings used by the shared player scripts (window.ymLang)
	function yamusicJsLang() {
		$keys = array('PREV', 'PLAY_PAUSE', 'NEXT', 'PIP', 'COLLAPSE', 'EXPAND', 'UNDOCK', 'DOCKED', 'DOCK_HOME', 'START_TRACK_FIRST', 'TERMINAL', 'ERROR_SHORT', 'CMD_REJECTED', 'SENT_TERMINAL', 'SEND_TERMINAL_ERROR', 'NO_ANSWER');
		$out = array();
		foreach($keys as $key) $out[$key] = yamusicT($key);
		return json_encode($out, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}
}
