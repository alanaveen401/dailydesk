<?php

require_once __DIR__ . "/brevo-config.php";

function ensureEmailLogTables(mysqli $conn) {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS daily_email_runs (
            run_date DATE PRIMARY KEY,
            started_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            sent_count INT NOT NULL DEFAULT 0,
            fail_count INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS daily_email_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            email VARCHAR(255) NOT NULL,
            sent_date DATE NOT NULL,
            status VARCHAR(20) NOT NULL,
            error_message TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_user_date (user_id, sent_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function executeBrevoCurl($url, $apiKey, $payloadJson, $verifySsl) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "accept: application/json",
        "content-type: application/json",
        "api-key: " . $apiKey
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payloadJson);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verifySsl);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifySsl ? 2 : 0);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    return [$response, $httpCode, $curlErrno, $curlError];
}

function sendBrevoEmail($toEmail, $toName, $subject, $htmlContent, $textContent) {
    $apiKey = defined("BREVO_API_KEY") ? trim(BREVO_API_KEY) : "";
    $senderEmail = defined("BREVO_SENDER_EMAIL") ? trim(BREVO_SENDER_EMAIL) : "";
    $senderName = defined("BREVO_SENDER_NAME") ? trim(BREVO_SENDER_NAME) : "DailyDesk";

    if ($apiKey === "" || stripos($apiKey, "YOUR_") !== false) {
        return ["ok" => false, "httpCode" => 0, "error" => "BREVO_API_KEY is not configured in brevo-config.php"];
    }
    if ($senderEmail === "" || !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
        return ["ok" => false, "httpCode" => 0, "error" => "BREVO_SENDER_EMAIL is invalid in brevo-config.php"];
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ["ok" => false, "httpCode" => 0, "error" => "Invalid recipient email"];
    }

    $payload = [
        "sender" => [
            "name" => $senderName !== "" ? $senderName : "DailyDesk",
            "email" => $senderEmail
        ],
        "to" => [
            [
                "email" => $toEmail,
                "name" => $toName !== "" ? $toName : $toEmail
            ]
        ],
        "subject" => $subject,
        "htmlContent" => $htmlContent,
        "textContent" => $textContent
    ];

    $url = "https://api.brevo.com/v3/smtp/email";
    $payloadJson = json_encode($payload);
    $sslErrorCodes = [35, 51, 58, 59, 60, 77, 83];

    list($response, $httpCode, $curlErrno, $curlError) = executeBrevoCurl($url, $apiKey, $payloadJson, true);
    if ($response === false && in_array($curlErrno, $sslErrorCodes, true)) {
        list($response, $httpCode, $curlErrno, $curlError) = executeBrevoCurl($url, $apiKey, $payloadJson, false);
    }

    if ($response === false) {
        return ["ok" => false, "httpCode" => 0, "error" => "cURL error ($curlErrno): $curlError"];
    }

    if ($httpCode >= 200 && $httpCode < 300) {
        return ["ok" => true, "httpCode" => $httpCode, "response" => $response];
    }

    $decoded = json_decode($response, true);
    $msg = is_array($decoded) && isset($decoded["message"]) ? $decoded["message"] : $response;
    return ["ok" => false, "httpCode" => $httpCode, "error" => "HTTP $httpCode: $msg"];
}

function getUserDailySummary(mysqli $conn, $userId, $todayDate) {
    $stats = [
        "tasks_total" => 0,
        "tasks_done" => 0,
        "tasks_pending" => 0,
        "wrote_diary_today" => false
    ];

    try {
        $tStmt = $conn->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS done
             FROM tasks
             WHERE user_id = ? AND DATE(created_at) = ?"
        );
        $tStmt->bind_param("is", $userId, $todayDate);
        $tStmt->execute();
        $tRow = $tStmt->get_result()->fetch_assoc();
        $tStmt->close();

        if ($tRow) {
            $stats["tasks_total"] = (int)($tRow["total"] ?? 0);
            $stats["tasks_done"] = (int)($tRow["done"] ?? 0);
            $stats["tasks_pending"] = max(0, $stats["tasks_total"] - $stats["tasks_done"]);
        }
    } catch (Throwable $e) {
        // fall back to default counts
    }

    try {
        $dStmt = $conn->prepare("SELECT id FROM diary WHERE user_id = ? AND entry_date = ? LIMIT 1");
        $dStmt->bind_param("is", $userId, $todayDate);
        $dStmt->execute();
        $stats["wrote_diary_today"] = $dStmt->get_result()->num_rows > 0;
        $dStmt->close();
    } catch (Throwable $e) {
        // fall back to false
    }

    return $stats;
}

function resolveDailyDeskAppUrl() {
    if (defined("DAILY_EMAIL_APP_URL") && trim(DAILY_EMAIL_APP_URL) !== "") {
        return rtrim(trim(DAILY_EMAIL_APP_URL), "/");
    }
    if (!empty($_SERVER["HTTP_HOST"])) {
        $scheme = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
        $dir = rtrim(dirname($_SERVER["SCRIPT_NAME"] ?? "/"), "/\\");
        return $scheme . "://" . $_SERVER["HTTP_HOST"] . $dir;
    }
    return "";
}

function buildDailyReminderEmail($username, $stats, $appUrl) {
    $safeName = htmlspecialchars($username !== "" ? $username : "there", ENT_QUOTES, "UTF-8");
    $todayPretty = date("l, F j, Y");

    if ($stats["tasks_total"] > 0) {
        $taskLineHtml = "You currently have <strong>{$stats['tasks_pending']} pending</strong> and <strong>{$stats['tasks_done']} completed</strong> task(s) for today. Update your task status before wrapping up!";
        $taskLineText = "Tasks Today: {$stats['tasks_pending']} pending, {$stats['tasks_done']} completed. Update your task status before wrapping up.";
    } else {
        $taskLineHtml = "Don't forget to review your to-do list, add today's goals, and update your task status in Task Manager.";
        $taskLineText = "Tasks: Review your to-do list, add today's goals, and update your task status in Task Manager.";
    }

    if (!empty($stats["wrote_diary_today"])) {
        $diaryLineHtml = "Awesome work — you've already written today's diary entry! Feel free to revisit or reflect anytime.";
        $diaryLineText = "Diary: You have already logged today's diary entry. Keep the streak alive!";
    } else {
        $diaryLineHtml = "Take a few quiet minutes to <strong>write today's diary entry</strong>, record your mood, and capture what stood out today.";
        $diaryLineText = "Diary: Take a few minutes to write today's diary entry and record your mood.";
    }

    $ctaHtml = "";
    $ctaText = "";
    if ($appUrl !== "") {
        $safeUrl = htmlspecialchars($appUrl . "/index.html", ENT_QUOTES, "UTF-8");
        $ctaHtml = '<div style="margin-top:24px;text-align:center;">'
            . '<a href="' . $safeUrl . '" style="display:inline-block;background:#2563EB;color:#FFFFFF;text-decoration:none;font-weight:700;padding:12px 24px;border-radius:8px;font-size:14px;">Open DailyDesk</a>'
            . '</div>';
        $ctaText = "\nOpen DailyDesk: " . $appUrl . "/index.html\n";
    }

    $subject = "DailyDesk Daily Reminder — Update Tasks & Write Today's Diary";

    $htmlContent = <<<HTML
<!DOCTYPE html>
<html>
<body style="margin:0;padding:0;background-color:#F0F4FF;font-family:'Segoe UI',Arial,sans-serif;color:#1E293B;">
  <div style="max-width:560px;margin:24px auto;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E2E8F0;box-shadow:0 4px 16px rgba(30,58,138,0.08);">
    <div style="background:linear-gradient(135deg,#1E3A8A,#4a77d4);padding:24px 28px;color:#FFFFFF;">
      <h1 style="margin:0;font-size:24px;">DailyDesk</h1>
      <p style="margin:4px 0 0 0;font-size:13px;color:#DBEAFE;">Your Daily Productivity Check-in &middot; {$todayPretty}</p>
    </div>
    <div style="padding:26px 28px;">
      <p style="margin:0 0 14px 0;font-size:16px;">Hi <strong>{$safeName}</strong>,</p>
      <p style="margin:0 0 18px 0;font-size:14px;line-height:1.6;color:#475569;">
        Here is your daily reminder from <strong>DailyDesk</strong> to stay consistent with your goals today:
      </p>
      <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:16px 18px;margin-bottom:14px;">
        <div style="font-weight:700;color:#1E3A8A;margin-bottom:6px;font-size:14px;">📔 Write Today's Diary Entry</div>
        <div style="font-size:13.5px;line-height:1.6;color:#334155;">{$diaryLineHtml}</div>
      </div>
      <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:16px 18px;margin-bottom:14px;">
        <div style="font-weight:700;color:#1E3A8A;margin-bottom:6px;font-size:14px;">✅ Update Your Task Status</div>
        <div style="font-size:13.5px;line-height:1.6;color:#334155;">{$taskLineHtml}</div>
      </div>
      <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:16px 18px;">
        <div style="font-weight:700;color:#1E3A8A;margin-bottom:6px;font-size:14px;">💰 Money &amp; 📚 Books Check-in</div>
        <div style="font-size:13.5px;line-height:1.6;color:#334155;">
          Log any expenses from today in Money Tracker and update your reading progress in Book Tracker.
        </div>
      </div>
      {$ctaHtml}
    </div>
    <div style="background:#F8FAFC;padding:14px 28px;text-align:center;font-size:12px;color:#94A3B8;border-top:1px solid #E2E8F0;">
      Sent automatically by DailyDesk &middot; Stay organized every day.
    </div>
  </div>
</body>
</html>
HTML;

    $textContent = "Hi " . ($username !== "" ? $username : "there") . ",\n\n"
        . "DailyDesk Reminder for {$todayPretty}:\n\n"
        . "1. {$diaryLineText}\n"
        . "2. {$taskLineText}\n"
        . "3. Money & Books: Log today's expenses and update your reading progress.\n"
        . $ctaText
        . "\n- DailyDesk";

    return [
        "subject" => $subject,
        "html" => $htmlContent,
        "text" => $textContent
    ];
}

function getOutboundPublicIp() {
    $ch = curl_init("https://api.ipify.org");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $ip = curl_exec($ch);
    curl_close($ch);
    $ip = trim((string)$ip);
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}

function runDailyReminderEmails(mysqli $conn, $force = false, $testEmail = "", $testName = "DailyDesk User", $testStats = null) {
    date_default_timezone_set("Asia/Kolkata");
    $today = date("Y-m-d");
    $currentTime = date("H:i");

    ensureEmailLogTables($conn);

    $appUrl = resolveDailyDeskAppUrl();

    // Optional single-recipient test mode
    if ($testEmail !== "") {
        $sampleStats = is_array($testStats) ? $testStats : [
            "tasks_total" => 3,
            "tasks_done" => 1,
            "tasks_pending" => 2,
            "wrote_diary_today" => false
        ];
        $content = buildDailyReminderEmail($testName, $sampleStats, $appUrl);
        $res = sendBrevoEmail($testEmail, $testName, $content["subject"], $content["html"], $content["text"]);
        $serverIp = getOutboundPublicIp();
        return [
            "success" => $res["ok"],
            "mode" => "test",
            "recipient" => $testEmail,
            "httpCode" => $res["httpCode"],
            "serverIp" => $serverIp,
            "response" => $res["response"] ?? null,
            "error" => $res["error"] ?? null
        ];
    }

    $apiKey = defined("BREVO_API_KEY") ? trim(BREVO_API_KEY) : "";
    if ($apiKey === "" || stripos($apiKey, "YOUR_") !== false) {
        return ["success" => false, "skipped" => true, "reason" => "BREVO_API_KEY is not configured yet"];
    }

    $scheduledTime = defined("DAILY_EMAIL_TIME") ? trim(DAILY_EMAIL_TIME) : "22:40";
    if ($scheduledTime === "" && defined("DAILY_EMAIL_HOUR")) {
        $scheduledTime = sprintf("%02d:00", (int)DAILY_EMAIL_HOUR);
    }
    if (!$force && $scheduledTime !== "00:00" && $currentTime < $scheduledTime) {
        return ["success" => true, "skipped" => true, "reason" => "Scheduled for {$scheduledTime} IST (now {$currentTime} IST)"];
    }

    // Atomically claim today's run so concurrent page loads never duplicate emails
    if (!$force) {
        $claim = $conn->prepare("INSERT IGNORE INTO daily_email_runs (run_date, started_at) VALUES (?, NOW())");
        $claim->bind_param("s", $today);
        $claim->execute();
        $claimed = $claim->affected_rows > 0;
        $claim->close();

        if (!$claimed) {
            return ["success" => true, "skipped" => true, "reason" => "Daily emails already processed for {$today}"];
        }
    } else {
        $claim = $conn->prepare("INSERT IGNORE INTO daily_email_runs (run_date, started_at) VALUES (?, NOW())");
        $claim->bind_param("s", $today);
        $claim->execute();
        $claim->close();
    }

    // Fetch all users with an email address
    $uRes = $conn->query("SELECT id, username, email FROM users WHERE email IS NOT NULL AND TRIM(email) <> '' ORDER BY id ASC");
    $users = [];
    while ($row = $uRes->fetch_assoc()) {
        $users[] = $row;
    }

    $sentCount = 0;
    $failCount = 0;
    $skippedCount = 0;
    $errors = [];

    foreach ($users as $user) {
        $uid = (int)$user["id"];
        $uname = trim((string)($user["username"] ?? ""));
        $uemail = trim((string)($user["email"] ?? ""));

        // Skip if this user already received today's reminder
        $chk = $conn->prepare("SELECT status FROM daily_email_logs WHERE user_id = ? AND sent_date = ? LIMIT 1");
        $chk->bind_param("is", $uid, $today);
        $chk->execute();
        $chkRow = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($chkRow && $chkRow["status"] === "sent") {
            $skippedCount++;
            continue;
        }

        $stats = getUserDailySummary($conn, $uid, $today);
        $content = buildDailyReminderEmail($uname, $stats, $appUrl);
        $sendRes = sendBrevoEmail($uemail, $uname, $content["subject"], $content["html"], $content["text"]);

        $status = $sendRes["ok"] ? "sent" : "failed";
        $errText = $sendRes["ok"] ? null : ($sendRes["error"] ?? "Unknown error");

        $logStmt = $conn->prepare(
            "INSERT INTO daily_email_logs (user_id, email, sent_date, status, error_message)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), error_message = VALUES(error_message)"
        );
        $logStmt->bind_param("issss", $uid, $uemail, $today, $status, $errText);
        $logStmt->execute();
        $logStmt->close();

        if ($sendRes["ok"]) {
            $sentCount++;
        } else {
            $failCount++;
            $errors[] = ["email" => $uemail, "error" => $errText];
        }
    }

    $upd = $conn->prepare(
        "UPDATE daily_email_runs
         SET finished_at = NOW(), sent_count = sent_count + ?, fail_count = ?
         WHERE run_date = ?"
    );
    $upd->bind_param("iis", $sentCount, $failCount, $today);
    $upd->execute();
    $upd->close();

    return [
        "success" => $failCount === 0 || $sentCount > 0,
        "date" => $today,
        "totalUsers" => count($users),
        "sent" => $sentCount,
        "failed" => $failCount,
        "skipped" => $skippedCount,
        "errors" => $errors
    ];
}
?>
