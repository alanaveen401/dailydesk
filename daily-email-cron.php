<?php

ini_set("display_errors", "0");
error_reporting(E_ALL);
ob_start();

@ignore_user_abort(true);
@set_time_limit(120);

date_default_timezone_set("Asia/Kolkata");

$isCli = (php_sapi_name() === "cli");
if (!$isCli) {
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
}

function cronRespond($payload) {
    if (ob_get_length() !== false) {
        ob_clean();
    }
    echo json_encode($payload);
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    require __DIR__ . "/conn.php";
    require __DIR__ . "/email-service.php";

    if (!isset($conn) || !($conn instanceof mysqli)) {
        cronRespond(["success" => false, "message" => "Database connection failed"]);
    }

    $conn->set_charset("utf8mb4");
    $conn->query("SET time_zone = '+05:00'");

    // Support Home Page "Send Test Email" button (POST JSON)
    $rawInput = !$isCli ? file_get_contents("php://input") : "";
    $postData = $rawInput !== "" ? json_decode($rawInput, true) : null;

    if (is_array($postData) && ($postData["action"] ?? "") === "send_test") {
        $userId = (int)($postData["userId"] ?? 0);
        $customEmail = trim((string)($postData["email"] ?? ""));

        if ($userId <= 0 && $customEmail === "") {
            cronRespond(["success" => false, "message" => "Please log in or enter an email address to test."]);
        }

        $targetEmail = $customEmail;
        $targetName = "DailyDesk User";
        $userStats = null;

        if ($userId > 0) {
            $uStmt = $conn->prepare("SELECT username, email FROM users WHERE id = ? LIMIT 1");
            $uStmt->bind_param("i", $userId);
            $uStmt->execute();
            $uRow = $uStmt->get_result()->fetch_assoc();
            $uStmt->close();

            if ($uRow) {
                $targetName = trim((string)($uRow["username"] ?? "DailyDesk User")) ?: "DailyDesk User";
                if ($targetEmail === "") {
                    $targetEmail = trim((string)($uRow["email"] ?? ""));
                }
                $userStats = getUserDailySummary($conn, $userId, date("Y-m-d"));
            }
        }

        if ($targetEmail === "" || !filter_var($targetEmail, FILTER_VALIDATE_EMAIL)) {
            cronRespond(["success" => false, "message" => "No valid email address found. Please enter one."]);
        }

        $result = runDailyReminderEmails($conn, false, $targetEmail, $targetName, $userStats);
        $conn->close();
        cronRespond($result);
    }

    $isAuto = isset($_GET["auto"]) && $_GET["auto"] === "1";
    $providedKey = $_GET["key"] ?? "";
    $secret = defined("DAILY_EMAIL_SECRET") ? DAILY_EMAIL_SECRET : "";
    $isAuthorizedManual = $isCli || ($secret !== "" && hash_equals($secret, (string)$providedKey));

    if (!$isAuto && !$isAuthorizedManual) {
        http_response_code(403);
        cronRespond(["success" => false, "message" => "Unauthorized"]);
    }

    // Automatic browser-triggered runs never allow force or test mode
    $force = $isAuthorizedManual && isset($_GET["force"]) && $_GET["force"] === "1";
    $testEmail = ($isAuthorizedManual && isset($_GET["test"])) ? trim((string)$_GET["test"]) : "";

    $result = runDailyReminderEmails($conn, $force, $testEmail);
    $conn->close();

    cronRespond($result);
} catch (Throwable $e) {
    cronRespond([
        "success" => false,
        "message" => "Daily email service error: " . $e->getMessage()
    ]);
}
?>
