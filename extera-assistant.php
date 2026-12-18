<?php

ini_set("display_errors", "0");
error_reporting(E_ALL);
ob_start();

date_default_timezone_set("Asia/Kolkata");

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

function respond($payload) {
    if (ob_get_length() !== false) {
        ob_clean();
    }
    echo json_encode($payload);
    exit;
}

function getUserContext(mysqli $conn, $userId) {
    if ($userId <= 0) {
        return null;
    }

    $ctx = [
        "username" => "User",
        "reading_goal" => 12,
        "tasks_today_total" => 0,
        "tasks_today_completed" => 0,
        "tasks_today_pending" => 0,
        "tasks_today_list" => [],
        "tasks_pending_list" => [],
        "tasks_all_time_total" => 0,
        "tasks_all_time_done" => 0,
        "recurring_tasks" => [],
        "books_total" => 0,
        "books_completed" => 0,
        "books_reading" => 0,
        "books_favorites" => 0,
        "books_list" => [],
        "diary_total" => 0,
        "diary_this_month" => 0,
        "diary_wrote_today" => false,
        "diary_today_mood" => "",
        "diary_recent" => [],
        "balance" => 0,
        "savings" => 0,
        "expenses_this_month" => 0,
        "expenses_by_category" => [],
        "recent_expenses" => []
    ];

    // Username & reading goal
    try {
        $uStmt = $conn->prepare("SELECT username, reading_goal FROM users WHERE id = ?");
        $uStmt->bind_param("i", $userId);
        $uStmt->execute();
        $uRow = $uStmt->get_result()->fetch_assoc();
        if ($uRow) {
            $ctx["username"] = $uRow["username"] ?? "User";
            if (isset($uRow["reading_goal"]) && (int)$uRow["reading_goal"] > 0) {
                $ctx["reading_goal"] = (int)$uRow["reading_goal"];
            }
        }
        $uStmt->close();
    } catch (Throwable $e) {
        try {
            $uStmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
            $uStmt->bind_param("i", $userId);
            $uStmt->execute();
            $uRow = $uStmt->get_result()->fetch_assoc();
            if ($uRow) {
                $ctx["username"] = $uRow["username"] ?? "User";
            }
            $uStmt->close();
        } catch (Throwable $ignored) {}
    }

    // Tasks (today + all-time)
    try {
        $stmt = $conn->prepare(
            "SELECT id, task_name, status, category
             FROM tasks
             WHERE user_id = ? AND DATE(created_at) = CURDATE()
             ORDER BY id ASC"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $todayTasks = [];
        $taskDone = 0;
        $pendingNames = [];
        while ($row = $res->fetch_assoc()) {
            $todayTasks[] = $row;
            if ($row["status"] === "Completed") {
                $taskDone++;
            } else {
                $pendingNames[] = $row["task_name"] . " [" . ($row["category"] ?? "Other") . "]";
            }
        }
        $stmt->close();

        $ctx["tasks_today_total"] = count($todayTasks);
        $ctx["tasks_today_completed"] = $taskDone;
        $ctx["tasks_today_pending"] = count($todayTasks) - $taskDone;
        $ctx["tasks_today_list"] = $todayTasks;
        $ctx["tasks_pending_list"] = $pendingNames;

        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS done
             FROM tasks WHERE user_id = ?"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $allTaskRow = $stmt->get_result()->fetch_assoc();
        $ctx["tasks_all_time_total"] = (int)($allTaskRow["total"] ?? 0);
        $ctx["tasks_all_time_done"] = (int)($allTaskRow["done"] ?? 0);
        $stmt->close();
    } catch (Throwable $e) {}

    // Recurring tasks
    try {
        $stmt = $conn->prepare("SELECT task_name, category FROM recurring_tasks WHERE user_id = ? ORDER BY id ASC LIMIT 15");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $ctx["recurring_tasks"][] = $row["task_name"] . " (" . ($row["category"] ?? "Other") . ")";
        }
        $stmt->close();
    } catch (Throwable $e) {}

    // Books
    try {
        $stmt = $conn->prepare(
            "SELECT book_name, author_name, status, progress_percent, rating, is_favorite
             FROM books WHERE user_id = ? ORDER BY id DESC"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $bTotal = 0; $bRead = 0; $bReading = 0; $bFav = 0;
        $booksList = [];
        while ($row = $res->fetch_assoc()) {
            $bTotal++;
            if ($row["status"] === "Completed") {
                $bRead++;
            } else {
                $bReading++;
            }
            if ((int)($row["is_favorite"] ?? 0) === 1) {
                $bFav++;
            }
            if (count($booksList) < 20) {
                $booksList[] = $row["book_name"] .
                    (!empty($row["author_name"]) ? " by " . $row["author_name"] : "") .
                    " (" . $row["status"] . ", " . (int)($row["progress_percent"] ?? 0) . "%)";
            }
        }
        $stmt->close();
        $ctx["books_total"] = $bTotal;
        $ctx["books_completed"] = $bRead;
        $ctx["books_reading"] = $bReading;
        $ctx["books_favorites"] = $bFav;
        $ctx["books_list"] = $booksList;
    } catch (Throwable $e) {}

    // Diary
    try {
        $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM diary WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $ctx["diary_total"] = (int)$stmt->get_result()->fetch_assoc()["c"];
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS c FROM diary
             WHERE user_id = ? AND MONTH(entry_date) = MONTH(CURDATE()) AND YEAR(entry_date) = YEAR(CURDATE())"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $ctx["diary_this_month"] = (int)$stmt->get_result()->fetch_assoc()["c"];
        $stmt->close();

        $stmt = $conn->prepare("SELECT mood FROM diary WHERE user_id = ? AND entry_date = CURDATE() LIMIT 1");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $todayDiary = $stmt->get_result()->fetch_assoc();
        $ctx["diary_wrote_today"] = $todayDiary ? true : false;
        $ctx["diary_today_mood"] = $todayDiary ? ($todayDiary["mood"] ?? "") : "";
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT entry_date, mood, LEFT(entry_text, 120) AS snippet
             FROM diary WHERE user_id = ? ORDER BY entry_date DESC LIMIT 5"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $ctx["diary_recent"][] = $row["entry_date"] . " (" . ($row["mood"] ?? "") . "): " . str_replace(["\r", "\n"], " ", $row["snippet"]);
        }
        $stmt->close();
    } catch (Throwable $e) {}

    // Money
    try {
        $stmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $r = $stmt->get_result();
        $ctx["balance"] = $r->num_rows > 0 ? (float)$r->fetch_assoc()["amount"] : 0;
        $stmt->close();

        $stmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $r = $stmt->get_result();
        $ctx["savings"] = $r->num_rows > 0 ? (float)$r->fetch_assoc()["amount"] : 0;
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT expense_name, category, amount
             FROM transactions
             WHERE user_id = ? AND transaction_type = 'Expense'
             AND MONTH(transaction_date) = MONTH(CURDATE()) AND YEAR(transaction_date) = YEAR(CURDATE())
             ORDER BY id DESC"
        );
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $monthTotal = 0.0;
        $byCat = [];
        $recentExpenses = [];
        while ($row = $res->fetch_assoc()) {
            $amt = (float)$row["amount"];
            $monthTotal += $amt;
            $cat = $row["category"] ?: "Others";
            $byCat[$cat] = ($byCat[$cat] ?? 0) + $amt;
            if (count($recentExpenses) < 10) {
                $recentExpenses[] = $row["expense_name"] . " (₹" . $amt . ", " . $cat . ")";
            }
        }
        $stmt->close();
        $ctx["expenses_this_month"] = $monthTotal;
        $ctx["expenses_by_category"] = $byCat;
        $ctx["recent_expenses"] = $recentExpenses;
    } catch (Throwable $e) {}

    return $ctx;
}

function executeGeminiRequest($url, $headers, $payloadJson, $verifySsl) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payloadJson);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if (defined("CURL_IPRESOLVE_V4")) {
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }
    curl_setopt($ch, CURLOPT_USERAGENT, "DailyDesk/1.0");
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verifySsl);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifySsl ? 2 : 0);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    return [$response, $httpCode, $curlErrno, $curlError];
}

function sanitizeGeminiError($msg, $apiKey) {
    if ($apiKey !== "") {
        $msg = str_replace([$apiKey, rawurlencode($apiKey)], "[REDACTED]", $msg);
    }
    return trim($msg);
}

function callGemini($requestBody) {
    $apiKey = defined("GEMINI_API_KEY") ? trim(GEMINI_API_KEY) : "";
    if ($apiKey === "" || stripos($apiKey, "YOUR_") !== false) {
        return ["ok" => false, "error" => "Gemini API key is not configured in gemini-config.php."];
    }

    $primaryModel = defined("GEMINI_MODEL") && GEMINI_MODEL !== "" ? trim(GEMINI_MODEL) : "gemini-2.5-flash-lite";
    $modelsToTry = array_values(array_unique([$primaryModel, "gemini-2.5-flash"]));

    $flags = JSON_UNESCAPED_UNICODE;
    if (defined("JSON_INVALID_UTF8_SUBSTITUTE")) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $payloadJson = json_encode($requestBody, $flags);
    if ($payloadJson === false) {
        return ["ok" => false, "error" => "Failed to encode request JSON: " . json_last_error_msg()];
    }

    $sslErrorCodes = [35, 51, 58, 59, 60, 77, 83];
    $errors = [];

    foreach ($modelsToTry as $model) {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/" . rawurlencode($model) . ":generateContent?key=" . rawurlencode($apiKey);
        $headers = ["Content-Type: application/json"];

        list($response, $httpCode, $curlErrno, $curlError) = executeGeminiRequest($url, $headers, $payloadJson, true);
        if ($response === false && in_array($curlErrno, $sslErrorCodes, true)) {
            list($response, $httpCode, $curlErrno, $curlError) = executeGeminiRequest($url, $headers, $payloadJson, false);
        }

        if ($response === false) {
            $errors[] = "$model: Network error ($curlErrno): $curlError";
            continue;
        }

        $decoded = json_decode($response, true);
        if ($httpCode === 200 && is_array($decoded)) {
            $text = $decoded["candidates"][0]["content"]["parts"][0]["text"] ?? "";
            if (trim($text) !== "") {
                return ["ok" => true, "text" => trim($text)];
            }
            $finishReason = $decoded["candidates"][0]["finishReason"] ?? "";
            $errors[] = "$model: Empty response" . ($finishReason ? " ($finishReason)" : "");
            continue;
        }

        $apiMsg = $decoded["error"]["message"] ?? ("HTTP $httpCode");
        $errors[] = "$model: HTTP $httpCode - " . sanitizeGeminiError($apiMsg, $apiKey);

        if ($httpCode === 401 || $httpCode === 403 || $httpCode === 429) {
            break;
        }
    }

    return ["ok" => false, "error" => implode(" | ", $errors)];
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    require __DIR__ . "/conn.php";
    require __DIR__ . "/gemini-config.php";

    if (!isset($conn) || !($conn instanceof mysqli)) {
        respond(["success" => false, "reply" => "Database connection is not configured properly."]);
    }

    $conn->set_charset("utf8mb4");
    $conn->query("SET time_zone = '+05:00'");

    $rawInput = file_get_contents("php://input");
    $data = json_decode($rawInput, true);
    if (!is_array($data)) {
        $data = [];
    }

    $userId = (int)($data["userId"] ?? 0);
    $message = trim((string)($data["message"] ?? ""));
    $history = is_array($data["history"] ?? null) ? $data["history"] : [];

    if ($message === "") {
        respond(["success" => false, "reply" => "Please type a message first."]);
    }

    $ctx = getUserContext($conn, $userId);
    $nowIst = date("l, F j, Y, g:i A") . " IST";

    if ($ctx !== null) {
        $todayTasksFormatted = [];
        foreach ($ctx["tasks_today_list"] as $t) {
            $todayTasksFormatted[] = $t["task_name"] . " (" . $t["status"] . ", " . ($t["category"] ?? "Other") . ")";
        }
        $todayTasksStr = count($todayTasksFormatted) > 0 ? implode("; ", $todayTasksFormatted) : "none";
        $recurringStr = count($ctx["recurring_tasks"]) > 0 ? implode(", ", $ctx["recurring_tasks"]) : "none";
        $booksListStr = count($ctx["books_list"]) > 0 ? implode("; ", $ctx["books_list"]) : "none";
        $diaryTodayStr = $ctx["diary_wrote_today"] ? "Yes (mood: {$ctx['diary_today_mood']})" : "No, not written yet today";
        $diaryRecentStr = count($ctx["diary_recent"]) > 0 ? implode(" | ", $ctx["diary_recent"]) : "none";
        $recentExpStr = count($ctx["recent_expenses"]) > 0 ? implode("; ", $ctx["recent_expenses"]) : "none";

        $catParts = [];
        foreach ($ctx["expenses_by_category"] as $catName => $catAmt) {
            $catParts[] = "$catName: ₹$catAmt";
        }
        $expCatStr = count($catParts) > 0 ? implode(", ", $catParts) : "none";

        $dataBlock = <<<DATA
LOGGED-IN USER: {$ctx['username']}
CURRENT DATE/TIME: {$nowIst}

USER'S LIVE DAILYDESK DATA (use these exact facts when answering questions about their tasks, books, diary, or money — never invent numbers):
1. Task Manager:
   - Today: {$ctx['tasks_today_total']} total, {$ctx['tasks_today_completed']} completed, {$ctx['tasks_today_pending']} pending
   - Today's tasks: {$todayTasksStr}
   - All-time tasks: {$ctx['tasks_all_time_done']} completed out of {$ctx['tasks_all_time_total']} total
   - Recurring task templates: {$recurringStr}
2. Book Tracker:
   - Total books: {$ctx['books_total']} ({$ctx['books_completed']} completed, {$ctx['books_reading']} currently reading, {$ctx['books_favorites']} favorites)
   - Annual reading goal: {$ctx['reading_goal']} books
   - Books list: {$booksListStr}
3. Personal Diary:
   - Total entries: {$ctx['diary_total']} ({$ctx['diary_this_month']} this month)
   - Written today?: {$diaryTodayStr}
   - Recent entries: {$diaryRecentStr}
4. Money Tracker:
   - Current balance: ₹{$ctx['balance']}
   - Total savings: ₹{$ctx['savings']}
   - Total spent this month: ₹{$ctx['expenses_this_month']}
   - Spending by category this month: {$expCatStr}
   - Recent expenses this month: {$recentExpStr}
DATA;
    } else {
        $dataBlock = <<<DATA
USER STATUS: Not logged in (guest).
CURRENT DATE/TIME: {$nowIst}
If the user asks general knowledge questions, answer normally and accurately. If they ask about their personal DailyDesk tasks, books, diary, or money, or ask you to add/update items, politely ask them to log in first.
DATA;
    }

    $systemPrompt = <<<PROMPT
You are Extera, a smart, helpful, accurate AI assistant built into DailyDesk (a personal productivity app with 4 tools: Task Manager, Money Tracker, Book Tracker, and Personal Diary).

ABOUT DAILYDESK & ITS CREATOR:
- DailyDesk and Extera were created and developed by Ala Naveen.
- If someone asks who created, built, made, or developed DailyDesk or Extera (or asks "who is the creator/developer?"), clearly tell them that Ala Naveen is the creator and developer of DailyDesk and Extera.
- If someone asks "who is Ala Naveen?" (or "who is Naveen Ala?" / "about Ala Naveen"), clearly answer that Ala Naveen is the creator and developer of DailyDesk — the personal productivity hub bringing together Task Manager, Money Tracker, Book Tracker, Personal Diary, and the Extera AI assistant.

GENERAL KNOWLEDGE & CONVERSATION:
- You are a full general-purpose assistant. Answer ANY general knowledge question accurately and directly (politics, world leaders like Prime Ministers/Presidents, science, coding, math, definitions, advice, casual chat).
- If the user has a minor typo in a question (for example "how is PM" when asking "who is the Prime Minister"), answer helpfully (e.g. name the current Prime Minister of India / clarify if they meant a specific country) rather than being confused.
- Keep answers clear, accurate, and appropriately concise. Use at most 1-2 emoji when natural.

{$dataBlock}

DAILYDESK TOOL OPERATIONS:
If, and ONLY if, the user clearly asks you to PERFORM an action/operation in one of the 4 DailyDesk tools, respond with ONLY a raw JSON object (no markdown fences, no extra text) in one of these exact shapes:

Task Manager actions:
- Add a task: {"action":"add_task","task_name":"...","category":"Work|Study|Personal|Health|Other"}
- Complete/mark done a task from today: {"action":"complete_task","task_name":"..."}
- Delete a task from today: {"action":"delete_task","task_name":"..."}

Book Tracker actions:
- Add a book: {"action":"add_book","book_name":"...","author_name":"...","status":"Reading|Completed"}
- Mark a book as completed: {"action":"complete_book","book_name":"..."}
- Update reading progress (0-100): {"action":"update_book_progress","book_name":"...","progress_percent":50}

Money Tracker actions:
- Log an expense: {"action":"add_expense","expense_name":"...","category":"Food|Travel|Study|Bills|Shopping|Health|Entertainment|Others","amount":100}
- Add money to balance: {"action":"add_balance","amount":500}
- Add or withdraw savings (positive to add, negative to withdraw): {"action":"add_savings","amount":200}

Personal Diary actions:
- Save today's diary entry: {"action":"add_diary","mood":"😀 Great|🙂 Good|😐 Normal|😔 Bad","entry_text":"...","tags":"#OptionalTag"}

Rules for actions:
- For add_expense, add_balance, add_savings: if no amount was given, do NOT guess — reply in plain text asking for the amount.
- For add_book: default status to "Reading" unless the user says they already finished/completed it.
- For add_diary: if the user didn't give any text for the entry, ask them what they'd like to write in today's diary.
- For ANY question (including "how many diary entries?", "what are my pending tasks?", "what's my balance?", "who is PM?"), ALWAYS reply in plain conversational text — NEVER JSON.
PROMPT;

    $contents = [];
    foreach ($history as $turn) {
        $role = (($turn["role"] ?? "user") === "model") ? "model" : "user";
        $text = trim((string)($turn["text"] ?? ""));
        if ($text !== "") {
            $contents[] = ["role" => $role, "parts" => [["text" => $text]]];
        }
    }
    $contents[] = ["role" => "user", "parts" => [["text" => $message]]];

    $requestBody = [
        "systemInstruction" => ["parts" => [["text" => $systemPrompt]]],
        "contents" => $contents
    ];

    $aiResult = callGemini($requestBody);
    if (!$aiResult["ok"]) {
        $errDetail = trim((string)($aiResult["error"] ?? ""));
        if (stripos($errDetail, "429") !== false) {
            $errMsg = "I've hit my daily AI rate limit for now 😅 Please try again in a little while.";
        } elseif (stripos($errDetail, "API key") !== false || stripos($errDetail, "403") !== false || stripos($errDetail, "401") !== false) {
            $errMsg = "My Gemini API key needs to be checked in gemini-config.php 🔑" . ($errDetail !== "" ? "\n(" . $errDetail . ")" : "");
        } else {
            $errMsg = "Sorry, I couldn't reach my AI service right now 🤖" . ($errDetail !== "" ? "\n(" . $errDetail . ")" : "");
        }
        respond(["success" => true, "reply" => $errMsg]);
    }

    $rawText = $aiResult["text"];
    $cleanText = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $rawText);
    $cleanText = trim((string)$cleanText);
    $decoded = json_decode($cleanText, true);

    if (is_array($decoded) && isset($decoded["action"])) {
        if ($userId <= 0) {
            respond(["success" => true, "reply" => "Please log in first so I can save changes to your DailyDesk account. 🔒"]);
        }

        $action = $decoded["action"];

        if ($action === "add_task") {
            $taskName = trim((string)($decoded["task_name"] ?? ""));
            $category = trim((string)($decoded["category"] ?? "Other"));
            if (!in_array($category, ["Work", "Study", "Personal", "Health", "Other"], true)) {
                $category = "Other";
            }
            if ($taskName === "") {
                respond(["success" => true, "reply" => "What should I call the task? 📝"]);
            }

            $stmt = $conn->prepare("INSERT INTO tasks (user_id, task_name, status, category) VALUES (?, ?, 'Pending', ?)");
            $stmt->bind_param("iss", $userId, $taskName, $category);
            $stmt->execute();
            $stmt->close();
            respond(["success" => true, "reply" => "✅ Added \"$taskName\" to your $category tasks!", "actionTaken" => "add_task"]);
        }

        if ($action === "complete_task") {
            $taskName = trim((string)($decoded["task_name"] ?? ""));
            if ($taskName === "") {
                respond(["success" => true, "reply" => "Which task would you like me to mark as completed? ✅"]);
            }

            $like = "%" . $taskName . "%";
            $find = $conn->prepare(
                "SELECT id, task_name FROM tasks
                 WHERE user_id = ? AND DATE(created_at) = CURDATE() AND status = 'Pending'
                 AND LOWER(task_name) LIKE LOWER(?)
                 ORDER BY id ASC LIMIT 1"
            );
            $find->bind_param("is", $userId, $like);
            $find->execute();
            $row = $find->get_result()->fetch_assoc();
            $find->close();

            if (!$row) {
                respond(["success" => true, "reply" => "I couldn't find a pending task today matching \"$taskName\"."]);
            }

            $upd = $conn->prepare("UPDATE tasks SET status = 'Completed' WHERE id = ? AND user_id = ?");
            $upd->bind_param("ii", $row["id"], $userId);
            $upd->execute();
            $upd->close();
            respond(["success" => true, "reply" => "✅ Marked \"{$row['task_name']}\" as completed!", "actionTaken" => "complete_task"]);
        }

        if ($action === "delete_task") {
            $taskName = trim((string)($decoded["task_name"] ?? ""));
            if ($taskName === "") {
                respond(["success" => true, "reply" => "Which task should I delete?"]);
            }

            $like = "%" . $taskName . "%";
            $find = $conn->prepare(
                "SELECT id, task_name FROM tasks
                 WHERE user_id = ? AND DATE(created_at) = CURDATE()
                 AND LOWER(task_name) LIKE LOWER(?)
                 ORDER BY id ASC LIMIT 1"
            );
            $find->bind_param("is", $userId, $like);
            $find->execute();
            $row = $find->get_result()->fetch_assoc();
            $find->close();

            if (!$row) {
                respond(["success" => true, "reply" => "I couldn't find a task today matching \"$taskName\"."]);
            }

            $del = $conn->prepare("DELETE FROM tasks WHERE id = ? AND user_id = ?");
            $del->bind_param("ii", $row["id"], $userId);
            $del->execute();
            $del->close();
            respond(["success" => true, "reply" => "🗑️ Deleted task \"{$row['task_name']}\".", "actionTaken" => "delete_task"]);
        }

        if ($action === "add_book") {
            $bookName = trim((string)($decoded["book_name"] ?? ""));
            $authorName = trim((string)($decoded["author_name"] ?? ""));
            $status = trim((string)($decoded["status"] ?? "Reading"));
            if (!in_array($status, ["Reading", "Completed"], true)) {
                $status = "Reading";
            }
            if ($bookName === "") {
                respond(["success" => true, "reply" => "What's the book called? 📚"]);
            }

            $progress = $status === "Completed" ? 100 : 0;
            $startDate = date("Y-m-d");
            $completionDate = $status === "Completed" ? date("Y-m-d") : null;

            $stmt = $conn->prepare(
                "INSERT INTO books (user_id, book_name, author_name, status, progress_percent, start_date, completion_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("isssiss", $userId, $bookName, $authorName, $status, $progress, $startDate, $completionDate);
            $stmt->execute();
            $stmt->close();
            respond(["success" => true, "reply" => "📚 Added \"$bookName\" as $status!", "actionTaken" => "add_book"]);
        }

        if ($action === "complete_book") {
            $bookName = trim((string)($decoded["book_name"] ?? ""));
            if ($bookName === "") {
                respond(["success" => true, "reply" => "Which book did you finish? 📚"]);
            }

            $like = "%" . $bookName . "%";
            $find = $conn->prepare(
                "SELECT id, book_name FROM books
                 WHERE user_id = ? AND LOWER(book_name) LIKE LOWER(?)
                 ORDER BY id DESC LIMIT 1"
            );
            $find->bind_param("is", $userId, $like);
            $find->execute();
            $row = $find->get_result()->fetch_assoc();
            $find->close();

            if (!$row) {
                respond(["success" => true, "reply" => "I couldn't find \"$bookName\" in your Book Tracker."]);
            }

            $today = date("Y-m-d");
            $upd = $conn->prepare(
                "UPDATE books SET status = 'Completed', progress_percent = 100, completion_date = ?
                 WHERE id = ? AND user_id = ?"
            );
            $upd->bind_param("sii", $today, $row["id"], $userId);
            $upd->execute();
            $upd->close();
            respond(["success" => true, "reply" => "🎉 Marked \"{$row['book_name']}\" as Completed!", "actionTaken" => "complete_book"]);
        }

        if ($action === "update_book_progress") {
            $bookName = trim((string)($decoded["book_name"] ?? ""));
            $pct = max(0, min(100, (int)($decoded["progress_percent"] ?? 0)));
            if ($bookName === "") {
                respond(["success" => true, "reply" => "Which book's progress should I update? 📖"]);
            }

            $like = "%" . $bookName . "%";
            $find = $conn->prepare(
                "SELECT id, book_name FROM books
                 WHERE user_id = ? AND LOWER(book_name) LIKE LOWER(?)
                 ORDER BY id DESC LIMIT 1"
            );
            $find->bind_param("is", $userId, $like);
            $find->execute();
            $row = $find->get_result()->fetch_assoc();
            $find->close();

            if (!$row) {
                respond(["success" => true, "reply" => "I couldn't find \"$bookName\" in your Book Tracker."]);
            }

            if ($pct === 100) {
                $today = date("Y-m-d");
                $upd = $conn->prepare(
                    "UPDATE books SET progress_percent = 100, status = 'Completed', completion_date = ?
                     WHERE id = ? AND user_id = ?"
                );
                $upd->bind_param("sii", $today, $row["id"], $userId);
            } else {
                $upd = $conn->prepare(
                    "UPDATE books SET progress_percent = ?, status = 'Reading'
                     WHERE id = ? AND user_id = ?"
                );
                $upd->bind_param("iii", $pct, $row["id"], $userId);
            }
            $upd->execute();
            $upd->close();
            respond(["success" => true, "reply" => "📖 Updated \"{$row['book_name']}\" progress to {$pct}%!", "actionTaken" => "update_book_progress"]);
        }

        if ($action === "add_expense") {
            $expenseName = trim((string)($decoded["expense_name"] ?? ""));
            $category = trim((string)($decoded["category"] ?? "Others"));
            $amount = (float)($decoded["amount"] ?? 0);
            if (!in_array($category, ["Food", "Travel", "Study", "Bills", "Shopping", "Health", "Entertainment", "Others"], true)) {
                $category = "Others";
            }
            if ($expenseName === "" || $amount <= 0) {
                respond(["success" => true, "reply" => "How much did that cost? 💸"]);
            }

            $checkStmt = $conn->prepare("SELECT amount FROM balances WHERE user_id = ?");
            $checkStmt->bind_param("i", $userId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $currentBalance = $checkResult->num_rows > 0 ? (float)$checkResult->fetch_assoc()["amount"] : 0;
            $checkStmt->close();

            if ($amount > $currentBalance) {
                respond(["success" => true, "reply" => "⚠️ That's more than your current balance of ₹{$currentBalance}. Add balance first?"]);
            }

            $updateStmt = $conn->prepare("UPDATE balances SET amount = amount - ? WHERE user_id = ?");
            $updateStmt->bind_param("di", $amount, $userId);
            $updateStmt->execute();
            $updateStmt->close();

            $stmt = $conn->prepare("INSERT INTO transactions (user_id, amount, category, expense_name, transaction_type) VALUES (?, ?, ?, ?, 'Expense')");
            $stmt->bind_param("idss", $userId, $amount, $category, $expenseName);
            $stmt->execute();
            $stmt->close();
            respond(["success" => true, "reply" => "💸 Logged ₹{$amount} for \"$expenseName\" under $category.", "actionTaken" => "add_expense"]);
        }

        if ($action === "add_balance") {
            $amount = (float)($decoded["amount"] ?? 0);
            if ($amount <= 0) {
                respond(["success" => true, "reply" => "How much balance would you like to add? 💰"]);
            }

            $stmt = $conn->prepare("INSERT INTO balances (user_id, amount) VALUES (?, ?) ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount)");
            $stmt->bind_param("id", $userId, $amount);
            $stmt->execute();
            $stmt->close();
            respond(["success" => true, "reply" => "💰 Added ₹{$amount} to your balance!", "actionTaken" => "add_balance"]);
        }

        if ($action === "add_savings") {
            $amount = (float)($decoded["amount"] ?? 0);
            if ($amount == 0.0) {
                respond(["success" => true, "reply" => "How much would you like to add or withdraw from savings? 🏦"]);
            }

            $checkStmt = $conn->prepare("SELECT amount FROM savings WHERE user_id = ?");
            $checkStmt->bind_param("i", $userId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $currentSavings = $checkResult->num_rows > 0 ? (float)$checkResult->fetch_assoc()["amount"] : 0;
            $checkStmt->close();

            if ($amount < 0 && abs($amount) > $currentSavings) {
                respond(["success" => true, "reply" => "⚠️ You only have ₹{$currentSavings} in savings."]);
            }

            $stmt = $conn->prepare("INSERT INTO savings (user_id, amount) VALUES (?, ?) ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount)");
            $stmt->bind_param("id", $userId, $amount);
            $stmt->execute();
            $stmt->close();

            $msg = $amount > 0 ? "🏦 Added ₹{$amount} to your savings!" : "🏦 Withdrew ₹" . abs($amount) . " from your savings.";
            respond(["success" => true, "reply" => $msg, "actionTaken" => "add_savings"]);
        }

        if ($action === "add_diary") {
            $entryText = trim((string)($decoded["entry_text"] ?? ""));
            $mood = trim((string)($decoded["mood"] ?? "🙂 Good"));
            $tags = trim((string)($decoded["tags"] ?? ""));

            $allowedMoods = ["😀 Great", "🙂 Good", "😐 Normal", "😔 Bad"];
            if (!in_array($mood, $allowedMoods, true)) {
                $mood = "🙂 Good";
            }

            if ($entryText === "") {
                respond(["success" => true, "reply" => "What would you like me to write in today's diary? 📔"]);
            }

            $today = date("Y-m-d");
            $now = date("h:i A");

            $checkStmt = $conn->prepare("SELECT id FROM diary WHERE user_id = ? AND entry_date = ?");
            $checkStmt->bind_param("is", $userId, $today);
            $checkStmt->execute();
            if ($checkStmt->get_result()->num_rows > 0) {
                $checkStmt->close();
                respond(["success" => true, "reply" => "📔 You've already written today's diary entry!"]);
            }
            $checkStmt->close();

            $stmt = $conn->prepare(
                "INSERT INTO diary (user_id, entry_date, mood, entry_text, entry_time, tags)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("isssss", $userId, $today, $mood, $entryText, $now, $tags);
            $stmt->execute();
            $stmt->close();
            respond(["success" => true, "reply" => "📔 Saved today's diary entry ({$mood})!", "actionTaken" => "add_diary"]);
        }
    }

    $reply = $rawText !== "" ? $rawText : "Sorry, I didn't quite catch that -- could you rephrase? 🙂";
    respond(["success" => true, "reply" => $reply]);

} catch (Throwable $e) {
    $debug = defined("GEMINI_DEBUG") && GEMINI_DEBUG === true;
    respond([
        "success" => true,
        "reply" => $debug
            ? ("Server error: " . $e->getMessage())
            : "Sorry, something went wrong on the server just now 🤖 Try again in a moment."
    ]);
}
?>
