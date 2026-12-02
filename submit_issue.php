<?php

session_start();

header("Content-Type: application/json");

require_once "db.php";

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method."
    ]);
    exit;
}

// Check authentication
if (empty($_SESSION["user_id"])) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Please log in first."
    ]);
    exit;
}

// Check Resident role
if (!in_array("RESIDENT", $_SESSION["roles"] ?? [], true)) {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Only residents can submit complaints."
    ]);
    exit;
}

// Receive submitted information
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request data."
    ]);
    exit;
}

$title = $data["title"] ?? "";
$description = $data["description"] ?? "";
$categoryId = filter_var($data["category_id"] ?? null, FILTER_VALIDATE_INT);
$locationId = filter_var($data["location_id"] ?? null, FILTER_VALIDATE_INT);
$priority = $data["priority"] ?? "";
$priority = is_string($priority) ? strtoupper(trim($priority)) : "";

$userId = (int) $_SESSION["user_id"];

// Validate information
if (
    !is_string($title) || trim($title) === "" ||
    !is_string($description) || trim($description) === "" ||
    !$categoryId ||
    !$locationId ||
    !in_array($priority, ["LOW", "MEDIUM", "HIGH", "URGENT"], true)
) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Please provide all required information."
    ]);
    exit;
}

$title = trim($title);
$description = trim($description);

if (strlen($title) > 160) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Issue title must be within 160 characters."
    ]);
    exit;
}

try {

    // Verify category
    $checkCategory = $conn->prepare("
        SELECT category_id
        FROM Category
        WHERE category_id = ?
    ");

    $checkCategory->bind_param("i", $categoryId);
    $checkCategory->execute();

    if ($checkCategory->get_result()->num_rows === 0) {
        throw new InvalidArgumentException("Invalid issue category.");
    }

    $checkCategory->close();

    // Verify location
    $checkLocation = $conn->prepare("
        SELECT location_id
        FROM Location
        WHERE location_id = ?
    ");

    $checkLocation->bind_param("i", $locationId);
    $checkLocation->execute();

    if ($checkLocation->get_result()->num_rows === 0) {
        throw new InvalidArgumentException("Invalid location.");
    }

    $checkLocation->close();

    // Start transaction
    $conn->begin_transaction();

    // Generate unique tracking number
    $trackingNumber = "SC-" . date("Y") . "-" .
        strtoupper(bin2hex(random_bytes(4)));

    // Insert issue
    $stmt = $conn->prepare("
        INSERT INTO Issue (
            tracking_no,
            title,
            description,
            reporter_id,
            location_id,
            category_id,
            priority
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "sssiiis",
        $trackingNumber,
        $title,
        $description,
        $userId,
        $locationId,
        $categoryId,
        $priority
    );

    $stmt->execute();

    $issueId = $conn->insert_id;

    $stmt->close();

    // Create initial OPEN progress update
    $progress = $conn->prepare("
        INSERT INTO ProgressUpdate (
            issue_id,
            updated_by,
            status_code,
            note
        )
        VALUES (?, ?, 'OPEN', ?)
    ");

    $note = "Issue submitted by resident.";

    $progress->bind_param(
        "iis",
        $issueId,
        $userId,
        $note
    );

    $progress->execute();
    $progress->close();

    // Save both records together
    $conn->commit();

    echo json_encode([
        "success" => true,
        "message" => "Issue submitted successfully!",
        "tracking_no" => $trackingNumber
    ]);

} catch (InvalidArgumentException $e) {

    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);

} catch (Throwable $e) {

    // Roll back both inserts if anything fails
    $conn->rollback();

    error_log("SocietyCare issue submission error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to submit the issue. Please try again."
    ]);
}

$conn->close();

?>
