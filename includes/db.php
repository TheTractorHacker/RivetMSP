<?php

// DB Connection

$mysqli = mysqli_connect($dbhost, $dbusername, $dbpassword, $database) or die('Database Connection Failed');
require_once __DIR__ . '/db_sql_mode.php';
dbUseAppSqlMode($mysqli);

