<?php

include_once __DIR__.'/utils/request.php';

class Client {

	private $CLIENT_ID = '23cabbbdc6cd418abb4b39c32c41195d';
	private $CLIENT_SECRET = '53bc75238f0c4d08a118e51fe9203300';
	private $oauthUrl = "https://oauth.yandex.ru";
	private $baseUrl = "https://api.music.yandex.net";

	private $token;
	private $uid;

	private $requestYandexAPI;

    /**
     * Client constructor.
     * @param string $token
     */
    public function __construct($token = "") {
        if ($token != "") {
            $this->token = $token;
            $this->requestYandexAPI = new RequestYandexAPI($token);
        }else{
            $this->requestYandexAPI = new RequestYandexAPI();
        }
    }

    private function uid() {
        if ($this->uid === null) {
            $status = $this->accountStatus();
            $this->uid = $status->account->uid ?? '';
        }
        return $this->uid;
    }

    /**
     * Получение статуса аккаунта
     *
     * @return mixed decoded json
     */
    public function accountStatus() {
        $url = $this->baseUrl."/account/status";

        $response = json_decode($this->get($url))->result;

        return $response;
    }

    /**
     * Получение лендинг-страницы содержащий блоки с новыми релизами,
     * чартами, плейлистами с новинками и т.д.
     *
     * Поддерживаемые типы блоков: personalplaylists, promotions, new-releases, new-playlists,
     * mixes, chart, artists, albums, playlists, play_contexts.
     *
     * @param array|string $blocks
     *
     * @return mixed parsed json
     */
    public function landing($blocks) {
        $url = $this->baseUrl."/landing3?blocks=";

        if (is_array($blocks)) {
            $url .= implode(',', $blocks);
        }else{
            $url .= $blocks;
        }

        $response = json_decode($this->get($url));
        if($response->result == null) {
            $response = $response->error;
        }else{
            $response = $response->result;
        }

        return $response;
    }
	
	public function chart($chart_option = 'russia') {
        $url = $this->baseUrl."/landing3/chart";

       
        $response = json_decode($this->get($url));
        if($response->result == null) {
            $response = $response->error;
        }else{
            $response = $response->result;
        }

        return $response;
    }

    /**
     * Получение информации о доступных вариантах загрузки трека
     *
     * @param string|int $trackId Уникальный идентификатор трека
     * @param bool $getDirectLinks Получить ли при вызове метода прямую ссылку на загрузку
     *
     * @return mixed parsed json
     */
    public function tracksDownloadInfo($trackId, $getDirectLinks = false) {
        $result = array();
        $url = $this->baseUrl."/tracks/$trackId/download-info";

        $response = json_decode($this->get($url));
        if($response->result == null) {
            $result = $response->error;
        }else{
            if ($getDirectLinks) {
                foreach ($response->result as $item) {
                    /**
                     * Кодек AAC убран умышлено, по причине генерации
                     * инвалидных прямых ссылок на скачивание
                     */
                    if ($item->codec == 'mp3') {
                        $item->directLink = $this->getDirectLink($item->downloadInfoUrl, $item->codec, $item->bitrateInKbps);
                        unset($item->downloadInfoUrl);
                        array_push($result, $item);
                    }
                }
            }else{
                $result = $response->result;
            }
        }

        return $result;
    }

    /**
     * Получение прямой ссылки на загрузку из XML ответа
     *
     * Метод доступен только одну минуту с момента
     * получения информациио загрузке, иначе 410 ошибка!
     *
     * TODO: перенести загрузку файла в другую функию
     *
     * @param string $url xml-файл с информацией
     * @param string $codec Кодек файла
     *
     * @return string Прямая ссылка на загрузку трека
     */
    public function getDirectLink($url, $codec = 'mp3', $suffix = "1") {
        $response = $this->requestYandexAPI->getXml($url);

        $md5 = md5('XGRlBW9FXlekgbPrRHuSiA'.substr($response->path, 1).$response->s);
        $urlBody = "/get-$codec/$md5/".$response->ts.$response->path;
        $link = "https://".$response->host.$urlBody;
        //$link = "https://".$response->host."/get-".$codec."/randomTrash/".$response->ts.$response->path;
        //$this->requestYandexAPI->download($link, $codec, $suffix);

        return $link;
    }

    /**
     * Получение плейлиста или списка плейлистов по уникальным идентификаторам
     *
     * TODO: метод не был протестирован!
     *
     * @param string|int|array $kind Уникальный идентификатор плейлиста
     * @param int $userId Уникальный идентификатор пользователя владеющего плейлистом
     *
     * @return mixed parsed json
     */
    public function usersPlaylists($kind, $userId = null) {
        if ($userId == null) {
            $userId = $this->uid();
        }

        $url = $this->baseUrl."/users/$userId/playlists";

        $data = array(
            'kinds' => $kind
        );

        $response = json_decode($this->post($url, $data));

        return $response;
    }

    /* ROTOR FUNC HERE */

    // Next batch of a radio station (user:onyourwave = My Wave); $queue is the last played track id
    public function rotorStationTracks($station, $queue = null) {
        $station = preg_replace('/[^A-Za-z0-9:_\-]/', '', (string)$station);
        $url = $this->baseUrl."/rotor/station/".$station."/tracks";
        $url .= ($queue !== null && $queue !== '') ? "?queue=".rawurlencode((string)$queue) : "?settings2=true";

        $response = json_decode((string)$this->get($url));

        return $response->result ?? null;
    }

    /* ROTOR FUNC END */

    // Full landing list: new-playlists, new-releases, podcasts
    public function landingList($type) {
        $type = preg_replace('/[^a-z\-]/', '', (string)$type);
        $response = json_decode((string)$this->get($this->baseUrl."/landing3/".$type));

        return $response->result ?? null;
    }

    // Playlists of any users by "uid:kind" ids
    public function playlistsByIds($ids) {
        $response = json_decode((string)$this->get($this->baseUrl."/playlists?playlistIds=".rawurlencode(implode(',', (array)$ids))));

        return $response->result ?? array();
    }

    public function likedAlbums() {
        $response = json_decode((string)$this->get($this->baseUrl."/users/".$this->uid()."/likes/albums?rich=true"));

        return $response->result ?? array();
    }

    public function albumWithTracks($albumId) {
        $response = json_decode((string)$this->get($this->baseUrl."/albums/".(int)$albumId."/with-tracks"));

        return $response->result ?? null;
    }

    /**
     * TODO: Описание функции
     *
     * TODO: метод не был протестирован!
     *
     * @param string $objectType
     * @param string|int|array $ids
     * @param bool $remove
     *
     * @return mixed parsed json
     */
    private function likeAction($objectType, $ids, $remove = false) {
        $action = 'add-multiple';
        if ($remove) {
            $action = 'remove';
        }
        $url = $this->baseUrl."/users/".$this->uid()."/likes/".$objectType."s/$action";

        $data = array(
            $objectType.'-ids' => $ids
        );

        $response = json_decode($this->post($url, $data))->result;

        if ($objectType == 'track') {
            $response = $response->revision;
        }

        return $response;
    }

    public function usersLikesTracksAdd($trackIds) {
        return $this->likeAction('track', $trackIds);
    }

    public function usersLikesTracksRemove($trackIds) {
        return $this->likeAction('track', $trackIds, true);
    }

    /**
     * TODO: Описание функции
     *
     * TODO: метод не был протестирован!
     *
     * @param string $objectType
     * @param string|int|array $ids
     *
     * @return mixed parsed json
     */
    private function getList($objectType, $ids) {
        $url = $this->baseUrl."/".$objectType."s";
        if ($objectType == 'playlist') {
            $url .= "/list";
        }

        $data = array(
            $objectType.'-ids' => $ids
        );

        $response = json_decode($this->post($url, $data))->result;

        return $response;
    }

    public function tracks($trackIds) {
        return $this->getList('track', $trackIds);
    }

    /**
     * TODO: Описание функции
     *
     * TODO: метод не был протестирован!
     *
     * @return mixed parsed json
     */
    public function usersPlaylistsList() {
        $url = $this->baseUrl."/users/".$this->uid()."/playlists/list";

        $response = json_decode($this->get($url))->result;

        return $response;
    }

    /**
     * Получения списка лайков
     *
     * @param string $objectType track, album, artist, playlist
     *
     * @return mixed decoded json
     */
    private function getLikes($objectType) {
        $url = $this->baseUrl."/users/".$this->uid()."/likes/".$objectType."s";

        $response = json_decode($this->get($url))->result;

        if ($objectType == "track") {
            return $response->library;
        }

        return $response;
    }

    public function getLikesTracks() {
        return $this->getLikes('track');
    }

    /**
     * OAuth Device Flow: request user code
     */
    public function deviceCode($deviceId, $deviceName) {
        $data = array(
            'client_id' => $this->CLIENT_ID,
            'device_id' => $deviceId,
            'device_name' => $deviceName
        );
        return json_decode($this->post($this->oauthUrl."/device/code", $data, true));
    }

    /**
     * OAuth Device Flow: exchange device code for token
     */
    public function deviceToken($deviceCode) {
        $data = array(
            'grant_type' => 'device_code',
            'code' => $deviceCode,
            'client_id' => $this->CLIENT_ID,
            'client_secret' => $this->CLIENT_SECRET
        );
        return json_decode($this->post($this->oauthUrl."/token", $data, true));
    }

    private function post($url, $data = null, $ignoreErrors = false) {
        return $this->requestYandexAPI->post($url, $data, $ignoreErrors);
    }

    private function get($url) {
        return $this->requestYandexAPI->get($url);
    }
}

?>