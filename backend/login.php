<?php

session_start();
header("Content-Type: application/json");

require_once "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request."
    ]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

$phone = $data["phone"] ?? "";
$password = $data["password"] ?? "";

if (!is_string($phone) || trim($phone) === "" || !is_string($password) || $password === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Phone and password are required."
    ]);
    exit;
}

$phone = trim($phone);

// Find account
$stmt = $conn->prepare("
    SELECT user_id, full_name, phone, password_hash, is_active
    FROM Account
    WHERE phone = ?
    LIMIT 1
");

$stmt->bind_param("s", $phone);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user || !password_verify($password, $user["password_hash"])) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Incorrect phone number or password."
    ]);
    exit;
}

if (!(bool)$user["is_active"]) {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Your account is inactive."
    ]);
    exit;
}

// Get all assigned roles
$roleStmt = $conn->prepare("
    SELECT role_code
    FROM AccountRole
    WHERE user_id = ?
");

$roleStmt->bind_param("i", $user["user_id"]);
$roleStmt->execute();

$roleResult = $roleStmt->get_result();

$roles = [];

while ($row = $roleResult->fetch_assoc()) {
    $roles[] = $row["role_code"];
}

$roleStmt->close();

if (empty($roles)) {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "No role assigned to this account."
    ]);
    exit;
}

// Select the primary role
$priority = ["COMMITTEE", "WORKER", "RESIDENT"];

$primaryRole = "RESIDENT";

foreach ($priority as $role) {
    if (in_array($role, $roles, true)) {
        $primaryRole = $role;
        break;
    }
}

// Create secure session
session_regenerate_id(true);

$_SESSION["user_id"] = (int)$user["user_id"];
$_SESSION["full_name"] = $user["full_name"];
$_SESSION["phone"] = $user["phone"];
$_SESSION["role"] = $primaryRole;
$_SESSION["roles"] = $roles;

$roleNames = [
    "RESIDENT" => "Resident",
    "COMMITTEE" => "Committee Admin",
    "WORKER" => "Maintenance Worker"
];

echo json_encode([
    "success" => true,
    "message" => "Login successful!",
    "user" => [
        "id" => (int)$user["user_id"],
        "name" => $user["full_name"],
        "phone" => $user["phone"],
        "role" => $primaryRole,
        "roles" => $roles,
        "role_name" => $roleNames[$primaryRole]
    ]
]);

$conn->close();

?>
