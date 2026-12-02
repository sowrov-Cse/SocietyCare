<?php

if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

require_once "db.php";

// New test password
$newPassword = "Test@12345";

// Generate secure password hash
$passwordHash = password_hash(
    $newPassword,
    PASSWORD_DEFAULT
);

// Update only Test Resident (User ID 6)
$stmt = $conn->prepare(
    "UPDATE Account SET password_hash = ? WHERE user_id = ?"
);

$userId = 6;

$stmt->bind_param("si", $passwordHash, $userId);

if ($stmt->execute() && $stmt->affected_rows === 1) {
    echo "Password reset successfully!";
} else {
    echo "Password reset failed. Check User ID 6.";
}

$stmt->close();
$conn->close();

?>
