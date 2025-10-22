<?php
/**
 * File: config.php
 * Purpose: Configuration file for database credentials, API keys, and application constants.
 * IMPORTANT: Set the correct values before deploying.
 */

// --- Error Reporting (for development) ---
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --- Database Configuration ---
define('DB_HOST', 'localhost');
define('DB_USER', 'root'); // Your DB username
define('DB_PASS', ''); // Your DB password
define('DB_NAME', 'novaxrides'); // Your DB name

// --- Application Constants (FALLBACKS) ---
// These are used ONLY if the `pricing_config` table is not available.
// The system will prefer values from the database.
define('DEFAULT_FUEL_PRICE_PER_L', 23.50); // R23.50
define('DEFAULT_VARIABLE_COST_PER_KM', 1.50); // R1.50 per km (wear & tear)
define('DEFAULT_DRIVER_TIME_RATE_PER_HOUR', 75.00); // R75 per hour
define('DEFAULT_BASE_TRIP_FEE', 5.00); // R5 fixed fee
define('DEFAULT_PLATFORM_FEE_PCT', 0.10); // 10%

// --- Promover Fees (Kept simple) ---
define('VEHICLE_FEE', [
    'van' => 150, // R150 for a bakkie/van
    'truck' => 300, // R300 for a truck
]);
define('LOADING_HELP_FEE', 100); // R100 flat for help

// --- API Keys ---
// Payment Gateway (e.g., Paystack, Peach Payments)
define('PAYGATE_API_KEY', 'YOUR_PAYGATE_API_KEY');
define('PAYGATE_SECRET_KEY', 'YOUR_PAYGATE_SECRET_KEY');

// Mapping Service (e.g., Google Maps for distance, duration, tolls)
define('MAPS_API_KEY', 'YOUR_GOOGLE_MAPS_API_KEY');

// Vehicle Data Service (e.g., CarQueryDB)
define('CAR_SUGGEST_API_KEY', 'YOUR_VEHICLE_API_KEY');

// Secret key for signing JWT tokens
define('JWT_SECRET', 'a-very-secret-key-that-you-should-change');

// --- File Uploads ---
define('UPLOAD_DIR', __DIR__ . '/../uploads/');

// --- Matching Logic ---
define('MATCHING_RADIUS_METERS', 5000); // 5km