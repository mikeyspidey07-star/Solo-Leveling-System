<?php
require_once __DIR__ . '/secrets.php';

function tg(string $method, array $params = []) {
    $ch = curl_init("https://api.telegram.org/bot" . TG_TOKEN . "/$method");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $params,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 35,
    ]);
    $res = curl_exec($ch);
    if ($res === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['ok' => false, 'description' => 'cURL : ' . $err];
    }
    curl_close($ch);
    return json_decode($res, true) ?? ['ok' => false, 'description' => 'Réponse illisible'];
}