<?php
// Izinkan akses dari semua domain (penting untuk API)
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

// Konfigurasi Database (Ganti dengan kredensial Hostinger Anda)
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'u759560335_wildan'); // Ganti
define('DB_PASSWORD', 'ArjunaWildan1.'); // Ganti
define('DB_NAME', 'u759560335_EcoTrack'); // Ganti

// Nama Tabel
define('USER_TABLE', 'users_smada');
define('TRACK_TABLE', 'daily_track_smada');
define('LOG_TABLE', 'activity_log_smada');

// Fungsi Koneksi Database
function connectDB() {
    try {
        $conn = new PDO("mysql:host=" . DB_SERVER . ";dbname=" . DB_NAME, DB_USERNAME, DB_PASSWORD);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conn;
    } catch(PDOException $e) {
        http_response_code(500);
        die(json_encode(["success" => false, "message" => "Database Error: " . $e->getMessage()]));
    }
}

// Ambil data POST (untuk memudahkan, gunakan $_POST, atau lebih baik json_decode(file_get_contents("php://input")))
$request_data = $_POST;
if (!isset($request_data['action'])) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Aksi tidak ditentukan."]);
    exit();
}

$action = $request_data['action'];
$conn = connectDB();

switch ($action) {
    case 'register':
        registerUser($conn, $request_data);
        break;
    case 'login':
        loginUser($conn, $request_data);
        break;
    case 'submitDailyTrack':
        submitDailyTrack($conn, $request_data);
        break;
    case 'getUserData':
        getUserData($conn, $request_data);
        break;
    default:
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Aksi tidak valid."]);
        break;
}


// --- FUNGSI UTAMA ---

function registerUser($conn, $data) {
    $username = $data['username'] ?? '';
    $password = $data['password'] ?? '';
    $full_name = $data['full_name'] ?? '';
    $age = $data['age'] ?? 0;
    $city = $data['city'] ?? '';
    
    // Validasi input
    if (empty($username) || empty($password) || empty($full_name) || empty($city)) {
        echo json_encode(["success" => false, "message" => "Lengkapi semua data."]);
        return;
    }

    // Gunakan password_hash untuk keamanan yang lebih baik di dunia nyata
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $conn->prepare("INSERT INTO " . USER_TABLE . " (username, password, full_name, age, city) VALUES (:u, :p, :n, :a, :c)");
        $stmt->bindParam(':u', $username);
        $stmt->bindParam(':p', $hashed_password); // Simpan hash
        $stmt->bindParam(':n', $full_name);
        $stmt->bindParam(':a', $age);
        $stmt->bindParam(':c', $city);
        $stmt->execute();

        echo json_encode(["success" => true, "message" => "Registrasi berhasil!", "user_id" => $conn->lastInsertId()]);
    } catch (PDOException $e) {
        if ($e->errorInfo[1] == 1062) { // Kode error MySQL untuk duplicate entry (UNIQUE constraint)
            echo json_encode(["success" => false, "message" => "Username sudah dipakai!"]);
        } else {
            echo json_encode(["success" => false, "message" => "Error registrasi: " . $e->getMessage()]);
        }
    }
}

function loginUser($conn, $data) {
    $username = $data['username'] ?? '';
    $password = $data['password'] ?? '';

    if (empty($username) || empty($password)) {
        echo json_encode(["success" => false, "message" => "Username atau password kosong."]);
        return;
    }

    $stmt = $conn->prepare("SELECT * FROM " . USER_TABLE . " WHERE username = :u");
    $stmt->bindParam(':u', $username);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Di dunia nyata, gunakan password_verify
    if ($user && password_verify($password, $user['password'])) {
        // Hapus password dari response
        unset($user['password']);
        
        // Ambil data log aktivitas terbaru
        $log_stmt = $conn->prepare("SELECT activity_type, description, points_change, created_at FROM " . LOG_TABLE . " WHERE user_id = :uid ORDER BY created_at DESC LIMIT 10");
        $log_stmt->bindParam(':uid', $user['id']);
        $log_stmt->execute();
        $activities = $log_stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(["success" => true, "message" => "Login sukses!", "user" => $user, "activities" => $activities]);
    } else {
        echo json_encode(["success" => false, "message" => "Username/Password salah!"]);
    }
}

function submitDailyTrack($conn, $data) {
    $user_id = $data['user_id'] ?? 0;
    $action_type = $data['action'] ?? '';
    $detail = $data['detail'] ?? '';
    $points = $data['points'] ?? 0;
    $proof_data = $data['proof_data'] ?? ''; // GPS data
    
    if ($user_id <= 0 || empty($action_type) || $points <= 0) {
        echo json_encode(["success" => false, "message" => "Data aksi harian tidak lengkap."]);
        return;
    }
    
    try {
        // 1. Catat Aksi Harian
        $stmt = $conn->prepare("INSERT INTO " . TRACK_TABLE . " (user_id, action_type, detail, points_awarded, proof_data) VALUES (:uid, :act, :det, :pts, :proof)");
        $stmt->bindParam(':uid', $user_id);
        $stmt->bindParam(':act', $action_type);
        $stmt->bindParam(':det', $detail);
        $stmt->bindParam(':pts', $points);
        $stmt->bindParam(':proof', $proof_data);
        $stmt->execute();

        // 2. Update Total Poin Pengguna
        $stmt_update = $conn->prepare("UPDATE " . USER_TABLE . " SET points = points + :pts WHERE id = :uid");
        $stmt_update->bindParam(':pts', $points);
        $stmt_update->bindParam(':uid', $user_id);
        $stmt_update->execute();
        
        // 3. Catat ke Log Aktivitas
        $log_desc = "Catat Aksi Harian: {$action_type}";
        $stmt_log = $conn->prepare("INSERT INTO " . LOG_TABLE . " (user_id, activity_type, description, points_change) VALUES (:uid, 'DAILY_TRACK', :desc, :pts)");
        $stmt_log->bindParam(':uid', $user_id);
        $stmt_log->bindParam(':desc', $log_desc);
        $stmt_log->bindParam(':pts', $points);
        $stmt_log->execute();

        echo json_encode(["success" => true, "message" => "Aksi berhasil dicatat!", "points_gained" => $points]);
    } catch (PDOException $e) {
        echo json_encode(["success" => false, "message" => "Error mencatat aksi: " . $e->getMessage()]);
    }
}

function getUserData($conn, $data) {
    $user_id = $data['user_id'] ?? 0;

    if ($user_id <= 0) {
        echo json_encode(["success" => false, "message" => "ID Pengguna tidak valid."]);
        return;
    }
    
    // Logika ini mirip login, tapi untuk mengambil data terbaru setelah update poin
    $stmt = $conn->prepare("SELECT id, username, full_name, city, points FROM " . USER_TABLE . " WHERE id = :uid");
    $stmt->bindParam(':uid', $user_id);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $log_stmt = $conn->prepare("SELECT activity_type, description, points_change, created_at FROM " . LOG_TABLE . " WHERE user_id = :uid ORDER BY created_at DESC LIMIT 10");
    $log_stmt->bindParam(':uid', $user_id);
    $log_stmt->execute();
    $activities = $log_stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($user) {
        echo json_encode(["success" => true, "user" => $user, "activities" => $activities]);
    } else {
        echo json_encode(["success" => false, "message" => "Pengguna tidak ditemukan."]);
    }
}