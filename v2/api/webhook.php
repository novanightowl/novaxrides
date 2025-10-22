<?php
/**
 * File: webhook.php
 * Purpose: Handles incoming webhooks from the payment gateway (e.g., Paystack).
 * This file is NOT called by the frontend. It is called by the payment server.
 */

require_once 'config.php';
header('Content-Type: application/json');

// Get the request body
$payload = @file_get_contents('php://input');

// 1. Verify the webhook signature
// Every payment gateway (Paystack, Stripe) sends a signature in the headers
// to verify the request is authentic.
$paystack_signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';

$hash = hash_hmac('sha512', $payload, PAYGATE_SECRET_KEY);

// if ($hash !== $paystack_signature) {
//     // Invalid signature
//     http_response_code(400);
//     echo json_encode(['status' => false, 'message' => 'Invalid signature']);
//     exit();
// }

// 2. Decode the payload
$event = json_decode($payload);

// 3. Handle the event
if (isset($event->event)) {
    
    // Connect to DB
    $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($mysqli->connect_error) {
        http_response_code(500);
        exit();
    }

    switch ($event->event) {
        case 'charge.success':
            // This is the main confirmation event.
            // The payment was successful.
            $data = $event->data;
            $transaction_id = $data->reference;
            $amount = $data->amount / 100; // Paystack sends in kobo/cents
            
            // At this point, our `payments` table should already have a 'succeeded'
            // record from the main API call. This webhook is a secondary confirmation
            // and can be used for logging, cross-checking, or triggering emails.
            
            // Example: Log the webhook confirmation
            // file_put_contents('webhook_log.txt', "Webhook received: " . $transaction_id . "\n", FILE_APPEND);
            
            // You could also update a payment record if it was in 'pending' state
            // $stmt = $mysqli->prepare("UPDATE payments SET status = 'succeeded' WHERE paygate_transaction_id = ? AND status = 'pending'");
            // $stmt->bind_param("s", $transaction_id);
            // $stmt->execute();
            
            break;
            
        case 'transfer.success':
            // This event fires when your split payment (payout) to a driver is successful.
            $data = $event->data;
            $driver_payout_ref = $data->reference;
            // You can log this or update a `payouts` table
            break;
            
        case 'transfer.failed':
            // This event fires if the split payment to the driver failed.
            // CRITICAL: You must log this and alert an admin to retry the payout.
            $data = $event->data;
            // file_put_contents('payout_failures.txt', "Payout FAILED: " . $data->reference . "\n", FILE_APPEND);
            break;
        
        // ... handle other events like charge.failed, etc.
    }
    
    $mysqli->close();
}

// 4. Send a 200 OK response to the gateway
// This tells the gateway "We received the webhook, stop sending it."
http_response_code(200);
echo json_encode(['status' => true, 'message' => 'Webhook received']);

?>