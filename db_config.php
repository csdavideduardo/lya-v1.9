<?php

session_start();
header("Access-Control-Allow-Origin: *"); // Permite peticiones de cualquier origen (GitHub Pages)
header("Content-Type: application/json; charset=UTF-8");
error_reporting(0);
ini_set('display_errors', 0);

$servername = "localhost";
$username = "root"; // Usuario por defecto en XAMPP
$password = "";     // Contraseña por defecto en XAMPP
$dbname = "lya_db";

// Crear conexión
$conn = new mysqli($servername, $username, $password, $dbname);

// Verificar conexión
if ($conn->connect_error) {
    http_response_code(500); // Internal Server Error
    echo json_encode([
        'status' => 'error', 
        'message' => 'Error de conexión con la base de datos: ' . $conn->connect_error
    ]);
    exit; // Detiene la ejecución del script
}

// Asegurar que la conexión use UTF-8
$conn->set_charset("utf8mb4");
?>