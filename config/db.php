<?php
/**
 * Database connection settings.
 * Update these 4 values to match your XAMPP / hosting MySQL credentials.
 */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$DB_HOST = 'localhost';
$DB_NAME = 'leavemanagementsystem';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    die('Database connection failed: ' . $e->getMessage() . '. Check config/db.php and make sure the leavemanagementsystem.sql file has been imported.');
}
