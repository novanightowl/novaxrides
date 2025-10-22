<?php
/**
 * File: trips.php
 * Purpose: Handles all ride-related logic.
 * UPDATED: Implements full cost calculation engine, saves detailed costs, uses config DB.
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
error_reporting(E_ALL); // Show errors during dev
ini_set('display_errors', 1);

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($mysqli->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $mysqli->connect_error]));
}
$mysqli->set_charset("utf8mb4");

// --- Auth Middleware ---
function get_current_user($mysqli) {
    $headers = getallheaders();
    $token = null;
    if (isset($headers['Authorization']) && preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) {
        $token = $matches[1];
    }
    if (!$token || !class_exists('Firebase\JWT\JWT')) return null;
    try {
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256'));
        $user_id = $decoded->data->user_id;
        $stmt = $mysqli->prepare("SELECT id, name, role, verification_status, rating FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();
        return $user;
    } catch (Exception $e) {
        // Log error: error_log("JWT Decode Error: " . $e->getMessage());
        return null;
    }
}

// --- Pricing Config Helper ---
function get_pricing_config($mysqli) {
    $config = [
        'fuel_price_per_l' => DEFAULT_FUEL_PRICE_PER_L,
        'variable_cost_per_km' => DEFAULT_VARIABLE_COST_PER_KM,
        'driver_time_rate_per_hour' => DEFAULT_DRIVER_TIME_RATE_PER_HOUR,
        'base_trip_fee' => DEFAULT_BASE_TRIP_FEE,
        'platform_fee_pct' => DEFAULT_PLATFORM_FEE_PCT
    ];
    $result = $mysqli->query("SELECT key_name, key_value FROM pricing_config");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (isset($config[$row['key_name']])) { // Only override known keys
                 $config[$row['key_name']] = (float)$row['key_value'];
            }
        }
        $result->free();
    } else {
        error_log("Failed to fetch pricing config: " . $mysqli->error);
    }
    return $config;
}

// --- Geocoding & Route Helpers (Placeholders) ---
function get_coords_from_address($address) {
    // IMPORTANT: Replace with real Google Geocoding API call using MAPS_API_KEY
    if (stripos($address, 'johannesburg') !== false || stripos($address, 'jhb') !== false) return ['lat' => -26.2041, 'lon' => 28.0473];
    if (stripos($address, 'cape town') !== false || stripos($address, 'cpt') !== false) return ['lat' => -33.9249, 'lon' => 18.4241];
     if (stripos($address, 'durban') !== false) return ['lat' => -29.8587, 'lon' => 31.0218];
    return ['lat' => -26.1714, 'lon' => 27.9003]; // Default Roodepoort
}

function get_route_details_from_api($origin_address, $destination_address, $toll_cost_manual) {
    // IMPORTANT: Replace with real Google Maps Distance Matrix API call using MAPS_API_KEY
    // Mocking based on JHB <-> CPT approx
    $distance_km = 1398.0; 
    $trip_time_min = 840; // 14 hours
    
    // Simulate slight variations based on input to make mock more dynamic
    if (stripos($origin_address, 'jhb') !== false && stripos($destination_address, 'cpt') !== false) {
         $distance_km = 1398.0; $trip_time_min = 840;
    } elseif (stripos($origin_address, 'jhb') !== false && stripos($destination_address, 'durban') !== false) {
        $distance_km = 570.0; $trip_time_min = 360; // ~6 hours
    } elseif (stripos($origin_address, 'cpt') !== false && stripos($destination_address, 'durban') !== false) {
         $distance_km = 1640.0; $trip_time_min = 1020; // ~17 hours
    }

    return [
        'distance_km' => $distance_km,
        'trip_time_min' => $trip_time_min,
        'toll_cost' => (float)$toll_cost_manual // Use driver's input as primary
    ];
}

// --- *** CORE COST CALCULATION ENGINE *** ---
function calculate_cost_logic($mysqli, $inputs) {
    try {
        // 1. Get inputs & Validate
        $config = get_pricing_config($mysqli);
        
        $distance_km = isset($inputs['distance_km']) ? (float)$inputs['distance_km'] : 0;
        $trip_time_min = isset($inputs['trip_time_min']) ? (int)$inputs['trip_time_min'] : 0;
        $fuel_consumption = isset($inputs['fuel_consumption']) ? (float)$inputs['fuel_consumption'] : 0;
        $fuel_price_per_L = $config['fuel_price_per_l'];
        $toll_cost = isset($inputs['toll_cost']) ? (float)$inputs['toll_cost'] : 0;
        $variable_cost_per_km = $config['variable_cost_per_km'];
        $driver_time_rate_per_hour = $config['driver_time_rate_per_hour'];
        $base_trip_fee = $config['base_trip_fee']; // This is per-trip platform fee
        $platform_fee_pct = $config['platform_fee_pct'];
        $seats_offered = isset($inputs['seats_offered']) ? (int)$inputs['seats_offered'] : 1;
        $bus_fare_cap = isset($inputs['bus_fare_cap']) ? (float)$inputs['bus_fare_cap'] : 0; // Per passenger
        
        if ($distance_km <= 0 || $fuel_consumption <= 0 || $seats_offered <= 0) {
            throw new Exception("Invalid input for calculation (distance, consumption, or seats <= 0).");
        }
        if ($bus_fare_cap <= 0) {
             throw new Exception("Bus fare cap must be provided and greater than zero.");
        }

        // 2. Formula Sequence
        $fuel_L = ($fuel_consumption / 100) * $distance_km;
        $fuel_cost = $fuel_L * $fuel_price_per_L;
        $variable_cost = $variable_cost_per_km * $distance_km; // Wear & tear
        $driver_time_hours = $trip_time_min / 60;
        $driver_time_cost = $driver_time_hours * $driver_time_rate_per_hour;
        
        // Driver's direct expenses for the *whole trip*
        $driver_real_cost_total = $fuel_cost + $variable_cost + $toll_cost;
        // Total amount driver wants to recover for the *whole trip* (incl. time)
        $total_driver_cost_to_recover_trip = $driver_real_cost_total + $driver_time_cost;
        
        // This is the driver's "asking price" *per seat*
        $cost_per_seat_ask = $total_driver_cost_to_recover_trip / $seats_offered;

        // 3. Apply Bus-Fare Ceiling Rule *per passenger*
        $is_capped = false;
        // base_price_per_passenger is what the driver receives *before* platform fees
        if ($cost_per_seat_ask > $bus_fare_cap) {
            $base_price_per_passenger = $bus_fare_cap;
            $is_capped = true;
        } else {
            $base_price_per_passenger = $cost_per_seat_ask;
        }

        // 4. Calculate Platform Fee and Final Price *per passenger*
        // Platform fee = Percentage of driver's capped/uncapped price + Base fee (split per passenger)
        $platform_fee_per_passenger = ($base_price_per_passenger * $platform_fee_pct) + ($base_trip_fee / $seats_offered);
        $final_total_price_per_passenger = $base_price_per_passenger + $platform_fee_per_passenger;
        
        // 5. Rounding (to nearest cent)
        $final_total_price_per_passenger = round($final_total_price_per_passenger, 2);
        $base_price_per_passenger = round($base_price_per_passenger, 2);
        $platform_fee_per_passenger = round($platform_fee_per_passenger, 2);
        
        // Store inputs used
        $inputs['fuel_price_per_l'] = $fuel_price_per_L; // Add config values used
        $inputs['variable_cost_per_km'] = $variable_cost_per_km;
        $inputs['driver_time_rate_per_hour'] = $driver_time_rate_per_hour;
        $inputs['base_trip_fee'] = $base_trip_fee;
        $inputs['platform_fee_pct'] = $platform_fee_pct;
        
        return [
            'success' => true,
            'inputs' => $inputs,
            'driver_costs' => [ // Costs for the WHOLE trip
                'fuel_cost' => round($fuel_cost, 2),
                'variable_cost' => round($variable_cost, 2),
                'toll_cost' => round($toll_cost, 2),
                'driver_time_cost' => round($driver_time_cost, 2),
                'driver_real_cost_total' => round($driver_real_cost_total, 2), // Fuel+Wear+Tolls
                'total_driver_cost_to_recover_trip' => round($total_driver_cost_to_recover_trip, 2) // Incl. Time
            ],
            // Per Passenger values
            'cost_per_seat_ask' => round($cost_per_seat_ask, 2), // Driver's initial ask
            'bus_fare_cap' => round($bus_fare_cap, 2),
            'is_capped' => $is_capped,
            'base_price_per_passenger' => $base_price_per_passenger, // What driver receives
            'platform_fee_per_passenger' => $platform_fee_per_passenger, // What platform receives
            'final_total_price_per_passenger' => $final_total_price_per_passenger // What passenger pays
        ];
    } catch (Exception $e) {
        error_log("Cost Calculation Error: " . $e->getMessage() . " Inputs: " . json_encode($inputs));
        return ['success' => false, 'message' => $e->getMessage()];
    }
}
// --- *** END COST CALCULATION ENGINE *** ---


// --- Main Logic ---
$user = get_current_user($mysqli);
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// Auth check for protected actions
if (!$user && in_array($action, ['post_trip', 'request_ride', 'get_my_ride_requests', 'get_my_posted_routes', 'get_incoming_ride_requests', 'accept_ride_request', 'decline_ride_request', 'get_ride_confirmation_details', 'estimate_trip_cost'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

switch ($action) {
    // --- DRIVER ACTIONS ---
    case 'post_trip':
        if ($user['role'] !== 'driver' || $user['verification_status'] !== 'verified') {
            http_response_code(403); die(json_encode(['success' => false, 'message' => 'User must be a verified driver.']));
        }
        handle_post_route($mysqli, $user['id'], $data);
        break;
    case 'estimate_trip_cost':
         handle_estimate_cost($mysqli, $user['id'], $data); // Pass user ID to get vehicle
         break;
    case 'get_my_posted_routes':
        handle_get_my_routes($mysqli, $user['id']);
        break;
    case 'get_incoming_ride_requests':
         if ($user['role'] !== 'driver' || $user['verification_status'] !== 'verified') {
            http_response_code(403); die(json_encode(['success' => false, 'message' => 'Forbidden.']));
        }
        handle_get_incoming_requests($mysqli, $user['id']);
        break;
    case 'accept_ride_request':
        handle_accept_request($mysqli, $user['id'], $data['request_id']);
        break;
    case 'decline_ride_request':
        handle_decline_request($mysqli, $user['id'], $data['request_id']);
        break;

    // --- RIDER ACTIONS ---
    case 'request_ride':
        if ($user['verification_status'] !== 'verified') {
            http_response_code(403); die(json_encode(['success' => false, 'message' => 'User must be verified.']));
        }
        handle_request_ride($mysqli, $user['id'], $data);
        break;
    case 'get_my_ride_requests':
        handle_get_my_requests($mysqli, $user['id']);
        break;
    case 'get_ride_confirmation_details':
        handle_get_confirmation($mysqli, $user['id'], $_GET['request_id']);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid trip action']);
        break;
}

$mysqli->close();


// --- Function Implementations ---

function handle_estimate_cost($mysqli, $driver_id, $data) {
    // 1. Get vehicle consumption
    $stmt_v = $mysqli->prepare("SELECT consumption_l_per_100km FROM vehicles WHERE id = ? AND user_id = ?");
    $stmt_v->bind_param("ii", $data['vehicle_id'], $driver_id);
    $stmt_v->execute();
    $vehicle = $stmt_v->get_result()->fetch_assoc();
    $stmt_v->close();
    if (!$vehicle) {
        die(json_encode(['success' => false, 'message' => 'Vehicle not found or does not belong to user.']));
    }
    
    // 2. Get route details
    $route_details = get_route_details_from_api($data['origin'], $data['destination'], $data['toll_cost']);

    // 3. Build inputs for calculator
    $inputs = [
        'distance_km' => $route_details['distance_km'],
        'trip_time_min' => $route_details['trip_time_min'],
        'fuel_consumption' => $vehicle['consumption_l_per_100km'],
        'toll_cost' => $route_details['toll_cost'],
        'seats_offered' => $data['seats_offered'],
        'bus_fare_cap' => $data['bus_fare_cap']
    ];
    
    $breakdown = calculate_cost_logic($mysqli, $inputs);
    
    if($breakdown['success']) {
        echo json_encode(['success' => true, 'breakdown' => $breakdown]);
    } else {
        echo json_encode(['success' => false, 'message' => $breakdown['message']]);
    }
}


function handle_post_route($mysqli, $driver_id, $data) {
    // 1. Get vehicle consumption
    $stmt_v = $mysqli->prepare("SELECT consumption_l_per_100km FROM vehicles WHERE id = ? AND user_id = ? AND verification_status = 'approved'");
    $stmt_v->bind_param("ii", $data['vehicle_id'], $driver_id);
    $stmt_v->execute();
    $vehicle = $stmt_v->get_result()->fetch_assoc();
    $stmt_v->close();
    if (!$vehicle) {
        die(json_encode(['success' => false, 'message' => 'Selected vehicle is not valid or not verified.']));
    }
    
    // 2. Get route and coords
    $coords_origin = get_coords_from_address($data['origin']);
    $coords_dest = get_coords_from_address($data['destination']);
    $route_details = get_route_details_from_api($data['origin'], $data['destination'], $data['tolls']);

    // 3. Build inputs for calculator
    $inputs = [
        'distance_km' => $route_details['distance_km'],
        'trip_time_min' => $route_details['trip_time_min'],
        'fuel_consumption' => $vehicle['consumption_l_per_100km'],
        'toll_cost' => $route_details['toll_cost'],
        'seats_offered' => $data['available_seats'],
        'bus_fare_cap' => $data['bus_fare']
    ];
    
    $cost_data = calculate_cost_logic($mysqli, $inputs);
    if (!$cost_data['success']) {
        die(json_encode(['success' => false, 'message' => 'Cost calculation failed: ' . $cost_data['message']]));
    }
    
    $config = get_pricing_config($mysqli); // Fetch config to store fuel price used

    // 4. Save to DB
    $departure_datetime = $data['departure_date'] . ' ' . $data['departure_time'];
    $origin_point = "POINT(" . $coords_origin['lon'] . " " . $coords_origin['lat'] . ")";
    $dest_point = "POINT(" . $coords_dest['lon'] . " " . $coords_dest['lat'] . ")";
    
    // Updated fields based on schema V3
    $stmt = $mysqli->prepare("INSERT INTO trips 
        (driver_id, vehicle_id, origin, destination, origin_coords, destination_coords, 
         departure_time, available_seats, status, 
         distance_km, trip_time_min, fuel_price_per_l, toll_cost, bus_fare_cap, 
         fuel_cost, variable_cost, driver_time_cost, total_before_platform, /* Added calculation result fields */
         base_price, platform_fee, total_trip_price, driver_receive) 
        VALUES (?, ?, ?, ?, ST_PointFromText(?), ST_PointFromText(?), ?, ?, 'scheduled', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    if ($stmt === false) { die(json_encode(['success' => false, 'message' => 'DB prepare error: ' . $mysqli->error])); }

    $stmt->bind_param("iissssssididdddddddddd", 
        $driver_id, 
        $data['vehicle_id'], 
        $data['origin'], 
        $data['destination'], 
        $origin_point, 
        $dest_point, 
        $departure_datetime, 
        $data['available_seats'],
        // Input values stored for reference
        $inputs['distance_km'], 
        $inputs['trip_time_min'], 
        $config['fuel_price_per_l'], // Use the config value fetched
        $inputs['toll_cost'], 
        $inputs['bus_fare_cap'],
        // Calculated driver costs for the *whole trip*
        $cost_data['driver_costs']['fuel_cost'],
        $cost_data['driver_costs']['variable_cost'],
        $cost_data['driver_costs']['driver_time_cost'],
        $cost_data['driver_costs']['total_driver_cost_to_recover_trip'], // total_before_platform
        // Per Passenger values
        $cost_data['base_price_per_passenger'], 
        $cost_data['platform_fee_per_passenger'], 
        $cost_data['final_total_price_per_passenger'], 
        $cost_data['base_price_per_passenger'] // driver_receive is the base price per passenger
    );
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Route posted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    $stmt->close();
}


function handle_request_ride($mysqli, $rider_id, $data) {
    // (This function remains largely the same)
    $coords_origin = get_coords_from_address($data['origin']);
    $coords_dest = get_coords_from_address($data['destination']);
    $departure_datetime = $data['departure_time'];

    $stmt = $mysqli->prepare("INSERT INTO ride_requests (rider_id, origin, destination, origin_coords, destination_coords, departure_time, seats, status) 
        VALUES (?, ?, ?, ST_PointFromText(?), ST_PointFromText(?), ?, ?, 'pending')");
    $origin_point = "POINT(" . $coords_origin['lon'] . " " . $coords_origin['lat'] . ")";
    $dest_point = "POINT(" . $coords_dest['lon'] . " " . $coords_dest['lat'] . ")";
    $seats = (int) $data['seats'];
    
    $stmt->bind_param("issssis", $rider_id, $data['origin'], $data['destination'], $origin_point, $dest_point, $departure_datetime, $seats);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Ride requested successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    $stmt->close();
}

function handle_get_my_requests($mysqli, $rider_id) {
    // Now also returns the total_price if confirmed
    $stmt = $mysqli->prepare("SELECT id, origin, destination, departure_time, status, total_price FROM ride_requests WHERE rider_id = ? ORDER BY departure_time DESC");
    $stmt->bind_param("i", $rider_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $requests = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'requests' => $requests]);
}

function handle_get_my_routes($mysqli, $driver_id) {
    // (This function remains the same)
    $stmt = $mysqli->prepare("SELECT id, origin, destination, departure_time, available_seats, status FROM trips WHERE driver_id = ? ORDER BY departure_time DESC");
    $stmt->bind_param("i", $driver_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $routes = $result->fetch_all(MYSQLI_ASSOC);
     $stmt->close();
    echo json_encode(['success' => true, 'routes' => $routes]);
}

function handle_get_incoming_requests($mysqli, $driver_id) {
    // (Matching logic remains the same, fetches rider rating)
    $radius = MATCHING_RADIUS_METERS;
    $query = "
        SELECT rr.id, rr.origin, rr.destination, rr.departure_time, rr.seats, u.name as rider_name, u.rating as rider_rating
        FROM ride_requests rr
        JOIN users u ON rr.rider_id = u.id
        WHERE rr.status = 'pending' 
        AND rr.trip_id IS NULL
        AND EXISTS (
            SELECT 1
            FROM trips t
            WHERE t.driver_id = ?
            AND t.status = 'scheduled'
            AND t.available_seats >= rr.seats
            AND ABS(TIMESTAMPDIFF(HOUR, t.departure_time, rr.departure_time)) <= 2
            AND ST_Distance_Sphere(t.origin_coords, rr.origin_coords) <= ?
            AND ST_Distance_Sphere(t.destination_coords, rr.destination_coords) <= ?
        )
        ORDER BY rr.departure_time ASC
    ";
    
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param("iii", $driver_id, $radius, $radius);
    $stmt->execute();
    $result = $stmt->get_result();
    $requests = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode(['success' => true, 'requests' => $requests]);
}

function handle_accept_request($mysqli, $driver_id, $request_id) {
    $mysqli->begin_transaction();
    try {
        // 1. Find the best matching trip for this driver & request
        $stmt_match = $mysqli->prepare("
            SELECT t.id, t.available_seats, 
                   t.base_price, t.platform_fee, t.total_trip_price, t.driver_receive, /* Pre-calculated values */
                   t.distance_km, t.trip_time_min, t.fuel_price_per_l, t.toll_cost, t.bus_fare_cap, /* Inputs */
                   v.consumption_l_per_100km /* Vehicle detail */
            FROM trips t
            JOIN ride_requests rr ON rr.id = ?
            JOIN vehicles v ON t.vehicle_id = v.id
            WHERE t.driver_id = ?
            AND t.status = 'scheduled'
            AND t.available_seats >= rr.seats
            AND ST_Distance_Sphere(t.origin_coords, rr.origin_coords) <= ?
            AND ST_Distance_Sphere(t.destination_coords, rr.destination_coords) <= ?
            ORDER BY ABS(TIMESTAMPDIFF(MINUTE, t.departure_time, rr.departure_time)) ASC /* Pick closest time */
            LIMIT 1
        ");
        $radius = MATCHING_RADIUS_METERS;
        $stmt_match->bind_param("iiii", $request_id, $driver_id, $radius, $radius);
        $stmt_match->execute();
        $matched_trip = $stmt_match->get_result()->fetch_assoc();
        $stmt_match->close();

        if (!$matched_trip) {
            throw new Exception("No matching route found or insufficient seats.");
        }
        
        $trip_id = $matched_trip['id'];
        
        // 2. Prepare cost log using the trip data (contains full calculation)
        // Re-run calculation logic just to get the full detailed breakdown for logging
        $inputs_for_log = [
            'distance_km' => $matched_trip['distance_km'],
            'trip_time_min' => $matched_trip['trip_time_min'],
            'fuel_consumption' => $matched_trip['consumption_l_per_100km'],
            'toll_cost' => $matched_trip['toll_cost'],
            'seats_offered' => $matched_trip['available_seats'], // Use original seats offered for context
            'bus_fare_cap' => $matched_trip['bus_fare_cap']
        ];
        $cost_log_data = calculate_cost_logic($mysqli, $inputs_for_log);
        $cost_log_json = json_encode($cost_log_data); // Log the entire calculation result

        // 3. Update request: set driver, trip, status, costs, and log
        $stmt = $mysqli->prepare("UPDATE ride_requests SET 
            driver_id = ?, 
            trip_id = ?, 
            status = 'confirmed', 
            base_price = ?, 
            platform_fee = ?, 
            total_price = ?,
            cost_breakdown_log = ?
            WHERE id = ? AND status = 'pending'");
            
        if ($stmt === false) { throw new Exception('DB prepare error: ' . $mysqli->error); }
        
        $stmt->bind_param("iidddsi", 
            $driver_id, 
            $trip_id, 
            $matched_trip['base_price'], // Use pre-calculated base price from trip
            $matched_trip['platform_fee'], // Use pre-calculated platform fee from trip
            $matched_trip['total_trip_price'], // Use pre-calculated total price from trip
            $cost_log_json, 
            $request_id
        );
        $stmt->execute();
        
        if ($stmt->affected_rows === 0) {
            throw new Exception("Request could not be updated (ID: {$request_id}). Maybe already accepted/cancelled?");
        }
        $stmt->close();
        
        $mysqli->commit();
        echo json_encode(['success' => true, 'message' => 'Request accepted!']);
        
    } catch (Exception $e) {
        $mysqli->rollback();
        error_log("Accept Request Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error accepting request: ' . $e->getMessage()]);
    }
}


function handle_decline_request($mysqli, $driver_id, $request_id) {
    // (Remains the same)
    $stmt = $mysqli->prepare("UPDATE ride_requests SET status = 'declined' WHERE id = ? AND status = 'pending'");
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => true, 'message' => 'Request declined.']);
}

function handle_get_confirmation($mysqli, $rider_id, $request_id) {
    // Fetches the stored cost breakdown log
    $stmt = $mysqli->prepare("
        SELECT 
            rr.id, rr.origin, rr.destination, rr.departure_time, 
            rr.base_price, rr.platform_fee, rr.total_price, rr.cost_breakdown_log,
            u_driver.name as driver_name, u_driver.rating as driver_rating,
            v.make as vehicle_make, v.model as vehicle_model, v.year as vehicle_year
        FROM ride_requests rr
        JOIN users u_driver ON rr.driver_id = u_driver.id
        JOIN trips t ON rr.trip_id = t.id
        JOIN vehicles v ON t.vehicle_id = v.id
        WHERE rr.id = ? AND rr.rider_id = ? AND rr.status = 'confirmed'
    ");
    $stmt->bind_param("ii", $request_id, $rider_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $details = $result->fetch_assoc();
    $stmt->close();

    if ($details) {
        // Use the detailed log for display if available
        $cost_log = json_decode($details['cost_breakdown_log'], true);
        if ($cost_log && $cost_log['success']) {
             $details['cost_breakdown'] = $cost_log; // Send the full log structure
        } else {
            // Fallback if log is missing/invalid - use stored prices
             $details['cost_breakdown'] = [
                'driver_costs' => [], // Mark as incomplete
                'base_price_per_passenger' => $details['base_price'],
                'platform_fee_per_passenger' => $details['platform_fee'],
                'final_total_price_per_passenger' => $details['total_price']
            ];
        }
        unset($details['cost_breakdown_log']); // Don't send raw log string
        
        echo json_encode(['success' => true, 'details' => $details]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Confirmation details not found or ride is not confirmed.']);
    }
}