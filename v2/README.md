# NovaXRides - Cost-Sharing Rides & Moving Platform

This project is a pivot of the original riDE website into a cost-sharing platform for long-distance travel (RideShare) and moving services (Promover). It features a new ride-matching (dispatch) model, a detailed cost-sharing calculation engine, a bus-fare cap, multi-car registration, a staff dashboard, and a direct split-payment system.

## Local Setup Instructions

### Prerequisites

- A local web server environment (e.g., XAMPP, WAMP, MAMP)
- PHP 8.0 or newer
- MySQL or MariaDB (with spatial support enabled for GIS functions)

### 1. Database Setup

1.  Create a new database in your MySQL admin panel (e.g., phpMyAdmin).
2.  Import the `api/database.sql` file into the newly created database. This will set up all the necessary tables, including `vehicles`, `pricing_config`, `user_queries`, and updated `trips` and `ride_requests` tables.
3.  **Default Staff User:** A default admin/staff user is created.
    - **Email:** `staff@novaxrides.com`
    - **Password:** `staffpassword`
    - Access the staff dashboard at `staff_dashboard.html`.

### 2. Configuration

1.  Open the `api/config.php` file.
2.  Update the database credentials to match your local environment:
    ```php
    define('DB_HOST', 'localhost');
    define('DB_USER', 'your_db_user');
    define('DB_PASS', 'your_db_password');
    define('DB_NAME', 'your_db_name');
    ```
3.  Review and **set the default pricing constants** in `api/config.php`. These are crucial for the cost-sharing logic.
    - `DEFAULT_FUEL_PRICE_PER_L` (e.g., `23.50` for R23.50)
    - `DEFAULT_VARIABLE_COST_PER_KM` (e.g., `1.50` for R1.50/km wear & tear)
    - `DEFAULT_DRIVER_TIME_RATE_PER_HOUR` (e.g., `75.00` for R75/hr)
    - `DEFAULT_BASE_TRIP_FEE` (fixed platform fee, e.g., `5.00`)
    - `DEFAULT_PLATFORM_FEE_PCT` (e.g., `0.10` for 10%)

### 3. API Keys

Several parts of the application rely on external APIs. You will need to obtain API keys for these services and add them to `api/config.php`:

- **PayGate API Credentials** (e.g., Paystack, Peach Payments):
  ```php
  define('PAYGATE_API_KEY', 'YOUR_PAYGATE_API_KEY');
  define('PAYGATE_SECRET_KEY', 'YOUR_PAYGATE_SECRET_KEY');
  ```
- **Mapping Service API Key** (Google Maps, etc.):
  - This is required for `api/trips.php` in the `get_route_details_from_api` function to get distance, duration, and tolls.
- **Vehicle Data API Key** (CarQuery, Edmunds, etc.):
  - Add your key to `api/config.php`:
  ```php
  define('CAR_SUGGEST_API_KEY', 'YOUR_VEHICLE_API_KEY');
  ```

### 4. Running the Project

1.  Place the entire `novaXrides/` folder into the root directory of your local web server (e.g., `htdocs/` for XAMPP).
2.  Navigate to `http://localhost/novaXrides/` in your web browser.
3.  You can test the staff dashboard at `http://localhost/novaXrides/staff_dashboard.html`.

## Key Logic Implemented (Pivot 3.0)

- **Detailed Cost-Sharing Engine**: Implements the full formula (fuel, tolls, wear & tear, driver time, platform fees) as specified.
- **Bus-Fare Cap**: The system checks a (mock) bus fare and caps the _base price_ per passenger to this amount, ensuring passengers never pay more than public transport.
- **Multi-Car Registration**: Drivers can now access a "My Vehicles" page from their dashboard to add multiple cars.
- **Car Suggestions**: The "Add Vehicle" page includes a (mock) API call to suggest vehicle specs, which autofills the form.
- **Staff Dashboard**: Replaces the simple `admin_dashboard.html`. This new dashboard allows staff (with `staff` or `admin` roles) to:
  - Manage Users (View, Assign Roles).
  - Approve/Reject User Verifications.
  - Approve/Reject **Car** Verifications.
  - View and manage all trips.
  - View and respond to user support queries (from a new `user_queries` table).
- **Split Payment**: The `api/payments.php` endpoint is updated to use the new `base_price` (driver's share) and `platform_fee` (platform's share) stored in the `ride_requests` table, enabling a clean split.
