<?php

$auth_host = '127.0.0.1';
$auth_port = 3306;
$auth_baza = 'moja_strona';
$auth_uzytkownik = 'lab8_auth';
$auth_haslo = 'USTAW_HASLO';

$auth_dsn = "mysql:host=$auth_host;port=$auth_port;dbname=$auth_baza;charset=utf8mb4";

$pdo_auth = new PDO($auth_dsn, $auth_uzytkownik, $auth_haslo, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);