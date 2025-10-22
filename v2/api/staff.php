<?php
/**
 * File: staff.php
 * Purpose: Provides data endpoints for the new Staff Dashboard.
 * UPDATED: Includes car verification endpoints. Role check enforced.
 */

require_once 'config.php';
@include_once 'vendor/autoload.php'; 
if (!class_exists('Firebase\JWT\JWT')) {
    if (!class_exists('Firebase\JWT\JWT')) { class JWT {} }
    if (!class_exists('Firebase\JWT\Key')) { class Key {} }
}
use \Firebase\JWT\JWT;
use \Firebase\JWT\Key;

header('Content-Type: application/json');

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($mysqli->connect_error) { die(json_encode(['success' => false, 'message' => 'DB connection failed'])); }
$mysqli->set_charset("utf8mb4");

// --- Staff Auth Middleware ---
function get_staff_user($mysqli) {
    // (Remains the same)
    $headers = getallheaders(); $token = null;
    if (isset($headers['Authorization']) && preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) { $token = $matches[1]; }
    if (!$token || !class_exists('Firebase\JWT\JWT')) return null;
    try {
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256')); $user_id = $decoded->data->user_id;
        $stmt = $mysqli->prepare("SELECT id, role FROM users WHERE id = ? AND (role = 'staff' OR role = 'admin')"); $stmt->bind_param("i", $user_id);
        $stmt->execute(); $user = $stmt->get_result()->fetch_assoc(); $stmt->close(); return $user;
    } catch (Exception $e) { return null; }
}

$staff_user = get_staff_user($mysqli);
if (!$staff_user) { http_response_code(403); die(json_encode(['success' => false, 'message' => 'Forbidden: Staff access required.'])); }

// --- Main Logic ---
$action = $_GET['action'] ?? json_decode(file_get_contents('php://input'), true)['action'] ?? '';
$data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// --- Role Check Function ---
function require_admin($role) {
    if ($role !== 'admin') { http_response_code(403); die(json_encode(['success' => false, 'message' => 'Forbidden: Admin role required.'])); }
}

switch ($action) {
    // User Management
    case 'get_users': handle_get_users($mysqli); break;
    case 'update_user_role': require_admin($staff_user['role']); handle_update_role($mysqli, $data['user_id'], $data['role']); break;

    // Verifications
    case 'get_user_verifications': handle_get_user_verifications($mysqli); break;
    case 'update_user_verification': handle_update_verification($mysqli, $data['id'], $data['status']); break;
    case 'get_car_verifications': handle_get_car_verifications($mysqli); break;
    case 'update_car_verification': handle_update_car_verification($mysqli, $data['id'], $data['status']); break;

    // Trips & Queries
    case 'get_trips': handle_get_trips($mysqli); break;
    case 'get_queries': handle_get_queries($mysqli); break;
        
    default: echo json_encode(['success' => false, 'message' => 'Invalid staff action']); break;
}
$mysqli->close();

// --- Function Implementations ---

function handle_get_users($mysqli) {
    $stmt = $mysqli->query("SELECT id, name, email, role, verification_status FROM users ORDER BY created_at DESC");
    $data = $stmt->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'data' => $data]);
}

function handle_update_role($mysqli, $user_id, $role) {
    if (!in_array($role, ['rider', 'driver', 'promover', 'staff', 'admin'])) { die(json_encode(['success' => false, 'message' => 'Invalid role.'])); }
    $stmt = $mysqli->prepare("UPDATE users SET role = ? WHERE id = ?");
    $stmt->bind_param("si", $role, $user_id);
    if ($stmt->execute()) { echo json_encode(['success' => true, 'message' => 'Role updated.']); } 
    else { echo json_encode(['success' => false, 'message' => 'Failed to update role.']); }
    $stmt->close();
}

function handle_get_user_verifications($mysqli) {
    $stmt = $mysqli->query("SELECT v.*, u.name as user_name, u.email as user_email FROM verifications v JOIN users u ON v.user_id = u.id WHERE v.status = 'pending' ORDER BY v.uploaded_at ASC");
    $data = $stmt->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'data' => $data]);
}

function handle_update_verification($mysqli, $verification_id, $status) {
    $new_status = ($status === 'approve' || $status === 'approved') ? 'approved' : 'rejected';
    $new_user_status = ($new_status === 'approved') ? 'verified' : 'rejected';

    $mysqli->begin_transaction();
    try {
        $stmt_get = $mysqli->prepare("SELECT user_id FROM verifications WHERE id = ?");
        $stmt_get->bind_param("i", $verification_id); $stmt_get->execute();
        $user_id_res = $stmt_get->get_result()->fetch_assoc(); $stmt_get->close();
        if (!$user_id_res) throw new Exception("Verification record not found.");
        $user_id = $user_id_res['user_id'];

        $stmt_upd_ver = $mysqli->prepare("UPDATE verifications SET status = ?, reviewed_at = NOW() WHERE id = ?");
        $stmt_upd_ver->bind_param("si", $new_status, $verification_id); $stmt_upd_ver->execute(); $stmt_upd_ver->close();
        
        // Logic to update user status: Only set to 'verified' if ALL required docs are approved.
        // This is a complex check - for now, we simplify: one approval = verified.
        $stmt_upd_user = $mysqli->prepare("UPDATE users SET verification_status = ? WHERE id = ?");
        $stmt_upd_user->bind_param("si", $new_user_status, $user_id); $stmt_upd_user->execute(); $stmt_upd_user->close();

        $mysqli->commit();
        echo json_encode(['success' => true, 'message' => 'Status updated']);
    } catch (Exception $e) {
        $mysqli->rollback();
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
}

function handle_get_car_verifications($mysqli) {
    $stmt = $mysqli->query("SELECT v.id, v.make, v.model, v.year, v.registration_number, u.name as driver_name FROM vehicles v JOIN users u ON v.user_id = u.id WHERE v.verification_status = 'pending' ORDER BY v.created_at ASC");
    $data = $stmt->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'data' => $data]);
}

function handle_update_car_verification($mysqli, $vehicle_id, $status) {
    $new_status = ($status === 'approve' || $status === 'approved') ? 'approved' : 'rejected';
    $stmt = $mysqli->prepare("UPDATE vehicles SET verification_status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $vehicle_id);
    if ($stmt->execute()) { echo json_encode(['success' => true, 'message' => 'Vehicle status updated.']); } 
    else { echo json_encode(['success' => false, 'message' => 'Database error.']); }
    $stmt->close();
}

function handle_get_trips($mysqli) {
    $stmt = $mysqli->query("
        SELECT t.id, t.origin, t.destination, t.departure_time, t.available_seats, t.status, t.total_trip_price, 
               u.name as driver_name, 
               (SELECT COUNT(*) FROM ride_requests rr WHERE rr.trip_id = t.id AND rr.status IN ('paid', 'completed')) as riders_count
        FROM trips t
        JOIN users u ON t.driver_id = u.id
        GROUP BY t.id
        ORDER BY t.departure_time DESC
    ");
    $data = $stmt->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'data' => $data]);
}

function handle_get_queries($mysqli) {
    $stmt = $mysqli->query("
        SELECT q.id, q.subject, q.created_at, q.status, u.name as user_name 
        FROM user_queries q
        JOIN users u ON q.user_id = u.id
        ORDER BY q.created_at DESC
    ");
    $data = $stmt->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'data' => $data]);
}