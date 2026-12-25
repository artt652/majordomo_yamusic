<?php

include_once __DIR__.'/utils.php';

class RequestYandexAPI {

    private $headers = array(
        'X-Yandex-Music-Client: WindowsPhone/3.17',
        'User-Agent: Windows 10',
        //PHP reads the answer until the server closes the connection: with keep-alive
        //every request would wait for the timeout
        'Connection: close'
    );

    private $token;

    /**
     * RequestYandexAPI constructor.
     * @param string $token Уникальный ключ для аутентификации
     */
    public function __construct($token = "") {
        if ($token != "") {
            $this->token = $token;
            array_push($this->headers, 'Authorization: OAuth '.$token);
        }
    }

    public function post($url, $data, $ignoreErrors = false) {
        $msg = $url;
        Logger::message($msg, "request.php", "POST");

        $query = http_build_query($data);

        $opts = array('http' =>
            array(
                'method' => 'POST',
                'header' => $this->headers,
                'content' => $query,
                'ignore_errors' => $ignoreErrors,
                'timeout' => 15
            )
        );
        $context = stream_context_create($opts);

        return file_get_contents($url, false, $context);
    }

    public function get($url) {
        $msg = $url;
        Logger::message($msg, "request.php", "GET");

        $opts = array('http' =>
            array(
                'method' => 'GET',
                'header' => $this->headers,
                'timeout' => 15
            )
        );
        $context = stream_context_create($opts);

        return @file_get_contents($url, false, $context);
    }

    public function getXml($url) {
        $msg = $url;
        Logger::message($msg, "request.php", "GET_XML");

        //As before without the token, but with a timeout (simplexml_load_file waits default_socket_timeout)
        $context = stream_context_create(array('http' => array(
            'method' => 'GET',
            'header' => array('User-Agent: Windows 10', 'Connection: close'),
            'timeout' => 15
        )));
        $xml = @file_get_contents($url, false, $context);
        return ($xml === false || $xml === '') ? false : @simplexml_load_string($xml);
    }

}
