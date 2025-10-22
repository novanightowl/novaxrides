# NovaXRides - Cost-Sharing Rides & Moving Platform

This project is a pivot of the original riDE website into a cost-sharing platform for long-distance travel (RideShare) and moving services (Promover). It features a fixed-fee model, mandatory user verification, and a direct split-payment system integration.

## Local Setup Instructions

### Prerequisites

- A local web server environment (e.g., XAMPP, WAMP, MAMP)
- PHP 8.0 or newer
- MySQL or MariaDB

### 1. Database Setup

1.  Create a new database in your MySQL admin panel (e.g., phpMyAdmin).
2.  Import the `api/database.sql` file into the newly created database. This will set up all the necessary tables and relationships.

### 2. Configuration

1.  Open the `api/config.php` file.
2.  Update the database credentials to match your local environment:
    ```php
    define('DB_HOST', 'localhost');
    define('DB_USER', 'your_db_user');
    define('DB_PASS', 'your_db_password');
    define('DB_NAME', 'your_db_name');
    ```
3.  Review and adjust the application constants as needed:
    - `SERVICE_FEE`: The fixed service fee per transaction.
    - `VEHICLE_FEE`: Flat fees for Promover vehicle types.
    - `LOADING_HELP_FEE`: Optional fee for moving assistance.
    - `FUEL_PRICE`: Estimated price per liter of fuel for cost calculations.

### 3. API Keys

Several parts of the application rely on external APIs. You will need to obtain API keys for these services and add them to `api/config.php`:

- **PayGate API Credentials**:
  ```php
  // Replace with your actual PayGate credentials
  define('PAYGATE_API_KEY', 'YOUR_PAYGATE_API_KEY');
  define('PAYGATE_SECRET_KEY', 'YOUR_PAYGATE_SECRET_KEY');
  ```
- **Mapping Service API Key** (for distance calculation):
  A placeholder for this is included in `assets/js/calculator.js`. You need to replace the placeholder function with a real API call (e.g., Google Maps Distance Matrix API, OpenStreetMap).
  ```javascript
  // In assets/js/calculator.js, find the getRouteDetails function
  // Replace the mock data with a real fetch() call to your mapping API.
  // An API key might be needed in api/config.php and passed to the frontend.
  ```

### 4. Running the Project

1.  Place the entire `novaXrides/` folder into the root directory of your local web server (e.g., `htdocs/` for XAMPP).
2.  Navigate to `http://localhost/novaXrides/` in your web browser.
3.  You can start by creating a new account via the `signup.html` page.

## Key Features Implemented

- **RideShare Cost-Sharing**: Fares are calculated based on fuel and tolls, not for profit.
- **Promover Services**: Fixed-fee moving services.
- **Fixed Service Fee**: A transparent, fixed service fee (`SERVICE_FEE = 10`) is applied to all transactions, with no percentages.
- **No Wallet System**: Payments are processed directly via the PayGate API with split payments to the driver and the platform.
- **Mandatory Verification**: Users (both riders and drivers) must complete identity verification before they can book or offer services. Server-side checks enforce this rule.
