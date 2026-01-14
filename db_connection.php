<?php
$pdo = new PDO(
    'mysql:host=localhost;port=8889;dbname=steam_market;charset=utf8',
    'root',
    'root',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);