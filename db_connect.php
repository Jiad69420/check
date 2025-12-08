<?php
$host = 'localhost';
$user = 'root';  // your MySQL username
$pass = '';  // your MySQL password (empty for XAMPP default)
$dbname = 'checker';  // database name

// Create connection
$conn = new mysqli($host, $user, $pass, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>