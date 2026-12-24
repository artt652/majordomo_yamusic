<?php

class Logger {

	public static function message($message, $file = "verbose", $tag = "info") {
		if(function_exists('DebMes')) {
			DebMes($file.' ['.$tag.']: '.$message, 'yamusic');
		}
	}
}
