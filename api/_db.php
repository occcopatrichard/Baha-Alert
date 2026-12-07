<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function getDB(): PDO
{
    return db();
}