<?php
// Konfigurasi Database (Default untuk XAMPP Lokal)
// Jika sudah upload ke InfinityFree, ganti dengan data dari Control Panel InfinityFree:
$host = "localhost";        // Contoh di InfinityFree: "sql123.infinityfree.com"
$user = "root";             // Contoh di InfinityFree: "if0_38123456"
$pass = "";                 // Password vPanel / MySQL InfinityFree
$db   = "db_dukcapil2";     // Contoh di InfinityFree: "if0_38123456_dukcapil"

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Koneksi ke database MySQL gagal: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");
?>