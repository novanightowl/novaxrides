<?php
/**
 * File: payments.php
 * Purpose: Handles payment processing via a mock "PayGate" API.
 * UPDATED: Uses base_price (driver_payout) and platform_fee from ride_request for split.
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

// --- Auth Middleware (Simplified) ---
function get_current_user($mysqli) {
    // (Remains the same)
    $headers = getallheaders(); $token = null;
    if (isset($headers['Authorization']) && preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) { $token = $matches[1]; }
    if (!$token || !class_exists('Firebase\JWT\JWT')) return null;
    try {
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256')); $user_id = $decoded->data->user_id;
        $stmt = $mysqli->prepare("SELECT id, verification_status FROM users WHERE id = ?"); $stmt->bind_param("i", $user_id);
        $stmt->execute(); $user = $stmt->get_result()->fetch_assoc(); $stmt->close(); return $user;
    } catch (Exception $e) { return null; }
}

// --- Main Logic ---
$user = get_current_user($mysqli);
if (!$user) { http_response_code(401); die(json_encode(['success' => false, 'message' => 'Unauthorized'])); }
if ($user['verification_status'] !== 'verified') { http_response_code(403); die(json_encode(['success' => false, 'message' => 'User must be verified to pay.'])); }

$data = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? '';

if ($action === 'process_payment') {
    handle_payment($mysqli, $user['id'], $data);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid payment action']);
}
$mysqli->close();

// --- Mock PayGate API Function ---
function call_paygate_api($payment_details) {
    // (Remains the same - uses split_details passed to it)
    if (PAYGATE_API_KEY === 'YOUR_PAYGATE_API_KEY') { return ['success' => false, 'message' => 'PayGate API keys not configured.', 'transaction_id' => null]; }
    sleep(1);
    if (strpos($payment_details['payment_token']['cardNumber'], '4242') === 0) { return ['success' => true, 'message' => 'Payment processed.', 'transaction_id' => 'txn_' . uniqid()]; } 
    else { return ['success' => false, 'message' => 'Payment declined.', 'transaction_id' => null]; }
}

function handle_payment($mysqli, $user_id, $data) {
    $booking_details = $data['bookingDetails'];
    $payment_token = $data['paymentMethod'];
    $total_amount = (float)$booking_details['amount'];
    
    // Initialize split amounts
    $service_fee = 0; // Platform share
    $driver_payout = 0; // Driver share

    $mysqli->begin_transaction();
    try {
        if ($booking_details['type'] === 'ride') {
            // --- RIDE PAYMENT ---
            $request_id = $booking_details['requestId'];
            
            // 1. Get request details including pre-calculated costs & lock row
            $stmt_req = $mysqli->prepare("SELECT driver_id, trip_id, seats, base_price, platform_fee, total_price 
                                          FROM ride_requests 
                                          WHERE id = ? AND rider_id = ? AND status = 'confirmed' FOR UPDATE");
            $stmt_req->bind_param("ii", $request_id, $user_id);
            $stmt_req->execute();
            $request_data = $stmt_req->get_result()->fetch_assoc();
            $stmt_req->close();

            if (!$request_data) { throw new Exception("Ride request not found or not in 'confirmed' state."); }
            
            // 2. Verify amounts and assign split
            if (abs((float)$request_data['total_price'] - $total_amount) > 0.01) { throw new Exception("Price mismatch."); }
            
            $service_fee = (float)$request_data['platform_fee']; // Use stored platform fee
            $driver_payout = (float)$request_data['base_price']; // Use stored base price (driver share)
            $driver_id = $request_data['driver_id'];
            $trip_id = $request_data['trip_id'];
            $seats = $request_data['seats'];

        } else {
            // --- PROMOVER PAYMENT ---
            $details = $booking_details['details'];
            // Recalculate cost for verification
            $costs = [
                'vehicleFee' => VEHICLE_FEE[$details['vehicleType']] ?? 0,
                'loadingFee' => $details['needsLoadingHelp'] ? LOADING_HELP_FEE : 0,
                'serviceFee' => DEFAULT_BASE_TRIP_FEE // Use base config fee for Promover platform share
            ];
            $calc_total = $costs['vehicleFee'] + $costs['loadingFee'] + $costs['serviceFee'];
            
            if (abs($calc_total - $total_amount) > 0.01) { throw new Exception("Promover price mismatch."); }
            
            // For Promover, platform gets the service fee, the rest is "payout" (could go to mover later)
            $service_fee = $costs['serviceFee'];
            $driver_payout = $costs['vehicleFee'] + $costs['loadingFee']; // Mover payout part
        }

        // 3. Call the payment gateway with correct split amounts
        $paygate_request = [
            'amount' => $total_amount,
            'currency' => 'ZAR',
            'payment_token' => $payment_token,
            'split_details' => [
                ['account' => 'novaxrides_platform_account', 'amount' => $service_fee],
                ['account' => 'driver_or_mover_account_id', 'amount' => $driver_payout] // Fetch driver's connected account ID here
            ]
        ];
        
        $paygate_response = call_paygate_api($paygate_request);

        if ($paygate_response['success']) {
            $booking_id = null;
            $promover_id = null;
            
            if ($booking_details['type'] === 'ride') {
                // 4a. Create final booking
                $stmt_book = $mysqli->prepare("INSERT INTO bookings (ride_request_id, rider_id, driver_id, total_price, status) VALUES (?, ?, ?, ?, 'confirmed')");
                $stmt_book->bind_param("iiid", $request_id, $user_id, $driver_id, $total_amount);
                $stmt_book->execute();
                $booking_id = $stmt_book->insert_id; $stmt_book->close();

                // 5a. Update ride_request to 'paid'
                $stmt_update_req = $mysqli->prepare("UPDATE ride_requests SET status = 'paid' WHERE id = ?");
                $stmt_update_req->bind_param("i", $request_id);
                $stmt_update_req->execute(); $stmt_update_req->close();

                // 6a. Update available seats on the driver's trip
                $update_stmt = $mysqli->prepare("UPDATE trips SET available_seats = GREATEST(0, available_seats - ?) WHERE id = ?"); // Use GREATEST to avoid negative seats
                $update_stmt->bind_param("ii", $seats, $trip_id);
                $update_stmt->execute(); $update_stmt->close();

            } else { // 'promover'
                // 4b. Create promover booking
                $details = $booking_details['details'];
                $item_list_json = json_encode($details['items']);
                $datetime = $details['date'] . ' ' . ($details['time'] === 'ASAP' ? date('H:i:s') : $details['time']); // Use current time if ASAP
                
                $stmt_promo = $mysqli->prepare("INSERT INTO promover_bookings (client_id, origin, destination, moving_date, vehicle_type, needs_loading_help, item_list, total_price, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')");
                $stmt_promo->bind_param("issssisds", $user_id, $details['origin'], $details['destination'], $datetime, $details['vehicleType'], $details['needsLoadingHelp'], $item_list_json, $total_amount);
                $stmt_promo->execute();
                $promover_id = $stmt_promo->insert_id; $stmt_promo->close();
            }

            // 7. Record the successful payment with the correct split amounts
            $stmt_pay = $mysqli->prepare("INSERT INTO payments (user_id, booking_id, promover_booking_id, amount, service_fee, driver_payout, paygate_transaction_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'succeeded')");
            $stmt_pay->bind_param("iiiddss", $user_id, $booking_id, $promover_id, $total_amount, $service_fee, $driver_payout, $paygate_response['transaction_id']);
            $stmt_pay->execute(); $stmt_pay->close();

            $mysqli->commit();
            echo json_encode(['success' => true, 'message' => 'Payment successful and booking confirmed.']);

        } else {
            // Payment failed at gateway, throw exception to trigger rollback and failure logging
            throw new Exception($paygate_response['message']);
        }
    } catch (Exception $e) {
        $mysqli->rollback();
        // Log failed payment attempt
        $txn_id = 'failed_' . uniqid();
        $stmt_fail = $mysqli->prepare("INSERT INTO payments (user_id, amount, service_fee, driver_payout, paygate_transaction_id, status) VALUES (?, ?, ?, ?, ?, 'failed')");
        // Use the calculated/retrieved split amounts for logging failure
        $stmt_fail->bind_param("iddss", $user_id, $total_amount, $service_fee, $driver_payout, $txn_id);
        @$stmt_fail->execute(); // Use @ to suppress errors if this fails too
        if($stmt_fail) $stmt_fail->close();
        
        error_log("Payment Error: User {$user_id}, Amount {$total_amount}, Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Payment failed: ' . $e->getMessage()]);
    }
}