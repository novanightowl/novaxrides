<?php
/**
 * File: vehicles.php
 * Purpose: Handles all vehicle-related logic (add, suggest, list, set active).
 * UPDATED: Saves fuel_type, consumption_source. Includes delete action.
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
if ($mysqli->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}
$mysqli->set_charset("utf8mb4");

// --- Auth Middleware ---
function get_current_user($mysqli) {
    // (Auth function remains the same)
    $headers = getallheaders(); $token = null;
    if (isset($headers['Authorization']) && preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) { $token = $matches[1]; }
    if (!$token || !class_exists('Firebase\JWT\JWT')) return null;
    try {
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256')); $user_id = $decoded->data->user_id;
        $stmt = $mysqli->prepare("SELECT id, role FROM users WHERE id = ?"); $stmt->bind_param("i", $user_id);
        $stmt->execute(); $result = $stmt->get_result(); $user = $result->fetch_assoc(); $stmt->close(); return $user;
    } catch (Exception $e) { return null; }
}

$user = get_current_user($mysqli);
if (!$user || ($user['role'] !== 'driver' && $user['role'] !== 'promover')) { // Allow promover too? Maybe.
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Unauthorized: Driver role required.']));
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

switch ($action) {
    case 'get_my_vehicles':
        handle_get_my_vehicles($mysqli, $user['id']);
        break;
    case 'suggest_car':
        handle_suggest_car($mysqli, $_GET['q']);
        break;
    case 'add_vehicle':
        handle_add_vehicle($mysqli, $user['id'], $data);
        break;
    case 'set_active_vehicle':
        handle_set_active($mysqli, $user['id'], $data['vehicle_id']);
        break;
    case 'delete_vehicle':
        handle_delete_vehicle($mysqli, $user['id'], $data['vehicle_id']);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid vehicle action']);
        break;
}

$mysqli->close();

// --- Function Implementations ---

function handle_get_my_vehicles($mysqli, $driver_id) {
    $stmt = $mysqli->prepare("SELECT id, make, model, year, registration_number, fuel_type, consumption_l_per_100km, verification_status, is_active FROM vehicles WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->bind_param("i", $driver_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $vehicles = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'vehicles' => $vehicles]);
}

function handle_suggest_car($mysqli, $query) {
    // --- MOCK API RESPONSE ---
    $mock_data = [
        ['make' => 'Toyota', 'model' => 'Corolla', 'year' => '2019', 'variant' => '1.8 Quest Auto', 'fuel_type' => 'petrol', 'consumption' => 7.1],
        ['make' => 'Toyota', 'model' => 'Hilux', 'year' => '2020', 'variant' => '2.4GD-6 SRX 4x4', 'fuel_type' => 'diesel', 'consumption' => 7.8],
        ['make' => 'Volkswagen', 'model' => 'Polo', 'year' => '2021', 'variant' => '1.0 TSI Comfortline', 'fuel_type' => 'petrol', 'consumption' => 5.4],
        ['make' => 'Ford', 'model' => 'Ranger', 'year' => '2022', 'variant' => '2.0 SiT XLT', 'fuel_type' => 'diesel', 'consumption' => 6.8],
        ['make' => 'BMW', 'model' => '3 Series', 'year' => '2018', 'variant' => '320d M Sport', 'fuel_type' => 'diesel', 'consumption' => 4.8]
    ];
    $suggestions = array_filter($mock_data, function($car) use ($query) {
        return stripos($car['make'] . ' ' . $car['model'] . ' ' . $car['year'] . ' ' . $car['variant'], $query) !== false;
    });
    echo json_encode(['success' => true, 'suggestions' => array_values($suggestions)]);
}

function handle_add_vehicle($mysqli, $driver_id, $data) {
    // TODO: Handle file uploads for `photos` and store paths in JSON
    $photos_json = json_encode([]); // Placeholder
    $consumption_source = $data['consumption_source'] ?? 'manual'; // Get source from input

    $stmt = $mysqli->prepare("INSERT INTO vehicles 
        (user_id, make, model, year, variant, fuel_type, consumption_l_per_100km, consumption_source, registration_number, photos, verification_status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
        
    if ($stmt === false) { die(json_encode(['success' => false, 'message' => 'DB prepare error: ' . $mysqli->error])); }

    $stmt->bind_param("isssssdsss", 
        $driver_id,
        $data['make'],
        $data['model'],
        $data['year'],
        $data['variant'],
        $data['fuel_type'],
        $data['consumption'],
        $consumption_source, // Save source
        $data['registration_number'],
        $photos_json
    );
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Vehicle added successfully and is pending verification.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    $stmt->close();
}

function handle_set_active($mysqli, $driver_id, $vehicle_id) {
    $mysqli->begin_transaction();
    try {
        // Deactivate others
        $stmt_deact = $mysqli->prepare("UPDATE vehicles SET is_active = 0 WHERE user_id = ?");
        $stmt_deact->bind_param("i", $driver_id);
        $stmt_deact->execute();
        $stmt_deact->close();
        
        // Activate selected (only if approved)
        $stmt_act = $mysqli->prepare("UPDATE vehicles SET is_active = 1 WHERE id = ? AND user_id = ? AND verification_status = 'approved'");
        $stmt_act->bind_param("ii", $vehicle_id, $driver_id);
        $stmt_act->execute();
        
        if ($stmt_act->affected_rows === 0) {
            $stmt_act->close();
            // Check if the vehicle exists and belongs to the user but wasn't approved
            $check_stmt = $mysqli->prepare("SELECT verification_status FROM vehicles WHERE id = ? AND user_id = ?");
            $check_stmt->bind_param("ii", $vehicle_id, $driver_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();
            if ($check_result && $check_result['verification_status'] !== 'approved') {
                 throw new Exception("Could not set active. Vehicle must be approved first.");
            } else {
                 throw new Exception("Could not set active. Vehicle not found or does not belong to user.");
            }
        }
        $stmt_act->close();
        
        $mysqli->commit();
        echo json_encode(['success' => true, 'message' => 'Active vehicle set.']);
    } catch (Exception $e) {
        $mysqli->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function handle_delete_vehicle($mysqli, $driver_id, $vehicle_id) {
     $stmt = $mysqli->prepare("DELETE FROM vehicles WHERE id = ? AND user_id = ?");
     $stmt->bind_param("ii", $vehicle_id, $driver_id);
     
     if ($stmt->execute()) {
         if ($stmt->affected_rows > 0) {
             echo json_encode(['success' => true, 'message' => 'Vehicle deleted.']);
         } else {
             echo json_encode(['success' => false, 'message' => 'Vehicle not found or does not belong to user.']);
         }
     } else {
         echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
     }
     $stmt->close();
}