<?php

session_start();
date_default_timezone_set("Asia/Kolkata");

require_once __DIR__ . "/../config/database.php";

header("Content-Type: application/json");

function response($success, $message, $extra = []) {
    echo json_encode(array_merge([
        "success" => $success,
        "message" => $message
    ], $extra));
    exit;
}

function input() {
    return json_decode(file_get_contents("php://input"), true) ?? [];
}

function adminRequired() {
    if (!isset($_SESSION["admin_id"])) {
        http_response_code(401);
        response(false, "Admin login required");
    }
}

function currentUser(PDO $pdo) {
    if (!isset($_SESSION["user_id"])) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT id, name, phone, email, address
        FROM users
        WHERE id = ? AND is_active = 1
    ");
    $stmt->execute([(int)$_SESSION["user_id"]]);
    $user = $stmt->fetch();

    if (!$user) {
        unset($_SESSION["user_id"]);
        return null;
    }

    return $user;
}

$action = $_GET["action"] ?? "";

try {

    // 0. CURRENT SESSION STATE

    if ($action === "session") {

        $user = currentUser($pdo);
        $admin = null;

        if (isset($_SESSION["admin_id"])) {
            $stmt = $pdo->prepare("
                SELECT id, username
                FROM admins
                WHERE id = ? AND is_active = 1
            ");
            $stmt->execute([(int)$_SESSION["admin_id"]]);
            $admin = $stmt->fetch() ?: null;
            if (!$admin) {
                unset($_SESSION["admin_id"]);
            }
        }

        response(true, "Session loaded", [
            "user" => $user,
            "admin" => $admin
        ]);
    }

    // 0a. CUSTOMER SIGN IN

    elseif ($action === "signin") {

        $data = input();

        $identifier = trim($data["identifier"] ?? $data["phone"] ?? $data["email"] ?? "");
        $password = $data["password"] ?? "";

        if ($identifier === "" || $password === "") {
            http_response_code(422);
            response(false, "Mobile number/email and password are required");
        }

        $stmt = $pdo->prepare("
            SELECT id, name, phone, email, address, password_hash
            FROM users
            WHERE (phone = ? OR email = ?) AND is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$identifier, strtolower($identifier)]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user["password_hash"])) {
            http_response_code(401);
            response(false, "Incorrect mobile/email or password");
        }

        session_regenerate_id(true);
        unset($_SESSION["admin_id"]);
        $_SESSION["user_id"] = (int)$user["id"];

        unset($user["password_hash"]);

        response(true, "Signed in successfully", [
            "user" => $user
        ]);
    }

    // 0c. CUSTOMER SIGN OUT

    elseif ($action === "signout") {

        unset($_SESSION["user_id"]);
        if (empty($_SESSION)) {
            session_destroy();
        }

        response(true, "Signed out successfully");
    }

    // 1. FETCH PRODUCTS

    elseif ($action === "products") {

        $stmt = $pdo->query("
            SELECT id, name, price, unit, expiry, image
            FROM products
            WHERE is_active = 1
            ORDER BY id ASC
        ");

        response(true, "Products loaded", [
            "products" => $stmt->fetchAll()
        ]);
    }

    // 1a. ADMIN ADD PRODUCT

    elseif ($action === "add-product") {

        adminRequired();

        $data = input();

        $name = trim($data["name"] ?? "");
        $priceRaw = $data["price"] ?? null;
        $unit = trim($data["unit"] ?? "");
        $expiry = trim($data["expiry"] ?? "");
        $image = trim($data["image"] ?? "");

        $price = is_numeric($priceRaw) ? (float)$priceRaw : 0;

        if (
            $name === "" ||
            mb_strlen($name) < 2 ||
            mb_strlen($name) > 120 ||
            $price <= 0 ||
            $price > 1000000 ||
            $unit === "" ||
            mb_strlen($unit) > 30 ||
            $expiry === "" ||
            mb_strlen($expiry) > 50 ||
            $image === "" ||
            mb_strlen($image) > 500 ||
            !filter_var($image, FILTER_VALIDATE_URL) ||
            !preg_match('/^https?:\/\//i', $image)
        ) {
            http_response_code(422);
            response(false, "Enter valid product name, price (> 0), unit, expiry, and http/https image URL");
        }

        $stmt = $pdo->prepare("
            INSERT INTO products (name, price, unit, expiry, image, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
        ");

        $stmt->execute([
            $name,
            round($price, 2),
            $unit,
            $expiry,
            $image
        ]);

        $newId = (int)$pdo->lastInsertId();

        response(true, "Product added successfully", [
            "product" => [
                "id" => $newId,
                "name" => $name,
                "price" => number_format(round($price, 2), 2, ".", ""),
                "unit" => $unit,
                "expiry" => $expiry,
                "image" => $image
            ]
        ]);
    }

    // 1b. ADMIN DELETE PRODUCT

    elseif ($action === "delete-product") {

        adminRequired();

        $data = input();
        $id = (int)($data["product_id"] ?? $data["id"] ?? 0);

        if ($id <= 0) {
            http_response_code(422);
            response(false, "Invalid product ID");
        }

        $check = $pdo->prepare("SELECT id FROM products WHERE id = ? AND is_active = 1");
        $check->execute([$id]);

        if (!$check->fetch()) {
            http_response_code(404);
            response(false, "Product not found");
        }

        $used = $pdo->prepare("SELECT id FROM orders WHERE product_id = ? LIMIT 1");
        $used->execute([$id]);

        if ($used->fetch()) {
            $stmt = $pdo->prepare("UPDATE products SET is_active = 0 WHERE id = ?");
            $stmt->execute([$id]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);
        }

        response(true, "Product deleted successfully");
    }

    // 2. PLACE CUSTOMER ORDER

    elseif ($action === "create-order") {

        $data = input();
        $user = currentUser($pdo);

        $name = trim($data["customer_name"] ?? ($user["name"] ?? ""));
        $phone = trim($data["customer_phone"] ?? ($user["phone"] ?? ""));
        $address = trim($data["address"] ?? ($user["address"] ?? ""));
        $productId = (int)($data["product_id"] ?? 0);
        $quantity = (int)($data["quantity"] ?? 0);

        if (
            $name === "" ||
            !preg_match('/^[6-9][0-9]{9}$/', $phone) ||
            $address === "" ||
            !in_array($quantity, [1, 2, 3, 5], true)
        ) {
            http_response_code(422);
            response(false, "Invalid customer information");
        }

        $stmt = $pdo->prepare("
            SELECT id, price
            FROM products
            WHERE id = ? AND is_active = 1
        ");

        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            http_response_code(404);
            response(false, "Product not available");
        }

        $price = $product["price"];
        $total = $price * $quantity;

        $stmt = $pdo->prepare("
            INSERT INTO orders
            (
                user_id,
                customer_name,
                customer_phone,
                address,
                product_id,
                quantity,
                unit_price,
                total_price,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Order Successful')
        ");

        $stmt->execute([
            $user ? (int)$user["id"] : null,
            $name,
            $phone,
            $address,
            $productId,
            $quantity,
            $price,
            $total
        ]);

        response(true, "Order Successful", [
            "order_id" => $pdo->lastInsertId()
        ]);
    }

    // 3. CUSTOMER ORDER TRACKING

    elseif ($action === "my-orders") {

        $data = input();
        $user = currentUser($pdo);
        $phone = trim($data["phone"] ?? "");

        if ($user && $phone === "") {
            $stmt = $pdo->prepare("
                SELECT
                    o.*,
                    p.name AS product_name,
                    p.unit,
                    f.rating,
                    f.comments AS feedback,
                    (f.id IS NOT NULL) AS feedback_submitted
                FROM orders o
                JOIN products p ON o.product_id = p.id
                LEFT JOIN feedback f ON f.order_id = o.id
                WHERE o.user_id = ? OR o.customer_phone = ?
                ORDER BY o.created_at DESC, o.id DESC
            ");
            $stmt->execute([(int)$user["id"], $user["phone"]]);
        } else {
            if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
                http_response_code(422);
                response(false, "Invalid phone number");
            }

            $stmt = $pdo->prepare("
                SELECT
                    o.*,
                    p.name AS product_name,
                    p.unit,
                    f.rating,
                    f.comments AS feedback,
                    (f.id IS NOT NULL) AS feedback_submitted
                FROM orders o
                JOIN products p ON o.product_id = p.id
                LEFT JOIN feedback f ON f.order_id = o.id
                WHERE o.customer_phone = ?
                ORDER BY o.created_at DESC, o.id DESC
            ");
            $stmt->execute([$phone]);
        }

        response(true, "Orders loaded", [
            "orders" => $stmt->fetchAll()
        ]);
    }

    // 4. ADMIN LOGIN

    elseif ($action === "admin-login") {

        $data = input();

        $stmt = $pdo->prepare("
            SELECT * FROM admins
            WHERE username = ? AND is_active = 1
        ");

        $stmt->execute([trim($data["username"] ?? "")]);
        $admin = $stmt->fetch();

        if (
            !$admin ||
            !password_verify(
                $data["password"] ?? "",
                $admin["password_hash"]
            )
        ) {
            http_response_code(401);
            response(false, "Incorrect username or password");
        }

        session_regenerate_id(true);

        unset($_SESSION["user_id"]);
        $_SESSION["admin_id"] = $admin["id"];

        response(true, "Admin login successful", [
            "admin" => [
                "id" => $admin["id"],
                "username" => $admin["username"]
            ]
        ]);
    }

    // 5. ADMIN LOGOUT

    elseif ($action === "admin-logout") {

        unset($_SESSION["admin_id"]);
        if (empty($_SESSION)) {
            session_destroy();
        }

        response(true, "Logged out successfully");
    }

    // 6. ADMIN VIEW ALL ORDERS AND FEEDBACK

    elseif ($action === "admin-orders") {

        adminRequired();

        $orders = $pdo->query("
            SELECT
                o.*,
                p.name AS product_name,
                p.unit,
                f.rating,
                f.comments AS feedback
            FROM orders o
            JOIN products p ON o.product_id = p.id
            LEFT JOIN feedback f ON f.order_id = o.id
            ORDER BY o.created_at DESC, o.id DESC
        ")->fetchAll();

        $feedback = $pdo->query("
            SELECT f.*, o.customer_name
            FROM feedback f
            JOIN orders o ON f.order_id = o.id
            ORDER BY f.created_at DESC
        ")->fetchAll();

        response(true, "Admin data loaded", [
            "orders" => $orders,
            "feedback" => $feedback
        ]);
    }

    // 7. ADMIN SET DELIVERY DATE AND TIME

    elseif ($action === "schedule") {

        adminRequired();

        $data = input();

        $id = (int)($data["order_id"] ?? 0);
        $date = trim($data["delivery_date"] ?? "");
        $time = substr(trim($data["delivery_time"] ?? ""), 0, 5);

        $dateObject = DateTime::createFromFormat("!Y-m-d", $date);
        $timeObject = DateTime::createFromFormat("!H:i", $time);

        if (
            !$id ||
            !$dateObject ||
            $dateObject->format("Y-m-d") !== $date ||
            !$timeObject ||
            $timeObject->format("H:i") !== $time
        ) {
            http_response_code(422);
            response(false, "Invalid delivery date or time");
        }

        $delivery = new DateTime("$date $time");

        if ($delivery <= new DateTime()) {
            http_response_code(422);
            response(false, "Select a future delivery time");
        }

        $stmt = $pdo->prepare("
            UPDATE orders
            SET delivery_date = ?,
                delivery_time = ?,
                status = 'Delivery Scheduled'
            WHERE id = ?
        ");

        $stmt->execute([$date, $time, $id]);

        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare("SELECT id FROM orders WHERE id = ?");
            $check->execute([$id]);

            if (!$check->fetch()) {
                http_response_code(404);
                response(false, "Order not found");
            }
        }

        response(true, "Delivery scheduled successfully");
    }

    // 8. MARK DELIVERY SUCCESSFUL

    elseif ($action === "deliver") {

        adminRequired();

        $data = input();
        $id = (int)($data["order_id"] ?? 0);

        $stmt = $pdo->prepare("
            UPDATE orders
            SET status = 'Delivery Successful'
            WHERE id = ?
            AND delivery_date IS NOT NULL
            AND delivery_time IS NOT NULL
        ");

        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            http_response_code(422);
            response(false, "Order not found or not scheduled");
        }

        response(true, "Delivery Successful");
    }

    // 9. CUSTOMER FEEDBACK

    elseif ($action === "feedback") {

        $data = input();
        $user = currentUser($pdo);

        $id = (int)($data["order_id"] ?? 0);
        $phone = trim($data["phone"] ?? ($user["phone"] ?? ""));
        $rating = (int)($data["rating"] ?? 0);
        $comments = trim($data["comments"] ?? "");

        if (
            !$id ||
            (!$user && !preg_match('/^[6-9][0-9]{9}$/', $phone)) ||
            $rating < 1 ||
            $rating > 5 ||
            $comments === "" ||
            mb_strlen($comments) > 2000
        ) {
            http_response_code(422);
            response(false, "Please enter valid feedback");
        }

        if ($user) {
            $stmt = $pdo->prepare("
                SELECT id FROM orders
                WHERE id = ?
                AND (user_id = ? OR customer_phone = ?)
                AND status = 'Delivery Successful'
            ");
            $stmt->execute([$id, (int)$user["id"], $phone !== "" ? $phone : $user["phone"]]);
        } else {
            $stmt = $pdo->prepare("
                SELECT id FROM orders
                WHERE id = ?
                AND customer_phone = ?
                AND status = 'Delivery Successful'
            ");
            $stmt->execute([$id, $phone]);
        }

        if (!$stmt->fetch()) {
            http_response_code(403);
            response(false, "Feedback allowed only for delivered orders");
        }

        $stmt = $pdo->prepare("
            INSERT INTO feedback
            (order_id, rating, comments)
            VALUES (?, ?, ?)
        ");

        try {
            $stmt->execute([$id, $rating, $comments]);
        } catch (PDOException $e) {
            if ($e->getCode() === "23000") {
                http_response_code(409);
                response(false, "Feedback already submitted");
            }
            throw $e;
        }

        response(true, "THANK YOU! Feedback submitted successfully");
    }

    else {
        http_response_code(404);
        response(false, "Invalid API request");
    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    http_response_code(500);
    response(false, "Server error. Check PHP error logs.");
}

?>
