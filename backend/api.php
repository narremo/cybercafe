<?php
header("Content-Type: application/json; charset=UTF-8");

function respond($payload, $status = 200)
{
    http_response_code($status);
    echo json_encode($payload);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

$action = $_GET['action'] ?? '';
$get_actions = [
    'get_session', 'get_reports', 'get_terminals', 'get_customers', 'get_print_orders',
    'get_admin_data', 'get_services', 'get_customer_history'
];
$post_actions = [
    'login',
    'logout',
    'register_attendant',
    'register_customer',
    'set_attendant_status',
    'update_customer',
    'set_customer_status',
    'create_terminal',
    'update_terminal',
    'save_service',
    'record_service_sale',
    'top_up_customer',
    'start_session',
    'terminate_session',
    'print_order',
    'update_print_order'
];

if (!in_array($action, array_merge($get_actions, $post_actions), true)) {
    respond(["status" => "error", "message" => "Unknown API action."], 404);
}

$expected_method = in_array($action, $get_actions, true) ? 'GET' : 'POST';
if ($_SERVER['REQUEST_METHOD'] !== $expected_method) {
    header("Allow: " . $expected_method . ", OPTIONS");
    respond(["status" => "error", "message" => "Method not allowed."], 405);
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

if ($action === 'get_session') {
    if (
        empty($_SESSION['user_id'])
        || !in_array($_SESSION['role'] ?? '', ['admin', 'attendant', 'customer'], true)
        || !isset($_SESSION['user'])
        || !is_array($_SESSION['user'])
    ) {
        $_SESSION = [];
        session_regenerate_id(true);
        respond(["status" => "success", "authenticated" => false]);
    }

    respond([
        "status" => "success",
        "authenticated" => true,
        "role" => $_SESSION['role'],
        "user" => $_SESSION['user']
    ]);
}

$required_roles = [
    'get_reports' => 'admin',
    'get_admin_data' => 'admin',
    'register_attendant' => 'admin',
    'set_attendant_status' => 'admin',
    'create_terminal' => 'admin',
    'update_terminal' => 'admin',
    'save_service' => 'admin',
    'get_terminals' => 'attendant',
    'get_customers' => 'attendant',
    'get_print_orders' => 'attendant',
    'get_services' => 'attendant',
    'get_customer_history' => 'attendant',
    'register_customer' => 'attendant',
    'set_customer_status' => 'attendant',
    'update_customer' => 'attendant',
    'record_service_sale' => 'attendant',
    'top_up_customer' => 'attendant',
    'start_session' => 'attendant',
    'terminate_session' => 'attendant',
    'update_print_order' => 'attendant',
    'print_order' => 'customer'
];

if ($action !== 'login' && $action !== 'logout') {
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        respond(["status" => "error", "message" => "Please sign in to continue."], 401);
    }
    if (isset($required_roles[$action]) && $_SESSION['role'] !== $required_roles[$action]) {
        respond(["status" => "error", "message" => "You do not have permission to perform this action."], 403);
    }
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
    }
    session_destroy();
    respond(["status" => "success", "message" => "Signed out successfully."]);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $db_host = getenv('DB_HOST') ?: 'localhost';
    $db_user = getenv('DB_USER') ?: 'root';
    $db_password = getenv('DB_PASSWORD') ?: '';
    $db_name = getenv('DB_NAME') ?: 'cybercafe_db';
    $db_port = (int) (getenv('DB_PORT') ?: 3307);

    $conn = new mysqli($db_host, $db_user, $db_password, $db_name, $db_port);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $error) {
    error_log("Database connection failed: " . $error->getMessage());
    $message = strpos($error->getMessage(), 'caching_sha2_password') !== false
        ? "The MySQL server requires caching_sha2_password, which this PHP client does not support. Start the MariaDB server bundled with XAMPP, or update XAMPP/PHP to a version compatible with your MySQL server."
        : "Database connection failed. Start MySQL in XAMPP, check your database host and port, and import backend/cybercafe_db.sql.";
    respond(["status" => "error", "message" => $message], 500);
}

$decoded_data = json_decode(file_get_contents("php://input"), true);
$data = is_array($decoded_data) ? $decoded_data : $_POST;

try {
switch ($action) {
    case 'login':
        $role = $data['role'] ?? '';
        $username = trim($data['username'] ?? '');
        $password = trim($data['password'] ?? '');

        if ($role === '' || $username === '' || $password === '') {
            respond(["status" => "error", "message" => "All fields are required."]);
        }

        if ($role === 'admin') {
            $stmt = $conn->prepare("SELECT admin_id, full_name, username, password_hash FROM admins WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if ($row && password_verify($password, $row['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $row['admin_id'];
                $_SESSION['role'] = 'admin';
                $_SESSION['user'] = [
                    "id" => $row['admin_id'],
                    "full_name" => $row['full_name'],
                    "username" => $row['username']
                ];
                respond([
                    "status" => "success",
                    "role" => "admin",
                    "user" => $_SESSION['user']
                ]);
            }
        } elseif ($role === 'attendant') {
            $stmt = $conn->prepare("SELECT attendant_id, full_name, username, password_hash, shift, status FROM attendants WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if ($row && $row['status'] !== 'Active') {
                respond(["status" => "error", "message" => "Account is inactive or suspended."]);
            }
            if ($row && password_verify($password, $row['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $row['attendant_id'];
                $_SESSION['role'] = 'attendant';
                $_SESSION['user'] = [
                    "id" => $row['attendant_id'],
                    "full_name" => $row['full_name'],
                    "username" => $row['username'],
                    "shift" => $row['shift']
                ];
                respond([
                    "status" => "success",
                    "role" => "attendant",
                    "user" => $_SESSION['user']
                ]);
            }
        } elseif ($role === 'customer') {
            $stmt = $conn->prepare("SELECT customer_id, full_name, username, wallet_balance, pin_hash, status FROM customers WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if ($row && $row['status'] !== 'Active') {
                respond(["status" => "error", "message" => "Customer account is blocked or inactive."]);
            }
            if ($row && password_verify($password, $row['pin_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $row['customer_id'];
                $_SESSION['role'] = 'customer';
                $_SESSION['user'] = [
                    "id" => $row['customer_id'],
                    "full_name" => $row['full_name'],
                    "username" => $row['username'],
                    "wallet_balance" => $row['wallet_balance']
                ];
                respond([
                    "status" => "success",
                    "role" => "customer",
                    "user" => $_SESSION['user']
                ]);
            }
        }

        respond(["status" => "error", "message" => "Invalid username or password/PIN."]);

    case 'register_attendant':
        $admin_id = (int) $_SESSION['user_id'];
        $full_name = trim($data['full_name'] ?? '');
        $username = trim($data['username'] ?? '');
        $raw_password = trim($data['password'] ?? '');
        $phone_number = trim($data['phone_number'] ?? '');
        $shift = $data['shift'] ?? 'Morning';

        if ($full_name === '' || $username === '' || $raw_password === '') {
            respond(["status" => "error", "message" => "Full name, username, and password are required."]);
        }

        $password_hash = password_hash($raw_password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO attendants (created_by_admin_id, full_name, username, password_hash, phone_number, shift) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssss", $admin_id, $full_name, $username, $password_hash, $phone_number, $shift);
        $stmt->execute();

        respond([
            "status" => "success",
            "message" => "Attendant registered successfully.",
            "attendant_id" => $stmt->insert_id
        ]);

    case 'register_customer':
        $attendant_id = (int) $_SESSION['user_id'];
        $full_name = trim($data['full_name'] ?? '');
        $username = trim($data['username'] ?? '');
        $phone_number = trim($data['phone_number'] ?? '');
        $raw_pin = trim($data['pin'] ?? '');
        $initial_deposit = $data['initial_deposit'] ?? null;

        if ($full_name === '' || $username === '' || strlen($raw_pin) < 4) {
            respond(["status" => "error", "message" => "Full name, username, and a password/PIN of at least 4 characters are required."]);
        }
        if (!is_numeric($initial_deposit) || !is_finite((float) $initial_deposit) || (float) $initial_deposit < 0) {
            respond(["status" => "error", "message" => "Initial deposit must be a valid amount of zero or more."]);
        }
        $initial_deposit = (float) $initial_deposit;

        $pin_hash = password_hash($raw_pin, PASSWORD_DEFAULT);
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO customers (registered_by_attendant_id, full_name, username, phone_number, pin_hash, wallet_balance) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issssd", $attendant_id, $full_name, $username, $phone_number, $pin_hash, $initial_deposit);
            $stmt->execute();
            $customer_id = $stmt->insert_id;
            $stmt->close();

            if ($initial_deposit > 0) {
                $trans_stmt = $conn->prepare("INSERT INTO transactions (customer_id, attendant_id, transaction_type, amount, payment_method, notes) VALUES (?, ?, 'Top-Up', ?, 'Cash', 'Initial registration deposit')");
                $trans_stmt->bind_param("iid", $customer_id, $attendant_id, $initial_deposit);
                $trans_stmt->execute();
                $trans_stmt->close();
            }

            $conn->commit();
            respond([
                "status" => "success",
                "message" => "Customer registered successfully.",
                "customer_id" => $customer_id
            ]);
        } catch (Throwable $error) {
            $conn->rollback();
            error_log("Customer registration failed: " . $error->getMessage());
            respond(["status" => "error", "message" => "Customer registration failed. The username may already exist."]);
        }

    case 'get_admin_data':
        $attendants_result = $conn->query("SELECT attendant_id, full_name, username, phone_number, shift, status, created_at
            FROM attendants ORDER BY full_name");
        $attendants = [];
        while ($row = $attendants_result->fetch_assoc()) {
            $attendants[] = $row;
        }
        $terminals_result = $conn->query("SELECT terminal_id, terminal_name, ip_address, hourly_rate,
            CASE WHEN status IN ('Maintenance', 'Paused', 'Locked') THEN 'Out-of-Service'
                ELSE status END AS terminal_status
            FROM pc_terminals ORDER BY terminal_name");
        $terminals = [];
        while ($row = $terminals_result->fetch_assoc()) {
            $terminals[] = $row;
        }
        $services_result = $conn->query("SELECT service_id, service_name, unit_name, unit_price, status
            FROM services ORDER BY service_name");
        $services = [];
        while ($row = $services_result->fetch_assoc()) {
            $services[] = $row;
        }
        respond([
            "status" => "success",
            "attendants" => $attendants,
            "terminals" => $terminals,
            "services" => $services
        ]);

    case 'get_services':
        $result = $conn->query("SELECT service_id, service_name, unit_name, unit_price
            FROM services WHERE status = 'Active' ORDER BY service_name");
        $services = [];
        while ($row = $result->fetch_assoc()) {
            $services[] = $row;
        }
        respond(["status" => "success", "services" => $services]);

    case 'set_attendant_status':
        $attendant_id = intval($data['attendant_id'] ?? 0);
        $status = $data['status'] ?? '';
        if ($attendant_id <= 0 || !in_array($status, ['Active', 'Inactive', 'Suspended'], true)) {
            respond(["status" => "error", "message" => "Choose a valid attendant and account status."]);
        }
        $stmt = $conn->prepare("UPDATE attendants SET status = ? WHERE attendant_id = ?");
        $stmt->bind_param("si", $status, $attendant_id);
        $stmt->execute();
        if ($stmt->affected_rows === 0) {
            $check = $conn->prepare("SELECT attendant_id FROM attendants WHERE attendant_id = ?");
            $check->bind_param("i", $attendant_id);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;
            $check->close();
            if (!$exists) {
                respond(["status" => "error", "message" => "Attendant account was not found."]);
            }
        }
        respond(["status" => "success", "message" => "Attendant account updated."]);

    case 'set_customer_status':
        $customer_id = intval($data['customer_id'] ?? 0);
        $status = $data['status'] ?? '';
        if ($customer_id <= 0 || !in_array($status, ['Active', 'Inactive', 'Blocked'], true)) {
            respond(["status" => "error", "message" => "Choose a valid customer and account status."]);
        }
        $stmt = $conn->prepare("UPDATE customers SET status = ? WHERE customer_id = ?");
        $stmt->bind_param("si", $status, $customer_id);
        $stmt->execute();
        if ($stmt->affected_rows === 0) {
            $check = $conn->prepare("SELECT customer_id FROM customers WHERE customer_id = ?");
            $check->bind_param("i", $customer_id);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;
            $check->close();
            if (!$exists) {
                respond(["status" => "error", "message" => "Customer account was not found."]);
            }
        }
        respond(["status" => "success", "message" => "Customer account updated."]);

    case 'update_customer':
        $customer_id = intval($data['customer_id'] ?? 0);
        $full_name = trim($data['full_name'] ?? '');
        $phone_number = trim($data['phone_number'] ?? '');
        if ($customer_id <= 0 || $full_name === '') {
            respond(["status" => "error", "message" => "Customer name is required."]);
        }
        $stmt = $conn->prepare("UPDATE customers SET full_name = ?, phone_number = ? WHERE customer_id = ?");
        $stmt->bind_param("ssi", $full_name, $phone_number, $customer_id);
        $stmt->execute();
        if ($stmt->affected_rows === 0) {
            $check = $conn->prepare("SELECT customer_id FROM customers WHERE customer_id = ?");
            $check->bind_param("i", $customer_id);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;
            $check->close();
            if (!$exists) {
                respond(["status" => "error", "message" => "Customer account was not found."]);
            }
        }
        respond(["status" => "success", "message" => "Customer details updated."]);

    case 'get_customer_history':
        $customer_id = intval($_GET['customer_id'] ?? 0);
        if ($customer_id <= 0) {
            respond(["status" => "error", "message" => "Choose a valid customer account."]);
        }
        $history_stmt = $conn->prepare("SELECT transaction_type AS description, amount, payment_method, created_at
            FROM transactions WHERE customer_id = ?
            UNION ALL
            SELECT s.service_name AS description, x.total_amount AS amount, x.payment_method, x.created_at
            FROM service_sales x JOIN services s ON s.service_id = x.service_id WHERE x.customer_id = ?
            ORDER BY created_at DESC LIMIT 100");
        $history_stmt->bind_param("ii", $customer_id, $customer_id);
        $history_stmt->execute();
        $history_result = $history_stmt->get_result();
        $history = [];
        while ($row = $history_result->fetch_assoc()) {
            $history[] = $row;
        }
        $history_stmt->close();
        respond(["status" => "success", "history" => $history]);

    case 'create_terminal':
        $name = trim($data['terminal_name'] ?? '');
        $rate = $data['hourly_rate'] ?? null;
        $ip_address = trim($data['ip_address'] ?? '');
        if ($name === '' || !is_numeric($rate) || !is_finite((float) $rate) || (float) $rate <= 0) {
            respond(["status" => "error", "message" => "Computer name and a valid hourly rate greater than zero are required."]);
        }
        $stmt = $conn->prepare("INSERT INTO pc_terminals (terminal_name, ip_address, hourly_rate, status)
            VALUES (?, ?, ?, 'Available')");
        $stmt->bind_param("ssd", $name, $ip_address, $rate);
        $stmt->execute();
        respond(["status" => "success", "message" => "Computer added successfully."]);

    case 'update_terminal':
        $terminal_id = intval($data['terminal_id'] ?? 0);
        $rate = $data['hourly_rate'] ?? null;
        $status = $data['status'] ?? '';
        if ($terminal_id <= 0 || !is_numeric($rate) || !is_finite((float) $rate) || (float) $rate <= 0
            || !in_array($status, ['Available', 'Out-of-Service'], true)) {
            respond(["status" => "error", "message" => "Choose a valid computer, status, and hourly rate."]);
        }
        $active_stmt = $conn->prepare("SELECT session_id FROM pc_sessions
            WHERE terminal_id = ? AND session_status = 'Active' LIMIT 1");
        $active_stmt->bind_param("i", $terminal_id);
        $active_stmt->execute();
        if ($active_stmt->get_result()->num_rows > 0) {
            respond(["status" => "error", "message" => "End the active session before changing this computer's status or rate."]);
        }
        $active_stmt->close();
        $stmt = $conn->prepare("UPDATE pc_terminals SET status = ?, hourly_rate = ? WHERE terminal_id = ?");
        $stmt->bind_param("sdi", $status, $rate, $terminal_id);
        $stmt->execute();
        if ($stmt->affected_rows === 0) {
            $check = $conn->prepare("SELECT terminal_id FROM pc_terminals WHERE terminal_id = ?");
            $check->bind_param("i", $terminal_id);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;
            $check->close();
            if (!$exists) {
                respond(["status" => "error", "message" => "Computer was not found."]);
            }
        }
        respond(["status" => "success", "message" => "Computer details updated."]);

    case 'save_service':
        $service_id = intval($data['service_id'] ?? 0);
        $name = trim($data['service_name'] ?? '');
        $unit = trim($data['unit_name'] ?? '');
        $price = $data['unit_price'] ?? null;
        $status = $data['status'] ?? 'Active';
        if ($name === '' || $unit === '' || !is_numeric($price) || !is_finite((float) $price)
            || (float) $price < 0 || !in_array($status, ['Active', 'Inactive'], true)) {
            respond(["status" => "error", "message" => "Enter a service name, unit, valid non-negative price, and status."]);
        }
        if ($service_id > 0) {
            $stmt = $conn->prepare("UPDATE services SET service_name = ?, unit_name = ?, unit_price = ?, status = ?
                WHERE service_id = ?");
            $stmt->bind_param("ssdsi", $name, $unit, $price, $status, $service_id);
        } else {
            $stmt = $conn->prepare("INSERT INTO services (service_name, unit_name, unit_price, status)
                VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssds", $name, $unit, $price, $status);
        }
        $stmt->execute();
        respond(["status" => "success", "message" => "Service and price saved."]);

    case 'record_service_sale':
        $service_id = intval($data['service_id'] ?? 0);
        $customer_id = intval($data['customer_id'] ?? 0);
        $quantity = intval($data['quantity'] ?? 0);
        $payment_method = $data['payment_method'] ?? '';
        $reference = trim($data['reference_code'] ?? '');
        if ($service_id <= 0 || $quantity <= 0 || !in_array($payment_method, ['Cash', 'M-Pesa'], true)) {
            respond(["status" => "error", "message" => "Choose a service, quantity, and Cash or M-Pesa payment method."]);
        }
        $service_stmt = $conn->prepare("SELECT service_name, unit_price FROM services
            WHERE service_id = ? AND status = 'Active'");
        $service_stmt->bind_param("i", $service_id);
        $service_stmt->execute();
        $service = $service_stmt->get_result()->fetch_assoc();
        $service_stmt->close();
        if (!$service || (float) $service['unit_price'] <= 0) {
            respond(["status" => "error", "message" => "This service is unavailable or its price has not been configured by an administrator."]);
        }
        if ($customer_id > 0) {
            $customer_stmt = $conn->prepare("SELECT customer_id FROM customers WHERE customer_id = ? AND status = 'Active'");
            $customer_stmt->bind_param("i", $customer_id);
            $customer_stmt->execute();
            $customer_exists = $customer_stmt->get_result()->num_rows > 0;
            $customer_stmt->close();
            if (!$customer_exists) {
                respond(["status" => "error", "message" => "The selected customer account is not active."]);
            }
        } else {
            $customer_id = null;
        }
        $unit_price = (float) $service['unit_price'];
        $total_amount = $unit_price * $quantity;
        $attendant_id = (int) $_SESSION['user_id'];
        $stmt = $conn->prepare("INSERT INTO service_sales
            (service_id, customer_id, attendant_id, quantity, unit_price, total_amount, payment_method, reference_code)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iiiiddss", $service_id, $customer_id, $attendant_id, $quantity,
            $unit_price, $total_amount, $payment_method, $reference);
        $stmt->execute();
        respond([
            "status" => "success",
            "message" => "Service payment recorded.",
            "service_name" => $service['service_name'],
            "unit_price" => $unit_price,
            "total_amount" => $total_amount
        ]);

    case 'get_reports':
        $report_date = $_GET['date'] ?? date('Y-m-d');
        if (!is_string($report_date)) {
            respond(["status" => "error", "message" => "Choose a valid report date."]);
        }
        $date_value = DateTime::createFromFormat('!Y-m-d', $report_date);
        if (!$date_value || $date_value->format('Y-m-d') !== $report_date) {
            respond(["status" => "error", "message" => "Choose a valid report date."]);
        }

        $revenue_sql = "SELECT
                (SELECT COALESCE(SUM(amount), 0) FROM transactions
                    WHERE payment_method <> 'Wallet Deduction') +
                (SELECT COALESCE(SUM(total_amount), 0) FROM service_sales) AS total_revenue,
                (SELECT COUNT(*) FROM transactions WHERE payment_method <> 'Wallet Deduction') +
                (SELECT COUNT(*) FROM service_sales) AS total_transactions";
        $rev_res = $conn->query($revenue_sql)->fetch_assoc();
        $today_stmt = $conn->prepare("SELECT
                (SELECT COALESCE(SUM(amount), 0) FROM transactions
                    WHERE DATE(created_at) = ? AND payment_method <> 'Wallet Deduction') +
                (SELECT COALESCE(SUM(total_amount), 0) FROM service_sales
                    WHERE DATE(created_at) = ?) AS today_revenue");
        $today_stmt->bind_param("ss", $report_date, $report_date);
        $today_stmt->execute();
        $today_res = $today_stmt->get_result()->fetch_assoc();
        $today_stmt->close();
        $sess_res = $conn->query("SELECT COUNT(*) AS active_sessions FROM pc_sessions WHERE session_status = 'Active'")->fetch_assoc();

        $daily_stmt = $conn->prepare("SELECT IF(t.payment_method = 'Wallet Deduction', 'Session billing', 'Payment') AS record_type,
                t.transaction_type AS description,
                COALESCE(c.full_name, 'Walk-in customer') AS customer_name, t.amount, t.payment_method, t.created_at
            FROM transactions t LEFT JOIN customers c ON c.customer_id = t.customer_id
            WHERE DATE(t.created_at) = ?
            UNION ALL
            SELECT 'Service' AS record_type, s.service_name AS description,
                COALESCE(c.full_name, 'Walk-in customer') AS customer_name, x.total_amount AS amount,
                x.payment_method, x.created_at
            FROM service_sales x JOIN services s ON s.service_id = x.service_id
                LEFT JOIN customers c ON c.customer_id = x.customer_id
            WHERE DATE(x.created_at) = ?
            ORDER BY created_at DESC");
        $daily_stmt->bind_param("ss", $report_date, $report_date);
        $daily_stmt->execute();
        $daily_result = $daily_stmt->get_result();
        $daily_transactions = [];
        while ($row = $daily_result->fetch_assoc()) {
            $daily_transactions[] = $row;
        }
        $daily_stmt->close();

        $payment_stmt = $conn->prepare("SELECT payment_method, SUM(amount) AS total_amount, COUNT(*) AS payment_count
            FROM (
                SELECT payment_method, amount FROM transactions
                WHERE DATE(created_at) = ? AND payment_method <> 'Wallet Deduction'
                UNION ALL
                SELECT payment_method, total_amount AS amount FROM service_sales WHERE DATE(created_at) = ?
            ) payments GROUP BY payment_method ORDER BY payment_method");
        $payment_stmt->bind_param("ss", $report_date, $report_date);
        $payment_stmt->execute();
        $payment_result = $payment_stmt->get_result();
        $payment_reports = [];
        while ($row = $payment_result->fetch_assoc()) {
            $payment_reports[] = $row;
        }
        $payment_stmt->close();

        $sales_stmt = $conn->prepare("SELECT category, SUM(sale_count) AS sale_count, SUM(total_amount) AS total_amount
            FROM (
                SELECT 'Internet sessions' AS category, COUNT(*) AS sale_count, COALESCE(SUM(session_cost), 0) AS total_amount
                FROM pc_sessions WHERE DATE(start_time) = ?
                UNION ALL
                SELECT 'Printing and other services' AS category, COUNT(*) AS sale_count, COALESCE(SUM(total_amount), 0) AS total_amount
                FROM service_sales WHERE DATE(created_at) = ?
            ) sales GROUP BY category ORDER BY category");
        $sales_stmt->bind_param("ss", $report_date, $report_date);
        $sales_stmt->execute();
        $sales_result = $sales_stmt->get_result();
        $sales_reports = [];
        while ($row = $sales_result->fetch_assoc()) {
            $sales_reports[] = $row;
        }
        $sales_stmt->close();

        $service_stmt = $conn->prepare("SELECT s.service_name, SUM(x.quantity) AS quantity,
                SUM(x.total_amount) AS total_amount
            FROM service_sales x JOIN services s ON s.service_id = x.service_id
            WHERE DATE(x.created_at) = ? GROUP BY s.service_id, s.service_name ORDER BY s.service_name");
        $service_stmt->bind_param("s", $report_date);
        $service_stmt->execute();
        $service_result = $service_stmt->get_result();
        $service_reports = [];
        while ($row = $service_result->fetch_assoc()) {
            $service_reports[] = $row;
        }
        $service_stmt->close();

        $computer_stmt = $conn->prepare("SELECT t.terminal_name, COUNT(s.session_id) AS session_count,
                COALESCE(SUM(s.allocated_minutes), 0) AS allocated_minutes,
                COALESCE(SUM(s.session_cost), 0) AS session_charges
            FROM pc_terminals t LEFT JOIN pc_sessions s ON s.terminal_id = t.terminal_id
                AND DATE(s.start_time) = ?
            GROUP BY t.terminal_id, t.terminal_name ORDER BY t.terminal_name");
        $computer_stmt->bind_param("s", $report_date);
        $computer_stmt->execute();
        $computer_result = $computer_stmt->get_result();
        $computer_reports = [];
        while ($row = $computer_result->fetch_assoc()) {
            $computer_reports[] = $row;
        }
        $computer_stmt->close();

        $session_stmt = $conn->prepare("SELECT s.session_id, t.terminal_name, c.full_name AS customer_name,
                s.start_time, s.end_time, s.allocated_minutes, s.session_cost, s.session_status
            FROM pc_sessions s JOIN pc_terminals t ON t.terminal_id = s.terminal_id
                JOIN customers c ON c.customer_id = s.customer_id
            WHERE DATE(s.start_time) = ? ORDER BY s.start_time DESC");
        $session_stmt->bind_param("s", $report_date);
        $session_stmt->execute();
        $session_result = $session_stmt->get_result();
        $session_reports = [];
        while ($row = $session_result->fetch_assoc()) {
            $session_reports[] = $row;
        }
        $session_stmt->close();

        respond([
            "status" => "success",
            "date" => $report_date,
            "metrics" => [
                "total_revenue" => floatval($rev_res['total_revenue'] ?? 0),
                "total_transactions" => intval($rev_res['total_transactions'] ?? 0),
                "today_revenue" => floatval($today_res['today_revenue'] ?? 0),
                "active_sessions" => intval($sess_res['active_sessions'] ?? 0)
            ],
            "daily_transactions" => $daily_transactions,
            "sales" => $sales_reports,
            "payments" => $payment_reports,
            "services" => $service_reports,
            "computers" => $computer_reports,
            "sessions" => $session_reports
        ]);

    case 'get_terminals':
        $result = $conn->query("SELECT * FROM v_active_terminals");
        $terminals = [];
        while ($row = $result->fetch_assoc()) {
            $terminals[] = $row;
        }

        if (empty($terminals)) {
            $raw_result = $conn->query("SELECT terminal_id, terminal_name, ip_address, hourly_rate,
                CASE WHEN status IN ('Maintenance', 'Paused', 'Locked') THEN 'Out-of-Service'
                    ELSE status END AS terminal_status FROM pc_terminals");
            while ($row = $raw_result->fetch_assoc()) {
                $terminals[] = $row;
            }
        }

        respond(["status" => "success", "terminals" => $terminals]);

    case 'get_customers':
        $result = $conn->query("SELECT customer_id, full_name, username, phone_number, wallet_balance, status, created_at FROM customers ORDER BY created_at DESC");
        $customers = [];
        while ($row = $result->fetch_assoc()) {
            $customers[] = $row;
        }

        respond(["status" => "success", "customers" => $customers]);

    case 'top_up_customer':
        $customer_id = intval($data['customer_id'] ?? 0);
        $amount = $data['amount'] ?? null;
        $payment_method = $data['payment_method'] ?? 'Cash';
        $attendant_id = (int) $_SESSION['user_id'];

        if ($customer_id <= 0 || !is_numeric($amount) || !is_finite((float) $amount) || (float) $amount <= 0) {
            respond(["status" => "error", "message" => "Choose a customer and enter a valid top-up amount greater than zero."]);
        }
        if (!in_array($payment_method, ['Cash', 'M-Pesa'], true)) {
            respond(["status" => "error", "message" => "Choose Cash or M-Pesa as the payment method."]);
        }

        $amount = (float) $amount;
        $conn->begin_transaction();
        try {
            $customer_stmt = $conn->prepare("SELECT wallet_balance, status FROM customers WHERE customer_id = ? FOR UPDATE");
            $customer_stmt->bind_param("i", $customer_id);
            $customer_stmt->execute();
            $customer = $customer_stmt->get_result()->fetch_assoc();
            $customer_stmt->close();

            if (!$customer || $customer['status'] !== 'Active') {
                throw new Exception("Customer account was not found or is inactive.");
            }

            $new_balance = (float) $customer['wallet_balance'] + $amount;
            $wallet_stmt = $conn->prepare("UPDATE customers SET wallet_balance = ? WHERE customer_id = ?");
            $wallet_stmt->bind_param("di", $new_balance, $customer_id);
            $wallet_stmt->execute();
            $wallet_stmt->close();

            $note = "Wallet top-up by attendant #" . $attendant_id;
            $transaction_stmt = $conn->prepare("INSERT INTO transactions (customer_id, attendant_id, transaction_type, amount, payment_method, notes) VALUES (?, ?, 'Top-Up', ?, ?, ?)");
            $transaction_stmt->bind_param("iidss", $customer_id, $attendant_id, $amount, $payment_method, $note);
            $transaction_stmt->execute();
            $transaction_stmt->close();
            $conn->commit();

            respond([
                "status" => "success",
                "message" => "Wallet topped up successfully.",
                "wallet_balance" => $new_balance
            ]);
        } catch (Throwable $error) {
            $conn->rollback();
            respond(["status" => "error", "message" => $error->getMessage()]);
        }

    case 'start_session':
        $terminal_id = intval($data['terminal_id'] ?? 0);
        $customer_id = intval($data['customer_id'] ?? 0);
        $attendant_id = (int) $_SESSION['user_id'];
        $allocated_minutes = intval($data['allocated_minutes'] ?? 60);

        if ($terminal_id <= 0 || $customer_id <= 0 || $allocated_minutes <= 0) {
            respond(["status" => "error", "message" => "Invalid terminal, customer, or session duration."]);
        }

        $conn->begin_transaction();
        try {
            $term_stmt = $conn->prepare("SELECT terminal_name, hourly_rate, status FROM pc_terminals WHERE terminal_id = ? FOR UPDATE");
            $term_stmt->bind_param("i", $terminal_id);
            $term_stmt->execute();
            $term_res = $term_stmt->get_result()->fetch_assoc();
            $term_stmt->close();

            if (!$term_res) {
                throw new Exception("Terminal not found.");
            }
            if ($term_res['status'] !== 'Available') {
                throw new Exception("Terminal is not available for a new session.");
            }

            $hourly_rate = floatval($term_res['hourly_rate']);
            $session_cost = ($allocated_minutes / 60) * $hourly_rate;

            $cust_stmt = $conn->prepare("SELECT full_name, wallet_balance, status FROM customers WHERE customer_id = ? FOR UPDATE");
            $cust_stmt->bind_param("i", $customer_id);
            $cust_stmt->execute();
            $cust_res = $cust_stmt->get_result()->fetch_assoc();
            $cust_stmt->close();

            if (!$cust_res) {
                throw new Exception("Customer account not found.");
            }
            if ($cust_res['status'] !== 'Active') {
                throw new Exception("Customer account is inactive.");
            }

            $current_balance = floatval($cust_res['wallet_balance']);
            if ($current_balance < $session_cost) {
                throw new Exception("Insufficient wallet balance. Required: Ksh " . number_format($session_cost, 2) . ", Available: Ksh " . number_format($current_balance, 2));
            }

            $new_balance = $current_balance - $session_cost;
            $update_wallet = $conn->prepare("UPDATE customers SET wallet_balance = ? WHERE customer_id = ?");
            $update_wallet->bind_param("di", $new_balance, $customer_id);
            $update_wallet->execute();
            $update_wallet->close();

            $start_time = date('Y-m-d H:i:s');
            $sess_stmt = $conn->prepare("INSERT INTO pc_sessions (terminal_id, customer_id, attendant_id, start_time, allocated_minutes, session_cost, payment_type, session_status) VALUES (?, ?, ?, ?, ?, ?, 'Prepaid Wallet', 'Active')");
            $att_param = $attendant_id > 0 ? $attendant_id : null;
            $sess_stmt->bind_param("iiisid", $terminal_id, $customer_id, $att_param, $start_time, $allocated_minutes, $session_cost);
            $sess_stmt->execute();
            $session_id = $sess_stmt->insert_id;
            $sess_stmt->close();

            $update_term = $conn->prepare("UPDATE pc_terminals SET status = 'In-Use' WHERE terminal_id = ?");
            $update_term->bind_param("i", $terminal_id);
            $update_term->execute();
            $update_term->close();

            $note = "PC Session for " . $term_res['terminal_name'] . " (" . $allocated_minutes . " mins)";
            $trans_stmt = $conn->prepare("INSERT INTO transactions (customer_id, attendant_id, transaction_type, amount, payment_method, notes) VALUES (?, ?, 'PC Session', ?, 'Wallet Deduction', ?)");
            $trans_stmt->bind_param("iids", $customer_id, $att_param, $session_cost, $note);
            $trans_stmt->execute();
            $trans_stmt->close();

            $conn->commit();
            respond([
                "status" => "success",
                "message" => "Session started successfully.",
                "session_id" => $session_id,
                "remaining_wallet" => $new_balance
            ]);
        } catch (Throwable $error) {
            $conn->rollback();
            respond(["status" => "error", "message" => $error->getMessage()]);
        }

    case 'terminate_session':
        $session_id = intval($data['session_id'] ?? 0);
        $terminal_id = intval($data['terminal_id'] ?? 0);

        if ($session_id <= 0 || $terminal_id <= 0) {
            respond(["status" => "error", "message" => "Invalid session or terminal ID."]);
        }

        $conn->begin_transaction();
        try {
            $sess_stmt = $conn->prepare("UPDATE pc_sessions SET session_status = 'Terminated', end_time = NOW() WHERE session_id = ? AND terminal_id = ? AND session_status = 'Active'");
            $sess_stmt->bind_param("ii", $session_id, $terminal_id);
            $sess_stmt->execute();
            if ($sess_stmt->affected_rows !== 1) {
                throw new Exception("Active session was not found for this terminal.");
            }
            $sess_stmt->close();

            $term_stmt = $conn->prepare("UPDATE pc_terminals SET status = 'Available' WHERE terminal_id = ?");
            $term_stmt->bind_param("i", $terminal_id);
            $term_stmt->execute();
            $term_stmt->close();

            $conn->commit();
            respond([
                "status" => "success",
                "message" => "Session terminated successfully. Terminal is now available."
            ]);
        } catch (Throwable $error) {
            $conn->rollback();
            respond([
                "status" => "error",
                "message" => "Failed to terminate session: " . $error->getMessage()
            ]);
        }

    case 'print_order':
        $customer_id = intval($data['customer_id'] ?? 0);
        $terminal_id = intval($data['terminal_id'] ?? 1);
        $document_name = trim($data['document_name'] ?? '');
        $page_count = intval($data['page_count'] ?? 1);
        $copies = intval($data['copies'] ?? 1);
        $color_type = $data['color_type'] ?? 'Black & White';

        if ($customer_id !== (int) $_SESSION['user_id'] || $document_name === '' || $page_count <= 0 || $copies <= 0) {
            respond(["status" => "error", "message" => "A valid document, page count, and copy count are required."]);
        }
        if (!in_array($color_type, ['Black & White', 'Color'], true)) {
            respond(["status" => "error", "message" => "Choose a valid print color option."]);
        }

        $service_name = $color_type === 'Color' ? 'Printing (Color)' : 'Printing (Black & White)';
        $price_stmt = $conn->prepare("SELECT unit_price FROM services
            WHERE service_name = ? AND status = 'Active'");
        $price_stmt->bind_param("s", $service_name);
        $price_stmt->execute();
        $service_price = $price_stmt->get_result()->fetch_assoc();
        $price_stmt->close();
        if (!$service_price || (float) $service_price['unit_price'] <= 0) {
            respond(["status" => "error", "message" => "Printing is unavailable or its price has not been configured by an administrator."]);
        }
        $rate_per_page = (float) $service_price['unit_price'];
        $total_cost = $page_count * $copies * $rate_per_page;
        $stmt = $conn->prepare("INSERT INTO print_orders (customer_id, terminal_id, document_name, page_count, copies, color_type, total_cost, order_status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')");
        $stmt->bind_param("iisiisd", $customer_id, $terminal_id, $document_name, $page_count, $copies, $color_type, $total_cost);
        $stmt->execute();

        respond([
            "status" => "success",
            "message" => "Print order submitted successfully.",
            "print_id" => $stmt->insert_id,
            "total_cost" => $total_cost
        ]);

    case 'get_print_orders':
        $result = $conn->query("SELECT p.print_id, p.customer_id, p.terminal_id, p.document_name, p.page_count, p.copies, p.color_type, p.total_cost, p.order_status, p.created_at, c.full_name AS customer_name, c.username AS customer_username, t.terminal_name FROM print_orders p INNER JOIN customers c ON c.customer_id = p.customer_id INNER JOIN pc_terminals t ON t.terminal_id = p.terminal_id ORDER BY FIELD(p.order_status, 'Pending', 'Printing', 'Completed', 'Cancelled'), p.created_at ASC LIMIT 100");
        $orders = [];
        while ($row = $result->fetch_assoc()) {
            $orders[] = $row;
        }

        respond(["status" => "success", "orders" => $orders]);

    case 'update_print_order':
        $print_id = intval($data['print_id'] ?? 0);
        $new_status = $data['order_status'] ?? '';
        $allowed_statuses = ['Printing', 'Completed', 'Cancelled'];

        if ($print_id <= 0 || !in_array($new_status, $allowed_statuses, true)) {
            respond(["status" => "error", "message" => "Choose a valid print order and status."]);
        }

        $conn->begin_transaction();
        try {
            $order_stmt = $conn->prepare("SELECT order_status FROM print_orders WHERE print_id = ? FOR UPDATE");
            $order_stmt->bind_param("i", $print_id);
            $order_stmt->execute();
            $order = $order_stmt->get_result()->fetch_assoc();
            $order_stmt->close();

            if (!$order) {
                throw new Exception("Print order not found.");
            }
            $transitions = [
                'Pending' => ['Printing', 'Cancelled'],
                'Printing' => ['Completed', 'Cancelled']
            ];
            if (!isset($transitions[$order['order_status']]) || !in_array($new_status, $transitions[$order['order_status']], true)) {
                throw new Exception("This print order cannot be moved from {$order['order_status']} to {$new_status}.");
            }

            $update_stmt = $conn->prepare("UPDATE print_orders SET order_status = ? WHERE print_id = ?");
            $update_stmt->bind_param("si", $new_status, $print_id);
            $update_stmt->execute();
            $update_stmt->close();
            $conn->commit();

            respond(["status" => "success", "message" => "Print order updated to {$new_status}."]);
        } catch (Throwable $error) {
            $conn->rollback();
            respond(["status" => "error", "message" => $error->getMessage()]);
        }
}
} catch (mysqli_sql_exception $error) {
    error_log("API database query failed for action '{$action}': " . $error->getMessage());
    respond(["status" => "error", "message" => "The request could not be completed because of a database error."], 500);
}
