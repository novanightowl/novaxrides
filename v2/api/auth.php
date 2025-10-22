<?php
/**
 * File: auth.php
 * Purpose: Handles user authentication (signup, login), role selection, and verification uploads.
 */

// Include dependencies
require_once 'config.php';
// --- JWT Library ---
// This assumes you've installed 'firebase/php-jwt' via Composer
// If not, you need to manually include the JWT files
// require_once 'path/to/vendor/autoload.php';
// For this example, I'll assume a 'vendor' folder exists
@include_once 'vendor/autoload.php'; 
if (!class_exists('Firebase\JWT\JWT')) {
    // Fallback or error if JWT class doesn't exist
    // For now, we'll just define a dummy class to avoid fatal errors if not installed
    if (!class_exists('Firebase\JWT\JWT')) { class JWT {} }
    if (!class_exists('Firebase\JWT\Key')) { class Key {} }
     // In a real app, you MUST install the library
}
// --- End JWT Check ---

use \Firebase\JWT\JWT;
use \Firebase\JWT\Key;

header('Content-Type: application/json');

// --- Database Connection ---
$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

// --- Main Logic ---
$data = json_decode(file_get_contents('php://input'), true);
$action = $_POST['action'] ?? $data['action'] ?? '';

// --- JWT Helper Functions ---
function get_bearer_token() {
    $headers = getallheaders();
    if (isset($headers['Authorization'])) {
        if (preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) {
            return $matches[1];
        }
    }
    return null;
}

function validate_token($token) {
    if (!$token || !class_exists('Firebase\JWT\JWT')) return null;
    try {
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256'));
        return (array) $decoded->data;
    } catch (Exception $e) {
        return null;
    }
}

// --- Main Switch for Actions ---
switch ($action) {
    case 'signup':
        handle_signup($mysqli, $data);
        break;
    case 'login':
        handle_login($mysqli, $data);
        break;
    case 'set_role':
        $token_data = validate_token(get_bearer_token());
        if (!$token_data) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit();
        }
        handle_set_role($mysqli, $token_data['user_id'], $data['role']);
        break;
    case 'upload_docs':
        $token_data = validate_token(get_bearer_token());
        if (!$token_data) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit();
        }
        handle_doc_upload($mysqli, $token_data['user_id']);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

$mysqli->close();

// --- Function Implementations ---

function handle_signup($mysqli, $data) {
    $name = $data['name'] ?? '';
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    if (empty($name) || empty($email) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        return;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email format']);
        return;
    }

    // Check if email already exists
    $stmt = $mysqli->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Email already registered']);
        return;
    }
    $stmt->close();

    // Hash password and insert user
    $password_hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $mysqli->prepare("INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $name, $email, $password_hash);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Signup successful']);
    } else {
        echo json_encode(['success' => false, 'message' => 'An error occurred']);
    }
    $stmt->close();
}

function handle_login($mysqli, $data) {
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    $stmt = $mysqli->prepare("SELECT id, name, password_hash, role, verification_status FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($user = $result->fetch_assoc()) {
        if (password_verify($password, $user['password_hash'])) {
            // Generate JWT
            $jwt = '';
            if (class_exists('Firebase\JWT\JWT')) {
                $payload = [
                    'iss' => "http://novaxrides.com",
                    'aud' => "http://novaxrides.com",
                    'iat' => time(),
                    'exp' => time() + (60 * 60 * 24), // 24 hours
                    'data' => [
                        'user_id' => $user['id'],
                        'email' => $email
                    ]
                ];
                $jwt = JWT::encode($payload, JWT_SECRET, 'HS256');
            }

            unset($user['password_hash']); // Don't send hash to client
            echo json_encode([
                'success' => true, 
                'token' => $jwt,
                'user' => $user
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
    }
    $stmt->close();
}

function handle_set_role($mysqli, $user_id, $role) {
    if (!in_array($role, ['rider', 'driver', 'promover'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid role']);
        return;
    }
    $stmt = $mysqli->prepare("UPDATE users SET role = ? WHERE id = ?");
    $stmt->bind_param("si", $role, $user_id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Role updated']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update role']);
    }
    $stmt->close();
}

function handle_doc_upload($mysqli, $user_id) {
    if (!file_exists(UPLOAD_DIR)) {
        if (!mkdir(UPLOAD_DIR, 0777, true)) {
             echo json_encode(['success' => false, 'message' => 'Failed to create upload directory.']);
             return;
        }
    }

    $files_uploaded = [];
    $doc_types = [];

    // Process each potential file upload
    $upload_map = [
        'id_document' => 'id',
        'driver_license' => 'license',
        'car_papers' => 'car_papers'
    ];

    foreach ($upload_map as $file_key => $doc_type) {
        if (isset($_FILES[$file_key]) && $_FILES[$file_key]['error'] == 0) {
            $file = $_FILES[$file_key];
            // Sanitize filename
            $filename = preg_replace("/[^a-zA-Z0-9\._-]/", "", basename($file['name']));
            $unique_filename = uniqid() . '-' . $filename;
            $target_path = UPLOAD_DIR . $unique_filename;

            if (move_uploaded_file($file['tmp_name'], $target_path)) {
                // IMPORTANT: The file path should be stored relative to a non-public dir if possible
                $files_uploaded[] = $target_path;
                $doc_types[] = $doc_type;
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to move uploaded file. Check directory permissions.']);
                return;
            }
        }
    }
    
    if (empty($files_uploaded)) {
        echo json_encode(['success' => false, 'message' => 'No files were uploaded.']);
        return;
    }

    // Insert records into the verifications table
    $mysqli->begin_transaction();
    try {
        $stmt = $mysqli->prepare("INSERT INTO verifications (user_id, document_type, file_path) VALUES (?, ?, ?)");
        foreach ($files_uploaded as $index => $path) {
            $stmt->bind_param("iss", $user_id, $doc_types[$index], $path);
            $stmt->execute();
        }
        
        // Update user status to pending
        $update_stmt = $mysqli->prepare("UPDATE users SET verification_status = 'pending' WHERE id = ?");
        $update_stmt->bind_param("i", $user_id);
        $update_stmt->execute();

        $mysqli->commit();
        echo json_encode(['success' => true, 'message' => 'Documents uploaded successfully.']);
    } catch (Exception $e) {
        $mysqli->rollback();
        echo json_encode(['success' => false, 'message' => 'Database error during upload.']);
    }
}