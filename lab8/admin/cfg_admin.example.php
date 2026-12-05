<?php

$admin_login = 'UZUPELNIJ_LOGIN';
$admin_hash = 'UZUPELNIJ_SKROT_HASLA';

$host = '127.0.0.1';
$port = 3306;
$baza = 'moja_strona';
$uzytkownik = 'UZUPELNIJ_LOGIN_BAZY';
$haslo = 'UZUPELNIJ_HASLO_BAZY';

$dsn = "mysql:host=$host;port=$port;dbname=$baza;charset=utf8mb4";

$pdo_admin = new PDO($dsn, $uzytkownik, $haslo, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);