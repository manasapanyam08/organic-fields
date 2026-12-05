
<?php

$host = "localhost";
$dbname = "farm_direct";
$username = "root";
$password = "";

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    http_response_code(500);
    if (strpos($_SERVER["SCRIPT_NAME"] ?? "", "api.php") !== false) {
        header("Content-Type: application/json");
        echo json_encode([
            "success" => false,
            "message" => "Database connection failed."
        ]);
        exit;
    }
    die("Database connection failed.");

}

?>
