<?php

session_start();

header("Content-Type: application/json; charset=UTF-8");

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once "db.php";

// JSON response helper
function respond($success, $message, $status = 200, $extra = []) {
    http_response_code($status);

    echo json_encode(array_merge([
        "success" => $success,
        "message" => $message
    ], $extra));

    exit;
}

// POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(false, "Invalid request method.", 405);
}

// Receive JSON data
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    respond(false, "Invalid registration data.", 400);
}

// Read registration details
$name = $data["name"] ?? "";
$phone = $data["phone"] ?? "";
$flat = $data["flat"] ?? "";
$password = $data["password"] ?? "";

// Validate fields
if (
    !is_string($name) || trim($name) === "" ||
    !is_string($phone) || trim($phone) === "" ||
    !is_string($flat) || trim($flat) === "" ||
    !is_string($password) ||
    strlen($password) < 6
) {
    respond(false, "Please provide valid registration details.", 400);
}

$name = trim($name);
$phone = trim($phone);
$flat = trim($flat);

try {

    $conn->begin_transaction();

    // Check duplicate phone number
    $check = $conn->prepare("
        SELECT user_id
        FROM Account
        WHERE phone = ?
    ");

    $check->bind_param("s", $phone);
    $check->execute();

    $check->store_result();

    if ($check->num_rows > 0) {

        $check->close();
        $conn->rollback();

        respond(
            false,
            "This phone number is already registered.",
            409
        );
    }

    $check->close();

    // Secure password hashing
    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    // Insert new account
    $stmt = $conn->prepare("
        INSERT INTO Account
        (full_name, phone, password_hash, house_flat)
        VALUES (?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "ssss",
        $name,
        $phone,
        $passwordHash,
        $flat
    );

    $stmt->execute();

    $userId = $conn->insert_id;

    $stmt->close();

    // Public registration creates Resident accounts only
    $roleCode = "RESIDENT";

    $roleStmt = $conn->prepare("
        INSERT INTO AccountRole
        (user_id, role_code)
        VALUES (?, ?)
    ");

    $roleStmt->bind_param(
        "is",
        $userId,
        $roleCode
    );

    $roleStmt->execute();
    $roleStmt->close();

    // Commit both inserts
    $conn->commit();

    respond(
        true,
        "Registration successful!",
        201,
        ["user_id" => $userId]
    );

} catch (Throwable $e) {

    // Roll back incomplete transaction
    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
        error_log($rollbackError->getMessage());
    }

    // Keep technical errors in PHP logs
    error_log("SocietyCare Registration Error: " . $e->getMessage());

    respond(
        false,
        "Registration failed. Please check the server configuration.",
        500
    );
}

?>
